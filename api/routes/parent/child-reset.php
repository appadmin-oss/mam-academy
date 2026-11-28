<?php
/**
 * POST /api/parent/child-reset { student_id }
 *
 * "Reset my child's password", from the guardian's own portal (identity module,
 * mam_id_guardian_reset()). Needs the `account_recovery` grant — Standard and
 * Full scopes have it, Billing only does not. No password is generated, typed
 * or emailed: a single-use link (24 hours) is emailed to the guardian AND
 * returned, so they can open it on the child's device. Audited.
 */
declare(strict_types=1);

$u = mam_require_role('parent');
$in = mam_json_input();
$sid = (int) ($in['student_id'] ?? 0);
if ($sid <= 0) mam_fail('validation', 422, ['fields' => ['student_id']]);
try {
    $r = mam_id_guardian_reset((int) $u['id'], $sid);
} catch (RuntimeException $e) {
    if ($e->getMessage() === 'not_allowed') mam_fail('not_allowed', 403, ['message' => 'Your access to this child does not include resetting their password. The academy office can widen it, or reset it for you.']);
    mam_fail('not_found', 404);
}
mam_ok(['link' => $r['link'], 'expires_at' => $r['expires_at'], 'emailed' => $r['emailed'], 'username' => $r['username'], 'name' => $r['name']]);
