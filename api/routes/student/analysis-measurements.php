<?php
/**
 * POST /api/student/analysis-measurements  { submission_id, measurements }
 *
 * The pitch and onset measurements the browser worked out ON THE DEVICE before
 * the upload (assets/js/video-preanalysis.js, using notation.js's detector).
 * Numbers only — they are cleaned to numbers and short lists before storing.
 * Queues the submission for analysis when the academy has it switched on; the
 * consent and agreement gates in video-analysis.php decide whether anything
 * leaves the academy. Student only, their own submission, CSRF.
 */
declare(strict_types=1);

$u = mam_require_role('student');
$in = mam_json_input();
$sid = (int) ($in['submission_id'] ?? 0);
if ($sid <= 0) mam_fail('validation', 422, ['fields' => ['submission_id']]);
$sub = mam_db_row('SELECT id FROM submissions WHERE id = ? AND student_id = ?', [$sid, (int) $u['id']]);
if (!$sub) mam_fail('not_found', 404);
if (!mam_va_enabled()) mam_ok(['queued' => false]);
$job = mam_va_queue_submission($sid, is_array($in['measurements'] ?? null) ? $in['measurements'] : []);
// The student is told only whether it is waiting — never a reason that names consent or agreements.
mam_ok(['queued' => $job && in_array($job['status'], ['queued', 'claimed', 'done'], true)]);
