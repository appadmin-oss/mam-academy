<?php
/**
 * GET  /api/parent/offers                       the offers this guardian may answer
 * POST /api/parent/offers {ref, token, response: accept|decline, note?}
 *
 * The guardian portal's half of answering an offer (admission-decide.php).
 * Which applications a guardian sees is keyed on the PERSON — the
 * applications they submitted, or for a learner they hold an active
 * guardianship of — never on an email. The answer goes through the same
 * mam_adm_family_respond() as /status, with the same token and refusals.
 */
declare(strict_types=1);

$u = mam_require_role('parent');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    // The admission letters of every application this guardian may see (admission-letters.php), with their tokened links.
    mam_ok(['offers' => mam_adm_guardian_offers((int) $u['id']), 'letters' => mam_letters_for_guardian((int) $u['id'])]);
}
$in = mam_json_input();
$ref = (string) ($in['ref'] ?? '');
if (!mam_adm_guardian_may_answer((int) $u['id'], $ref)) mam_fail('forbidden', 403, ['message' => mam_adm_respond_refusal('cannot_respond')]);
$resp = ['accept' => 'accepted', 'decline' => 'declined', 'wait' => 'wait'][(string) ($in['response'] ?? '')] ?? '';
try {
    $r = mam_adm_family_respond($ref, (string) ($in['token'] ?? ''), $resp, mb_substr((string) ($in['note'] ?? ''), 0, 1000), 'portal');
} catch (RuntimeException $e) {
    mam_fail($e->getMessage(), 422, ['message' => mam_adm_respond_refusal($e->getMessage())]);
}
mam_ok(['application' => $r['status']]);
