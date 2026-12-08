<?php
/**
 * GET  /api/parent/consent?student_id=N — each consent, what it is for, and its history.
 * POST /api/parent/consent {student_id, media, photo, data, safeguarding_contact}
 *
 * A guardian records media/photo/data consent and a safeguarding contact for a
 * linked child (Advanced Modernization §8.4). Admins may set it for any student.
 */
declare(strict_types=1);

$u   = mam_require_role('parent', 'admin');
$isGet = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
$in  = $isGet ? $_GET : mam_json_input();
$sid = (int) ($in['student_id'] ?? 0);
if ($sid < 1) mam_fail('validation', 422, ['fields' => ['student_id']]);

$isAdmin = function_exists('mam_user_has_role') ? mam_user_has_role($u, 'admin') : ($u['role'] === 'admin');
if (!$isAdmin && !mam_parent_can_view((int) $u['id'], $sid)) mam_fail('forbidden', 403);
// Reading follows the same grant as changing: the consents belong to whoever may decide them.
if ($isGet) {
    if (!$isAdmin && !mam_parent_scope_allows((int) $u['id'], $sid, 'consents')) mam_fail('forbidden', 403, ['reason' => 'scope']);
    mam_ok(mam_consent_view($sid));
}
// Changing consent is a Full-access grant ('consents'), not something every
// linked guardian may do — a billing-only payer must not switch media consent.
if (!$isAdmin && !mam_parent_scope_allows((int) $u['id'], $sid, 'consents')) mam_fail('forbidden', 403, ['reason' => 'scope']);

// Only the consents the request names are recorded; one left out (or sent as
// null) stays as it was — "not answered yet" is not turned into a "no".
$flags = [];
foreach (['media', 'photo', 'data'] as $k) {
    if (array_key_exists($k, $in) && $in[$k] !== null) $flags[$k] = !empty($in[$k]);
}
if (array_key_exists('safeguarding_contact', $in)) $flags['safeguarding_contact'] = (string) $in['safeguarding_contact'];
mam_consent_set($sid, $flags, (int) $u['id']);

mam_ok(['consent' => mam_consent_get($sid)] + mam_consent_view($sid));
