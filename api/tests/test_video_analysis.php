<?php
/**
 * Video analysis (learning/lib/video-analysis.php, schema v120): observations
 * for a teacher, NEVER a score. Every assertion pins one of the owner's rules:
 * analysis only, consent first, nothing leaves without an agreement on file,
 * signed and replay-proof worker requests, an atomic claim, a result that
 * cannot carry a number about the child, the safeguarding route, the
 * processor register, the ROPA purpose and the retention entry.
 */
declare(strict_types=1);

$VA_t = gmdate('YmdHis') . random_int(100, 999);
$VA_root = dirname(__DIR__, 2);
// The module's CODE, comments stripped: what it says about other tables in prose is not a write.
$VA_lib = implode('', array_map(static fn($t) => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t,
    token_get_all((string) file_get_contents($VA_root . '/api/modules/learning/lib/video-analysis.php'))));
$VA_user = static fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "va.$tag.$VA_t@test.local", 'name' => ucfirst($tag) . ' Video',
    'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$VA_set = static function (array $kv): void { foreach ($kv as $k => $v) mam_setting_set($k, (string) $v); };
$VA_defaults = ['video_analysis_enabled' => '0', 'video_analysis_worker_host' => 'oracle', 'video_analysis_transcribe' => 'local',
                'video_analysis_show_student' => '0', 'video_analysis_max_attempts' => '3', 'video_analysis_job_timeout_min' => '20',
                'video_analysis_max_minutes' => '15', 'video_analysis_max_mb' => '300'];
$VA_set($VA_defaults);
$VA_secret = str_repeat('k', 40);

$VA_kid = $VA_user('kid', 'student');
$VA_teacher = $VA_user('teacher', 'instructor');
$VA_asg = (int) mam_db_insert('assignments', ['student_id' => $VA_kid, 'author_id' => $VA_teacher, 'title' => 'Scales', 'status' => 'open']);
$VA_media = static function (int $owner) use ($VA_t): int {
    return (int) mam_db_insert('media_objects', ['object_key' => 'mam/take/2026/12/' . substr(hash('sha256', $VA_t . $owner . random_int(1, 1000000000)), 0, 24) . '.mp4',
        'owner_id' => $owner, 'purpose' => 'take', 'kind' => 'video', 'content_type' => 'video/mp4', 'bytes' => 5000000,
        'provider' => 'local', 'status' => 'uploaded', 'original_name' => 'piece.mp4', 'created_at' => gmdate('Y-m-d H:i:s')]);
};
$VA_sub = static function (string $url) use ($VA_asg, $VA_kid): int {
    return (int) mam_db_insert('submissions', ['assignment_id' => $VA_asg, 'student_id' => $VA_kid, 'artifact_url' => $url, 'artifact_kind' => 'video']);
};

t_group('video analysis — the schema has no room for a score, and the module writes only its own tables');

$VA_cols = mam_db_driver() === 'mysql'
    ? array_column(mam_db_all("SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'video_analysis_jobs'"), 'name')
    : array_column(mam_db_all('PRAGMA table_info(video_analysis_jobs)'), 'name');
t_ok(count($VA_cols) > 10, 'video_analysis_jobs exists (v120)');
t_eq(array_values(array_filter($VA_cols, static fn($c) => preg_match('/score|mark|band|grade|rating|rank|points|level|pass|fail/i', (string) $c))), [],
    'no score, mark, band, grade, rating, rank or points column — there is nowhere to put a number on a child');
t_ok(!in_array('transcript', $VA_cols, true), 'and no transcript column: speech is screened, never stored');
preg_match_all("/(?:INSERT INTO|UPDATE|DELETE FROM)\\s+(\\w+)|mam_db_(?:insert|update)\\('(\\w+)'/", $VA_lib, $VA_m);
$VA_written = array_unique(array_filter(array_merge($VA_m[1], $VA_m[2])));
t_eq(array_values(array_filter($VA_written, static fn($t) => !str_starts_with($t, 'video_analysis_'))), [],
    'every table the module writes is its own (' . implode(', ', $VA_written) . ') — never marks, rubrics, results or assessments');
t_ok(!preg_match('/submission_reviews|rubric_scores|marking_marks|\bresults\b|assessment_marks/', $VA_lib), 'it does not even name a marks table');

t_group('video analysis — the gates: off by default, a secret, a recorded yes, an agreement for a child');

$VA_s1 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
t_eq(mam_va_enabled(), false, 'off by default');
t_eq(mam_va_queue_submission($VA_s1)['skip_reason'], 'disabled', 'switched off: skipped, with the reason, and nothing queued');
$VA_set(['video_analysis_enabled' => '1']);
$GLOBALS['__mam_va_secret'] = '';
$VA_s2 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
t_eq(mam_va_queue_submission($VA_s2)['skip_reason'], 'worker_not_configured', 'no worker secret: skipped');
$GLOBALS['__mam_va_secret'] = $VA_secret;
$VA_s3 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
t_eq(mam_va_queue_submission($VA_s3)['skip_reason'], 'no_media_consent', 'no recorded yes to media consent: skipped (default deny)');
mam_consent_set($VA_kid, ['media' => false]);
$VA_s3b = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
t_eq(mam_va_queue_submission($VA_s3b)['skip_reason'], 'no_media_consent', 'a recorded NO is a no');
mam_consent_set($VA_kid, ['media' => true]);
$VA_s4 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
t_ok(mam_va_is_minor($VA_kid), 'no birth date on file counts as a child');
t_eq(mam_va_queue_submission($VA_s4)['skip_reason'], 'host_dpa_missing', 'a child\'s recording does not go to the worker\'s host without its agreement on file');
mam_dp_processor_save('oracle_cloud', ['dpa_signed_on' => '2026-12-01', 'dpa_reference' => 'test']);
$VA_s5 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
$VA_j5 = mam_va_queue_submission($VA_s5, ['duration_s' => 92.5, 'onsets_s' => [0.1, 0.6], 'notes' => '<b>x</b>']);
t_eq($VA_j5['status'], 'queued', 'consent yes + agreement on file: queued');
t_eq(json_decode((string) $VA_j5['browser_measurements'], true)['duration_s'] ?? null, 92.5, 'the browser\'s measurements ride with the job');
t_eq(mam_va_queue_submission($VA_s5)['id'], $VA_j5['id'], 'queueing twice gives the same job back');
$VA_s6 = $VA_sub('https://youtube.com/watch?v=x');
t_eq(mam_va_queue_submission($VA_s6)['skip_reason'], 'no_recording', 'an outside link is never fetched or sent anywhere');
$VA_s7 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
t_eq(mam_va_queue_submission($VA_s7, ['duration_s' => 16 * 60])['skip_reason'], 'too_long', 'longer than the limit: skipped');

t_group('video analysis — signed worker requests: HMAC, a five-minute window, and each nonce once');

$VA_now = time();
$VA_body = '{"worker":"w-test-1"}';
$VA_nonce = bin2hex(random_bytes(12));
$VA_sig = mam_va_sign($VA_now, $VA_nonce, 'claim', $VA_body);
mam_va_verify('claim', $VA_body, (string) $VA_now, $VA_nonce, $VA_sig, $VA_now);
t_ok(true, 'a correctly signed request is accepted');
t_throws(fn() => mam_va_verify('claim', $VA_body, (string) $VA_now, $VA_nonce, $VA_sig, $VA_now), 'replay', 'the same request a second time is a replay');
$VA_n2 = bin2hex(random_bytes(12));
t_throws(fn() => mam_va_verify('claim', '{"worker":"w-test-2"}', (string) $VA_now, $VA_n2, mam_va_sign($VA_now, $VA_n2, 'claim', $VA_body), $VA_now),
    'bad_signature', 'a changed body breaks the signature');
$VA_n3 = bin2hex(random_bytes(12));
t_throws(fn() => mam_va_verify('result', $VA_body, (string) $VA_now, $VA_n3, mam_va_sign($VA_now, $VA_n3, 'claim', $VA_body), $VA_now),
    'bad_signature', 'a signature for one action does not work for another');
$VA_n4 = bin2hex(random_bytes(12)); $VA_old = $VA_now - 600;
t_throws(fn() => mam_va_verify('claim', $VA_body, (string) $VA_old, $VA_n4, mam_va_sign($VA_old, $VA_n4, 'claim', $VA_body), $VA_now), 'stale', 'ten minutes old is too old');
$VA_n5 = bin2hex(random_bytes(12));
t_throws(fn() => mam_va_verify('claim', $VA_body, (string) $VA_now, $VA_n5, mam_va_sign($VA_now, $VA_n5, 'claim', $VA_body, str_repeat('z', 40)), $VA_now),
    'bad_signature', 'the wrong secret is refused');

t_group('video analysis — a claim is atomic, leased, and asks consent again');

mam_db_update('video_analysis_jobs', ['status' => 'skipped', 'skip_reason' => 'test_cleared'], ['status' => 'queued']);   // only this test's job
mam_db_update('video_analysis_jobs', ['status' => 'queued', 'skip_reason' => null], ['id' => (int) $VA_j5['id']]);
$VA_ca = mam_va_claim('w-alpha');
t_eq($VA_ca['job_id'] ?? null, (int) $VA_j5['id'], 'the first worker gets the job');
t_eq(mam_va_claim('w-beta'), null, 'a second worker gets nothing — one job, one holder');
t_ok(!array_intersect(array_keys($VA_ca), ['student_id', 'student_name', 'email', 'name']), 'the worker is told nothing about the child but the recording');
t_eq($VA_ca['transcribe'], 'local', 'transcription stays on the worker by default');
mam_db_update('video_analysis_jobs', ['lease_until' => gmdate('Y-m-d H:i:s', time() - 5)], ['id' => (int) $VA_j5['id']]);
$VA_cb = mam_va_claim('w-beta');
t_eq($VA_cb['job_id'] ?? null, (int) $VA_j5['id'], 'a job whose lease ran out is taken over');
t_eq($VA_cb['attempt'], 2, '…as a second attempt');
t_throws(fn() => mam_va_result('w-alpha', (int) $VA_j5['id'], ['observations' => []]), 'not_your_job', 'the worker that lost the lease can no longer post a result');
$VA_cnt = (int) mam_db_row("SELECT COUNT(*) AS n FROM video_analysis_jobs WHERE id = ? AND status = 'claimed' AND claimed_by = 'w-beta'", [(int) $VA_j5['id']])['n'];
t_eq($VA_cnt, 1, 'exactly one holder at a time');

// A real race: worker B claims the job between worker A's read and A's write. A must lose cleanly.
mam_va_result('w-beta', (int) $VA_j5['id'], ['observations' => []]);
$VA_sr = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
$VA_jr = mam_va_queue_submission($VA_sr);
$VA_won = null;
$GLOBALS['__mam_va_between'] = function () use (&$VA_won) { $VA_won = mam_va_claim('w-racer-b'); };
$VA_lost = mam_va_claim('w-racer-a');
t_eq($VA_won['job_id'] ?? null, (int) $VA_jr['id'], 'in a race, the worker that writes first holds the job');
t_eq($VA_lost, null, '…and the one that read first but wrote second gets nothing, rather than both holding it');
t_eq(mam_db_row('SELECT claimed_by, attempts FROM video_analysis_jobs WHERE id = ?', [(int) $VA_jr['id']]), ['claimed_by' => 'w-racer-b', 'attempts' => 1],
    'one holder, one attempt counted');
mam_va_result('w-racer-b', (int) $VA_jr['id'], ['observations' => []]);
mam_db_update('video_analysis_jobs', ['status' => 'claimed', 'claimed_by' => 'w-beta'], ['id' => (int) $VA_j5['id']]);

// Consent withdrawn after queueing stops the job at the claim.
$VA_s8 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
$VA_j8 = mam_va_queue_submission($VA_s8);
mam_consent_set($VA_kid, ['media' => false]);
t_eq(mam_va_claim('w-gamma'), null, 'consent withdrawn before the claim: nothing is handed out');
t_eq(mam_db_row('SELECT skip_reason FROM video_analysis_jobs WHERE id = ?', [(int) $VA_j8['id']])['skip_reason'], 'consent_withdrawn', '…and the job says why');
mam_consent_set($VA_kid, ['media' => true]);

t_group('video analysis — a fetch link lasts ten minutes, and only for the worker holding the job');

$GLOBALS['__mam_bucket_cfg_mock'] = ['endpoint' => 'https://acct.r2.cloudflarestorage.com', 'bucket' => 'b', 'access_key' => 'AK', 'secret_key' => 'SK'];
$VA_bm = $VA_media($VA_kid);
mam_db_update('media_objects', ['provider' => 'bucket'], ['id' => $VA_bm]);
$VA_fb = mam_va_fetch_url(['id' => 1, 'source' => 'media', 'media_object_id' => $VA_bm], 'w-beta', time());
t_ok($VA_fb['via'] === 'bucket' && str_contains($VA_fb['url'], 'X-Amz-Expires=600'), 'a bucket file: a presigned GET that dies in ten minutes');
unset($GLOBALS['__mam_bucket_cfg_mock']);
$VA_fl = mam_va_fetch_url(['id' => (int) $VA_j5['id'], 'source' => 'media', 'media_object_id' => $VA_media($VA_kid)], 'w-beta', time());
t_ok($VA_fl['via'] === 'host' && str_contains($VA_fl['url'], '/api/worker/video/fetch?job='), 'a file on this host: the signed fetch route');
preg_match('/&t=([^&]+)/', $VA_fl['url'], $VA_tm);
t_ok(mam_va_fetch_token_ok(urldecode($VA_tm[1]), (int) $VA_j5['id'], 'w-beta'), 'the token opens it for that worker');
t_ok(!mam_va_fetch_token_ok(urldecode($VA_tm[1]), (int) $VA_j5['id'], 'w-alpha'), '…and not for another');
t_ok(!mam_va_fetch_token_ok(urldecode($VA_tm[1]), (int) $VA_j5['id'], 'w-beta', time() + 700), '…and not after ten minutes');
t_ok(!mam_va_fetch_token_ok(mam_va_fetch_token((int) $VA_j5['id'], 'w-beta', time() + 3600), (int) $VA_j5['id'], 'w-beta'), 'a token minted for longer than ten minutes is refused');

t_group('video analysis — a result can never carry a score; observations are kept, a transcript is not');

$VA_jid = (int) $VA_j5['id'];
t_throws(fn() => mam_va_result('w-beta', $VA_jid, ['score' => 7]), 'unexpected_field:score', 'a top-level score is refused');
t_throws(fn() => mam_va_result('w-beta', $VA_jid, ['measurements' => ['tempo' => ['stability_score' => 0.8]]]), 'score_like_field:measurements.tempo.stability_score',
    'a score hidden in the measurements is refused');
t_throws(fn() => mam_va_result('w-beta', $VA_jid, ['observations' => [['observation' => 'x', 'band' => 'Merit']]]), 'score_like_field:observations.0.band', 'a band on an observation is refused');
t_throws(fn() => mam_va_result('w-beta', $VA_jid, ['observations' => [['observation' => 'x', 'grade' => 'B']]]), 'score_like_field:observations.0.grade', 'so is a grade');
t_eq(mam_db_row('SELECT status FROM video_analysis_jobs WHERE id = ?', [$VA_jid])['status'], 'claimed', 'a refused result stores nothing');
$VA_r = mam_va_result('w-beta', $VA_jid, [
    'measurements' => ['tempo_bpm' => 96.2, 'tempo_cv' => 0.07, 'pitch_drift_cents' => 18.5],
    'observations' => [['observation' => 'The tempo pushes ahead in the second phrase.', 'where' => 'bars 9–12', 'suggestion' => 'Practise it with the metronome at 80.', 'start_s' => 21.5, 'end_s' => 30],
                       ['observation' => str_repeat('a', 900), 'where' => '', 'suggestion' => '']],
    'tool_versions' => ['librosa' => '0.10.2', 'basic_pitch' => '0.4.0'],
    'transcript' => 'And now I will play the scale of G major.',
]);
t_eq($VA_r, ['status' => 'done', 'held' => false], 'a clean result is stored');
$VA_row = mam_db_row('SELECT * FROM video_analysis_jobs WHERE id = ?', [$VA_jid]);
$VA_obs = json_decode((string) $VA_row['observations'], true);
t_eq(count($VA_obs), 2, 'both observations kept');
t_eq(mb_strlen($VA_obs[1]['observation']), MAM_VA_OBS_LEN, 'an over-long observation is cut, not stored whole');
t_ok(!str_contains(json_encode($VA_row), 'scale of G major'), 'the transcript is nowhere in the stored row');

t_group('video analysis — words that read as a child at risk go to the officer, and no observation is kept');

$VA_s9 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
$VA_j9 = mam_va_queue_submission($VA_s9);
mam_db_update('video_analysis_jobs', ['status' => 'skipped'], ['status' => 'queued']);
mam_db_update('video_analysis_jobs', ['status' => 'queued'], ['id' => (int) $VA_j9['id']]);
$VA_c9 = mam_va_claim('w-delta');
$VA_before = (int) mam_db_row("SELECT COUNT(*) AS n FROM safeguarding_concerns WHERE about_id = ?", [$VA_kid])['n'];
$VA_r9 = mam_va_result('w-delta', (int) $VA_c9['job_id'], ['observations' => [['observation' => 'Steady pulse.']], 'transcript' => 'my uncle hits me when I play wrong']);
t_eq($VA_r9['held'], true, 'the hit is held');
$VA_row9 = mam_db_row('SELECT * FROM video_analysis_jobs WHERE id = ?', [(int) $VA_c9['job_id']]);
t_eq(json_decode((string) $VA_row9['observations'], true), [], 'no observation text is kept for that recording');
t_ok(!str_contains(json_encode($VA_row9), 'uncle'), 'and none of the words');
t_ok((int) mam_db_row("SELECT COUNT(*) AS n FROM safeguarding_concerns WHERE about_id = ?", [$VA_kid])['n'] + (int) mam_db_row("SELECT COUNT(*) AS n FROM safeguarding_notes WHERE body LIKE 'Also held: analysis%'")['n'] > $VA_before,
    'the safeguarding officer has it in their queue');
t_eq(mam_va_for_submission($VA_s9)['held'], true, 'the teacher\'s panel says only that it was passed on');

t_group('video analysis — failures back off, then stop');

$VA_s10 = $VA_sub('/api/media/object?id=' . $VA_media($VA_kid));
$VA_j10 = mam_va_queue_submission($VA_s10);
mam_db_update('video_analysis_jobs', ['status' => 'skipped'], ['status' => 'queued']);
mam_db_update('video_analysis_jobs', ['status' => 'queued'], ['id' => (int) $VA_j10['id']]);
$VA_c10 = mam_va_claim('w-eps');
$VA_f1 = mam_va_fail('w-eps', (int) $VA_c10['job_id'], 'ffmpeg: no audio stream');
t_eq([$VA_f1['status'], $VA_f1['retry_in_s']], ['queued', 60], 'first failure: back in the queue after a minute');
t_eq(mam_va_claim('w-eps'), null, 'not claimable during the wait');
mam_db_update('video_analysis_jobs', ['attempts' => 3, 'status' => 'claimed', 'claimed_by' => 'w-eps', 'next_attempt_at' => null], ['id' => (int) $VA_j10['id']]);
t_eq(mam_va_fail('w-eps', (int) $VA_c10['job_id'], 'again')['status'], 'failed', 'after the last attempt it fails for good');

t_group('video analysis — the heartbeat and System health');

$VA_hb = mam_va_heartbeat('w-eps', ['version' => '1.0.0', 'tools' => ['ffmpeg' => '6.1']]);
t_ok($VA_hb['ok'] && isset($VA_hb['poll_s']), 'a heartbeat is answered with how soon to ask again');
$VA_h = mam_va_health();
t_ok($VA_h['alive'] && in_array('w-eps', array_column($VA_h['workers'], 'worker_id'), true), 'the worker shows as up');
t_ok(isset($VA_h['queue']['queued'], $VA_h['queue']['failed']), 'and the queue is counted by status');
t_throws(fn() => mam_va_heartbeat('bad worker id!', []), 'bad_worker', 'a worker id is a plain label');

t_group('video analysis — who sees the observations');

t_eq(mam_va_for_submission($VA_s5, 'student'), null, 'the student does not, by default');
t_eq(mam_va_for_submission($VA_s5, 'parent'), null, 'nor the guardian');
$VA_tv = mam_va_for_submission($VA_s5, 'instructor');
t_ok($VA_tv && count($VA_tv['observations']) === 2 && $VA_tv['notice'] === 'Suggestions for you. Nothing here is a mark.', 'the teacher does, with the notice');
t_ok(!preg_match('/score|mark"|band|grade/i', json_encode(array_keys($VA_tv))), 'the panel carries no score-like key');
$VA_set(['video_analysis_show_student' => '1']);
t_ok(mam_va_for_submission($VA_s5, 'student') !== null, 'the academy can choose to show the student');
$VA_set(['video_analysis_show_student' => '0']);
$VA_route = (string) file_get_contents($VA_root . '/api/routes/instructor/marking-sheet.php');
t_ok(str_contains($VA_route, "mam_va_for_submission(\$submissionId"), 'the marking sheet carries the panel');
t_ok(strpos($VA_route, "\$sheet['analysis']") > strpos($VA_route, "artifact_withheld"), '…after the audio-only rule has withheld the video, and the panel carries times, not the recording');
$VA_js = (string) file_get_contents($VA_root . '/assets/js/portal-instructor.js');
t_ok(str_contains($VA_js, 'Analysis (observations, not a mark)') && str_contains($VA_js, 'data-va-seek'), 'the teacher\'s panel is labelled and its times seek the sound');
t_ok(str_contains($VA_js, '<audio id="gradeAudio"'), 'the player is an <audio> element: sound only, no picture');
$VA_mk = (string) file_get_contents($VA_root . '/api/modules/learning/lib/marking.php');
t_ok(!str_contains($VA_mk, 'video_analysis') && !str_contains($VA_mk, 'mam_va_'), 'marking.php does not read the analysis — a mark is the teacher\'s alone');

t_group('video analysis — the data-protection register');

$VA_reg = mam_dp_processor_registry();
foreach (['cloudflare_r2', 'oracle_cloud', 'google_cloud', 'groq'] as $VA_k) t_ok(isset($VA_reg[$VA_k]), "$VA_k is a registered processor");
$VA_live = static function (string $k): ?array { foreach (mam_dp_processors() as $p) if ($p['key'] === $k) return $p; return null; };
t_ok($VA_live('oracle_cloud')['configured'] && !$VA_live('oracle_cloud')['gap'], 'Oracle: live while analysis is on, and not a gap once its agreement is on file');
t_ok(!$VA_live('groq')['configured'], 'Groq: not live while transcription is local');
$VA_set(['video_analysis_transcribe' => 'groq']);
t_ok($VA_live('groq')['configured'] && $VA_live('groq')['gap'], 'Groq chosen without an agreement: live AND a gap');
t_eq(mam_va_transcribe_for($VA_kid), 'local', '…and a recording still is not sent to it');
mam_dp_processor_save('groq', ['dpa_signed_on' => '2026-12-01']);
t_eq(mam_va_transcribe_for($VA_kid), 'groq', 'with its agreement on file, it may be used');
$VA_set(['video_analysis_transcribe' => 'local', 'video_analysis_worker_host' => 'google_cloud_run']);
t_ok($VA_live('google_cloud')['configured'] && !$VA_live('oracle_cloud')['configured'], 'the host probe follows the setting');
$VA_set(['video_analysis_worker_host' => 'oracle']);
$VA_p = mam_dp_purposes()['video_analysis'] ?? null;
t_ok($VA_p && $VA_p['purpose'] === 'Performance video analysis for teaching feedback', 'the ROPA names the purpose');
$VA_tables = mam_db_driver() === 'mysql'
    ? array_column(mam_db_all('SELECT TABLE_NAME AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 'n')
    : array_column(mam_db_all("SELECT name AS n FROM sqlite_master WHERE type = 'table'"), 'n');
t_eq(array_values(array_diff($VA_p['tables'], $VA_tables)), [], 'every table the purpose names exists');
$VA_ret = mam_dp_retention()['video_analysis'] ?? null;
t_ok($VA_ret && $VA_ret['table'] === 'video_analysis_jobs' && in_array($VA_ret['date'], $VA_cols, true), 'the retention schedule covers the jobs table by a real date column');
t_eq($VA_ret['action'], 'delete', '…as a delete, which is legal because nothing points at it (test_dataprotection.php checks the graph)');

t_group('video analysis — the console: one settings block, validated whole, deny-by-default actions');

$GLOBALS['__mam_va_secret'] = '';
t_throws(fn() => mam_va_settings_save(['video_analysis_enabled' => '1'] + $VA_defaults, null), 'va_invalid:needs_secret', 'cannot switch on without a worker secret');
$GLOBALS['__mam_va_secret'] = $VA_secret;
t_throws(fn() => mam_va_settings_save(['video_analysis_worker_host' => 'aws'] + $VA_defaults, null), 'va_invalid:video_analysis_worker_host', 'an unknown host is refused');
t_throws(fn() => mam_va_settings_save(['video_analysis_max_minutes' => '0'] + $VA_defaults, null), 'va_invalid:video_analysis_max_minutes', 'a zero limit is refused');
$VA_sv = mam_va_settings_save(['video_analysis_max_minutes' => '12'] + $VA_defaults, null);
t_eq($VA_sv['changed']['video_analysis_max_minutes']['to'] ?? null, '12', 'a good save writes and reports the change');
t_ok(isset(MAM_SETTINGS_OWN_BLOCK['Video analysis']), 'the generic settings form neither shows nor saves these keys');
$VA_admin = (string) file_get_contents($VA_root . '/admin/index.php');
t_ok(str_contains($VA_admin, "'video_analysis_save' => 'settings', 'video_analysis_secret' => 'settings'"), 'both console actions need the settings capability');
t_ok(!str_contains((string) json_encode(mam_va_settings_view()), $VA_secret), 'the settings view never carries the secret');
mam_setting_set('video_analysis_worker_secret', '');
$VA_new = mam_va_rotate_secret(7);
t_ok(strlen($VA_new) === 64 && mam_va_secret_reveal_take(8) === null, 'a new secret is shown only to the admin who made it');
mam_va_rotate_secret(7);
t_ok(mam_va_secret_reveal_take(7) !== null && mam_va_secret_reveal_take(7) === null, '…and only once');
mam_setting_set('video_analysis_worker_secret', '');

t_group('video analysis — a hand-in may be the student\'s own uploaded recording, and nobody else\'s');

$VA_mine = $VA_media($VA_kid);
$VA_theirs = $VA_media($VA_teacher);
$VA_okid = mam_lms_submit($VA_asg, $VA_kid, '/api/media/object?id=' . $VA_mine, ['artifact_kind' => 'video']);
t_ok($VA_okid > 0, 'the student\'s own recording is accepted');
t_eq(mam_db_row('SELECT scope_type, scope_id FROM media_objects WHERE id = ?', [$VA_mine]), ['scope_type' => 'student', 'scope_id' => $VA_kid],
    '…and attached to the student, so their teachers read it through the gated link');
t_throws(fn() => mam_lms_submit($VA_asg, $VA_kid, '/api/media/object?id=' . $VA_theirs, ['artifact_kind' => 'video']), 'invalid_url', 'another person\'s file is refused');
t_throws(fn() => mam_lms_submit($VA_asg, $VA_kid, '/api/media/object?id=' . $VA_mine . '&x=javascript:', []), 'invalid_url', 'only the exact address shape');

unset($GLOBALS['__mam_va_secret']);
$VA_set($VA_defaults);
foreach (['oracle_cloud', 'groq'] as $VA_k) { try { mam_db()->prepare('DELETE FROM dp_processors WHERE key_name = ?')->execute([$VA_k]); } catch (\Throwable $e) {} }
