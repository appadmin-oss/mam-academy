<?php
/**
 * GET /api/instructor/submissions?assignment_id=N
 * Submissions (+ feedback) for an assignment you authored. Admins: any.
 * Instructor/admin only.
 */
declare(strict_types=1);

$u       = mam_require_role('instructor', 'admin');
$isAdmin = function_exists('mam_user_has_role') ? mam_user_has_role($u, 'admin') : ($u['role'] === 'admin');
$aid     = (int)($_GET['assignment_id'] ?? 0);
if ($aid <= 0) mam_fail('validation', 422, ['fields' => ['assignment_id']]);

$a = mam_db_row('SELECT id, author_id, title FROM assignments WHERE id = ?', [$aid]);
if (!$a) mam_fail('assignment_not_found', 404);
// Who may see the hand-ins: whoever set the work, and any teacher who may mark
// a given piece (mam_iportal_may_mark → teaching.php). Author-only refused a
// class's lead the work its assistant set — and the list is then filtered so a
// teacher sees only the students THEY teach, never the whole assignment.
$subs = mam_lms_assignment_submissions($aid);
if (!$isAdmin && (int)$a['author_id'] !== (int)$u['id']) {
    $subs = array_values(array_filter($subs, fn($s) => mam_iportal_may_mark((int)$u['id'], (int)($s['id'] ?? 0))));
    if (!$subs) mam_fail('forbidden', 403);
}

mam_ok([
    'assignment'  => $a,
    'submissions' => $subs,
    'ai_enabled'  => mam_ai_enabled('grading_feedback'),
]);
