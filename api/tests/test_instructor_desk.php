<?php
/**
 * The teacher's desk (instructor-desk.php, v128): Availability, time off,
 * Training, family Messages, the search index and Ask. Each block asserts the
 * rule that is easy to "simplify" away, not only that a call returns.
 */
declare(strict_types=1);

$ID_ins = mam_db_insert('users', ['name' => 'Desk Teacher', 'email' => 'desk_ins@test.local',
    'role' => 'instructor', 'password_hash' => 'x', 'status' => 'active']);
$ID_other = mam_db_insert('users', ['name' => 'Other Teacher', 'email' => 'desk_other@test.local',
    'role' => 'instructor', 'password_hash' => 'x', 'status' => 'active']);
$ID_stu = mam_db_insert('users', ['name' => 'Kemi Desk', 'email' => 'desk_stu@test.local',
    'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$ID_stranger = mam_db_insert('users', ['name' => 'Not Taught', 'email' => 'desk_str@test.local',
    'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$ID_par = mam_db_insert('users', ['name' => 'Folake Desk', 'email' => 'desk_par@test.local',
    'role' => 'parent', 'password_hash' => 'x', 'status' => 'active']);
mam_db_insert('parent_links', ['parent_id' => $ID_par, 'student_id' => $ID_stu]);
$ID_course = (int) mam_db_row("SELECT id FROM courses WHERE code = 'piano'")['id'];
$ID_cohort = mam_db_insert('cohorts', ['course_id' => $ID_course, 'instructor_id' => $ID_ins,
    'title' => 'Desk Piano', 'status' => 'active', 'capacity' => 10]);
mam_db_insert('course_enrollments', ['student_id' => $ID_stu, 'course_id' => $ID_course, 'cohort_id' => $ID_cohort, 'status' => 'active']);

t_group('teacher desk — availability');

$ID_a = mam_desk_availability($ID_ins);
t_eq(array_column($ID_a['days'], 'label'), ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 'the grid is Monday first, as the prototype draws it');
t_eq((int) $ID_a['days'][6]['dow'], 0, '…and Sunday is day 0, the scheduler\'s own numbering');
t_ok($ID_a['configured'] === false && $ID_a['on'] === [], 'a teacher with nothing on file starts empty');

/* A window outside the grid's hours, set elsewhere, must survive a save from the grid. */
mam_db_insert('instructor_availability', ['instructor_id' => $ID_ins, 'day_of_week' => 6, 'start_time' => '07:00:00', 'end_time' => '10:00:00', 'active' => 1]);
$ID_r = mam_desk_availability_save($ID_ins, ['3|16', '3|17', '6|11', '6|9']);
t_ok($ID_r['unconstrained'] === false, 'ticked hours are a constraint');
$ID_rows = mam_db_all('SELECT day_of_week d, start_time s, end_time e FROM instructor_availability WHERE instructor_id = ? AND active = 1 ORDER BY day_of_week, start_time', [$ID_ins]);
$ID_w = array_map(fn($r) => $r['d'] . ' ' . substr($r['s'], 0, 5) . '-' . substr($r['e'], 0, 5), $ID_rows);
t_ok(in_array('3 16:00-18:00', $ID_w, true), 'consecutive hours on a day become ONE window (Wed 16:00–18:00)');
t_ok(in_array('6 07:00-09:00', $ID_w, true), 'the part of an old window before the grid is KEPT (Sat 07:00–09:00)');
t_ok(in_array('6 09:00-10:00', $ID_w, true) && in_array('6 11:00-12:00', $ID_w, true), 'non-adjacent hours stay separate windows');
t_eq((int) mam_db_row('SELECT COUNT(*) c FROM instructor_availability WHERE instructor_id = ? AND active = 0', [$ID_ins])['c'], 1,
    'the previous row is ENDED (active = 0), never deleted');
t_ok(mam_lms2_instructor_available($ID_ins, '2026-12-16 16:30:00', 60), 'the scheduler now reads Wed 16:30 as available (2026-12-16 is a Wednesday)');
t_ok(!mam_lms2_instructor_available($ID_ins, '2026-12-17 16:30:00', 60), '…and an unticked Thursday as not');
$ID_a = mam_desk_availability($ID_ins);
t_ok(in_array('3|16', $ID_a['on'], true) && in_array('6|9', $ID_a['on'], true), 'the grid reads its own save back');
t_eq(count($ID_a['outside']), 1, 'a window outside the grid is reported, not silently dropped');

foreach (['7|10', '1|8', '1|19', 'mon|10', 10] as $ID_bad) {
    $ID_t = false; try { mam_desk_availability_save($ID_ins, [$ID_bad]); } catch (InvalidArgumentException $e) { $ID_t = true; }
    t_ok($ID_t, 'a cell outside the grid is refused: ' . json_encode($ID_bad));
}
$ID_empty = mam_desk_availability_save($ID_other, []);
t_ok($ID_empty['unconstrained'] === true && str_contains($ID_empty['message'], 'free at any time'),
    'saving an empty grid SAYS the scheduler will treat the teacher as free at any time');

t_group('teacher desk — time off');

$ID_day = (new DateTimeImmutable(mam_session_today()))->modify('+10 days')->format('Y-m-d');
mam_db_insert('class_sessions', ['cohort_id' => $ID_cohort, 'title' => 'Desk lesson', 'scheduled_at' => $ID_day . ' 10:00:00',
    'status' => 'scheduled', 'duration_min' => 60, 'kind' => 'class']);
$ID_req = mam_desk_time_off_request($ID_ins, $ID_day, 'Family wedding');
t_eq($ID_req['affect'], '1 class needs cover', 'a request says which classes it touches');
$ID_t = ''; try { mam_desk_time_off_request($ID_ins, $ID_day, 'Again'); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'already_asked', 'the same day cannot be asked for twice while one is waiting');
$ID_t = ''; try { mam_desk_time_off_request($ID_ins, mam_session_today(), 'Today'); } catch (InvalidArgumentException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'date_not_future', 'today is not a day you can ask for (Lagos day)');
$ID_t = ''; try { mam_desk_time_off_request($ID_ins, '2027-02-30', 'Bad'); } catch (InvalidArgumentException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'bad_date', 'an impossible date is refused');
$ID_t = ''; try { mam_desk_time_off_request($ID_ins, $ID_day, ''); } catch (Throwable $e) { $ID_t = $e->getMessage(); }
t_ok($ID_t !== '', 'a reason is required');

$ID_q = array_values(array_filter(mam_desk_time_off_queue(), fn($r) => $r['id'] === (int) $ID_req['id']));
t_ok(count($ID_q) === 1 && $ID_q[0]['instructor_name'] === 'Desk Teacher', 'the office\'s queue holds it, named');
$ID_t = ''; try { mam_desk_time_off_decide((int) $ID_req['id'], 'declined', null, ''); } catch (InvalidArgumentException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'reason_required', 'a decline needs a reason the teacher will read');
mam_desk_time_off_decide((int) $ID_req['id'], 'approved', null);
t_eq((string) mam_db_row('SELECT status FROM instructor_time_off WHERE id = ?', [(int) $ID_req['id']])['status'], 'approved', 'the office approves');
$ID_t = ''; try { mam_desk_time_off_decide((int) $ID_req['id'], 'declined', null, 'Too late'); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'not_pending', 'a decided request cannot be decided again (compare-and-set)');
t_eq((string) mam_db_row('SELECT status FROM class_sessions WHERE cohort_id = ? AND title = ?', [$ID_cohort, 'Desk lesson'])['status'], 'scheduled',
    'approving time off moves NO class — the timetable is the office\'s');
$ID_day2 = (new DateTimeImmutable(mam_session_today()))->modify('+11 days')->format('Y-m-d');
$ID_req2 = mam_desk_time_off_request($ID_ins, $ID_day2, 'Dentist');
t_eq($ID_req2['affect'], 'No classes that day', 'a day with no classes says so');
$ID_t = ''; try { mam_desk_time_off_withdraw($ID_other, (int) $ID_req2['id']); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'not_pending', 'another teacher cannot withdraw it');
mam_desk_time_off_withdraw($ID_ins, (int) $ID_req2['id']);
t_ok(!array_filter(mam_desk_time_off_list($ID_ins), fn($r) => $r['id'] === (int) $ID_req2['id']), 'a withdrawn request leaves the list');

t_group('teacher desk — training');

$ID_tr = mam_desk_training($ID_ins);
$ID_missing = array_column(array_filter($ID_tr['checks'], fn($c) => $c['state'] === 'missing'), 'type');
t_ok(in_array('reference_1', $ID_missing, true) && in_array('identity', $ID_missing, true),
    'a required check with NO record is listed as missing, not left out');
mam_db_insert('vetting_records', ['instructor_id' => $ID_ins, 'clearance_type' => 'dbs_enhanced', 'issued_on' => date('Y-m-d'), 'expires_on' => date('Y-m-d', strtotime('+2 years'))]);
$ID_tr = mam_desk_training($ID_ins);
t_ok(!in_array('sex_offender_lagos', array_column(array_filter($ID_tr['checks'], fn($c) => $c['state'] === 'missing'), 'type'), true),
    'an Enhanced DBS satisfies the criminal-record limb (MAM_VETTING_ALTERNATIVES), so it is not shown missing');
$ID_c = mam_desk_course_save(['title' => 'First aid at work', 'detail' => 'One Saturday', 'next_on' => '2027-01-16'], null);
mam_desk_training_book($ID_ins, $ID_c);
$ID_t = ''; try { mam_desk_training_book($ID_ins, $ID_c); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'already_booked', 'one request per course');
$ID_row = array_values(array_filter(mam_desk_training($ID_ins)['courses'], fn($c) => $c['id'] === $ID_c))[0] ?? null;
t_eq($ID_row['booking'] ?? null, 'requested', 'Book is a REQUEST until the office confirms it');
mam_desk_training_cancel($ID_ins, $ID_c);
mam_desk_training_book($ID_ins, $ID_c);
$ID_bk = (int) mam_db_row('SELECT id FROM training_bookings WHERE course_id = ? AND instructor_id = ?', [$ID_c, $ID_ins])['id'];
mam_desk_booking_set($ID_bk, 'booked', null);
$ID_t = ''; try { mam_desk_training_cancel($ID_ins, $ID_c); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'not_requested', 'a confirmed place cannot be taken back from the portal (the office handles it)');
mam_desk_course_retire($ID_c);
t_ok(!array_filter(mam_desk_training($ID_ins)['courses'], fn($c) => $c['id'] === $ID_c), 'a retired course leaves the teacher\'s list');
t_ok((bool) mam_db_row('SELECT id FROM training_bookings WHERE id = ?', [$ID_bk]), '…and its bookings are kept');

t_group('teacher desk — family messages');

$ID_m = mam_desk_threads($ID_ins);
t_eq(array_column($ID_m['can_open'], 'student_id'), [$ID_stu], 'the teacher may write to the family of a student they teach, and only one with a guardian');
$ID_t = ''; try { mam_desk_thread_post($ID_ins, ['student_id' => $ID_stranger, 'subject' => 'Hi', 'body' => 'Hello']); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'forbidden', 'a student the teacher does not teach is refused');
$ID_p = mam_desk_thread_post($ID_ins, ['student_id' => $ID_stu, 'subject' => 'Saturday', 'kind' => 'general', 'body' => 'Kemi played well today.']);
t_ok(($ID_p['thread_id'] ?? 0) > 0, 'a conversation opens with the first message');
$ID_parts = array_map('intval', array_column(mam_db_all('SELECT user_id FROM guardian_thread_participants WHERE thread_id = ?', [$ID_p['thread_id']]), 'user_id'));
t_ok(in_array($ID_par, $ID_parts, true), 'the guardian is in it');
t_ok(!in_array($ID_stu, $ID_parts, true), 'the STUDENT is not — a guardian thread never holds a student');
mam_thread_post((int) $ID_p['thread_id'], $ID_par, 'Thank you!');
t_eq(mam_desk_threads($ID_ins)['unread'], 1, 'a family reply counts as unread for the teacher');
$ID_th = mam_desk_thread($ID_ins, (int) $ID_p['thread_id']);
t_eq(count($ID_th['messages']), 2, 'the conversation reads back in order');
t_eq(mam_desk_threads($ID_ins)['unread'], 0, '…and opening it marks it read');
$ID_t = ''; try { mam_desk_thread($ID_other, (int) $ID_p['thread_id']); } catch (RuntimeException $e) { $ID_t = $e->getMessage(); }
t_eq($ID_t, 'forbidden', 'a teacher who is not in the conversation cannot read it');
$ID_sg = mam_desk_thread_post($ID_ins, ['student_id' => $ID_stu, 'subject' => 'A worry', 'kind' => 'safeguarding', 'body' => 'Kemi said something that worried me today.']);
t_ok(isset($ID_sg['concern_id']) && !isset($ID_sg['thread_id']), 'a safeguarding message opens a CONCERN for the officer, not a thread');
t_eq(mam_thread_link('instructor'), '/portal/instructor/#messages', 'a family reply\'s notice opens the teacher\'s Messages screen');

t_group('teacher desk — search and Ask');

$ID_s = mam_desk_search_index($ID_ins);
t_eq(array_column($ID_s['students'], 'name'), ['Kemi Desk'], 'search covers the students this teacher teaches, and no one else');
t_eq(array_column($ID_s['classes'], 'title'), ['Desk Piano'], '…and their classes');
$ID_ans = mam_desk_ask($ID_ins, 'Do I have time off?');
t_ok(str_contains($ID_ans['t'], 'approved') && $ID_ans['go'] === 'availability', 'Ask answers time off from the teacher\'s own requests, and says where');
$ID_ans = mam_desk_ask($ID_ins, 'Am I cleared to teach?');
t_ok(str_starts_with($ID_ans['t'], 'Not yet.') && $ID_ans['src'] !== '', 'Ask answers clearance from the vetting record');
$ID_ans = mam_desk_ask($ID_ins, 'kemi');
t_ok(str_contains($ID_ans['t'], 'Kemi Desk'), 'an unmatched question looks the words up among the teacher\'s students');
$ID_ans = mam_desk_ask($ID_other, 'kemi');
t_ok(!str_contains($ID_ans['t'], 'Kemi Desk'), '…and never finds a student the teacher does not teach');
$ID_ans = mam_desk_ask($ID_ins, 'How much do I earn this month?');
t_ok(str_contains($ID_ans['t'], 'not a pay figure') && !preg_match('/[₦$]\s*\d/u', $ID_ans['t']), 'the taught-hours answer carries no money');
$ID_ans = mam_desk_ask($ID_ins, 'What do I teach today?');
t_ok($ID_ans['src'] === 'Your timetable' && $ID_ans['go'] === 'classes', '"what do I teach today" answers with the day\'s classes, not the to-do list');
t_eq(mam_desk_ask($ID_ins, 'What needs me today?')['src'], 'Today', '…while "what needs me today" still answers with the to-do list');
$ID_t = false; try { mam_desk_ask($ID_ins, '   '); } catch (InvalidArgumentException $e) { $ID_t = true; }
t_ok($ID_t, 'an empty question is refused');
$ID_src = (string) file_get_contents(__DIR__ . '/../modules/portals/lib/instructor-desk.php');
t_ok(!preg_match('/mam_ai_|curl_init|file_get_contents\s*\(\s*[\'"]https?:/', $ID_src), 'Ask calls no model and no outside service — the answers are rules over the records');

t_group('teacher desk — routes and console');

$ID_idx = (string) file_get_contents(__DIR__ . '/../index.php');
foreach (["'/availability'", "'/time-off'", "'/training'", "'/thread-post'", "'/ask'"] as $ID_rt) {
    t_ok((bool) preg_match('#->post\(' . preg_quote($ID_rt, '#') . '[^\n]*mw_csrf\(\)#', $ID_idx), "POST $ID_rt is CSRF-gated");
}
foreach (['messages', 'availability', 'training', 'search'] as $ID_sc) {
    t_ok(in_array($ID_sc, MAM_IPORTAL_SCREENS, true), "'$ID_sc' is a screen the portal route serves");
}
$ID_portal = (string) file_get_contents(__DIR__ . '/../routes/instructor/portal.php');
foreach (['messages', 'availability', 'training', 'search'] as $ID_sc) {
    t_ok(str_contains($ID_portal, "case '$ID_sc':"), "…and '$ID_sc' DISPATCHES (a screen that validates and falls through renders Home)");
}
$ID_admin = (string) file_get_contents(__DIR__ . '/../../admin/index.php');
foreach (['time_off_decide', 'training_course_save', 'training_course_retire', 'training_booking_set'] as $ID_ac) {
    t_ok((bool) preg_match("/'$ID_ac' => 'users'/", $ID_admin), "the console's '$ID_ac' is in \$actionCaps under users");
}
$ID_cv = mam_console_vetting();
t_ok(isset($ID_cv['time_off'], $ID_cv['training']['courses']), 'Staff & vetting reads the time-off queue and the courses');
