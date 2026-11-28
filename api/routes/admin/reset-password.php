<?php
/**
 * POST /api/admin/reset-password {user_id}
 *
 * Emails the person a link to choose a new password and ends their sessions.
 * It used to take a password an administrator chose and email it in plain text
 * (HANDOFF §4w); a `password` field in the body is now ignored.
 */
declare(strict_types=1);

$in = mam_json_input();
$userId = (int)($in['user_id'] ?? 0);
if (!$userId) mam_fail('validation', 422, ['fields' => ['user_id']]);
if (!mam_db_row('SELECT id FROM users WHERE id = ?', [$userId])) mam_fail('user_not_found', 404);

// A managed (under-13) account's link goes to its guardians (people.php).
$actor = mam_admin_actor();
$r = mam_id_office_reset($userId, $actor ? (int) $actor['id'] : null);
if (empty($r['made'])) mam_fail('not_sent', 409, ['message' => 'The account must be active and have an email address, or (for a child) a linked guardian with one.']);
mam_ok(['reset' => true, 'link_sent' => $r['sent'] > 0, 'route' => $r['route']]);
