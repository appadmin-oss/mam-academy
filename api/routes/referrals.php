<?php
/**
 * GET /api/referrals — the current user's referral code, shareable link and
 * their referrals with statuses (Advanced Modernization §6.3).
 */
declare(strict_types=1);
$u    = mam_require_user();
$uid  = (int) $u['id'];
mam_ok(mam_referral_view($uid));
