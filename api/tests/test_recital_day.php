<?php
/**
 * The Recital Hall on the day (recital-day.php, schema v126): the crew and its
 * vetting, arrival and collection of children, the hall, the time cap, music
 * rights, the run sheet and the printed programme.
 */
declare(strict_types=1);

$RD_t = gmdate('YmdHis') . random_int(100, 999);
$RD_u = static fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "rd.$tag.$RD_t@test.local", 'name' => ucfirst($tag) . ' Day',
    'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$RD_admin = $RD_u('office', 'admin');
$RD_teach = $RD_u('teacher', 'instructor');
$RD_helper = $RD_u('helper', 'instructor');
$RD_kid = $RD_u('kemi', 'student');
$RD_kid2 = $RD_u('tobi', 'student');
$RD_adult = $RD_u('ada', 'student');
$RD_mum = $RD_u('mum', 'parent');
mam_db_insert('parent_links', ['parent_id' => $RD_mum, 'student_id' => $RD_kid]);
// An adult performer: a date of birth on their customer record says so.
mam_db_insert('customers', ['email' => "rd.ada.$RD_t@test.local", 'first_name' => 'Ada', 'last_name' => 'Day', 'dob' => '1990-01-01']);
$RD_threw = static function (callable $fn) { try { $fn(); return null; } catch (\Throwable $e) { return $e->getMessage(); } };

$RD_id = mam_recital_create(['title' => 'Day Recital ' . $RD_t, 'starts_at' => mam_session_wall(time() + 3 * 86400), 'interval_min' => 10], $RD_admin);
mam_recital_update($RD_id, ['max_piece_min' => 6, 'capacity' => 5, 'guests_per_performer' => 3], $RD_admin);
mam_recital_set_status($RD_id, 'open', $RD_admin);

t_group('recital day — the time cap is checked when a piece is put forward');
t_eq($RD_threw(fn() => mam_recital_propose($RD_id, $RD_kid, ['title' => 'A long sonata', 'duration_min' => 12])), 'too_long', 'a piece over the recital\'s cap is refused');
$RD_i1 = mam_recital_propose($RD_id, $RD_kid, ['title' => 'Minuet in G', 'composer' => 'J. S. Bach (1685–1750)', 'duration_min' => 3]);
$RD_i2 = mam_recital_propose($RD_id, $RD_kid2, ['title' => 'New song', 'composer' => 'Living Composer (b. 1980)', 'duration_min' => 4]);
$RD_i3 = mam_recital_propose($RD_id, $RD_adult, ['title' => 'Etude', 'composer' => 'Someone (1900–1990)', 'duration_min' => 5]);
t_ok($RD_i1 > 0 && $RD_i3 > 0, '…a piece within it is accepted for consideration');
foreach ([$RD_i1, $RD_i2, $RD_i3] as $RD_i) mam_recital_decide($RD_i, 'accepted', $RD_admin);

t_group('recital day — the hall: capacity, an allowance per performer, a family RSVP');
t_eq($RD_threw(fn() => mam_recital_rsvp($RD_id, $RD_mum, $RD_kid, 4)), 'over_allowance', 'more guests than each performer may bring is refused');
t_eq($RD_threw(fn() => mam_recital_rsvp($RD_id, $RD_mum, $RD_kid2, 1)), 'not_your_child', 'a guardian answers only for their own child');
t_eq(mam_recital_rsvp($RD_id, $RD_mum, $RD_kid, 3)['taken'], 3, 'a guardian asks for three seats');
t_eq(mam_recital_rsvp($RD_id, $RD_mum, $RD_kid, 2)['taken'], 2, 'answering again REPLACES the earlier answer, never adds to it');
t_eq($RD_threw(fn() => mam_recital_rsvp($RD_id, $RD_adult, $RD_adult, 3) && mam_recital_rsvp($RD_id, $RD_kid2, $RD_kid2, 1)), 'hall_full', 'past the hall\'s capacity is refused');
t_ok(mam_recital_seats($RD_id)['full'], '…and the hall reads full');

t_group('recital day — supervising adults are vetted; the office is told when there are too few');
t_eq(count(mam_recital_child_ids($RD_id)), 2, 'two children on the programme (unknown age counts as a child); the adult does not count');
$RD_sup = mam_recital_supervision($RD_id);
t_eq([$RD_sup['needed'], $RD_sup['ok']], [2, false], 'children on the programme need at least two cleared adults');
t_ok((bool) array_filter(mam_recital_date_checks(mam_recital($RD_id)), fn($c) => $c['kind'] === 'supervision'), 'the date checks say so');
mam_setting_set('safeguarding_gate_mode', 'enforce');
t_eq($RD_threw(fn() => mam_recital_crew_add($RD_id, $RD_helper, 'chaperone', $RD_admin)), 'not_cleared', 'under enforce, an adult with no clearance cannot supervise children');
t_ok(mam_recital_crew_add($RD_id, $RD_helper, 'usher', $RD_admin)['warning'] === null, '…but can usher, which supervises nobody');
mam_setting_set('safeguarding_gate_mode', 'warn');
t_ok(mam_recital_crew_add($RD_id, $RD_helper, 'chaperone', $RD_admin)['warning'] !== null, 'under warn they are added, with the gap said aloud');
t_eq($RD_threw(fn() => mam_recital_crew_add($RD_id, $RD_kid2, 'usher', $RD_admin)), 'not_an_adult_helper', 'a student cannot be on the crew');
foreach (MAM_VETTING_REQUIRED as $RD_type) {
    foreach ([$RD_teach, $RD_admin] as $RD_who) mam_vetting_record($RD_who, $RD_type, $RD_admin, gmdate('Y-m-d'), gmdate('Y-m-d', time() + 365 * 86400));
}
mam_recital_crew_add($RD_id, $RD_teach, 'chaperone', $RD_admin);
mam_recital_crew_add($RD_id, $RD_admin, 'lead', $RD_admin);
t_ok(mam_recital_supervision($RD_id)['ok'], 'two cleared adults: the programme is supervised');

t_group('recital day — music rights from the composer\'s dates');
t_eq(mam_recital_composer_death_year('J. S. Bach (1685–1750)'), 1750, 'a composer\'s dates are read');
t_eq(mam_recital_rights_of(['composer' => 'J. S. Bach (1685–1750)'], 2026), 'public_domain', 'Bach is public domain');
t_eq(mam_recital_rights_of(['composer' => 'Someone (1900–1990)'], 2026), 'unknown', 'a composer who died in 1990 is still in copyright (life + 70)');
t_eq(mam_recital_rights_of(['composer' => 'Someone (1900–1955)'], 2026), 'public_domain', '…one who died in 1955 is not');
t_eq(mam_recital_rights_of(['composer' => 'Living Composer (b. 1980)'], 2026), 'unknown', 'no death year: never assumed free');
t_eq(mam_recital_rights_of(['composer' => 'Someone (1900–1990)', 'rights' => 'licensed'], 2026), 'licensed', 'what the office recorded wins');
t_ok((bool) array_filter(mam_recital_date_checks(mam_recital($RD_id)), fn($c) => $c['kind'] === 'rights'), 'pieces possibly in copyright are listed for the office');

t_group('recital day — arrival, and a child leaves only with an authorised adult');
t_eq($RD_threw(fn() => mam_recital_check_in($RD_id, $RD_mum, $RD_admin)), 'not_performing', 'only performers are checked in');
t_ok(mam_recital_check_in($RD_id, $RD_kid, $RD_admin), 'a child is checked in');
t_ok(!mam_recital_check_in($RD_id, $RD_kid, $RD_admin), '…once: the first arrival time stands');
mam_recital_check_in($RD_id, $RD_adult, $RD_admin);
t_eq($RD_threw(fn() => mam_recital_collect($RD_id, $RD_kid2, $RD_admin, $RD_mum)), 'not_checked_in', 'a child never checked in cannot be signed out');
t_eq($RD_threw(fn() => mam_recital_collect($RD_id, $RD_kid, $RD_admin, null, 'Uncle Bayo')), 'not_an_authorised_adult', 'an adult nobody named cannot take a child');
t_eq($RD_threw(fn() => mam_recital_collect($RD_id, $RD_kid, $RD_admin, $RD_helper)), 'not_an_authorised_adult', 'an account that is not the child\'s guardian cannot either');
t_eq($RD_threw(fn() => mam_recital_collector_add($RD_id, $RD_kid, $RD_helper, 'Uncle Bayo')), 'not_your_child', 'only the child\'s guardian names a collector');
mam_recital_collector_add($RD_id, $RD_kid, $RD_mum, 'Uncle Bayo', '0803 000 0000');
t_ok(mam_recital_collect($RD_id, $RD_kid, $RD_admin, null, 'uncle bayo'), 'the adult the guardian named may collect (name checked, any case)');
t_ok(mam_recital_collect($RD_id, $RD_adult, $RD_admin), 'an adult performer signs themself out');
$RD_reg = array_column(mam_recital_register($RD_id), null, 'student_id');
t_eq([$RD_reg[$RD_kid]['state'], $RD_reg[$RD_kid2]['state'], $RD_reg[$RD_adult]['state']], ['gone', 'expected', 'gone'], 'the door register reads gone / expected / gone');

t_group('recital day — a child not collected goes to the safeguarding officer, once');
$RD_late = mam_recital_create(['title' => 'Late Recital ' . $RD_t, 'starts_at' => mam_session_wall(time() - 6 * 3600)], $RD_admin);
mam_db_update('recitals', ['status' => 'programmed'], ['id' => $RD_late]);
$RD_li = (int) mam_db_insert('recital_items', ['recital_id' => $RD_late, 'student_id' => $RD_kid2, 'title' => 'Waltz', 'duration_min' => 3, 'status' => 'accepted']);
mam_db_insert('recital_attendance', ['recital_id' => $RD_late, 'student_id' => $RD_kid2, 'arrived_at' => mam_session_wall(time() - 6 * 3600)]);
$RD_before = (int) mam_db_row('SELECT COUNT(*) AS n FROM safeguarding_concerns WHERE about_id = ?', [$RD_kid2])['n'];
t_eq(mam_recital_uncollected_sweep(), 1, 'a child still signed in hours after the end is raised');
t_ok((int) mam_db_row('SELECT COUNT(*) AS n FROM safeguarding_concerns WHERE about_id = ?', [$RD_kid2])['n'] > $RD_before, '…as a concern about that child');
t_eq(mam_recital_uncollected_sweep(), 0, '…once, not on every run');

t_group('recital day — completing reads the door register');
mam_db_update('recitals', ['starts_at' => mam_session_wall(time() - 3600)], ['id' => $RD_id]);
mam_db_update('recitals', ['status' => 'programmed'], ['id' => $RD_id]);
mam_recital_set_status($RD_id, 'completed', $RD_admin);
$RD_st = array_column(mam_db_all('SELECT id, status FROM recital_items WHERE recital_id = ?', [$RD_id]), 'status', 'id');
t_eq([$RD_st[$RD_i1], $RD_st[$RD_i2], $RD_st[$RD_i3]], ['performed', 'withdrawn', 'performed'],
    'with a register kept, a performer never checked in did not perform — no repertoire, badge or mastery claims it');

t_group('recital day — the run sheet and the printed programme');
$RD_rs = mam_recital_run_sheet($RD_id);
t_ok(count($RD_rs['rows']) >= 2 && isset($RD_rs['rows'][0]['presence']), 'the run sheet lists each item with whether the performer is here');
$RD_pdf = mam_recital_programme_pdf($RD_id);
t_ok(str_starts_with($RD_pdf, '%PDF'), 'a published programme prints as a PDF');
$RD_who = array_column(array_filter(mam_recital_programme_lines($RD_id), fn($l) => $l[0] === 'who'), 1);
t_ok(in_array('Kemi', $RD_who, true) && !in_array('Kemi Day', $RD_who, true), 'a child without media consent is a first name on paper too');
$RD_draft = mam_recital_create(['title' => 'Draft ' . $RD_t], $RD_admin);
t_eq($RD_threw(fn() => mam_recital_programme_pdf($RD_draft)), 'not_published', 'an unpublished programme is not printed');

t_group('recital day — the guardian is shown the evening\'s arrangements, for their own child');
mam_db_insert('parent_links', ['parent_id' => $RD_mum, 'student_id' => $RD_kid2]);
mam_db_update('recitals', ['guests_per_performer' => 3], ['id' => $RD_late]);
mam_recital_collector_add($RD_late, $RD_kid2, $RD_mum, 'Auntie Bisi Day');
$RD_g = mam_recital_for_guardian($RD_kid2, $RD_mum)['upcoming'];
$RD_gd = $RD_g ? ($RD_g[0]['day'] ?? null) : null;
t_ok($RD_gd && $RD_gd['recital_id'] === $RD_late && $RD_gd['per_performer'] === 3, 'an upcoming recital carries the seats allowance');
t_eq($RD_gd ? array_column($RD_gd['collectors'], 'name') : null, ['Auntie Bisi Day'], '…and the adults named to collect the child');
t_ok(!isset((mam_recital_for_guardian($RD_kid2)['upcoming'][0] ?? [])['day']), 'without a guardian the arrangements are not attached');
t_ok(str_contains((string) file_get_contents(__DIR__ . '/../routes/parent/recital.php'), "mam_parent_scope_allows(\$pid, \$sid, 'reports')"),
    'the guardian route asks the same grant as the rest of the recital card');

foreach ([$RD_id, $RD_late, $RD_draft] as $RD_r) mam_db()->prepare('DELETE FROM recitals WHERE id = ?')->execute([$RD_r]);
mam_db()->prepare('DELETE FROM vetting_records WHERE instructor_id IN (?, ?)')->execute([$RD_teach, $RD_admin]);
