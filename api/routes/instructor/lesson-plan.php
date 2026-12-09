<?php
/**
 * POST /api/instructor/lesson-plan {session_id, do, plan?, coverage?, family_note?, private_note?, reason?}
 *   do = save | submit | withdraw | reopen | log
 *
 * The teacher's half of a lesson plan (academics/lib/lesson-plans.php). The
 * office approves, asks for changes and signs logs off on the console; this
 * route cannot. Every write answers with the state that is now stored.
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
$me = (int) $u['id'];
$in = mam_json_input();
$sid = (int) ($in['session_id'] ?? 0);
$plan = is_array($in['plan'] ?? null) ? $in['plan'] : [];
try {
    $out = match ((string) ($in['do'] ?? '')) {
        'save'     => mam_lp_save($me, $sid, $plan),
        'submit'   => mam_lp_submit($me, $sid, $plan),
        'withdraw' => mam_lp_withdraw($me, $sid),
        'reopen'   => mam_lp_reopen($me, $sid, (string) ($in['reason'] ?? '')),
        'log'      => mam_lp_log($me, $sid, ['plan' => $plan, 'coverage' => (array) ($in['coverage'] ?? []),
                          'family_note' => (string) ($in['family_note'] ?? ''), 'private_note' => (string) ($in['private_note'] ?? '')]),
        default    => throw new InvalidArgumentException('bad_action'),
    };
    mam_ok($out);
} catch (\InvalidArgumentException $e) { mam_fail('validation', 422, ['reason' => $e->getMessage()]); }
catch (\RuntimeException $e) {
    $m = $e->getMessage();
    mam_fail($m, $m === 'forbidden' ? 403 : ($m === 'not_found' ? 404 : 409));
}
