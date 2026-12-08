<?php
/**
 * The admissions model (restructure §5, schema v115): one header per
 * application across every kind, ONE stage machine keyed by kind, decisions
 * with history, the family-notification outbox, the one conversion writer,
 * person-keyed duplicate detection, the copy (report first) with its review
 * queue, the unified /status view and the console's single list.
 *
 * Every test builds its own rows with a unique tag. The copy runs over
 * everything earlier files left behind, which is also the strongest
 * idempotence check available.
 */
declare(strict_types=1);

$AM_root = dirname(__DIR__, 2);
$AM_src  = static fn(string $rel) => (string) file_get_contents($AM_root . '/' . $rel);
$AM_tag  = substr(md5((string) microtime(true) . 'am'), 0, 6);
$AM_mail = static fn(string $local) => "$local.$AM_tag@test.local";
$AM_throws = static function (callable $fn): ?string { try { $fn(); } catch (Throwable $e) { return $e->getMessage(); } return null; };
$AM_dob = static fn(int $years) => (new DateTimeImmutable('today'))->modify("-$years years")->modify('-10 days')->format('Y-m-d');
$AM_app = static function (array $cust, array $app) use ($AM_tag) {
    $cid = (int) mam_db_insert('customers', $cust);
    $aid = (int) mam_db_insert('applications', $app + ['customer_id' => $cid, 'reference' => 'MAM-AM' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'mode' => 'online', 'status' => 'submitted', 'total_usd' => 5, 'created_at' => date('Y-m-d H:i:s')]);
    return [$cid, $aid];
};
$AM_summer = static function (array $s) use ($AM_tag) {
    return (int) mam_db_insert('summer_applications', $s + ['reference' => 'SUM-AM' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'session_year' => (int) date('Y'), 'status' => 'submitted', 'policy_agreed' => 1]);
};
$AM_status = static fn(int $id) => (string) mam_db_row('SELECT status FROM applications WHERE id = ?', [$id])['status'];
$AM_h = static fn(string $t, int $id) => mam_adm_for_source($t, $id);
$AM_mailed = static fn(string $ctx, string $to) => mam_db_row('SELECT * FROM mail_log WHERE context = ? AND LOWER(to_email) = LOWER(?) ORDER BY id DESC LIMIT 1', [$ctx, $to]);

/* ── Schema ────────────────────────────────────────────────────────────── */
t_group('admissions model — expand: the new tables sit beside the old ones');

t_ok(MAM_SCHEMA_TARGET >= 115, 'the schema reaches v115');
foreach (['admission_applications', 'application_choices', 'admission_events', 'admission_decisions', 'admission_notices', 'admission_review', 'admission_runs'] as $AM_t) {
    t_ok(mam_db_row("SELECT 1 FROM $AM_t LIMIT 1") !== false, "$AM_t exists");
}
$AM_my = $AM_src('db/schema-mysql.sql');
t_ok(str_contains($AM_my, 'CREATE TABLE IF NOT EXISTS admission_applications') && str_contains($AM_my, 'VALUES (115)'), 'the MySQL schema carries v115');
t_ok(!preg_match('/`?\brank\b`?\s+INT/i', substr($AM_my, (int) strpos($AM_my, 'CREATE TABLE IF NOT EXISTS application_choices'), 600)), 'no column is called `rank` (reserved on MySQL 8): choice_rank');
t_ok(str_contains($AM_src('api/modules/admissions/module.php'), "'admission-model'") && str_contains($AM_src('api/modules/admissions/module.php'), "'admission-convert'")
    && str_contains($AM_src('api/modules/admissions/module.php'), "'admission-copy'"), 'the three new libs are named in the admissions manifest');

/* ── The one stage machine ─────────────────────────────────────────────── */
t_group('admissions model — ONE stage machine, keyed by kind');

$AM_tr = mam_adm_transitions();
foreach (['student', 'summer', 'scholarship', 'instructor', 'bursary'] as $AM_k) {
    t_ok(isset($AM_tr[$AM_k]), "$AM_k has its allowed moves in the one table");
    foreach ($AM_tr[$AM_k] as $AM_from => $AM_tos) {
        t_ok(in_array($AM_from, MAM_ADM_STAGES, true) && !array_diff($AM_tos, MAM_ADM_STAGES), "$AM_k: $AM_from → only real stages");
    }
}
// Every move the OLD machines allow is a move the new table allows (or no move),
// so following an old writer never has to force.
$AM_old = ['student' => mam_admissions_transitions(), 'summer' => mam_summer_transitions(), 'instructor' => mam_faculty_app_transitions()];
foreach ($AM_old as $AM_k => $AM_g) {
    $AM_bad = [];
    foreach ($AM_g as $AM_from => $AM_tos) foreach ($AM_tos as $AM_to) {
        $f = mam_adm_legacy_map($AM_k, ['id' => 0, 'status' => $AM_from], 'withdrawn');
        $t = mam_adm_legacy_map($AM_k, ['id' => 0, 'status' => $AM_to], 'withdrawn');
        if ($f === null || $t === null) { $AM_bad[] = "$AM_from→$AM_to (unmapped)"; continue; }
        if ($f['stage'] !== $t['stage'] && !mam_adm_can($AM_k, $f['stage'], $t['stage'])) $AM_bad[] = "$AM_from→$AM_to";
    }
    t_eq($AM_bad, [], "every old $AM_k move maps onto an allowed stage move");
}
t_eq(mam_adm_legacy_map('student', ['id' => 0, 'status' => 'mystery']), null, 'an old status nobody mapped is not guessed');
t_eq(mam_adm_stage_label('student', 'decision_made', null, 'waitlist'), 'On the waiting list', 'the family vocabulary names the outcome');
t_eq(mam_adm_stage_label('instructor', 'enrolled'), 'Joined the faculty', 'and the kind');
t_eq(mam_adm_closed_label('scholarship', 'declined'), 'Not awarded this time', 'a closure says why, per kind');

/* ── Capture: the header beside the old row ────────────────────────────── */
t_group('admissions model — a new application gets its header, choices and people');

[$AM_c1, $AM_a1] = $AM_app(['email' => $AM_mail('adult'), 'first_name' => 'Ada', 'last_name' => 'Lovel', 'dob' => '1990-02-02'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert', 'expression' => 'classical']);
$AM_id1 = mam_adm_capture('applications', $AM_a1);
$AM_h1 = mam_adm_get((int) $AM_id1);
t_ok($AM_h1 && $AM_h1['kind'] === 'student' && $AM_h1['stage'] === 'submitted' && $AM_h1['relationship'] === 'self', 'kind student, stage submitted, applying for themself');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM application_choices WHERE admission_id = ?', [$AM_id1])['n'], 1, 'one choice row');
$AM_ch = mam_db_row('SELECT * FROM application_choices WHERE admission_id = ?', [$AM_id1]);
t_ok((int) $AM_ch['course_id'] === (int) mam_db_row("SELECT id FROM courses WHERE code = 'piano'")['id'] && (int) $AM_ch['needs_assessment'] === 0, 'the choice names the course and level');
t_eq(mam_adm_capture('applications', $AM_a1), $AM_id1, 'capture is idempotent: the same header');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM admission_applications WHERE source_table = ? AND source_id = ?', ['applications', $AM_a1])['n'], 1, 'and makes no second one');

[, $AM_aG] = $AM_app(['email' => $AM_mail('grand'), 'first_name' => 'Gina', 'last_name' => 'Grand', 'dob' => '1995-01-01'],
    ['pathway' => 'grand-musician', 'discipline' => 'piano', 'level' => 'cert', 'expression' => 'all', 'courses_label' => 'Piano, Voice, Guitar']);
$AM_idG = mam_adm_capture('applications', $AM_aG);
$AM_gch = mam_db_all('SELECT * FROM application_choices WHERE admission_id = ?', [$AM_idG]);
t_ok(count($AM_gch) === 1 && $AM_gch[0]['expression'] === 'all', 'Grand is ONE choice row: one instrument, all three expressions (the owner)');

[, $AM_aV] = $AM_app(['email' => $AM_mail('violin'), 'first_name' => 'Vi', 'last_name' => 'Olin', 'dob' => '1991-01-01'], ['pathway' => 'standard', 'discipline' => 'violin', 'level' => null]);
$AM_idV = mam_adm_capture('applications', $AM_aV);
$AM_vch = mam_db_row('SELECT * FROM application_choices WHERE admission_id = ?', [$AM_idV]);
t_ok($AM_vch['course_id'] === null && (int) $AM_vch['needs_assessment'] === 1 && $AM_vch['instrument_text'] === 'violin', 'an instrument that is not a course: no course, needs the assessment');
t_eq((int) mam_adm_get($AM_idV)['needs_assessment'], 1, 'and the header says so');

$AM_kidDob = $AM_dob(11);
[, $AM_aK] = $AM_app(['email' => 'learner-am' . $AM_tag . '@no-email.invalid', 'first_name' => 'Kemi', 'last_name' => 'Child', 'dob' => $AM_kidDob],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'precert', 'parent_name' => 'Bola Child', 'parent_email' => $AM_mail('bola')]);
$AM_hK = mam_adm_get(mam_adm_capture('applications', $AM_aK));
t_ok($AM_hK['relationship'] === 'guardian' && $AM_hK['guardian_email'] === $AM_mail('bola') && $AM_hK['applicant_email'] === '',
    'a child: the guardian applied; the placeholder is never stored as an address');

$AM_scRef = mam_scholarship_create(['full_name' => 'Sola Scholar', 'email' => $AM_mail('sola'), 'age_band' => '16-20', 'experience' => 'some',
    'financial_need' => 'Need help please', 'musical_journey' => 'Church choir ten years', 'values_alignment' => 'Service and craft',
    'community_impact' => 'Teach the children choir', 'commitment_ack' => 1, 'application_reference' => null, 'readiness_signal' => 'ready'])['reference'];
$AM_scId = (int) mam_db_row('SELECT id FROM scholarship_applications WHERE reference = ?', [$AM_scRef])['id'];
$AM_hS = mam_adm_get(mam_adm_capture('scholarship_applications', $AM_scId));
t_ok($AM_hS['kind'] === 'scholarship' && $AM_hS['reference'] === $AM_scRef && str_contains((string) $AM_hS['answers_json'], 'Church choir'), 'a scholarship keeps its essays as answers_json');

$AM_fid = mam_faculty_application_create($AM_mail('teach'), ['full_name' => 'Tunde Teach', 'disciplines' => 'Piano'], '127.0.0.1');
$AM_hF = mam_adm_get(mam_adm_capture('instructor_applications', $AM_fid));
t_eq($AM_hF['reference'], 'FAC-' . $AM_fid, 'an instructor application is referenced FAC-<id>, as its email says');

/* ── The one writer, and the old column kept in step ───────────────────── */
t_group('admissions model — every move through mam_adm_transition, the old status kept in step');

t_eq($AM_throws(fn() => mam_adm_transition($AM_id1, 'draft')), 'illegal_transition', 'a move the kind does not allow is refused');
t_eq($AM_throws(fn() => mam_adm_transition($AM_idV, 'closed')), 'closed_reason_required', 'closing needs a reason');
[, $AM_aT] = $AM_app(['email' => $AM_mail('trans'), 'first_name' => 'Tola', 'last_name' => 'Trans', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'piano']);
$AM_idT = mam_adm_capture('applications', $AM_aT);
$AM_r = mam_adm_transition($AM_idT, 'under_review', ['reason' => 'first look']);
t_ok($AM_r['changed'] && mam_adm_get($AM_idT)['stage'] === 'under_review', 'the header moves');
t_eq($AM_status($AM_aT), 'in_review', 'and applications.status moves with it (in_review)');
t_ok(mam_db_row("SELECT 1 FROM application_events WHERE application_id = ? AND to_status = 'in_review'", [$AM_aT]) !== null, 'with its application_events row');
t_ok(mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND to_stage = 'under_review'", [$AM_idT]) !== null, 'and an admission_events row');
mam_adm_transition($AM_idT, 'assessment');
t_eq($AM_status($AM_aT), 'in_review', 'the assessment stage keeps the old column at in_review (the old machine has no such state)');
t_eq(mam_adm_refresh($AM_idT)['stage'], 'assessment', 'and following the old column does not undo it (two stages share in_review)');
t_ok(mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'assessment'", [$AM_idT]) !== null, 'and the family is told the assessment is next (the notice is queued and sent)');
t_ok($AM_mailed('admission_assessment', $AM_mail('trans')) !== null, 'the letter is in mail_log');

// An OLD writer moves the old column: the header follows.
[, $AM_aO] = $AM_app(['email' => $AM_mail('old'), 'first_name' => 'Ola', 'last_name' => 'Old', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'violin']);
$AM_idO = mam_adm_capture('applications', $AM_aO);
mam_automation_set('payment_provision', false);
mam_payment_settle_tuition($AM_aO);
mam_automation_set('payment_provision', true);
t_eq($AM_status($AM_aO), 'paid', 'settlement still writes the old column');
t_eq(mam_adm_get($AM_idO)['stage'], 'offer_accepted', 'and the header follows it (paid = the family committed)');
t_ok(mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND what = 'followed'", [$AM_idO]) !== null, 'recorded as a followed move');
t_ok(!mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ?", [$AM_idO]), 'a followed move sends nothing (the old path sends its own mail)');
// app_delete says why it closes.
[, $AM_aD] = $AM_app(['email' => $AM_mail('del'), 'first_name' => 'Del', 'last_name' => 'Ete', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'piano']);
mam_adm_capture('applications', $AM_aD);
mam_admissions_transition($AM_aD, 'cancelled', null, 'cancelled by an admin', ['closed_reason' => 'withdrawn']);
$AM_hD = $AM_h('applications', $AM_aD);
t_ok($AM_hD['stage'] === 'closed' && $AM_hD['closed_reason'] === 'withdrawn', 'a cancelled-by-the-office application closes as withdrawn');
t_ok(str_contains($AM_src('admin/index.php'), 'mam_admissions_cancel($aid')
    && str_contains($AM_src('api/modules/admissions/lib/decisions.php'), "'closed_reason' => 'withdrawn'"), 'app_delete names the reason');

/* ── Decisions ─────────────────────────────────────────────────────────── */
t_group('admissions model — decisions: one current, history kept, and the family told');

[, $AM_aW] = $AM_app(['email' => $AM_mail('wait'), 'first_name' => 'Wale', 'last_name' => 'Wait', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'cert']);
mam_admissions_decide($AM_aW, 'waitlisted');
$AM_hW = $AM_h('applications', $AM_aW);
$AM_dW = mam_adm_decision((int) $AM_hW['id']);
t_ok($AM_hW['stage'] === 'decision_made' && $AM_dW['outcome'] === 'waitlist', 'the console decision (waitlisted) writes admission_decisions and the stage');
$AM_rO = mam_admissions_decide($AM_aW, 'accepted');
t_ok($AM_rO['changed'] && $AM_status($AM_aW) === 'accepted', 'a later offer moves the old column too');
$AM_all = mam_db_all('SELECT outcome, superseded_at FROM admission_decisions WHERE admission_id = ? ORDER BY id', [(int) $AM_hW['id']]);
t_ok(count($AM_all) === 2 && $AM_all[0]['superseded_at'] !== null && $AM_all[1]['superseded_at'] === null && $AM_all[1]['outcome'] === 'offer',
    'the earlier decision is kept, superseded; the offer is current');
t_ok($AM_mailed('application_decision_accepted', $AM_mail('wait')) !== null, 'the offer letter went through the outbox, in the context the office already reads');
t_eq((string) mam_db_row("SELECT status FROM admission_notices WHERE admission_id = ? AND template = 'decision_offer' ORDER BY id DESC", [(int) $AM_hW['id']])['status'] !== 'queued', true, 'and the notice is no longer just queued');
$AM_same = mam_admissions_decide($AM_aW, 'accepted');
t_ok(!$AM_same['changed'], 're-asserting the decision in force is no change (and no second letter)');
t_eq($AM_throws(fn() => mam_adm_decide((int) $AM_hW['id'], ['outcome' => 'decline', 'reason' => ' '])), 'reason_required', 'a refusal needs a reason the family can read');
$AM_dec = mam_adm_decide((int) $AM_hW['id'], ['outcome' => 'decline', 'reason' => 'The class is <full> this term.']);
$AM_hW2 = mam_adm_get((int) $AM_hW['id']);
t_ok($AM_hW2['stage'] === 'closed' && $AM_hW2['closed_reason'] === 'declined' && $AM_status($AM_aW) === 'cancelled', 'a decline closes it (declined) and the old column reads cancelled');
$AM_view = mam_adm_status_lookup((string) $AM_hW2['reference'], $AM_mail('wait'));
t_ok($AM_view !== null && $AM_view['reason'] === 'The class is <full> this term.', '/status shows the reason the family was given');
$AM_block = mam_adm_email_status_block($AM_hW2);
t_ok(str_contains($AM_block, 'Where it stands') && str_contains($AM_block, (string) $AM_hW2['reference']) && !str_contains($AM_block, '<full>'), 'the email status block names the reference and escapes');
t_eq($AM_throws(fn() => mam_adm_decide((int) $AM_hW['id'], ['outcome' => 'offer'])), 'illegal_transition', 'a closed application takes no new decision');
t_eq($AM_throws(fn() => mam_adm_decide($AM_idT, ['outcome' => 'offer', 'aid_kind' => 'bursary'])), 'aid_needs_amount', 'aid needs a percentage or an amount');

// Scholarship: a decision with aid, the old column kept in step.
$AM_rS = mam_adm_decide((int) $AM_hS['id'], ['outcome' => 'offer', 'aid_kind' => 'scholarship', 'aid_pct' => 50, 'reason' => '']);
t_eq((string) mam_db_row('SELECT status FROM scholarship_applications WHERE id = ?', [$AM_scId])['status'], 'awarded', 'a scholarship offer writes the old column as awarded');
t_ok($AM_mailed('admission_decision_offer', $AM_mail('sola')) !== null, 'and the applicant gets the award letter');
t_eq(mam_adm_aid_label(mam_adm_decision((int) $AM_hS['id'])), 'Scholarship: 50% of the fee', 'the aid reads as a family reads it');

// Summer through mam_summer_set_status: the model underneath.
$AM_sid = $AM_summer(['first_name' => 'Sam', 'last_name' => 'Summer', 'email' => $AM_mail('sam'), 'dob' => '2000-01-01', 'age_at_submission' => 26, 'discipline' => 'piano']);
mam_summer_set_status($AM_sid, 'waitlisted');
t_eq($AM_h('summer_applications', $AM_sid)['stage'], 'decision_made', 'a summer waiting-list place is a decision in the model');
mam_summer_set_status($AM_sid, 'confirmed');
t_eq((string) mam_db_row('SELECT status FROM summer_applications WHERE id = ?', [$AM_sid])['status'], 'confirmed', 'and waitlisted → confirmed keeps the old column in step');
t_eq((string) mam_adm_decision((int) $AM_h('summer_applications', $AM_sid)['id'])['outcome'], 'offer', 'the current decision is the offer');

/* ── Convert: the one writer of the learner ────────────────────────────── */
t_group('admissions model — mam_admission_convert is the one writer, with the invoice');

mam_automation_set('admission_invoice', true);
[, $AM_aC] = $AM_app(['email' => $AM_mail('conv'), 'first_name' => 'Chidi', 'last_name' => 'Convert', 'dob' => '1990-05-05'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'level' => 'precert', 'booking_fee_paid_at' => date('Y-m-d H:i:s')]);
$AM_idC = mam_adm_capture('applications', $AM_aC);
// A class no other file fills (drums, Pre-Diploma): the suite shares one database.
mam_adm_decide($AM_idC, ['outcome' => 'offer', 'course' => 'drums', 'level' => 'prediploma', 'programme' => 'standard', 'aid_kind' => 'bursary', 'aid_pct' => 50]);
$AM_cv = mam_admission_convert($AM_idC, ['via' => 'console']);
t_ok($AM_cv['ok'], 'the conversion succeeds' . ($AM_cv['error'] ? ' (' . $AM_cv['error'] . ')' : ''));
t_eq($AM_status($AM_aC), 'enrolled', 'applications.status reads enrolled');
t_eq(mam_adm_get($AM_idC)['stage'], 'enrolled', 'and the stage');
$AM_stu = (int) $AM_cv['student_id'];
t_ok((bool) mam_db_row("SELECT 1 FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.student_id = ? AND c.code = 'drums'", [$AM_stu]), 'the course enrolment is the decision\'s placement (mam_enrol_complete underneath)');
t_ok(mam_id_person_for_user($AM_stu) !== null && (int) mam_adm_get($AM_idC)['applicant_person_id'] === mam_id_person_for_user($AM_stu), 'the account has its person, and the application is keyed on it');
$AM_inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [(int) $AM_cv['invoice_id']]);
t_ok($AM_inv && $AM_inv['status'] === 'issued' && (int) $AM_inv['gross_minor'] > 0, 'the placement\'s fee invoice is issued');
t_eq((int) $AM_inv['aid_minor'], intdiv((int) $AM_inv['gross_minor'], 2), 'the bursary from the decision is applied as gift aid, by mam_fee_recalc');
t_ok(mam_adm_decision($AM_idC)['accepted_at'] !== null, 'the offer is stamped accepted');
t_ok(mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'enrolled'", [$AM_idC]) !== null, 'the family is sent the enrolled letter');
$AM_cv2 = mam_admission_convert($AM_idC);
t_ok($AM_cv2['ok'] === false || (int) mam_db_row("SELECT COUNT(*) n FROM admission_notices WHERE admission_id = ? AND template = 'enrolled'", [$AM_idC])['n'] === 1, 'converting again sends no second letter');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM fee_invoices WHERE student_id = ?', [$AM_stu])['n'], 1, 'and issues no second invoice');
t_eq((string) (mam_adm_tuition_invoice($AM_aC)['public_ref'] ?? ''), (string) $AM_inv['public_ref'], '/tuition now points the family to the invoice (no second charge)');
t_ok(str_contains($AM_src('api/routes/payment-init.php'), "mam_adm_tuition_invoice((int) \$app['id'])"), 'payment-init refuses a tuition charge for an invoiced place');

// Paid on the application path: no invoice.
[, $AM_aP] = $AM_app(['email' => $AM_mail('paid'), 'first_name' => 'Pat', 'last_name' => 'Paid', 'dob' => '1990-05-05'], ['pathway' => 'standard', 'discipline' => 'drums', 'level' => 'prediploma']);
mam_db_insert('payments', ['application_id' => $AM_aP, 'reference' => 'AM-PAY-' . $AM_tag, 'provider' => 'bank', 'purpose' => 'tuition', 'status' => 'succeeded', 'amount' => 1000, 'currency' => 'NGN']);
mam_payment_settle_tuition($AM_aP);
$AM_hP = $AM_h('applications', $AM_aP);
t_ok($AM_hP['stage'] === 'enrolled' && empty($AM_hP['fee_invoice_id']), 'a payment settles through the converter, and the paid tuition means no invoice');
t_ok(str_contains($AM_src('api/modules/finance/lib/payments.php'), "mam_admission_convert(mam_adm_ensure('applications', \$appId)"), 'settlement calls the converter');
t_ok(str_contains($AM_src('api/modules/admissions/lib/auditer.php'), 'mam_admission_convert(') && str_contains($AM_src('admin/index.php'), 'mam_admission_convert(mam_adm_ensure'),
    'so do the Auditer placement and the console\'s Complete enrolment');

// Summer: held, then enrolled.
$AM_fam = $AM_mail('fam');
mam_db_insert('customers', ['email' => $AM_fam, 'first_name' => 'Tobi', 'last_name' => 'Ade', 'dob' => '2014-02-02']);
mam_db_insert('users', ['email' => $AM_fam, 'name' => 'Tobi Ade', 'role' => 'student', 'status' => 'active', 'password_hash' => 'x']);
$AM_sh = $AM_summer(['first_name' => 'Kemi', 'last_name' => 'Ade', 'email' => $AM_fam, 'dob' => '2016-05-05', 'age_at_submission' => 10,
    'guardian_name' => 'Bola Ade', 'guardian_email' => $AM_mail('bolaade'), 'discipline' => 'piano', 'status' => 'confirmed']);
$AM_idSH = mam_adm_ensure('summer_applications', $AM_sh);
$AM_held = mam_admission_convert($AM_idSH);
t_ok($AM_held['held'] && !$AM_held['ok'] && str_contains((string) $AM_held['error'], 'Kemi'), 'a sibling on the parent\'s email is held, not enrolled into the other child');
t_eq((string) mam_db_row('SELECT status FROM summer_applications WHERE id = ?', [$AM_sh])['status'], 'confirmed', 'and nothing moved');
$AM_ok = mam_admission_convert($AM_idSH, ['overrides' => ['identity_confirmed' => true]]);
t_ok($AM_ok['ok'] && mam_adm_get($AM_idSH)['stage'] === 'enrolled', 'once confirmed, the summer place converts');
t_eq((string) mam_db_row('SELECT status FROM summer_applications WHERE id = ?', [$AM_sh])['status'], 'enrolled', 'and summer_applications.status reads enrolled');
t_eq($AM_throws(fn() => mam_admission_convert((int) $AM_hS['id'])), 'not_convertible', 'a scholarship is aid, not a way in: it is not converted');

// Instructor: offer, then take on.
mam_adm_decide((int) $AM_hF['id'], ['outcome' => 'offer']);
t_eq((string) mam_db_row('SELECT status FROM instructor_applications WHERE id = ?', [$AM_fid])['status'], 'reviewing', 'an instructor offer keeps the old column at reviewing (approved makes the account)');
$AM_ins = mam_admission_convert((int) $AM_hF['id']);
t_ok($AM_ins['ok'] && (string) mam_db_row('SELECT status FROM instructor_applications WHERE id = ?', [$AM_fid])['status'] === 'approved', 'taking on writes approved');
$AM_iu = mam_db_row('SELECT id FROM users WHERE LOWER(email) = ?', [$AM_mail('teach')]);
t_ok($AM_iu && in_array('instructor', mam_user_roles(mam_db_row('SELECT * FROM users WHERE id = ?', [(int) $AM_iu['id']])), true), 'with an instructor account');
t_ok(password_get_info((string) mam_db_row('SELECT password_hash FROM users WHERE id = ?', [(int) $AM_iu['id']])['password_hash'])['algo'] !== null, 'whose password nobody knows (an invitation, never a password)');
t_eq(mam_adm_get((int) $AM_hF['id'])['stage'], 'enrolled', 'the stage reads joined the faculty');

/* ── Duplicates, keyed on the person ───────────────────────────────────── */
t_group('admissions model — the same child via /apply and /summer is a possible duplicate, never merged');

$AM_pid = mam_id_person_create('Dami Dup', '2012-03-03', 'test');
[$AM_cDup, $AM_aDup] = $AM_app(['email' => $AM_mail('dup'), 'first_name' => 'Dami', 'last_name' => 'Dup', 'dob' => '2012-03-03'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'parent_name' => 'Mum Dup', 'parent_email' => $AM_mail('mumdup')]);
mam_id_ref_map('customers', $AM_cDup, $AM_pid);
$AM_sDup = $AM_summer(['first_name' => 'Dami', 'last_name' => 'Dup', 'email' => $AM_mail('dupkid'), 'dob' => '2012-03-03', 'age_at_submission' => 14,
    'guardian_name' => 'Mum Dup', 'guardian_email' => $AM_mail('mumdup'), 'discipline' => 'piano']);
mam_id_ref_map('summer_applications', $AM_sDup, $AM_pid);
$AM_hd1 = mam_adm_get(mam_adm_capture('applications', $AM_aDup));
$AM_hd2 = mam_adm_get(mam_adm_capture('summer_applications', $AM_sDup));
t_ok((int) $AM_hd1['applicant_person_id'] === $AM_pid && (int) $AM_hd2['applicant_person_id'] === $AM_pid, 'both applications are keyed on the same PERSON');
$AM_dups = mam_adm_possible_duplicates($AM_hd2);
t_ok(count($AM_dups) === 1 && (int) $AM_dups[0]['id'] === (int) $AM_hd1['id'] && $AM_dups[0]['basis'] === 'person', 'the summer one shows the year-round one as a possible duplicate');
t_eq($AM_hd2['stage'], 'submitted', 'nothing was closed by code');
$AM_cd = mam_adm_close_duplicate((int) $AM_hd2['id'], (int) $AM_hd1['id'], null, 'Same child, applied twice');
$AM_hd2b = mam_adm_get((int) $AM_hd2['id']);
t_ok($AM_hd2b['stage'] === 'closed' && $AM_hd2b['closed_reason'] === 'duplicate' && (int) $AM_hd2b['duplicate_of'] === (int) $AM_hd1['id'], 'the office closes it as a duplicate of the other');
t_eq((string) mam_db_row('SELECT status FROM summer_applications WHERE id = ?', [$AM_sDup])['status'], 'cancelled', 'the old column is kept in step (cancelled)');
t_ok(mam_adm_get((int) $AM_hd1['id'])['stage'] === 'submitted' && mam_db_row('SELECT 1 FROM people WHERE id = ? AND status = ?', [$AM_pid, 'active']), 'the other carries on and the person is untouched');
t_ok(mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'closed_duplicate'", [(int) $AM_hd2['id']]) !== null, 'and the family is told');
// Before the identity copy reaches them: name + birth date + an address in common.
[, $AM_aN1] = $AM_app(['email' => $AM_mail('nop1'), 'first_name' => 'Nobi', 'last_name' => 'Person', 'dob' => '2011-01-01'], ['pathway' => 'standard', 'discipline' => 'piano', 'parent_name' => 'Mum Person', 'parent_email' => $AM_mail('nopmum')]);
[, $AM_aN2] = $AM_app(['email' => $AM_mail('nop2'), 'first_name' => 'Nobi', 'last_name' => 'Person', 'dob' => '2011-01-01'], ['pathway' => 'crash', 'discipline' => 'guitar', 'parent_name' => 'Mum Person', 'parent_email' => $AM_mail('nopmum')]);
$AM_n1 = mam_adm_get(mam_adm_capture('applications', $AM_aN1));
mam_adm_capture('applications', $AM_aN2);
$AM_nd = mam_adm_possible_duplicates($AM_n1);
t_ok(count($AM_nd) === 1 && $AM_nd[0]['basis'] === 'name_dob_email', 'with no person yet, the same name, birth date and email is shown — labelled as such');

/* ── The copy ──────────────────────────────────────────────────────────── */
t_group('admissions model — the copy: report first, rerunnable, unclear rows to review');

[, $AM_aU] = $AM_app(['email' => $AM_mail('unk'), 'first_name' => 'Uno', 'last_name' => 'Known', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'piano', 'status' => 'mystery']);
$AM_before = (int) mam_db_row('SELECT COUNT(*) n FROM admission_applications')['n'];
$AM_rep = mam_adm_copy(['mode' => 'report']);
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM admission_applications')['n'], $AM_before, 'report writes nothing (it rolls back)');
t_ok($AM_rep['delta']['applications'] >= 1 && $AM_rep['run_id'] > 0, 'but reports what apply would do, and records the run');
t_eq(mam_adm_copy_mode(), 'report', 'the nightly mode ships as report');
$AM_ap = mam_adm_copy(['mode' => 'apply']);
t_ok($AM_ap['delta']['applications'] >= 1, 'apply writes');
t_eq($AM_h('applications', $AM_aU), null, 'an unknown old status is NOT copied (not guessed)');
t_ok(mam_db_row("SELECT 1 FROM admission_review WHERE reason = 'unknown_status' AND source_id = ? AND status = 'open'", [$AM_aU]) !== null, '— it waits in the review queue');
$AM_ap2 = mam_adm_copy(['mode' => 'apply']);
t_eq(array_filter($AM_ap2['delta']), [], 'a second apply changes nothing');
$AM_unm = (int) mam_db_row("SELECT COUNT(*) n FROM summer_applications s WHERE NOT EXISTS (SELECT 1 FROM admission_applications h WHERE h.source_table = 'summer_applications' AND h.source_id = s.id)")['n'];
t_eq($AM_unm, 0, 'every summer application is in the model');
$AM_unS = (int) mam_db_row("SELECT COUNT(*) n FROM applications a WHERE a.customer_id IS NOT NULL AND a.status IN ('submitted','in_review','accepted','waitlisted','paid','enrolled','cancelled','expired')
                              AND NOT EXISTS (SELECT 1 FROM admission_applications h WHERE h.source_table = 'applications' AND h.source_id = a.id)")['n'];
t_eq($AM_unS, 0, 'every year-round application with a known status is in the model');
$AM_rv = mam_db_row("SELECT id FROM admission_review WHERE reason = 'unknown_status' AND source_id = ?", [$AM_aU]);
t_eq($AM_throws(fn() => mam_adm_review_decide((int) $AM_rv['id'], 'dismiss', '', 1)), 'note_required', 'dismissing needs a note');
t_ok(str_contains($AM_src('api/tools/run-jobs.php'), "\$step('admission_copy'") && isset(mam_automations_registry()['admission_copy']), 'the nightly job runs it behind the admission_copy automation');
t_ok(is_file($AM_root . '/api/tools/admissions-backfill.php'), 'and there is a CLI for the runbook');
t_ok(!str_contains($AM_src('api/modules/admissions/lib/admission-copy.php'), "mam_db_update('applications'")
    && !str_contains($AM_src('api/modules/admissions/lib/admission-copy.php'), 'DELETE FROM'), 'the copy never writes the old tables or deletes');

/* ── Notices ───────────────────────────────────────────────────────────── */
t_group('admissions model — family letters are queued, sent, and retried');

$AM_n = (int) mam_db_insert('admission_notices', ['admission_id' => $AM_idT, 'template' => 'closed_withdrawn', 'status' => 'failed', 'attempts' => 1]);
mam_adm_notice_sweep();
t_ok((int) mam_db_row('SELECT attempts FROM admission_notices WHERE id = ?', [$AM_n])['attempts'] === 2, 'a failed letter is retried by the sweep');
$AM_lone = $AM_summer(['first_name' => 'Lone', 'last_name' => 'Kid', 'email' => '', 'dob' => $AM_dob(9), 'age_at_submission' => 9, 'discipline' => 'piano']);
$AM_lid = mam_adm_ensure('summer_applications', $AM_lone);
$AM_ln = mam_adm_notify($AM_lid, 'closed_withdrawn');
t_eq((string) mam_db_row('SELECT status FROM admission_notices WHERE id = ?', [(int) $AM_ln['id']])['status'], 'skipped', 'nobody to write to: skipped, never sent to a placeholder');

/* ── /status ───────────────────────────────────────────────────────────── */
t_group('admissions model — /status: one timeline for every kind, no internal codes');

$AM_v1 = mam_adm_status_lookup((string) $AM_h1['reference'], $AM_mail('adult'));
t_ok($AM_v1 !== null && $AM_v1['timeline'][0]['state'] === 'current' && $AM_v1['contact']['email'] === 'academy@mamcentre.org', 'a year-round application: the timeline, and who to contact');
t_eq(mam_adm_status_lookup((string) $AM_h1['reference'], $AM_mail('someone-else')), null, 'the wrong email finds nothing');
t_ok(mam_adm_status_lookup(strtolower((string) $AM_hK['reference']), $AM_mail('bola')) !== null, 'a child\'s application by the guardian\'s email (reference in any case)');
t_ok(mam_adm_status_lookup('FAC-' . $AM_fid, $AM_mail('teach')) !== null, 'a faculty application by its FAC- reference');
t_ok(mam_adm_status_lookup($AM_scRef, $AM_mail('sola'))['stage_label'] === 'Award offered', 'a scholarship, in its own words');
$AM_vs = mam_adm_status_lookup((string) $AM_h('summer_applications', $AM_sid)['reference'], $AM_mail('sam'));
t_ok($AM_vs['is_summer'] && $AM_vs['stage_label'] === 'Place confirmed', 'a summer application');
$AM_codes = [];
foreach ([$AM_v1, $AM_vs, $AM_view] as $AM_vv) {
    $words = json_encode([$AM_vv['stage_label'], $AM_vv['next']['text'], array_column($AM_vv['timeline'], 'label'), $AM_vv['kind_label']]);
    if (preg_match('/\b(in_review|under_review|decision_made|offer_accepted|submitted|cancelled|waitlisted|not_this_intake)\b/', $words, $mm)) $AM_codes[] = $mm[1];
}
t_eq($AM_codes, [], 'no stored code ever reaches the family');
t_ok(!preg_match('/watch your email/i', $AM_src('assets/js/status.js') . $AM_src('status.php') . $AM_src('api/modules/admissions/lib/admission-model.php')), 'no "watch your email" promise');
$AM_due = mam_adm_next(['stage' => 'under_review', 'submitted_at' => date('Y-m-d')] + mam_adm_get((int) $AM_hS['id']), null);
t_ok(str_contains($AM_due['text'], 'We aim to reply by') && $AM_due['by'] !== null, 'under review says by when');
t_eq(mam_adm_add_working_days('2026-11-27', 1), '2026-11-30', 'working days skip the weekend');
$AM_route = $AM_src('api/routes/application/status.php');
t_ok(str_contains($AM_route, 'mam_adm_status_lookup(') && str_contains($AM_src('api/routes/summer/status.php'), 'mam_adm_status_lookup('), 'both status routes answer from the model');
$AM_js = $AM_src('assets/js/status.js');
t_ok(str_contains($AM_js, 'a.timeline') && str_contains($AM_js, 'a.contact') && !str_contains($AM_js, 'REG_STAGES'), 'the page draws the timeline and the contact from the view');
t_ok(str_contains($AM_js, "'/api/application/status?ref='") && !str_contains($AM_js, 'summer/status'), 'one endpoint for every kind');
t_ok((bool) preg_match_all('/innerHTML\s*=/', $AM_js) && !preg_match('/\+\s*a\.(?!timeline|offer|contact)[a-z_]+\s*\+/', $AM_js), 'every value the page prints goes through esc()');
t_ok(str_contains($AM_js, 'function safeHref(') && str_contains($AM_js, 'safeHref(n.action.href)'), 'and a link the server names is scheme-guarded');
$AM_page = $AM_src('status.php');
t_ok(str_contains($AM_page, 'FAC-') && str_contains($AM_page, 'SCH-') && str_contains($AM_page, '.st-tl') && str_contains($AM_page, 'aria-live="polite"'), 'the page names every reference and draws an accessible timeline');
t_ok(!preg_match('/watch your email/i', $AM_src('api/modules/admissions/lib/admissions.php') . $AM_src('api/modules/admissions/lib/scholarship.php')), 'the older stage sentences promise no email either');

/* ── The console ───────────────────────────────────────────────────────── */
t_group('admissions model — the console: one list across every kind');

$AM_board = mam_console_admissions(['type' => 'all', 'stage' => 'all']);
$AM_refs = array_column($AM_board['all']['rows'], 'reference');
t_ok(in_array((string) $AM_h1['reference'], $AM_refs, true) && in_array($AM_scRef, $AM_refs, true) && in_array('FAC-' . $AM_fid, $AM_refs, true), 'year-round, scholarship and faculty in one list');
$AM_bk = mam_console_admissions(['type' => 'all', 'kind' => 'scholarship', 'stage' => 'all']);
t_ok($AM_bk['all']['rows'] && !array_diff(array_column($AM_bk['all']['rows'], 'kind'), ['scholarship']), 'filtered by kind');
$AM_card = mam_adm_card((int) $AM_hd1['id']);
t_ok($AM_card && isset($AM_card['family_view']['timeline']) && is_array($AM_card['decisions']), 'the card shows what the family sees and the decisions');
$AM_idx = $AM_src('admin/index.php');
foreach (['adm_act' => 'admissions', 'adm_bulk' => 'admissions', 'adm_not_duplicate' => 'admissions', 'adm_copy_run' => 'settings'] as $AM_act => $AM_cap) {
    t_ok(str_contains($AM_idx, "'$AM_act' => '$AM_cap'"), "$AM_act is in the deny-by-default capability table ($AM_cap)");
}
t_ok(str_contains($AM_idx, "\$action === 'adm_act' && (\$_POST['act'] ?? '') === 'approve') \$requiredCap = 'users';"), 'taking on a teacher needs users, whichever screen asks');
$AM_part = $AM_src('partials/admin-console/_admissions-all.php');
t_ok(!preg_match('/<\?=\s*\(string\)/', $AM_part) && !preg_match('/<\?= \$r\[/', $AM_part), 'no raw value is printed without ac_h()');

/* ── Grand, server side ────────────────────────────────────────────────── */
t_group('admissions model — Grand Musician is one instrument in all three expressions');

$AM_gv = mam_validate_application(['firstName' => 'Gina', 'lastName' => 'Grand', 'email' => $AM_mail('gv'), 'phone' => '+2348000000001', 'pathway' => 'grand-musician',
    'mode' => 'online', 'level' => 'cert', 'expression' => 'all', 'program' => 'grand', 'discipline' => 'piano', 'sex' => 'female', 'address' => '1 Road', 'lga' => 'Ikeja',
    'state' => 'Lagos', 'policyAgreed' => true, 'policySignedName' => 'Gina Grand', 'dob' => '1995-01-01', 'coursesLabel' => 'Piano, Voice, Guitar', 'extraCourses' => 0]);
t_eq($AM_gv['coursesLabel'], null, 'a stale "three disciplines" label is not stored');
$AM_flow = $AM_src('assets/js/apply-flow.js');
t_ok(!str_contains($AM_flow, 'Which other two?') && str_contains($AM_flow, 'One instrument in all three expressions'), 'the form asks for one instrument and says so');

/* ── The per-kind console screens write through the model (loose ends 2026-11-29) ── */
t_group('admissions model — the Year-round, Summer and Faculty screens write through mam_adm_transition / mam_adm_decide');

$AM_idx2 = $AM_src('admin/index.php');
$AM_handler = static fn(string $a) => substr($AM_idx2, (int) strpos($AM_idx2, "if (\$action === '$a')"), 2600);
foreach (['app_bulk_status' => 'mam_admissions_decide(', 'faculty_app_status' => 'mam_faculty_set_status(', 'app_delete' => 'mam_admissions_cancel('] as $AM_a => $AM_fn) {
    $AM_hs = $AM_handler($AM_a);
    t_ok(str_contains($AM_hs, $AM_fn), "$AM_a calls $AM_fn");
    t_ok(!str_contains($AM_hs, 'mam_adm_follow(') && !preg_match("/mam_db_update\\('(applications|summer_applications|instructor_applications)'/", $AM_hs)
        && !str_contains($AM_hs, 'mam_admissions_transition('), "$AM_a neither writes the old column itself nor leaves the model to follow");
}
$AM_dec = $AM_src('api/modules/admissions/lib/decisions.php');
foreach (['mam_admissions_decide', 'mam_summer_set_status', 'mam_faculty_set_status', 'mam_admissions_cancel'] as $AM_fn) {
    $AM_body = substr($AM_dec, (int) strpos($AM_dec, "function $AM_fn("), 4000);
    $AM_body = substr($AM_body, 0, (int) (strpos($AM_body, "\n}\n") ?: strlen($AM_body)));
    t_ok((bool) preg_match('/mam_adm_(decide|transition)\(|mam_admission_convert\(/', $AM_body) && !str_contains($AM_body, 'mam_adm_follow('),
        "$AM_fn writes through the model's writers, never a follow");
}

// Faculty, end to end: reviewing → declined (needs a reason) → reopened → approved (the conversion).
$AM_f2 = mam_faculty_application_create($AM_mail('teach2'), ['full_name' => 'Fola Faculty', 'disciplines' => 'Violin'], '127.0.0.1');
$AM_fs = static fn() => (string) mam_db_row('SELECT status FROM instructor_applications WHERE id = ?', [$AM_f2])['status'];
$AM_r = mam_faculty_set_status($AM_f2, 'reviewing', null);
$AM_hf2 = $AM_h('instructor_applications', $AM_f2);
t_ok($AM_fs() === 'reviewing' && $AM_hf2['stage'] === 'under_review', 'with the panel: the stage moves and the old column is kept in step');
t_ok(!mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND what = 'followed'", [(int) $AM_hf2['id']]), 'by the model itself, not a follow');
t_eq($AM_throws(fn() => mam_faculty_set_status($AM_f2, 'declined', null, '')), 'reason_required', 'declining needs a reason the candidate can read');
t_eq($AM_throws(fn() => mam_faculty_set_status($AM_f2, 'submitted', null)), 'illegal_transition', 'the old machine still refuses what it refused');
$AM_r = mam_faculty_set_status($AM_f2, 'declined', null, 'We have no violin openings this term.');
$AM_hf2 = mam_adm_get((int) $AM_hf2['id']);
t_ok($AM_fs() === 'declined' && $AM_hf2['stage'] === 'closed' && $AM_hf2['closed_reason'] === 'declined', 'declined: closed as declined, old column declined');
t_eq(mam_adm_decision((int) $AM_hf2['id'])['reason_for_family'] ?? null, 'We have no violin openings this term.', 'with the decision and its reason');
t_ok((bool) mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'decision_decline'", [(int) $AM_hf2['id']]), 'and the candidate is written to');
t_eq($AM_throws(fn() => mam_faculty_set_status($AM_f2, 'approved', null)), 'illegal_transition', 'a declined candidate is not approved without reopening');
mam_faculty_set_status($AM_f2, 'reviewing', null);
t_ok($AM_fs() === 'reviewing' && mam_adm_get((int) $AM_hf2['id'])['stage'] === 'under_review', 'reopened');
$AM_r = mam_faculty_set_status($AM_f2, 'approved', null);
t_ok($AM_r['ok'] && $AM_fs() === 'approved' && mam_adm_get((int) $AM_hf2['id'])['stage'] === 'enrolled', 'approved: the conversion writes approved and the stage joined the faculty');
t_eq(mam_adm_decision((int) $AM_hf2['id'])['outcome'] ?? null, 'offer', 'with an offer decision on the history');
$AM_u2 = mam_db_row('SELECT * FROM users WHERE LOWER(email) = ?', [$AM_mail('teach2')]);
t_ok($AM_u2 && in_array('instructor', mam_user_roles($AM_u2), true), 'and an instructor account');
$AM_r2 = mam_faculty_set_status($AM_f2, 'approved', null);
t_ok($AM_r2['ok'] && (int) mam_db_row("SELECT COUNT(*) AS n FROM admission_notices WHERE admission_id = ? AND template = 'enrolled'", [(int) $AM_hf2['id']])['n'] === 1,
    'approving again retries the account and sends no second welcome');

// Year-round cancel: closed as withdrawn by the model, old column cancelled, no letter.
[, $AM_aC] = $AM_app(['email' => $AM_mail('can2'), 'first_name' => 'Can', 'last_name' => 'Cel', 'dob' => '1990-01-01'], ['pathway' => 'standard', 'discipline' => 'piano']);
mam_admissions_cancel($AM_aC, null, '');
$AM_hC = $AM_h('applications', $AM_aC);
t_ok($AM_status($AM_aC) === 'cancelled' && $AM_hC['stage'] === 'closed' && $AM_hC['closed_reason'] === 'withdrawn', 'cancel: closed as withdrawn, old column cancelled');
t_ok((bool) mam_db_row("SELECT 1 FROM application_events WHERE application_id = ? AND to_status = 'cancelled' AND reason = 'cancelled by an admin'", [$AM_aC]),
    'the old event row is written as before');
t_ok(!mam_db_row('SELECT 1 FROM admission_notices WHERE admission_id = ?', [(int) $AM_hC['id']]) && !mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND what = 'followed'", [(int) $AM_hC['id']]),
    'no letter, and not a follow');

/* ── intake_term_id from the academic calendar (loose ends 2026-11-29) ── */
t_group('admissions model — the intake term comes from the authored calendar, or stays NULL with its label');

// Far-future terms so nothing else in the shared DB overlaps them; removed at the end.
$AM_terms = [];
foreach ([['toni', 1, '2091-01-08', '2091-04-01'], ['medi', 2, '2091-04-15', '2091-07-08'], ['summer', 3, '2091-07-15', '2091-09-08']] as [$AM_c, $AM_n, $AM_s, $AM_e]) {
    $AM_terms[$AM_c] = mam_calendar_term_save(['year_label' => '2091', 'code' => $AM_c, 'term_no' => $AM_n, 'label' => strtoupper($AM_c) . ' Term',
        'starts_on' => $AM_s, 'ends_on' => $AM_e, 'teaching_weeks' => 12, 'status' => 'planned']);
}
[, $AM_iM] = $AM_app(['email' => $AM_mail('intm'), 'first_name' => 'Ines', 'last_name' => 'Medi', 'dob' => '1990-01-01'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'session' => 'medi', 'created_at' => '2091-02-01 10:00:00']);
$AM_hM = mam_adm_get((int) mam_adm_capture('applications', $AM_iM));
t_eq((int) $AM_hM['intake_term_id'], $AM_terms['medi'], 'a year-round application for MEDI gets the authored MEDI term it could still join');
t_eq($AM_hM['intake_label'], 'Medi session', '…and keeps its label');
[, $AM_iT] = $AM_app(['email' => $AM_mail('intt'), 'first_name' => 'Tola', 'last_name' => 'Toni', 'dob' => '1990-01-01'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'session' => 'toni', 'created_at' => '2091-06-01 10:00:00']);
$AM_hT = mam_adm_get((int) mam_adm_capture('applications', $AM_iT));
t_ok($AM_hT['intake_term_id'] === null && $AM_hT['intake_label'] === 'Toni session',
    'TONI asked for after TONI 2091 ended, with no TONI 2092 authored: NULL with the label — never the term that has passed');
[, $AM_iN] = $AM_app(['email' => $AM_mail('intn'), 'first_name' => 'Nobody', 'last_name' => 'Said', 'dob' => '1990-01-01'],
    ['pathway' => 'standard', 'discipline' => 'piano', 'created_at' => '2091-02-01 10:00:00']);
t_eq(mam_adm_get((int) mam_adm_capture('applications', $AM_iN))['intake_term_id'], null, 'no session named, no term guessed (not even the current one)');
$AM_sY = $AM_summer(['first_name' => 'Sade', 'last_name' => 'Summer', 'email' => $AM_mail('ints'), 'dob' => '2012-01-01', 'discipline' => 'piano', 'session_year' => 2091]);
t_eq((int) mam_adm_get((int) mam_adm_capture('summer_applications', $AM_sY))['intake_term_id'], $AM_terms['summer'], 'a summer application gets the authored summer term of its year');
$AM_sN = $AM_summer(['first_name' => 'Sola', 'last_name' => 'Later', 'email' => $AM_mail('ints2'), 'dob' => '2012-01-01', 'discipline' => 'piano', 'session_year' => 2092]);
$AM_hSN = mam_adm_get((int) mam_adm_capture('summer_applications', $AM_sN));
t_ok($AM_hSN['intake_term_id'] === null && $AM_hSN['intake_label'] === 'Summer 2092', 'with no summer 2092 authored: NULL, labelled Summer 2092');
// Authored later: the next capture (the copy, a refresh) fills it — once.
$AM_t92 = mam_calendar_term_save(['year_label' => '2092', 'code' => 'summer', 'term_no' => 3, 'label' => 'Summer Term',
    'starts_on' => '2092-07-15', 'ends_on' => '2092-09-08', 'teaching_weeks' => 8, 'status' => 'planned']);
mam_adm_capture('summer_applications', $AM_sN, ['source' => 'copy']);
t_eq((int) mam_adm_get((int) $AM_hSN['id'])['intake_term_id'], $AM_t92, 'once the term is authored, the copy fills it');
t_eq(mam_adm_intake_term('scholarship', ['session' => 'toni', 'created_at' => '2091-02-01']), null, 'a scholarship names no intake');
t_eq(mam_adm_intake_term('instructor', ['session_year' => 2091]), null, 'nor does a faculty application');
$AM_any = (int) mam_db_row('SELECT COUNT(*) AS n FROM admission_applications a LEFT JOIN academic_terms t ON t.id = a.intake_term_id
    WHERE a.intake_term_id IS NOT NULL AND t.id IS NULL')['n'];
t_eq($AM_any, 0, 'every intake_term_id names a real authored term');
// Tidy the shared DB: the headers' references fall back to NULL (ON DELETE SET NULL is the schema's; set it here for SQLite without FK actions on).
mam_db()->exec('UPDATE admission_applications SET intake_term_id = NULL WHERE intake_term_id IN (' . implode(',', array_map('intval', array_merge(array_values($AM_terms), [$AM_t92]))) . ')');
mam_db()->exec('DELETE FROM term_refund_schedule WHERE term_id IN (' . implode(',', array_map('intval', array_merge(array_values($AM_terms), [$AM_t92]))) . ')');
mam_db()->exec('DELETE FROM academic_terms WHERE id IN (' . implode(',', array_map('intval', array_merge(array_values($AM_terms), [$AM_t92]))) . ')');

t_group('admission_events.what fits the MySQL column (v129)');
/* SQLite never checks a VARCHAR length; MySQL strict mode refuses an overlong
   value (error 1406). The column was VARCHAR(16) while four values the code
   writes were longer, so on MySQL releasing an identity hold, scheduling a
   release and recording an unissued letter all failed — with a green suite. */
$AM_sql = file_get_contents(dirname(__DIR__, 2) . '/db/schema-mysql.sql');
preg_match_all('/admission_events MODIFY what VARCHAR\((\d+)\)|^\s+what\s+VARCHAR\((\d+)\)/m', $AM_sql, $AM_w, PREG_SET_ORDER);
$AM_width = 0;
foreach ($AM_w as $AM_m) $AM_width = (int) ($AM_m[1] !== '' ? $AM_m[1] : $AM_m[2]);
t_ok($AM_width >= 32, 'the MySQL column ends at least 32 wide');
$AM_long = [];
foreach (glob(dirname(__DIR__) . '/modules/admissions/lib/*.php') as $AM_f) {
    preg_match_all("/'what'\s*=>\s*'([a-z_]+)'/", file_get_contents($AM_f), $AM_v);
    foreach ($AM_v[1] as $AM_s) if (strlen($AM_s) > $AM_width) $AM_long[] = $AM_s;
}
t_eq($AM_long, [], 'every value the admissions code writes into it fits');
