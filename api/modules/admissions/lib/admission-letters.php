<?php
/**
 * Admission letters (2026-11-30 — schema v118).
 * ─────────────────────────────────────────────────────────────
 * The academy sends a tracked letter, on its letterhead, when it tells a
 * family about a place:
 *
 *   offer            when an offer is RELEASED to the family (decided and not
 *                    held, or released later) — it travels in the offer email,
 *                    linked and attached; never a second email
 *   place_confirmed  when the family ACCEPTS the offer (year-round), or when a
 *                    summer place is confirmed (a summer place takes no answer)
 *   award            a scholarship offer, only while the setting
 *                    letters_scholarship_awards is on (owner decision pending)
 *
 * The register (admission_letters) holds one row per letter. Its reference,
 * MAM/ADM/<year>/<NNNN>, is minted by compare-and-set from
 * admission_letter_series and never reused. The text issued is FROZEN in the
 * row (content_json, with its hash): changing the signatory, the settings or the
 * decision later never changes a letter already issued. A re-issue is a NEW
 * letter (new reference, version + 1) and the old one is marked superseded;
 * nothing is ever deleted. Revoking needs a reason and is audited.
 *
 * Tracking is advisory and says so: "viewed" is the family opening the tokened
 * hosted link in a browser (a request with browser fetch metadata — a mail
 * scanner or link prefetcher does not count); "downloaded" is the PDF fetched
 * through the same token. There is no tracking pixel in any email: pixels are
 * personal data the family did not agree to share, and they are unreliable
 * (image proxies open every message, blocked images open none).
 *
 * Authenticity: every letter prints a QR code and a short verify address,
 * /letter/verify?ref=…&c=…, where c is an HMAC of the reference under
 * mam_app_key() (never a default key). The public page says only valid /
 * superseded / withdrawn, the reference, the date, the learner's first name and
 * initial, and the programme (NDPA: nothing else).
 *
 * Every hook here is BEST-EFFORT: a letter failure never blocks a release or an
 * acceptance. It is logged, written to admission_events as letter_not_issued,
 * and the console card shows "Letter not issued — retry".
 */
declare(strict_types=1);

const MAM_LETTER_KINDS = ['offer' => 'Admission offer', 'place_confirmed' => 'Place confirmed', 'award' => 'Scholarship award'];

/** The derived states, in the words the console and the family read. */
const MAM_LETTER_STATES = [
    'issued' => 'Issued', 'delivered' => 'Emailed', 'viewed' => 'Viewed', 'accepted' => 'Accepted',
    'declined' => 'Declined', 'expired' => 'Expired', 'revoked' => 'Withdrawn', 'superseded' => 'Replaced',
];

const MAM_LETTER_CLOSING = 'Yours faithfully,';

/* ── References: minted, never reused ────────────────────────────────────── */

/** The series a letter issued on a (Lagos) day belongs to: MAM/ADM/<year>. */
function mam_letter_series(?string $today = null): string {
    return 'MAM/ADM/' . substr($today ?? mam_session_today(), 0, 4);
}

/**
 * Mint the next reference. The counter only goes up, and is claimed by
 * compare-and-set so two requests cannot take the same number on either
 * engine; the UNIQUE index on admission_letters.ref is the last line, not the
 * mechanism. Returns ['series', 'seq', 'ref'].
 */
function mam_letter_mint(?string $today = null): array {
    $series = mam_letter_series($today);
    for ($i = 0; $i < 20; $i++) {
        $row = mam_db_row('SELECT last_no FROM admission_letter_series WHERE series = ?', [$series]);
        if (!$row) {
            try { mam_db_insert('admission_letter_series', ['series' => $series, 'last_no' => 0]); }
            catch (Throwable $e) { /* another request made it first */ }
            continue;
        }
        $last = (int) $row['last_no'];
        $st = mam_db()->prepare('UPDATE admission_letter_series SET last_no = ? WHERE series = ? AND last_no = ?');
        $st->execute([$last + 1, $series, $last]);
        if ($st->rowCount() === 1) {
            return ['series' => $series, 'seq' => $last + 1, 'ref' => $series . '/' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT)];
        }
    }
    throw new RuntimeException('letter_mint_contended');
}

/** MAM/ADM/2026/0001 → MAM-ADM-2026-0001 (the form in an address). */
function mam_letter_slug(string $ref): string { return str_replace('/', '-', strtoupper(trim($ref))); }

/** The reverse, or null for anything that is not a letter reference. */
function mam_letter_ref_from_slug(string $slug): ?string {
    $s = strtoupper(trim($slug));
    if (!preg_match('#^MAM[-/]ADM[-/](\d{4})[-/](\d{4,6})$#', $s, $m)) return null;
    return 'MAM/ADM/' . $m[1] . '/' . $m[2];
}

/* ── Reads ───────────────────────────────────────────────────────────────── */

function mam_letter_get(int $id): ?array {
    return $id > 0 ? (mam_db_row('SELECT * FROM admission_letters WHERE id = ?', [$id]) ?: null) : null;
}

function mam_letter_by_ref(string $ref): ?array {
    return mam_db_row('SELECT * FROM admission_letters WHERE ref = ?', [strtoupper(trim($ref))]) ?: null;
}

/** The letter of a kind now in force for an application (not superseded; may be revoked), or null. */
function mam_letter_current(int $admId, string $kind): ?array {
    return mam_db_row('SELECT * FROM admission_letters WHERE admission_id = ? AND kind = ? AND superseded_at IS NULL ORDER BY id DESC LIMIT 1', [$admId, $kind]) ?: null;
}

/** Every letter of an application, newest first, superseded ones included. */
function mam_letters_for_admission(int $admId): array {
    return mam_db_all('SELECT * FROM admission_letters WHERE admission_id = ? ORDER BY id DESC', [$admId]);
}

/** The frozen content of a letter, decoded. */
function mam_letter_content(array $l): array {
    $c = json_decode((string) ($l['content_json'] ?? ''), true);
    return is_array($c) ? $c : [];
}

/* ── Tokens and addresses ────────────────────────────────────────────────── */

/** The family's token for the hosted letter and its PDF: bound to this letter (id and reference). */
function mam_letter_view_token(array $l): string {
    return substr(mam_b64url_encode(hash_hmac('sha256', 'adm-letter-view|' . (int) $l['id'] . '|' . (string) $l['ref'], mam_app_key(), true)), 0, 24);
}

function mam_letter_token_ok(array $l, string $k): bool {
    return $k !== '' && hash_equals(mam_letter_view_token($l), $k);
}

/** The short code printed on the letter: an HMAC of the reference under the app key. */
function mam_letter_verify_code(string $ref): string {
    return substr(mam_b64url_encode(hash_hmac('sha256', 'adm-letter-verify|' . strtoupper(trim($ref)), mam_app_key(), true)), 0, 12);
}

/** The addresses of a letter: the hosted view, the PDF, the verify page (full and as printed). */
function mam_letter_urls(array $l): array {
    $slug = mam_letter_slug((string) $l['ref']);
    $k = rawurlencode(mam_letter_view_token($l));
    $verify = '/letter/verify?ref=' . $slug . '&c=' . mam_letter_verify_code((string) $l['ref']);
    $full = mam_admissions_url($verify);
    return [
        'view' => mam_admissions_url('/letter/' . $slug . '?k=' . $k),
        'pdf' => mam_admissions_url('/letter/' . $slug . '.pdf?k=' . $k),
        'view_path' => '/letter/' . $slug . '?k=' . $k,
        'pdf_path' => '/letter/' . $slug . '.pdf?k=' . $k,
        'verify' => $full,
        'verify_print' => preg_replace('#^https?://#', '', $full),
    ];
}

/* ── The signatory ───────────────────────────────────────────────────────── */

/** Where an uploaded signature image lives (first-party, never committed). */
function mam_letter_signature_dir(): string {
    return (defined('MAM_STORAGE') ? MAM_STORAGE : dirname(__DIR__, 3) . '/storage') . '/letters';
}

/** The absolute path of a stored signature file, or null when it is missing or malformed. */
function mam_letter_signature_path(?string $file): ?string {
    $file = (string) $file;
    if (!preg_match('/^signature-[a-f0-9]{16}\.jpg$/', $file)) return null;
    $p = mam_letter_signature_dir() . '/' . $file;
    return is_file($p) ? $p : null;
}

/**
 * Store an uploaded signature image. It is decoded and re-encoded (a JPEG on
 * white, at most 900 px wide), which strips anything but the pixels, and named
 * by its hash so a file is never overwritten: a letter that printed it keeps
 * printing the same image. Returns the file name (also saved to the setting).
 */
function mam_letter_signature_save(string $tmpPath, ?int $by = null): string {
    $info = @getimagesize($tmpPath);
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) throw new RuntimeException('signature_not_image');
    if (filesize($tmpPath) > 2 * 1024 * 1024) throw new RuntimeException('signature_too_large');
    $src = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($tmpPath) : @imagecreatefromjpeg($tmpPath);
    if (!$src) throw new RuntimeException('signature_not_image');
    $w = imagesx($src); $h = imagesy($src);
    $tw = min(900, $w); $th = max(1, (int) round($h * $tw / max(1, $w)));
    $dst = imagecreatetruecolor($tw, $th);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
    ob_start(); imagejpeg($dst, null, 90); $bytes = (string) ob_get_clean();
    $name = 'signature-' . substr(hash('sha256', $bytes), 0, 16) . '.jpg';
    $dir = mam_letter_signature_dir();
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file($dir . '/' . $name) && file_put_contents($dir . '/' . $name, $bytes) === false) throw new RuntimeException('signature_not_saved');
    mam_setting_set('letters_signature_file', $name);
    mam_audit('letters_signature_saved', 'setting', 0, ['file' => $name, 'by' => $by]);
    return $name;
}

/** The signatory the next letter carries (settings). An unset name reads "The Admissions Office". */
function mam_letter_signatory(): array {
    $name = trim((string) mam_setting('letters_signatory_name', ''));
    $pos = trim((string) mam_setting('letters_signatory_position', ''));
    $file = (string) mam_setting('letters_signature_file', '');
    return ['name' => $name !== '' ? $name : 'The Admissions Office', 'position' => $pos,
            'file' => mam_letter_signature_path($file) ? $file : null, 'set' => $name !== ''];
}

/** "[Position], MAM Academy" as the letter prints it. */
function mam_letter_signatory_line(string $position): string {
    return trim($position) !== '' ? trim($position) . ', ' . MAM_ACADEMY_NAME : MAM_ACADEMY_NAME;
}

/* ── Composing the text (frozen at issue) ────────────────────────────────── */

/** The kind of letter a notice carries, or null (no letter for that notice or kind). */
function mam_letter_kind_for(array $h, string $template): ?string {
    $kind = (string) $h['kind'];
    // A copy of a letter already issued, sent on purpose from the console (Resend, Retry).
    if (strncmp($template, 'letter_', 7) === 0) {
        $k = substr($template, 7);
        return isset(MAM_LETTER_KINDS[$k]) ? $k : null;
    }
    if ($template === 'decision_offer') {
        if ($kind === 'student') return 'offer';
        if ($kind === 'summer') return 'place_confirmed';      // a summer place takes no answer
        if ($kind === 'scholarship') return (string) mam_setting('letters_scholarship_awards', '0') === '1' ? 'award' : null;
        return null;
    }
    if ($template === 'place_confirmed' && $kind === 'student') return 'place_confirmed';
    return null;
}

/** The learner as the letter names them: full name, first name, first name + initial. */
function mam_letter_learner(array $h): array {
    $full = trim(preg_replace('/\s+/', ' ', (string) $h['applicant_name']));
    $parts = $full !== '' ? explode(' ', $full) : [];
    $first = $parts[0] ?? '';
    $last = count($parts) > 1 ? (string) end($parts) : '';
    return ['full' => $full, 'first' => $first, 'public' => trim($first . ($last !== '' ? ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.' : ''))];
}

/** Who the letter is addressed to: the guardian for a child, the applicant otherwise, with the address on file. */
function mam_letter_recipient(array $h): array {
    $c = mam_adm_contact($h);
    $learner = mam_letter_learner($h);
    $guardian = !empty($c['guardian']) && trim((string) ($h['guardian_name'] ?? '')) !== '';
    $name = $guardian ? trim((string) $h['guardian_name']) : $learner['full'];
    $lines = [$name !== '' ? $name : 'The applicant'];
    if ($guardian) $lines[] = 'Parent or guardian of ' . $learner['full'];
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    if ((string) $h['source_table'] === 'applications' && !empty($row['customer_id'])) {
        $cu = mam_db_row('SELECT address, lga, state FROM customers WHERE id = ?', [(int) $row['customer_id']]) ?: [];
        if (trim((string) ($cu['address'] ?? '')) !== '') $lines[] = trim((string) $cu['address']);
        $place = implode(', ', array_filter([trim((string) ($cu['lga'] ?? '')), trim((string) ($cu['state'] ?? ''))]));
        if ($place !== '') $lines[] = $place;
    } elseif ((string) $h['source_table'] === 'summer_applications' && trim((string) ($row['city'] ?? '')) !== '') {
        $lines[] = trim((string) $row['city']);
    }
    return ['lines' => array_slice($lines, 0, 5), 'name' => $lines[0], 'guardian' => $guardian];
}

/**
 * The letter's text, from the application and its decision as they stand now.
 * Pure apart from reads. What it returns is what is frozen in the register.
 */
function mam_letter_compose(array $h, string $kind, ?array $d, string $ref, ?string $today = null): array {
    $today = $today ?? mam_session_today();
    $learner = mam_letter_learner($h);
    $to = mam_letter_recipient($h);
    $who = $learner['full'] !== '' ? $learner['full'] : 'the applicant';
    $prog = mam_adm_programme_label($h);
    $progTitle = ucfirst((string) preg_replace('/^the\s+/i', '', $prog));   // in a subject line: "Standard programme", not "the Standard programme"
    $place = $d ? mam_adm_placement_words(!empty($d['course_id']) ? (int) $d['course_id'] : null, !empty($d['level_id']) ? (int) $d['level_id'] : null,
        !empty($d['programme_id']) ? (int) $d['programme_id'] : null) : '';
    $aid = $d ? mam_adm_aid_label($d) : '';
    $fee = $d && function_exists('mam_adm_offer_fee_words') ? mam_adm_offer_fee_words($h, $d) : '';
    $expires = $d ? mam_adm_date_words($d['expires_at'] ?? null) : '';
    $appRef = (string) $h['reference'];
    $office = 'If you have a question, reply to the email this letter came with, write to academy@mamcentre.org or call the office on +234 704 444 6517.';
    $p = [];
    switch ($kind) {
        case 'offer':
            $subject = 'Offer of admission — ' . $progTitle;
            $p[] = 'We are pleased to offer ' . $who . ' a place on ' . $prog . ' at ' . MAM_ACADEMY_NAME . '.' . ($place !== '' ? ' The place is in ' . $place . '.' : '');
            $terms = [];
            if ($aid !== '') $terms[] = 'The offer includes ' . lcfirst($aid) . '.';
            if ($fee !== '') $terms[] = 'Tuition: ' . $fee . '.';
            if ($terms) $p[] = implode(' ', $terms);
            $p[] = 'Please accept or decline the offer' . ($expires !== '' ? ' by ' . $expires : '') . '. You can answer from the email this letter came with, or on '
                . preg_replace('#^https?://#', '', mam_admissions_url('/status')) . ' with the application reference ' . $appRef . '. Once the offer is accepted, paying the tuition holds the place, and the timetable and first lesson date follow.';
            $p[] = $office;
            break;
        case 'award':
            $subject = 'Award from the ' . MAM_SCHOLARS_NAME;
            $p[] = 'The committee of the ' . MAM_SCHOLARS_NAME . ' is pleased to make ' . $who . ' an award' . ($aid !== '' ? ': ' . lcfirst($aid) : '') . '.';
            $p[] = 'Please accept or decline the award' . ($expires !== '' ? ' by ' . $expires : '') . '. You can answer from the email this letter came with, or on '
                . preg_replace('#^https?://#', '', mam_admissions_url('/status')) . ' with the application reference ' . $appRef . '.';
            $p[] = $office;
            break;
        case 'place_confirmed':
        default:
            $kind = 'place_confirmed';
            if ((string) $h['kind'] === 'summer') {
                $subject = 'Confirmation of a place — ' . $progTitle;
                $start = mam_adm_date_words((string) mam_setting('summer_session_start', ''));
                $end = mam_adm_date_words((string) mam_setting('summer_session_end', ''));
                $p[] = 'We are pleased to confirm a place for ' . $who . ' at the ' . $prog . ($start !== '' && $end !== '' ? ', which runs from ' . $start . ' to ' . $end : '') . '.';
                $p[] = 'The office completes the enrolment before the programme starts, and that email carries the schedule and how to sign in.';
            } else {
                $subject = 'Confirmation of admission — ' . $progTitle;
                $p[] = 'Thank you for accepting our offer. This letter confirms the place of ' . $who . ' on ' . $prog . ' at ' . MAM_ACADEMY_NAME . '.' . ($place !== '' ? ' The place is in ' . $place . '.' : '');
                if ($aid !== '') $p[] = 'The place includes ' . lcfirst($aid) . '.';
                $p[] = 'The next step is to pay the tuition, which holds the place. The timetable and the first lesson date follow, and the application reference ' . $appRef . ' finds everything on the status page.';
            }
            $p[] = $office;
    }
    $sig = mam_letter_signatory();
    return [
        'v' => 1, 'ref' => $ref, 'kind' => $kind, 'kind_label' => MAM_LETTER_KINDS[$kind],
        'date' => mam_adm_date_words($today), 'date_iso' => $today,
        'recipient' => $to['lines'], 'salutation' => 'Dear ' . $to['name'] . ',',
        'subject' => $subject, 'paragraphs' => $p, 'closing' => MAM_LETTER_CLOSING,
        'signatory' => ['name' => $sig['name'], 'position' => $sig['position'], 'line' => mam_letter_signatory_line($sig['position']), 'signature' => $sig['file']],
        'application_ref' => $appRef, 'programme' => $prog, 'placement' => $place, 'expires' => $expires,
        'learner_public' => $learner['public'],
    ];
}

/* ── Issuing, re-issuing, revoking ───────────────────────────────────────── */

/**
 * Issue a letter of a kind for an application: mint the reference, freeze the
 * text, supersede the letter of that kind it replaces. $o: by (user id), via
 * (release | accept | office), today (Y-m-d, tests). Audited. Returns the row.
 */
function mam_letter_issue(int $admId, string $kind, array $o = []): array {
    if (!isset(MAM_LETTER_KINDS[$kind])) throw new RuntimeException('letter_bad_kind');
    $h = mam_adm_get($admId);
    if (!$h) throw new RuntimeException('not_found');
    $d = mam_adm_decision($admId);
    if (!$d || (string) $d['outcome'] !== 'offer') throw new RuntimeException('letter_no_offer');
    $by = mam_adm_actor($o['by'] ?? null);
    $prev = mam_letter_current($admId, $kind);
    $db = mam_db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $m = mam_letter_mint($o['today'] ?? null);
        $content = mam_letter_compose($h, $kind, $d, $m['ref'], $o['today'] ?? null);
        $json = json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $now = date('Y-m-d H:i:s');
        $id = (int) mam_db_insert('admission_letters', [
            'ref' => $m['ref'], 'series' => $m['series'], 'seq' => $m['seq'],
            'admission_id' => $admId, 'decision_id' => (int) $d['id'], 'source_table' => (string) $h['source_table'], 'source_id' => (int) $h['source_id'],
            'person_id' => !empty($h['applicant_person_id']) ? (int) $h['applicant_person_id'] : null,
            'kind' => $kind, 'version' => $prev ? (int) $prev['version'] + 1 : 1, 'supersedes_id' => $prev ? (int) $prev['id'] : null,
            'content_json' => $json, 'content_sha' => hash('sha256', (string) $json),
            'signatory_name' => $content['signatory']['name'], 'signatory_position' => $content['signatory']['position'] !== '' ? $content['signatory']['position'] : null,
            'signature_file' => $content['signatory']['signature'],
            'issued_at' => $now, 'issued_by' => $by, 'issued_via' => (string) ($o['via'] ?? 'office'),
        ]);
        if ($prev) {
            $db->prepare('UPDATE admission_letters SET superseded_at = ?, superseded_by = ? WHERE id = ? AND superseded_at IS NULL')->execute([$now, $id, (int) $prev['id']]);
        }
        mam_db_insert('admission_events', ['admission_id' => $admId, 'from_stage' => $h['stage'], 'to_stage' => $h['stage'],
            'what' => 'letter_issued', 'reason' => $m['ref'] . ' · ' . MAM_LETTER_KINDS[$kind], 'actor_id' => $by]);
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mam_audit('admission_letter_issued', 'admission_letter', $id, ['ref' => $m['ref'], 'kind' => $kind, 'admission' => $admId,
        'supersedes' => $prev ? (int) $prev['id'] : null, 'by' => $by]);
    return mam_letter_get($id);
}

/**
 * The letter of a kind for the CURRENT decision: the one in force when it was
 * issued for this decision and not withdrawn, otherwise a new one. Idempotent,
 * so a retried email does not mint a second letter.
 */
function mam_letter_ensure(int $admId, string $kind, array $o = []): array {
    $cur = mam_letter_current($admId, $kind);
    $d = mam_adm_decision($admId);
    if ($cur && empty($cur['revoked_at']) && $d && (int) $cur['decision_id'] === (int) $d['id']) return $cur;
    return mam_letter_issue($admId, $kind, $o);
}

/** Re-issue a letter: a new letter (new reference, next version) from today's text; the old one is superseded. */
function mam_letter_reissue(int $letterId, ?int $by): array {
    $l = mam_letter_get($letterId);
    if (!$l || empty($l['admission_id'])) throw new RuntimeException('letter_not_found');
    if (!empty($l['superseded_at'])) throw new RuntimeException('letter_superseded');
    return mam_letter_issue((int) $l['admission_id'], (string) $l['kind'], ['by' => $by, 'via' => 'office']);
}

/** Withdraw a letter. A reason is required; the family's link then says it was withdrawn. Audited. */
function mam_letter_revoke(int $letterId, ?int $by, string $reason): array {
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) throw new RuntimeException('letter_reason_required');
    $l = mam_letter_get($letterId);
    if (!$l) throw new RuntimeException('letter_not_found');
    if (!empty($l['revoked_at'])) throw new RuntimeException('letter_already_revoked');
    $now = date('Y-m-d H:i:s');
    $st = mam_db()->prepare('UPDATE admission_letters SET revoked_at = ?, revoked_by = ?, revoke_reason = ? WHERE id = ? AND revoked_at IS NULL');
    $st->execute([$now, mam_adm_actor($by), mb_substr($reason, 0, 1000), $letterId]);
    if ($st->rowCount() !== 1) throw new RuntimeException('letter_already_revoked');
    if (!empty($l['admission_id'])) {
        $h = mam_adm_get((int) $l['admission_id']);
        if ($h) mam_db_insert('admission_events', ['admission_id' => (int) $h['id'], 'from_stage' => $h['stage'], 'to_stage' => $h['stage'],
            'what' => 'letter_revoked', 'reason' => $l['ref'] . ': ' . mb_substr($reason, 0, 1900), 'actor_id' => mam_adm_actor($by)]);
    }
    mam_audit('admission_letter_revoked', 'admission_letter', $letterId, ['ref' => $l['ref'], 'by' => $by]);
    return mam_letter_get($letterId);
}

/** The sentence for a refused letter action. */
function mam_letter_refusal(string $code): string {
    return [
        'letter_not_found' => 'That letter no longer exists.',
        'letter_superseded' => 'That letter has already been replaced. Re-issue the current one.',
        'letter_reason_required' => 'Say why the letter is withdrawn, for the record.',
        'letter_already_revoked' => 'That letter is already withdrawn.',
        'letter_no_offer' => 'There is no offer in force, so there is nothing to put in a letter.',
        'letter_bad_kind' => 'That is not a kind of letter.',
        'not_found' => 'That application no longer exists.',
        'signature_not_image' => 'The signature must be a PNG or JPEG image.',
        'signature_too_large' => 'The signature image is too large (2 MB at most).',
        'signature_not_saved' => 'The signature could not be stored. Check that api/storage is writable.',
    ][$code] ?? 'The letter was not changed.';
}

/* ── Failures: logged, shown, retried ────────────────────────────────────── */

/** Record that a letter was not issued (never throws). The card shows it with a retry. */
function mam_letter_failed(int $admId, string $kind, string $err): void {
    try {
        mam_log('warn', 'admission_letter_not_issued', ['admission' => $admId, 'kind' => $kind, 'err' => $err]);
        $h = mam_adm_get($admId);
        if ($h) mam_db_insert('admission_events', ['admission_id' => $admId, 'from_stage' => $h['stage'], 'to_stage' => $h['stage'],
            'what' => 'letter_not_issued', 'reason' => $kind . ': ' . mb_substr($err, 0, 400)]);
    } catch (Throwable $e) { /* the log line above is the record */ }
}

/** The last letter failure not since put right by a letter, or null: ['kind', 'at', 'error']. */
function mam_letter_failure(int $admId): ?array {
    $f = mam_db_row("SELECT id, reason, created_at FROM admission_events WHERE admission_id = ? AND what = 'letter_not_issued' ORDER BY id DESC LIMIT 1", [$admId]);
    if (!$f) return null;
    if (mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND what = 'letter_issued' AND id > ?", [$admId, (int) $f['id']])) return null;
    [$kind, $err] = array_pad(explode(': ', (string) $f['reason'], 2), 2, '');
    return ['kind' => isset(MAM_LETTER_KINDS[$kind]) ? $kind : 'offer', 'at' => (string) $f['created_at'], 'error' => $err];
}

/* ── The hooks: release (the offer email) and acceptance ─────────────────── */

/**
 * Called by mam_adm_notice_send() before a notice goes: the letter that notice
 * carries, issued if it is not yet. Returns ['letter', 'html' (the email
 * block), 'attachments' (the PDF)] or null when the notice carries none or the
 * letter failed (logged and shown on the card — the email still goes).
 */
function mam_letter_for_notice(array $h, string $template): ?array {
    $kind = null;
    try {
        $kind = mam_letter_kind_for($h, $template);
        if ($kind === null) return null;
        $l = mam_letter_ensure((int) $h['id'], $kind, ['via' => $template === 'place_confirmed' ? 'accept' : ($template === 'decision_offer' ? 'release' : 'office')]);
        $att = [];
        try {
            $att[] = ['name' => mam_letter_slug((string) $l['ref']) . '.pdf', 'content' => mam_letter_pdf($l), 'mime' => 'application/pdf'];
        } catch (Throwable $e) {
            // The link still carries the letter; the attachment is a convenience.
            mam_log('warn', 'admission_letter_pdf_failed', ['letter' => (int) $l['id'], 'err' => $e->getMessage()]);
        }
        return ['letter' => $l, 'html' => mam_letter_email_block($l), 'attachments' => $att];
    } catch (Throwable $e) {
        if ($kind !== null) mam_letter_failed((int) $h['id'], $kind, $e->getMessage());
        return null;
    }
}

/** The block the email carries: the letter's reference, a button to read it, the PDF named as attached. Inline styles (mail). */
function mam_letter_email_block(array $l): string {
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $u = mam_letter_urls($l);
    return "<div style='margin:18px 0;padding:16px 18px;border:1px solid #E3E6EA;border-radius:10px;background:#FFFFFF'>"
        . "<p style='margin:0 0 4px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#66707E;font-weight:700'>Your letter · " . $e(MAM_LETTER_KINDS[(string) $l['kind']] ?? 'Admission letter') . '</p>'
        . "<p style='margin:0 0 12px;font-size:15px;line-height:1.6;color:#1B2430'>The formal letter, reference <strong>" . $e($l['ref']) . '</strong>, is attached as a PDF and can be read online.</p>'
        . mam_email_button($u['view'], 'Read your letter')
        . "<p style='margin:0;font-size:13px;line-height:1.6;color:#66707E'>Anyone can check it is genuine at " . $e($u['verify_print']) . '.</p></div>';
}

/** Note the email a letter went in: the notice, the mail_log row, whether the mailer accepted it. */
function mam_letter_mark_emailed(int $letterId, int $noticeId, bool $sent): void {
    try {
        $mail = function_exists('mam_mail_last_log_id') ? mam_mail_last_log_id() : 0;
        mam_db_update('admission_letters', ['notice_id' => $noticeId ?: null, 'mail_log_id' => $mail ?: null,
            'email_status' => $sent ? 'sent' : 'failed', 'emailed_at' => $sent ? date('Y-m-d H:i:s') : null], ['id' => $letterId]);
    } catch (Throwable $e) {
        mam_log('warn', 'admission_letter_mark_failed', ['letter' => $letterId, 'err' => $e->getMessage()]);
    }
}

/**
 * Called once by mam_adm_record_response() after the family's answer is
 * recorded: stamps the answer on the offer letter, and on a yes sends the
 * place-confirmed letter (its own notice, so it is queued and retried like any
 * other). Never throws: the answer is already saved.
 */
function mam_letters_on_response(int $admId, string $response): void {
    try {
        $now = date('Y-m-d H:i:s');
        foreach (['offer', 'award'] as $k) {
            $l = mam_letter_current($admId, $k);
            if ($l && empty($l['answered_at'])) mam_db_update('admission_letters', ['answered_at' => $now, 'answer' => mb_substr($response, 0, 12)], ['id' => (int) $l['id']]);
        }
        $h = mam_adm_get($admId);
        if ($response === 'accepted' && $h && mam_letter_kind_for($h, 'place_confirmed') !== null) mam_adm_notify($admId, 'place_confirmed');
    } catch (Throwable $e) {
        mam_log('warn', 'admission_letter_on_response_failed', ['admission' => $admId, 'err' => $e->getMessage()]);
    }
}

/** The console's retry after a failure: issue the letter of that kind and email it through the usual notice. */
function mam_letter_retry(int $admId, string $kind, ?int $by): array {
    $h = mam_adm_get($admId);
    if (!$h) throw new RuntimeException('not_found');
    if (!isset(MAM_LETTER_KINDS[$kind])) throw new RuntimeException('letter_bad_kind');
    $l = mam_letter_ensure($admId, $kind, ['by' => $by, 'via' => 'office']);
    $n = mam_adm_notify($admId, 'letter_' . $kind);
    mam_audit('admission_letter_retried', 'admission_letter', (int) $l['id'], ['ref' => $l['ref'], 'sent' => (bool) ($n['sent'] ?? false), 'by' => $by]);
    return ['letter' => mam_letter_get((int) $l['id']), 'emailed' => (bool) ($n['sent'] ?? false)];
}

/**
 * Send the current letter again (Resend): the same letter, in an email of its
 * own that says it is a copy. Not a decision letter, so the 24-hour rule for
 * decisions does not apply; the console asks for it on purpose.
 */
function mam_letter_resend(int $letterId, ?int $by): array {
    $l = mam_letter_get($letterId);
    if (!$l || empty($l['admission_id'])) throw new RuntimeException('letter_not_found');
    if (!empty($l['revoked_at'])) throw new RuntimeException('letter_already_revoked');
    if (!empty($l['superseded_at'])) throw new RuntimeException('letter_superseded');
    $n = mam_adm_notify((int) $l['admission_id'], 'letter_' . (string) $l['kind']);
    mam_audit('admission_letter_resent', 'admission_letter', $letterId, ['ref' => $l['ref'], 'sent' => (bool) ($n['sent'] ?? false), 'by' => $by]);
    return ['emailed' => (bool) ($n['sent'] ?? false), 'to' => $n['to'] ?? null];
}

/* ── Status, derived ─────────────────────────────────────────────────────── */

/**
 * Where a letter stands, derived from its own timestamps and its decision:
 * withdrawn > replaced > the family's answer (offer and award) > viewed >
 * emailed > issued. ['key', 'label', 'at', 'stale' (an offer letter whose
 * decision has since changed), 'last' => [label, at]].
 */
function mam_letter_status(array $l): array {
    $key = 'issued'; $at = (string) $l['issued_at'];
    $d = !empty($l['decision_id']) ? (mam_db_row('SELECT * FROM admission_decisions WHERE id = ?', [(int) $l['decision_id']]) ?: null) : null;
    if (!empty($l['revoked_at'])) { $key = 'revoked'; $at = (string) $l['revoked_at']; }
    elseif (!empty($l['superseded_at'])) { $key = 'superseded'; $at = (string) $l['superseded_at']; }
    else {
        $resp = $d ? (string) ($d['response'] ?? '') : '';
        if (in_array((string) $l['kind'], ['offer', 'award'], true) && $d && ($resp !== '' || !empty($d['accepted_at']))) {
            $key = ['accepted' => 'accepted', 'declined' => 'declined', 'withdrew' => 'declined', 'expired' => 'expired', 'wait' => 'declined'][$resp] ?? 'accepted';
            $at = (string) ($d['responded_at'] ?? $d['accepted_at'] ?? $at);
        } elseif (!empty($l['first_viewed_at'])) { $key = 'viewed'; $at = (string) $l['first_viewed_at']; }
        elseif ((string) ($l['email_status'] ?? '') === 'sent') { $key = 'delivered'; $at = (string) $l['emailed_at']; }
    }
    $events = array_filter([
        'Issued' => $l['issued_at'] ?? null, 'Emailed' => $l['emailed_at'] ?? null, 'Viewed' => $l['last_viewed_at'] ?? null,
        'Downloaded' => $l['downloaded_at'] ?? null, 'Answered' => $l['answered_at'] ?? null, 'Replaced' => $l['superseded_at'] ?? null, 'Withdrawn' => $l['revoked_at'] ?? null,
    ]);
    arsort($events);
    $lastLabel = (string) array_key_first($events);
    $cur = !empty($l['admission_id']) ? mam_adm_decision((int) $l['admission_id']) : null;
    $stale = $key !== 'superseded' && $key !== 'revoked' && $cur && (int) $cur['id'] !== (int) $l['decision_id'];
    return ['key' => $key, 'label' => MAM_LETTER_STATES[$key], 'at' => $at, 'stale' => $stale,
            'last' => ['label' => $lastLabel, 'at' => (string) ($events[$lastLabel] ?? '')],
            'views' => (int) ($l['view_count'] ?? 0), 'downloads' => (int) ($l['download_count'] ?? 0),
            'email_failed' => (string) ($l['email_status'] ?? '') === 'failed'];
}

/* ── Tracking (advisory) ─────────────────────────────────────────────────── */

/**
 * Whether a GET looks like a person's browser opening the page, rather than a
 * mail scanner, a link preview or a prefetch. Browsers send fetch metadata
 * (Sec-Fetch-Dest: document, Sec-Fetch-Mode: navigate) on a navigation; the
 * scanners that open every link in an email mostly do not, and announce a
 * prefetch when they do. It is a signal, not proof, so the counts are advisory.
 */
function mam_letter_browser_signal(array $s): bool {
    if (strtoupper((string) ($s['REQUEST_METHOD'] ?? 'GET')) !== 'GET') return false;
    $purpose = strtolower(($s['HTTP_SEC_PURPOSE'] ?? '') . ' ' . ($s['HTTP_PURPOSE'] ?? '') . ' ' . ($s['HTTP_X_PURPOSE'] ?? '') . ' ' . ($s['HTTP_X_MOZ'] ?? ''));
    if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'preview') || str_contains($purpose, 'prerender')) return false;
    $ua = strtolower((string) ($s['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '' || preg_match('/bot|crawl|spider|preview|scan|proofpoint|mimecast|barracuda|safelinks|python|curl|wget|headless|go-http|java\/|okhttp|libwww|httpclient|facebookexternalhit|whatsapp|googleimageproxy|yahoomailproxy/', $ua)) return false;
    $dest = strtolower((string) ($s['HTTP_SEC_FETCH_DEST'] ?? ''));
    $mode = strtolower((string) ($s['HTTP_SEC_FETCH_MODE'] ?? ''));
    if ($dest !== '' || $mode !== '') return $dest === 'document' && $mode === 'navigate';
    // An older browser with no fetch metadata: it asks for HTML and calls itself Mozilla.
    return str_contains(strtolower((string) ($s['HTTP_ACCEPT'] ?? '')), 'text/html') && str_contains($ua, 'mozilla');
}

/** Count a view of the hosted letter when it carries the browser signal (and the viewer is not the office). */
function mam_letter_record_view(array $l, array $server, bool $office = false): bool {
    if ($office || !mam_letter_browser_signal($server)) return false;
    $now = date('Y-m-d H:i:s');
    mam_db()->prepare('UPDATE admission_letters SET view_count = view_count + 1, last_viewed_at = ?, first_viewed_at = COALESCE(first_viewed_at, ?) WHERE id = ?')
        ->execute([$now, $now, (int) $l['id']]);
    return true;
}

/** Count a download of the PDF through the token (not a prefetch, not a bot, not the office). */
function mam_letter_record_download(array $l, array $server, bool $office = false): bool {
    if ($office || strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET')) !== 'GET') return false;
    $purpose = strtolower(($server['HTTP_SEC_PURPOSE'] ?? '') . ' ' . ($server['HTTP_PURPOSE'] ?? ''));
    $ua = strtolower((string) ($server['HTTP_USER_AGENT'] ?? ''));
    if (str_contains($purpose, 'prefetch') || $ua === '' || preg_match('/bot|crawl|spider|preview|scan|python|curl|wget|headless/', $ua)) return false;
    $now = date('Y-m-d H:i:s');
    mam_db()->prepare('UPDATE admission_letters SET download_count = download_count + 1, downloaded_at = ? WHERE id = ?')->execute([$now, (int) $l['id']]);
    return true;
}

/* ── The public verify page ──────────────────────────────────────────────── */

/**
 * Check a printed reference and code. Returns null when either is wrong (the
 * same answer for an unknown reference and a forged code), else ONLY:
 * state (valid | superseded | revoked), ref, date, learner (first name and
 * initial), programme, kind label. Nothing else leaves the register here.
 */
function mam_letter_verify(string $ref, string $code): ?array {
    $r = mam_letter_ref_from_slug($ref) ?? strtoupper(trim($ref));
    if ($code === '' || !hash_equals(mam_letter_verify_code($r), $code)) return null;
    $l = mam_letter_by_ref($r);
    if (!$l) return null;
    $c = mam_letter_content($l);
    return [
        'state' => !empty($l['revoked_at']) ? 'revoked' : (!empty($l['superseded_at']) ? 'superseded' : 'valid'),
        'ref' => (string) $l['ref'], 'date' => (string) ($c['date'] ?? mam_adm_date_words($l['issued_at'])),
        'learner' => (string) ($c['learner_public'] ?? ''), 'programme' => (string) ($c['programme'] ?? ''),
        'kind' => MAM_LETTER_KINDS[(string) $l['kind']] ?? 'Admission letter',
    ];
}

/* ── What the family sees ────────────────────────────────────────────────── */

/**
 * The letters a family may open for an application: those in force (a
 * withdrawn one is listed, without links), not an offer letter whose offer has
 * since changed. For /status after the reference AND an email were proved, and
 * for the guardian portal.
 */
function mam_letters_family(int $admId): array {
    $out = [];
    try {
        $cur = mam_adm_decision($admId);
        foreach (mam_db_all('SELECT * FROM admission_letters WHERE admission_id = ? AND superseded_at IS NULL ORDER BY id', [$admId]) as $l) {
            if (in_array((string) $l['kind'], ['offer', 'award'], true) && (!$cur || (int) $cur['id'] !== (int) $l['decision_id'])) continue;
            $s = mam_letter_status($l);
            $u = mam_letter_urls($l);
            $live = empty($l['revoked_at']);
            $out[] = ['ref' => (string) $l['ref'], 'kind' => (string) $l['kind'], 'title' => 'Your admission letter', 'kind_label' => MAM_LETTER_KINDS[(string) $l['kind']],
                'date' => mam_adm_date_words((string) $l['issued_at']), 'state' => $s['key'], 'state_label' => $s['label'],
                'view_url' => $live ? $u['view_path'] : '', 'pdf_url' => $live ? $u['pdf_path'] : ''];
        }
    } catch (Throwable $e) {
        mam_log('warn', 'admission_letters_family_failed', ['admission' => $admId, 'err' => $e->getMessage()]);
    }
    return $out;
}

/** The letters of every application a signed-in guardian may see (keyed on the PERSON, as the offers are). */
function mam_letters_for_guardian(int $userId): array {
    $pid = function_exists('mam_id_person_for_user') ? (int) (mam_id_person_for_user($userId) ?? 0) : 0;
    if ($pid <= 0) return [];
    $out = [];
    foreach (mam_db_all("SELECT DISTINCT a.id, a.reference, a.applicant_name FROM admission_applications a JOIN admission_letters l ON l.admission_id = a.id
                          WHERE a.submitted_by_person_id = ? OR a.applicant_person_id = ? OR a.applicant_person_id IN
                                (SELECT learner_person_id FROM guardianships WHERE guardian_person_id = ? AND status = 'active')
                          ORDER BY a.id DESC LIMIT 20", [$pid, $pid, $pid]) as $a) {
        foreach (mam_letters_family((int) $a['id']) as $x) $out[] = $x + ['application' => (string) $a['reference'], 'learner' => mam_admissions_first_word((string) $a['applicant_name'], '')];
    }
    return $out;
}

/* ── The console ─────────────────────────────────────────────────────────── */

/** The card's Letters line: the letters in force, a failure waiting for a retry. Read-only. */
function mam_letter_card(int $admId): array {
    $rows = [];
    foreach (mam_db_all('SELECT * FROM admission_letters WHERE admission_id = ? AND superseded_at IS NULL ORDER BY id', [$admId]) as $l) {
        $rows[] = ['letter' => $l, 'status' => mam_letter_status($l), 'urls' => mam_letter_urls($l)];
    }
    return ['letters' => $rows, 'failure' => mam_letter_failure($admId),
            'older' => (int) (mam_db_row('SELECT COUNT(*) AS n FROM admission_letters WHERE admission_id = ? AND superseded_at IS NOT NULL', [$admId])['n'] ?? 0)];
}

/**
 * The Letters register screen: every letter, newest first, filtered by state,
 * kind or a search on the reference or the learner. States are derived, so the
 * filter is applied after the read (the register is small: one or two letters
 * per admitted learner).
 */
function mam_letters_register(array $q): array {
    $state = (string) ($q['state'] ?? '');
    $kind = (string) ($q['kind'] ?? '');
    $search = trim((string) ($q['q'] ?? ''));
    $where = []; $args = [];
    if (isset(MAM_LETTER_KINDS[$kind])) { $where[] = 'l.kind = ?'; $args[] = $kind; }
    if ($search !== '') {
        $where[] = '(l.ref LIKE ? OR a.reference LIKE ? OR a.applicant_name LIKE ?)';
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search) . '%';
        array_push($args, $like, $like, $like);
    }
    $rows = mam_db_all('SELECT l.*, a.reference AS app_ref, a.applicant_name, a.kind AS app_kind FROM admission_letters l
                         LEFT JOIN admission_applications a ON a.id = l.admission_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.id DESC LIMIT 500', $args);
    $out = []; $counts = array_fill_keys(array_keys(MAM_LETTER_STATES), 0);
    foreach ($rows as $l) {
        $s = mam_letter_status($l);
        $counts[$s['key']]++;
        if ($state !== '' && $s['key'] !== $state) continue;
        $out[] = ['letter' => $l, 'status' => $s, 'urls' => mam_letter_urls($l)];
    }
    $sig = mam_letter_signatory();
    return ['rows' => $out, 'counts' => $counts, 'state' => $state, 'kind' => $kind, 'q' => $search, 'total' => count($rows),
            'signatory' => $sig, 'scholarship' => (string) mam_setting('letters_scholarship_awards', '0') === '1'];
}

/* ── Text for the PDF's fonts ────────────────────────────────────────────── */

/**
 * UTF-8 → Windows-1252 for the PDF's embedded fonts. A character the code page
 * cannot carry keeps its base letter (Ọ → O, ẹ → e, ṣ → s — the underdot is
 * dropped) rather than becoming "?". The hosted page shows the full name; the
 * PDF's difference is documented (CLAUDE.md, "Admission letters").
 */
function mam_letter_pdf_text(string $s): string {
    // A vowel with an underdot AND a tone mark keeps the tone mark (ẹ́ → é, Ọ̀ → Ò).
    $tone = [];
    foreach (['ẹ' => ['é', 'è'], 'Ẹ' => ['É', 'È'], 'ọ' => ['ó', 'ò'], 'Ọ' => ['Ó', 'Ò']] as $dot => [$acute, $grave]) {
        $tone[$dot . "\u{0301}"] = $acute;
        $tone[$dot . "\u{0300}"] = $grave;
    }
    $s = strtr($s, $tone);
    $map = ['ẹ' => 'e', 'Ẹ' => 'E', 'ọ' => 'o', 'Ọ' => 'O', 'ṣ' => 's', 'Ṣ' => 'S', 'ḿ' => 'm', 'Ḿ' => 'M', 'ǹ' => 'n', 'Ǹ' => 'N', 'ń' => 'n', 'Ń' => 'N',
            'ɓ' => 'b', 'Ɓ' => 'B', 'ɗ' => 'd', 'Ɗ' => 'D', 'ƙ' => 'k', 'Ƙ' => 'K', 'ƴ' => 'y', 'Ƴ' => 'Y', 'ŋ' => 'n', 'Ŋ' => 'N',
            "\u{2011}" => '-', "\u{2212}" => '-'];
    $s = strtr($s, $map);
    $s = (string) preg_replace('/[\x{0300}-\x{036F}]/u', '', (string) $s);   // stray combining marks
    $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
    return $out === false ? (string) mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : $out;
}
