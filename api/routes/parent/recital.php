<?php
/**
 * POST /api/parent/recital {action, recital_id, student_id, …}
 *
 * A guardian arranges the evening for a child on a published programme
 * (recital-day.php):
 *   action=seats      {seats}          reserve guests (replaces an earlier answer)
 *   action=collector  {name, phone?}   name another adult who may collect the child
 *   action=uncollector {collector_id}  remove one they named
 * The lib checks the guardian is linked to the child; the reports grant is
 * required as for the rest of the recital card.
 */
declare(strict_types=1);
$u   = mam_require_role('parent');
$in  = mam_json_input();
$rid = (int) ($in['recital_id'] ?? 0);
$sid = (int) ($in['student_id'] ?? 0);
$pid = (int) $u['id'];
if ($rid < 1 || $sid < 1) mam_fail('validation', 422, ['fields' => ['recital_id', 'student_id']]);
if (!mam_parent_scope_allows($pid, $sid, 'reports')) mam_fail('forbidden', 403);
try {
    switch ((string) ($in['action'] ?? '')) {
        case 'seats':
            mam_recital_rsvp($rid, $pid, $sid, (int) ($in['seats'] ?? 0));
            mam_ok(['seats' => mam_recital_seats($rid)]);
        case 'collector':
            $id = mam_recital_collector_add($rid, $sid, $pid, (string) ($in['name'] ?? ''), isset($in['phone']) ? (string) $in['phone'] : null);
            mam_ok(['collector_id' => $id]);
        case 'uncollector':
            $cid = (int) ($in['collector_id'] ?? 0);
            $row = mam_db_row('SELECT id FROM recital_collectors WHERE id = ? AND recital_id = ? AND student_id = ?', [$cid, $rid, $sid]);
            if (!$row) mam_fail('not_found', 404);
            mam_db()->prepare('DELETE FROM recital_collectors WHERE id = ?')->execute([$cid]);
            if (function_exists('mam_audit')) mam_audit('recital_collector_remove', 'recital', $rid, ['student' => $sid, 'by' => $pid]);
            mam_ok(['removed' => true]);
        default:
            mam_fail('validation', 422, ['fields' => ['action']]);
    }
} catch (\InvalidArgumentException $e) {
    mam_fail($e->getMessage(), 422);
} catch (\RuntimeException $e) {
    $m = $e->getMessage();
    mam_fail($m, $m === 'not_your_child' ? 403 : ($m === 'not_found' ? 404 : 409));
}
