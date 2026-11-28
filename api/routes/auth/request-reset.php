<?php
/**
 * POST /api/auth/request-reset
 * Body: { identifier }  — a username (MAM-26-0014) or an email. `email` is the
 * old field name and is still accepted.
 *
 * Emails a one-hour link to each account the identifier names that can be
 * recovered by email (mam_id_request_reset(): a shared family address gets one
 * link per account, each greeting its holder). A MANAGED account — a learner
 * under 13 — never gets one: the guardian resets it from their portal, or the
 * office does (Google Workspace for Education, Microsoft, Clever and Khan
 * Academy all work this way for young children).
 *
 * To prevent account enumeration the answer is ALWAYS the same — whether the
 * identifier matched, matched a managed account, or matched nothing — and it
 * always carries the sentence that tells a child who resets their account.
 */
declare(strict_types=1);

$in = mam_json_input();
$identifier = trim((string) (mam_str($in, 'identifier', 120) ?: mam_str($in, 'email', 120)));

if ($identifier !== '') {
    $r = mam_id_request_reset($identifier);
    if (!$r['sent'] && !$r['managed']) {
        mam_log('info', 'reset_request_unknown', ['id_hash' => sha1(strtolower($identifier))]);
    }
}

// Always the same answer — anti-enumeration — and always the guardian sentence.
mam_ok(['sent' => true, 'managed_note' => MAM_ID_MANAGED_SENTENCE]);
