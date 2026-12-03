<?php
/**
 * POST /api/instructor/live-prefs {cohort_id, chat, share} — each 'default' | 'on' | 'off'.
 * A class's lead (or an admin) chooses whether students may chat and share
 * their screen in its online classes (live-record.php). Audited.
 */
declare(strict_types=1);
$u  = mam_require_user();
$in = mam_json_input();
try {
    mam_ok(['live' => mam_live_class_prefs_set((int) ($in['cohort_id'] ?? 0), (int) $u['id'],
        (string) ($in['chat'] ?? 'default'), (string) ($in['share'] ?? 'default'), mam_user_has_role($u, 'admin'))]);
} catch (InvalidArgumentException $e) {
    mam_fail($e->getMessage(), 422);
} catch (RuntimeException $e) {
    $m = $e->getMessage();
    mam_fail($m, $m === 'not_found' ? 404 : 403);
}
