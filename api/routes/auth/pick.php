<?php
/**
 * POST /api/auth/pick { pick_token, user_id }
 *
 * "Who's signing in?" — the second step after one password matched several
 * accounts on a shared family address (POST /api/auth/login answered with
 * `pick`). The token proves the password; it is single-use, lasts ten
 * minutes, and opens only the accounts listed with it (mam_id_pick()).
 */
declare(strict_types=1);

$in = mam_json_input();
$token = mam_str($in, 'pick_token', 64);
$userId = (int) ($in['user_id'] ?? 0);
if (!$token || $userId <= 0) mam_fail('validation', 422, ['fields' => ['pick_token', 'user_id']]);

$user = mam_id_pick($token, $userId);
if (!$user) {
    mam_rate_limit_record('login', mam_client_ip(), 600);
    mam_fail('pick_expired', 401, ['message' => 'That choice has expired. Sign in again.']);
}
$roles = mam_user_roles($user);
mam_ok([
    'user' => [
        'id' => (int) $user['id'], 'email' => $user['email'], 'name' => $user['name'], 'role' => $user['role'],
        'roles' => $roles, 'username' => mam_id_username((int) $user['id']),
        'must_change_password' => (int) $user['must_change_password'] === 1,
    ],
    'redirect' => mam_post_login_redirect($roles),
]);
