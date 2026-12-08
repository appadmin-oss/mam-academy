<?php
/**
 * POST /api/instructor/thread-post {thread_id, body}                     — reply.
 * POST /api/instructor/thread-post {student_id, subject, kind, body}     — write to
 *   the family of a student the caller teaches (teaching.php).
 *
 * A `safeguarding` message opens no thread: it is a concern for the
 * safeguarding officer, as on the family portal.
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
try { mam_ok(mam_desk_thread_post((int) $u['id'], mam_json_input())); }
catch (\InvalidArgumentException $e) { mam_fail('validation', 422, ['reason' => $e->getMessage()]); }
catch (\RuntimeException $e) { mam_fail($e->getMessage(), $e->getMessage() === 'forbidden' ? 403 : 409); }
