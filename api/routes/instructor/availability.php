<?php
/**
 * POST /api/instructor/availability {cells: ["dow|hour", …]}
 *   → saves the Availability grid into instructor_availability (instructor-desk.php).
 *   An empty list is legal and means "no hours on file", which the scheduler
 *   reads as free at any time; the answer's `message` says so.
 */
declare(strict_types=1);
$u  = mam_require_role('instructor', 'admin');
$in = mam_json_input();
$cells = $in['cells'] ?? null;
if (!is_array($cells) || count($cells) > 7 * count(MAM_DESK_HOURS)) mam_fail('validation', 422, ['fields' => ['cells']]);
try { mam_ok(mam_desk_availability_save((int) $u['id'], array_values($cells))); }
catch (\InvalidArgumentException $e) { mam_fail('validation', 422, ['reason' => $e->getMessage()]); }
