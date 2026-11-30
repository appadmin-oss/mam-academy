<?php
/**
 * GET /api/student/upcoming-sessions — the student's next scheduled sessions.
 * The query is `mam_student_upcoming_sessions()` (lms.php), shared with the
 * student portal's Attend and Reschedule screens.
 */
declare(strict_types=1);

$u = mam_require_role('student');

mam_ok(['sessions' => mam_student_upcoming_sessions((int) $u['id'], 20)]);
