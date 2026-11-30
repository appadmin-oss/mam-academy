<?php
/**
 * The student classic dashboard is RETIRED (2026-11-30).
 *
 * `portal/student/classic.html` was the ~3,100-line legacy dashboard that kept
 * serving the tabs the redesigned portal had not rebuilt. Every capability it
 * carried now has a screen in the student portal v2, inside one of the five
 * destinations, and the page only forwards. This file holds that to the code:
 *
 *   1. INVENTORY — every API call the classic page made is either used by the
 *      v2 portal (its app, or a read provider calling the same lib) or listed
 *      as a deliberate drop, with its reason in the build notes. Nothing is
 *      dropped silently.
 *   2. REDIRECT — every classic `#tab` maps onto a screen the v2 router has,
 *      and the classic page forwards the hash rather than keeping a copy of it.
 *   3. NO LINKS — nothing in the product still points at the retired page.
 *   4. THE NEW SCREENS — what each provider reads, and the refusals each keeps
 *      at the layer the markup reads from (no raw score, no provisional mark,
 *      no re-printed secret, nothing offered that the server would refuse).
 *
 * Inventory: docs/design/2026-08-portal-redesign/BUILD-NOTES-student-classic-retirement.md
 */
declare(strict_types=1);

$SC_root  = dirname(__DIR__, 2);
$SC_js    = (string) file_get_contents($SC_root . '/assets/js/portal-student.js');
$SC_html  = (string) file_get_contents($SC_root . '/portal/student/index.html');
$SC_lib   = (string) file_get_contents(MAM_API_ROOT . '/modules/portals/lib/student-portal.php');
$SC_doc   = (string) @file_get_contents($SC_root . '/docs/design/2026-08-portal-redesign/BUILD-NOTES-student-classic-retirement.md');
$SC_page  = (string) file_get_contents($SC_root . '/portal/student/classic.html');

/* ── 1 · Inventory: every classic API call is carried or deliberately dropped ── */

t_group('classic retired — every API call the classic dashboard made is accounted for');

/* The complete list of calls the classic page made, captured from the file at
   HEAD before it was replaced (`grep API.request` + the two MAM_API helpers +
   the shared kit's session list + the two document links). Each is answered
   by WHERE the v2 portal now does it: a string the v2 app sends, or a lib
   function a v2 read provider calls. */
$SC_carried = [
    'student/session-attendance' => ['lib', 'mam_sportal_attend('],
    'student/surveys'            => ['js',  "'student/surveys'"],
    'student/upcoming-sessions'  => ['lib', 'mam_student_upcoming_sessions('],
    'student/curriculum'         => ['lib', 'mam_lms_full_program_curriculum('],
    'courses'                    => ['lib', 'mam_lms_catalog('],
    'course/outline'             => ['lib', 'mam_lms_full_program_curriculum('],
    'student/add-course'         => ['js',  "'student/add-course'"],
    'student/courses'            => ['lib', 'mam_lms_student_courses('],
    'student/waitlist'           => ['js',  "'student/waitlist'"],
    'student/recitals'           => ['js',  "'student/recitals'"],
    'student/repertoire'         => ['js',  "'student/repertoire'"],
    'student/challenges'         => ['js',  "'student/challenges'"],
    'student/practice-log'       => ['js',  "'student/practice-log'"],
    'student/practice-coach'     => ['js',  "'student/practice-coach'"],
    'student/assignment-complete'=> ['js',  "'student/assignment-complete'"],
    'student/submit'             => ['js',  "'student/submit'"],
    'student/submissions'        => ['lib', 'mam_lms_student_submissions('],
    'student/makeup'             => ['lib', 'mam_makeup_suggestions('],
    'student/checkin'            => ['js',  "'student/checkin'"],
    'student/accountability'     => ['js',  "'student/accountability'"],
    'student/mastery'            => ['lib', 'mam_mastery_publishable('],
    'student/preclass'           => ['js',  "'student/preclass'"],
    'student/reschedule'         => ['js',  "'student/reschedule'"],
    'referrals'                  => ['lib', 'mam_referral_view('],
    'payment/initialize'         => ['js',  'API.initializePayment('],
    'student/avatar'             => ['js',  "'student/avatar'"],
    'student/update-profile'     => ['js',  "'student/update-profile'"],
    'auth/change-password'       => ['js',  "'auth/change-password'"],
    'student/progress'           => ['js',  "'student/progress'"],
    'student/session-reports'    => ['lib', 'mam_student_session_reports('],
    'student/feedback'           => ['js',  "'student/feedback'"],
    'student/tickets'            => ['js',  "'student/tickets"],
    'auth/sessions'              => ['js',  "'auth/sessions'"],
    'auth/revoke-session'        => ['js',  "'auth/revoke-session'"],
    'auth/revoke-others'         => ['js',  "'auth/revoke-others'"],
    '/api/invoice/'              => ['js',  'href="/api/invoice/'],
    '/api/certificate/'          => ['js',  'href="/api/certificate/'],
    'upload/headshot'            => ['js',  'MAM_HEADSHOT.upload('],
];
/* Deliberate drops. Each has its reason in the build notes, under its name. */
$SC_dropped = [
    'student/ai-narrative' => 'composes a note from raw course totals',
    'student/assessments'  => 'per-component raw scores and a weighted total',
    'student/grades'       => 'GPA, a mean score and a term trend',
    'student/dashboard'    => 'one request per screen',
    'payment/verify'       => 'the gateway redirect',
];
foreach ($SC_carried as $SC_call => [$SC_where, $SC_needle]) {
    $SC_hay = $SC_where === 'js' ? $SC_js : $SC_lib;
    t_ok(strpos($SC_hay, $SC_needle) !== false,
        "classic '$SC_call' is carried by the v2 " . ($SC_where === 'js' ? 'app' : 'providers') . " ($SC_needle)");
}
t_ok($SC_doc !== '', 'the inventory is written down');
foreach ($SC_dropped as $SC_call => $SC_why) {
    t_ok(strpos($SC_doc, $SC_call) !== false && stripos($SC_doc, $SC_why) !== false,
        "classic '$SC_call' is DROPPED on purpose, and the build notes say why ($SC_why)");
}
t_eq(array_values(array_intersect(array_keys($SC_carried), array_keys($SC_dropped))), [],
    'no call is both carried and dropped');

/* ── 2 · The redirect map ──────────────────────────────────────────────────── */

t_group('classic retired — old #tab links land on the screen that carries them');

$SC_tabs = ['overview', 'prepare', 'learning', 'courses', 'curriculum', 'assignments', 'practice',
            'repertoire', 'recitals', 'checkin', 'classes', 'attendance', 'reschedule', 'grades',
            'progress', 'auditer', 'applications', 'payments', 'orders', 'announcements', 'profile',
            'support', 'handbook'];
t_eq(count($SC_tabs), 23, 'the classic dashboard had twenty-three tabs');

preg_match('/var LEGACY_HASH = \{(.*?)\};/s', $SC_js, $SC_m);
t_ok(!empty($SC_m[1]), 'the v2 app carries ONE legacy-hash map');
preg_match_all("/(\w+): '(\w+)'/", $SC_m[1] ?? '', $SC_pairs, PREG_SET_ORDER);
$SC_map = [];
foreach ($SC_pairs as $SC_p) $SC_map[$SC_p[1]] = $SC_p[2];
preg_match('/var SCREENS = \{(.*?)\};/s', $SC_js, $SC_sm);
preg_match_all('/(\w+): render\w+/', $SC_sm[1] ?? '', $SC_routed);
foreach ($SC_tabs as $SC_t) {
    t_ok(isset($SC_map[$SC_t]), "classic #$SC_t has a v2 destination");
    t_ok(isset($SC_map[$SC_t]) && in_array($SC_map[$SC_t], $SC_routed[1], true),
        "…and #$SC_t → " . ($SC_map[$SC_t] ?? '?') . ' is a screen the router renders');
    t_ok(strpos($SC_doc, '#' . $SC_t) !== false, "the inventory lists #$SC_t");
}
t_ok(str_contains($SC_js, 'function resolveHash(name)') && substr_count($SC_js, 'resolveHash(parts[0])') === 2,
    'both the boot and hashchange resolve an old tab name');

// The page itself: forwards the hash, keeps no copy of the map, carries nothing else.
t_ok(str_contains($SC_page, "location.replace('/portal/student/'"), 'classic.html forwards to the v2 portal');
t_ok(str_contains($SC_page, 'location.hash'), '…carrying the old #tab with it');
t_ok(!preg_match('/assignments\s*:\s*[\'"]work/', $SC_page), '…without a second copy of the map');
t_ok(str_contains($SC_page, 'http-equiv="refresh"'), 'and still lands somewhere with JavaScript off');
t_ok(strlen($SC_page) < 3000, 'the retired page is a redirect, not a dashboard');
t_ok(!str_contains($SC_page, 'portal.css') && !str_contains($SC_page, 'API.request'),
    'it loads no legacy palette and calls no API');

/* ── 3 · Nothing links to the retired page ───────────────────────────────── */

t_group('classic retired — no link to it remains');

t_ok(!preg_match('#href="[^"]*classic#', $SC_html) && !str_contains($SC_html, 'Everything else'),
    'the v2 More sheet has no "Everything else" link');
$SC_hits = [];
$SC_it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($SC_root, FilesystemIterator::SKIP_DOTS));
foreach ($SC_it as $SC_f) {
    $SC_p = str_replace('\\', '/', $SC_f->getPathname());
    if (!preg_match('/\.(php|js|html|cjs)$/', $SC_p)) continue;
    if (preg_match('#/(\.git|node_modules|vendor|docs|api/tests|api/storage|api/logs)/#', $SC_p)) continue;
    if (str_ends_with($SC_p, '/portal/student/classic.html')) continue;
    $SC_c = (string) @file_get_contents($SC_p);
    if (preg_match('#student/classic(\.html)?#', $SC_c)) {
        // Comments that NAME the retired page are history, not links.
        foreach (preg_split('/\R/', $SC_c) as $SC_line) {
            if (preg_match('#(href|location|url|link)[^\n]{0,40}student/classic#i', $SC_line)) $SC_hits[] = substr($SC_p, strlen($SC_root) + 1);
        }
    }
}
t_eq(array_values(array_unique($SC_hits)), [], 'no page, email or script links to /portal/student/classic');
// Links mailed before the retirement name classic tab names; they now resolve.
foreach (['#learning' => 'learn', '#payments' => 'money', '#checkin' => 'attend', '#attendance' => 'attend'] as $SC_h => $SC_to) {
    t_eq($SC_map[ltrim($SC_h, '#')] ?? null, $SC_to, "an old emailed /portal/student/$SC_h opens $SC_to");
}
foreach (['/portal/student/#learning', '/portal/student/#payments', '/portal/student/#checkin', '/portal/student/#attendance'] as $SC_old) {
    $SC_found = false;
    foreach (['api/modules/comms/lib/automations.php', 'api/modules/admissions/lib/referrals.php', 'checkin.php'] as $SC_f) {
        if (str_contains((string) file_get_contents($SC_root . '/' . $SC_f), "'$SC_old'") || str_contains((string) file_get_contents($SC_root . '/' . $SC_f), "\"$SC_old\"")) $SC_found = true;
    }
    t_ok(!$SC_found, "new mail and pages link the v2 screen, not the classic tab name ($SC_old)");
}

/* ── 4 · The new screens: what they read, and the refusals they keep ─────── */

t_group('classic retired — the rebuilt screens dispatch and render');

foreach (['work', 'courses', 'syllabus', 'notices', 'reschedule', 'recitals', 'orders', 'support', 'account', 'applications'] as $SC_s) {
    t_ok(in_array($SC_s, MAM_SPORTAL_SCREENS, true), "'$SC_s' is a screen the server serves");
    t_ok(function_exists('mam_sportal_' . $SC_s), "…with its one read provider, mam_sportal_$SC_s()");
    t_ok(in_array($SC_s, $SC_routed[1], true), '…and a renderer in the app');
    t_ok(isset(MAM_SPORTAL_HOME_OF[$SC_s]) && in_array(MAM_SPORTAL_HOME_OF[$SC_s], array_merge(MAM_SPORTAL_TABS, ['more']), true),
        "…and it lives inside one of the five destinations");
}
t_ok(in_array('handbook', $SC_routed[1], true) && str_contains($SC_html, '<template id="handbookTpl">'),
    'the handbook is a client-only screen painted from an inert <template>');
t_eq(preg_match_all('/\sstyle="/', $SC_html), 0, '…and carries no style attribute');
foreach (['work', 'recitals', 'orders', 'support', 'account', 'applications', 'notices', 'handbook'] as $SC_s) {
    t_ok(str_contains($SC_html, 'data-screen="' . $SC_s . '"') || str_contains($SC_js, 'data-screen="' . $SC_s . '"'),
        "'$SC_s' is reachable from a control, not only by URL");
}

/* Fixtures. A seeded course (the catalogue is counted elsewhere). */
$SC_ins = mam_db_insert('users', ['name' => 'Remi Teacher', 'email' => 'sc_ins@test.local', 'role' => 'instructor', 'password_hash' => 'x', 'status' => 'active']);
$SC_cust = mam_db_insert('customers', ['first_name' => 'Ife', 'last_name' => 'Classic', 'email' => 'sc_cust@test.local']);
$SC_me = mam_db_insert('users', ['name' => 'Ife Classic', 'email' => 'sc_me@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active', 'customer_id' => $SC_cust, 'must_change_password' => 1]);
$SC_course = (int) mam_db_row("SELECT id FROM courses WHERE code = 'piano'")['id'];
$SC_prog = mam_db_row('SELECT id, code FROM programs ORDER BY sort_order LIMIT 1');
$SC_coh = mam_db_insert('cohorts', ['course_id' => $SC_course, 'instructor_id' => $SC_ins, 'title' => 'SC Cohort', 'status' => 'active', 'capacity' => 10]);
$SC_enr = mam_db_insert('course_enrollments', ['student_id' => $SC_me, 'course_id' => $SC_course, 'cohort_id' => $SC_coh,
    'instructor_id' => $SC_ins, 'status' => 'active', 'program_id' => (int) $SC_prog['id']]);
mam_db_insert('results', ['enrollment_id' => $SC_enr, 'total_score' => 74.3, 'grade' => 'B', 'outcome' => 'pass']);

t_group('classic retired — Your work: due, hand in, see the mark');

$SC_today = mam_session_today();
$SC_due  = mam_db_insert('assignments', ['student_id' => $SC_me, 'author_id' => $SC_ins, 'cohort_id' => $SC_coh, 'title' => 'SC due', 'due_on' => date('Y-m-d', strtotime($SC_today . ' +3 days'))]);
$SC_over = mam_db_insert('assignments', ['student_id' => $SC_me, 'author_id' => $SC_ins, 'cohort_id' => $SC_coh, 'title' => 'SC overdue', 'due_on' => date('Y-m-d', strtotime($SC_today . ' -2 days'))]);
$SC_wait = mam_db_insert('assignments', ['student_id' => $SC_me, 'author_id' => $SC_ins, 'cohort_id' => $SC_coh, 'title' => 'SC waiting']);
$SC_mark = mam_db_insert('assignments', ['student_id' => $SC_me, 'author_id' => $SC_ins, 'cohort_id' => $SC_coh, 'title' => 'SC marked']);
$SC_redo = mam_db_insert('assignments', ['student_id' => $SC_me, 'author_id' => $SC_ins, 'cohort_id' => $SC_coh, 'title' => 'SC redo']);
$SC_done = mam_db_insert('assignments', ['student_id' => $SC_me, 'author_id' => $SC_ins, 'cohort_id' => $SC_coh, 'title' => 'SC done', 'status' => 'done']);
mam_lms_submit($SC_wait, $SC_me, 'https://example.org/wait', ['artifact_kind' => 'link']);
$SC_sub = mam_lms_submit($SC_mark, $SC_me, 'https://example.org/take.mp3', ['artifact_kind' => 'audio']);
mam_lms_give_feedback($SC_sub, $SC_ins, ['outcome' => 'accepted', 'comments' => 'Lovely phrasing.', 'rubric' => ['Pitch' => 21, 'Time' => 25]]);
mam_db_insert('submission_markers', ['submission_id' => $SC_sub, 'author_id' => $SC_ins, 'at_seconds' => 12.4, 'comment' => 'Rushed here']);
$SC_sub2 = mam_lms_submit($SC_redo, $SC_me, 'https://example.org/redo', ['artifact_kind' => 'link']);
mam_lms_give_feedback($SC_sub2, $SC_ins, ['outcome' => 'revise', 'comments' => 'Once more, slower.']);

$SC_w = mam_sportal_work($SC_me);
$SC_by = [];
foreach ($SC_w['assignments'] as $SC_a) $SC_by[$SC_a['title']] = $SC_a;
t_eq($SC_by['SC due']['state'], 'due', 'nothing handed in and not yet due reads "due"');
t_eq($SC_by['SC overdue']['state'], 'overdue', 'past its LAGOS day reads "overdue"');
t_eq($SC_by['SC waiting']['state'], 'waiting', 'handed in, not yet looked at reads "waiting"');
t_eq($SC_by['SC marked']['state'], 'marked', 'answered by the teacher reads "marked"');
t_eq($SC_by['SC redo']['state'], 'redo', 'asked for another go reads "redo"');
t_eq($SC_by['SC done']['state'], 'done', 'marked done by the student reads "done"');
t_eq(array_slice(array_column($SC_w['assignments'], 'state'), 0, 3), ['overdue', 'redo', 'due'],
    'task first: what needs the student comes before what waits on someone else');
t_eq($SC_w['counts']['due'] + $SC_w['counts']['overdue'] + $SC_w['counts']['redo'], 3, 'the counts agree with the rows');
t_eq($SC_by['SC marked']['submission']['feedback'], 'Lovely phrasing.', 'the teacher\'s words come back');
t_eq($SC_by['SC marked']['submission']['markers'][0]['at'], 12, '…with their timestamped notes on the recording');
t_eq($SC_by['SC marked']['can_hand_in'], false, 'accepted work is not handed in again');
t_eq($SC_by['SC redo']['can_hand_in'], true, 'work sent back can be');
// ⛔ The per-criterion marks are the panel's to publish (MAM_MARKING_PUBLISH_NOTICE).
$SC_wj = json_encode($SC_w);
foreach (['rubric', 'Pitch', 'score', 'raw_score'] as $SC_bad) {
    t_ok(stripos($SC_wj, $SC_bad) === false, "the work payload carries no '$SC_bad' — an unratified mark is not the student's to see yet");
}
t_ok(stripos($SC_w['marks_rule'], 'ratified') !== false, 'and the screen is handed the sentence that says why');
t_ok(str_contains($SC_js, 'd.marks_rule'), '…which the app renders');
t_eq(mam_sportal_safe_link('javascript:alert(1)'), null, 'a stored link that is not http(s) or our own never reaches an href');
t_eq(mam_sportal_safe_link('/api/media/take?k=abc'), '/api/media/take?k=abc', 'our own take does');
t_eq(mam_sportal_home($SC_me)['needs']['work_due'], 3, 'Home says how much work is waiting to be handed in');
t_eq(mam_sportal_home($SC_me)['needs']['temp_password'], true, '…and that a temporary password needs replacing');
t_eq((int) (mam_sportal_learn($SC_me)['work_counts']['overdue'] ?? -1), 1, 'Learn opens on what is due, from the same count');

t_group('classic retired — Courses and grades: an outcome, never a raw figure');

$SC_c = mam_sportal_courses($SC_me);
t_eq(count($SC_c['courses']), 1, 'the enrolment is listed');
t_eq($SC_c['courses'][0]['outcome'], 'pass', 'the finalised OUTCOME comes through');
$SC_cj = json_encode($SC_c['courses']);
foreach (['total_score', '74.3', '"grade"', 'gpa', 'avg_score'] as $SC_bad) {
    t_ok(stripos($SC_cj, $SC_bad) === false, "the courses payload carries no '$SC_bad' (handoff §2.2: a band, never a decimal)");
}
t_ok(!str_contains($SC_js, 'student/grades') && !str_contains($SC_js, 'student/assessments'),
    'the app never asks for the GPA or the raw component scores');
t_ok(!str_contains($SC_js, 'avg_score') && !str_contains($SC_js, 'total_score') && !str_contains($SC_js, '.gpa'),
    '…and has nothing that could render them');
t_ok(isset($SC_c['catalog']['courses']) && count($SC_c['catalog']['courses']) > 0, 'the add-a-course form is offered the live catalogue');

$SC_y = mam_sportal_syllabus($SC_me, 'not-mine');
t_eq($SC_y['programme'], (string) $SC_prog['code'], 'the syllabus shows a programme the student is ENROLLED on, whatever is asked for');

t_group('classic retired — More: recitals, orders, help, account, applications');

mam_repertoire_add($SC_me, 'SC polished', null, 'polished');
mam_repertoire_add($SC_me, 'SC learning', null, 'learning');
$SC_r = mam_sportal_recitals($SC_me);
t_eq(array_column($SC_r['eligible'], 'title'), ['SC polished'], 'only a polished or performed piece is offerable — the server decides, not the form');
t_eq(mam_recital_student_view($SC_me)['eligible'], $SC_r['eligible'], 'the route and the screen read one source');

mam_db_insert('store_orders', ['reference' => 'SC-ORD-1', 'customer_email' => 'SC_Cust@test.local', 'items_json' => json_encode([['name' => 'Book', 'qty' => 2]]), 'total_usd' => 10, 'status' => 'paid']);
mam_db_insert('store_orders', ['reference' => 'SC-ORD-2', 'customer_email' => 'someone@else.local', 'items_json' => '[]', 'total_usd' => 5, 'status' => 'paid']);
$SC_o = mam_sportal_orders($SC_me);
t_eq(array_column($SC_o['orders'], 'reference'), ['SC-ORD-1'], 'the student sees their own orders (address matched case-blind), nobody else\'s');
t_eq($SC_o['orders'][0]['items'], [['name' => 'Book', 'qty' => 2]], '…with the items decoded');

$SC_s = mam_sportal_support($SC_me);
t_ok(isset($SC_s['ticket_categories']['general'], $SC_s['feedback_categories']['general']), 'the option sets are the server\'s');
t_ok(stripos($SC_s['concern_rule'], 'safeguarding') !== false, 'a worry about safety is pointed at the safeguarding officer, not a help ticket');

$SC_tok = mam_progress_token_create($SC_me, $SC_me, 'Mum', date('Y-m-d H:i:s', strtotime('+7 days')));
$SC_acc = mam_sportal_account($SC_me);
t_eq(count($SC_acc['share_links']), 1, 'the share links are listed');
t_ok(!array_key_exists('token', $SC_acc['share_links'][0]) && !str_contains(json_encode($SC_acc), (string) $SC_tok),
    'a live share link\'s secret is never re-printed — it is shown once, when made');
t_eq($SC_acc['me']['temp_password'], true, 'the account knows the password is temporary');
t_ok(array_key_exists('referral_unavailable', $SC_acc), 'a referral read that fails says so rather than painting blank');

mam_db_insert('applications', ['customer_id' => $SC_cust, 'reference' => 'SC-APP-OPEN', 'status' => 'accepted', 'discipline' => 'piano', 'pathway' => 'standard', 'total_usd' => 120, 'mode' => 'online']);
mam_db_insert('applications', ['customer_id' => $SC_cust, 'reference' => 'SC-APP-PAID', 'status' => 'paid', 'discipline' => 'piano', 'pathway' => 'standard', 'total_usd' => 120, 'mode' => 'online']);
mam_db_insert('applications', ['customer_id' => $SC_cust, 'reference' => 'SC-APP-GONE', 'status' => 'cancelled', 'discipline' => 'piano', 'pathway' => 'standard', 'total_usd' => 120, 'mode' => 'online']);
$SC_mo = mam_sportal_money($SC_me);
t_eq(array_column($SC_mo['tuition_due'], 'reference'), ['SC-APP-OPEN'], 'only open, unpaid application tuition is offered for payment');
t_eq(count(mam_sportal_applications($SC_me)['applications']), 3, 'every application is listed on Applications');
t_ok(stripos($SC_mo['owed']['notice'], 'withheld') !== false, 'the money screen still says nothing is withheld over money');

t_group('classic retired — Attend, Train, Notices');

$SC_at = mam_sportal_attend($SC_me);
t_ok(array_key_exists('upcoming', $SC_at) && array_key_exists('achievements', $SC_at), 'Attend carries the timetable ahead and the milestones');
$SC_tr = mam_sportal_train($SC_me);
t_ok(is_array($SC_tr['challenges']), 'Train carries the student\'s own challenges');
t_ok(!preg_match('/rank|position|cohort_avg|leader/i', json_encode($SC_tr['challenges'])), '…and nothing that compares them with anyone');
$SC_rs = mam_sportal_reschedule($SC_me);
t_ok(isset($SC_rs['pay_rule']) && !str_contains($SC_js, "action: 'pay'"),
    'a reschedule fee is never paid from a wallet the student does not have');
mam_db_insert('announcements', ['cohort_id' => $SC_coh, 'author_id' => $SC_ins, 'title' => 'SC notice', 'body' => 'x']);
t_ok(in_array('SC notice', array_column(mam_sportal_notices($SC_me)['announcements'], 'title'), true), 'Notices reads the class announcements');

t_group('classic retired — the write discipline on the new screens');

t_ok(str_contains($SC_js, "if (btn && document.contains(btn)) inlineErr(btn, msg); else toast(msg, 'bad');"),
    'a failed write is written BESIDE the control that failed');
t_ok(str_contains($SC_js, "el.setAttribute('role', 'alert');"), '…as an alert, which does not time out');
t_ok(str_contains($SC_js, "field.setAttribute('aria-invalid', 'true');"), '…and the field to fix is marked invalid and focused');
t_ok(substr_count($SC_js, 'role="alert" hidden') >= 8, 'each form carries its own error slot');
t_ok(!preg_match('/\.style\s*\.\s*\w+\s*=|setProperty\s*\(/', $SC_js), 'no style is written from JavaScript');
