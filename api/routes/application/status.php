<?php
/**
 * GET /api/application/status?ref=...&email=...
 * Public applicant status lookup, for EVERY kind of application (MAM-, SUM-,
 * SCH-, FAC-). BOTH the reference and an email that belongs to it — the
 * applicant's own or the guardian's — are required, so applications cannot be
 * enumerated by reference. Rate-limited.
 *
 * Answers from the admissions model (mam_adm_status_lookup: one timeline, the
 * next step, by when, who to contact). The older per-kind lookups remain the
 * fallback, so the page still answers on a host whose schema has not reached
 * v115 yet. Returns 404 when not found / email mismatch.
 */
declare(strict_types=1);

$ref   = (string)($_GET['ref'] ?? '');
$email = (string)($_GET['email'] ?? '');

$st = null;
try { $st = mam_adm_status_lookup($ref, $email); }
catch (Throwable $e) { mam_log('warn', 'admission_status_lookup_failed', ['err' => $e->getMessage()]); }
if ($st === null) {
    // A MAM Scholars Initiative reference (SCH-…) is looked up in its own table.
    $st = stripos(trim($ref), 'SCH-') === 0
        ? mam_scholarship_status_view($ref, $email)
        : (stripos(trim($ref), 'SUM-') === 0 ? mam_summer_application_status($ref, $email) : mam_application_status($ref, $email));
}
if (!$st) mam_fail('not_found', 404);

mam_ok(['application' => $st]);
