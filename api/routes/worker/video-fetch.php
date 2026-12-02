<?php
/**
 * GET /api/worker/video/fetch?job=N&w=<worker>&t=<token>
 *
 * The recording behind one job, for a file kept on this host (a take, or a
 * stored file when no bucket is set). A bucket file is fetched from the
 * bucket with its own ten-minute presigned link and never passes through here.
 * The token is bound to the job, the worker and an expiry at most ten minutes
 * out, and the file streams only while that worker still holds that job.
 */
declare(strict_types=1);

$job = (int) ($_GET['job'] ?? 0);
$w = (string) ($_GET['w'] ?? '');
$t = (string) ($_GET['t'] ?? '');
if ($job <= 0 || !mam_va_worker_id_ok($w) || !mam_va_configured() || !mam_va_fetch_token_ok($t, $job, $w)) mam_fail('forbidden', 403);
$f = mam_va_local_file($job, $w);
if (!$f) mam_fail('not_found', 404);
if (!defined('MAM_RESPONSE_SENT')) define('MAM_RESPONSE_SENT', true);   // bytes go out below
header_remove('Content-Type');
header('Content-Type: ' . $f['type']);
header('Content-Length: ' . (string) filesize($f['path']));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($f['path']);
