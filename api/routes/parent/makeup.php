<?php
/**
 * GET  /api/parent/makeup?student_id=N — make-up credits, the policy, the classes
 *      a credit could be spent on, and the make-ups already booked (§3.5).
 * POST /api/parent/makeup {student_id, session_id} — spend a credit on one of them.
 */
declare(strict_types=1);
$u   = mam_require_role('parent');
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$in  = $isPost ? mam_json_input() : $_GET;
$sid = (int) ($in['student_id'] ?? 0);
if ($sid < 1) mam_fail('validation', 422, ['fields' => ['student_id']]);
if (!$isPost) {
    // Session times carry their Lagos offset, or a browser reads them as UTC (an hour late).
    try { mam_ok(mam_session_iso_payload(mam_makeup_for_guardian((int) $u['id'], $sid))); }
    catch (\RuntimeException $e) { mam_fail($e->getMessage(), 403); }
}
$session = (int) ($in['session_id'] ?? 0);
if ($session < 1) mam_fail('validation', 422, ['fields' => ['session_id']]);
$words = [
    'already_booked' => 'That class is already booked as a make-up.',
    'not_bookable'   => 'That class can no longer be booked. It may be full, too soon, or have moved.',
    'no_credit'      => 'There is no make-up credit left to spend.',
];
try {
    $r = mam_makeup_book_for_guardian((int) $u['id'], $sid, $session);
    mam_audit('makeup_booked', 'class_session', $session, ['student' => $sid, 'credit' => $r['credit_id']]);
    mam_ok(mam_session_iso_payload($r + mam_makeup_for_guardian((int) $u['id'], $sid)));
} catch (\InvalidArgumentException $e) {
    mam_fail($e->getMessage(), 422, ['message' => $words[$e->getMessage()] ?? 'That could not be booked.']);
} catch (\RuntimeException $e) {
    $c = $e->getMessage();
    if ($c === 'no_credit') mam_fail($c, 422, ['message' => $words[$c]]);
    mam_fail($c, 403);
}
