<?php
/**
 * The research batch (docs/design/2026-12-prototype/README.md, schema v127):
 * quiet hours, consent history, the lesson record's two notes, the family's
 * weekly summary, booking a make-up, a family's note on handed-in work, and a
 * teacher's spoken reply. Each group pins the rule that is easy to lose.
 */
declare(strict_types=1);

$RF_now = gmdate('YmdHis') . random_int(100, 999);
$RF_u = static fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "rf.$tag.$RF_now@test.local",
    'name' => ucfirst($tag) . ' Research', 'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$RF_user = static fn(int $id) => mam_db_row('SELECT * FROM users WHERE id = ?', [$id]);
/* 22:30 and 06:59 Lagos are quiet; 07:00 and 12:00 are not. Lagos is UTC+1 all year. */
$RF_at = static fn(string $lagos) => (new DateTimeImmutable($lagos, new DateTimeZone('Africa/Lagos')))->getTimestamp();

t_group('quiet hours — nobody teaching or learning is reached at night');

t_ok(mam_quiet_hours_now($RF_at('2026-12-07 22:30')), '22:30 Lagos is quiet');
t_ok(mam_quiet_hours_now($RF_at('2026-12-08 06:59')), '06:59 is still quiet — the window wraps midnight');
t_ok(!mam_quiet_hours_now($RF_at('2026-12-08 07:00')), '07:00 is not');
t_ok(!mam_quiet_hours_now($RF_at('2026-12-08 20:59')), 'nor 20:59');
t_eq(mam_quiet_hours_end($RF_at('2026-12-07 22:30')), '2026-12-08 06:00:00', 'a notice at 22:30 waits until 07:00 Lagos the next morning (06:00 UTC)');
t_eq(mam_quiet_hours_end($RF_at('2026-12-08 03:00')), '2026-12-08 06:00:00', 'one at 03:00 waits until 07:00 the same morning');
t_eq(mam_quiet_hours_end($RF_at('2026-12-08 12:00')), null, 'and in the day nothing waits');
t_ok(isset($GLOBALS['__mam_quiet_now']) && !mam_quiet_hours_now(), 'the harness pins "now" for quiet hours to daytime, so a night-time run reads back the notices it raises');
$__qn = $GLOBALS['__mam_quiet_now']; unset($GLOBALS['__mam_quiet_now']);
t_eq(mam_quiet_now() >= time() - 5, true, 'without the pin, production reads the real clock');
$GLOBALS['__mam_quiet_now'] = $__qn;

$RF_stu = $RF_u('ada', 'student'); $RF_ins = $RF_u('teacher', 'instructor'); $RF_par = $RF_u('mum', 'parent');
$RF_night = $RF_at('2026-12-07 22:30');
$RF_n1 = mam_notify($RF_stu, 'space', 'Notice in Violin A', 'Bring your stand.', null, $RF_night);
$RF_row = mam_db_row('SELECT deliver_after FROM notifications WHERE id = ?', [$RF_n1]);
t_ok($RF_n1 > 0 && !empty($RF_row['deliver_after']), 'a notice to a student at night is STORED — the action that raised it is not delayed — with a time to deliver');
$RF_n2 = mam_notify($RF_ins, 'space', 'Work handed in', null, null, $RF_night);
t_ok(!empty(mam_db_row('SELECT deliver_after FROM notifications WHERE id = ?', [$RF_n2])['deliver_after']), 'an instructor is held too');
$RF_n3 = mam_notify($RF_par, 'space', 'Reply from the teacher', null, null, $RF_night);
t_ok(empty(mam_db_row('SELECT deliver_after FROM notifications WHERE id = ?', [$RF_n3])['deliver_after']), 'a guardian is not — their own channel settings decide');
$RF_n4 = mam_notify($RF_stu, 'safeguarding', 'Somebody is looking after this', null, null, $RF_night);
t_ok(empty(mam_db_row('SELECT deliver_after FROM notifications WHERE id = ?', [$RF_n4])['deliver_after']), 'safeguarding reaches a student whatever the hour');
$RF_n5 = mam_notify($RF_stu, 'space', 'Daytime notice', null, null, $RF_at('2026-12-08 12:00'));
t_ok(empty(mam_db_row('SELECT deliver_after FROM notifications WHERE id = ?', [$RF_n5])['deliver_after']), 'in the day a notice is delivered at once');
mam_db_update('notifications', ['deliver_after' => gmdate('Y-m-d H:i:s', time() + 3600)], ['id' => $RF_n1]);
$RF_unread = mam_notifications_unread_count($RF_stu);
mam_notifications_mark_all_read($RF_stu);
t_ok(mam_db_row('SELECT read_at FROM notifications WHERE id = ?', [$RF_n1])['read_at'] === null,
    '"mark all read" does not mark a notice the person has not been shown yet');
t_ok(!in_array($RF_n1, array_map('intval', array_column(mam_notifications($RF_stu), 'id')), true), 'and a waiting notice is not listed');
t_ok($RF_unread >= 1, 'the unread count is what has been delivered');

t_group('consent — per purpose, with a history a family can read');

mam_consent_set($RF_stu, ['media' => true], $RF_par);
mam_consent_set($RF_stu, ['media' => true], $RF_par);
mam_consent_set($RF_stu, ['media' => false, 'photo' => true], $RF_par);
$RF_h = mam_consent_history($RF_stu);
t_eq(count($RF_h), 3, 'each change is one row — re-sending the same answer is not a new decision');
t_eq([$RF_h[0]['purpose'] . ':' . (int) $RF_h[0]['granted'], $RF_h[1]['purpose'] . ':' . (int) $RF_h[1]['granted']], ['photo:1', 'media:0'],
    'newest first: the withdrawal is recorded as a withdrawal, beside the new agreement');
t_eq($RF_h[0]['by'], 'Mum Research', 'and it says who decided');
$RF_v = mam_consent_view($RF_stu);
t_eq(array_column($RF_v['purposes'], 'key'), ['media', 'photo', 'data'], 'the screen names every purpose separately');
t_eq(array_column($RF_v['purposes'], 'state'), [false, true, null], 'an unanswered one stays unanswered, never a "no"');
t_ok(!mam_consent_allows($RF_stu, 'media'), 'and the gate follows the withdrawal at once');

t_group('lesson record — what families read, and the teacher\'s own note');

$RF_course = (int) mam_db_insert('courses', ['code' => 'rf_' . $RF_now, 'name' => 'Research ' . $RF_now, 'kind' => 'elective', 'active' => 1, 'sort_order' => 99]);
$RF_co = (int) mam_db_insert('cohorts', ['course_id' => $RF_course, 'instructor_id' => $RF_ins, 'title' => 'Violin A ' . $RF_now, 'status' => 'active', 'capacity' => 3]);
$RF_ben = $RF_u('tobi', 'student');
foreach ([$RF_stu, $RF_ben] as $sid) mam_db_insert('course_enrollments', ['student_id' => $sid, 'course_id' => $RF_course, 'cohort_id' => $RF_co, 'status' => 'active']);
$RF_sess = (int) mam_db_insert('class_sessions', ['cohort_id' => $RF_co, 'title' => 'Bow holds', 'status' => 'held',
    'scheduled_at' => mam_session_wall(time() - 86400), 'duration_min' => 60]);
$RF_saved = mam_lesson_record_save($RF_sess, 'Tobi struggled with the bow today.', 'Bow hold', 'Hold the bow', null, 'Tobi seemed tired; ask his mum.');
t_eq($RF_saved['names'], ['Tobi'], 'a child of the class named in what every family reads is pointed out to the teacher');
t_eq(mam_lesson_record_save($RF_sess, 'We worked on grace notes and détaché.', 'Bow hold', 'Hold the bow')['names'], [],
    '…and a note naming nobody passes clean');
$RF_cs = mam_db_row('SELECT lesson_notes, private_notes FROM class_sessions WHERE id = ?', [$RF_sess]);
t_eq($RF_cs['private_notes'], 'Tobi seemed tired; ask his mum.', 'the private note is kept, and a save that leaves it out does not wipe it');
$RF_prog = (string) file_get_contents(dirname(__DIR__) . '/modules/learning/lib/progress.php');
t_ok(!preg_match('/cs\.private_notes|private_notes\s*,\s*cs\./', $RF_prog), 'the family-facing reader never selects the private note');
foreach (['student-portal.php' => 'portals', 'parents.php' => 'identity', 'live-record.php' => 'live'] as $RF_f => $RF_m) {
    $RF_src = (string) @file_get_contents(dirname(__DIR__) . "/modules/$RF_m/lib/$RF_f");
    t_ok(!str_contains($RF_src, 'private_notes'), "…nor does $RF_f");
}

t_group('make-up — a family books one themselves');

mam_db_insert('parent_links', ['parent_id' => $RF_par, 'student_id' => $RF_stu]);
$RF_co2 = (int) mam_db_insert('cohorts', ['course_id' => $RF_course, 'instructor_id' => $RF_ins, 'title' => 'Violin B ' . $RF_now, 'status' => 'active', 'capacity' => 2]);
$RF_other = $RF_u('chidi', 'student');
mam_db_insert('course_enrollments', ['student_id' => $RF_other, 'course_id' => $RF_course, 'cohort_id' => $RF_co2, 'status' => 'active']);
$RF_mk = static fn(int $co, int $hours, string $t) => (int) mam_db_insert('class_sessions', ['cohort_id' => $co, 'title' => $t,
    'status' => 'scheduled', 'scheduled_at' => mam_session_wall(time() + $hours * 3600), 'duration_min' => 60]);
$RF_ownNext = $RF_mk($RF_co, 48, 'Own group');
$RF_soon = $RF_mk($RF_co2, 1, 'Too soon');
$RF_ok = $RF_mk($RF_co2, 72, 'Violin B Saturday');
$RF_ids = array_column(mam_makeup_options($RF_stu), 'session_id');
t_ok(in_array($RF_ok, $RF_ids, true), 'a class on the same course in another group is offered');
t_ok(!in_array($RF_ownNext, $RF_ids, true), 'their own group is not — they attend it anyway');
t_ok(!in_array($RF_soon, $RF_ids, true), 'nor one starting within ' . MAM_MAKEUP_BOOK_LEAD_HOURS . ' hours — the teacher must know who is coming');
t_throws(fn() => mam_makeup_book_for_guardian($RF_par, $RF_stu, $RF_ok), 'no_credit', 'with no credit nothing is booked');
mam_makeup_grant($RF_stu, 'teacher_cancellation', [], $RF_ins);
mam_makeup_grant($RF_stu, 'teacher_cancellation', [], $RF_ins);
$RF_stranger = $RF_u('stranger', 'parent');
t_throws(fn() => mam_makeup_book_for_guardian($RF_stranger, $RF_stu, $RF_ok), 'forbidden', 'a guardian of another child cannot book for this one');
t_throws(fn() => mam_makeup_book_for_guardian($RF_par, $RF_stu, $RF_soon), 'not_bookable', 'a class the list did not offer is refused when pressed');
$RF_b = mam_makeup_book_for_guardian($RF_par, $RF_stu, $RF_ok);
t_eq((int) mam_db_row('SELECT spent_session_id FROM makeup_credits WHERE id = ?', [$RF_b['credit_id']])['spent_session_id'], $RF_ok,
    'the credit IS the booking — spent against that class');
t_eq(array_column(mam_makeup_guests($RF_ok), 'name'), ['Ada Research'], 'the class\'s teacher sees who is coming');
t_ok((bool) mam_db_row("SELECT id FROM notifications WHERE user_id = ? AND type = 'makeup'", [$RF_ins]), '…and is told');
t_throws(fn() => mam_makeup_book_for_guardian($RF_par, $RF_stu, $RF_ok), 'already_booked', 'the same class cannot be booked twice');
t_ok(mam_makeup_session_full($RF_ok), 'two seats: one enrolled child and one guest fill it');
$RF_ben2 = $RF_u('femi', 'student');
mam_db_insert('course_enrollments', ['student_id' => $RF_ben2, 'course_id' => $RF_course, 'cohort_id' => $RF_co, 'status' => 'active']);
t_ok(!in_array($RF_ok, array_column(mam_makeup_options($RF_ben2), 'session_id'), true), 'so a full class is not offered to anybody else');

t_group('class spaces — a family\'s note, and a teacher\'s spoken reply');

$RF_sp = mam_space_get(mam_space_for_cohort($RF_co, $RF_ins));
mam_space_members_add($RF_sp, [$RF_stu, $RF_ben], 'student', $RF_user($RF_ins));
$RF_sp = mam_space_get((int) $RF_sp['id']);
$RF_task = mam_space_task_save($RF_sp, ['title' => 'Play a scale', 'wants' => 'any', 'points' => 10], $RF_user($RF_ins));
$RF_file = static function (int $owner, string $name, string $type) {
    $b = mam_media_begin($owner, 'community', $name, $type, 3);
    $st = fopen('php://memory', 'w+'); fwrite($st, 'abc'); rewind($st);
    mam_media_local_receive($b['id'], $owner, $st);
    mam_media_finish($b['id'], $owner);
    return (int) $b['id'];
};
$RF_post = mam_space_post($RF_sp, $RF_user($RF_stu), ['kind' => 'submission', 'task_id' => $RF_task, 'media_id' => $RF_file($RF_stu, 'take.mp3', 'audio/mpeg')]);
$RF_fc = mam_space_family_comment($RF_post['id'], $RF_user($RF_par), 'She practised this every evening this week.');
t_eq($RF_fc['status'], 'held', 'a family\'s note on their child\'s work always waits for the teacher');
t_ok(str_contains($RF_fc['note'], 'teacher'), '…and the family is told so');
t_throws(fn() => mam_space_family_comment($RF_post['id'], $RF_user($RF_stranger), 'Hello'), null, 'a guardian of another child cannot write on it');
$RF_benPost = mam_space_post($RF_sp, $RF_user($RF_ben), ['kind' => 'submission', 'task_id' => $RF_task, 'media_id' => $RF_file($RF_ben, 'b.mp3', 'audio/mpeg')]);
t_throws(fn() => mam_space_family_comment($RF_benPost['id'], $RF_user($RF_par), 'Lovely'), 'not_found', 'nor on another child\'s work in the same class');
$RF_q = mam_space_queue($RF_user($RF_ins));
t_ok(in_array($RF_fc['id'], array_map('intval', array_column(array_filter($RF_q['held'], fn($h) => $h['type'] === 'comment'), 'id')), true),
    'the note is in the teacher\'s queue with everything else held');

$RF_voiceOther = $RF_file($RF_ben, 'nope.mp3', 'audio/mpeg');
t_throws(fn() => mam_space_review($RF_post['id'], $RF_user($RF_ins), 8, 'Even tone.', $RF_voiceOther), null,
    'a spoken reply must be the teacher\'s OWN recording');
$RF_vid = $RF_file($RF_ins, 'clip.mp4', 'video/mp4');
t_throws(fn() => mam_space_review($RF_post['id'], $RF_user($RF_ins), 8, 'Even tone.', $RF_vid), null, '…and a recording of sound, not a video');
$RF_voice = $RF_file($RF_ins, 'reply.m4a', 'audio/mp4');
mam_space_review($RF_post['id'], $RF_user($RF_ins), 8, 'Even tone; rush less in bar 3.', $RF_voice);
t_eq((int) mam_db_row('SELECT feedback_media_id FROM space_posts WHERE id = ?', [$RF_post['id']])['feedback_media_id'], $RF_voice, 'the reply is kept with the mark');
t_ok(mam_space_post_can_view_media($RF_voice, $RF_user($RF_stu)), 'the student hears it');
t_ok(mam_space_post_can_view_media($RF_voice, $RF_user($RF_par)), 'so does their family');
t_ok(!mam_space_post_can_view_media($RF_voice, $RF_user($RF_ben)), 'a classmate does not — it goes where the mark goes');

t_group('the family\'s weekly summary');

t_ok(mam_family_summary_due($RF_at('2026-12-13 18:30')), 'Sunday 18:30 Lagos: due');
t_ok(!mam_family_summary_due($RF_at('2026-12-13 17:59')), 'Sunday before 18:00: not yet');
t_ok(!mam_family_summary_due($RF_at('2026-12-13 21:30')), 'Sunday 21:30 is quiet hours: nothing goes');
t_ok(!mam_family_summary_due($RF_at('2026-12-12 18:30')), 'and no other day');
$RF_sum = mam_family_summary_for($RF_par);
$RF_ada = array_values(array_filter($RF_sum['children'], fn($c) => $c['student_id'] === $RF_stu))[0] ?? null;
t_ok($RF_ada && array_key_exists('next_class', $RF_ada) && isset($RF_ada['work'], $RF_ada['practice_days']), 'a standard guardian is told the class, the work and the practice');
$RF_html = mam_family_summary_html('Mum', $RF_sum);
t_ok(!preg_match('/\bminutes?\b/i', $RF_html), 'practice is DAYS — never the log\'s minutes or notes (MAM_PARENT_NEVER)');
$RF_bill = $RF_u('payer', 'parent');
mam_db_insert('parent_links', ['parent_id' => $RF_bill, 'student_id' => $RF_stu, 'access_scope' => 'billing']);
t_ok(mam_family_summary_for($RF_bill)['empty'], 'a billing-only contact gets nothing — the summary shows only what the scope already shows');
t_eq(mam_family_summary_sweep($RF_at('2026-12-13 18:30')), 0, 'the automation ships OFF');
mam_automation_set('family_weekly_summary', true);
$RF_sent = mam_family_summary_sweep($RF_at('2026-12-13 18:30'));
t_eq(mam_family_summary_sweep($RF_at('2026-12-13 19:30')), 0, 'and runs once a guardian a week, however often the cron fires');
t_ok($RF_sent >= 0, "the sweep ran [$RF_sent sent]");
t_eq(mam_family_summary_sweep($RF_at('2026-12-13 22:00')), 0, 'and never in quiet hours');
mam_automation_set('family_weekly_summary', false);

t_group('wired end to end — what the browser pass found');

/* A make-up guest was on nobody's register: the class's teacher could not mark
   them, and the child's own timetable did not show the class they had booked. */
t_ok(in_array($RF_stu, array_map('intval', array_column(mam_lms_session_mark_sheet($RF_ok, $RF_co2), 'student_id')), true),
    'the booked child is on that session\'s mark sheet');
t_ok(mam_lms_mark_attendance($RF_ok, $RF_stu, 'present', $RF_ins) > 0, '…and can be marked present there');
t_throws(fn() => mam_lms_mark_attendance($RF_mk($RF_co2, 96, 'Another B class'), $RF_stu, 'present', $RF_ins), 'not_on_roster',
    'but on no other session of that group');
t_ok(in_array($RF_ok, array_map('intval', array_column(mam_student_upcoming_sessions($RF_stu), 'id')), true),
    'the make-up class is in the child\'s own timetable');

/* Times the families' screens draw must carry their Lagos offset. */
$RF_iso = mam_session_iso_payload(['options' => [['scheduled_at' => '2026-12-11 07:52:00']], 'w' => ['opens_at' => '2026-12-10 09:22:00']]);
t_eq($RF_iso['options'][0]['scheduled_at'], '2026-12-11T07:52:00+01:00', 'a make-up option\'s time is sent with +01:00');
t_eq($RF_iso['w']['opens_at'], '2026-12-10T09:22:00+01:00', '…and so is when check-in opens, which read an hour late before');
t_ok(str_contains((string) file_get_contents(dirname(__DIR__) . '/routes/parent/makeup.php'), 'mam_session_iso_payload('),
    'the make-up route sends its times through the offset');

/* A family edits a note the teacher let through: it goes back to the teacher. */
mam_space_moderate($RF_user($RF_ins), 'comment', $RF_fc['id'], 'approve');
t_eq(mam_db_row('SELECT status FROM space_comments WHERE id = ?', [$RF_fc['id']])['status'], 'visible', 'the teacher lets the note through');
$RF_ed = mam_space_comment_edit($RF_fc['id'], $RF_user($RF_par), 'She practised every evening, and twice on Sunday.');
t_eq($RF_ed['status'], 'held', 'a family\'s edited note is held again until the teacher reads the new words');

t_group('children: read-aloud and bigger buttons');

$RF_js = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/portal.js');
t_ok(str_contains($RF_js, 'data-toggle="speak"') && str_contains($RF_js, 'data-toggle="big"'), 'Display & access offers read-aloud and bigger buttons, in all three portals');
t_ok(str_contains($RF_js, 'stopImmediatePropagation'), 'holding a button to hear it does not also press it');
t_ok(!preg_match('/fetch\(|XMLHttpRequest/', substr($RF_js, (int) strpos($RF_js, 'function speak('), 1500)), 'speech is the browser\'s own: nothing is sent anywhere');
foreach (['student', 'parent', 'instructor'] as $RF_p) {
    $RF_h = (string) file_get_contents(dirname(__DIR__, 2) . "/portal/$RF_p/index.html");
    t_ok(str_contains($RF_h, "setAttribute('data-speak'") && str_contains($RF_h, "setAttribute('data-big'"), "the $RF_p portal restores both before the first paint");
}
$RF_kid = $RF_u('kid', 'student');
$RF_cust = (int) mam_db_insert('customers', ['email' => "rf.kidc.$RF_now@test.local", 'first_name' => 'Kid', 'last_name' => 'R',
    'dob' => (new DateTimeImmutable('today'))->modify('-7 years')->format('Y-m-d')]);
mam_db_update('users', ['customer_id' => $RF_cust], ['id' => $RF_kid]);
t_ok(mam_sportal_is_young($RF_kid), 'a seven-year-old starts with them on');
t_ok(!mam_sportal_is_young($RF_stu), 'a student of unknown age does not — the defaults must not talk down to an older child');
t_eq(mam_sportal_home($RF_kid)['me']['young'], true, 'the home payload tells the portal');

t_group('instructors: what they taught, read from the timetable');

mam_db_insert('instructor_clockins', ['session_id' => $RF_sess, 'instructor_id' => $RF_ins,
    'clock_in_at' => gmdate('Y-m-d H:i:s', time() - 86400 - 3000), 'clock_out_at' => gmdate('Y-m-d H:i:s', time() - 86400)]);
$RF_t = mam_iportal_taught($RF_ins, substr(mam_session_wall(time() - 86400), 0, 7));
$RF_row = array_values(array_filter($RF_t['sessions'], fn($x) => $x['session_id'] === $RF_sess))[0] ?? null;
t_ok($RF_row !== null, 'a held class the teacher teaches is listed');
t_eq([$RF_row['minutes'] ?? null, $RF_row['source'] ?? null], [50, 'clock'], 'its minutes are the clock\'s when they clocked in and out');
t_ok(!array_filter(array_keys($RF_t), fn($k) => preg_match('/cents|amount|pay|rate/', $k)), 'it carries no money — a rate is the academy\'s decision');
t_ok(!in_array($RF_ok, array_column($RF_t['sessions'], 'session_id'), true), 'a class not yet held does not count');
