<?php
/**
 * POST /api/application/offer  {ref, token, response: accept|decline, note?}
 *
 * The family answers an offer from /status. The token comes ONLY from a
 * successful GET /api/application/status (reference AND an email that belongs
 * to the application), is bound to the current decision, and is checked again
 * here (admission-decide.php, mam_adm_family_respond). CSRF-gated (an anonymous
 * token from /api/csrf) and rate-limited. Accept → offer accepted, and the
 * answer carries the next step (pay the tuition or the invoice); decline →
 * closed, and the family is emailed. Audited.
 */
declare(strict_types=1);

$in = mam_json_input();
$resp = ['accept' => 'accepted', 'decline' => 'declined', 'wait' => 'wait'][(string) ($in['response'] ?? '')] ?? '';
try {
    $r = mam_adm_family_respond((string) ($in['ref'] ?? ''), (string) ($in['token'] ?? ''), $resp, mb_substr((string) ($in['note'] ?? ''), 0, 1000), 'status');
} catch (RuntimeException $e) {
    mam_fail($e->getMessage(), in_array($e->getMessage(), ['not_found'], true) ? 404 : 422, ['message' => mam_adm_respond_refusal($e->getMessage())]);
}
mam_ok(['application' => $r['status']]);
