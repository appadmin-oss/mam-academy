<?php
declare(strict_types=1);

$u = mam_require_role('student');

/**
 * Resilience: the dashboard aggregates many independent data sources, several
 * of which live in tables added by later migrations (v16 LMS, store, practice).
 * If a deployment's DB is behind on migrations (the #1 production gotcha) ONE
 * missing table must not 500 the student's entire home screen — it should just
 * omit that section. So every optional source runs through $soft(): it returns
 * the fallback and logs a warning on any error, while the admin overview and
 * /api/diag still surface the real "schema behind" banner for the operator.
 * Auth (above) and core identity stay strict.
 */
$soft = function (callable $fn, $default) {
    try { return $fn(); }
    catch (Throwable $e) { mam_log('warn', 'dashboard_section_failed', ['err' => $e->getMessage()]); return $default; }
};

$customer = $u['customer_id'] ? $soft(fn () => mam_db_row('SELECT * FROM customers WHERE id = ?', [(int)$u['customer_id']]), null) : null;

$apps = $customer ? $soft(fn () => mam_student_applications((int)$customer['id']), []) : [];

// Program track drives the child-friendly KTAMS portal variant. KTAMS = the
// under-16 "Kids @ MAM" track; default to MAM (adult) when unknown.
$programTrack = 'MAM';
foreach ($apps as $a) { if (($a['program_track'] ?? 'MAM') === 'KTAMS') { $programTrack = 'KTAMS'; break; } }

// Student-visible payments span BOTH academy (joined via the application) and
// store orders (joined by the customer's email — store orders aren't tied to
// the academy customer record). A LEFT JOIN keeps the row even when neither
// match (e.g. an admin-attached manual payment), so nothing disappears.
$payments = $soft(fn () => mam_student_payments($customer), []);

// Store orders placed by this student (matched on email — the public store
// doesn't require an account, so email is the only stable link). Match BOTH the
// linked customer email AND the login email, so admin-created students (no
// customer row) still see — and can redeem credit against — their orders.
$storeOrders = $soft(fn () => mam_store_orders_for_student($u, $customer), []);

// One enrolment model: the old classes (and their enrolments and marks) were
// carried into cohorts by mam_legacy_carry(), and the old tables are not read.
// Enrolments are `courses` below; attendance is the cohort session register
// (GET /api/student/session-attendance, and the roll-up in `progress`).

$auditer = $soft(fn () => mam_db_row('SELECT * FROM auditer_results WHERE student_id = ? ORDER BY audited_at DESC LIMIT 1', [(int)$u['id']]), null);
// Live placement validity (the detailed auditer_results above has no writer yet,
// so the tab fell back to a permanent empty state). This gives the Auditer tab
// real, current status — student-exempt / valid-until / expired / not-taken.
$auditerStatus = $soft(fn () => $u['customer_id'] ? mam_auditer_status((int)$u['customer_id']) : null, null);

// Announcements from any cohort the student is enrolled in.
$announcements = $soft(fn () => mam_student_announcements((int)$u['id']), []);

// Learning resources for any cohort the student is enrolled in.
$resources = $soft(fn () => mam_student_resources((int)$u['id']), []);

// Assignments set by instructors (open first, then by due date).
$assignments = $soft(fn () => mam_student_assignments((int)$u['id']), []);

// Course enrolments — the student's one enrolment model. Drives "My Courses",
// "Classes" and the "Add a course" flow.
$courses = $soft(fn () => mam_lms_student_courses((int)$u['id']), []);
// Earned certificates (issued on a passed, completed course/programme).
$certificates = $soft(fn () => mam_lms_student_certificates((int)$u['id']), []);

// Server-persisted practice stats (cross-device).
$practice = $soft(fn () => mam_practice_stats((int)$u['id']), ['practice' => [], 'practiceStats' => ['streak' => 0, 'weekMin' => 0, 'total' => 0, 'sessions' => 0, 'weekDays' => []]]);

// Progress roll-up for the overview card.
// "Attended" = present OR late, matching the client's attendanceRate()/render —
// otherwise the overview progress bar disagreed with the Attendance tab/KPI.
$attCounts = $soft(fn () => mam_db_row(
    "SELECT COUNT(*) AS total, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present
       FROM session_attendance WHERE student_id = ?",
    [(int)$u['id']]
), ['total' => 0, 'present' => 0]) ?: ['total' => 0, 'present' => 0];
$asgDone = 0; foreach ($assignments as $a) { if (($a['status'] ?? '') === 'done') $asgDone++; }
$progress = [
    'assignments_total'  => count($assignments),
    'assignments_done'   => $asgDone,
    'assignments_open'   => count($assignments) - $asgDone,
    'attendance_total'   => (int)($attCounts['total'] ?? 0),
    'attendance_present' => (int)($attCounts['present'] ?? 0),
    'classes'            => count(array_filter($courses, fn ($c) => ($c['status'] ?? '') === 'active')),
];

mam_ok([
    'user' => [
        'id' => (int)$u['id'],
        'name' => $u['name'],
        'email' => $u['email'],
        'phone' => $u['phone'],
        'avatar_url' => $u['avatar_url'],
        'must_change_password' => (int)$u['must_change_password'] === 1,
        'student_type' => mam_user_is_scholarship($u) ? 'scholarship' : 'paying',
    ],
    'customer' => $customer,
    'applications' => $apps,
    'payments' => $payments,
    'courses' => $courses,
    'certificates' => $certificates,
    'auditer' => $auditer,
    'auditer_status' => $auditerStatus,
    'wallet' => ['balance_cents' => mam_wallet_balance((int)$u['id']), 'balance_usd' => round(mam_wallet_balance((int)$u['id']) / 100, 2)],
    'store_orders' => $storeOrders,
    'announcements' => $announcements,
    'resources' => $resources,
    'practice' => $practice['practice'],
    'practice_stats' => $practice['practiceStats'],
    'assignments' => $assignments,
    'progress' => $progress,
    'program_track' => $programTrack,
]);
