<?php
/**
 * Performance video analysis — OBSERVATIONS for a teacher, never a score
 * (schema v120, `video_analysis_jobs`, `video_analysis_workers`,
 * `video_analysis_nonces`). docs/video-analysis.md is the owner's setup guide.
 *
 * What it is: a worker OUTSIDE this host (workers/video-analysis/, an Oracle
 * Cloud Always Free ARM VM or a Cloud Run container) pulls a job, fetches the
 * recording through a link that dies in ten minutes, measures it (pitch, tempo
 * stability, onset timing, dynamics range, pitch drift), and writes a few
 * plain-language observations from those MEASUREMENTS with a small local
 * model. The teacher sees them beside the marking sheet, labelled as
 * suggestions. The shared host does no heavy work: it queues, signs, hands
 * out short-lived links and stores the results.
 *
 * The rules, each a decision of the owner's or a rule this repo already keeps:
 *   · ANALYSIS ONLY. No score, mark, band, grade or rating is computed, stored
 *     or shown — there is no column for one (test_video_analysis.php reads the
 *     schema), a result carrying a score-like field is REFUSED whole
 *     (mam_va_score_like_path()), and nothing here writes to a marks, rubric or
 *     assessment table. "No automatic scoring of a child's playing, anywhere"
 *     (marking.php) stays true.
 *   · OFF until switched on (`video_analysis_enabled`), and only with a worker
 *     secret set. A job is queued only when the student's MEDIA consent is a
 *     recorded yes (mam_consent_allows — default deny). Otherwise the job is
 *     written as `skipped` with the reason, and nothing leaves the academy.
 *     Consent is checked AGAIN when the worker claims the job: a withdrawn yes
 *     stops a job that was already queued.
 *   · Every outside service is a processor in the register (dataprotection.php):
 *     the worker's host (Oracle / Google Cloud), the bucket (Cloudflare R2) and
 *     the optional transcription API (Groq). A minor's recording goes to the
 *     worker's host only when that host has a DPA on file, and to Groq only when
 *     Groq does — and Groq is off by default (local whisper.cpp is the default).
 *   · Transcription is used ONLY to screen a teach-back for words that read as
 *     a child at risk. A hit goes to the safeguarding officer (mam_sg_auto) and
 *     the job keeps NO observation text at all. The transcript is never stored.
 *   · Students and guardians do not see the observations unless the academy
 *     turns on `video_analysis_show_student` (default off).
 */
declare(strict_types=1);

const MAM_VA_STATUSES   = ['queued', 'claimed', 'done', 'failed', 'skipped'];
const MAM_VA_SIG_WINDOW = 300;      // seconds a signed worker request is good for
const MAM_VA_FETCH_TTL  = 600;      // a fetch link lasts ten minutes, never more
const MAM_VA_MAX_OBS    = 20;       // observations kept per job
const MAM_VA_OBS_LEN    = 500;      // characters per observation / suggestion
const MAM_VA_WORKER_ALIVE = 600;    // a worker heard from in the last ten minutes is "up"
const MAM_VA_NOTICE     = 'Suggestions for you. Nothing here is a mark.';
const MAM_VA_HOSTS      = ['oracle' => 'oracle_cloud', 'google_cloud_run' => 'google_cloud', 'own' => null];
const MAM_VA_TRANSCRIBE = ['off', 'local', 'groq'];

/** One prepared statement; the number of rows it changed. */
function mam_va_exec(string $sql, array $args = []): int {
    $st = mam_db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}

/* ─── Config ─────────────────────────────────────────────────────────────── */

function mam_va_enabled(): bool { return (string) mam_setting_or_default('video_analysis_enabled', '0') === '1'; }

/** The shared secret: the console's saved value first, the environment second. Never sent to a page. */
function mam_va_secret(): string {
    if (isset($GLOBALS['__mam_va_secret'])) return (string) $GLOBALS['__mam_va_secret'];
    $s = trim((string) mam_setting('video_analysis_worker_secret', ''));
    return $s !== '' ? $s : trim((string) mam_env('VIDEO_ANALYSIS_SECRET', ''));
}

/** A worker can be trusted only with a long secret. */
function mam_va_configured(): bool { return strlen(mam_va_secret()) >= 32; }

/** New random secret, saved; returned ONCE so the owner can copy it to the worker. */
function mam_va_rotate_secret(?int $by): string {
    $s = bin2hex(random_bytes(32));
    mam_setting_set('video_analysis_worker_secret', $s);
    // Shown ONCE on the Settings card, for ten minutes, then gone — never in a URL or a log.
    mam_setting_set('video_analysis_secret_reveal', json_encode(['s' => $s, 'until' => time() + 600, 'by' => $by]));
    mam_audit('video_analysis_secret_rotated', 'setting', 0, ['by' => $by]);
    return $s;
}

/** The new secret, once, to the admin who made it; cleared as it is read. */
function mam_va_secret_reveal_take(?int $viewer): ?string {
    $r = json_decode((string) mam_setting('video_analysis_secret_reveal', ''), true);
    if (!is_array($r)) return null;
    mam_setting_set('video_analysis_secret_reveal', '');
    if ((int) ($r['until'] ?? 0) < time() || ($viewer !== null && (int) ($r['by'] ?? 0) !== $viewer)) return null;
    return (string) ($r['s'] ?? '') ?: null;
}

function mam_va_host(): string {
    $h = (string) mam_setting_or_default('video_analysis_worker_host', 'oracle');
    return array_key_exists($h, MAM_VA_HOSTS) ? $h : 'oracle';
}

function mam_va_transcribe_setting(): string {
    $t = (string) mam_setting_or_default('video_analysis_transcribe', 'local');
    return in_array($t, MAM_VA_TRANSCRIBE, true) ? $t : 'local';
}

function mam_va_max_attempts(): int { return max(1, min(10, (int) mam_setting_num('video_analysis_max_attempts', 3))); }
function mam_va_timeout_min(): int  { return max(5, min(120, (int) mam_setting_num('video_analysis_job_timeout_min', 20))); }
function mam_va_max_minutes(): int  { return max(1, min(60, (int) mam_setting_num('video_analysis_max_minutes', 15))); }
function mam_va_max_mb(): int       { return max(5, min(2000, (int) mam_setting_num('video_analysis_max_mb', 300))); }
function mam_va_show_student(): bool { return (string) mam_setting_or_default('video_analysis_show_student', '0') === '1'; }

/** Is this processor's DPA on file (dp_processors.dpa_signed_on)? */
function mam_va_dpa_on_file(string $processorKey): bool {
    try {
        $r = mam_db_row('SELECT dpa_signed_on FROM dp_processors WHERE key_name = ?', [$processorKey]);
        return $r && trim((string) ($r['dpa_signed_on'] ?? '')) !== '';
    } catch (\Throwable $e) { return false; }
}

/** Adult, child, or unknown — and unknown counts as a child (members.php's rule). */
function mam_va_is_minor(int $studentId): bool {
    try {
        $r = mam_db_row('SELECT c.dob FROM users u LEFT JOIN customers c ON c.id = u.customer_id WHERE u.id = ?', [$studentId]);
        $dob = trim((string) ($r['dob'] ?? ''));
        if ($dob === '' || !strtotime($dob)) return true;
        $today = function_exists('mam_calendar_today') ? mam_calendar_today() : gmdate('Y-m-d');
        return (new DateTime($dob))->diff(new DateTime($today))->y < 18;
    } catch (\Throwable $e) { return true; }
}

/**
 * What transcription this job may use. Groq only when chosen AND its DPA is on
 * file; otherwise the worker's own whisper.cpp (never leaves the worker).
 */
function mam_va_transcribe_for(int $studentId): string {
    $t = mam_va_transcribe_setting();
    if ($t === 'groq' && !mam_va_dpa_on_file('groq')) return 'local';
    return $t;
}

/**
 * Why this student's recording may NOT be analysed, or null when it may.
 * One function for queueing and for claiming, so the two cannot disagree.
 */
function mam_va_refusal(int $studentId): ?string {
    if (!mam_va_enabled()) return 'disabled';
    if (!mam_va_configured()) return 'worker_not_configured';
    if (!mam_consent_allows($studentId, 'media')) return 'no_media_consent';
    $proc = MAM_VA_HOSTS[mam_va_host()] ?? null;
    if ($proc !== null && mam_va_is_minor($studentId) && !mam_va_dpa_on_file($proc)) return 'host_dpa_missing';
    return null;
}

const MAM_VA_REASON_WORDS = [
    'disabled'              => 'Video analysis is switched off.',
    'worker_not_configured' => 'No analysis worker is set up.',
    'no_media_consent'      => 'No recorded yes to media consent for this student, so the recording stays with the academy.',
    'host_dpa_missing'      => 'The worker’s host has no data-processing agreement on file, so a child’s recording is not sent to it.',
    'no_recording'          => 'There is no recording the academy stores for this hand-in (a link to another site is not analysed).',
    'too_large'             => 'The recording is larger than the analysis limit.',
    'too_long'              => 'The recording is longer than the analysis limit.',
    'consent_withdrawn'     => 'Media consent was withdrawn after the job was queued, so it was stopped.',
];

/* ─── Signing (the drive.php pattern, plus a nonce) ─────────────────────── */

/** HMAC over ts, nonce, action and the body's hash. */
function mam_va_sign(int $ts, string $nonce, string $action, string $body, ?string $secret = null): string {
    return hash_hmac('sha256', $ts . "\n" . $nonce . "\n" . $action . "\n" . hash('sha256', $body), $secret ?? mam_va_secret());
}

/**
 * Verify one signed worker request. Throws RuntimeException('bad_signature' |
 * 'stale' | 'replay' | 'not_configured'). A nonce is accepted once: the second
 * time the same signed request arrives it is refused, even inside the window.
 */
function mam_va_verify(string $action, string $body, string $ts, string $nonce, string $sig, ?int $now = null): void {
    if (!mam_va_configured()) throw new RuntimeException('not_configured');
    $now = $now ?? time();
    if (!preg_match('/^\d{9,11}$/', $ts) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $nonce) || !preg_match('/^[0-9a-f]{64}$/', $sig)) {
        throw new RuntimeException('bad_signature');
    }
    if (abs($now - (int) $ts) > MAM_VA_SIG_WINDOW) throw new RuntimeException('stale');
    if (!hash_equals(mam_va_sign((int) $ts, $nonce, $action, $body), $sig)) throw new RuntimeException('bad_signature');
    try {
        mam_db_insert('video_analysis_nonces', ['nonce' => $nonce, 'seen_at' => gmdate('Y-m-d H:i:s', $now)]);
    } catch (\Throwable $e) {
        throw new RuntimeException('replay');
    }
}

/** The fetch token for a locally stored recording: job, worker and expiry. */
function mam_va_fetch_token(int $jobId, string $workerId, int $exp): string {
    return $exp . '.' . substr(hash_hmac('sha256', 'vafetch|' . $jobId . '|' . $workerId . '|' . $exp, mam_va_secret()), 0, 48);
}

function mam_va_fetch_token_ok(string $t, int $jobId, string $workerId, ?int $now = null): bool {
    if (!preg_match('/^(\d{9,11})\.([0-9a-f]{48})$/', $t, $m)) return false;
    if ((int) $m[1] < ($now ?? time()) || (int) $m[1] > ($now ?? time()) + MAM_VA_FETCH_TTL) return false;
    return hash_equals(mam_va_fetch_token($jobId, $workerId, (int) $m[1]), $t);
}

function mam_va_worker_id_ok(string $w): bool { return (bool) preg_match('/^[A-Za-z0-9._-]{3,64}$/', $w); }

/* ─── What a hand-in's recording is ─────────────────────────────────────── */

/**
 * Where a submission's recording lives, or null when it is not one the academy
 * stores (an outside link is never fetched or sent anywhere).
 * ['source' => 'media'|'take', 'media_object_id' => ?int, 'take_key' => ?string, 'kind' => video|audio, 'bytes' => int]
 */
function mam_va_recording_of(string $artifactUrl): ?array {
    $u = trim($artifactUrl);
    if ($u === '') return null;
    $path = (string) parse_url($u, PHP_URL_PATH);
    if ($path === '/api/media/object' && preg_match('#[?&]id=(\d+)#', $u, $m)) {
        $o = mam_db_row("SELECT id, kind, bytes, status FROM media_objects WHERE id = ?", [(int) $m[1]]);
        if (!$o || $o['status'] !== 'uploaded' || !in_array($o['kind'], ['video', 'audio'], true)) return null;
        return ['source' => 'media', 'media_object_id' => (int) $o['id'], 'take_key' => null, 'kind' => (string) $o['kind'], 'bytes' => (int) $o['bytes']];
    }
    if (function_exists('mam_take_is_own_url') && mam_take_is_own_url($u)) {
        $key = mam_take_key_from_url($u);
        $p = $key !== null ? mam_take_path($key) : null;
        if ($p === null || !is_file($p)) return null;
        return ['source' => 'take', 'media_object_id' => null, 'take_key' => $key, 'kind' => 'audio', 'bytes' => (int) filesize($p)];
    }
    return null;
}

/* ─── Queueing ───────────────────────────────────────────────────────────── */

/** Browser measurements: numbers and short lists only, capped, nothing else kept. */
function mam_va_clean_measurements($m, int $depth = 0): array {
    if (!is_array($m) || $depth > 3) return [];
    $out = []; $n = 0;
    foreach ($m as $k => $v) {
        if (++$n > 60) break;
        $key = is_int($k) ? $k : preg_replace('/[^a-z0-9_]/', '', strtolower((string) $k));
        if ($key === '' ) continue;
        if (is_int($v) || is_float($v)) $out[$key] = is_float($v) && !is_finite($v) ? null : $v;
        elseif (is_bool($v)) $out[$key] = $v;
        elseif (is_string($v)) $out[$key] = mb_substr($v, 0, 80);
        elseif (is_array($v)) $out[$key] = mam_va_clean_measurements(array_slice($v, 0, 400, true), $depth + 1);
    }
    return $out;
}

/**
 * Queue (or skip, with the reason) the analysis of one submission. Idempotent:
 * a submission with an open or finished job gets that job back, with the
 * browser's measurements added when they arrive later.
 */
function mam_va_queue_submission(int $submissionId, array $browser = [], ?int $now = null): ?array {
    $sub = mam_db_row('SELECT id, student_id, artifact_url FROM submissions WHERE id = ?', [$submissionId]);
    if (!$sub) return null;
    $studentId = (int) $sub['student_id'];
    $ts = gmdate('Y-m-d H:i:s', $now ?? time());
    $existing = mam_db_row("SELECT * FROM video_analysis_jobs WHERE submission_id = ? AND status <> 'skipped' ORDER BY id DESC", [$submissionId]);
    $clean = $browser ? mam_va_clean_measurements($browser) : [];
    if ($existing) {
        if ($clean && $existing['browser_measurements'] === null) {
            mam_db_update('video_analysis_jobs', ['browser_measurements' => json_encode($clean), 'updated_at' => $ts], ['id' => (int) $existing['id']]);
        }
        return mam_db_row('SELECT * FROM video_analysis_jobs WHERE id = ?', [(int) $existing['id']]);
    }
    $rec = mam_va_recording_of((string) ($sub['artifact_url'] ?? ''));
    $reason = mam_va_refusal($studentId);
    if ($reason === null && !$rec) $reason = 'no_recording';
    if ($reason === null && $rec['bytes'] > mam_va_max_mb() * 1048576) $reason = 'too_large';
    $dur = isset($clean['duration_s']) && is_numeric($clean['duration_s']) ? (float) $clean['duration_s'] : null;
    if ($reason === null && $dur !== null && $dur > mam_va_max_minutes() * 60) $reason = 'too_long';
    // A skip is recorded once per submission and reason, so the console can say why.
    $prior = mam_db_row("SELECT * FROM video_analysis_jobs WHERE submission_id = ? AND status = 'skipped' AND skip_reason = ?", [$submissionId, (string) $reason]);
    if ($reason !== null && $prior) return $prior;
    $id = (int) mam_db_insert('video_analysis_jobs', [
        'student_id' => $studentId, 'submission_id' => $submissionId,
        'media_object_id' => $rec['media_object_id'] ?? null, 'take_key' => $rec['take_key'] ?? null,
        'source' => $rec['source'] ?? 'none', 'media_kind' => $rec['kind'] ?? null,
        'status' => $reason === null ? 'queued' : 'skipped', 'skip_reason' => $reason,
        'attempts' => 0, 'browser_measurements' => $clean ? json_encode($clean) : null,
        'created_at' => $ts, 'updated_at' => $ts,
    ]);
    mam_audit($reason === null ? 'video_analysis_queued' : 'video_analysis_skipped', 'submission', $submissionId, ['job' => $id, 'reason' => $reason]);
    return mam_db_row('SELECT * FROM video_analysis_jobs WHERE id = ?', [$id]);
}

/**
 * The nightly/minutely step: recent submissions with a stored recording and
 * no job yet. Never throws. Returns how many were looked at.
 */
function mam_va_enqueue_sweep(int $days = 3, ?int $now = null): int {
    if (!mam_va_enabled()) return 0;
    $n = 0;
    try {
        $since = gmdate('Y-m-d H:i:s', ($now ?? time()) - $days * 86400);
        foreach (mam_db_all("SELECT s.id FROM submissions s
                              WHERE s.submitted_at >= ? AND s.artifact_url IS NOT NULL
                                AND (s.artifact_url LIKE '/api/media/object%' OR s.artifact_url LIKE '/api/media/take%')
                                AND NOT EXISTS (SELECT 1 FROM video_analysis_jobs j WHERE j.submission_id = s.id)
                              ORDER BY s.id LIMIT 100", [$since]) as $r) {
            mam_va_queue_submission((int) $r['id'], [], $now); $n++;
        }
        // Signed-request nonces older than the window have done their job.
        mam_va_exec('DELETE FROM video_analysis_nonces WHERE seen_at < ?', [gmdate('Y-m-d H:i:s', ($now ?? time()) - 2 * MAM_VA_SIG_WINDOW)]);
    } catch (\Throwable $e) {
        mam_log('warn', 'video_analysis_sweep_failed', ['err' => $e->getMessage()]);
    }
    return $n;
}

/* ─── The worker's side: claim, fetch, result, fail, heartbeat ──────────── */

/**
 * Hand the next job to one worker, atomically. A job is claimable when it is
 * queued and its backoff has passed, or claimed by somebody whose lease ran
 * out (the worker died). The UPDATE names the status and lease it read, so two
 * workers racing for one job cannot both win: the loser's UPDATE matches no row
 * and it moves to the next candidate.
 */
function mam_va_claim(string $workerId, ?int $now = null): ?array {
    if (!mam_va_worker_id_ok($workerId)) throw new RuntimeException('bad_worker');
    $now = $now ?? time();
    $ts = gmdate('Y-m-d H:i:s', $now);
    $lease = gmdate('Y-m-d H:i:s', $now + mam_va_timeout_min() * 60);
    $cands = mam_db_all("SELECT id, status, lease_until, attempts, student_id FROM video_analysis_jobs
                          WHERE (status = 'queued' AND (next_attempt_at IS NULL OR next_attempt_at <= ?))
                             OR (status = 'claimed' AND lease_until < ?)
                          ORDER BY id LIMIT 10", [$ts, $ts]);
    foreach ($cands as $c) {
        $jid = (int) $c['id'];
        if ((int) $c['attempts'] >= mam_va_max_attempts()) {
            mam_va_exec("UPDATE video_analysis_jobs SET status = 'failed', error = 'gave up after repeated attempts', finished_at = ?, updated_at = ?
                          WHERE id = ? AND status = ?", [$ts, $ts, $jid, $c['status']]);
            continue;
        }
        // Consent is asked again at the moment the recording would leave.
        $why = mam_va_refusal((int) $c['student_id']);
        if ($why !== null) {
            mam_va_exec("UPDATE video_analysis_jobs SET status = 'skipped', skip_reason = ?, updated_at = ? WHERE id = ? AND status = ?",
                [$why === 'no_media_consent' ? 'consent_withdrawn' : $why, $ts, $jid, $c['status']]);
            continue;
        }
        // Test seam: lets a test make another worker win the race between the read above and the write below.
        if (isset($GLOBALS['__mam_va_between']) && is_callable($GLOBALS['__mam_va_between'])) { $cb = $GLOBALS['__mam_va_between']; unset($GLOBALS['__mam_va_between']); $cb($jid); }
        $sql = "UPDATE video_analysis_jobs SET status = 'claimed', claimed_by = ?, claimed_at = ?, lease_until = ?,
                       attempts = attempts + 1, updated_at = ?
                 WHERE id = ? AND status = ?";
        $args = [$workerId, $ts, $lease, $ts, $jid, $c['status']];
        // A dead worker's job is taken over only at the lease that was read: a second taker finds it changed.
        if ($c['status'] === 'claimed') { $sql .= ' AND lease_until = ?'; $args[] = (string) $c['lease_until']; }
        $st = mam_db()->prepare($sql);
        $st->execute($args);
        if ($st->rowCount() !== 1) continue;
        $job = mam_db_row('SELECT * FROM video_analysis_jobs WHERE id = ?', [$jid]);
        return mam_va_job_payload($job, $workerId, $now);
    }
    return null;
}

/** What the worker is told about one job — no name, no email, nothing about the child but the recording. */
function mam_va_job_payload(array $job, string $workerId, int $now): array {
    $fetch = mam_va_fetch_url($job, $workerId, $now);
    return [
        'job_id' => (int) $job['id'],
        'kind' => (string) ($job['media_kind'] ?? 'video'),
        'fetch' => $fetch,
        'limits' => ['max_minutes' => mam_va_max_minutes(), 'max_mb' => mam_va_max_mb(), 'timeout_min' => mam_va_timeout_min()],
        'transcribe' => mam_va_transcribe_for((int) $job['student_id']),
        'browser_measurements' => json_decode((string) ($job['browser_measurements'] ?? ''), true) ?: null,
        'attempt' => (int) $job['attempts'],
    ];
}

/**
 * A link to the recording that lasts at most ten minutes: a presigned GET on
 * the bucket, or this host's own signed fetch route for a file kept here.
 */
function mam_va_fetch_url(array $job, string $workerId, int $now): array {
    $exp = $now + MAM_VA_FETCH_TTL;
    if ($job['source'] === 'media' && $job['media_object_id']) {
        $o = mam_db_row('SELECT * FROM media_objects WHERE id = ?', [(int) $job['media_object_id']]);
        if ($o && $o['provider'] === 'bucket' && function_exists('mam_media_read_url')) {
            $u = mam_media_read_url($o);
            if ($u) return ['url' => $u, 'expires_at' => $exp, 'via' => 'bucket'];
        }
    }
    $base = rtrim((string) mam_env('APP_URL', 'https://academy.mamcentre.org'), '/');
    return ['url' => $base . '/api/worker/video/fetch?job=' . (int) $job['id'] . '&w=' . rawurlencode($workerId)
        . '&t=' . mam_va_fetch_token((int) $job['id'], $workerId, $exp), 'expires_at' => $exp, 'via' => 'host'];
}

/** The local file behind a job, for the signed fetch route. Only while that worker holds it. */
function mam_va_local_file(int $jobId, string $workerId): ?array {
    $j = mam_db_row("SELECT * FROM video_analysis_jobs WHERE id = ? AND status = 'claimed' AND claimed_by = ?", [$jobId, $workerId]);
    if (!$j) return null;
    if ($j['source'] === 'take' && $j['take_key']) {
        $p = mam_take_path((string) $j['take_key']);
        return $p && is_file($p) ? ['path' => $p, 'type' => (string) (mam_take_mime((string) $j['take_key']) ?? 'application/octet-stream')] : null;
    }
    if ($j['source'] === 'media' && $j['media_object_id']) {
        $o = mam_db_row("SELECT * FROM media_objects WHERE id = ? AND provider = 'local' AND status = 'uploaded'", [(int) $j['media_object_id']]);
        $p = $o ? mam_media_local_path((string) $o['object_key']) : null;
        return $p && is_file($p) ? ['path' => $p, 'type' => (string) $o['content_type']] : null;
    }
    return null;
}

/**
 * The first key path in a result that names a score, mark, band, grade, rating,
 * rank or points — or null. The whole result is refused when there is one: the
 * worker does not get to put a number on a child, however it is labelled.
 */
function mam_va_score_like_path($v, string $at = ''): ?string {
    if (!is_array($v)) return null;
    foreach ($v as $k => $x) {
        $p = $at === '' ? (string) $k : $at . '.' . $k;
        if (is_string($k) && preg_match('/(^|[_-])(score|scores|scored|mark|marks|marking|grade|grades|grading|band|bands|rating|ratings|rank|ranking|points|pass|fail|verdict)([_-]|$)/i', $k)) return $p;
        if (is_string($k) && preg_match('/^(score|mark|grade|band|rating|rank)/i', $k)) return $p;
        $deep = mam_va_score_like_path($x, $p);
        if ($deep !== null) return $deep;
    }
    return null;
}

/** One observation, cleaned, or null when it is not one. */
function mam_va_clean_observation($o): ?array {
    if (!is_array($o)) return null;
    $text = trim((string) ($o['observation'] ?? ''));
    if ($text === '') return null;
    $num = static fn($x) => is_numeric($x) && (float) $x >= 0 && (float) $x < 86400 ? round((float) $x, 2) : null;
    return [
        'observation' => mb_substr($text, 0, MAM_VA_OBS_LEN),
        'where'       => mb_substr(trim((string) ($o['where'] ?? '')), 0, 80),
        'suggestion'  => mb_substr(trim((string) ($o['suggestion'] ?? '')), 0, MAM_VA_OBS_LEN),
        'start_s'     => $num($o['start_s'] ?? null),
        'end_s'       => $num($o['end_s'] ?? null),
    ];
}

/**
 * Store a worker's result. The worker must hold the job. Refused whole for a
 * score-like field. A transcript is screened and then DROPPED — never stored;
 * a safeguarding hit (in the transcript or in any observation) goes to the
 * officer and the job keeps no observation text at all.
 * Returns ['status' => 'done', 'held' => bool].
 */
function mam_va_result(string $workerId, int $jobId, array $in, ?int $now = null): array {
    $now = $now ?? time(); $ts = gmdate('Y-m-d H:i:s', $now);
    $job = mam_db_row("SELECT * FROM video_analysis_jobs WHERE id = ? AND status = 'claimed' AND claimed_by = ?", [$jobId, $workerId]);
    if (!$job) throw new RuntimeException('not_your_job');
    $allowed = ['measurements', 'observations', 'tool_versions', 'transcript', 'duration_s'];
    foreach (array_keys($in) as $k) if (!in_array($k, $allowed, true)) throw new RuntimeException('unexpected_field:' . $k);
    $bad = mam_va_score_like_path($in);
    if ($bad !== null) {
        mam_audit('video_analysis_score_refused', 'video_analysis_job', $jobId, ['field' => $bad, 'worker' => $workerId]);
        throw new RuntimeException('score_like_field:' . $bad);
    }
    $obs = [];
    foreach (array_slice((array) ($in['observations'] ?? []), 0, MAM_VA_MAX_OBS) as $o) { $c = mam_va_clean_observation($o); if ($c) $obs[] = $c; }
    $meas = mam_va_clean_measurements($in['measurements'] ?? []);
    $tools = mam_va_clean_measurements($in['tool_versions'] ?? []);

    $held = false;
    $screen = (string) ($in['transcript'] ?? '');
    foreach ($obs as $o) $screen .= "\n" . $o['observation'] . "\n" . $o['suggestion'];
    if ($screen !== '' && function_exists('mam_lesson_safeguarding_hit') && mam_lesson_safeguarding_hit($screen)) {
        $held = true;
        $obs = [];
        if (function_exists('mam_sg_auto')) mam_sg_auto((int) $job['student_id'], 'analysis', $jobId, 'wellbeing', 'Words in a recorded performance were held for you to listen to.');
    }
    $n = mam_va_exec("UPDATE video_analysis_jobs SET status = 'done', measurements = ?, observations = ?, tool_versions = ?,
                              safeguarding_held = ?, error = NULL, finished_at = ?, updated_at = ?, lease_until = NULL
                        WHERE id = ? AND status = 'claimed' AND claimed_by = ?",
        [json_encode($meas), json_encode($obs), json_encode($tools), $held ? 1 : 0, $ts, $ts, $jobId, $workerId]);
    if (!$n) throw new RuntimeException('not_your_job');
    mam_va_exec('UPDATE video_analysis_workers SET jobs_done = jobs_done + 1, last_seen_at = ? WHERE worker_id = ?', [$ts, $workerId]);
    mam_audit('video_analysis_done', 'video_analysis_job', $jobId, ['observations' => count($obs), 'held' => $held]);
    return ['status' => 'done', 'held' => $held];
}

/** The worker could not finish. Back to the queue with a growing wait, or failed for good. */
function mam_va_fail(string $workerId, int $jobId, string $error, ?int $now = null): array {
    $now = $now ?? time(); $ts = gmdate('Y-m-d H:i:s', $now);
    $job = mam_db_row("SELECT * FROM video_analysis_jobs WHERE id = ? AND status = 'claimed' AND claimed_by = ?", [$jobId, $workerId]);
    if (!$job) throw new RuntimeException('not_your_job');
    $err = mb_substr(preg_replace('/\s+/', ' ', $error), 0, 300);
    if ((int) $job['attempts'] >= mam_va_max_attempts()) {
        mam_va_exec("UPDATE video_analysis_jobs SET status = 'failed', error = ?, finished_at = ?, updated_at = ?, lease_until = NULL WHERE id = ?", [$err, $ts, $ts, $jobId]);
        return ['status' => 'failed'];
    }
    $wait = 60 * (2 ** max(0, (int) $job['attempts'] - 1));       // 1, 2, 4 … minutes
    mam_va_exec("UPDATE video_analysis_jobs SET status = 'queued', error = ?, next_attempt_at = ?, claimed_by = NULL, lease_until = NULL, updated_at = ?
                  WHERE id = ?", [$err, gmdate('Y-m-d H:i:s', $now + $wait), $ts, $jobId]);
    return ['status' => 'queued', 'retry_in_s' => $wait];
}

/** A worker says it is alive. Nothing about the machine but a version and a label. */
function mam_va_heartbeat(string $workerId, array $in, ?int $now = null): array {
    if (!mam_va_worker_id_ok($workerId)) throw new RuntimeException('bad_worker');
    $ts = gmdate('Y-m-d H:i:s', $now ?? time());
    $ver = mb_substr(preg_replace('/[^\w .:+-]/', '', (string) ($in['version'] ?? '')), 0, 40);
    $tools = mam_va_clean_measurements($in['tools'] ?? []);
    $err = isset($in['last_error']) ? mb_substr((string) $in['last_error'], 0, 300) : null;
    $row = mam_db_row('SELECT id FROM video_analysis_workers WHERE worker_id = ?', [$workerId]);
    if ($row) {
        mam_db_update('video_analysis_workers', ['last_seen_at' => $ts, 'version' => $ver, 'tools' => json_encode($tools), 'last_error' => $err], ['id' => (int) $row['id']]);
    } else {
        mam_db_insert('video_analysis_workers', ['worker_id' => $workerId, 'first_seen_at' => $ts, 'last_seen_at' => $ts,
            'version' => $ver, 'tools' => json_encode($tools), 'jobs_done' => 0, 'last_error' => $err]);
    }
    $q = (int) (mam_db_row("SELECT COUNT(*) AS n FROM video_analysis_jobs WHERE status = 'queued'")['n'] ?? 0);
    return ['ok' => true, 'queued' => $q, 'enabled' => mam_va_enabled(), 'poll_s' => $q > 0 ? 5 : 60];
}

/* ─── Reading it back ───────────────────────────────────────────────────── */

/** System health: workers heard from, and the queue by status. */
function mam_va_health(?int $now = null): array {
    $now = $now ?? time();
    $workers = [];
    try {
        foreach (mam_db_all('SELECT * FROM video_analysis_workers ORDER BY last_seen_at DESC LIMIT 10') as $w) {
            $age = $now - (int) strtotime((string) $w['last_seen_at'] . ' UTC');
            $workers[] = ['worker_id' => (string) $w['worker_id'], 'version' => (string) $w['version'], 'last_seen_at' => (string) $w['last_seen_at'],
                          'age_s' => $age, 'alive' => $age <= MAM_VA_WORKER_ALIVE, 'jobs_done' => (int) $w['jobs_done'],
                          'tools' => json_decode((string) ($w['tools'] ?? ''), true) ?: [], 'last_error' => $w['last_error']];
        }
    } catch (\Throwable $e) {}
    $q = array_fill_keys(MAM_VA_STATUSES, 0);
    try {
        foreach (mam_db_all('SELECT status, COUNT(*) AS n FROM video_analysis_jobs GROUP BY status') as $r) $q[(string) $r['status']] = (int) $r['n'];
    } catch (\Throwable $e) {}
    return ['enabled' => mam_va_enabled(), 'configured' => mam_va_configured(), 'host' => mam_va_host(),
            'transcribe' => mam_va_transcribe_setting(), 'workers' => $workers,
            'alive' => (bool) array_filter($workers, static fn($w) => $w['alive']), 'queue' => $q];
}

/**
 * The teacher's panel for one submission: the latest job, its observations and
 * the tools that produced them. The caller has already decided the viewer may
 * mark this submission. Students and guardians get null unless the academy
 * chose otherwise.
 */
function mam_va_for_submission(int $submissionId, string $viewerRole = 'instructor'): ?array {
    if ($viewerRole !== 'instructor' && $viewerRole !== 'admin' && !mam_va_show_student()) return null;
    $j = mam_db_row('SELECT * FROM video_analysis_jobs WHERE submission_id = ? ORDER BY id DESC', [$submissionId]);
    if (!$j) return null;
    return [
        'status'       => (string) $j['status'],
        'reason'       => $j['skip_reason'] ? (MAM_VA_REASON_WORDS[(string) $j['skip_reason']] ?? (string) $j['skip_reason']) : null,
        'observations' => $j['status'] === 'done' ? (json_decode((string) ($j['observations'] ?? ''), true) ?: []) : [],
        'held'         => (bool) $j['safeguarding_held'],
        'tools'        => json_decode((string) ($j['tool_versions'] ?? ''), true) ?: [],
        'finished_at'  => $j['finished_at'],
        'notice'       => MAM_VA_NOTICE,
    ];
}

/* ─── The console's settings block ──────────────────────────────────────── */

const MAM_VA_SETTING_KEYS = ['video_analysis_enabled', 'video_analysis_worker_host', 'video_analysis_transcribe', 'video_analysis_show_student',
                             'video_analysis_max_minutes', 'video_analysis_max_mb', 'video_analysis_job_timeout_min', 'video_analysis_max_attempts'];

/** What the Settings card shows. The secret is never included — only whether it is set. */
function mam_va_settings_view(): array {
    $v = [];
    foreach (MAM_VA_SETTING_KEYS as $k) $v[$k] = (string) mam_setting_or_default($k, '');
    $proc = MAM_VA_HOSTS[mam_va_host()] ?? null;
    return ['values' => $v, 'has_secret' => mam_va_configured(),
            'bucket' => function_exists('mam_bucket_configured') && mam_bucket_configured(),
            'host_dpa' => $proc === null ? true : mam_va_dpa_on_file($proc), 'host_processor' => $proc,
            'groq_dpa' => mam_va_dpa_on_file('groq'), 'r2_dpa' => mam_va_dpa_on_file('cloudflare_r2'),
            'health' => mam_va_health()];
}

/**
 * Save the block, validated whole: nothing is written unless every field is
 * acceptable. Each change is audited from → to. Throws RuntimeException('va_invalid:<key>').
 */
function mam_va_settings_save(array $in, ?int $by): array {
    $want = [];
    $bool = static fn($x) => in_array((string) $x, ['1', 'on', 'true'], true) ? '1' : '0';
    $want['video_analysis_enabled'] = $bool($in['video_analysis_enabled'] ?? '0');
    $want['video_analysis_show_student'] = $bool($in['video_analysis_show_student'] ?? '0');
    $host = (string) ($in['video_analysis_worker_host'] ?? 'oracle');
    if (!array_key_exists($host, MAM_VA_HOSTS)) throw new RuntimeException('va_invalid:video_analysis_worker_host');
    $want['video_analysis_worker_host'] = $host;
    $tr = (string) ($in['video_analysis_transcribe'] ?? 'local');
    if (!in_array($tr, MAM_VA_TRANSCRIBE, true)) throw new RuntimeException('va_invalid:video_analysis_transcribe');
    $want['video_analysis_transcribe'] = $tr;
    foreach (['video_analysis_max_minutes' => [1, 60], 'video_analysis_max_mb' => [5, 2000],
              'video_analysis_job_timeout_min' => [5, 120], 'video_analysis_max_attempts' => [1, 10]] as $k => [$lo, $hi]) {
        $x = trim((string) ($in[$k] ?? ''));
        if (!preg_match('/^\d{1,4}$/', $x) || (int) $x < $lo || (int) $x > $hi) throw new RuntimeException('va_invalid:' . $k);
        $want[$k] = (string) (int) $x;
    }
    if ($want['video_analysis_enabled'] === '1' && !mam_va_configured()) throw new RuntimeException('va_invalid:needs_secret');
    $changed = [];
    foreach ($want as $k => $v) {
        $was = (string) mam_setting_or_default($k, '');
        if ($was === $v) continue;
        mam_setting_set($k, $v);
        $changed[$k] = ['from' => $was, 'to' => $v];
    }
    if ($changed) mam_audit('video_analysis_settings', 'setting', 0, ['by' => $by, 'changed' => $changed]);
    return ['changed' => $changed];
}

/** A refusal code from the save, as a sentence for the flash. */
function mam_va_refusal_words(string $code): string {
    if ($code === 'va_invalid:needs_secret') return 'Set up the worker secret first — analysis cannot be switched on without one.';
    if (str_starts_with($code, 'va_invalid:')) return 'That value is not allowed for ' . str_replace(['va_invalid:', 'video_analysis_', '_'], ['', '', ' '], $code) . '.';
    return 'Could not save the video analysis settings.';
}
