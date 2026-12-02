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

t_group('ux psychology — a guardian never sees practice (MAM_PARENT_NEVER), and the child is told the truth');

$UP_kid = $UP_u('kid', 'student');
foreach ([0, 1, 2] as $d) mam_db_insert('practice_logs', ['student_id' => $UP_kid, 'minutes' => 25, 'logged_on' => gmdate('Y-m-d', time() - $d * 86400), 'created_at' => gmdate('Y-m-d H:i:s')]);
$UP_par = (int) mam_parent_link("up.parent.$UP_now@test.local", $UP_kid)['parent_id'];
t_ok(in_array('practice_logs', MAM_PARENT_NEVER, true), 'practice logs are a scope no guardian is ever granted');
$UP_gv = mam_growth_view($UP_kid, $UP_user($UP_par));
t_eq(array_values(array_filter(array_column($UP_gv['timeline']['weeks'], 'practice_min'), static fn($v) => $v !== null)), [],
    'the guardian\'s growth view carries no weekly practice minutes');
t_eq($UP_gv['timeline']['practice'], null, 'nor the streak');
t_eq(array_filter($UP_gv['timeline']['summary'] ?? [], static fn($x) => ($x['key'] ?? '') === 'practice'), [], 'nor the practice trend line');
t_ok(!empty($UP_gv['practice_private']), 'and the screen is told why, so it can say so');
$UP_sv = mam_growth_view($UP_kid, $UP_user($UP_kid));
t_ok(array_sum(array_map('intval', array_column($UP_sv['timeline']['weeks'], 'practice_min'))) >= 75, 'the student still sees their own practice');
t_eq(count(array_filter(mam_wins_feed($UP_kid, 20, false), static fn($w) => str_starts_with((string) $w['text'], 'Practised'))), 0,
    'the guardian\'s wins feed has no "Practised N min" line');
t_ok(count(array_filter(mam_wins_feed($UP_kid, 20), static fn($w) => str_starts_with((string) $w['text'], 'Practised'))) > 0, 'the student\'s own feed keeps them');
$UP_home = mam_sportal_home($UP_kid);
t_ok(stripos($UP_home['streak_private'], 'teachers can see') !== false, 'the student is told, truthfully, that their teachers can see their practice');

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
