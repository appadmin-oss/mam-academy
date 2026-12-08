<?php
/**
 * POST /api/instructor/training {course_id, action: book|cancel}
 *   book   — ask for a place (the office confirms it).
 *   cancel — take back a request the office has not confirmed yet.
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
$in = mam_json_input();
$cid = (int) ($in['course_id'] ?? 0);
if ($cid < 1) mam_fail('validation', 422, ['fields' => ['course_id']]);
try {
    if (($in['action'] ?? 'book') === 'cancel') mam_desk_training_cancel((int) $u['id'], $cid);
    else mam_desk_training_book((int) $u['id'], $cid);
    mam_ok(mam_desk_training((int) $u['id']));
} catch (\RuntimeException $e) { mam_fail($e->getMessage(), $e->getMessage() === 'course_not_found' ? 404 : 409); }
