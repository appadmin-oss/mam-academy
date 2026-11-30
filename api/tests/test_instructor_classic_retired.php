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

