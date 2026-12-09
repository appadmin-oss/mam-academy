<?php
/**
 * The 2026-12 prototype's world, as real rows — so a rebuilt screen can be
 * compared with the prototype (Faithful) on the SAME content: the same
 * teacher, classes, times, rooms and children.
 *
 *   DB_DSN=sqlite:/abs/path/proto-<anything>.db php docs/design/2026-12-prototype/fixtures/seed.php
 *
 * Then serve the site with the clock at the prototype's "now" (Sat 5 Dec 2026,
 * 18:30 Lagos) — see README.md beside this file. Never run against a real
 * database: it refuses anything but a SQLite file whose name starts "proto".
 *
 * world.json is the prototype's own data, read out of its page
 * (window.__mam.D / STU). The roster rule below is the prototype's roster(),
 * replicated, so a class has exactly the children the prototype shows.
 */
declare(strict_types=1);

$dsn = (string) getenv('DB_DSN');
if (!preg_match('#^sqlite:(.*/)?proto[^/]*\.db$#', $dsn)) {
    fwrite(STDERR, "Refusing: DB_DSN must be sqlite:…/proto*.db (got '$dsn')\n");
    exit(2);
}
require dirname(__DIR__, 4) . '/api/lib/bootstrap.php';
header_remove();
/* A DB_DSN connection is not auto-migrated (only the default file is); a
   fresh fixture file is migrated here, exactly as the default one would be. */
if (!mam_db_row("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")) {
    mam_db()->exec('PRAGMA foreign_keys = ON');
    mam_db_migrate(mam_db());
}

$W = json_decode((string) file_get_contents(__DIR__ . '/world.json'), true);
$PW = password_hash('Faithful-check-1', PASSWORD_BCRYPT);
$TZ = new DateTimeZone('Africa/Lagos');

function fx_user(string $name, string $email, string $role, string $pw, array $extra = []): int {
    $u = mam_db_row('SELECT id FROM users WHERE email = ?', [$email]);
    if ($u) return (int) $u['id'];
    return (int) mam_db_insert('users', ['name' => $name, 'email' => $email, 'role' => $role,
        'password_hash' => $pw, 'status' => 'active'] + $extra);
}
function fx_slug(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '.', strtolower($s)), '.'); }

/* The prototype's roster(): its real students in the class, topped up from
   EXTRA in a fixed order until the class has c.n children. */
const FX_EXTRA = ['Bisola Ade','Temi Johnson','David Eze','Fola Martins','Ifeanyi Obi','Lara George','Noah Bassey','Ruth Okon','Seyi Bello','Uche Daniel','Amina Yusuf','Kunle Ojo','Mariam Sani','Obi Nwachukwu','Ese Ighodalo'];
function fx_roster(array $c, array $stu): array {
    $real = array_values(array_map(fn ($s) => $s['name'], array_filter($stu, fn ($s) => in_array($c['id'], $s['classes'], true))));
    $i = 0;
    while (count($real) < $c['n']) {
        $nm = FX_EXTRA[(ord($c['id'][1]) * 3 + $i) % count(FX_EXTRA)];
        if (!in_array($nm, $real, true)) $real[] = $nm;
        $i++;
    }
    return $real;
}

/* ── The teacher ─────────────────────────────────────────────────────────── */
$teacher = fx_user('Mrs Adaeze Nnaji', 'teacher@example.test', 'instructor', $PW);

$COURSE = ['Piano' => 'piano', 'Theory' => 'theory'];
$DOW = ['Sun' => 0, 'Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6];
/* "Today" in the prototype. Sessions run from three weeks before to three after. */
$today = new DateTimeImmutable('2026-12-05', $TZ);
/* Week numbers: the prototype's Wednesday class is in week 12 on 9 Dec. */
$termStart = new DateTimeImmutable('2026-09-21', $TZ);

$STU = $W['students'];
foreach ($W['classes'] as $c) {
    $code = str_starts_with($c['name'], 'Theory') ? 'theory' : 'piano';
    $course = (int) mam_db_row('SELECT id FROM courses WHERE code = ?', [$code])['id'];
    $co = mam_db_row('SELECT id FROM cohorts WHERE title = ?', [$c['name']]);
    $cid = $co ? (int) $co['id'] : (int) mam_db_insert('cohorts', [
        'course_id' => $course, 'instructor_id' => $teacher, 'title' => $c['name'], 'status' => 'active',
        'capacity' => $c['cap'], 'mode' => $c['mode'], 'term' => 'TONI-26',
        'schedule_days' => $c['day'], 'schedule_time' => sprintf('%02d:00', $c['hour']), 'session_duration' => 60,
    ]);
    if (!$co) mam_cohort_set_lead($cid, $teacher, null);

    $kids = [];
    foreach (fx_roster($c, $STU) as $name) {
        $sid = fx_user($name, fx_slug($name) . '@example.test', 'student', $PW);
        $kids[] = $sid;
        if (!mam_db_row('SELECT id FROM course_enrollments WHERE student_id = ? AND cohort_id = ?', [$sid, $cid])) {
            mam_db_insert('course_enrollments', ['student_id' => $sid, 'course_id' => $course, 'cohort_id' => $cid,
                'status' => 'active', 'instructor_id' => $teacher]);
        }
    }

    if ($co) continue;
    /* Weekly sessions around "today". Past ones are held with a full register. */
    $first = $today->modify('-21 days');
    while ((int) $first->format('w') !== $DOW[$c['day']]) $first = $first->modify('+1 day');
    for ($d = $first; $d <= $today->modify('+21 days'); $d = $d->modify('+7 days')) {
        $wall = $d->format('Y-m-d') . sprintf(' %02d:00:00', $c['hour']);
        $week = intdiv((int) $termStart->diff($d)->days, 7) + 1;
        $held = $d < $today || ($d->format('Y-m-d') === $today->format('Y-m-d'));
        $sess = (int) mam_db_insert('class_sessions', [
            'cohort_id' => $cid, 'title' => 'Week ' . $week, 'scheduled_at' => $wall, 'duration_min' => 60,
            'kind' => 'class', 'status' => $held ? 'held' : 'scheduled', 'mode' => $c['mode'],
            'room' => $c['mode'] === 'online' ? null : $c['room'],
            'meeting_link' => $c['link'] ?? null, 'created_by' => $teacher,
        ]);
        /* Past sessions: a full register, and the teacher's progress notes
           filed — the prototype's teacher is up to date on both. */
        if ($held) foreach ($kids as $i => $k) {
            mam_db_insert('session_attendance', ['session_id' => $sess, 'student_id' => $k,
                'status' => ($i === 2 ? 'late' : 'present'), 'method' => 'instructor', 'marked_by' => $teacher]);
            mam_db_insert('progress_reports', ['session_id' => $sess, 'student_id' => $k, 'instructor_id' => $teacher,
                'answers_json' => '{}', 'narrative' => 'Steady work this week.', 'submitted_at' => $wall]);
        }
    }
}
fwrite(STDERR, "prototype world seeded: teacher #$teacher, " . count($W['classes']) . " classes\n");

/* ── Three family messages the teacher has not read ("3 messages to read") ── */
if (!mam_db_row('SELECT id FROM guardian_threads LIMIT 1')) {
    $fam = [['Zainab Hassan', 'Ibrahim Hassan', 'Practice at home this week'],
            ['Ngozi Eze', 'Chioma Eze', 'Missing Saturday for a wedding'],
            ['Zara Ahmed', 'Fatima Ahmed', 'Which book to buy for Grade 3']];
    foreach ($fam as [$child, $parent, $subject]) {
        $sid = (int) mam_db_row('SELECT id FROM users WHERE name = ?', [$child])['id'];
        $gid = fx_user($parent, fx_slug($parent) . '@example.test', 'parent', $PW);
        if (!mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [$gid, $sid])) {
            mam_db_insert('parent_links', ['parent_id' => $gid, 'student_id' => $sid]);
        }
        $t = mam_thread_open($sid, $subject, 'academic', $gid);
        mam_thread_add_participant($t, $teacher);
        mam_thread_post($t, $gid, 'Good evening Mrs Nnaji — a quick question about ' . strtolower($subject) . '.');
    }
}

/* ── The Wednesday class's piece of set work: 2 of 5 handed in ───────────── */
$k11 = (int) mam_db_row("SELECT id FROM cohorts WHERE title = 'Piano 1 · Wednesday'")['id'];
if (!mam_db_row('SELECT id FROM assignments WHERE cohort_id = ?', [$k11])) {
    $roster = array_column(mam_db_all('SELECT student_id FROM course_enrollments WHERE cohort_id = ? ORDER BY id', [$k11]), 'student_id');
    $g = mam_lms2_assignment_group_create(['cohort_id' => $k11, 'author_id' => $teacher,
        'title' => 'Showcase piece · record a run-through', 'due_on' => '2026-12-08']);
    mam_lms2_assignment_group_fanout($g, $roster);
    mam_db_update('assignments', ['cohort_id' => $k11, 'created_at' => '2026-12-02 10:00:00'], ['group_id' => $g]);
    foreach (array_slice($roster, 0, 2) as $sid) {
        $aid = (int) mam_db_row('SELECT id FROM assignments WHERE group_id = ? AND student_id = ?', [$g, $sid])['id'];
        mam_lms_submit($aid, (int) $sid, 'https://example.test/take-' . $sid . '.m4a');
    }
}
fwrite(STDERR, "messages and hand-ins seeded\n");
