<?php
/**
 * GET /api/summer/status?ref=SUM-...&email=...
 * Public status lookup for summer programme applications — the same answer as
 * /api/application/status (the admissions model's one status view), kept for
 * links and pages that call it by name. The child's own email or the
 * guardian's; both the reference and the email are required.
 */
declare(strict_types=1);

$ref   = trim((string)($_GET['ref']   ?? ''));
$email = trim((string)($_GET['email'] ?? ''));

$st = null;
try { $st = mam_adm_status_lookup($ref, $email); }
catch (Throwable $e) { mam_log('warn', 'admission_status_lookup_failed', ['err' => $e->getMessage()]); }
if ($st === null) $st = mam_summer_application_status($ref, $email);
if (!$st) mam_fail('not_found', 404);

mam_ok(['application' => $st]);
