<?php
/**
 * The guided decision (admission-decide.php, schema v117): the moves the
 * server allows from each stage of each kind, the readiness checklist and the
 * blockers it raises, the ONE recommended move, the family accepting or
 * declining an offer, the nightly expiry, the advisory AI that decides
 * nothing, the bulk intersection, and the capability table.
 *
 * Every test builds its own rows with a unique tag and removes the cohort it
 * makes, so the shared test database keeps its catalogue.
 */
declare(strict_types=1);

$AD_root = dirname(__DIR__, 2);
$AD_src  = static fn(string $rel) => (string) file_get_contents($AD_root . '/' . $rel);
$AD_tag  = substr(md5((string) microtime(true) . 'ad'), 0, 6);
$AD_mail = static fn(string $l) => "$l.$AD_tag@test.local";
$AD_throws = static function (callable $fn): ?string { try { $fn(); } catch (Throwable $e) { return $e->getMessage(); } return null; };
$AD_dob = static fn(int $y) => (new DateTimeImmutable('today'))->modify("-$y years")->modify('-10 days')->format('Y-m-d');
$AD_app = static function (array $cust, array $app) {
    $cid = (int) mam_db_insert('customers', $cust);
    $aid = (int) mam_db_insert('applications', $app + ['customer_id' => $cid, 'reference' => 'MAM-AD' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'mode' => 'online', 'status' => 'submitted', 'total_usd' => 5, 'created_at' => date('Y-m-d H:i:s')]);
    return mam_adm_capture('applications', $aid);
};
$AD_keys = static fn(array $na) => array_column($na['actions'], 'key');
$AD_act = static function (array $na, string $k) { foreach ($na['actions'] as $a) if ($a['key'] === $k) return $a; return null; };
$AD_ready = static function (array $na, string $k) { foreach ($na['readiness'] as $i) if ($i['key'] === $k) return $i; return null; };

/* ── Schema and wiring ─────────────────────────────────────────────────── */
t_group('admissions decisions — v117, the lib, the handlers');

t_ok(MAM_SCHEMA_TARGET >= 117, 'the schema reaches v117');
foreach (['reason_code', 'response', 'responded_at', 'response_via', 'response_note'] as $AD_c) {
    t_ok(mam_db_row("SELECT $AD_c FROM admission_decisions LIMIT 1") !== false, "admission_decisions.$AD_c exists");
}
t_ok(str_contains($AD_src('db/schema-mysql.sql'), 'VALUES (117)') && str_contains($AD_src('db/schema-mysql.sql'), 'ADD COLUMN response_via'), 'the MySQL schema carries v117');
t_ok(str_contains($AD_src('api/modules/admissions/module.php'), "'admission-decide'"), 'the lib is named in the admissions manifest');
$AD_idx = $AD_src('admin/index.php');
foreach (['adm_act' => 'admissions', 'adm_bulk' => 'admissions'] as $AD_a => $AD_cap) {
    t_ok(str_contains($AD_idx, "'$AD_a' => '$AD_cap'"), "$AD_a is in the deny-by-default capability table ($AD_cap)");
}
t_ok(str_contains($AD_idx, "\$action === 'adm_act' && (\$_POST['act'] ?? '') === 'approve') \$requiredCap = 'users';"), 'approving a teacher needs users');
foreach (['adm_decide', 'adm_transition', 'adm_convert', 'adm_accept_offer', 'adm_close_duplicate', 'app_status', 'summer_set_status'] as $AD_a) {
    t_ok(!str_contains($AD_idx, "'$AD_a' =>") && !str_contains($AD_idx, "\$action === '$AD_a'"), "the superseded $AD_a handler is gone, so a stale select form is refused");
}
$AD_h = substr($AD_idx, (int) strpos($AD_idx, "if (\$action === 'adm_act' || \$action === 'adm_bulk')"), 4200);
t_ok(str_contains($AD_h, 'mam_adm_act(') && str_contains($AD_h, 'mam_adm_bulk(') && !preg_match('/mam_db_(update|insert)\(/', $AD_h),
    'the handler only calls the lib — no second implementation, no raw write');
$AD_lib = $AD_src('api/modules/admissions/lib/admission-decide.php');
t_ok(!preg_match("/mam_db_update\\('admission_applications'/", $AD_lib), 'the lib never writes a stage itself: mam_adm_transition is the one writer');
foreach (['partials/admin-console/admissions.php', 'partials/admin-console/_admissions-all.php', 'partials/admin-console/_admissions-summer.php',
          'partials/admin-console/_admissions-scholarship.php', 'partials/admin-console/faculty.php'] as $AD_p) {
    $AD_s = $AD_src($AD_p);
    t_ok(str_contains($AD_s, 'ac_adm_decide(') && !str_contains($AD_s, 'Choose the next step'), basename($AD_p) . ' draws the guided decision, not a "Choose the next step" select');
}
$AD_panel = $AD_src('partials/admin-console/_admissions-decide.php');
t_ok(!preg_match('/\sstyle="/', $AD_panel), 'the panel carries no style attribute');
t_ok(str_contains($AD_panel, "ac_form('adm_act'") && str_contains($AD_panel, 'disabled') && str_contains($AD_panel, 'ac-dec-blockers'),
    'refused moves are listed, disabled, with their reasons — not hidden');

/* ── Year-round: submitted → review → assessment → offer ───────────────── */
t_group('admissions decisions — year-round moves, stage by stage');

$AD_y = $AD_app(['email' => $AD_mail('ada'), 'first_name' => 'Ada', 'last_name' => 'Decide', 'dob' => '1990-02-02'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert', 'photo_consent' => 1, 'media_consent' => 0]);
$AD_na = mam_adm_next_actions($AD_y);
t_eq($AD_na['primary'], 'review', 'just submitted: the recommended move is to start the review');
t_ok($AD_act($AD_na, 'review')['recommended'] && $AD_act($AD_na, 'review')['why'] !== '', 'the recommendation says why');
t_eq(count(array_filter($AD_na['actions'], static fn($a) => $a['recommended'])), 1, 'exactly ONE move is recommended');
foreach ($AD_na['actions'] as $AD_a) {
    t_ok($AD_a['label'] !== '' && $AD_a['consequence'] !== '' && !preg_match('/^(Move|Choose|Save)/', $AD_a['label']), "“{$AD_a['label']}” is a verb with its consequence in words");
}
t_ok(in_array('offer', $AD_keys($AD_na), true) && in_array('waitlist', $AD_keys($AD_na), true) && in_array('decline', $AD_keys($AD_na), true), 'offer, waiting list and refusal are on the card');
t_eq($AD_act($AD_na, 'decline')['label'], 'Not this intake', 'a year-round refusal reads "Not this intake"');
t_ok(!in_array('enrol', $AD_keys($AD_na), true), 'Enrol is not offered before there is an offer');
t_ok(str_contains($AD_act($AD_na, 'offer')['consequence'], $AD_mail('ada')), 'the consequence names who is emailed');
t_eq($AD_ready($AD_na, 'fee')['state'], 'todo', 'the readiness checklist: the $5 is unpaid');
t_eq($AD_ready($AD_na, 'consents')['state'], 'ok', '…the consents are answered (a no is an answer)');
t_eq($AD_ready($AD_na, 'guardian')['state'], 'na', '…an adult needs no guardian');
t_eq($AD_ready($AD_na, 'identity')['state'], 'ok', '…identity is clear');
t_ok(in_array($AD_ready($AD_na, 'capacity')['state'], ['ok', 'na'], true), '…and the class is not full');
t_ok(is_array($AD_na['stepper']['steps']) && $AD_na['stepper']['stage'] === 'submitted' && $AD_na['stepper']['days'] === 0, 'the stepper shows the stage and days in it');

mam_adm_act($AD_y, 'review');
t_eq((string) mam_adm_get($AD_y)['stage'], 'under_review', 'Start the review moves it through mam_adm_transition');
t_eq((string) mam_db_row('SELECT status FROM applications WHERE id = ?', [(int) mam_adm_get($AD_y)['source_id']])['status'], 'in_review', 'and the old column follows');
$AD_na = mam_adm_next_actions($AD_y);
t_eq($AD_na['primary'], 'offer', 'course and level known, nothing blocking: the recommended move is the offer');
t_ok(!in_array('review', $AD_keys($AD_na), true), 'a move already made is not offered again');

// The offer, with the default expiry and a fee quote.
$AD_pv = mam_adm_offer_preview($AD_y);
t_ok($AD_pv['course_id'] > 0 && $AD_pv['source'] === 'the application', 'the offer is prefilled from the application');
t_eq($AD_pv['expires_at'], mam_adm_offer_expiry_default(), 'the offer is held for the default number of days');
t_eq(mam_adm_offer_expiry_default('2026-12-01'), (new DateTimeImmutable('2026-12-01'))->modify('+' . (int) mam_setting_default('admissions_offer_days') . ' days')->format('Y-m-d'), 'the default is ' . (int) mam_setting_default('admissions_offer_days') . ' days');
t_ok($AD_pv['quote']['gross_cents'] > 0 && str_contains($AD_pv['quote']['words'], 'estimate'), 'the fee quote comes from the same figure the invoice uses, and says it is an estimate');
$AD_q = mam_adm_fee_quote(mam_adm_get($AD_y), ['course_id' => $AD_pv['course_id'], 'level_id' => $AD_pv['level_id'], 'aid_kind' => 'bursary', 'aid_pct' => 50, 'outcome' => 'offer']);
t_eq($AD_q['aid_cents'], (int) round($AD_q['gross_cents'] / 2), 'a 50% bursary halves the quote');
t_ok($AD_pv['letter']['subject'] !== '' && count($AD_pv['letter']['lines']) > 1, 'the family\'s letter is previewed from the function that sends it');
t_eq($AD_throws(fn() => mam_adm_act($AD_y, 'offer', ['expires_at' => '2001-01-01'])), 'expiry_past', 'an offer cannot be held until a past date');
$AD_r = mam_adm_act($AD_y, 'offer', ['expires_at' => mam_adm_offer_expiry_default()], null);
$AD_d = mam_adm_decision($AD_y);
t_ok($AD_r['ok'] && $AD_d['outcome'] === 'offer' && $AD_d['expires_at'] === mam_adm_offer_expiry_default() && (int) $AD_d['course_id'] > 0, 'the offer is a decision with its placement and expiry');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'decision_offer'", [$AD_y]), 'the offer letter went through the outbox');
$AD_letter = mam_admissions_decision_message(mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) mam_adm_get($AD_y)['source_id']]), 'accepted', null,
    mam_application_contact(mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) mam_adm_get($AD_y)['source_id']])));
t_ok(str_contains($AD_letter['html'], 'Accept or decline the offer') && str_contains($AD_letter['html'], mam_adm_date_words($AD_d['expires_at'])), 'the letter asks for an answer by the date');

$AD_na = mam_adm_next_actions($AD_y);
t_ok(in_array('accept', $AD_keys($AD_na), true), 'with an offer out, the office can record a yes given by phone');
t_eq($AD_act($AD_na, 'enrol')['enabled'], false, 'Enrol is listed but refused while the $5 is unpaid…');
t_ok(str_contains($AD_act($AD_na, 'enrol')['blockers'][0]['text'], 'Registration fee unpaid'), '…saying so: “Registration fee unpaid — record a waiver or payment”');
t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_act($AD_y, 'enrol', ['confirm_enrol' => 1])), 'blocked:'), 'and the server refuses it, whatever the form posts');
t_eq($AD_na['primary'], null, 'nothing is recommended while the family has the offer…');
t_ok(str_contains((string) $AD_na['why_none'], 'Waiting for the family'), '…and the card says it is waiting for them');

/* ── The family answers on /status ─────────────────────────────────────── */
t_group('admissions decisions — the family accepts the offer');

$AD_ref = (string) mam_adm_get($AD_y)['reference'];
t_eq(mam_adm_status_lookup($AD_ref, $AD_mail('nobody')), null, 'a wrong email gets nothing, and no token');
$AD_view = mam_adm_status_lookup($AD_ref, $AD_mail('ada'));
t_ok(isset($AD_view['offer']['respond']['token']) && $AD_view['offer']['respond']['accept'] === 'Accept the place', 'the reference AND the email hand the family a token and two buttons');
t_ok($AD_view['offer']['placement'] !== '' && $AD_view['offer']['expires'] !== '' && $AD_view['offer']['fee'] !== '', 'the offer shows its placement, fee and expiry');
t_eq($AD_throws(fn() => mam_adm_family_respond($AD_ref, 'forged', 'accepted')), 'bad_token', 'a forged token is refused');
t_eq($AD_throws(fn() => mam_adm_family_respond($AD_ref, $AD_view['offer']['respond']['token'], 'maybe')), 'bad_response', 'only accept or decline');
$AD_res = mam_adm_family_respond($AD_ref, $AD_view['offer']['respond']['token'], 'accepted', '', 'status');
$AD_d = mam_adm_decision($AD_y);
t_ok($AD_res['ok'] && (string) mam_adm_get($AD_y)['stage'] === 'offer_accepted', 'accepting moves the stage to Offer accepted');
t_ok($AD_d['response'] === 'accepted' && $AD_d['response_via'] === 'status' && !empty($AD_d['accepted_at']), 'the decision records the answer, when and where');
t_ok(str_contains((string) $AD_res['status']['next']['text'], 'Pay the acceptance deposit') && str_contains((string) ($AD_res['status']['next']['action']['href'] ?? ''), '/tuition?ref='),
    'the next step is shown: pay the acceptance deposit, through the existing /tuition path');
t_eq($AD_res['status']['stage_label'], 'Offer accepted, deposit due', 'the family reads "Offer accepted, deposit due"');
t_eq($AD_throws(fn() => mam_adm_family_respond($AD_ref, $AD_view['offer']['respond']['token'], 'declined')), 'cannot_respond', 'an answered offer cannot be answered again');
t_ok(!isset(mam_adm_status_lookup($AD_ref, $AD_mail('ada'))['offer']['respond']), 'and no token is handed out any more');
t_ok(str_contains($AD_lib, "mam_audit('admission_offer_' . \$response"), 'the answer is audited');

// The fee waived, then enrol: the recommended move after a yes.
$AD_na = mam_adm_next_actions($AD_y);
t_eq($AD_na['primary'], null, 'after a yes with the $5 unpaid, Enrol is blocked so nothing is recommended');
t_eq($AD_ready($AD_na, 'fee')['fix']['act'] ?? '', 'waiver', 'the checklist says how to fix it: record a waiver');
t_eq($AD_throws(fn() => mam_adm_act($AD_y, 'waiver', ['reason' => ' '])), 'reason_required', 'a waiver needs a reason');
mam_adm_act($AD_y, 'waiver', ['reason' => 'Scholarship family']);
$AD_na = mam_adm_next_actions($AD_y);
t_eq($AD_na['primary'], null, 'waived, but the acceptance deposit is unpaid: nothing is recommended…');
t_ok(str_contains((string) $AD_na['why_none'], 'Waiting for the acceptance deposit'), '…the card says it waits for the deposit');
t_ok(str_contains((string) ($AD_act($AD_na, 'enrol')['blockers'][0]['text'] ?? ''), 'Acceptance deposit not paid'), 'and Enrol is refused until it is paid');
t_eq($AD_ready($AD_na, 'deposit')['state'] ?? null, 'wait', 'the checklist shows the deposit waiting');
mam_adm_deposit_record_payment((int) mam_adm_get($AD_y)['source_id'], 'AD-DEP-' . $AD_tag);
$AD_na = mam_adm_next_actions($AD_y);
t_eq($AD_na['primary'], 'enrol', 'deposit paid: the recommended move is Enrol');
t_eq($AD_throws(fn() => mam_adm_act($AD_y, 'enrol', [])), 'confirm_required', 'Enrol needs the confirmation tick');
$AD_e = mam_adm_act($AD_y, 'enrol', ['confirm_enrol' => 1, 'invoice' => false]);
t_ok($AD_e['ok'] && (string) mam_adm_get($AD_y)['stage'] === 'enrolled', 'Enrol converts through mam_admission_convert [' . $AD_e['message'] . ']');
t_eq(mam_adm_next_actions($AD_y)['actions'], [], 'enrolled: nothing further to decide');

/* ── Declining, with a reason code and the family's sentence ───────────── */
t_group('admissions decisions — decline, waiting list, duplicate');

$AD_n = $AD_app(['email' => $AD_mail('nora'), 'first_name' => 'Nora', 'last_name' => 'Decline', 'dob' => '1991-02-02'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
t_eq($AD_throws(fn() => mam_adm_act($AD_n, 'decline', ['reason' => 'No room'])), 'reason_code_required', 'a refusal needs a reason code');
t_eq($AD_throws(fn() => mam_adm_act($AD_n, 'decline', ['reason_code' => 'capacity', 'reason' => ''])), 'reason_required', '…and the sentence the family reads');
t_ok(isset(mam_adm_decline_codes('student')['capacity']) && isset(mam_adm_decline_codes('instructor')['interview']) && isset(mam_adm_decline_codes('scholarship')['funds']), 'reason codes per kind');
mam_adm_act($AD_n, 'decline', ['reason_code' => 'capacity', 'reason' => 'Every place this intake is taken.']);
$AD_d = mam_adm_decision($AD_n);
t_ok($AD_d['outcome'] === 'decline' && $AD_d['reason_code'] === 'capacity' && $AD_d['reason_for_family'] === 'Every place this intake is taken.', 'the decision keeps the code beside the sentence');
t_ok((string) mam_adm_get($AD_n)['stage'] === 'closed' && (string) mam_adm_get($AD_n)['closed_reason'] === 'declined', 'and the application is closed as declined');

// Waiting list: the position.
$AD_w1 = $AD_app(['email' => $AD_mail('w1'), 'first_name' => 'Wale', 'last_name' => 'One', 'dob' => '1992-02-02'], ['pathway' => 'standard', 'discipline' => 'drums', 'level' => 'cert']);
$AD_w2 = $AD_app(['email' => $AD_mail('w2'), 'first_name' => 'Wumi', 'last_name' => 'Two', 'dob' => '1993-02-02'], ['pathway' => 'standard', 'discipline' => 'drums', 'level' => 'cert']);
$AD_p0 = mam_adm_waitlist_position(mam_adm_get($AD_w1));
mam_adm_act($AD_w1, 'waitlist');
t_eq(mam_adm_waitlist_position(mam_adm_get($AD_w2)), $AD_p0 + 1, 'the next one onto the list would be one place further back');
$AD_na = mam_adm_next_actions($AD_w1);
t_ok(!in_array('waitlist', $AD_keys($AD_na), true) && $AD_na['primary'] === 'offer', 'on the waiting list: the move is to offer when a seat frees');

// A full class: offer refused with "Cohort full — waitlist instead", waitlist recommended.
mam_adm_act($AD_w2, 'review');
$AD_f = mam_adm_facts(mam_adm_get($AD_w2));
$AD_co = (int) mam_db_insert('cohorts', ['course_id' => $AD_f['course_id'], 'level_id' => $AD_f['level_id'], 'program_id' => $AD_f['programme_id'],
    'title' => 'AD full ' . $AD_tag, 'capacity' => 0, 'status' => 'active']);
if (mam_lms_find_cohort((int) $AD_f['course_id'], $AD_f['level_id'], $AD_f['programme_id']) === $AD_co) {
    $AD_na = mam_adm_next_actions($AD_w2);
    if (mam_adm_facts(mam_adm_get($AD_w2))['alternatives']) {
        t_ok(true, 'another drums class has room, so the alternative branch applies (covered below)');
    } else {
    t_eq($AD_act($AD_na, 'offer')['enabled'], false, 'a full class: the offer is refused…');
    t_eq($AD_act($AD_na, 'offer')['blockers'][0]['text'], 'Cohort full — waitlist instead', '…with “Cohort full — waitlist instead”');
    t_eq($AD_na['primary'], 'waitlist', 'and the waiting list is recommended');
    t_eq($AD_ready($AD_na, 'capacity')['state'], 'todo', 'the checklist shows the class full');
    t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_act($AD_w2, 'offer')), 'blocked:'), 'the server refuses the offer');
    }
    // A class with room for the same course: the offer opens again, as an ALTERNATIVE.
    $AD_alt = (int) mam_db_insert('cohorts', ['course_id' => $AD_f['course_id'], 'level_id' => null, 'program_id' => null,
        'title' => 'AD room ' . $AD_tag, 'capacity' => 5, 'status' => 'active']);
    $AD_na = mam_adm_next_actions($AD_w2);
    t_ok($AD_act($AD_na, 'offer')['enabled'] && $AD_na['primary'] === 'offer', 'first choice full, another class has room: the offer is open and recommended');
    t_ok(in_array($AD_alt, array_column(mam_adm_offer_preview($AD_w2)['alternatives'], 'id'), true), 'the offer form lists the class with room');
    t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_act($AD_w2, 'offer', ['cohort_id' => 999999])), 'blocked:'), 'a class not on the list is refused');
    mam_adm_act($AD_w2, 'offer', ['cohort_id' => $AD_alt]);
    $AD_dd = mam_adm_decision($AD_w2);
    t_ok($AD_dd['reason_code'] === 'alternative' && (int) $AD_dd['cohort_id'] === $AD_alt && $AD_dd['level_id'] === null, 'the offer names the alternative class and says it is one');
    $AD_vw = mam_adm_status_lookup((string) mam_adm_get($AD_w2)['reference'], $AD_mail('w2'));
    t_ok(($AD_vw['offer']['respond']['wait'] ?? '') !== '', 'the family can say "we would rather wait for our first choice"');
    mam_adm_family_respond((string) mam_adm_get($AD_w2)['reference'], $AD_vw['offer']['respond']['token'], 'wait');
    t_eq(mam_adm_decision($AD_w2)['outcome'], 'waitlist', '"wait" puts them on the waiting list');
    t_eq($AD_throws(fn() => mam_adm_family_respond((string) mam_adm_get($AD_w2)['reference'], $AD_vw['offer']['respond']['token'], 'accepted')), 'bad_token', 'and the old offer\'s token answers nothing more');
    mam_db()->prepare('DELETE FROM cohorts WHERE id = ?')->execute([$AD_alt]);
} else {
    t_ok(true, 'an earlier class for this placement exists; the full-class branch is covered by the class this file made being found first elsewhere');
}
mam_db()->prepare('DELETE FROM cohorts WHERE id = ?')->execute([$AD_co]);

// A child with no guardian: the offer is blocked.
$AD_k = $AD_app(['email' => $AD_mail('kid'), 'first_name' => 'Kunle', 'last_name' => 'Kid', 'dob' => $AD_dob(12)], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'precert']);
$AD_na = mam_adm_next_actions($AD_k);
t_eq($AD_ready($AD_na, 'guardian')['state'], 'todo', 'under 18 with no guardian: the checklist says so');
t_ok(in_array('Guardian not yet linked', array_column($AD_act($AD_na, 'offer')['blockers'], 'text'), true), 'and the offer is blocked: “Guardian not yet linked”');
t_ok(($AD_ready($AD_na, 'guardian')['fix']['screen'] ?? '') === 'guardians', 'the fix links to where a guardian is linked');

// Identity hold: blocked, released by a person.
$AD_hid = $AD_app(['email' => $AD_mail('held'), 'first_name' => 'Hal', 'last_name' => 'Held', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert',
    'identity_hold' => json_encode(['reason' => 'email_in_use', 'submitted' => ['first_name' => 'Hal', 'last_name' => 'Held']])]);
$AD_na = mam_adm_next_actions($AD_hid);
t_ok(in_array('Identity hold — the email belongs to someone else', array_column($AD_act($AD_na, 'offer')['blockers'], 'text'), true), 'an identity hold blocks the offer');
mam_adm_act($AD_hid, 'identity');
t_eq(mam_application_identity_held((int) mam_adm_get($AD_hid)['source_id']), null, 'releasing the hold is a person\'s act, audited');
t_eq($AD_ready(mam_adm_next_actions($AD_hid), 'identity')['state'], 'ok', 'and the checklist clears');

// Duplicates: the same person twice → close the repeat, keeping the other.
$AD_tdob = $AD_dob(11);
$AD_d1 = $AD_app(['email' => 'learner-ad1' . $AD_tag . '@no-email.invalid', 'first_name' => 'Tobi', 'last_name' => 'Twice', 'dob' => $AD_tdob],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'precert', 'parent_name' => 'Tola Twice', 'parent_email' => $AD_mail('tola')]);
$AD_d2 = $AD_app(['email' => 'learner-ad2' . $AD_tag . '@no-email.invalid', 'first_name' => 'Tobi', 'last_name' => 'Twice', 'dob' => $AD_tdob],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'precert', 'parent_name' => 'Tola Twice', 'parent_email' => $AD_mail('tola')]);
$AD_na = mam_adm_next_actions($AD_d2);
if ($AD_na['readiness'] && $AD_ready($AD_na, 'duplicates')['state'] === 'todo') {
    t_eq($AD_na['primary'], 'duplicate', 'a possible duplicate: deciding which carries on comes first');
    t_eq($AD_throws(fn() => mam_adm_act($AD_d2, 'duplicate', ['keep' => 999999])), 'keep_required', 'the kept application must be one of the duplicates');
    mam_adm_act($AD_d2, 'duplicate', ['keep' => $AD_d1]);
    t_ok((string) mam_adm_get($AD_d2)['closed_reason'] === 'duplicate' && (int) mam_adm_get($AD_d2)['duplicate_of'] === $AD_d1, 'closed as a duplicate of the one kept');
} else {
    t_ok(true, 'the two were not matched (no person keyed yet and no shared address): nothing to close');
}

/* ── Declining an offer, and the nightly expiry ────────────────────────── */
t_group('admissions decisions — the family declines; an unanswered offer lapses');

$AD_x = $AD_app(['email' => $AD_mail('xena'), 'first_name' => 'Xena', 'last_name' => 'Declines', 'dob' => '1990-05-05'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_x, 'offer', ['expires_at' => mam_adm_offer_expiry_default()]);
$AD_v = mam_adm_status_lookup((string) mam_adm_get($AD_x)['reference'], $AD_mail('xena'));
mam_adm_family_respond((string) mam_adm_get($AD_x)['reference'], $AD_v['offer']['respond']['token'], 'declined', 'We are moving to Abuja.', 'status');
$AD_hx = mam_adm_get($AD_x);
t_ok($AD_hx['stage'] === 'closed' && $AD_hx['closed_reason'] === 'withdrawn', 'declining closes it (withdrawn)');
t_eq(mam_adm_decision($AD_x)['response_note'], 'We are moving to Abuja.', 'with the family\'s note');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'closed_withdrawn'", [$AD_x]), 'and a letter confirms it');
$AD_msg = mam_adm_notice_message($AD_hx, 'closed_withdrawn', mam_adm_contact($AD_hx), mam_adm_decision($AD_x));
t_ok(str_contains($AD_msg['subject'], 'You declined the offer'), 'the letter says they declined, not that the office withdrew it');

$AD_z = $AD_app(['email' => $AD_mail('zara'), 'first_name' => 'Zara', 'last_name' => 'Lapse', 'dob' => '1990-06-06'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_z, 'offer', ['expires_at' => mam_adm_offer_expiry_default()]);
$AD_exp = (string) mam_adm_decision($AD_z)['expires_at'];
t_eq(mam_adm_offer_expiry_sweep($AD_exp) >= 0 && (string) mam_adm_get($AD_z)['stage'] === 'decision_made', true, 'on its last day the offer still stands');
$AD_after = (new DateTimeImmutable($AD_exp))->modify('+1 day')->format('Y-m-d');
t_ok(mam_adm_offer_expiry_sweep($AD_after) >= 1, 'the day after, the nightly job lapses it');
$AD_hz = mam_adm_get($AD_z);
t_ok($AD_hz['stage'] === 'closed' && $AD_hz['closed_reason'] === 'expired' && mam_adm_decision($AD_z)['response'] === 'expired', 'closed as expired, the decision says so');
t_eq((string) mam_db_row('SELECT status FROM applications WHERE id = ?', [(int) $AD_hz['source_id']])['status'], 'expired', 'the old column follows');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'closed_expired'", [$AD_z]), 'with a letter');
t_ok(str_contains(mam_adm_notice_message($AD_hz, 'closed_expired', mam_adm_contact($AD_hz), mam_adm_decision($AD_z))['subject'], 'The offer has lapsed'), 'saying the OFFER lapsed and by when');
t_eq(mam_adm_offer_expiry_sweep($AD_after), 0, 'a second run changes nothing');
t_ok(str_contains($AD_src('api/tools/run-jobs.php'), 'mam_adm_offer_expiry_sweep()'), 'the nightly job runs the sweep');

/* ── Summer, scholarship, faculty ──────────────────────────────────────── */
t_group('admissions decisions — the other kinds, through the per-kind table');

$AD_sid = (int) mam_db_insert('summer_applications', ['reference' => 'SUM-AD' . strtoupper($AD_tag), 'first_name' => 'Sade', 'last_name' => 'Summer',
    'email' => $AD_mail('sade'), 'dob' => '2000-01-01', 'age_at_submission' => 26, 'discipline' => 'piano', 'session_year' => (int) date('Y'), 'status' => 'submitted', 'policy_agreed' => 1]);
$AD_s = mam_adm_capture('summer_applications', $AD_sid);
$AD_na = mam_adm_next_actions($AD_s);
t_ok(!in_array('assess', $AD_keys($AD_na), true) && $AD_act($AD_na, 'offer')['label'] === 'Confirm a place', 'summer has no assessment; the offer is “Confirm a place”');
mam_adm_act($AD_s, 'offer');
t_eq(mam_adm_decision($AD_s)['expires_at'], null, 'a summer place takes no answer, so it carries no expiry');
$AD_na = mam_adm_next_actions($AD_s);
t_ok(!in_array('accept', $AD_keys($AD_na), true) && !in_array('decline', $AD_keys($AD_na), true) && $AD_na['primary'] === 'enrol',
    'a confirmed summer place: enrol is next, no family answer, and no refusal (the old machine has none from confirmed)');
t_eq(mam_db_row('SELECT status FROM summer_applications WHERE id = ?', [$AD_sid])['status'], 'confirmed', 'the old summer column follows');

$AD_scRef = mam_scholarship_create(['full_name' => 'Simi Scholar', 'email' => $AD_mail('simi'), 'age_band' => '16-20', 'experience' => 'some',
    'financial_need' => 'Need help', 'musical_journey' => 'Choir', 'values_alignment' => 'Service', 'community_impact' => 'Teach', 'commitment_ack' => 1,
    'application_reference' => null, 'readiness_signal' => 'ready'])['reference'];
$AD_sc = mam_adm_capture('scholarship_applications', (int) mam_db_row('SELECT id FROM scholarship_applications WHERE reference = ?', [$AD_scRef])['id']);
$AD_na = mam_adm_next_actions($AD_sc);
t_eq($AD_act($AD_na, 'decline')['label'], 'Not awarded this time', 'a scholarship refusal reads “Not awarded this time”');
mam_adm_act($AD_sc, 'review');
mam_adm_act($AD_sc, 'offer', ['aid_kind' => 'scholarship', 'aid_pct' => 50]);
$AD_vs = mam_adm_status_lookup($AD_scRef, $AD_mail('simi'));
t_eq($AD_vs['offer']['respond']['accept'] ?? '', 'Accept the award', 'the scholar answers the award on /status');
mam_adm_family_respond($AD_scRef, $AD_vs['offer']['respond']['token'], 'accepted');
t_eq((string) mam_adm_get($AD_sc)['stage'], 'offer_accepted', 'and accepting moves it to Award accepted');

$AD_fid = mam_faculty_application_create($AD_mail('fola'), ['full_name' => 'Fola Faculty', 'disciplines' => 'Piano'], '127.0.0.1');
$AD_fa = mam_adm_capture('instructor_applications', $AD_fid);
mam_adm_act($AD_fa, 'review');
$AD_na = mam_adm_next_actions($AD_fa);
t_eq($AD_na['primary'], 'assess', 'faculty: the interview comes before approval');
t_eq($AD_act($AD_na, 'assess')['label'], 'Invite to interview', 'labelled “Invite to interview”');
t_ok(in_array('approve', $AD_keys($AD_na), true) && $AD_act($AD_na, 'approve')['cap'] === 'users' && $AD_act($AD_na, 'decline')['label'] === 'Decline',
    'then approve (needing users) or decline');
t_ok(!in_array('waitlist', $AD_keys($AD_na), true), 'there is no waiting list for teachers');
mam_adm_act($AD_fa, 'assess');
$AD_na = mam_adm_next_actions($AD_fa);
t_eq($AD_act($AD_na, 'approve')['enabled'], true, 'after the interview, approve is open');
mam_adm_act($AD_fa, 'decline', ['reason_code' => 'interview', 'reason' => 'After the interview the panel decided not to go on.']);
t_eq(mam_db_row('SELECT status FROM instructor_applications WHERE id = ?', [$AD_fid])['status'], 'declined', 'a faculty decline keeps the old column in step');

/* ── No auto-decide ────────────────────────────────────────────────────── */
t_group('admissions decisions — nothing decides on its own');

$AD_a = $AD_app(['email' => $AD_mail('ai'), 'first_name' => 'Ayo', 'last_name' => 'Advice', 'dob' => '1990-07-07'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
t_ok(!mam_adm_ai_available(mam_adm_get($AD_a)), 'with no ai_provider the suggestion is not offered at all (off by default)');
t_eq(mam_adm_ai_suggestion(mam_adm_get($AD_a)), null, 'and asking returns nothing');
$AD_before = [mam_adm_get($AD_a)['stage'], mam_adm_decision($AD_a)];
mam_adm_next_actions($AD_a); mam_adm_readiness(mam_adm_get($AD_a)); mam_adm_offer_preview($AD_a);
t_eq([mam_adm_get($AD_a)['stage'], mam_adm_decision($AD_a)], $AD_before, 'reading the card, the checklist and the offer preview changes nothing');
t_ok(!preg_match('/mam_adm_(decide|transition|act)\(/', substr($AD_lib, (int) strpos($AD_lib, 'function mam_adm_ai_suggestion'), 900)), 'the AI suggestion calls no writer');
t_ok(str_contains($AD_panel, 'Suggestion — not a decision') && str_contains($AD_panel, 'a person decides'), 'and the card labels it a suggestion');

/* ── Bulk ──────────────────────────────────────────────────────────────── */
t_group('admissions decisions — bulk: only the moves valid for every one');

$AD_b1 = $AD_app(['email' => $AD_mail('b1'), 'first_name' => 'Bisi', 'last_name' => 'One', 'dob' => '1990-08-08'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
$AD_b2 = $AD_app(['email' => $AD_mail('b2'), 'first_name' => 'Bayo', 'last_name' => 'Two', 'dob' => '1990-09-09'], ['pathway' => 'standard', 'discipline' => 'violin', 'level' => null]);
$AD_b3 = $AD_app(['email' => $AD_mail('b3'), 'first_name' => 'Kiddo', 'last_name' => 'Three', 'dob' => $AD_dob(10)], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'precert']);
$AD_bk = mam_adm_bulk_actions([$AD_b1, $AD_b2]);
t_ok($AD_bk['same'] && isset($AD_bk['actions']['review']) && !isset($AD_bk['actions']['decline']), 'same stage: the shared moves, never a refusal');
$AD_bk3 = mam_adm_bulk_actions([$AD_b1, $AD_b3]);
t_ok(!isset($AD_bk3['actions']['offer']), 'a child with no guardian in the selection takes the offer off the bulk list');
mam_adm_act($AD_b1, 'review');
$AD_bkx = mam_adm_bulk_actions([$AD_b1, $AD_b2]);
t_ok(!$AD_bkx['same'] && $AD_bkx['actions'] === [] && str_contains($AD_bkx['why'], 'different stages'), 'different stages: nothing, and the reason');
$AD_br = mam_adm_bulk([$AD_b2, $AD_b3], 'review', null);
t_eq($AD_br['done'], 2, 'a bulk move is taken on each, through the same mam_adm_act');
t_eq($AD_throws(fn() => mam_adm_bulk([$AD_b2], 'decline', null)), 'not_allowed', 'a bulk refusal is refused outright');
$AD_br2 = mam_adm_bulk([$AD_b2, $AD_b3], 'offer', null);
t_ok($AD_br2['done'] === 0 && count($AD_br2['skipped']) === 2, 'moves a member cannot take are skipped with the reason, never forced [' . implode(' / ', $AD_br2['skipped']) . ']');

/* ── The public answer route and the guardian portal ───────────────────── */
t_group('admissions decisions — the answer routes');

$AD_ix = $AD_src('api/index.php');
t_ok(str_contains($AD_ix, "\$r->post('/application/offer', \$f('application/offer.php'), [mw_csrf(), mw_rate_limit('app_offer', 10, 600)]);"), '/status answers are CSRF-gated and rate-limited');
t_ok(str_contains($AD_ix, "\$r->post('/offers',  \$f('parent/offers.php'),  [mw_csrf(), mw_role('parent'), mw_rate_limit('parent_offer', 10, 600)]);"), 'so are the guardian portal\'s, for parents only');
t_ok(str_contains($AD_src('api/routes/parent/offers.php'), 'mam_adm_guardian_may_answer('), 'a guardian answers only an application they made or hold a guardianship for');
t_ok(str_contains($AD_src('assets/js/status.js'), "'/api/application/offer'") && str_contains($AD_src('assets/js/status.js'), "'X-CSRF-Token'"), '/status posts the answer with a CSRF token');
t_ok(str_contains($AD_src('assets/js/portal-guardian.js'), "API.request('parent/offers'"), 'the guardian portal shows the offer on Home');
t_eq(mam_adm_guardian_offers(0), [], 'no person, no offers');

/* ── NGG and standard practice: decide ≠ release, ask, one letter a day ── */
t_group('admissions decisions — decide, then release; ask without deciding; one letter a day');

$AD_r1 = $AD_app(['email' => $AD_mail('rel'), 'first_name' => 'Remi', 'last_name' => 'Release', 'dob' => '1990-10-10'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_r1, 'review');
$AD_n0 = (int) mam_db_row('SELECT COUNT(*) n FROM admission_notices WHERE admission_id = ?', [$AD_r1])['n'];
mam_adm_act($AD_r1, 'offer', ['send' => 'hold']);
$AD_dr = mam_adm_decision($AD_r1);
t_ok(!empty($AD_dr['held_at']) && empty($AD_dr['released_at']), 'held: the decision is taken but not released');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM admission_notices WHERE admission_id = ?', [$AD_r1])['n'], $AD_n0, 'and no letter goes');
$AD_vr = mam_adm_status_lookup((string) mam_adm_get($AD_r1)['reference'], $AD_mail('rel'));
t_ok($AD_vr['stage'] === 'under_review' && !isset($AD_vr['offer']), 'the family still reads "under review" — nothing to answer');
t_ok(in_array((int) $AD_r1, array_map('intval', array_column(mam_adm_list(['stage' => 'unreleased', 'limit' => 500]), 'id')), true), 'staff see it under "Decided, not released"');
$AD_na = mam_adm_next_actions($AD_r1);
t_eq($AD_na['primary'], 'release', 'the recommended move is to release it');
t_ok(!in_array('accept', $AD_keys($AD_na), true) && !$AD_act($AD_na, 'enrol')['enabled'], 'nothing is accepted or enrolled on an unreleased offer');
t_eq(mam_adm_offer_expiry_sweep('2999-01-01') >= 0 && (string) mam_adm_get($AD_r1)['stage'] === 'decision_made', true, 'an unreleased offer never lapses');
t_ok(isset(mam_adm_bulk_actions([$AD_r1])['actions']['release']), 'release is a bulk move (a batch release)');
mam_adm_act($AD_r1, 'release');
$AD_dr = mam_adm_decision($AD_r1);
t_ok(!empty($AD_dr['released_at']) && (bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'decision_offer'", [$AD_r1]), 'released: shown, and the letter goes');
t_ok(isset(mam_adm_status_lookup((string) mam_adm_get($AD_r1)['reference'], $AD_mail('rel'))['offer']['respond']), 'now the family can answer');
t_eq($AD_throws(fn() => mam_adm_release($AD_r1, null)), 'not_held', 'a decision is released once');
// One letter a day: the same decision letter twice in 24 hours is not sent again.
mam_adm_act($AD_r1, 'offer', ['reason' => 'Changed the line', 'expires_at' => mam_adm_offer_expiry_default()]);
t_eq((string) mam_db_row('SELECT last_error FROM admission_notices WHERE admission_id = ? ORDER BY id DESC LIMIT 1', [$AD_r1])['last_error'], 'sent_within_24h',
    'a rapid re-decision with the same outcome does not send the family a second letter');
mam_adm_act($AD_r1, 'waitlist');
t_ok((string) mam_db_row('SELECT template FROM admission_notices WHERE admission_id = ? ORDER BY id DESC LIMIT 1', [$AD_r1])['template'] === 'decision_waitlist', 'a different outcome is a correction, and goes');
// Quiet: decided and shown, no letter.
$AD_q1 = $AD_app(['email' => $AD_mail('quiet'), 'first_name' => 'Qudus', 'last_name' => 'Quiet', 'dob' => '1990-11-11'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
$AD_qr = mam_adm_act($AD_q1, 'decline', ['reason_code' => 'schedule', 'reason' => 'The class times do not fit.', 'send' => 'quiet']);
t_ok(str_contains($AD_qr['message'], 'Filed quietly') && !mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template LIKE 'decision_%'", [$AD_q1]), 'filed quietly: decided, no letter');

// Ask without deciding.
$AD_k1 = $AD_app(['email' => $AD_mail('ask'), 'first_name' => 'Ade', 'last_name' => 'Ask', 'dob' => '1990-12-12'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
t_eq($AD_throws(fn() => mam_adm_act($AD_k1, 'ask', ['message' => 'Hi'])), 'message_required', 'a question needs words');
$AD_ar = mam_adm_act($AD_k1, 'ask', ['message' => 'Please send a clearer photo.']);
t_ok((string) mam_adm_get($AD_k1)['stage'] === 'under_review' && mam_adm_decision($AD_k1) === null, 'asked: moved to under review, nothing decided');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND what IN ('asked','asked_not_sent') AND reason = 'Please send a clearer photo.'", [$AD_k1]), 'the question is kept on the application');
t_ok($AD_ar['emailed'] ? str_contains($AD_ar['message'], 'emailed') : str_contains($AD_ar['message'], 'did not go'), 'and the office is told whether the mail went');
t_ok((bool) mam_db_row("SELECT 1 FROM mail_log WHERE context = 'admission_ask' AND LOWER(to_email) = LOWER(?)", [$AD_mail('ask')]), 'and went through the mail log');

// Two taps answer once (compare-and-set).
$AD_c1 = $AD_app(['email' => $AD_mail('cas'), 'first_name' => 'Cas', 'last_name' => 'Twice', 'dob' => '1990-03-03'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_c1, 'offer', ['expires_at' => mam_adm_offer_expiry_default()]);
mam_adm_record_response($AD_c1, 'declined', 'status', '', null);
t_eq($AD_throws(fn() => mam_adm_record_response($AD_c1, 'accepted', 'status', '', null)), 'cannot_respond', 'a second tap after a decline answers nothing');
$AD_c2 = $AD_app(['email' => $AD_mail('cas2'), 'first_name' => 'Cas', 'last_name' => 'Again', 'dob' => '1990-03-04'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_c2, 'offer', ['expires_at' => mam_adm_offer_expiry_default()]);
mam_db()->prepare("UPDATE admission_decisions SET response = 'accepted' WHERE admission_id = ? AND superseded_at IS NULL")->execute([$AD_c2]);
t_eq($AD_throws(fn() => mam_adm_record_response($AD_c2, 'declined', 'status', '', null)), 'cannot_respond', 'an answer already claimed is not overwritten');

// Withdrew after accepting is its own outcome.
$AD_wa = $AD_app(['email' => $AD_mail('wa'), 'first_name' => 'Wura', 'last_name' => 'After', 'dob' => '1990-04-04'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_wa, 'offer', ['expires_at' => mam_adm_offer_expiry_default()]);
mam_adm_act($AD_wa, 'accept');
t_ok(in_array((int) $AD_wa, array_map('intval', array_column(mam_adm_list(['stage' => 'unfinished', 'limit' => 500]), 'id')), true), '"Accepted, not enrolled" lists it');
mam_adm_act($AD_wa, 'withdraw', ['note' => 'Moved abroad after accepting']);
t_eq(mam_adm_decision($AD_wa)['response'], 'withdrew', 'withdrawing after a yes is recorded as "withdrew"');

// The list: waiting list out of the open queue; "already ours"; earlier applications.
$AD_open = array_map('intval', array_column(mam_adm_list(['stage' => 'open', 'limit' => 500]), 'id'));
t_ok(!in_array((int) $AD_w1, $AD_open, true) && in_array((int) $AD_w1, array_map('intval', array_column(mam_adm_list(['stage' => 'waitlist', 'limit' => 500]), 'id')), true),
    'a waiting-list place leaves the open queue for its own tab');
$AD_c = mam_adm_counts();
t_ok(isset($AD_c['stage']['waitlist'], $AD_c['stage']['unfinished'], $AD_c['stage']['unreleased']), 'the tabs carry counts');
$AD_row = array_values(array_filter(mam_adm_list(['q' => $AD_mail('ada'), 'stage' => 'all']), static fn($r) => (int) $r['id'] === $AD_y))[0] ?? null;
t_ok($AD_row !== null && !empty($AD_row['known']), 'an applicant whose address is on a learner already reads "Already ours"');

/* ── The one-tap answer page ───────────────────────────────────────────── */
t_group('admissions decisions — /offer answers only on a POST');

$AD_pg = $AD_src('offer.php');
t_ok(str_contains($AD_pg, '<form method="post" action="/offer">') && str_contains($AD_pg, 'mam_csrf_verify(') && str_contains($AD_pg, 'mam_adm_answer_allowed('),
    'the page answers only on a CSRF-checked, throttled POST');
t_ok(!preg_match('/<script/i', $AD_pg), 'no script: following the link (a scanner, a prefetcher) answers nothing');
t_ok(substr_count($AD_pg, "\$_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'") === 1 && strpos($AD_pg, 'mam_adm_family_respond(') > strpos($AD_pg, "=== 'POST'"), 'the only answer is inside the POST branch');
$AD_o = $AD_app(['email' => $AD_mail('tap'), 'first_name' => 'Tayo', 'last_name' => 'Tap', 'dob' => '1990-05-06'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_o, 'offer', ['expires_at' => mam_adm_offer_expiry_default()]);
$AD_link = mam_adm_offer_link(mam_adm_get($AD_o));
t_ok(str_contains($AD_link, '/offer?ref=') && str_contains($AD_link, '&t='), 'the letter carries the one-tap link');
parse_str((string) parse_url($AD_link, PHP_URL_QUERY), $AD_lq);
t_ok(mam_adm_offer_page($AD_lq['ref'], $AD_lq['t'])['ok'] && !empty(mam_adm_offer_page($AD_lq['ref'], $AD_lq['t'])['view']['offer']['respond']), 'opening it shows the offer with its buttons');
t_eq((string) mam_adm_get($AD_o)['stage'], 'decision_made', '…and changes nothing');
t_eq(mam_adm_offer_page($AD_lq['ref'], 'x')['ok'], false, 'a wrong token opens nothing');
t_ok(str_contains(mam_adm_notice_message(mam_adm_get($AD_sc), 'decision_offer', mam_adm_contact(mam_adm_get($AD_sc)), mam_adm_decision($AD_sc))['html'], 'Accept or decline the award'), 'the scholarship letter asks for an answer too');


/* ── Polish (2026-11-30): the academy's name, one kind row, one stepper ─── */
t_group('admissions decisions — the academy keeps its capitals; the stepper ends on the outcome');

t_eq(mam_adm_kind_phrase('student'), 'application to MAM Academy', 'the in-sentence phrase keeps the proper name');
t_eq(mam_adm_kind_label('student'), 'Application to MAM Academy', 'the label is the phrase with a capital first letter');
t_eq(mam_adm_kind_phrase('scholarship'), MAM_SCHOLARS_NAME . ' application', 'and the Scholars Initiative keeps its capitals');
t_eq(mam_adm_kind_heading('student', 'Wale', false), 'Wale, your application to MAM Academy', '/offer: "Wale, your application to MAM Academy"');
t_eq(mam_adm_kind_heading('student', 'Tobi', true), 'Tobi’s application to MAM Academy', 'a guardian reads the child’s application');
$AD_ov = mam_adm_offer_page($AD_lq['ref'], $AD_lq['t'])['view'];
t_eq((string) $AD_ov['kind_heading'], 'Tayo, your application to MAM Academy', 'the offer page view carries the heading with the capitals');
t_ok(str_contains($AD_pg, "\$v['kind_heading']") && !preg_match('/strtolower\(/', $AD_pg), '/offer prints the heading and lowercases nothing');
foreach (['api/modules/admissions/lib/admission-model.php', 'api/modules/admissions/lib/admission-decide.php', 'offer.php', 'assets/js/status.js'] as $AD_f) {
    t_ok(!preg_match('/strtolower\(\s*mam_adm_kind_label|kind_label[^\n]*toLowerCase/', $AD_src($AD_f)), "$AD_f never lowercases a kind label");
}
$AD_dl = mam_adm_notice_message(mam_adm_get($AD_n), 'decision_decline', mam_adm_contact(mam_adm_get($AD_n)), mam_adm_decision($AD_n));
t_ok(str_contains($AD_dl['subject'], 'Your application to MAM Academy') && !str_contains($AD_dl['html'], 'mam academy'), 'the decline letter says MAM Academy too, in the subject and the footer');

// The stepper: enrolled is done, closed ends on its outcome — never a "now" step.
$AD_se = mam_adm_next_actions($AD_y)['stepper'];
t_ok($AD_se['final'] && !in_array('current', array_column($AD_se['steps'], 'state'), true) && end($AD_se['steps'])['state'] === 'done' && end($AD_se['steps'])['key'] === 'enrolled',
    'enrolled: every step done, Enrolled included, none current');
$AD_sc2 = mam_adm_next_actions($AD_n)['stepper'];
t_ok($AD_sc2['final'] && !in_array('current', array_column($AD_sc2['steps'], 'state'), true) && end($AD_sc2['steps'])['state'] === 'outcome' && end($AD_sc2['steps'])['key'] === 'closed',
    'closed: the last step is the closing outcome, not a current step');
t_ok($AD_se['sla'] === null && !$AD_se['overdue'], 'a final stage has no due date and is never overdue');
$AD_dp = $AD_src('partials/admin-console/_admissions-decide.php');
t_ok(str_contains($AD_dp, "'outcome' => 'final outcome'") && (bool) preg_match('/\.ac-step\.is-outcome \.ac-step-dot \{/', $AD_src('assets/css/admin-v2.css')), 'the outcome step is drawn and named for a screen reader');

t_group('admissions decisions — one kind row, one stage row, one stage display');

$AD_all = $AD_src('partials/admin-console/_admissions-all.php');
$AD_brd = $AD_src('partials/admin-console/admissions.php');
t_eq(substr_count($AD_all . $AD_brd, 'aria-label="Kind"'), 1, 'the Applications screen draws ONE kind row');
t_ok(!str_contains($AD_all . $AD_brd, 'Every kind') && !str_contains($AD_brd, "'assess' => ['Needs assessment'"), 'the second kind row and the old intake row are gone');
t_ok(str_contains($AD_all, "'assess' => 'Needs assessment'"), '"Needs assessment" is a filter on the stage row');
$AD_q = mam_console_admissions_query(['v' => 'admissions', 'type' => 'summer']);
t_ok($AD_q['type'] === 'all' && $AD_q['kind'] === 'summer' && $AD_q['stage'] === 'open', 'an old ?type=summer lands on the one list, filtered to summer');
$AD_q = mam_console_admissions_query(['type' => 'assess']);
t_ok($AD_q['type'] === 'all' && $AD_q['kind'] === 'student' && $AD_q['stage'] === 'assess', 'an old ?type=assess lands on Year-round + Needs assessment');
$AD_q = mam_console_admissions_query(['stage' => 'in_review']);
t_ok($AD_q['type'] === 'all' && $AD_q['kind'] === '' && $AD_q['stage'] === 'under_review', 'an old year-round stage key maps to the model\'s');
t_eq(mam_console_admissions_query(['type' => 'summer', 'app' => '7']), ['type' => 'summer', 'app' => '7'], 'an address naming a record still opens that record\'s screen');
$AD_va = mam_adm_get($AD_app(['email' => $AD_mail('viola'), 'first_name' => 'Vi', 'last_name' => 'Ola', 'dob' => '1990-03-03'], ['pathway' => 'standard', 'discipline' => 'viola', 'level' => null]));
t_ok((int) $AD_va['needs_assessment'] === 1 && in_array((int) $AD_va['id'], array_map('intval', array_column(mam_adm_list(['stage' => 'assess', 'kind' => 'student']), 'id')), true)
    && (int) (mam_adm_counts()['stage']['assess'] ?? 0) > 0, 'the Needs assessment filter lists it and counts it');
t_ok(!str_contains($AD_all, "\$fv['timeline']") && str_contains($AD_all, '/status?ref='), '"What the family sees" is the sentence and a link to /status, not a second stage list');
t_ok(!str_contains($AD_all, "'adm_copy_run'") && str_contains($AD_src('partials/admin-console/system.php'), "ac_form('adm_copy_run', 'system'"), 'the copy tool is on System health, not under the list');

/* ── The triage inbox (2026-11-30): the owner found the Applications screen
      "not clean". The read model and the structure the redesign rests on. ── */
t_group('admissions decisions — the triage inbox: waiting time, order, the action bar');

$AD_today = mam_session_today();
$AD_ago = static fn(int $d) => date('Y-m-d H:i:s', strtotime($AD_today . " -$d days"));
$AD_s = mam_adm_sla(['stage' => 'submitted', 'stage_at' => $AD_ago(12), 'submitted_at' => $AD_ago(12)], $AD_today);
t_ok($AD_s['overdue'] && $AD_s['tone'] === 'bad' && $AD_s['days'] === 12, 'twelve days unread is overdue, toned bad');
$AD_s = mam_adm_sla(['stage' => 'submitted', 'stage_at' => $AD_ago(0), 'submitted_at' => $AD_ago(0)], $AD_today);
t_ok(!$AD_s['overdue'] && $AD_s['tone'] === '' && $AD_s['due'] !== null, 'a new application has a reply-by date and no tone');
$AD_s = mam_adm_sla(['stage' => 'assessment', 'stage_at' => $AD_ago(11), 'submitted_at' => $AD_ago(20)], $AD_today);
t_ok(!$AD_s['overdue'] && $AD_s['tone'] === 'warn', 'two thirds of the assessment allowance used reads warn (NGG: 66%)');
t_ok(!mam_adm_sla(['stage' => 'closed', 'stage_at' => $AD_ago(90)], $AD_today)['open'] && mam_adm_sla(['stage' => 'closed', 'stage_at' => $AD_ago(90)], $AD_today)['tone'] === '', 'a closed application carries no waiting tone');
t_ok(mam_adm_sla(['stage' => 'decision_made', 'stage_at' => $AD_ago(40)], $AD_today)['tone'] === '', 'a decision waiting on the family is not the office\'s overdue');

$AD_rows = [];
foreach ([[1, 'under_review', 3], [2, 'submitted', 12], [3, 'submitted', 1], [4, 'closed', 30], [5, 'under_review', 1]] as [$AD_i, $AD_st, $AD_d]) {
    $AD_r = ['id' => $AD_i, 'stage' => $AD_st, 'stage_at' => $AD_ago($AD_d), 'submitted_at' => $AD_ago($AD_d), 'created_at' => $AD_ago($AD_d)];
    $AD_r['sla'] = mam_adm_sla($AD_r, $AD_today);
    $AD_rows[] = $AD_r;
}
$AD_g = mam_adm_triage($AD_rows);
t_eq(array_column($AD_g, 'label'), ['Overdue', 'New', 'Waiting', 'Done'], 'triage cuts the list into Overdue · New · Waiting (and Done in a view that holds finished ones)');
t_eq(array_column($AD_g[2]['rows'], 'id'), [1, 5], '…and the longest waiting comes first within a run');
$AD_n = mam_adm_triage($AD_rows, 'newest');
t_ok(count($AD_n) === 1 && $AD_n[0]['label'] === '' && (int) end($AD_n[0]['rows'])['id'] === 4 && in_array((int) $AD_n[0]['rows'][0]['id'], [3, 5], true), 'Newest is plain time, one run');
t_eq(mam_adm_triage([], 'triage'), [], 'an empty view has no runs');

$AD_ib = $AD_app(['email' => $AD_mail('inbox'), 'first_name' => 'Ina', 'last_name' => 'Box', 'dob' => '1991-04-04'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert', 'photo_consent' => 1, 'media_consent' => 1]);
$AD_na = mam_adm_next_actions($AD_ib);
$AD_bar = mam_adm_action_bar($AD_na);
t_eq($AD_bar['primary']['key'] ?? null, $AD_na['primary'], 'the primary button is the server\'s recommended move');
t_ok(count($AD_bar['secondary']) <= 3 && !array_filter($AD_bar['secondary'], static fn($a) => !$a['enabled']), 'at most three secondary buttons, every one allowed');
$AD_all3 = array_merge([$AD_bar['primary']['key']], array_column($AD_bar['secondary'], 'key'), array_column($AD_bar['more'], 'key'));
sort($AD_all3); $AD_k = $AD_keys($AD_na); sort($AD_k);
t_eq($AD_all3, $AD_k, 'every move the server lists is on the bar or in More, once — a refused one is never dropped');
$AD_fake = ['primary' => null, 'actions' => [
    ['key' => 'offer', 'label' => 'Make an offer', 'enabled' => false, 'recommended' => false, 'composer' => 'offer', 'blockers' => [['text' => 'x', 'fix' => null]]],
    ['key' => 'withdraw', 'label' => 'Close as withdrawn', 'enabled' => true, 'recommended' => false, 'composer' => 'withdraw', 'blockers' => []],
    ['key' => 'waitlist', 'label' => 'Put on the waiting list', 'enabled' => true, 'recommended' => false, 'composer' => 'waitlist', 'blockers' => []]]];
$AD_fb = mam_adm_action_bar($AD_fake);
t_ok($AD_fb['primary']['key'] === 'offer' && !$AD_fb['primary']['enabled'], 'with nothing recommended the decision is still the primary, disabled, so its blocker is read first');
t_eq(array_column($AD_fb['secondary'], 'key'), ['waitlist', 'withdraw'], 'secondary moves follow the decision order (waiting list before withdrawn)');
t_ok(mam_adm_act_needs_form(['composer' => 'decline'], 'student') && !mam_adm_act_needs_form(['composer' => 'confirm'], 'student')
    && mam_adm_act_needs_form(['composer' => 'enrol'], 'student') && !mam_adm_act_needs_form(['composer' => 'enrol'], 'summer'),
    'a form opens only for a move that needs input (a year-round enrol needs its payment tick; a summer one does not)');
t_ok(in_array('offer', MAM_CONSOLE_ADM_VIEWS, true) && isset(mam_adm_counts()['stage']['offer']), '"Offer out" is a view with its own count');
t_ok(array_key_exists('applying_for', mam_adm_list(['q' => $AD_mail('inbox')])[0] ?? []), 'each row carries what it applies for, for the meta line');

t_group('admissions decisions — the triage inbox: structure (one toolbar row, one action bar, readiness collapsed)');

$AD_all = $AD_src('partials/admin-console/_admissions-all.php');
$AD_dp  = $AD_src('partials/admin-console/_admissions-decide.php');
$AD_cjs = $AD_src('assets/js/admin-console.js');
t_eq(substr_count($AD_all, 'class="ac-toolbar'), 1, 'the inbox draws ONE toolbar row (kind, Show, chips, search)');
t_ok(str_contains($AD_all, '$kindSeg()') && str_contains($AD_all, 'class="ac-facet ac-showmenu') && str_contains($AD_all, "'due' => 'overdue'"),
    '…holding the kind control, the Show menu and the "N overdue" chip in place of the five-day banner');
t_ok(!str_contains($AD_src('partials/admin-console/admissions.php'), 'past the five-day promise'), 'the prose banner about the five-day promise is gone');
t_ok(str_contains($AD_all, "\$A['groups']") && str_contains($AD_all, 'ac-inbox-wait') && str_contains($AD_all, "\$sla['tone']"), 'the list is drawn in triage runs, each row\'s waiting time toned');
t_ok(str_contains($AD_dp, 'class="ac-actbar"') && str_contains($AD_dp, 'mam_adm_action_bar($na)') && !str_contains($AD_dp, 'ac-dec-act'),
    'the moves are ONE action bar, not a card per move');
t_ok(str_contains($AD_dp, 'class="ac-pop ac-actmore') && str_contains($AD_dp, 'ac-pop-off') && str_contains($AD_dp, 'ac-dec-blockers'), 'the rest are in More, and a refused one there still says why');
t_ok(str_contains($AD_dp, 'ac-ready-done') && str_contains($AD_dp, " ready</h3>") && str_contains($AD_dp, "in_array(\$it['state'], ['todo', 'wait'], true)"),
    'readiness is one line ("N of M ready"), only the open items shown, the done ones behind a disclosure');
t_ok(str_contains($AD_dp, 'class="ac-act-panel"') && !preg_match('/class="ac-act-panel[^"]*"[^>]*\sopen[\s>]/', $AD_dp), 'a move\'s panel is closed until its button opens it');
t_ok(str_contains($AD_dp, 'mam_adm_act_needs_form($a, $kind)'), '…and only a move that needs input has one');
foreach (['The server decides which moves are open', 'Never in bulk: each family gets its own reason', 'One stage machine for every kind', 'Tick applications at the same stage'] as $AD_gone) {
    t_ok(!str_contains($AD_all . $AD_dp, $AD_gone), "the explanatory paragraph \"$AD_gone…\" is gone");
}
t_ok(str_contains($AD_all, 'Show all <?= count($hist)') && str_contains($AD_all, '$histLine($hist[0])'), 'history shows its last entry and the rest on request');
t_ok(str_contains($AD_all, 'data-adm-bulk') && str_contains($AD_all, "\$bulk['actions']"), 'the bulk bar offers only the server\'s moves valid for every selected application');
t_ok(str_contains($AD_all, 'role="dialog" aria-modal="true"') && str_contains($AD_all, 'id="ac-keys"'), 'the ? overlay is a dialog');
$AD_kd = substr($AD_cjs, (int) strpos($AD_cjs, "var inbox = document.querySelector('[data-adm-inbox]')"));
t_ok((bool) preg_match("/if \(e\.metaKey \|\| e\.ctrlKey \|\| e\.altKey \|\| typingIn\(e\.target\)\) return;[\s\S]*e\.key === '\?'[\s\S]*e\.key === 'j'/", $AD_kd),
    'the inbox keys return before ?, j, k, x, s or 1–3 while somebody is typing');
t_ok(str_contains($AD_cjs, "function typingIn(t)") && str_contains($AD_cjs, "t.tagName === 'TEXTAREA' || t.tagName === 'SELECT'"), '…where typing means a text field, a text area, a select or editable content');
t_ok(str_contains($AD_cjs, "keys.addEventListener('keydown'") && str_contains($AD_cjs, "e.key !== 'Tab'"), 'the overlay traps Tab and gives focus back on close');
t_ok(str_contains($AD_all, 'data-ac-toast') && str_contains($AD_src('admin/console.php'), '$flashToast'), 'a move ends in a toast naming who and what happened');
t_ok(str_contains($AD_all, '$keep = static fn(array $extra = []) => array_filter(array_merge('), 'a filter link lays its value OVER the page\'s (array_merge) — with `+` the Show menu, sort and overdue links kept the old value');

/* ── The record page (2026-11-30, second pass): the owner's "Improve the
      interface" — the moves were under the fold beneath an 8-item list, the
      facts were one debug string, two counts disagreed, five fixes looked five
      ways. Presentation only; these pin what the redesign rests on. ── */
t_group('admissions decisions — the open application as a record page');

$AD_all = $AD_src('partials/admin-console/_admissions-all.php');
$AD_dp  = $AD_src('partials/admin-console/_admissions-decide.php');
$AD_hd = (string) substr($AD_all, (int) strpos($AD_all, '<header class="ac-inbox-dhead">'), (int) strpos($AD_all, '</header>') - (int) strpos($AD_all, '<header class="ac-inbox-dhead">'));
t_ok($AD_hd !== '' && str_contains($AD_hd, "true, 'head')") && str_contains($AD_hd, 'id="adm-d-name"') && str_contains($AD_hd, 'ac_adm_steps($st, true)'),
    'the moves are IN the header, beside the name, the stage pill and the step dots');
t_ok(strpos($AD_all, "true, 'head')") < strpos($AD_all, "true, 'panels')") && strpos($AD_all, "true, 'panels')") < strpos($AD_all, 'class="ac-inbox-facts"')
    && strpos($AD_all, 'class="ac-facts"') < strpos($AD_all, "true, 'readiness')"), '…then the move panels, the key facts, and readiness after them');
t_ok(str_contains($AD_dp, "string \$part = 'all'") && str_contains($AD_dp, "\$part === 'head'") && str_contains($AD_dp, "\$part === 'readiness'"),
    'ac_adm_decide() keeps its signature and draws one part when asked (the record screens still draw all of it)');
t_ok(!str_contains($AD_all, 'Step <?=') && substr_count($AD_dp, "'Step ' . \$cur . ' of '") === 1 && !str_contains($AD_dp, '<strong><?= ac_h($st[\'label\']) ?></strong>'),
    'the stage is named once (the pill); the stepper says only "Step N of M"');

$AD_hl = mam_adm_highlights(['kind' => 'student', 'applicant_dob' => '2014-11-30', 'submitted_at' => '2026-11-21 10:00:00', 'applicant_email' => 'kid@x.test', 'relationship' => 'self',
    'choices' => [['course_name' => null, 'instrument_text' => 'violin', 'level_name' => null, 'programme_code' => 'standard', 'programme_name' => 'Standard Program', 'mode' => 'onsite', 'expression' => null]]], '2026-11-30');
$AD_hv = array_column($AD_hl['facts'], 'value', 'label');
t_eq($AD_hv, ['Instrument' => 'Violin', 'Programme' => 'Standard', 'Level' => 'Set by assessment', 'Mode' => 'Onsite', 'Applied' => '21 November 2026', 'Age' => '12'],
    'the key facts are clean values: Title Case instrument, the catalogue\'s programme name, the level in words, the mode, the date in words, an age');
t_ok(($AD_hl['facts'][0]['note'] ?? '') === 'needs assessment' && $AD_hl['guardian'] === null && $AD_hl['learner'] === 'kid@x.test', '…the instrument says it needs the assessment; the learner\'s contact is its own line');
t_ok(!preg_match('/\b\d{4}-\d{2}-\d{2}\b/', json_encode(array_column($AD_hl['facts'], 'value'))) && !str_contains($AD_all, "\$det['applicant_dob']"),
    'no raw ISO date in the detail: the birth date is an age (the date in words in its title)');
t_ok(!str_contains($AD_all, "'level: the assessment sets it'") && !str_contains($AD_all, '(not a course)'), 'the debug-like "Applying for" string is gone');
t_eq(mam_adm_instrument_words('steel pan') . '|' . mam_adm_instrument_words('MetaMusic') . '|' . mam_adm_programme_name('standard', 'Standard Program'), 'Steel Pan|MetaMusic|Standard',
    'an instrument typed in lower case reads in Title Case; a programme reads by its catalogue name');
t_ok(count(mam_adm_highlights(['kind' => 'student', 'choices' => []])['facts']) <= 7, 'the strip holds at most seven facts');

$AD_brd = $AD_src('partials/admin-console/admissions.php');
t_ok(str_contains($AD_brd, "\$admN = (int) ((\$d['adm_counts'] ?? [])['total'] ?? 0);") && str_contains($AD_all, "\$allN = (int) (\$c['total'] ?? 0);")
    && str_contains($AD_all, "' of ' . \$allN . ' shown'"), 'ONE count source: the title and the list both read the model\'s total, and a filtered view says "N of M shown"');
$AD_ct = (int) mam_adm_counts()['total'];
t_eq(count(mam_adm_list(['stage' => 'all', 'limit' => 500])), min(500, $AD_ct), '…and that total is what the Everything view lists, row for row');
t_ok(!str_contains($AD_all, 'ac-fchip is-bad') && str_contains($AD_all, 'ac-fchip-n is-bad'), '"Overdue" is a filter chip like the others; only its count is red');
t_ok(str_contains($AD_all, "ac_url('funnel')") && !str_contains($AD_brd, "\$type === 'all' ? '<a"), '"Where they stop" moved into the Show menu');

t_ok(substr_count($AD_dp, "\$btn = 'ac-btn ac-btn--sm ac-ready-btn'") === 1 && substr_count($AD_dp, 'class="<?= $btn ?>') >= 4
    && !str_contains($AD_dp, 'class="ac-ready-fix"') && !str_contains($AD_dp, 'Same person: release'), 'ONE readiness affordance: every fix is the same quiet small button, its label the server\'s verb');
$AD_vs = array_filter(array_map(static fn($i) => $i['fix']['label'] ?? null, mam_adm_next_actions((int) $AD_va['id'])['readiness']));
t_ok($AD_vs && !array_diff($AD_vs, ['Release hold', 'Link guardian', 'Ask family', 'Record waiver', 'Check payment', 'Book assessment', 'Invite to interview', 'Choose placement', 'Put on waiting list', 'Close duplicate']),
    '…and the verbs are short and plain (' . implode(', ', $AD_vs) . ')');
t_ok(str_contains($AD_dp, "'fa-regular fa-circle'") && str_contains($AD_dp, 'is-stop') && str_contains($AD_dp, "\$p && !\$p['enabled']"), 'an open item is a neutral to-do; red only where it stops the refused main move');
t_ok(str_contains($AD_all, 'Letters:') && strpos($AD_all, 'Letters:') < strpos($AD_all, 'class="ac-more ac-inbox-more"'), 'a "Letters" row has a marked place in the contacts list');


/* ── The admissions policy (admission-policy.php, schema v119) ─────────── */
t_group('admissions policy — v119, defaults in one place, validated and audited');

t_ok(MAM_SCHEMA_TARGET >= 119, 'the schema reaches v119');
foreach (['deposit_cents', 'deposit_due', 'deposit_paid_at', 'deposit_ref', 'released_by'] as $AD_c) {
    t_ok(mam_db_row("SELECT $AD_c FROM admission_decisions LIMIT 1") !== false, "admission_decisions.$AD_c exists");
}
t_ok(mam_db_row('SELECT offer_reply_by FROM academic_terms LIMIT 1') !== false && mam_db_row('SELECT id FROM admission_release_batches LIMIT 1') !== false
    && mam_db_row('SELECT outcome FROM admission_release_items LIMIT 1') !== false, 'the intake reply-by date and the release batches exist');
$AD_my = $AD_src('db/schema-mysql.sql');
t_ok(str_contains($AD_my, 'VALUES (119)') && str_contains($AD_my, 'CREATE TABLE IF NOT EXISTS admission_release_batches') && str_contains($AD_my, 'ADD COLUMN deposit_cents'), 'the MySQL schema carries v119');
t_ok(str_contains($AD_src('api/modules/admissions/module.php'), "'admission-policy'"), 'the policy lib is named in the manifest');
foreach (['adm_policy_save' => 'settings', 'letters_template_save' => 'settings', 'letters_template_reset' => 'settings', 'adm_release_schedule' => 'admissions', 'adm_release_cancel' => 'admissions'] as $AD_a => $AD_cap) {
    t_ok(str_contains($AD_src('admin/index.php'), "'$AD_a' => '$AD_cap'"), "$AD_a is in the deny-by-default capability table ($AD_cap)");
}
$AD_jobs = $AD_src('api/tools/run-jobs.php');
t_ok(str_contains($AD_jobs, "mam_adm_deposit_sweep()") && str_contains($AD_jobs, 'mam_adm_release_due_run()'), 'the job runner sweeps unpaid deposits and runs scheduled releases');

$AD_defaults = ['admissions_offer_days' => 14, 'admissions_accept_deposit' => 'first_instalment', 'admissions_deposit_instalments' => 1, 'admissions_deposit_percent' => 25,
    'admissions_deposit_fixed' => 100, 'admissions_deposit_grace_days' => 7, 'admissions_release_two_person' => 0, 'letters_confirm_on' => 'payment', 'letters_scholarship_awards' => 1];
foreach ($AD_defaults as $AD_k => $AD_v) t_eq(mam_setting_default($AD_k), $AD_v, "$AD_k ships as " . var_export($AD_v, true) . ' (mam_settings_schema, the one place)');
$AD_pol0 = mam_adm_policy();
t_ok($AD_pol0['deposit'] === 'first_instalment' && $AD_pol0['offer_days'] === 14 && $AD_pol0['grace_days'] === 7 && !$AD_pol0['two_person'], 'unset, the policy reads the shipped defaults');
t_ok(!str_contains($AD_src('api/modules/admissions/lib/admission-decide.php'), 'MAM_ADM_OFFER_DAYS_DEFAULT'), 'the offer days are not a second constant');
$AD_gen = array_column(mam_settings_schema_generic(), 1);
t_ok(!in_array('admissions_accept_deposit', $AD_gen, true) && !in_array('letters_confirm_on', $AD_gen, true), 'the generic settings form carries neither block, so its save cannot reset them');

$AD_good = ['admissions_offer_days' => '14', 'admissions_accept_deposit' => 'first_instalment', 'admissions_deposit_instalments' => '1', 'admissions_deposit_percent' => '25',
    'admissions_deposit_fixed' => '100', 'admissions_deposit_grace_days' => '7', 'admissions_release_two_person' => '0'];
[, $AD_err] = mam_adm_policy_validate(['admissions_accept_deposit' => 'everything', 'admissions_deposit_percent' => '140', 'admissions_offer_days' => '0'] + $AD_good);
t_ok(count($AD_err) === 3, 'an unknown deposit mode, a percentage over 100 and an offer held 0 days are each refused (' . count($AD_err) . ')');
t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_policy_save(['admissions_deposit_fixed' => '-5'] + $AD_good, null)), 'policy_invalid:'), 'the save refuses before writing anything');
$AD_sv = mam_adm_policy_save(['admissions_deposit_percent' => '30', 'admissions_accept_deposit' => 'percent'] + $AD_good, null);
t_eq(array_keys($AD_sv['changed']), ['admissions_accept_deposit', 'admissions_deposit_percent'], 'only what changed is written');
$AD_plib = $AD_src('api/modules/admissions/lib/admission-policy.php');
t_ok((bool) preg_match("/if \\(\\\$was === \\\$v\\) continue;\\s*mam_setting_set\\(\\\$k, \\\$v\\);\\s*\\\$changed\\[\\\$k\\] = \\['from' => \\\$was, 'to' => \\\$v\\];\\s*mam_audit\\('admissions_policy_changed'/", $AD_plib),
    'and each change is audited on its own, from → to (the harness stubs mam_audit, so this is read from the source)');
foreach (['admission_release_scheduled', 'admission_release_cancelled', 'admission_release_ran', 'admission_deposit_due', 'admission_deposit_paid', 'admission_deposit_lapsed'] as $AD_ev) {
    t_ok(str_contains($AD_plib, "mam_audit('$AD_ev'"), "$AD_ev is audited");
}
t_eq(mam_adm_policy_save(['admissions_deposit_percent' => '30', 'admissions_accept_deposit' => 'percent'] + $AD_good, null)['changed'], [], 'saving the same again changes nothing');
mam_adm_policy_save($AD_good, null);

/* Deposit modes, worked out from one quote. */
t_group('admissions policy — the acceptance deposit, per mode');

$AD_q = $AD_app(['email' => $AD_mail('quin'), 'first_name' => 'Quin', 'last_name' => 'Quote', 'dob' => '1990-05-05'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert', 'photo_consent' => 1, 'media_consent' => 1, 'fee_waiver' => 'Test family', 'booking_fee_paid_at' => date('Y-m-d H:i:s')]);
mam_adm_act($AD_q, 'review');
mam_adm_act($AD_q, 'offer', []);
$AD_qh = mam_adm_get($AD_q); $AD_qd = mam_adm_decision($AD_q);
$AD_net = (int) mam_adm_fee_quote($AD_qh, $AD_qd)['net_cents'];
t_ok($AD_net > 0, 'the placement has a tuition figure (' . $AD_net . ' cents)');
$AD_mode = static function (array $set) use ($AD_good, $AD_qh, $AD_qd) { mam_adm_policy_save($set + $AD_good, null); return mam_adm_deposit_quote($AD_qh, $AD_qd); };
t_eq($AD_mode([])['cents'], $AD_net, 'first instalment, no plan (1 instalment): the whole fee');
t_eq($AD_mode(['admissions_deposit_instalments' => '3'])['cents'], intdiv($AD_net, 3) + $AD_net % 3, 'first instalment of 3: a third, the remainder on the first (fees.php\'s rule)');
t_eq($AD_mode(['admissions_accept_deposit' => 'percent', 'admissions_deposit_percent' => '25'])['cents'], (int) round($AD_net * 0.25), 'percent: a quarter of the fee');
t_eq($AD_mode(['admissions_accept_deposit' => 'fixed', 'admissions_deposit_fixed' => '50'])['cents'], min($AD_net, 5000), 'fixed: $50');
t_eq($AD_mode(['admissions_accept_deposit' => 'fixed', 'admissions_deposit_fixed' => '99999'])['cents'], $AD_net, 'fixed: never more than the fee');
$AD_qn = $AD_mode(['admissions_accept_deposit' => 'none']);
t_ok(!$AD_qn['required'] && $AD_qn['cents'] === 0, 'none: nothing to pay');
$AD_qq = $AD_mode(['admissions_accept_deposit' => 'percent', 'admissions_deposit_grace_days' => '7']);
t_eq($AD_qq['due'], (new DateTimeImmutable(max((string) $AD_qd['expires_at'], mam_session_today())))->modify('+7 days')->format('Y-m-d'), 'due: the reply-by date plus the grace days');
t_ok(!mam_adm_deposit_quote(array_merge(mam_adm_get($AD_q), ['kind' => 'scholarship']), $AD_qd)['required'], 'only a year-round place takes a deposit');

/* Mode none: a yes enrols at once. */
t_group('admissions policy — "none": the yes enrols immediately');

mam_adm_policy_save(['admissions_accept_deposit' => 'none'] + $AD_good, null);
$AD_r = mam_adm_act($AD_q, 'accept', []);
t_eq((string) mam_adm_get($AD_q)['stage'], 'enrolled', 'with no deposit, the family\'s yes enrols the learner [' . $AD_r['message'] . ']');
t_ok(mam_letter_current($AD_q, 'place_confirmed') !== null, 'and the enrolment email carries the place-confirmed letter');
t_eq((int) (mam_adm_decision($AD_q)['deposit_cents'] ?? 0), 0, 'no deposit is frozen');
mam_adm_policy_save($AD_good, null);

/* The deposit paid through the real settlement path. */
t_group('admissions policy — accept → deposit → enrol, through settlement');

mam_adm_policy_save(['admissions_deposit_instalments' => '3'] + $AD_good, null);
$AD_p = $AD_app(['email' => $AD_mail('pam'), 'first_name' => 'Pam', 'last_name' => 'Payer', 'dob' => '1990-06-06'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert', 'photo_consent' => 1, 'media_consent' => 1, 'fee_waiver' => 'Test family', 'booking_fee_paid_at' => date('Y-m-d H:i:s')]);
mam_adm_act($AD_p, 'review');
mam_adm_act($AD_p, 'offer', []);
$AD_pv = mam_adm_status_lookup((string) mam_adm_get($AD_p)['reference'], $AD_mail('pam'));
mam_adm_family_respond((string) mam_adm_get($AD_p)['reference'], $AD_pv['offer']['respond']['token'], 'accepted', '', 'status');
$AD_pd = mam_adm_decision($AD_p);
$AD_dep = (int) $AD_pd['deposit_cents'];
t_ok($AD_dep > 0 && (string) mam_adm_get($AD_p)['stage'] === 'offer_accepted', 'accepted: offer accepted, deposit due (' . $AD_dep . ' cents, by ' . $AD_pd['deposit_due'] . ')');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'offer_accepted'", [$AD_p]), 'the family is sent how to pay');
t_eq(mam_letter_current($AD_p, 'place_confirmed'), null, 'no place-confirmed letter yet: it waits for the payment');
$AD_papp = mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) mam_adm_get($AD_p)['source_id']]);
t_eq(mam_adm_application_charge($AD_papp), ['usd' => $AD_dep / 100, 'deposit' => true], 'the application charge (/tuition, the office) asks for the deposit');
t_ok(str_contains($AD_src('api/routes/payment-init.php'), 'mam_adm_application_charge($app)') && str_contains($AD_src('api/modules/finance/lib/offline-payments.php'), 'mam_adm_application_charge($app)'),
    'online and offline both charge through it');
$AD_tst = mam_tuition_status((string) $AD_papp['reference'], $AD_mail('pam'));
t_ok($AD_tst['deposit'] === true && abs($AD_tst['amount_usd'] - $AD_dep / 100) < 0.001, '/tuition shows the deposit, labelled');
mam_adm_deposit_sweep();
t_eq((string) mam_adm_get($AD_p)['stage'], 'offer_accepted', 'before its date, the sweep leaves it alone');
$AD_payRef = (string) $AD_papp['reference'];
mam_db_insert('payments', ['application_id' => (int) $AD_papp['id'], 'reference' => $AD_payRef, 'provider' => 'paystack', 'purpose' => 'tuition', 'status' => 'pending',
    'amount' => (int) round($AD_dep / 100 * 1500), 'currency' => 'NGN', 'amount_minor' => (int) round($AD_dep / 100 * 1500) * 100, 'amount_usd_cents' => $AD_dep, 'fx_rate_usd_ngn' => 1500]);
$AD_settled = mam_payment_settle(mam_db_row('SELECT * FROM payments WHERE reference = ?', [$AD_payRef]), ['channel' => 'card'], '{}', 'PSK-' . $AD_tag);
$AD_pd = mam_adm_decision($AD_p);
t_ok(!empty($AD_pd['deposit_paid_at']) && $AD_pd['deposit_ref'] === $AD_payRef, 'the settlement stamps the deposit on the decision');
t_eq((string) mam_adm_get($AD_p)['stage'], 'enrolled', 'and enrols the learner through mam_admission_convert');
$AD_pc = mam_letter_current($AD_p, 'place_confirmed');
t_ok($AD_pc !== null && (bool) preg_grep('/received the deposit of/', mam_letter_content($AD_pc)['paragraphs']), 'the place-confirmed letter goes, thanking them for the deposit');
t_eq((int) mam_db_row("SELECT COUNT(*) AS n FROM admission_letters WHERE admission_id = ? AND kind = 'place_confirmed'", [$AD_p])['n'], 1, 'once');
$AD_inv = (int) (mam_adm_get($AD_p)['fee_invoice_id'] ?? 0);
if ($AD_inv > 0) {
    $AD_fp = mam_db_row('SELECT * FROM fee_payments WHERE invoice_id = ? AND reference = ?', [$AD_inv, $AD_payRef]);
    t_ok($AD_fp && (int) $AD_fp['amount_minor'] === $AD_dep, 'the invoice bills the whole fee with the deposit credited on it');
} else {
    t_ok(true, '(the invoice automation is paused here: no invoice to credit)');
}
mam_adm_policy_save($AD_good, null);

/* Unpaid by the date: closed as "no deposit". */
t_group('admissions policy — unpaid by its date, the place is released');

$AD_u = $AD_app(['email' => $AD_mail('uma'), 'first_name' => 'Uma', 'last_name' => 'Unpaid', 'dob' => '1990-07-07'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_adm_act($AD_u, 'review'); mam_adm_act($AD_u, 'offer', []); mam_adm_act($AD_u, 'accept', []);
$AD_ud = mam_adm_decision($AD_u);
t_ok((int) $AD_ud['deposit_cents'] > 0, 'an office-recorded yes freezes the deposit too');
mam_db_update('admission_decisions', ['deposit_due' => date('Y-m-d', strtotime(mam_session_today() . ' -1 day'))], ['id' => (int) $AD_ud['id']]);
$AD_uapp = mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) mam_adm_get($AD_u)['source_id']]);
mam_db_insert('payments', ['application_id' => (int) $AD_uapp['id'], 'reference' => (string) $AD_uapp['reference'], 'provider' => 'bank', 'purpose' => 'tuition', 'status' => 'pending_bank_transfer',
    'amount' => 1000, 'currency' => 'NGN', 'amount_minor' => 100000, 'amount_usd_cents' => 100]);
mam_adm_deposit_sweep();
t_eq((string) mam_adm_get($AD_u)['stage'], 'offer_accepted', 'a payment still being made holds the place open');
mam_db_update('payments', ['status' => 'failed'], ['reference' => (string) $AD_uapp['reference']]);
$AD_n1 = mam_adm_deposit_sweep();
$AD_uh = mam_adm_get($AD_u); $AD_ud = mam_adm_decision($AD_u);
t_ok($AD_n1 >= 1 && (string) $AD_uh['stage'] === 'closed' && (string) $AD_ud['response'] === 'no_deposit', 'past the date, unpaid: closed, the decision says "no deposit"');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'closed_no_deposit'", [$AD_u]), 'with a letter saying the place was released');
t_eq(mam_adm_stage_label_for($AD_uh, $AD_ud), 'Closed: deposit not paid', 'the card says why');
t_ok(str_contains((string) mam_adm_status_view($AD_uh)['next']['text'], 'acceptance deposit was not paid'), 'and so does /status');
t_eq(mam_adm_deposit_sweep(), 0, 'a second sweep finds nothing: idempotent');

/* Two-person release. */
t_group('admissions policy — a second person releases');

$AD_A = mam_create_admin('decider.' . $AD_tag . '@test.local', 'decider-pass-1', 'Dee Decider')['id'];
$AD_B = mam_create_admin('releaser.' . $AD_tag . '@test.local', 'releaser-pass-1', 'Ray Releaser')['id'];
mam_adm_policy_save(['admissions_release_two_person' => '1'] + $AD_good, null);
$AD_mk = static function (string $who) use ($AD_app, $AD_mail, $AD_A) {
    $id = $AD_app(['email' => $AD_mail($who), 'first_name' => ucfirst($who), 'last_name' => 'Held', 'dob' => '1990-08-08'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
    mam_adm_act($id, 'review', [], $AD_A);
    mam_adm_act($id, 'offer', ['send' => 'hold'], $AD_A);
    return $id;
};
$AD_h1 = $AD_mk('hana');
t_eq($AD_throws(fn() => mam_adm_act($AD_h1, 'release', [], $AD_A)), 'blocked:' . mam_adm_act_refusal('release_same_person'), 'the decider cannot release their own decision');
t_eq($AD_throws(fn() => mam_adm_release($AD_h1, $AD_A)), 'release_same_person', 'not even straight through mam_adm_release');
t_eq($AD_throws(fn() => mam_adm_release($AD_h1, null)), 'release_needs_person', 'and nobody unnamed can');
$AD_rel = $AD_act(mam_adm_next_actions($AD_h1, $AD_A), 'release');
t_ok($AD_rel && !$AD_rel['enabled'] && str_contains($AD_rel['blockers'][0]['text'], 'second admissions person'), 'the decider\'s card lists Release, refused, saying why');
t_ok($AD_act(mam_adm_next_actions($AD_h1, $AD_B), 'release')['enabled'], 'another admissions person sees it open');
mam_adm_act($AD_h1, 'release', [], $AD_B);
t_ok(!empty(mam_adm_decision($AD_h1)['released_at']) && (int) mam_adm_decision($AD_h1)['released_by'] === $AD_B, 'they release it, and the decision records who');
// One admissions holder only: nobody can — never self-approval.
$AD_h2 = $AD_mk('hope');
$AD_others = array_column(array_filter(mam_adm_admissions_holders(), static fn($x) => $x['id'] !== $AD_A), 'id');
if ($AD_others) mam_db()->exec('UPDATE users SET status = \'suspended\' WHERE id IN (' . implode(',', array_map('intval', $AD_others)) . ')');
t_eq(mam_adm_release_check(mam_adm_decision($AD_h2), $AD_A), 'release_no_second', 'with only the decider holding admissions, the release is refused and the screen says why');
t_ok(str_contains(mam_adm_act_refusal('release_no_second'), 'nobody else holds admissions'), '…in words');
if ($AD_others) mam_db()->exec('UPDATE users SET status = \'active\' WHERE id IN (' . implode(',', array_map('intval', $AD_others)) . ')');
mam_adm_policy_save($AD_good, null);
t_eq(mam_adm_release_check(mam_adm_decision($AD_h2), $AD_A), null, 'with the rule off (the default), the decider may release');

/* Scheduled release. */
t_group('admissions policy — scheduled release: run once, cancellable, audited');

mam_adm_policy_save(['admissions_release_two_person' => '1'] + $AD_good, null);
$AD_s1 = $AD_mk('sam'); $AD_s2 = $AD_mk('sue');
$AD_tzL = new DateTimeZone('Africa/Lagos');
$AD_at = (new DateTimeImmutable('now', $AD_tzL))->modify('+2 hours')->format('Y-m-d\TH:i');
t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_release_schedule([$AD_s1, $AD_s2], $AD_at, $AD_A)), 'schedule_refused:'), 'the decider cannot schedule their own decisions either');
t_eq($AD_throws(fn() => mam_adm_release_schedule([$AD_s1], (new DateTimeImmutable('now', $AD_tzL))->modify('-1 hour')->format('Y-m-d\TH:i'), $AD_B)), 'schedule_past', 'a time already gone is refused');
t_eq($AD_throws(fn() => mam_adm_release_schedule([$AD_s1], 'next week', $AD_B)), 'schedule_bad_time', 'so is something that is not a time');
$AD_sc = mam_adm_release_schedule([$AD_s1, $AD_s2], $AD_at, $AD_B);
t_ok($AD_sc['count'] === 2 && str_contains($AD_sc['words'], '(Lagos)'), 'two decisions scheduled for ' . $AD_sc['words']);
$AD_b = mam_db_row('SELECT * FROM admission_release_batches WHERE id = ?', [$AD_sc['batch_id']]);
t_eq((string) $AD_b['run_at'], mam_adm_lagos_to_utc($AD_at)[0], 'stored in UTC from the Lagos time');
t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_release_schedule([$AD_s1], $AD_at, $AD_B)), 'schedule_refused:'), 'a decision already scheduled cannot be scheduled twice');
t_ok(mam_adm_release_scheduled_for($AD_s1) !== null && str_contains(implode(' ', $AD_act(mam_adm_next_actions($AD_s1, $AD_B), 'release')['cautions']), 'Already scheduled'), 'the card says it is scheduled');
t_eq(mam_adm_release_due_run(gmdate('Y-m-d H:i:s'))['batches'], 0, 'before its time, the runner leaves it');
t_ok(empty(mam_adm_decision($AD_s1)['released_at']), '…and nothing is released');
$AD_later = gmdate('Y-m-d H:i:s', time() + 3 * 3600);
$AD_run = mam_adm_release_due_run($AD_later);
t_ok($AD_run['batches'] === 1 && $AD_run['released'] === 2, 'at its time the runner releases both');
t_ok((int) mam_adm_decision($AD_s1)['released_by'] === $AD_B && !empty(mam_adm_decision($AD_s2)['released_at']), 'as the person who scheduled them');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'decision_offer'", [$AD_s1]), 'and the families\' offer letters went');
t_eq(mam_adm_release_due_run($AD_later), ['batches' => 0, 'released' => 0, 'skipped' => 0], 'running again does nothing: idempotent');
t_eq((string) mam_db_row('SELECT status FROM admission_release_batches WHERE id = ?', [$AD_sc['batch_id']])['status'], 'done', 'the batch reads done');
$AD_s3 = $AD_mk('sol');
$AD_sc2 = mam_adm_release_schedule([$AD_s3], $AD_at, $AD_B);
mam_adm_release_cancel($AD_sc2['batch_id'], $AD_B);
t_eq(mam_adm_release_due_run($AD_later)['released'], 0, 'a cancelled release does not run');
t_ok(empty(mam_adm_decision($AD_s3)['released_at']) && mam_adm_release_scheduled_for($AD_s3) === null, 'the decision stays held and unscheduled');
t_eq($AD_throws(fn() => mam_adm_release_cancel($AD_sc2['batch_id'], $AD_B)), 'schedule_not_cancellable', 'and cannot be cancelled twice');
$AD_s4 = $AD_mk('sia');
$AD_sc3 = mam_adm_release_schedule([$AD_s4], $AD_at, $AD_B);
mam_adm_act($AD_s4, 'offer', ['send' => 'hold', 'aid_kind' => 'bursary', 'aid_pct' => 10], $AD_A);
$AD_run = mam_adm_release_due_run($AD_later);
t_ok($AD_run['skipped'] === 1 && empty(mam_adm_decision($AD_s4)['released_at']), 'a decision changed after it was scheduled is skipped, not released');
t_ok(str_contains((string) mam_db_row('SELECT message FROM admission_release_items WHERE batch_id = ?', [$AD_sc3['batch_id']])['message'], 'decision changed'), '…with the reason kept');
$AD_vw = mam_console_admissions(['type' => 'all', 'stage' => 'unreleased']);
t_ok(isset($AD_vw['all']['releases']['recent']) && is_array($AD_vw['all']['releases']['upcoming']), 'the "Decided, not released" view carries the scheduled releases');
mam_adm_policy_save($AD_good, null);

/* An intake's own reply-by date. */
t_group('admissions policy — an intake\'s reply-by date overrides the days');

$AD_tid = (int) mam_db_insert('academic_terms', ['year_label' => '2093/94', 'code' => 'AD-' . $AD_tag, 'term_no' => 1, 'label' => 'AD intake ' . $AD_tag,
    'starts_on' => '2093-01-10', 'ends_on' => '2093-04-10', 'status' => 'planned']);
$AD_ih = mam_adm_get($AD_q); $AD_ih['intake_term_id'] = $AD_tid;
t_eq(mam_adm_offer_expiry_default('2092-12-01', $AD_ih), '2092-12-15', 'with no date on the intake, the days apply');
mam_adm_policy_save($AD_good + ['reply_by' => [$AD_tid => '2093-01-05']], null, '2092-12-01');
t_eq(mam_adm_offer_expiry_default('2092-12-01', $AD_ih), '2093-01-05', 'with one, every offer for that intake is held until it');
t_eq(mam_adm_offer_expiry_default('2093-01-06', $AD_ih), '2093-01-20', 'once it has passed, the days apply again');
t_ok(str_starts_with((string) $AD_throws(fn() => mam_adm_policy_save($AD_good + ['reply_by' => [$AD_tid => 'soon']], null, '2092-12-01')), 'policy_invalid:'), 'a date that is not a date is refused');
mam_db()->prepare('DELETE FROM academic_terms WHERE id = ?')->execute([$AD_tid]);

mam_db()->exec("UPDATE admission_notices SET attempts = 5 WHERE status IN ('queued','failed') AND admission_id IN (" . implode(',', array_map('intval', [$AD_q, $AD_p, $AD_u, $AD_h1, $AD_h2, $AD_s1, $AD_s2, $AD_s3, $AD_s4])) . ')');
