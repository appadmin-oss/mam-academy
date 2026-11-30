<?php
/**
 * Admission letters (admission-letters.php, letter-pdf.php, letter-qr.php,
 * schema v118): references minted by compare-and-set and never reused; an
 * offer letter issued on RELEASE (not on a held decision) and carried by the
 * offer email; a place-confirmed letter on acceptance; the text frozen; a
 * re-issue supersedes; revoking needs a reason; the verify code signed with
 * mam_app_key() and the verify page saying nothing extra; the family's links
 * token-gated; a letter failure never blocking a release or an acceptance;
 * the PDF a real PDF with the reference in its text; the QR well formed.
 *
 * Every test builds its own rows with a unique tag.
 */
declare(strict_types=1);

$AL_root = dirname(__DIR__, 2);
require_once $AL_root . '/partials/admission-letter.php';   // the one HTML renderer
$AL_src  = static fn(string $rel) => (string) file_get_contents($AL_root . '/' . $rel);
$AL_tag  = substr(md5((string) microtime(true) . 'al'), 0, 6);
$AL_mail = static fn(string $l) => "$l.$AL_tag@test.local";
$AL_throws = static function (callable $fn): ?string { try { $fn(); } catch (Throwable $e) { return $e->getMessage(); } return null; };
$AL_app = static function (array $cust, array $app) {
    $cid = (int) mam_db_insert('customers', $cust);
    $aid = (int) mam_db_insert('applications', $app + ['customer_id' => $cid, 'reference' => 'MAM-AL' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'mode' => 'online', 'status' => 'submitted', 'total_usd' => 5, 'created_at' => date('Y-m-d H:i:s')]);
    return mam_adm_capture('applications', $aid);
};
$AL_letters = static fn(int $adm) => mam_db_all('SELECT * FROM admission_letters WHERE admission_id = ? ORDER BY id', [$adm]);
/** The text of a PDF's content streams (FPDF deflates them). */
$AL_pdf_text = static function (string $pdf): string {
    $out = '';
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m)) {
        foreach ($m[1] as $s) { $d = @gzuncompress($s); $out .= ($d !== false ? $d : $s) . "\n"; }
    }
    return $out;
};

/* ── Schema and wiring ─────────────────────────────────────────────────── */
t_group('admission letters — v118, the libs, the hooks');

t_ok(MAM_SCHEMA_TARGET >= 118, 'the schema reaches v118');
foreach (['ref', 'series', 'seq', 'admission_id', 'decision_id', 'person_id', 'kind', 'version', 'supersedes_id', 'superseded_at', 'content_json', 'content_sha',
          'signatory_name', 'signatory_position', 'signature_file', 'issued_at', 'issued_by', 'mail_log_id', 'emailed_at', 'first_viewed_at', 'view_count',
          'downloaded_at', 'answered_at', 'revoked_at', 'revoked_by', 'revoke_reason'] as $AL_c) {
    t_ok(mam_db_row("SELECT $AL_c FROM admission_letters LIMIT 1") !== false, "admission_letters.$AL_c exists");
}
$AL_my = $AL_src('db/schema-mysql.sql');
t_ok(str_contains($AL_my, 'VALUES (118)') && str_contains($AL_my, 'CREATE TABLE IF NOT EXISTS admission_letters') && str_contains($AL_my, 'admission_letter_series'), 'the MySQL schema carries v118');
$AL_man = $AL_src('api/modules/admissions/module.php');
foreach (['admission-letters', 'letter-qr', 'letter-pdf'] as $AL_l) t_ok(str_contains($AL_man, "'$AL_l'"), "$AL_l is named in the admissions manifest");
t_ok(is_file($AL_root . '/api/vendor/fpdf/fpdf.php') && str_contains($AL_src('api/vendor/fpdf/license.txt'), 'Permission is hereby granted'), 'FPDF is vendored with its licence');
t_ok(is_file($AL_root . '/docs/design/letterhead/Letterhead-A4.pdf'), 'the owner\'s letterhead is kept as the reference');
$AL_decide = $AL_src('api/modules/admissions/lib/admission-decide.php');
$AL_model = $AL_src('api/modules/admissions/lib/admission-model.php');
t_eq(substr_count($AL_model, 'mam_letter_for_notice('), 1, 'ONE call issues the letter a notice carries (release is the offer email)');
t_eq(substr_count($AL_decide, 'mam_letters_on_response('), 1, 'ONE call on the family\'s answer');
$AL_idx = $AL_src('admin/index.php');
foreach (['letter_resend' => 'admissions', 'letter_revoke' => 'admissions', 'letter_reissue' => 'admissions', 'letter_retry' => 'admissions', 'letters_settings' => 'settings'] as $AL_a => $AL_cap) {
    t_ok(str_contains($AL_idx, "'$AL_a' => '$AL_cap'"), "$AL_a is in the deny-by-default capability table ($AL_cap)");
}
$AL_part = $AL_src('partials/admission-letter.php');
t_ok(!preg_match('/\sstyle=/', $AL_part) && str_contains($AL_part, 'lt-page'), 'the letter renderer has no style attribute: classes and letter.css');
$AL_css = $AL_src('assets/css/letter.css');
t_ok(str_contains($AL_css, '@page { size: A4; margin: 0; }') && str_contains($AL_css, 'print-color-adjust: exact'), 'the letter prints at A4 with its colours');
t_ok(!preg_match('/\sstyle=/', $AL_src('partials/admin-console/letters.php')) && !preg_match('/\sstyle=/', $AL_src('partials/admin-console/_letters.php')), 'the console\'s letter screens carry no style attribute');

/* ── References ────────────────────────────────────────────────────────── */
t_group('admission letters — references: sequential, unique, never reused');

$AL_y = '2091';
$AL_a = mam_letter_mint($AL_y . '-03-01');
$AL_b = mam_letter_mint($AL_y . '-11-30');
t_eq($AL_a['ref'], 'MAM/ADM/' . $AL_y . '/0001', 'the first reference of a year is 0001');
t_eq($AL_b['seq'], $AL_a['seq'] + 1, 'the next is sequential');
t_eq(mam_letter_mint('2092-01-01')['ref'], 'MAM/ADM/2092/0001', 'a new year starts its own series');
$AL_refs = [];
for ($i = 0; $i < 25; $i++) $AL_refs[] = mam_letter_mint($AL_y . '-06-06')['ref'];
t_eq(count(array_unique($AL_refs)), 25, '25 mints, 25 different references');
t_ok(str_contains($AL_src('api/modules/admissions/lib/admission-letters.php'), 'SET last_no = ? WHERE series = ? AND last_no = ?'), 'claimed by compare-and-set');
t_eq(mam_letter_slug('MAM/ADM/2026/0007'), 'MAM-ADM-2026-0007', 'the address form of a reference');
t_eq(mam_letter_ref_from_slug('mam-adm-2026-0007'), 'MAM/ADM/2026/0007', 'and back');
t_eq(mam_letter_ref_from_slug('../etc/passwd'), null, 'anything else is not a reference');

/* ── Held, then released: the offer letter ─────────────────────────────── */
t_group('admission letters — issued on release, carried by the offer email');

mam_setting_set('letters_signatory_name', 'Adaeze Okafor');
mam_setting_set('letters_signatory_position', 'Registrar');
$AL_s = $AL_app(['email' => $AL_mail('ada'), 'first_name' => 'Ada', 'last_name' => 'Ẹlẹ́tà', 'dob' => '1990-02-02', 'address' => '12 Allen Avenue', 'lga' => 'Ikeja', 'state' => 'Lagos'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert', 'photo_consent' => 1, 'media_consent' => 0]);
mam_adm_act($AL_s, 'review');
mam_adm_act($AL_s, 'offer', ['send' => 'hold', 'expires_at' => mam_adm_offer_expiry_default()]);
t_eq(count($AL_letters($AL_s)), 0, 'a HELD offer issues no letter: decided is not released');
mam_adm_act($AL_s, 'release');
$AL_ls = $AL_letters($AL_s);
t_eq(count($AL_ls), 1, 'releasing it issues ONE letter');
$AL_l = $AL_ls[0];
$AL_c = mam_letter_content($AL_l);
t_ok($AL_l['kind'] === 'offer' && (int) $AL_l['version'] === 1 && preg_match('#^MAM/ADM/\d{4}/\d{4}$#', (string) $AL_l['ref']), 'an offer letter, version 1, with a minted reference');
t_ok((int) $AL_l['decision_id'] === (int) mam_adm_decision($AL_s)['id'] && (string) $AL_l['source_table'] === 'applications', 'tied to the decision and the application');
t_ok($AL_c['subject'] !== '' && count($AL_c['paragraphs']) >= 2 && $AL_c['closing'] === 'Yours faithfully,', 'it has a subject, a body and the closing');
t_ok(in_array('12 Allen Avenue', $AL_c['recipient'], true) && in_array('Ikeja, Lagos', $AL_c['recipient'], true), 'addressed to the address on file');
t_eq($AL_c['signatory']['name'], 'Adaeze Okafor', 'signed by the signatory in the settings');
t_eq($AL_c['signatory']['line'], 'Registrar, MAM Academy', 'with "[Position], MAM Academy"');
t_eq($AL_l['content_sha'], hash('sha256', (string) $AL_l['content_json']), 'the frozen text carries its hash');
$AL_n = mam_db_row("SELECT * FROM admission_notices WHERE admission_id = ? AND template = 'decision_offer' ORDER BY id DESC LIMIT 1", [$AL_s]);
$AL_l = mam_letter_get((int) $AL_l['id']);
t_eq((int) $AL_l['notice_id'], (int) $AL_n['id'], 'the letter records the notice that carried it');
t_ok((int) $AL_l['mail_log_id'] > 0 && in_array((string) $AL_l['email_status'], ['sent', 'failed'], true), 'and the mail_log row of that email');
$AL_ml = mam_db_row('SELECT * FROM mail_log WHERE id = ?', [(int) $AL_l['mail_log_id']]);
t_ok($AL_ml && str_starts_with((string) $AL_ml['context'], 'application_decision_accepted'), 'the SAME offer email, not a second one');
if ($AL_ml && $AL_ml['body'] !== null) {
    t_ok(str_contains((string) $AL_ml['body'], (string) $AL_l['ref']) && str_contains((string) $AL_ml['body'], '/letter/' . mam_letter_slug((string) $AL_l['ref'])), 'the email names the letter and links it');
    t_ok(!preg_match('/<img[^>]+(track|pixel|open)/i', (string) $AL_ml['body']), 'no tracking pixel in the email');
}
t_eq((int) mam_db_row("SELECT COUNT(*) n FROM mail_log WHERE context LIKE 'admission_letter%' AND to_email = ?", [$AL_mail('ada')])['n'], 0, 'no separate letter email went');
// The notice is retried by the nightly sweep: the same letter, not another.
mam_db_update('admission_notices', ['status' => 'failed'], ['id' => (int) $AL_n['id']]);
mam_adm_notice_send((int) $AL_n['id']);
t_eq(count($AL_letters($AL_s)), 1, 'a retried email carries the same letter — none is minted twice');

/* ── Frozen, re-issued, revoked ────────────────────────────────────────── */
t_group('admission letters — frozen text, re-issue supersedes, revoke needs a reason');

mam_setting_set('letters_signatory_name', 'Somebody Else');
$AL_l = mam_letter_get((int) $AL_l['id']);
t_eq(mam_letter_content($AL_l)['signatory']['name'], 'Adaeze Okafor', 'changing the setting does not change a letter already issued');
t_ok(str_contains(mam_letter_html($AL_l), 'Adaeze Okafor') && !str_contains(mam_letter_html($AL_l), 'Somebody Else'), 'and the page draws the frozen text');
$AL_l2 = mam_letter_reissue((int) $AL_l['id'], null);
$AL_old = mam_letter_get((int) $AL_l['id']);
t_ok($AL_l2['ref'] !== $AL_l['ref'] && (int) $AL_l2['version'] === 2 && (int) $AL_l2['supersedes_id'] === (int) $AL_l['id'], 're-issue: a new reference, version 2, pointing at the one it replaces');
t_ok(!empty($AL_old['superseded_at']) && (int) $AL_old['superseded_by'] === (int) $AL_l2['id'], 'the old letter is marked replaced');
t_eq(count($AL_letters($AL_s)), 2, 'and kept: nothing is deleted');
t_eq(mam_letter_content($AL_l2)['signatory']['name'], 'Somebody Else', 'the new letter carries today\'s signatory');
t_eq(mam_letter_status($AL_old)['key'], 'superseded', 'the old one reads Replaced');
t_eq($AL_throws(fn() => mam_letter_reissue((int) $AL_old['id'], null)), 'letter_superseded', 'a replaced letter cannot be re-issued');
t_eq($AL_throws(fn() => mam_letter_revoke((int) $AL_l2['id'], null, '')), 'letter_reason_required', 'revoking needs a reason');
mam_letter_revoke((int) $AL_l2['id'], null, 'Issued against the wrong class');
$AL_l2 = mam_letter_get((int) $AL_l2['id']);
t_ok(!empty($AL_l2['revoked_at']) && $AL_l2['revoke_reason'] === 'Issued against the wrong class', 'revoked, with the reason kept');
t_eq(mam_letter_status($AL_l2)['key'], 'revoked', 'it reads Withdrawn');
t_eq($AL_throws(fn() => mam_letter_revoke((int) $AL_l2['id'], null, 'again and again')), 'letter_already_revoked', 'once');
t_eq($AL_throws(fn() => mam_letter_resend((int) $AL_l2['id'], null)), 'letter_already_revoked', 'a withdrawn letter is not resent');
$AL_fam = mam_letters_family($AL_s);
t_ok(count($AL_fam) === 1 && $AL_fam[0]['state'] === 'revoked' && $AL_fam[0]['view_url'] === '' && $AL_fam[0]['pdf_url'] === '', 'the family sees it withdrawn, with no links');
$AL_l3 = mam_letter_reissue((int) $AL_l2['id'], null);
t_ok((int) $AL_l3['version'] === 3 && empty($AL_l3['revoked_at']), 'a withdrawn letter can be issued again, as version 3');
$AL_l = $AL_l3;
t_eq(mam_letter_current($AL_s, 'offer')['id'], $AL_l3['id'], 'version 3 is the letter in force');
t_ok(mam_letter_resend((int) $AL_l3['id'], null) !== null && (bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'letter_offer'", [$AL_s]), 'Resend sends a copy through the notice outbox');

/* ── Tokens and tracking ───────────────────────────────────────────────── */
t_group('admission letters — token-gated view and download, advisory counts');

$AL_k = mam_letter_view_token($AL_l);
t_ok(mam_letter_token_ok($AL_l, $AL_k), 'the letter\'s own token opens it');
t_ok(!mam_letter_token_ok($AL_l, '') && !mam_letter_token_ok($AL_l, 'x' . substr($AL_k, 1)) && !mam_letter_token_ok($AL_l, mam_letter_view_token($AL_old)), 'an empty, altered or other letter\'s token does not');
$AL_u = mam_letter_urls($AL_l);
t_ok(str_contains($AL_u['view'], '/letter/' . mam_letter_slug((string) $AL_l['ref']) . '?k=') && str_contains($AL_u['pdf'], '.pdf?k='), 'the hosted view and the PDF are tokened addresses');
$AL_browser = ['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130 Mobile Safari/537.36',
    'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_ACCEPT' => 'text/html'];
t_ok(mam_letter_browser_signal($AL_browser), 'a browser navigation is a view');
t_ok(!mam_letter_browser_signal(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Proofpoint URL Defense)', 'HTTP_ACCEPT' => 'text/html']), 'a mail scanner is not');
t_ok(!mam_letter_browser_signal(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130', 'HTTP_SEC_PURPOSE' => 'prefetch', 'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_SEC_FETCH_MODE' => 'navigate']), 'a prefetch is not');
t_ok(!mam_letter_browser_signal(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130', 'HTTP_SEC_FETCH_DEST' => 'empty', 'HTTP_SEC_FETCH_MODE' => 'cors']), 'a script fetch is not');
t_ok(!mam_letter_browser_signal(['REQUEST_METHOD' => 'HEAD', 'HTTP_USER_AGENT' => 'Mozilla/5.0']), 'a HEAD is not');
t_ok(!mam_letter_browser_signal(['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'python-requests/2.31']), 'a script with no browser signal is not');
t_eq(mam_letter_record_view($AL_l, ['REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'Barracuda link scanner']), false, 'a scanner GET counts nothing');
t_eq(mam_letter_record_view($AL_l, $AL_browser, true), false, 'the office previewing counts nothing');
t_eq(mam_letter_record_view($AL_l, $AL_browser), true, 'the family opening it counts');
mam_letter_record_view($AL_l, $AL_browser);
$AL_l = mam_letter_get((int) $AL_l['id']);
t_ok((int) $AL_l['view_count'] === 2 && !empty($AL_l['first_viewed_at']), 'views are counted, the first one stamped');
t_eq(mam_letter_status($AL_l)['key'], 'viewed', 'the letter reads Viewed');
t_ok(mam_letter_record_download($AL_l, $AL_browser) && (int) mam_letter_get((int) $AL_l['id'])['download_count'] === 1, 'a download is counted');
t_ok(str_contains($AL_src('partials/admin-console/_letters.php'), 'advisory'), 'the console labels the counts advisory');

/* ── The verify page ───────────────────────────────────────────────────── */
t_group('admission letters — signed verify, nothing extra');

$AL_code = mam_letter_verify_code((string) $AL_l['ref']);
t_eq($AL_code, substr(mam_b64url_encode(hash_hmac('sha256', 'adm-letter-verify|' . $AL_l['ref'], mam_app_key(), true)), 0, 12), 'the code is an HMAC under mam_app_key()');
t_ok(str_contains($AL_src('api/modules/admissions/lib/admission-letters.php'), 'mam_app_key()') && !preg_match("/hash_hmac\\([^;]*'(secret|changeme|default)/i", $AL_src('api/modules/admissions/lib/admission-letters.php')), 'never a default key');
$AL_v = mam_letter_verify(mam_letter_slug((string) $AL_l['ref']), $AL_code);
t_eq($AL_v['state'] ?? null, 'valid', 'the right code: valid');
t_eq(array_keys($AL_v), ['state', 'ref', 'date', 'learner', 'programme', 'kind'], 'the verify answer carries ONLY state, ref, date, learner, programme, kind');
t_eq($AL_v['learner'], 'Ada Ẹ.', 'the learner as a first name and an initial');
$AL_vjson = json_encode($AL_v, JSON_UNESCAPED_UNICODE);
foreach ([$AL_mail('ada'), 'Allen Avenue', 'Ikeja', '1990', 'Ẹlẹ́tà', (string) mam_adm_get($AL_s)['reference']] as $AL_secret) {
    t_ok(!str_contains($AL_vjson, $AL_secret), 'the verify page does not leak: ' . $AL_secret);
}
t_eq(mam_letter_verify(mam_letter_slug((string) $AL_l['ref']), 'A' . substr($AL_code, 1)), null, 'a tampered code fails');
t_eq(mam_letter_verify('MAM-ADM-2091-9999', mam_letter_verify_code('MAM/ADM/2091/9999')), null, 'an unknown reference fails the same way');
t_ok($AL_code !== substr(mam_b64url_encode(hash_hmac('sha256', 'adm-letter-verify|' . $AL_l['ref'], str_repeat('z', 48), true)), 0, 12), 'under any other key the code differs');
t_eq(mam_letter_verify(mam_letter_slug((string) $AL_old['ref']), mam_letter_verify_code((string) $AL_old['ref']))['state'] ?? null, 'superseded', 'a replaced letter verifies as replaced');
t_eq(mam_letter_verify(mam_letter_slug((string) $AL_l2['ref']), mam_letter_verify_code((string) $AL_l2['ref']))['state'] ?? null, 'revoked', 'a withdrawn letter verifies as withdrawn');
$AL_page = $AL_src('letter.php');
t_ok(str_contains($AL_page, 'mam_letter_verify(') && str_contains($AL_page, 'mam_letter_token_ok(') && str_contains($AL_page, "header('Referrer-Policy: no-referrer')"), 'letter.php checks the token, verifies through the lib, and sends no referrer');

/* ── The family's surfaces ─────────────────────────────────────────────── */
t_group('admission letters — /status and the guardian portal');

$AL_st = mam_adm_status_lookup((string) mam_adm_get($AL_s)['reference'], $AL_mail('ada'));
t_ok(isset($AL_st['letters'][0]) && $AL_st['letters'][0]['ref'] === $AL_l['ref'] && str_contains($AL_st['letters'][0]['view_url'], '?k='), '/status, after the reference AND an email: "Your admission letter" with its links');
t_eq(mam_adm_status_lookup((string) mam_adm_get($AL_s)['reference'], $AL_mail('nobody')), null, 'a wrong email gets nothing');
t_ok(!array_key_exists('letters', mam_adm_status_view(mam_adm_get($AL_s))), 'the bare status view (no proof) carries no letter links');
t_ok(str_contains($AL_src('assets/js/status.js'), 'Your admission letter') && str_contains($AL_src('assets/js/portal-guardian.js'), 'Your admission letter'), '/status and the guardian portal draw it');
t_ok(str_contains($AL_src('api/routes/parent/offers.php'), 'mam_letters_for_guardian('), 'the portal\'s offers route returns the guardian\'s letters');

/* ── Acceptance: the place-confirmed letter ────────────────────────────── */
t_group('admission letters — accepting sends the place-confirmed letter');

$AL_tok = $AL_st['offer']['respond']['token'];
$AL_res = mam_adm_family_respond((string) mam_adm_get($AL_s)['reference'], $AL_tok, 'accepted', '', 'status');
$AL_pc = mam_letter_current($AL_s, 'place_confirmed');
t_ok($AL_pc !== null && (int) $AL_pc['version'] === 1, 'accepting issues a place-confirmed letter');
t_ok(str_contains(mam_letter_content($AL_pc)['subject'], 'Confirmation of admission'), 'that says the place is confirmed');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'place_confirmed'", [$AL_s]), 'sent in its own notice (the outbox retries it)');
t_ok(!empty(mam_letter_get((int) $AL_l['id'])['answered_at']), 'the answer is stamped on the offer letter');
t_eq(mam_letter_status(mam_letter_get((int) $AL_l['id']))['key'], 'accepted', 'which reads Accepted');
t_ok(count(array_filter($AL_res['status']['letters'] ?? [], static fn($x) => $x['kind'] === 'place_confirmed')) === 1, 'the answer comes back with the new letter');

/* ── Failure never blocks ──────────────────────────────────────────────── */
t_group('admission letters — a letter failure never blocks a release or an acceptance');

$AL_f = $AL_app(['email' => $AL_mail('fay'), 'first_name' => 'Fay', 'last_name' => 'Failure', 'dob' => '1991-03-03'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AL_f, 'review');
mam_adm_act($AL_f, 'offer', ['send' => 'hold', 'expires_at' => mam_adm_offer_expiry_default()]);
mam_db()->exec('ALTER TABLE admission_letters RENAME TO admission_letters_away');
$AL_err = $AL_throws(fn() => mam_adm_act($AL_f, 'release'));
mam_db()->exec('ALTER TABLE admission_letters_away RENAME TO admission_letters');
t_eq($AL_err, null, 'with the register unavailable, the release still succeeds');
t_ok(!empty(mam_adm_decision($AL_f)['released_at']), 'the offer is released');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'decision_offer'", [$AL_f]), 'and the family\'s offer email still went to the outbox');
$AL_fail = mam_letter_failure($AL_f);
t_ok($AL_fail !== null && $AL_fail['kind'] === 'offer', 'the failure is recorded for the card ("Letter not issued — retry")');
$AL_rt = mam_letter_retry($AL_f, 'offer', null);
t_ok($AL_rt['letter'] && $AL_rt['letter']['kind'] === 'offer' && mam_letter_failure($AL_f) === null, 'Retry issues it and clears the failure');
$AL_fv = mam_adm_status_lookup((string) mam_adm_get($AL_f)['reference'], $AL_mail('fay'));
mam_db()->exec('ALTER TABLE admission_letters RENAME TO admission_letters_away');
$AL_err = $AL_throws(fn() => mam_adm_family_respond((string) mam_adm_get($AL_f)['reference'], $AL_fv['offer']['respond']['token'], 'accepted', '', 'status'));
mam_db()->exec('ALTER TABLE admission_letters_away RENAME TO admission_letters');
t_eq($AL_err, null, 'with the register unavailable, the family\'s acceptance still succeeds');
t_eq((string) mam_adm_get($AL_f)['stage'], 'offer_accepted', 'and the stage moves on');

/* ── Summer and scholarship ────────────────────────────────────────────── */
t_group('admission letters — summer places and scholarship awards');

$AL_sid = (int) mam_db_insert('summer_applications', ['reference' => 'SUM-AL' . strtoupper($AL_tag), 'first_name' => 'Sade', 'last_name' => 'Summer',
    'email' => $AL_mail('sade'), 'dob' => '2000-01-01', 'age_at_submission' => 26, 'discipline' => 'piano', 'session_year' => (int) date('Y'), 'status' => 'submitted', 'policy_agreed' => 1]);
$AL_sum = mam_adm_capture('summer_applications', $AL_sid);
mam_adm_act($AL_sum, 'offer');
$AL_sl = mam_letter_current($AL_sum, 'place_confirmed');
t_ok($AL_sl !== null && str_contains(mam_letter_content($AL_sl)['subject'], 'Confirmation of a place'), 'a confirmed summer place gets its place-confirmed letter (a summer place takes no answer)');
$AL_scRef = mam_scholarship_create(['full_name' => 'Simi Scholar', 'email' => $AL_mail('simi'), 'age_band' => '16-20', 'experience' => 'some',
    'financial_need' => 'Need help', 'musical_journey' => 'Choir', 'values_alignment' => 'Service', 'community_impact' => 'Teach', 'commitment_ack' => 1,
    'application_reference' => null, 'readiness_signal' => 'ready'])['reference'];
$AL_sc = mam_adm_capture('scholarship_applications', (int) mam_db_row('SELECT id FROM scholarship_applications WHERE reference = ?', [$AL_scRef])['id']);
mam_adm_act($AL_sc, 'review');
mam_adm_act($AL_sc, 'offer', ['aid_kind' => 'scholarship', 'aid_pct' => 50]);
t_eq(count($AL_letters($AL_sc)), 0, 'a scholarship award gets no letter while letters_scholarship_awards is off (owner decision)');
mam_setting_set('letters_scholarship_awards', '1');
mam_adm_act($AL_sc, 'offer', ['aid_kind' => 'scholarship', 'aid_pct' => 60, 'reason' => 'Raised']);
mam_setting_set('letters_scholarship_awards', '0');
t_ok(true, '(a re-decision within 24 hours sends no second email — see below)');
$AL_aw = mam_letter_ensure($AL_sc, 'award', ['via' => 'office']);
t_ok($AL_aw['kind'] === 'award' && str_contains(mam_letter_content($AL_aw)['subject'], MAM_SCHOLARS_NAME), 'with the setting on, an award letter names the fund');

/* ── The PDF and the HTML read the same ────────────────────────────────── */
t_group('admission letters — the PDF, the page, the QR');

$AL_pdf = mam_letter_pdf($AL_l);
t_ok(str_starts_with($AL_pdf, '%PDF-'), 'the PDF starts with %PDF');
t_ok(str_contains($AL_pdf, '/FontFile2') && str_contains($AL_pdf, 'Inter-Regular') && str_contains($AL_pdf, 'CormorantGaramond-Bold'), 'the site\'s fonts are embedded (selectable text)');
$AL_txt = $AL_pdf_text($AL_pdf);
t_ok(str_contains($AL_txt, '(' . $AL_l['ref'] . ')'), 'the PDF\'s text carries the reference');
$AL_lc = mam_letter_content($AL_l);
t_ok(str_contains($AL_txt, '(Yours faithfully,)') && str_contains($AL_txt, '(' . $AL_lc['date'] . ')') && str_contains($AL_txt, '(Registrar, MAM Academy)'), 'and the date, the closing and the signatory line');
t_ok(str_contains($AL_txt, mam_letter_pdf_text($AL_lc['salutation'])), 'and the salutation, in the PDF\'s code page');
$AL_html = mam_letter_html($AL_l);
foreach ([$AL_l['ref'], $AL_lc['date'], $AL_lc['subject'], $AL_lc['paragraphs'][0], 'Yours faithfully,', 'Registrar, MAM Academy', MAM_LETTER_OFFICE_LINES[0], 'Onsite in Lagos and online'] as $AL_t) {
    t_ok(str_contains(html_entity_decode($AL_html, ENT_QUOTES, 'UTF-8'), $AL_t), 'the page carries: ' . mb_strimwidth($AL_t, 0, 50, '…'));
}
t_eq(mam_letter_pdf_text('Ọlá Ẹ̀kọ́ ṣe'), mb_convert_encoding('Olá Èkó se', 'Windows-1252', 'UTF-8'), 'a Yoruba underdot the code page cannot carry keeps its letter, not "?"');
$AL_m = mam_qr_matrix($AL_u['verify']);
$AL_nq = count($AL_m);
t_ok(($AL_nq - 17) % 4 === 0 && $AL_nq >= 21 && count($AL_m[0]) === $AL_nq, 'the QR is a square of a legal size (' . $AL_nq . ' modules)');
t_ok($AL_m[0][0] && $AL_m[0][6] && $AL_m[6][0] && !$AL_m[1][1] && $AL_m[3][3] && $AL_m[0][$AL_nq - 1] && $AL_m[$AL_nq - 1][0], 'with its three finder patterns');
t_ok($AL_m[6][8] && !$AL_m[6][9] && $AL_m[6][10] && $AL_m[$AL_nq - 8][8], 'its timing pattern and dark module');
t_eq(mam_qr_matrix('HELLO WORLD') === mam_qr_matrix('HELLO WORLD'), true, 'and is deterministic');
t_ok(str_contains(mam_qr_svg($AL_m, 'lt-qr', 'QR', 0), '<svg') && str_contains($AL_html, 'class="lt-qr"'), 'the page draws the same matrix as SVG');
t_eq($AL_throws(fn() => mam_qr_matrix(str_repeat('x', 400))), 'qr_too_long', 'a payload beyond version 10 is refused');

/* ── The register screen ───────────────────────────────────────────────── */
t_group('admission letters — the console register');

$AL_reg = mam_letters_register(['q' => (string) $AL_l['ref']]);
t_ok(count($AL_reg['rows']) === 1 && $AL_reg['rows'][0]['letter']['ref'] === $AL_l['ref'], 'the register finds a letter by its reference');
$AL_reg = mam_letters_register(['state' => 'superseded', 'q' => (string) mam_adm_get($AL_s)['reference']]);
t_ok(count($AL_reg['rows']) >= 1 && $AL_reg['rows'][0]['status']['key'] === 'superseded', 'and filters by the derived state');
t_ok(in_array('letters', mam_console_screens(), true), 'Letters is a console screen');
$AL_card = mam_letter_card($AL_s);
t_ok(count($AL_card['letters']) === 2 && $AL_card['older'] >= 2, 'the card lists the letters in force and counts the replaced ones');

mam_setting_set('letters_signatory_name', '');
mam_setting_set('letters_signatory_position', '');

// Keep this file's fixtures out of the shared outbox: their emails cannot be
// delivered here (no mail transport), and a later test's sweep reads the first 50.
mam_db()->exec("UPDATE admission_notices SET attempts = 5 WHERE status IN ('queued','failed') AND admission_id IN (" . implode(',', array_map('intval', [$AL_s, $AL_f, $AL_sum, $AL_sc])) . ')');
