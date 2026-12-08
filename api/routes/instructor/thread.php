<?php
/**
 * GET /api/instructor/thread?id=N → one conversation with a family, marked read.
 * The caller must be a participant (guardian-comms.php); anyone else is 403.
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
$id = (int) ($_GET['id'] ?? 0);
if ($id < 1) mam_fail('validation', 422, ['fields' => ['id']]);
try { mam_ok(['thread' => mam_desk_thread((int) $u['id'], $id)]); }
catch (\RuntimeException $e) { mam_fail($e->getMessage(), $e->getMessage() === 'forbidden' ? 403 : 404); }
