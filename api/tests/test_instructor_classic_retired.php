<?php
/**
 * The instructor classic dashboard is RETIRED (2026-11-30).
 *
 * `portal/instructor/classic.html` was the ~2,100-line legacy dashboard that
 * kept serving the thirteen tabs the redesigned portal had not rebuilt. Every
 * capability it carried now has a screen in the instructor portal v2, inside
 * the five destinations, and the page only forwards. This file holds that to
 * the code, the same way `test_student_classic_retired.php` does for the
 * student side:
 *
 *   1. THE NEW SCREENS — what each provider reads, who it refuses (every access
 *      check asks teaching.php), and the refusals it keeps at the layer the
 *      markup reads from: marks a teacher gave and an outcome, never a
 *      composite; analytics formative and ordered by name; a cover sees only
 *      their session.
 *   2. INVENTORY — every API call the classic page made is used by v2 or is a
 *      deliberate drop named in the build notes. Nothing dropped silently.
 *   3. REDIRECT — every classic `#tab` maps onto a screen v2 renders, through
 *      ONE map, and the classic page forwards rather than keeping a copy.
 *   4. NO LINKS — nothing in the product still points at the retired page.
 *
 * Inventory: docs/design/2026-08-portal-redesign/BUILD-NOTES-instructor-classic-retirement.md
 */
declare(strict_types=1);

$IC_root = dirname(__DIR__, 2);
$IC_js   = (string) file_get_contents($IC_root . '/assets/js/portal-instructor.js');
$IC_html = (string) file_get_contents($IC_root . '/portal/instructor/index.html');
$IC_lib  = (string) file_get_contents(MAM_API_ROOT . '/modules/portals/lib/instructor-portal.php');
$IC_doc  = (string) @file_get_contents($IC_root . '/docs/design/2026-08-portal-redesign/BUILD-NOTES-instructor-classic-retirement.md');
$IC_page = (string) file_get_contents($IC_root . '/portal/instructor/classic.html');
$IC_route = (string) file_get_contents(MAM_API_ROOT . '/routes/instructor/portal.php');

/* ── Fixtures ───────────────────────────────────────────────────────────────
   L leads class A (two students); O leads class B (one student); C covers ONE
   session of B and nothing else; X teaches nothing here; T assists A. */
mam_setting_set('safeguarding_gate_mode', 'warn');
$IC_mk = fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "ic_$tag@test.local", 'password_hash' => 'x',
    'role' => $role, 'name' => 'IC ' . strtoupper($tag), 'status' => 'active']);
$IC_L = $IC_mk('lead', 'instructor'); $IC_O = $IC_mk('other', 'instructor'); $IC_C = $IC_mk('cover', 'instructor');
$IC_X = $IC_mk('stranger', 'instructor'); $IC_T = $IC_mk('assist', 'instructor');
$IC_s1 = $IC_mk('s1', 'student'); $IC_s2 = $IC_mk('s2', 'student'); $IC_s3 = $IC_mk('s3', 'student');
mam_db_update('users', ['name' => 'Ada Okafor'], ['id' => $IC_s1]);
mam_db_update('users', ['name' => 'Bisi Ade'], ['id' => $IC_s2]);
$IC_course = (int) mam_db_row("SELECT id FROM courses WHERE code = 'piano'")['id'];
$IC_A = (int) mam_lms_create_cohort(['title' => 'IC Strings A', 'instructor_id' => $IC_L, 'course_id' => $IC_course]);
$IC_B = (int) mam_lms_create_cohort(['title' => 'IC Brass B', 'instructor_id' => $IC_O, 'course_id' => $IC_course]);
mam_db_update('cohorts', ['mode' => 'online', 'status' => 'active', 'capacity' => 12], ['id' => $IC_A]);
mam_cohort_staff_add($IC_A, $IC_T, 'assistant', null, null, null, null);
$IC_e1 = (int) mam_db_insert('course_enrollments', ['student_id' => $IC_s1, 'course_id' => $IC_course, 'cohort_id' => $IC_A, 'status' => 'active']);
$IC_e2 = (int) mam_db_insert('course_enrollments', ['student_id' => $IC_s2, 'course_id' => $IC_course, 'cohort_id' => $IC_A, 'status' => 'active']);
$IC_e3 = (int) mam_db_insert('course_enrollments', ['student_id' => $IC_s3, 'course_id' => $IC_course, 'cohort_id' => $IC_B, 'status' => 'active']);
$IC_day = date('Y-m-d', strtotime(mam_session_today() . ' +3 days'));
$IC_bCovered = (int) mam_lms_create_session($IC_B, ['title' => 'IC Brass covered', 'scheduled_at' => $IC_day . ' 16:00:00']);
$IC_bOther   = (int) mam_lms_create_session($IC_B, ['title' => 'IC Brass not covered', 'scheduled_at' => date('Y-m-d', strtotime($IC_day . ' +7 days')) . ' 16:00:00']);
mam_cohort_staff_add($IC_B, $IC_C, 'cover', $IC_bCovered, null, null, null);

/* ── 1 · The new screens ───────────────────────────────────────────────── */

t_group('classic retired — the rebuilt screens dispatch');

foreach (['classes', 'cohort', 'session', 'assignments', 'handins', 'gradebook', 'grades', 'analytics', 'notices', 'account', 'record'] as $IC_s) {
    t_ok(in_array($IC_s, MAM_IPORTAL_SCREENS, true), "'$IC_s' is a screen the server serves");
    t_ok(function_exists('mam_iportal_' . $IC_s), "…with its one read provider, mam_iportal_$IC_s()");
    t_ok((bool) preg_match("/case '" . $IC_s . "':/", $IC_route), '…and the route dispatches it rather than falling through to home');
    t_ok(isset(MAM_IPORTAL_HOME_OF[$IC_s]) && in_array(MAM_IPORTAL_HOME_OF[$IC_s], MAM_IPORTAL_TABS, true),
        '…and it lives inside one of the five destinations');
}

t_group('classic retired — Classes: the classes taught, and a cover sees only their session');

$IC_cl = mam_iportal_classes($IC_L);
t_eq(array_column($IC_cl['cohorts'], 'title'), ['IC Strings A'], 'the lead sees the class they lead');
t_eq($IC_cl['cohorts'][0]['role'], 'lead', '…as its lead');
t_eq($IC_cl['cohorts'][0]['mode_label'], 'Online', '…and its mode, which its sessions inherit');
t_eq((int) $IC_cl['students'], 2, 'the teaching line counts students DISTINCT');
t_eq(array_column(mam_iportal_classes($IC_T)['cohorts'], 'role'), ['assistant'], 'an assistant sees the class too');
$IC_cc = mam_iportal_classes($IC_C);
t_eq($IC_cc['cohorts'], [], 'a session cover is NOT shown the class');
t_eq(array_map('intval', array_column($IC_cc['covers'], 'id')), [$IC_bCovered], '…only the session they cover, not the class\'s other sessions');
t_eq(mam_iportal_cohort($IC_C, $IC_B), [], 'and the class timetable is refused to them');
t_eq(mam_iportal_cohort($IC_X, $IC_A), [], 'a teacher of nothing here is refused the class');
t_eq(mam_iportal_classes($IC_X)['cohorts'], [], '…and lists nothing');

$IC_cs = mam_iportal_session($IC_C, $IC_bCovered);
t_ok($IC_cs !== [], 'the cover opens the session they cover');
t_eq($IC_cs['role'], 'cover', '…as its cover');
t_eq($IC_cs['can']['manage'], false, '…and are not offered moving, cancelling or reminding for the class');
t_eq($IC_cs['can']['register'], true, '…but are offered the register');
t_eq(mam_iportal_session($IC_C, $IC_bOther), [], 'a session they do not cover is refused');
t_ok(mam_iportal_register($IC_C, $IC_bCovered) !== [], 'the cover may take THAT register (it read the class\'s column and refused them)');
t_eq(count(mam_iportal_register($IC_C, $IC_bCovered)['roster']), 1, '…with the class\'s roster');
t_eq(mam_iportal_register($IC_C, $IC_bOther), [], '…and no other register of that class');
t_ok(mam_teaches_class($IC_L, $IC_A) && mam_teaches_class($IC_T, $IC_A) && !mam_teaches_class($IC_C, $IC_B),
    'mam_teaches_class(): lead and assistant teach the class; a session cover does not');
t_eq(mam_teaching_role($IC_C, $IC_B, (int) mam_session_ts($IC_day . ' 12:00:00')), 'session',
    'even on the day, a session cover\'s role is "session", not the class');
$IC_sesRoute = (string) file_get_contents(MAM_API_ROOT . '/routes/instructor/sessions.php');
t_ok(strpos($IC_sesRoute, 'mam_teaches_class($me, $cohortId)') !== false,
    'instructor/sessions enforces the same rule: the class\'s timetable is its teachers\', not a session cover\'s');
foreach (['session-attendance.php', 'session-checkin-all.php', 'session-attendance-qr.php'] as $IC_f) {
    t_ok(strpos((string) file_get_contents(MAM_API_ROOT . '/routes/instructor/' . $IC_f), 'mam_teaches_session(') !== false,
        "instructor/$IC_f asks teaching.php about the SESSION, so a cover can take the register and show its QR");
}

t_group('classic retired — one class: sessions, one or a series, from the shared builder');

$IC_one = (int) mam_lms_create_session($IC_A, ['title' => 'IC one', 'scheduled_at' => $IC_day . ' 10:00:00']);
t_eq((string) mam_db_row('SELECT mode FROM class_sessions WHERE id = ?', [$IC_one])['mode'], 'online',
    'a session made with no mode takes the class\'s (the form never asks again)');
$IC_co = mam_iportal_cohort($IC_L, $IC_A);
t_ok(in_array($IC_one, array_map('intval', array_column($IC_co['upcoming'], 'id')), true), 'the class screen lists it');
t_ok(stripos($IC_co['mode_rule'], 'online') !== false, '…and says sessions take the class\'s mode');
t_eq(mam_iportal_cohort($IC_T, $IC_A) !== [], true, 'an assistant opens the class');
$IC_dow = (int) date('w', strtotime($IC_day));
['plan' => $IC_plan] = mam_lms_bulk_sessions_plan($IC_A, ['start_date' => $IC_day, 'end_date' => date('Y-m-d', strtotime($IC_day . ' +13 days')),
    'day_of_week' => [$IC_dow], 'time_of_day' => '10:00', 'duration_min' => 60]);
t_eq(array_column($IC_plan, 'status')[0] ?? null, 'exists', 'a series preview says the class already meets on the first date');
t_eq(count($IC_plan), 2, '…and plans one slot a week over two weeks');
$IC_libSrc = (string) file_get_contents(MAM_API_ROOT . '/modules/academics/lib/lms.php');
t_ok((bool) preg_match('/function mam_lms_bulk_sessions_plan\(.*?mam_sched_slots\(/s', $IC_libSrc),
    'the preview comes from the ONE slot builder, mam_sched_slots()');
t_ok((bool) preg_match('/function mam_lms_bulk_create_sessions\(.*?mam_lms_bulk_sessions_plan\(/s', $IC_libSrc),
    '…and so does the create, so "check the dates" and "create them" cannot disagree');
t_ok(strpos($IC_sesRoute, 'mam_lms_bulk_sessions_plan(') !== false, 'the route\'s preview asks the same planner');

t_group('classic retired — Assignments: set to a class or one student, see who handed in');

$IC_a1 = (int) mam_db_insert('assignments', ['student_id' => $IC_s1, 'author_id' => $IC_L, 'cohort_id' => $IC_A, 'title' => 'IC scales', 'due_on' => $IC_day, 'created_at' => '2026-11-20 10:00:05']);
$IC_a2 = (int) mam_db_insert('assignments', ['student_id' => $IC_s2, 'author_id' => $IC_L, 'cohort_id' => $IC_A, 'title' => 'IC scales', 'due_on' => $IC_day, 'created_at' => '2026-11-20 10:00:06']);
$IC_a3 = (int) mam_db_insert('assignments', ['student_id' => $IC_s1, 'author_id' => $IC_L, 'cohort_id' => $IC_A, 'title' => 'IC solo piece', 'created_at' => '2026-11-21 09:00:00']);
$IC_sets = mam_iportal_assignments($IC_L)['sets'];
$IC_byT = []; foreach ($IC_sets as $IC_x) $IC_byT[$IC_x['title']] = $IC_x;
t_eq((int) $IC_byT['IC scales']['count'], 2, 'one press to a class is ONE set, not a row per child');
t_ok(str_contains($IC_byT['IC scales']['for'], 'IC Strings A'), '…described by its class');
t_eq($IC_byT['IC solo piece']['for'], 'Ada Okafor', 'work set to one student is described by them');
t_eq($IC_byT['IC scales']['can_remove'], true, 'a set nobody has handed in may be removed by its author');
$IC_sub = (int) mam_lms_submit($IC_a1, $IC_s1, 'https://example.org/take.mp3', ['artifact_kind' => 'audio']);
$IC_set = null; foreach (mam_iportal_assignments($IC_L)['sets'] as $IC_x) if ($IC_x['title'] === 'IC scales') $IC_set = $IC_x;
t_eq($IC_set['handed_in'], 1, 'a hand-in is counted on the set');
t_eq($IC_set['can_remove'], false, '…and the set is no longer offered for removal (the route would refuse it)');
t_eq(array_column(mam_iportal_assignments($IC_L)['targets']['cohorts'], 'title'), ['IC Strings A'], 'it can be set to the classes they teach');
t_eq(array_column(mam_iportal_assignments($IC_L)['targets']['students'], 'name'), ['Ada Okafor', 'Bisi Ade'], '…or to one student they teach');
$IC_h = mam_iportal_handins($IC_L, $IC_set['key']);
$IC_hs = []; foreach ($IC_h['set']['rows'] as $IC_r) $IC_hs[$IC_r['student_name']] = $IC_r['state'];
t_eq($IC_hs, ['Ada Okafor' => 'to_mark', 'Bisi Ade' => 'waiting'], 'who has handed in, and who has not');
t_ok(!preg_match('/rubric|total_score|raw_score/i', json_encode($IC_h)), 'the hand-ins payload carries no rubric marks or composite');
t_eq(mam_iportal_handins($IC_X, $IC_set['key']), [], 'a teacher of nothing here cannot open the set');
t_eq(mam_iportal_handins($IC_L, 'not-a-key'), [], 'a malformed key opens nothing');
t_ok(mam_iportal_may_mark($IC_L, $IC_sub), 'its author may mark it');
t_ok(mam_iportal_may_mark($IC_T, $IC_sub), 'so may the class\'s assistant (it is on their queue) — they were refused the save');
t_ok(!mam_iportal_may_mark($IC_X, $IC_sub), 'a teacher of nothing here may not');
foreach (['feedback.php', 'markers.php', 'feedback-draft.php', 'marking-sheet.php'] as $IC_f) {
    t_ok(strpos((string) file_get_contents(MAM_API_ROOT . '/routes/instructor/' . $IC_f), 'mam_iportal_may_mark(') !== false,
        "instructor/$IC_f asks the ONE marking rule");
}
t_ok(str_contains($IC_js, 'data-sheet-mark="') && str_contains($IC_js, "renderGrade("),
    'a hand-in is marked on the existing audio-only marking sheet, not a form of its own');

t_group('classic retired — Gradebook: the marks they gave, and an outcome — never a composite');

mam_lms_record_assessment($IC_e1, (string) mam_db_row('SELECT code FROM assessment_types WHERE active = 1 ORDER BY sort_order LIMIT 1')['code'], $IC_L, 14, 20, 2, 'steady');
mam_lms_record_assessment($IC_e1, (string) mam_db_row('SELECT code FROM assessment_types WHERE active = 1 ORDER BY sort_order LIMIT 1')['code'], $IC_T, 9, 10, 3, null);
$IC_gb = mam_iportal_gradebook($IC_L);
$IC_gbj = json_encode($IC_gb);
foreach (['total_score', '"grade"', 'raw_score', 'avg'] as $IC_bad) {
    t_ok(stripos($IC_gbj, $IC_bad) === false, "the gradebook payload carries no '$IC_bad'");
}
t_ok(in_array('IC Strings A', array_column($IC_gb['groups'], 'cohort_title'), true), 'grouped by class');
$IC_gr = mam_iportal_grades($IC_L, $IC_e1);
t_eq(count($IC_gr['marks']), 1, 'one enrolment shows only the marks THIS teacher gave');
t_eq($IC_gr['marks'][0]['score'], 14.0, '…as the mark itself');
t_eq(count(mam_iportal_grades($IC_T, $IC_e1)['marks']), 1, 'the assistant sees theirs');
t_eq(mam_iportal_grades($IC_X, $IC_e1), [], 'a teacher of nothing here is refused');
t_ok(!preg_match('/total_score|"grade"|raw_score/', json_encode($IC_gr)), 'no composite on one enrolment either');
t_ok(mam_teaches_enrolment($IC_L, $IC_e1) && !mam_teaches_enrolment($IC_X, $IC_e1),
    'mam_teaches_enrolment(): the class\'s lead may mark an enrolment that does not name them');
foreach (['assess.php', 'rubrics.php', 'assessments.php'] as $IC_f) {
    t_ok(strpos((string) file_get_contents(MAM_API_ROOT . '/routes/instructor/' . $IC_f), 'mam_teaches_enrolment(') !== false,
        "instructor/$IC_f asks teaching.php (it asked only whether the enrolment named them)");
}

t_group('classic retired — Analytics: formative only, ordered by name, no child labelled');

$IC_an = mam_iportal_analytics($IC_L);
t_eq($IC_an['notice'], MAM_ANALYTICS_INSTRUCTOR_NOTICE, 'the formative-only sentence travels with the figures');
t_ok(str_contains($IC_js, 'd.notice') && str_contains($IC_js, 'function renderAnalytics'), '…and the screen prints it');
t_ok(!array_key_exists('at_risk', $IC_an) && !preg_match('/at_risk|Ada Okafor/', json_encode($IC_an)),
    'no child is named or counted "at risk"');
t_ok(count($IC_an['cohorts']) === 1 && array_key_exists('avg_mastery', $IC_an['cohorts'][0]) && $IC_an['cohorts'][0]['avg_mastery'] === null
    && $IC_an['cohorts'][0]['comparable'] === false, 'below MAM_ANALYTICS_MIN_ROSTER the average is withheld');
t_ok((bool) preg_match('/function mam_iportal_analytics\(.*?usort\(\$cohorts, static fn \(\$a, \$b\) => strnatcasecmp\(\(string\) \$a\[\'title\'\]/s', $IC_lib),
    'ordered by the class\'s NAME, never by a figure');
t_ok(str_contains((string) file_get_contents(MAM_API_ROOT . '/modules/admin/lib/analytics2.php'), 'ORDER BY u.name'),
    'and the comparison table it shares a notice with is still ORDER BY u.name');

t_group('classic retired — Notices: posted to a class, screened first');

$IC_threw = null;
try { mam_lms_announce($IC_A, $IC_L, 'Lesson', 'Call me on 0803 123 4567 tonight'); } catch (InvalidArgumentException $e) { $IC_threw = $e->getMessage(); }
t_ok($IC_threw !== null && str_starts_with($IC_threw, 'held:'), 'an announcement with a phone number is refused, with the reason');
$IC_ann = mam_lms_announce($IC_A, $IC_L, 'Recital', 'Bring your music on Friday.');
t_ok($IC_ann > 0, 'an ordinary announcement posts');
$IC_no = mam_iportal_notices($IC_L);
t_ok(in_array('Recital', array_column($IC_no['announcements'], 'title'), true), 'the screen lists it');
t_eq(array_column($IC_no['audiences'], 'title'), ['IC Strings A'], 'the audiences are the classes they teach');
t_eq(mam_iportal_notices($IC_C)['audiences'], [], 'a session cover posts to nobody\'s class');
t_ok(strpos((string) file_get_contents(MAM_API_ROOT . '/routes/instructor/announce.php'), 'mam_lms_announce(') !== false,
    'the route writes through the screened writer');
t_ok(str_contains((string) file_get_contents(MAM_API_ROOT . '/modules/academics/lib/lms.php'), 'mam_space_screen($words)'),
    '…which uses the class spaces\' screen');

t_group('classic retired — Account, one student\'s record, Home');

mam_db_update('users', ['must_change_password' => 1], ['id' => $IC_L]);
$IC_ac = mam_iportal_account($IC_L);
t_eq($IC_ac['me']['temp_password'], true, 'the account knows the password is temporary');
t_ok(!preg_match('/password_hash/', json_encode($IC_ac)), '…and carries no hash');
t_eq(mam_iportal_actions($IC_L)[0]['kind'] ?? null, 'password', 'Home puts "choose your own password" first');
mam_db_update('users', ['must_change_password' => 0], ['id' => $IC_L]);
$IC_rec = mam_iportal_record($IC_L, $IC_s1);
t_eq($IC_rec['summary']['attended_pct'], null, 'a student with no marks has no percentage — not 0%');
t_ok(!preg_match('/email|phone/i', json_encode($IC_rec['student'])), 'contact details are the office\'s, not on the record');
t_eq(mam_iportal_record($IC_X, $IC_s1), [], 'a teacher of nothing here is refused the record');
$IC_held = (int) mam_lms_create_session($IC_A, ['title' => 'IC held', 'scheduled_at' => mam_session_wall(time() - 86400)]);
mam_lms_set_session_status($IC_held, 'held', $IC_L);
$IC_prog = null; foreach (mam_iportal_actions($IC_L) as $IC_x) if ($IC_x['kind'] === 'progress') $IC_prog = $IC_x;
t_ok($IC_prog !== null && (int) $IC_prog['count'] === 2, 'Home lists the progress reports still to write for a held class');
t_eq($IC_prog['screen'] ?? null, 'session', '…opening the session that owes them');
$IC_hs2 = mam_iportal_session($IC_L, $IC_held);
t_eq(count($IC_hs2['reports']['students']), 2, 'the session carries a report form per student');
t_ok(!preg_match('/email/i', json_encode($IC_hs2['reports'])), '…by name only');

/* ── 2 · Inventory: every classic API call is carried or deliberately dropped ── */

t_group('classic retired — every API call the classic dashboard made is accounted for');

/* The complete list of calls the classic page made, captured from the file at
   HEAD before it was replaced (`grep API.request` + the shared kit's session
   list + the two pages it linked). Each is answered by WHERE v2 now does it: a
   string the v2 app sends, a lib function a v2 read provider calls, or a link
   in the v2 markup. */
$IC_carried = [
    'auth/change-password'            => ['js',   "'auth/change-password'"],
    'auth/sessions'                   => ['js',   "'auth/sessions'"],
    'auth/revoke-session'             => ['js',   "'auth/revoke-session'"],
    'auth/revoke-others'              => ['js',   "'auth/revoke-others'"],
    'instructor/analytics'            => ['lib',  'mam_analytics2_instructor_cohorts('],
    'instructor/announce'             => ['js',   "'instructor/announce'"],
    'instructor/assess'               => ['js',   "'instructor/assess'"],
    'instructor/assessments'          => ['lib',  'mam_lms_enrollment_assessments('],
    'instructor/assignment'           => ['js',   "'instructor/assignment'"],
    'instructor/assignment-delete'    => ['js',   "'instructor/assignment-delete'"],
    'instructor/clock'                => ['js',   "'instructor/clock'"],
    'instructor/curriculum'           => ['js',   "'instructor/curriculum'"],
    'instructor/drive-upload'         => ['js',   "'instructor/drive-upload'"],
    'instructor/earnings'             => ['lib',  'mam_wallet_history('],
    'instructor/feedback'             => ['js',   "'instructor/feedback'"],
    'instructor/gradebook'            => ['lib',  'mam_lms_instructor_gradebook('],
    'instructor/lesson-record'        => ['js',   "'instructor/lesson-record'"],
    'instructor/markers'              => ['js',   "'instructor/markers'"],
    'instructor/module'               => ['js',   "'instructor/module'"],
    'instructor/preclass'             => ['js',   "'instructor/preclass'"],
    'instructor/progress-report'      => ['js',   "'instructor/progress-report'"],
    'instructor/resource'             => ['js',   "'instructor/resource'"],
    'instructor/rubrics'              => ['js',   "'instructor/rubrics'"],
    'instructor/session-attendance'   => ['js',   "'instructor/session-attendance'"],
    'instructor/session-attendance-qr'=> ['js',   "'instructor/session-attendance-qr"],
    'instructor/sessions'             => ['js',   "'instructor/sessions'"],
    'instructor/student'              => ['lib',  'function mam_iportal_record('],
    'instructor/submissions'          => ['lib',  'function mam_iportal_handins('],
    'instructor/update-profile'       => ['js',   "'instructor/update-profile'"],
    '/scan'                           => ['html', 'href="/scan"'],
    '/studio'                         => ['html', 'href="/studio"'],
];
/* Deliberate drops. Each has its reason in the build notes, under its name. */
$IC_dropped = [
    'instructor/dashboard'      => 'one request per screen',
    'instructor/feedback-draft' => 'an AI-written comment on a performance',
];
foreach ($IC_carried as $IC_call => [$IC_where, $IC_needle]) {
    $IC_hay = $IC_where === 'js' ? $IC_js : ($IC_where === 'lib' ? $IC_lib : $IC_html);
    t_ok(strpos($IC_hay, $IC_needle) !== false, "classic '$IC_call' is carried by the v2 $IC_where ($IC_needle)");
}
t_ok($IC_doc !== '', 'the inventory is written down');
foreach ($IC_dropped as $IC_call => $IC_why) {
    t_ok(strpos($IC_doc, $IC_call) !== false && stripos($IC_doc, $IC_why) !== false,
        "classic '$IC_call' is DROPPED on purpose, and the build notes say why ($IC_why)");
    t_ok(strpos($IC_js, "'" . $IC_call . "'") === false, "…and the v2 app does not call it");
}
t_eq(array_values(array_intersect(array_keys($IC_carried), array_keys($IC_dropped))), [], 'no call is both carried and dropped');
foreach (['week grid', 'Google Calendar', 'roster CSV', 'pin', 'at-risk', 'Accept selected', 'grade letter', 'notification bell', 'command palette'] as $IC_d) {
    t_ok(stripos($IC_doc, $IC_d) !== false, "the classic '$IC_d' is accounted for in the build notes");
}

/* ── 3 · The redirect map ──────────────────────────────────────────────────── */

t_group('classic retired — old #tab links land on the screen that carries them');

$IC_tabs = ['overview', 'classes', 'sessions', 'preclass', 'students', 'assignments', 'gradebook',
            'analytics', 'attendance', 'earnings', 'announce', 'account', 'handbook'];
t_eq(count($IC_tabs), 13, 'the classic dashboard had thirteen tabs');
preg_match('/var LEGACY_HASH = \{(.*?)\};/s', $IC_js, $IC_m);
t_ok(!empty($IC_m[1]), 'the v2 app carries ONE legacy-hash map');
preg_match_all("/(\w+): '(\w+)'/", $IC_m[1] ?? '', $IC_pairs, PREG_SET_ORDER);
$IC_map = [];
foreach ($IC_pairs as $IC_p) $IC_map[$IC_p[1]] = $IC_p[2];
preg_match('/var SCREENS = \{(.*?)\};/s', $IC_js, $IC_sm);
preg_match_all('/(\w+): render\w+/', $IC_sm[1] ?? '', $IC_routed);
foreach ($IC_tabs as $IC_t) {
    t_ok(isset($IC_map[$IC_t]), "classic #$IC_t has a v2 destination");
    t_ok(isset($IC_map[$IC_t]) && in_array($IC_map[$IC_t], $IC_routed[1], true),
        "…and #$IC_t → " . ($IC_map[$IC_t] ?? '?') . ' is a screen the router renders');
    t_ok(strpos($IC_doc, '#' . $IC_t) !== false, "the inventory lists #$IC_t");
}
t_ok(str_contains($IC_js, 'function resolveHash(name)') && substr_count($IC_js, 'resolveHash(parts[0])') === 2,
    'both the boot and hashchange resolve an old tab name');
foreach (['classes', 'cohort', 'session', 'qr', 'assignments', 'handins', 'gradebook', 'grades', 'analytics', 'notices', 'account', 'record', 'handbook'] as $IC_s) {
    t_ok(in_array($IC_s, $IC_routed[1], true), "the app renders '$IC_s'");
}
foreach (['classes', 'assignments', 'notices', 'gradebook', 'analytics', 'account', 'handbook'] as $IC_s) {
    t_ok(str_contains($IC_html, 'data-screen="' . $IC_s . '"'), "'$IC_s' is reachable from the More sheet, not only by URL");
}
t_ok(str_contains($IC_html, '<template id="handbookTpl">') && str_contains($IC_html, 'Student-Led Guided Learning Model'),
    'the handbook is the academy\'s own wording, painted from an inert <template>');

// The page itself: forwards the hash, keeps no copy of the map, carries nothing else.
t_ok(str_contains($IC_page, "location.replace('/portal/instructor/'"), 'classic.html forwards to the v2 portal');
t_ok(str_contains($IC_page, 'location.hash'), '…carrying the old #tab with it');
t_ok(!preg_match('/gradebook\s*:\s*[\'"]gradebook/', $IC_page), '…without a second copy of the map');
t_ok(str_contains($IC_page, 'http-equiv="refresh"'), 'and still lands somewhere with JavaScript off');
t_ok(strlen($IC_page) < 3000, 'the retired page is a redirect, not a dashboard');
t_ok(!str_contains($IC_page, 'portal.css') && !str_contains($IC_page, 'API.request'), 'it loads no legacy palette and calls no API');

/* ── 4 · Nothing links to the retired page ───────────────────────────────── */

t_group('classic retired — no link to it remains');

t_ok(!preg_match('#href="[^"]*classic#', $IC_html) && !str_contains($IC_html, 'Everything else'),
    'the v2 More sheet has no "Everything else" link');
$IC_hits = [];
$IC_it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($IC_root, FilesystemIterator::SKIP_DOTS));
foreach ($IC_it as $IC_f) {
    $IC_p = str_replace('\\', '/', $IC_f->getPathname());
    if (!preg_match('/\.(php|js|html|cjs)$/', $IC_p)) continue;
    if (preg_match('#/(\.git|node_modules|vendor|docs|api/tests|api/storage|api/logs)/#', $IC_p)) continue;
    if (str_ends_with($IC_p, '/portal/instructor/classic.html')) continue;
    $IC_c = (string) @file_get_contents($IC_p);
    if (!preg_match('#instructor/classic(\.html)?#', $IC_c)) continue;
    foreach (preg_split('/\R/', $IC_c) as $IC_line) {
        if (preg_match('#(href|location|url|link)[^\n]{0,40}instructor/classic#i', $IC_line)) $IC_hits[] = substr($IC_p, strlen($IC_root) + 1);
    }
}
t_eq(array_values(array_unique($IC_hits)), [], 'no page, email or script links to /portal/instructor/classic');
t_eq($IC_map['attendance'] ?? null, 'register', 'an old /portal/instructor/#attendance opens the register');
t_ok(str_contains((string) file_get_contents($IC_root . '/scan.php'), '/portal/instructor/#register'),
    'the door scanner links the v2 register, not the classic tab name');

t_group('classic retired — the write discipline on the new screens');

t_ok(str_contains($IC_js, "if (btn && document.contains(btn)) inlineErr(btn, msg); else toast(msg, 'bad');"),
    'a failed write is written BESIDE the control that failed');
t_ok(str_contains($IC_js, "el.setAttribute('role', 'alert');"), '…as an alert, which does not time out');
t_ok(str_contains($IC_js, "field.setAttribute('aria-invalid', 'true');"), '…and the field to fix is marked invalid and focused');
t_ok(substr_count($IC_js, 'errSlot()') >= 15, 'each form carries its own error slot');
t_ok(substr_count($IC_js, 'data-err-host novalidate') >= 15, '…and is a real <form>, so Enter submits from any field');
t_ok(!preg_match('/\.style\s*\.\s*\w+\s*=|setProperty\s*\(/', $IC_js), 'no style is written from JavaScript');
t_ok(str_contains($IC_js, "if (cv) img = '<img class=\"i-qr-img\" src=\"' + cv.toDataURL("),
    'the check-in code is drawn off-page and shown as our own <img> — the QR library\'s inline styling never reaches the page');
t_ok(!str_contains($IC_js, 'data-qr="'), 'Home\'s QR button opens the check-in screen (it had no handler at all)');
