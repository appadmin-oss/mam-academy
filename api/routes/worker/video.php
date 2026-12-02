<?php
/**
 * The video analysis worker's API (learning/lib/video-analysis.php). The
 * worker PULLS: this host never connects out to it, and it needs no public
 * port of its own.
 *
 *   POST /api/worker/video/claim      { worker }                     → { job } | { job: null }
 *   POST /api/worker/video/result     { worker, job_id, result }     → { status, held }
 *   POST /api/worker/video/fail       { worker, job_id, error }      → { status, retry_in_s? }
 *   POST /api/worker/video/heartbeat  { worker, version, tools }     → { queued, enabled, poll_s }
 *
 * Every request carries X-MAM-Ts, X-MAM-Nonce and X-MAM-Signature: an HMAC
 * over ts, nonce, the action and the body's hash, with the shared secret
 * (the drive.php pattern, plus a nonce so a captured request cannot be sent
 * twice). Five minutes either side of now, once only. No cookie, no CSRF —
 * the signature is the authentication.
 */
declare(strict_types=1);

$action = (string) ($GLOBALS['mam_va_action'] ?? '');
$raw = file_get_contents('php://input') ?: '';
if (strlen($raw) > 512 * 1024) mam_fail('too_large', 413);
try {
    mam_va_verify($action, $raw, (string) ($_SERVER['HTTP_X_MAM_TS'] ?? ''), (string) ($_SERVER['HTTP_X_MAM_NONCE'] ?? ''),
        strtolower((string) ($_SERVER['HTTP_X_MAM_SIGNATURE'] ?? '')));
} catch (RuntimeException $e) {
    mam_log('warn', 'video_worker_refused', ['action' => $action, 'why' => $e->getMessage()]);
    mam_fail($e->getMessage(), $e->getMessage() === 'not_configured' ? 503 : 401);
}
$in = json_decode($raw, true);
if (!is_array($in)) mam_fail('bad_body', 400);
$worker = (string) ($in['worker'] ?? '');
if (!mam_va_worker_id_ok($worker)) mam_fail('bad_worker', 422);

try {
    switch ($action) {
        case 'heartbeat': mam_ok(mam_va_heartbeat($worker, $in));
        case 'claim':
            mam_va_heartbeat($worker, ['version' => (string) ($in['version'] ?? '')]);
            mam_ok(['job' => mam_va_enabled() ? mam_va_claim($worker) : null]);
        case 'result': mam_ok(mam_va_result($worker, (int) ($in['job_id'] ?? 0), (array) ($in['result'] ?? [])));
        case 'fail':   mam_ok(mam_va_fail($worker, (int) ($in['job_id'] ?? 0), (string) ($in['error'] ?? 'unknown')));
    }
} catch (RuntimeException $e) {
    $m = $e->getMessage();
    mam_fail(explode(':', $m)[0], $m === 'not_your_job' ? 409 : 422, ['detail' => $m]);
}
mam_fail('not_found', 404);
