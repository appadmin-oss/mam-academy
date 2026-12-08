<?php
/**
 * POST /api/instructor/ask {q} → {q, t, src, go}
 *
 * Answers from the caller's OWN records by rule (instructor-desk.php), worked
 * out when asked. No model is called and nothing leaves the academy; an
 * answer names the screen it came from so the teacher can check it.
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
$in = mam_json_input();
try { mam_ok(mam_desk_ask((int) $u['id'], (string) ($in['q'] ?? ''))); }
catch (\InvalidArgumentException $e) { mam_fail('validation', 422, ['reason' => $e->getMessage()]); }
