<?php
/**
 * GET  /api/student/recitals            → open calls, my submissions, my repertoire
 * POST /api/student/recitals {action:'propose', recital_id, repertoire_id|title, …}
 * POST /api/student/recitals {action:'withdraw', item_id}
 *
 * The student's side of the Recital Hall: see what is open, put a polished
 * piece forward, and track what happened to it.
 */
declare(strict_types=1);

$u   = mam_require_role('student');
$uid = (int) $u['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $in     = mam_json_input();
    $action = (string) ($in['action'] ?? '');

    if ($action === 'propose') {
        try {
            $id = mam_recital_propose((int) ($in['recital_id'] ?? 0), $uid, $in);
            mam_ok(['item_id' => $id]);
        } catch (InvalidArgumentException $e) {
            mam_fail('validation', 422, ['reason' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            $m = $e->getMessage();
            mam_fail($m, $m === 'not_found' ? 404 : ($m === 'not_your_piece' ? 403 : 409));
        }
    }

    if ($action === 'withdraw') {
        try {
            mam_ok(['withdrawn' => mam_recital_withdraw((int) ($in['item_id'] ?? 0), $uid)]);
        } catch (RuntimeException $e) {
            mam_fail($e->getMessage(), $e->getMessage() === 'not_found' ? 404 : 403);
        }
    }

    mam_fail('unknown_action', 422);
}

// Open calls, my submissions, and only the pieces I may offer
// (mam_recital_student_view(), shared with the student portal).
mam_ok(mam_recital_student_view($uid));
