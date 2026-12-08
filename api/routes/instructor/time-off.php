<?php
/**
 * POST /api/instructor/time-off {date: "YYYY-MM-DD", reason}  — ask for a day off.
 * POST /api/instructor/time-off {withdraw: id}               — take back a waiting request.
 *
 * A REQUEST: the office decides on the console's Staff & vetting screen, and
 * nothing moves a class on its own (instructor-desk.php).
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
$me = (int) $u['id'];
$in = mam_json_input();
try {
    if (!empty($in['withdraw'])) { mam_desk_time_off_withdraw($me, (int) $in['withdraw']); mam_ok(['withdrawn' => true]); }
    mam_ok(mam_desk_time_off_request($me, (string) ($in['date'] ?? ''), (string) ($in['reason'] ?? '')));
} catch (\InvalidArgumentException $e) { mam_fail('validation', 422, ['reason' => $e->getMessage()]); }
catch (\RuntimeException $e) { mam_fail($e->getMessage(), 409); }
