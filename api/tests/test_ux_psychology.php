<?php
/**
 * The UX-psychology pass (docs/design/2026-12-ux-psychology/): six principles
 * applied where the product's own refusals allow. Every assertion pins a
 * TRUTH the nudge depends on — a default that is said aloud, a "to go" count
 * computed by the real threshold, a date that is the real date, a saving that
 * is the real arithmetic — and the privacy fix the audit found on the way.
 */
declare(strict_types=1);

$UP_now = gmdate('YmdHis') . random_int(100, 999);
$UP_u = static fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "up.$tag.$UP_now@test.local", 'name' => ucfirst($tag) . ' Psych',
    'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$UP_user = static fn(int $id) => mam_db_row('SELECT * FROM users WHERE id = ?', [$id]);

t_group('ux psychology — a guardian sees practice as PROGRESS, never the log\'s notes; the child is told exactly that');

$UP_kid = $UP_u('kid', 'student');
foreach ([0, 1, 2] as $d) mam_db_insert('practice_logs', ['student_id' => $UP_kid, 'minutes' => 25, 'notes' => 'SECRET-NOTE-' . $d,
    'logged_on' => gmdate('Y-m-d', strtotime(mam_session_today() . ' 12:00:00 UTC') - $d * 86400), 'created_at' => gmdate('Y-m-d H:i:s')]);
$UP_par = (int) mam_parent_link("up.parent.$UP_now@test.local", $UP_kid)['parent_id'];
$UP_gv = mam_growth_view($UP_kid, $UP_user($UP_par));
t_ok(array_sum(array_map('intval', array_column($UP_gv['timeline']['weeks'], 'practice_min'))) >= 75, 'the guardian\'s growth view shows the weekly practice minutes (owner, 2026-12-02)');
t_ok(!str_contains(json_encode($UP_gv), 'SECRET-NOTE'), '…and never a word of the log\'s notes');
$UP_ws = mam_parent_weekly_status($UP_kid);
t_ok(is_array($UP_ws['practice']) && $UP_ws['practice']['last7_min'] >= 50 && count($UP_ws['practice']['week_days']) === 7,
    'the child card carries minutes over the last seven days and this week\'s days');
t_eq(array_keys($UP_ws['practice']), ['last7_min', 'streak', 'week_days'], '…figures only: no notes, no focus, no rows');
t_ok(!str_contains(json_encode($UP_ws), 'SECRET-NOTE'), '…and no note text anywhere in the weekly status');
t_ok(count(array_filter(mam_wins_feed($UP_kid, 20), static fn($w) => str_starts_with((string) $w['text'], 'Practised'))) > 0, 'practice wins reach the family');
$UP_dash = (string) file_get_contents(dirname(__DIR__) . '/routes/parent/dashboard.php');
t_ok(str_contains($UP_dash, 'mam_wins_feed($sid, 4)'), 'the guardian dashboard\'s "Lately" includes practice');
$UP_home = mam_sportal_home($UP_kid);
t_ok(stripos($UP_home['streak_private'], 'teachers see') !== false && stripos($UP_home['streak_private'], 'family sees how much') !== false,
    'the student is told, truthfully: teachers see their practice, the family sees how much, not the notes');
t_ok(in_array('practice_logs', MAM_PARENT_NEVER, true), 'the raw log (its notes, what was played) is still never a guardian scope');

t_group('ux psychology — smart defaults are bounded: a practice log is today or yesterday, nothing else');

$UP_noon = gmmktime(11, 0, 0, 6, 10, 2026);   // 12:00 in Lagos
t_eq(mam_practice_log_day('2026-06-09', $UP_noon), '2026-06-09', 'yesterday is honoured — a forgotten evening need not cost a kept streak');
t_eq(mam_practice_log_day('2026-06-08', $UP_noon), '2026-06-10', 'two days back is not: it is filed today');
t_eq(mam_practice_log_day('2026-06-11', $UP_noon), '2026-06-10', 'a future date is never honoured');
t_eq(mam_practice_log_day(null, $UP_noon), '2026-06-10', 'no date means today');
t_eq(mam_practice_log_day(null, gmmktime(23, 30, 0, 6, 9, 2026)), '2026-06-10', 'at 00:30 in Lagos (23:30 UTC) "today" is already the 10th — a Lagos day, not the server\'s');
$UP_route = (string) file_get_contents(dirname(__DIR__) . '/routes/student/practice-log.php');
t_ok(str_contains($UP_route, 'mam_practice_log_day('), 'and the route files the log through that rule, not the client\'s date');

t_group('ux psychology — the goal gradient counts with the tier\'s own thresholds');

t_eq(mam_lesson_tier_to_next(1, 1, 10, 0)['lessons'], 2, 'Starter → Apprentice at 25% of 10 lessons: 3 needed, 1 done, 2 to go');
t_ok(mam_lesson_tier_to_next(1, 1, 10, 0)['almost'], '…which is "almost there"');
t_eq(mam_lesson_tier_to_next(1, 0, 10, 0)['almost'], false, 'three to go is not');
$UP_t2 = mam_lesson_tier_to_next(2, 4, 10, 1);
t_eq([$UP_t2['lessons'], $UP_t2['exams']], [1, 1], 'Apprentice → Practitioner: half the lessons AND two exams — one of each to go');
t_eq(mam_lesson_tier_to_next(3, 6, 10, 2)['almost'], false, 'a tier that needs an exam AVERAGE never says "almost": an average is not a count');
t_eq(mam_lesson_tier_to_next(4, 9, 10, 2)['lessons'], 1, 'Expert → Master needs every lesson');
t_eq(mam_lesson_tier_to_next(6, 10, 10, 9), null, 'the top tier has nothing further');
foreach ([[1, 4], [2, 7], [3, 9], [4, 13]] as [$tier, $total]) {
    $need = mam_lesson_tier_to_next($tier, 0, $total, 5)['lessons'];
    $th = [1 => 25, 2 => 50, 3 => 75, 4 => 100][$tier];
    t_ok((int) floor($need * 100 / $total) >= $th && ($need === 0 || (int) floor(($need - 1) * 100 / $total) < $th),
        "tier $tier of $total lessons: exactly the number the tier rule needs ($need), not one more or less");
}

t_group('ux psychology — the contrast is the real arithmetic: a plan preview is the plan');

t_eq(mam_fee_plan_split(100000, 3), [33334, 33333, 33333], 'the remainder goes on the first instalment');
t_eq(array_sum(mam_fee_plan_split(9999901, 3)), 9999901, 'the parts always add back to the balance');
t_eq(mam_fee_plan_split(90000, 3), [30000, 30000, 30000], 'an even balance splits evenly');
$UP_fees = (string) file_get_contents(dirname(__DIR__) . '/modules/finance/lib/fees.php');
t_ok(substr_count($UP_fees, 'mam_fee_plan_split(') >= 3, 'the plan AND its preview both use the one split (definition + two callers)');
t_ok(!str_contains($UP_fees, '$each + ($i === 1 ? $rem : 0)'), 'the plan no longer carries its own copy of the split');

t_group('ux psychology — an optional consent is not dressed as an alarm');

$UP_g = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/portal-guardian.js');
$UP_cons = substr($UP_g, (int) strpos($UP_g, 'null = not answered yet'), 900);
t_ok(!str_contains($UP_cons, 'is-urgent') && !str_contains($UP_cons, "'is-bad'"), 'an unanswered consent card has no urgent frame and no red icon');
t_ok(str_contains($UP_cons, 'changes nothing else'), 'and it says the answer changes nothing else');

t_group('ux psychology — the application gives before it asks, and every default is said aloud');

$UP_root = dirname(__DIR__, 2);
$UP_af = (string) file_get_contents($UP_root . '/assets/js/apply-flow.js');
preg_match("/function order\(\) \{.*?var p = prog\(\), o = \[([^\]]*)\]/s", $UP_af, $UP_m);
$UP_first = array_map(static fn($x) => trim($x, " '"), explode(',', $UP_m[1] ?? ''));
t_eq($UP_first, ['who', 'instrument', 'dob', 'prog'], 'the course questions — and the recommendation and fee — come before the name (reciprocity)');
t_ok(strpos($UP_af, "o.push('focus', 'mode', 'name', 'sex', 'contact'") !== false, 'the name and sex are asked after the course is chosen');
preg_match("/var FUNNEL = \[([^\]]*)\]/", $UP_af, $UP_f);
t_eq(substr_count($UP_f[1] ?? '', "'"), 34, 'the funnel keeps its 17 fixed screen names, so console step numbers mean what they meant');
t_ok(str_contains($UP_af, "if (k === 'prog' && !s.f.prog && recProg())") && str_contains($UP_af, 'We have selected <strong>'),
    'the recommended programme is preselected only when nothing is chosen, and the screen SAYS it was chosen for them');
t_ok(!preg_match("/s\.f\.(terms|photo|media|pay)\s*=\s*'?(true|yes|card)/", substr($UP_af, (int) strpos($UP_af, 'function go(k)'), 900)),
    'no default is ever set on consent, terms or payment');
t_ok(!str_contains($UP_af, 'Most chosen'), 'no "Most chosen" badge: no count of choices backs it');
t_ok(str_contains($UP_af, "'Step ' + all.length + ' of ' + all.length + ' · last step'"), 'review and payment are still counted steps — the count never stops short');
t_ok(str_contains($UP_af, "Math.round((i + 1) / o.length * 100)"), 'the bar credits the step you are on, and reaches 100% only when done');
t_ok(str_contains($UP_af, "qs.get('discipline')") && str_contains($UP_af, "qs.get('extra')"), 'an instrument or extra courses chosen on another page are not asked again');
t_ok(str_contains($UP_af, 'Welcome back — we kept your answers'), 'a restored draft is said on the question itself, so a phone sees it too');

t_group('ux psychology — the dark patterns the audit found are gone');

t_ok(!str_contains((string) file_get_contents($UP_root . '/index.php'), 'Places each intake are limited'), 'no scarcity claim no capacity backs');
$UP_book = (string) file_get_contents($UP_root . '/book.php');
t_ok(!str_contains($UP_book, 'Refundable within 24h') && !str_contains($UP_book, 'non-refundable after 24 hours'),
    '/book no longer contradicts the class policy on refunds');
t_ok(str_contains((string) file_get_contents($UP_root . '/policies.php'), 'non-refundable registration fee'), '…which still says what /book now says');
$UP_ty = (string) file_get_contents($UP_root . '/thank-you.php');
t_ok(!str_contains($UP_ty, 'stored in your browser') && !str_contains($UP_ty, 'within <strong>24 hours</strong>'), '/thank-you makes no promise the flow does not keep');
t_ok(!str_contains((string) file_get_contents($UP_root . '/pathways.php'), "'Most popular'") && !str_contains((string) file_get_contents($UP_root . '/compare.php'), "'Most chosen'"),
    'no popularity badge without a count behind it');
$UP_sch = (string) file_get_contents($UP_root . '/schools.php');
t_ok(!str_contains($UP_sch, 'discipline=rhythm') && !str_contains($UP_sch, 'discipline=metamusic'), '/schools links only to instruments the form knows');

t_group('ux psychology — the facts behind the public nudges are the calendar\'s and the fee table\'s');

$UP_fees = site_fees();
t_ok(in_array($UP_fees['termWeeks'], array_column(MAM_SESSION_DEFS, 'weeks'), true), 'the per-week figure divides by a real term length');
t_ok($UP_fees['siblingPct'] > 0 && !isset($UP_fees['siblingCap']), 'the sibling percentage is published; its cap (in the invoice currency) is not printed beside dollars');
$UP_start = site_intake_start();
t_ok($UP_start === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $UP_start) === 1, 'the term start is a real date or nothing — never a made-up one');
t_eq(site_date_long('2027-01-11'), 'Monday 11 January', 'and it is said as a date a family reads');

t_group('ux psychology — getting started: grouped by who acts, money never an item, gone when complete');

$UP_new = $UP_u('newbie', 'student');
$UP_o = mam_onboarding_for($UP_new, 'student');
t_ok(is_array($UP_o) && $UP_o['total'] > 0, 'a new student has a getting-started list');
$UP_keys = array_column(array_merge($UP_o['yours'], $UP_o['learner'], $UP_o['academy']), 'key');
t_eq(count($UP_keys), $UP_o['total'], 'every item appears exactly once across the groups');
t_ok(!array_intersect($UP_keys, ['fee', 'fees', 'payment', 'invoice', 'money']), 'money is never an onboarding item');
t_ok(!array_intersect(array_column($UP_o['yours'], 'key'), ['number', 'card', 'learning', 'attended', 'guardian']),
    'the academy\'s work is never listed as the student\'s');
t_ok(!in_array('consent', array_column($UP_o['yours'], 'key'), true), 'a child\'s consents are not shown as the child\'s to give');
t_eq($UP_o['almost'], ($UP_o['total'] - $UP_o['done']) <= 2, '"almost there" only with one or two left');
$UP_par2 = (int) mam_parent_link("up.parent2.$UP_now@test.local", $UP_new)['parent_id'];
$UP_og = mam_onboarding_for($UP_new, 'guardian');
t_ok(in_array('consent', array_column($UP_og['yours'], 'key'), true), 'for the guardian, consents ARE theirs to give');
t_eq(array_column(array_filter($UP_og['yours'], static fn($i) => $i['key'] === 'consent'), 'screen'), ['consents'], '…with the screen to do it on');
t_ok(in_array('account', array_column($UP_og['learner'], 'key'), true), 'signing in is the child\'s, not the guardian\'s');

t_group('ux psychology — motion marks change, never presence');

$UP_css = (string) file_get_contents($UP_root . '/assets/css/portal-v2.css');
t_ok(str_contains($UP_css, '.p-onb-item.is-new i { animation: p-pop') && str_contains($UP_css, '.p-row.is-new { animation: p-rise'), 'only an item marked new animates');
$UP_rm = substr($UP_css, (int) strpos($UP_css, '@media (prefers-reduced-motion: reduce)'), 2600);
t_ok(str_contains($UP_rm, 'p-fade'), 'under reduced motion the change still fades in, without moving');
foreach (['portal-student.js', 'portal-guardian.js'] as $UP_f) {
    $UP_js = (string) file_get_contents($UP_root . '/assets/js/' . $UP_f);
    t_ok(str_contains($UP_js, 'if (Array.isArray(seen))'), "$UP_f: a first visit (nothing seen yet) marks nothing new, so nothing moves");
}

t_group('ux psychology — scheduling defaults come from the class\'s own last session, and say so');

$UP_sd = mam_iportal_schedule_defaults([
    ['id' => 1, 'scheduled_at' => '2026-11-24 17:30:00', 'duration_min' => 90, 'room' => 'Studio B', 'kind' => 'class', 'status' => 'held'],
    ['id' => 2, 'scheduled_at' => '2026-12-01 17:30:00', 'duration_min' => 90, 'room' => 'Studio B', 'kind' => 'class', 'status' => 'held'],
    ['id' => 3, 'scheduled_at' => '2026-12-08 09:00:00', 'duration_min' => 30, 'room' => 'Hall', 'kind' => 'rehearsal', 'status' => 'cancelled'],
], '2026-12-02');
t_eq([$UP_sd['time'], $UP_sd['minutes'], $UP_sd['room'], $UP_sd['weekday']], ['17:30', 90, 'Studio B', 2], 'the latest session that ran sets time, length, room and weekday (a cancelled one does not)');
t_eq($UP_sd['date'], '2026-12-08', 'the date is the next Tuesday after today');
t_ok(str_contains($UP_sd['basis'], 'last session'), 'and the form is told where the defaults came from');
$UP_sd2 = mam_iportal_schedule_defaults([['id' => 9, 'scheduled_at' => '2026-12-15 10:00:00', 'duration_min' => 60, 'room' => null, 'kind' => 'class', 'status' => 'scheduled']], '2026-12-02');
t_eq($UP_sd2['date'], '2026-12-22', 'with a session already booked, the default is the week AFTER it, never a date already taken');
t_eq(mam_iportal_schedule_defaults([], '2026-12-02'), null, 'no history, no claim');
