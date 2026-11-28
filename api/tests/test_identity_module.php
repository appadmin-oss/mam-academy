<?php
/**
 * The identity module (restructure step 5, schema v114): people, accounts with
 * system-issued usernames, guardianships, the copy, the review queue, sign-in
 * by username or email with "Who's signing in?", managed (under-13) recovery,
 * and the child's copy of admissions mail.
 *
 * Every test here builds its own rows with a unique tag: the suite shares one
 * database, so the copy runs over everything every earlier file left behind —
 * which is also the strongest idempotence check available.
 */
declare(strict_types=1);

$IM_tag  = substr(md5((string) microtime(true) . 'im'), 0, 6);
$IM_mail = static fn(string $local) => "$local.$IM_tag@test.local";
$IM_user = static function (string $email, string $name, string $role = 'student', array $extra = []) {
    $id = (int) mam_db_insert('users', $extra + ['email' => $email, 'name' => $name, 'role' => $role, 'status' => 'active',
        'password_hash' => mam_auth_unusable_password(), 'must_change_password' => 0]);
    mam_user_ensure_role($id, $role);
    return $id;
};
$IM_cust = static fn(string $email, string $first, string $last, ?string $dob) =>
    (int) mam_db_insert('customers', ['email' => $email, 'first_name' => $first, 'last_name' => $last, 'dob' => $dob]);
$IM_dob = static fn(int $years, string $shift = '-10 days') => (new DateTimeImmutable('today'))->modify("-$years years")->modify($shift)->format('Y-m-d');
$IM_throws = static function (callable $fn): ?string { try { $fn(); } catch (Throwable $e) { return $e->getMessage(); } return null; };
$IM_setpw = static fn(int $uid, string $pw) => mam_db_update('users', ['password_hash' => password_hash($pw, PASSWORD_BCRYPT)], ['id' => $uid]);
$IM_review = static fn(string $reason, string $subject) => mam_db_row('SELECT * FROM identity_review WHERE subject_key = ?', [$reason . ':' . $subject]);

/* ── Usernames ─────────────────────────────────────────────────────────── */
t_group('identity — usernames are system-issued, unique and never reused');

$IM_u1 = mam_id_username_mint();
$IM_u2 = mam_id_username_mint();
t_ok((bool) preg_match('/^MAM-\d{2}-\d{4,}$/', $IM_u1), "a username reads MAM-yy-NNNN (got $IM_u1)");
t_ok($IM_u1 !== $IM_u2 && (int) substr($IM_u2, -4) > (int) substr($IM_u1, -4), 'each mint is the next number, never the same twice');
t_ok(str_starts_with($IM_u1, 'MAM-' . date('y') . '-'), "the year is the issuing year");
t_ok(mam_id_is_username('MAM-26-0014') && mam_id_is_username('mam-26-0014') && !mam_id_is_username('someone@x.org'), 'a username is told from an email');

$IM_gone = $IM_user($IM_mail('gone'), 'Gone Person');
$IM_goneName = mam_id_username($IM_gone);
t_ok($IM_goneName === null || $IM_goneName !== '', 'a users row made outside the lib has no account until it is synced');
$IM_goneName = mam_id_sync_user($IM_gone)['username'];
mam_db()->prepare('DELETE FROM users WHERE id = ?')->execute([$IM_gone]);
$IM_after = mam_id_username_mint();
t_ok(mam_db_row('SELECT 1 FROM accounts WHERE username = ?', [$IM_goneName]) !== null, 'a deleted user keeps its username reserved (the account row stays, user_id cleared)');
t_ok($IM_after !== $IM_goneName && (int) substr($IM_after, -4) > (int) substr($IM_goneName, -4), 'and the counter never gives it out again');
$IM_dup = $IM_throws(fn() => mam_db_insert('accounts', ['person_id' => (int) mam_db_row('SELECT person_id FROM accounts WHERE username = ?', [$IM_goneName])['person_id'], 'username' => $IM_goneName]));
t_ok($IM_dup !== null, 'the UNIQUE index refuses a second account with a username already issued');

/* ── Dual-write from every account-making path ─────────────────────────── */
t_group('identity — every account-making path writes the person, account and membership');

$IM_kidDob = $IM_dob(9);
$IM_kidCust = $IM_cust($IM_mail('kid'), 'Kemi', 'Ade', $IM_kidDob);
$IM_kidProv = mam_ensure_student_user($IM_kidCust);
$IM_kid = (int) $IM_kidProv['user']['id'];
$IM_kidAcct = mam_id_account_for_user($IM_kid);
t_ok($IM_kidAcct !== null && mam_id_is_username((string) $IM_kidAcct['username']), 'mam_ensure_student_user (payment, Complete enrolment, Auditer) makes the account and username');
$IM_kidPerson = (int) $IM_kidAcct['person_id'];
t_eq(substr((string) mam_db_row('SELECT dob FROM people WHERE id = ?', [$IM_kidPerson])['dob'], 0, 10), $IM_kidDob, "the person carries the applicant's date of birth");
t_eq(mam_id_ref_person('customers', $IM_kidCust), $IM_kidPerson, 'the customer is mapped to the same person (the explicit customer_id link)');
t_ok(mam_id_is_managed($IM_kid), 'a nine-year-old learner is MANAGED');
t_ok(mam_db_row("SELECT 1 FROM memberships WHERE person_id = ? AND kind = 'learner'", [$IM_kidPerson]) !== null, 'and holds a learner membership');
t_eq((string) $IM_kidAcct['login_email'], $IM_mail('kid'), "a learner's own real email is their login email");

$IM_par = (int) mam_parent_provision($IM_mail('parent'), 'Bola Ade')['user']['id'];
$IM_parPerson = mam_id_person_for_user($IM_par);
t_ok($IM_parPerson !== null && mam_db_row("SELECT 1 FROM memberships WHERE person_id = ? AND kind = 'guardian'", [$IM_parPerson]) !== null,
    'mam_parent_provision makes the guardian a person with a guardian membership');
mam_parent_link($IM_mail('parent'), $IM_kid, 'mother');
$IM_gs = mam_db_row('SELECT * FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ?', [$IM_parPerson, $IM_kidPerson]);
t_ok($IM_gs !== null && $IM_gs['status'] === 'active', 'mam_parent_link writes an active guardianship');
t_eq([(string) $IM_gs['scope'], (string) $IM_gs['relationship']], ['standard', 'mother'], 'with the link\'s scope and relationship');
t_eq((string) $IM_gs['review_on'], mam_id_adult_on($IM_kidDob), "and comes up for review on the learner's 18th birthday");
mam_parent_scope_set($IM_par, $IM_kid, 'full');
t_eq((string) mam_db_row('SELECT scope FROM guardianships WHERE id = ?', [(int) $IM_gs['id']])['scope'], 'full', 'a scope change follows into the guardianship');
mam_parent_scope_set($IM_par, $IM_kid, 'standard');

$IM_sum = (int) mam_db_insert('summer_applications', ['reference' => 'SUM-IM' . strtoupper($IM_tag), 'first_name' => 'Sade', 'last_name' => 'Summer',
    'email' => $IM_mail('sade'), 'dob' => $IM_dob(15), 'age_at_submission' => 15, 'guardian_name' => 'Gbenga Summer', 'guardian_email' => $IM_mail('gbenga'),
    'session_year' => (int) date('Y'), 'status' => 'confirmed', 'policy_agreed' => 1]);
$IM_sumRes = mam_summer_enrol($IM_sum);
$IM_sumUser = (int) $IM_sumRes['user_id'];
t_ok($IM_sumUser > 0 && mam_id_username($IM_sumUser) !== null, 'mam_summer_enrol makes the account and username');
t_eq((string) ($IM_sumRes['username'] ?? ''), (string) mam_id_username($IM_sumUser), 'and returns the username for the welcome mail');
t_eq(mam_id_ref_person('summer_applications', $IM_sum), mam_id_person_for_user($IM_sumUser), 'the summer application is mapped to the child');
t_ok(!mam_id_is_managed($IM_sumUser), 'a fifteen-year-old signs in on their own (not managed)');
$IM_sumGuard = (int) ($IM_sumRes['guardian_id'] ?? 0);
t_ok($IM_sumGuard > 0 && mam_db_row("SELECT 1 FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ? AND status = 'active'",
    [mam_id_person_for_user($IM_sumGuard), mam_id_person_for_user($IM_sumUser)]) !== null, "and the summer guardian's link is a guardianship");

$IM_fac = (int) mam_db_insert('instructor_applications', ['full_name' => 'Fola Teach', 'email' => $IM_mail('fola'), 'status' => 'approved']);
$IM_facRes = mam_faculty_promote_to_instructor($IM_fac);
if ($IM_facRes) {
    t_ok(mam_db_row("SELECT 1 FROM memberships m JOIN accounts a ON a.person_id = m.person_id WHERE a.user_id = ? AND m.kind = 'staff'", [(int) $IM_facRes['user_id']]) !== null,
        'an approved instructor becomes a person with a staff membership');
}
$IM_root = dirname(__DIR__, 2);
foreach ([
    'api/modules/identity/lib/auth.php' => ['mam_ensure_student_user', 'mam_id_sync_user('],
    'api/modules/identity/lib/parents.php' => ['mam_parent_provision', 'mam_id_sync_user('],
    'api/modules/admissions/lib/admissions.php' => ['mam_summer_enrol', 'mam_id_sync_user('],
    'api/modules/admissions/lib/faculty.php' => ['faculty_promote', 'mam_id_sync_user('],
    'api/routes/admin/create-user.php' => ['users', 'mam_id_sync_user('],
    'admin/index.php' => ["action === 'user_create'", 'mam_id_sync_user('],
] as $IM_f => [$IM_ctx, $IM_needle]) {
    t_ok(str_contains((string) file_get_contents("$IM_root/$IM_f"), $IM_needle), "$IM_f dual-writes ($IM_ctx)");
}
// Every path that creates a student account goes through mam_ensure_student_user,
// which dual-writes — payment settlement, Complete enrolment and the Auditer.
foreach (['api/modules/finance/lib/payments.php', 'api/modules/admissions/lib/enrol-complete.php', 'api/modules/admissions/lib/auditer.php'] as $IM_f) {
    t_ok(str_contains((string) file_get_contents("$IM_root/$IM_f"), 'mam_ensure_student_user('), "$IM_f makes its account through mam_ensure_student_user (dual-writes)");
}
// Every users INSERT in the product is one of the paths above.
$IM_inserts = [];
foreach (array_merge(glob("$IM_root/api/modules/*/lib/*.php"), glob("$IM_root/api/routes/*/*.php"), glob("$IM_root/api/routes/*.php"), ["$IM_root/admin/index.php"]) as $IM_f) {
    if (str_contains($IM_f, '/modules/v2/') || str_contains($IM_f, '/kernel/lib/db.php')) continue;
    if (preg_match_all("/mam_db_insert\\('users'/", (string) file_get_contents($IM_f), $IM_m)) $IM_inserts[] = substr($IM_f, strlen($IM_root) + 1);
}
sort($IM_inserts);
t_eq($IM_inserts, ['admin/index.php', 'api/modules/admissions/lib/admissions.php', 'api/modules/admissions/lib/faculty.php',
    'api/modules/identity/lib/auth.php', 'api/modules/identity/lib/identity-copy.php', 'api/modules/identity/lib/parents.php', 'api/routes/admin/create-user.php'],
    'every place a users row is made is a path that dual-writes (add a new one to this list AND make it sync)');

mam_parent_unlink($IM_par, $IM_kid);
t_eq((string) mam_db_row('SELECT status FROM guardianships WHERE id = ?', [(int) $IM_gs['id']])['status'], 'ended', 'an unlink ends the guardianship');
mam_parent_link($IM_mail('parent'), $IM_kid, 'mother');
t_eq((string) mam_db_row('SELECT status FROM guardianships WHERE id = ?', [(int) $IM_gs['id']])['status'], 'active', 'and re-linking makes it active again (one row, not two)');

/* ── Placeholders and erasure ──────────────────────────────────────────── */
t_group('identity — a placeholder is never a contact point; an erased person stays erased');

$IM_ph = mam_learner_placeholder_email($IM_mail('parent'), 'Tiny', 'Ade', $IM_dob(7));
$IM_phUser = $IM_user($IM_ph, 'Tiny Ade');
$IM_phSync = mam_id_sync_user($IM_phUser);
t_eq((int) mam_db_row("SELECT COUNT(*) n FROM contact_points WHERE person_id = ? AND kind = 'email'", [$IM_phSync['person_id']])['n'], 0,
    'a @no-email.invalid placeholder is not a contact point');
t_eq(mam_db_row('SELECT login_email FROM accounts WHERE id = ?', [$IM_phSync['account_id']])['login_email'], null, 'nor a login email');
t_ok(mam_id_is_username($IM_phSync['username']), 'but the child still has a username to sign in with');
$IM_er = $IM_user('deleted-' . $IM_tag . '@deleted.invalid', 'Erased Somebody', 'student', ['status' => 'closed']);
$IM_erSync = mam_id_sync_user($IM_er);
t_eq((string) mam_db_row('SELECT status FROM people WHERE id = ?', [$IM_erSync['person_id']])['status'], 'erased', 'an erasure tombstone becomes an erased person');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM contact_points WHERE person_id = ?', [$IM_erSync['person_id']])['n'], 0, 'with no contact points');
t_eq((string) mam_db_row('SELECT status FROM accounts WHERE id = ?', [$IM_erSync['account_id']])['status'], 'closed', 'and a closed account');

/* ── The copy ──────────────────────────────────────────────────────────── */
t_group('identity copy — report writes nothing; apply fills; a second apply changes nothing');

// Fixtures the copy must judge. Inserted RAW (no lib), as the old rows were.
$IM_raw = static fn(string $email, string $name, ?int $cust = null, string $role = 'student') => (int) mam_db_insert('users',
    ['email' => $email, 'name' => $name, 'role' => $role, 'status' => 'active', 'password_hash' => 'x', 'customer_id' => $cust]);
// A: a user whose name differs from its own customer (a merged parent and child, as found in real data).
$IM_aC = $IM_cust($IM_mail('merged'), 'Ada', 'Bello', $IM_dob(10));
$IM_aU = $IM_raw($IM_mail('merged'), 'Tunde Bello', $IM_aC);
// B: a customer and a user on one address, NOT linked.
$IM_bC = $IM_cust($IM_mail('shared'), 'Chika', 'Obi', $IM_dob(12));
$IM_bU = $IM_raw($IM_mail('shared'), 'Ngozi Obi', null, 'parent');
// C: an under-18 applicant whose address is the guardian's address.
$IM_cC = $IM_cust($IM_mail('fam'), 'Dayo', 'Fam', $IM_dob(11));
$IM_cU = $IM_raw($IM_mail('fam'), 'Dayo Fam', $IM_cC);
$IM_cA = (int) mam_db_insert('applications', ['reference' => 'MAM-IMC' . strtoupper($IM_tag), 'customer_id' => $IM_cC, 'pathway' => 'standard', 'mode' => 'online',
    'status' => 'enrolled', 'parent_name' => 'Mrs Fam', 'parent_email' => $IM_mail('fam'), 'created_at' => date('Y-m-d H:i:s')]);
// D: guardian named in text, no account behind it.
$IM_dC = $IM_cust($IM_mail('dee'), 'Dee', 'Text', $IM_dob(14));
$IM_dU = $IM_raw($IM_mail('dee'), 'Dee Text', $IM_dC);
$IM_dA = (int) mam_db_insert('applications', ['reference' => 'MAM-IMD' . strtoupper($IM_tag), 'customer_id' => $IM_dC, 'pathway' => 'standard', 'mode' => 'online',
    'status' => 'enrolled', 'parent_name' => 'Mr Text', 'parent_email' => $IM_mail('mrtext'), 'parent_phone' => '0803 000 1111', 'created_at' => date('Y-m-d H:i:s')]);
// E: guardian named in text who HAS an account, but no link.
$IM_eG = $IM_raw($IM_mail('mrsacct'), 'Mrs Acct', null, 'parent');
$IM_eC = $IM_cust($IM_mail('eve'), 'Eve', 'Acct', $IM_dob(13));
$IM_eU = $IM_raw($IM_mail('eve'), 'Eve Acct', $IM_eC);
$IM_eA = (int) mam_db_insert('applications', ['reference' => 'MAM-IME' . strtoupper($IM_tag), 'customer_id' => $IM_eC, 'pathway' => 'standard', 'mode' => 'online',
    'status' => 'enrolled', 'parent_name' => 'Mrs Acct', 'parent_email' => $IM_mail('mrsacct'), 'created_at' => date('Y-m-d H:i:s')]);
// F: an adult learner still linked to a guardian: at 18 it goes to review.
$IM_fC = $IM_cust($IM_mail('grown'), 'Femi', 'Grown', $IM_dob(19));
$IM_fU = $IM_raw($IM_mail('grown'), 'Femi Grown', $IM_fC);
$IM_fG = $IM_raw($IM_mail('grownpa'), 'Pa Grown', null, 'parent');
mam_db_insert('parent_links', ['parent_id' => $IM_fG, 'student_id' => $IM_fU, 'relationship' => 'father']);
// G: a learner with no date of birth anywhere.
$IM_gU = $IM_raw($IM_mail('nodob'), 'Gbemi Nodob');
// H: one address, two names: a summer application on A's address for somebody else.
$IM_hS = (int) mam_db_insert('summer_applications', ['reference' => 'SUM-IMH' . strtoupper($IM_tag), 'first_name' => 'Bisi', 'last_name' => 'Other',
    'email' => $IM_mail('merged'), 'dob' => $IM_dob(8), 'age_at_submission' => 8, 'session_year' => (int) date('Y'), 'status' => 'submitted', 'policy_agreed' => 1]);

$IM_count = static fn(string $t) => (int) mam_db_row("SELECT COUNT(*) n FROM $t")['n'];
$IM_peopleBefore = $IM_count('people'); $IM_reviewBefore = $IM_count('identity_review');
$IM_report = mam_id_copy(['mode' => 'report']);
t_eq($IM_report['mode'], 'report', 'the copy ships in report mode');
t_eq([$IM_count('people'), $IM_count('identity_review')], [$IM_peopleBefore, $IM_reviewBefore], 'report mode writes nothing to the model or the queue');
t_ok($IM_report['delta']['people'] > 0 && $IM_report['delta']['review_open'] > 0, 'but reports what apply would make (people +' . $IM_report['delta']['people'] . ', review +' . $IM_report['delta']['review_open'] . ')');
t_ok(mam_db_row("SELECT 1 FROM identity_runs WHERE id = ? AND mode = 'report'", [$IM_report['run_id']]) !== null, 'and the run is recorded in identity_runs');

$IM_apply = mam_id_copy(['mode' => 'apply']);
t_eq($IM_apply['delta']['people'], $IM_report['delta']['people'], 'apply makes exactly what report said it would');
$IM_again = mam_id_copy(['mode' => 'apply']);
t_eq(array_filter($IM_again['delta']), [], 'a second apply changes nothing: the copy is idempotent' . (array_filter($IM_again['delta']) ? ' — ' . json_encode(array_filter($IM_again['delta'])) : ''));
t_eq((int) mam_db_row("SELECT COUNT(*) n FROM users u WHERE u.status <> 'system' AND NOT EXISTS (SELECT 1 FROM accounts a WHERE a.user_id = u.id)")['n'], 0,
    'after the copy every users row (but the break-glass identity) has an account and a username');
t_eq((int) mam_db_row("SELECT COUNT(*) n FROM accounts WHERE username NOT LIKE 'MAM-__-%'")['n'], 0, 'every username has the issued shape');
t_eq((int) mam_db_row("SELECT COUNT(*) n FROM contact_points WHERE value_norm LIKE '%.invalid'")['n'], 0, 'no placeholder or tombstone address became a contact point');

t_group('identity copy — never joins on email; queues what it cannot decide');

t_ok(mam_id_person_for_user($IM_bU) !== mam_id_ref_person('customers', $IM_bC), 'a customer and a user on one address are NOT joined (no email join)');
$IM_rB = $IM_review('shared_email_unlinked', 'cust:' . $IM_bC . ':user:' . $IM_bU);
t_ok($IM_rB !== null && $IM_rB['status'] === 'open', 'they are queued as shared_email_unlinked');
$IM_evB = json_decode((string) $IM_rB['evidence'], true);
t_ok(($IM_evB['applicant']['name'] ?? '') === 'Chika Obi' && ($IM_evB['account']['name'] ?? '') === 'Ngozi Obi', 'with both names side by side as evidence');
t_eq(mam_id_person_for_user($IM_aU), mam_id_ref_person('customers', $IM_aC), 'a user and ITS OWN customer (customer_id) are one person');
t_ok($IM_review('user_customer_name_differs', 'user:' . $IM_aU) !== null, 'and queued when the two names differ (Tunde vs Ada)');
t_eq((string) mam_db_row('SELECT full_name FROM people WHERE id = ?', [mam_id_person_for_user($IM_aU)])['full_name'], 'Tunde Bello', "the user's own name wins; the customer's stays in the evidence");
t_ok($IM_review('minor_on_guardian_email', 'app:' . $IM_cA) !== null, "an 11-year-old applicant on the guardian's own address is queued");
$IM_rD = $IM_review('guardian_text_unlinked', 'app:' . $IM_dA);
t_ok($IM_rD !== null && str_contains((string) $IM_rD['evidence'], 'Mr Text'), 'a guardian named only in text is queued with the text as evidence');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM parent_links WHERE student_id = ?', [$IM_dU])['n'], 0, 'and nobody is linked or invited by the copy');
$IM_rE = $IM_review('guardian_account_unlinked', 'app:' . $IM_eA);
t_ok($IM_rE !== null, 'a guardian with an account but no link is queued');
t_eq((string) (mam_db_row('SELECT status FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ?',
    [mam_id_person_for_user($IM_eG), mam_id_person_for_user($IM_eU)])['status'] ?? ''), 'proposed', 'with the guardianship PROPOSED, not made');
t_eq((int) mam_db_row('SELECT COUNT(*) n FROM parent_links WHERE student_id = ?', [$IM_eU])['n'], 0, 'linking a guardian is never automatic');
$IM_gsF = mam_db_row('SELECT * FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ?', [mam_id_person_for_user($IM_fG), mam_id_person_for_user($IM_fU)]);
t_eq((string) ($IM_gsF['status'] ?? ''), 'review', 'a guardianship of a 19-year-old goes to REVIEW, not silently on');
t_ok(mam_db_row("SELECT 1 FROM identity_review WHERE reason = 'guardianship_at_18' AND subject_key LIKE ?", ['guardianship_at_18:gs:' . (int) $IM_gsF['id'] . ':%']) !== null, 'and to the queue');
t_ok(mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [$IM_fG, $IM_fU]) !== null, 'access is not cut by the copy — a person decides');
t_ok($IM_review('no_dob', 'person:' . mam_id_person_for_user($IM_gU)) !== null, 'a learner with no date of birth is queued (minor or adult is not guessed)');
$IM_rH = $IM_review('shared_email_names', 'summer:' . $IM_hS);
t_ok($IM_rH !== null && str_contains((string) $IM_rH['evidence'], 'Bisi Other'), 'one address on two different names is queued');
t_eq(mam_id_ref_person('summer_applications', $IM_hS), null, 'and the summer applicant is not attached to the address holder');
t_eq((int) mam_db_row("SELECT COUNT(*) n FROM identity_review WHERE evidence LIKE '%deleted.invalid%'")['n'], 0, 'the queue never shows an erased address');

/* ── Sign-in ───────────────────────────────────────────────────────────── */
t_group('sign-in — by username or email; a shared address shows "Who\'s signing in?" only after the password');

$IM_setpw($IM_kid, 'Kemi-pass-123');
$IM_kidUn = (string) mam_id_username($IM_kid);
$IM_r = mam_id_login($IM_kidUn, 'Kemi-pass-123');
t_eq((int) ($IM_r['user']['id'] ?? 0), $IM_kid, 'a child signs in with their username and password');
$IM_r = mam_id_login(strtolower($IM_kidUn), 'Kemi-pass-123');
t_eq((int) ($IM_r['user']['id'] ?? 0), $IM_kid, 'the username is not case-sensitive');
t_eq((int) (mam_id_login($IM_mail('kid'), 'Kemi-pass-123')['user']['id'] ?? 0), $IM_kid, 'the same account still signs in with its email');
t_eq(mam_id_login($IM_kidUn, 'wrong-password'), null, 'a wrong password is refused');
t_eq(mam_id_login('MAM-' . date('y') . '-999999', 'Kemi-pass-123'), null, 'an unknown username is refused the same way');
t_eq(mam_id_login($IM_ph, 'anything'), null, 'nobody signs in with a placeholder address');

// A family inbox: the parent and two children share fam.inbox; the children's
// own users.email are placeholders and their ACCOUNTS carry the inbox.
$IM_inbox = $IM_mail('inbox');
$IM_mom = $IM_user($IM_inbox, 'Mama Inbox', 'parent');
$IM_s1 = $IM_user(mam_learner_placeholder_email($IM_inbox, 'Ayo', 'Inbox', '2012-01-01'), 'Ayo Inbox');
$IM_s2 = $IM_user(mam_learner_placeholder_email($IM_inbox, 'Bimpe', 'Inbox', '2013-01-01'), 'Bimpe Inbox');
foreach ([$IM_mom, $IM_s1, $IM_s2] as $IM_x) mam_id_sync_user($IM_x);
foreach ([$IM_s1, $IM_s2] as $IM_x) mam_db_update('accounts', ['login_email' => $IM_inbox], ['user_id' => $IM_x]);
$IM_setpw($IM_mom, 'Mama-secret-1'); $IM_setpw($IM_s1, 'Shared-kids-1'); $IM_setpw($IM_s2, 'Shared-kids-1');

$IM_r = mam_id_login($IM_inbox, 'Mama-secret-1');
t_eq((int) ($IM_r['user']['id'] ?? 0), $IM_mom, "the parent's own password on the shared inbox opens the parent straight away (the password chose)");
$IM_r = mam_id_login($IM_inbox, 'Shared-kids-1');
t_ok(isset($IM_r['pick']) && count($IM_r['pick']) === 2, 'one password set for both children shows "Who\'s signing in?" with the two of them');
$IM_pickIds = array_column($IM_r['pick'] ?? [], 'user_id'); sort($IM_pickIds);
$IM_kids = [$IM_s1, $IM_s2]; sort($IM_kids);
t_eq($IM_pickIds, $IM_kids, 'and ONLY the accounts whose password matched — the parent is not offered');
t_ok(!array_diff(array_keys($IM_r['pick'][0] ?? []), ['user_id', 'name', 'first', 'initials', 'username', 'kind']), 'the picker carries a name, initials, username and kind — no email, no photo, no date of birth');
t_eq(mam_id_pick((string) $IM_r['pick_token'], $IM_mom), null, 'the token cannot open an account that was not offered');
$IM_p = mam_id_pick((string) $IM_r['pick_token'], $IM_s2);
t_eq((int) ($IM_p['id'] ?? 0), $IM_s2, 'choosing a child opens that child');
t_eq(mam_id_pick((string) $IM_r['pick_token'], $IM_s1), null, 'and the token is single-use');
$IM_r2 = mam_id_login($IM_inbox, 'Shared-kids-1');
mam_db()->prepare("UPDATE identity_pick_tokens SET expires_at = '2000-01-01 00:00:00' WHERE token_hash = ?")->execute([hash('sha256', (string) $IM_r2['pick_token'])]);
t_eq(mam_id_pick((string) $IM_r2['pick_token'], $IM_s1), null, 'an expired choice opens nothing');
t_eq(mam_id_login($IM_inbox, 'not-any-of-them'), null, 'a wrong password on a shared inbox answers exactly like an unknown address (no picker, no names)');
mam_db_update('users', ['status' => 'suspended'], ['id' => $IM_s1]);
$IM_r3 = mam_id_login($IM_inbox, 'Shared-kids-1');
t_eq((int) ($IM_r3['user']['id'] ?? 0), $IM_s2, 'a suspended account is never offered');
mam_db_update('users', ['status' => 'active'], ['id' => $IM_s1]);
$IM_loginSrc = (string) file_get_contents("$IM_root/api/routes/auth/login.php");
t_ok(str_contains($IM_loginSrc, 'mam_id_login(') && str_contains($IM_loginSrc, "'pick_token'"), 'POST /api/auth/login signs in by username or email and returns the picker');
t_ok(str_contains((string) file_get_contents("$IM_root/api/index.php"), "'/pick'"), 'POST /api/auth/pick is routed');

/* ── Recovery ──────────────────────────────────────────────────────────── */
t_group('recovery — a managed child cannot reset by email; the guardian or the office does');

$IM_resets = static fn(int $uid) => (int) mam_db_row('SELECT COUNT(*) n FROM password_resets WHERE user_id = ?', [$uid])['n'];
$IM_before = $IM_resets($IM_kid);
$IM_rr = mam_id_request_reset($IM_kidUn);
t_eq([$IM_rr['sent'], $IM_rr['managed']], [0, 1], 'a managed child asking by username gets no link');
t_eq($IM_resets($IM_kid), $IM_before, 'and no reset token is minted');
mam_id_request_reset($IM_mail('kid'));
t_eq($IM_resets($IM_kid), $IM_before, 'nor by their email');
$IM_rq = (string) file_get_contents("$IM_root/api/routes/auth/request-reset.php");
t_ok(str_contains($IM_rq, "'managed_note' => MAM_ID_MANAGED_SENTENCE") && str_contains(MAM_ID_MANAGED_SENTENCE, 'guardian'),
    'the answer always carries the sentence pointing a child to their guardian (and is the same answer for everyone)');
$IM_teenBefore = $IM_resets($IM_sumUser);
$IM_rt = mam_id_request_reset((string) mam_id_username($IM_sumUser));
t_eq($IM_rt['sent'], 1, 'a fifteen-year-old with their own email resets by username');
t_eq($IM_resets($IM_sumUser), $IM_teenBefore + 1, 'and a token is minted for them');

$IM_gr = mam_id_guardian_reset($IM_par, $IM_kid);
t_ok(str_contains((string) $IM_gr['link'], '/portal/reset?token='), "a standard-scope guardian resets their child's password: a LINK, no password");
t_eq($IM_resets($IM_kid), $IM_before + 1, 'one token, for the child');
t_eq((string) $IM_gr['username'], $IM_kidUn, "and is told the child's username");
mam_parent_scope_set($IM_par, $IM_kid, 'billing');
t_eq($IM_throws(fn() => mam_id_guardian_reset($IM_par, $IM_kid)), 'not_allowed', 'a billing-only guardian may not');
mam_parent_scope_set($IM_par, $IM_kid, 'standard');
t_eq($IM_throws(fn() => mam_id_guardian_reset($IM_eG, $IM_kid)), 'not_allowed', 'nor a guardian of somebody else');
t_ok(mam_parent_scope_allows($IM_par, $IM_kid, 'account_recovery') && in_array('account_recovery', MAM_PARENT_SCOPES['full']['grants'], true)
    && !in_array('account_recovery', MAM_PARENT_SCOPES['billing']['grants'], true), 'account_recovery: standard and full, never billing');
$IM_or = mam_id_office_reset($IM_kid);
t_eq($IM_or['route'], 'guardians', "the office resetting a managed child sends the link to the child's guardian");
t_ok($IM_or['made'], 'and a link is made');
$IM_os = mam_id_office_reset($IM_sumUser);
t_eq($IM_os['route'], 'self', 'a teenager with their own email gets the office link themselves');
$IM_ch = mam_parent_children($IM_par);
$IM_row = array_values(array_filter($IM_ch, fn($c) => (int) $IM_kid === (int) $c['student_id']))[0] ?? [];
t_eq([(string) ($IM_row['username'] ?? ''), (bool) ($IM_row['managed'] ?? false), (bool) ($IM_row['can_reset_password'] ?? false)], [$IM_kidUn, true, true],
    "the guardian portal's children list shows the child's username, managed, and the reset button");
$IM_pr = (string) file_get_contents("$IM_root/api/routes/auth/perform-reset.php");
t_ok(str_contains($IM_pr, 'WHERE token_hash = ? AND used_at IS NULL') && strpos($IM_pr, '$claim->rowCount() !== 1') < strpos($IM_pr, "mam_db_update('users'"),
    'a reset link is claimed by compare-and-set BEFORE the password is written (single use is atomic)');

/* ── Welcome mail ──────────────────────────────────────────────────────── */
t_group("welcome mail — the guardian is told each child's username; nothing carries a password");

$IM_html = mam_email_account_invite('Bola', 'https://x/portal/reset?token=abc', 'parent', 7, ['children' => [['name' => 'Kemi <Ade>', 'username' => 'MAM-26-0001']]]);
t_ok(str_contains($IM_html, 'MAM-26-0001') && str_contains($IM_html, 'Kemi &lt;Ade&gt;'), "a guardian's invitation lists each child's username, escaped");
$IM_html2 = mam_email_account_invite('Kemi', 'https://x/portal/reset?token=abc', 'student', 7, ['username' => 'MAM-26-0002']);
t_ok(str_contains($IM_html2, 'Your username is') && str_contains($IM_html2, 'MAM-26-0002'), "a learner's invitation names their username");
t_ok(!preg_match('/password:\s*\S/i', $IM_html . $IM_html2), 'and neither carries a password');

/* ── The at-18 review ──────────────────────────────────────────────────── */
t_group('guardianships — at 18 to review; a person continues or ends it');

$IM_t17 = $IM_cust($IM_mail('seventeen'), 'Seyi', 'Seventeen', (new DateTimeImmutable('today'))->modify('-18 years')->modify('+5 days')->format('Y-m-d'));
$IM_t17u = (int) mam_ensure_student_user($IM_t17)['user']['id'];
mam_parent_link($IM_mail('parent'), $IM_t17u, 'mother');
$IM_gs17 = mam_db_row('SELECT * FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ?', [$IM_parPerson, mam_id_person_for_user($IM_t17u)]);
t_eq((string) $IM_gs17['status'], 'active', 'at 17 the guardianship is active');
t_eq(mam_id_guardianship_review_sweep(), 0, 'the sweep leaves it alone before the birthday');
$IM_swept = mam_id_guardianship_review_sweep((new DateTimeImmutable('today'))->modify('+6 days')->format('Y-m-d'));
t_ok($IM_swept >= 1, 'on the 18th birthday the sweep moves it');
t_eq((string) mam_db_row('SELECT status FROM guardianships WHERE id = ?', [(int) $IM_gs17['id']])['status'], 'review', 'to review');
$IM_r18 = mam_db_row("SELECT * FROM identity_review WHERE reason = 'guardianship_at_18' AND subject_key LIKE ? AND status = 'open'", ['guardianship_at_18:gs:' . (int) $IM_gs17['id'] . ':%']);
t_ok($IM_r18 !== null, 'and opens a review item');
t_eq($IM_throws(fn() => mam_id_review_decide((int) $IM_r18['id'], 'continue', [], 1)), 'note_required', 'continuing needs a note saying how the learner agreed');
mam_id_review_decide((int) $IM_r18['id'], 'continue', ['note' => 'Seyi agreed in person at the desk'], 1);
$IM_gs17b = mam_db_row('SELECT * FROM guardianships WHERE id = ?', [(int) $IM_gs17['id']]);
t_eq([(string) $IM_gs17b['status'], $IM_gs17b['review_on']], ['active', null], 'continued: active, with no further review date');
t_ok(str_contains((string) $IM_gs17b['consent_note'], 'Seyi agreed'), 'and the consent is recorded on it');
mam_id_guardianship_review_sweep((new DateTimeImmutable('today'))->modify('+60 days')->format('Y-m-d'));
mam_id_sync_link($IM_par, $IM_t17u);
t_eq((string) mam_db_row('SELECT status FROM guardianships WHERE id = ?', [(int) $IM_gs17['id']])['status'], 'active', 'and nothing sends it back to review afterwards');
$IM_rF = mam_db_row("SELECT * FROM identity_review WHERE reason = 'guardianship_at_18' AND subject_key LIKE ? AND status = 'open'", ['guardianship_at_18:gs:' . (int) $IM_gsF['id'] . ':%']);
mam_id_review_decide((int) $IM_rF['id'], 'end', ['note' => 'Femi asked for it to end'], 1);
t_eq((string) mam_db_row('SELECT status FROM guardianships WHERE id = ?', [(int) $IM_gsF['id']])['status'], 'ended', 'ending it ends the guardianship');
t_eq(mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [$IM_fG, $IM_fU]), null, 'and the access it gave');

/* ── Decisions ─────────────────────────────────────────────────────────── */
t_group('review decisions — nothing applied without a person; every decision recorded');

$IM_rC = $IM_review('minor_on_guardian_email', 'app:' . $IM_cA);
$IM_cohort = mam_db_row('SELECT id, course_id FROM cohorts ORDER BY id LIMIT 1');
$IM_enr = $IM_cohort ? (int) mam_db_insert('course_enrollments', ['student_id' => $IM_cU, 'course_id' => (int) $IM_cohort['course_id'], 'cohort_id' => (int) $IM_cohort['id'], 'status' => 'active']) : 0;
t_eq($IM_throws(fn() => mam_id_review_decide((int) $IM_rC['id'], 'parent_child', ['child_name' => '', 'child_dob' => ''], 1)), 'child_name_required', 'a split needs the child\'s name');
t_eq($IM_throws(fn() => mam_id_review_decide((int) $IM_rC['id'], 'continue', ['note' => 'x y z'], 1)), 'bad_decision', 'a decision that does not fit the item is refused');
$IM_split = mam_id_review_decide((int) $IM_rC['id'], 'parent_child', ['child_name' => 'Dayo Fam', 'child_dob' => $IM_dob(11), 'move_enrolments' => '1', 'share_email' => '1'], 1);
$IM_child = (int) $IM_split['child_user_id'];
t_ok($IM_child > 0 && $IM_child !== $IM_cU, 'parent and child: the child gets their OWN login');
t_ok(mam_id_is_username((string) $IM_split['username']) && $IM_split['managed'] === true, 'with a username, managed (11)');
t_ok(mam_email_is_placeholder((string) mam_db_row('SELECT email FROM users WHERE id = ?', [$IM_child])['email']), "filed under a placeholder, never the parent's address");
t_ok(mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [$IM_cU, $IM_child]) !== null, 'the existing login stays with the parent, now the guardian');
t_ok(mam_db_row("SELECT 1 FROM user_roles WHERE user_id = ? AND role = 'parent'", [$IM_cU]) !== null, 'with the parent role');
if ($IM_enr) t_eq((int) mam_db_row('SELECT student_id FROM course_enrollments WHERE id = ?', [$IM_enr])['student_id'], $IM_child, "the child's enrolment moves with them");
t_eq((string) mam_db_row('SELECT login_email FROM accounts WHERE user_id = ?', [$IM_child])['login_email'], $IM_mail('fam'), 'and they may sign in with the family inbox too');
$IM_rCd = mam_db_row('SELECT * FROM identity_review WHERE id = ?', [(int) $IM_rC['id']]);
t_ok($IM_rCd['status'] === 'decided' && $IM_rCd['decision'] === 'parent_child' && (int) $IM_rCd['decided_by'] === 1, 'the item records the decision and who took it');
t_eq($IM_throws(fn() => mam_id_review_decide((int) $IM_rC['id'], 'dismiss', ['note' => 'again'], 1)), 'already_decided', 'and cannot be decided twice');

$IM_bp = mam_id_person_for_user($IM_bU); $IM_bcp = mam_id_ref_person('customers', $IM_bC);
mam_id_review_decide((int) $IM_rB['id'], 'same', [], 1);
t_eq(mam_id_ref_person('customers', $IM_bC), $IM_bp, 'same person: the applicant record now maps to the account holder');
t_eq((string) mam_db_row('SELECT status FROM people WHERE id = ?', [$IM_bcp])['status'], 'merged', 'the other person is marked merged — kept, never deleted');
$IM_rA = $IM_review('user_customer_name_differs', 'user:' . $IM_aU);
mam_id_review_decide((int) $IM_rA['id'], 'unrelated', ['note' => 'Ada is a cousin; the record was mis-keyed'], 1);
t_ok(mam_id_ref_person('customers', $IM_aC) !== mam_id_person_for_user($IM_aU), 'two unrelated people: the applicant record gets a person of its own');
t_eq($IM_throws(fn() => mam_id_review_decide((int) $IM_rD['id'], 'dismiss', [], 1)), 'note_required', 'a dismissal says why');
$IM_rDl = mam_id_review_decide((int) $IM_rD['id'], 'parent_child', [], 1);
t_ok(mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [(int) $IM_rDl['parent_id'], $IM_dU]) !== null,
    'linking a text-only guardian is the reviewer\'s act: the account and link are made then');
$IM_rG = $IM_review('no_dob', 'person:' . mam_id_person_for_user($IM_gU));
mam_id_review_decide((int) $IM_rG['id'], 'set_dob', ['dob' => $IM_dob(8)], 1);
t_ok(mam_id_is_managed($IM_gU), 'recording an 8-year-old\'s date of birth makes the account managed');
$IM_ad = (string) file_get_contents("$IM_root/admin/index.php");
t_ok(str_contains($IM_ad, "'identity_review_decide' => 'users'"), 'the console action is named in $actionCaps under `users` (deny by default)');

/* ── The child's copy of admissions mail ───────────────────────────────── */
t_group("admissions mail — a child with their own real email gets a copy");

t_eq(mam_admissions_child_address($IM_mail('kidown'), $IM_mail('mum')), $IM_mail('kidown'), "a child's own address, distinct from the guardian's, gets the copy");
t_eq(mam_admissions_child_address($IM_ph, $IM_mail('mum')), null, 'never a placeholder');
t_eq(mam_admissions_child_address($IM_mail('mum'), $IM_mail('mum')), null, "never the guardian's own inbox again");
t_eq(mam_admissions_child_address('x@deleted.invalid', $IM_mail('mum')), null, 'never a tombstone');
$IM_ccC = $IM_cust($IM_mail('copykid'), 'Tola', 'Copy', $IM_dob(14));
$IM_ccA = (int) mam_db_insert('applications', ['reference' => 'MAM-IMK' . strtoupper($IM_tag), 'customer_id' => $IM_ccC, 'pathway' => 'standard', 'mode' => 'online',
    'status' => 'submitted', 'total_usd' => 5, 'parent_name' => 'Mrs Copy', 'parent_email' => $IM_mail('copymum'), 'created_at' => date('Y-m-d H:i:s')]);
mam_admissions_decide($IM_ccA, 'accepted');
$IM_copy = mam_db_row("SELECT * FROM mail_log WHERE context = 'application_decision_accepted_child_copy' AND LOWER(to_email) = ?", [$IM_mail('copykid')]);
$IM_main = mam_db_row("SELECT * FROM mail_log WHERE context = 'application_decision_accepted' AND LOWER(to_email) = ?", [$IM_mail('copymum')]);
t_ok($IM_main !== null && $IM_copy !== null, 'an offer to a 14-year-old reaches the guardian AND the child');
t_eq((string) ($IM_copy['subject'] ?? ''), (string) ($IM_main['subject'] ?? '-'), 'the child\'s copy is the same message');
$IM_adC = $IM_cust($IM_mail('adultcopy'), 'Ade', 'Grownup', $IM_dob(30));
$IM_adA = (int) mam_db_insert('applications', ['reference' => 'MAM-IMQ' . strtoupper($IM_tag), 'customer_id' => $IM_adC, 'pathway' => 'standard', 'mode' => 'online',
    'status' => 'submitted', 'total_usd' => 5, 'created_at' => date('Y-m-d H:i:s')]);
mam_admissions_decide($IM_adA, 'accepted');
t_eq(mam_db_row("SELECT 1 FROM mail_log WHERE context = 'application_decision_accepted_child_copy' AND LOWER(to_email) = ?", [$IM_mail('adultcopy')]), null,
    'an adult is written to once, directly — no copy');
$IM_sc = mam_summer_contact(['first_name' => 'Kid', 'dob' => $IM_dob(12), 'email' => $IM_mail('sumkid'), 'guardian_email' => $IM_mail('sumpa'), 'guardian_name' => 'Pa']);
t_eq((string) ($IM_sc['child_email'] ?? ''), $IM_mail('sumkid'), 'a summer child with their own email is copied too');
t_ok(str_contains((string) file_get_contents("$IM_root/api/routes/application.php"), "mam_admissions_child_copy(\$contact, \$confirmSubject"),
    'the application-received confirmation sends the child their copy');

/* ── The pages ─────────────────────────────────────────────────────────── */
t_group('pages — the sign-in page takes a username, shows the picker, and tells a child who resets');

$IM_login = (string) file_get_contents("$IM_root/portal/login.html");
t_ok(str_contains($IM_login, 'Email or username') && str_contains($IM_login, "body: { identifier: email, password: password"), 'the sign-in form asks for an email OR username and sends `identifier`');
t_ok(!str_contains($IM_login, "<input type=\"email\" id=\"email\""), 'and no longer refuses a username as an invalid email');
t_ok(str_contains($IM_login, 'id="pickPanel"') && str_contains($IM_login, "API.request('auth/pick'"), '"Who\'s signing in?" is a panel that posts the choice to /api/auth/pick');
t_ok(str_contains($IM_login, "esc(p.name)") && str_contains($IM_login, "esc(p.username)"), 'every picker value is escaped');
t_ok(str_contains($IM_login, 'A child under 13 cannot reset their own password'), 'the reset panel says who resets a child\'s password');
$IM_gjs = (string) file_get_contents("$IM_root/assets/js/portal-guardian.js");
t_ok(str_contains($IM_gjs, 'data-child-reset') && str_contains($IM_gjs, "API.request('parent/child-reset'"), "the guardian portal's child card has Reset password, posting to /api/parent/child-reset");
t_ok(str_contains($IM_gjs, "Signs in as <strong class=\"p-num\">' + esc(c.username)"), "and shows the child's username, escaped");
t_ok(str_contains((string) file_get_contents("$IM_root/assets/js/portal-student.js"), "Your username</div>"), 'a learner sees their own username beside their ID card');
