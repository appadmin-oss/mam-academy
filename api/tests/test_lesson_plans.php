<?php
/**
 * Lesson plans (academics/lib/lesson-plans.php, v130): plan → office review →
 * class → log → sign-off. Each block asserts a rule that is easy to "simplify"
 * away, not only that a call returns.
 */
declare(strict_types=1);

$LP_ins = mam_db_insert('users', ['name' => 'Plan Teacher', 'email' => 'lp_ins@test.local',
    'role' => 'instructor', 'password_hash' => 'x', 'status' => 'active']);
$LP_other = mam_db_insert('users', ['name' => 'Other Plan Teacher', 'email' => 'lp_other@test.local',
    'role' => 'instructor', 'password_hash' => 'x', 'status' => 'active']);
$LP_rev = mam_db_insert('users', ['name' => 'Plan Reviewer', 'email' => 'lp_rev@test.local',
    'role' => 'admin', 'password_hash' => 'x', 'status' => 'active']);
$LP_stu = mam_db_insert('users', ['name' => 'Tobi Plan', 'email' => 'lp_stu@test.local',
    'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$LP_course = (int) mam_db_row("SELECT id FROM courses WHERE code = 'piano'")['id'];
$LP_start = (new DateTimeImmutable(mam_session_today()))->modify('-70 days')->format('Y-m-d');
$LP_cohort = mam_db_insert('cohorts', ['course_id' => $LP_course, 'instructor_id' => $LP_ins,
    'title' => 'Plan Piano', 'status' => 'active', 'capacity' => 10, 'starts_on' => $LP_start]);
mam_cohort_set_lead($LP_cohort, $LP_ins, null);
mam_db_insert('course_enrollments', ['student_id' => $LP_stu, 'course_id' => $LP_course, 'cohort_id' => $LP_cohort, 'status' => 'active']);

$LP_sess = static fn (int $offsetSec, string $title = 'Plan lesson') => (int) mam_db_insert('class_sessions', [
    'cohort_id' => $LP_cohort, 'title' => $title, 'scheduled_at' => mam_session_wall(time() + $offsetSec),
    'duration_min' => 60, 'kind' => 'class', 'status' => 'scheduled', 'created_by' => $LP_ins]);
$LP_future = $LP_sess(3 * 86400);
$LP_past   = $LP_sess(-4 * 86400);
$LP_throws = static function (callable $f, string $want): bool {
    try { $f(); } catch (\Throwable $e) { return $e->getMessage() === $want; }
    return false;
};
$LP_plan = ['objectives' => ['Play the scale evenly', '  ', 'Keep a relaxed hand'],
            'activities' => [[10, 'Warm-up'], [40, 'Teach and practise'], [0, '']],
            'materials' => "Book\nBacking track", 'homework' => 'Record it slowly', 'support' => 'Hands separate for two'];

t_group('lesson plans — derived states');

$LP_s = mam_lp_session($LP_future);
t_eq(mam_lp_state($LP_s, null), 'none', 'a future session with no row reads "none" (derived, nothing stored)');
t_eq(mam_lp_state(mam_lp_session($LP_past), null), 'unlogged', 'a session that ended with no log reads "unlogged" at once, not at the next cron');
t_eq(mam_lp_week(['starts_on' => '2026-09-21', 'scheduled_at' => '2026-12-09 16:00:00']), 12, 'week of term counts from the class start (Wed 9 Dec = week 12)');
t_eq(mam_lp_week(['starts_on' => null, 'scheduled_at' => '2026-12-09 16:00:00']), null, 'no start date → no week, never a guess');
$LP_def = mam_lp_default($LP_s);
t_eq(array_sum(array_map(fn ($a) => $a[0], $LP_def['activities'])), 50, 'the first draft leaves ten minutes spare in an hour (50 of 60), as the prototype does');

t_group('lesson plans — teacher writes');

t_ok($LP_throws(fn () => mam_lp_view($LP_other, $LP_future), 'forbidden'), 'a teacher who does not teach the class cannot open its plan');
t_ok($LP_throws(fn () => mam_lp_save($LP_other, $LP_future, $LP_plan), 'forbidden'), '…nor save one');
$LP_r = mam_lp_save($LP_ins, $LP_future, $LP_plan);
t_eq($LP_r['state'], 'draft', 'a first save makes a draft');
$LP_row = mam_lp_row($LP_future);
t_eq(json_decode($LP_row['objectives_json'], true), ['Play the scale evenly', 'Keep a relaxed hand'], 'blank objectives are dropped, not stored');
t_eq(json_decode($LP_row['activities_json'], true), [[10, 'Warm-up'], [40, 'Teach and practise']], 'an empty step is dropped');
t_ok($LP_throws(fn () => mam_lp_save($LP_ins, $LP_future, ['activities' => [[-5, 'x']]]), 'bad_minutes'), 'negative minutes are refused');
t_ok($LP_throws(fn () => mam_lp_submit($LP_ins, $LP_future, ['objectives' => [], 'activities' => [[10, 'x']]]), 'needs_objective'),
    'submitting needs at least one objective');
t_ok($LP_throws(fn () => mam_lp_submit($LP_ins, $LP_future, ['objectives' => ['x'], 'activities' => []]), 'needs_step'), '…and one step');
t_ok($LP_throws(fn () => mam_lp_submit($LP_ins, $LP_future, ['objectives' => ['x'], 'activities' => [[50, 'a'], [20, 'b']]]), 'too_long'),
    'a flow longer than the class (70 of 60 min) is refused');
$LP_r = mam_lp_submit($LP_ins, $LP_future, $LP_plan);
t_eq($LP_r['state'], 'submitted', 'a complete plan goes to the office');
t_ok($LP_throws(fn () => mam_lp_save($LP_ins, $LP_future, $LP_plan), 'locked'), 'a plan with the office cannot be edited');
mam_lp_withdraw($LP_ins, $LP_future);
t_eq(mam_lp_row($LP_future)['status'], 'draft', 'withdrawing returns it to draft');
mam_lp_submit($LP_ins, $LP_future, $LP_plan);

t_group('lesson plans — the office');

$LP_id = (int) mam_lp_row($LP_future)['id'];
t_ok($LP_throws(fn () => mam_lp_decide($LP_id, 'approve', $LP_ins), 'own_plan'), 'the author cannot approve their own plan');
t_ok($LP_throws(fn () => mam_lp_decide($LP_id, 'approve', 0), 'needs_named_person'), 'nobody unnamed approves');
t_ok($LP_throws(fn () => mam_lp_decide($LP_id, 'changes', $LP_rev, ' '), 'reason_required'), 'asking for changes needs a note the teacher reads');
mam_lp_decide($LP_id, 'changes', $LP_rev, 'Add how you will support the two who missed last week.');
$LP_v = mam_lp_view($LP_ins, $LP_future);
t_eq($LP_v['chip']['state'], 'changes', 'the teacher sees "Changes asked"');
t_eq($LP_v['review_note'], 'Add how you will support the two who missed last week.', '…with the office\'s words');
t_ok($LP_throws(fn () => mam_lp_decide($LP_id, 'approve', $LP_rev), 'not_submitted'), 'deciding is compare-and-set: a plan sent back cannot then be approved');
mam_lp_submit($LP_ins, $LP_future, $LP_plan);
t_eq(mam_lp_history($LP_id)[0]['what'], 'Resubmitted with changes', 'a resubmission is named as one in the history');
mam_lp_decide($LP_id, 'approve', $LP_rev);
t_eq(mam_lp_row($LP_future)['status'], 'approved', 'approved');
t_eq(mam_lp_readiness($LP_future), ['ok' => true, 'label' => 'Plan approved'], 'Today\'s readiness line reads it');
t_ok($LP_throws(fn () => mam_lp_reopen($LP_ins, $LP_future, ''), 'reason_required'), 'changing an approved plan needs a reason');
mam_lp_reopen($LP_ins, $LP_future, 'Two new students joined.');
t_eq(mam_lp_row($LP_future)['status'], 'draft', 'reopening sends an approved plan back to draft (and so back to the office)');
t_eq(mam_lp_history($LP_id)[0]['note'], 'Two new students joined.', 'the reason is on the record');

t_group('lesson plans — log and sign-off');

t_ok($LP_throws(fn () => mam_lp_log($LP_ins, $LP_future, []), 'not_ended'), 'a class that has not ended cannot be logged');
$LP_obj = ['objectives' => ['Scale evenly', 'Relaxed hand'], 'activities' => [[30, 'a']]];
t_ok($LP_throws(fn () => mam_lp_log($LP_ins, $LP_past, ['plan' => $LP_obj, 'coverage' => ['yes'], 'private_note' => 'ok then']), 'coverage_missing'),
    'every objective needs an answer (covered / partly / not yet)');
t_ok($LP_throws(fn () => mam_lp_log($LP_ins, $LP_past, ['plan' => $LP_obj, 'coverage' => ['yes', 'part'], 'private_note' => '']), 'note_required'),
    'the log needs a line about how it went');
$LP_l = mam_lp_log($LP_ins, $LP_past, ['plan' => $LP_obj, 'coverage' => ['yes', 'part'],
    'family_note' => 'We played the C scale. Practise it slowly this week.', 'private_note' => 'Two need more time.']);
t_eq($LP_l['state'], 'taught', 'logged → waiting for sign-off');
$LP_ps = mam_db_row('SELECT lesson_notes, private_notes FROM class_sessions WHERE id = ?', [$LP_past]);
t_eq($LP_ps['lesson_notes'], 'We played the C scale. Practise it slowly this week.', 'a clean family note reaches families (lesson_notes) at once');
t_eq($LP_ps['private_notes'], 'Two need more time.', 'the private note is the staff-only column');
t_ok($LP_throws(fn () => mam_lp_log($LP_ins, $LP_past, ['plan' => $LP_obj, 'coverage' => ['yes', 'yes'], 'private_note' => 'again']), 'already_logged'),
    'a lesson is logged once');
$LP_pid = (int) mam_lp_row($LP_past)['id'];
t_ok($LP_throws(fn () => mam_lp_signoff($LP_pid, 'more', $LP_rev, ''), 'reason_required'), 'asking for more needs a note');
mam_lp_signoff($LP_pid, 'more', $LP_rev, 'Say which two.');
t_eq(mam_lp_state(mam_lp_session($LP_past), mam_lp_row($LP_past)), 'unlogged', '"ask for more" puts the log back with the teacher');
mam_lp_log($LP_ins, $LP_past, ['coverage' => ['yes', 'part'], 'private_note' => 'Ada and Femi need more time.']);
mam_lp_signoff($LP_pid, 'sign', $LP_rev);
t_eq(mam_lp_row($LP_past)['status'], 'signed', 'signed off');

/* A family note with a phone number is held, not published; sign-off publishes it. */
$LP_past2 = $LP_sess(-6 * 86400, 'Held note lesson');
$LP_h = mam_lp_log($LP_ins, $LP_past2, ['plan' => $LP_obj, 'coverage' => ['yes', 'no'],
    'family_note' => 'Call me on 0803 123 4567 about practice.', 'private_note' => 'Fine.']);
t_ok($LP_h['held'] !== null, 'a family note with a phone number is HELD');
t_eq(mam_db_row('SELECT lesson_notes FROM class_sessions WHERE id = ?', [$LP_past2])['lesson_notes'], null, '…and families do not see it yet');
mam_lp_signoff((int) mam_lp_row($LP_past2)['id'], 'sign', $LP_rev);
t_eq(mam_db_row('SELECT lesson_notes FROM class_sessions WHERE id = ?', [$LP_past2])['lesson_notes'],
    'Call me on 0803 123 4567 about practice.', 'signing off (the office has read it) publishes the held note');

t_group('lesson plans — lists and tasks');

mam_setting_set('lesson_plans_since', '');
t_eq(mam_lp_tasks($LP_ins), [], 'with no start date set, nobody is told they are behind');
t_eq(mam_lp_readiness($LP_sess(2 * 86400)), null, '…and Today shows no "plan not written"');
mam_setting_set('lesson_plans_since', (new DateTimeImmutable(mam_session_today()))->modify('-30 days')->format('Y-m-d'));
$LP_t = mam_lp_tasks($LP_ins);
$LP_kinds = array_column($LP_t, 'kind');
t_ok(in_array('plan', $LP_kinds, true), 'a class in the next week without a plan is a task');
t_ok(!in_array($LP_past, array_column($LP_t, 'session_id'), true), 'a signed-off lesson raises nothing');
$LP_old = $LP_sess(-5 * 86400, 'Unlogged lesson');
$LP_t = mam_lp_tasks($LP_ins);
$LP_first = $LP_t[0];
t_ok($LP_first['kind'] === 'log' && $LP_first['overdue'] === true, 'a log more than two days late is overdue and sorts first');
mam_setting_set('lesson_plans_since', mam_session_today());
t_ok(!in_array($LP_old, array_column(mam_lp_tasks($LP_ins), 'session_id'), true), 'a lesson before the start date is never asked for');
$LP_list = mam_lp_list($LP_ins);
t_ok(array_key_exists('todo', $LP_list['tabs']) && array_key_exists('done', $LP_list['tabs']), 'the list has its four tabs');
t_ok(in_array($LP_past, array_column($LP_list['tabs']['done'], 'session_id'), true), 'a signed log is under Approved and signed');
mam_setting_set('lesson_plans_since', '');

t_group('lesson plans — guards');
$LP_src = (string) file_get_contents(dirname(__DIR__) . '/modules/academics/lib/lesson-plans.php');
t_ok(!preg_match('/\bstrtotime\s*\(/', $LP_src), 'session times go through mam_session_ts, never strtotime');
t_ok(str_contains((string) file_get_contents(dirname(__DIR__, 2) . '/admin/index.php'), "'lesson_plan_decide' => 'curriculum'"),
    'the office actions need the curriculum capability');

t_group('lesson plans — on Today');
mam_setting_set('lesson_plans_since', (new DateTimeImmutable(mam_session_today()))->modify('-30 days')->format('Y-m-d'));
$LP_acts = mam_iportal_actions($LP_ins);
$LP_planActs = array_values(array_filter($LP_acts, fn ($a) => in_array($a['kind'], ['lesson_plan', 'lesson_log'], true)));
t_ok($LP_planActs !== [], 'Today\'s jobs carry the plans to write and lessons to log');
t_ok(count(array_filter($LP_planActs, fn ($a) => $a['screen'] === 'plan' && (int) $a['arg'] > 0)) === count($LP_planActs), '…each opening its plan');
$LP_firstNonOverdue = null;
foreach ($LP_acts as $LP_i => $LP_a) if (empty($LP_a['overdue'])) { $LP_firstNonOverdue = $LP_i; break; }
$LP_lastOverdue = null;
foreach ($LP_acts as $LP_i => $LP_a) if (!empty($LP_a['overdue'])) $LP_lastOverdue = $LP_i;
t_ok($LP_lastOverdue === null || $LP_firstNonOverdue === null || $LP_lastOverdue < $LP_firstNonOverdue, 'overdue jobs come first');
$LP_rd = mam_iportal_readiness($LP_ins, ['id' => $LP_sess(2 * 86400), 'cohort_id' => $LP_cohort, 'scheduled_at' => mam_session_wall(time() + 2 * 86400), 'roster' => 1]);
t_ok(in_array('Plan not written', array_column($LP_rd, 'text'), true), 'a class without a plan says "Plan not written" once plans are asked for');
mam_setting_set('lesson_plans_since', '');
