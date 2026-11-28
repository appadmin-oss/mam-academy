<?php
/**
 * POST /api/scholarship/apply
 *
 * MAM Scholars Initiative — capture an opt-in scholarship application (essay
 * assessment + commitment). Public, CSRF-protected, rate-limited, honeypot-
 * guarded. Decides nothing: it stores the submission for a human committee.
 */
declare(strict_types=1);

$in = mam_json_input();
mam_honeypot($in);

$v = mam_scholarship_validate($in);
if (!empty($v['errors'])) mam_fail('validation', 422, ['fields' => $v['errors']]);

$res = mam_scholarship_create($v['data'], mam_client_ip());

$schRow = mam_db_row('SELECT id FROM scholarship_applications WHERE reference = ?', [$res['reference']]);
// The admissions model (schema v115): this application's header, choices and
// people, beside the old row. Dual-write: logged, never fails the submission.
try { mam_adm_capture('scholarship_applications', (int) ($schRow['id'] ?? 0)); }
catch (Throwable $e) { mam_log('warn', 'admission_capture_failed', ['table' => 'scholarship_applications', 'err' => $e->getMessage()]); }

// A confirmation to the applicant and a notice to the office, after the reply.
$schRef = $res['reference'];
mam_after_response(function () use ($schRef) { mam_scholarship_notify($schRef); });

mam_ok([
    'submitted' => true,
    'reference' => $res['reference'],
    'status'    => $res['status'],
]);
