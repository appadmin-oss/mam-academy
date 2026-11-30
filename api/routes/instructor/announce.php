<?php
/**
 * POST /api/instructor/announce  { cohort_id, title?, body }
 * Posts an announcement to a cohort the caller teaches (admins: any). The
 * cohort's enrolled students see it in their portal.
 *
 * Cohort model only. A legacy class_id is no longer accepted: the class model
 * is retired and mam_legacy_carry() moved every class's announcements onto its
 * cohort.
 */
declare(strict_types=1);

$u = mam_require_role('instructor', 'admin');
$in = mam_json_input();
$cohortId = (int)($in['cohort_id'] ?? 0);
$title = mam_str($in, 'title', 160) ?: null;
$body  = mam_str($in, 'body', 4000);
$isAdmin = ($u['role'] === 'admin');

if (!$cohortId) mam_fail('validation', 422, ['fields' => ['cohort_id']]);
if ($body === '') mam_fail('validation', 422, ['fields' => ['body']]);

if (!$isAdmin && !mam_lms_instructor_owns_cohort((int)$u['id'], $cohortId)) mam_fail('forbidden', 403);
if ($isAdmin && !mam_db_row('SELECT 1 FROM cohorts WHERE id = ?', [$cohortId])) mam_fail('cohort_not_found', 404);

// Screened before anybody sees it, as a class-space post is (lms.php → spaces.php).
try {
    $id = mam_lms_announce($cohortId, (int)$u['id'], $title, $body);
} catch (InvalidArgumentException $e) {
    $why = substr($e->getMessage(), 0, 5) === 'held:' ? substr($e->getMessage(), 5) : $e->getMessage();
    mam_fail('held', 422, ['message' => 'Not posted — ' . rtrim($why, '.') . '. An announcement goes straight to the class, so say it without '
        . 'contact details or links (share a link as a resource instead).', 'reason' => $why]);
}
mam_ok(['announcement_id' => $id]);
