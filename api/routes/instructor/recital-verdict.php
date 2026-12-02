<?php
/**
 * POST /api/instructor/recital-verdict {item_id, verdict: ready|not_yet, note}
 * A teacher says whether their own student's recital piece is ready
 * (recital-hall.php). Advice to the office, never a decision.
 */
declare(strict_types=1);
$u  = mam_require_user();
$in = mam_json_input();
try {
    mam_ok(['saved' => mam_recital_teacher_verdict((int) ($in['item_id'] ?? 0), (int) $u['id'], (string) ($in['verdict'] ?? ''), isset($in['note']) ? (string) $in['note'] : null)]);
} catch (InvalidArgumentException $e) {
    mam_fail($e->getMessage(), 422);
} catch (RuntimeException $e) {
    $m = $e->getMessage();
    mam_fail($m, $m === 'not_found' ? 404 : ($m === 'not_your_student' ? 403 : 409));
}
