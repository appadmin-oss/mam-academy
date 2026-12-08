<?php
/**
 * Notification centre (LMS L3) — a per-user in-app inbox over the automation
 * spine. mam_notify() is the single write path; it is best-effort and
 * never-throws so emitting a notification can never break the action that
 * triggered it (feedback, finalize, assignment, …). Reads are owner-scoped:
 * a user can only ever see or mark their own notifications.
 */
declare(strict_types=1);

/* ── Quiet hours ──────────────────────────────────────────────────────────
   Nobody teaching or learning here is reached at night. A notice written for
   a student or an instructor between 21:00 and 07:00 (Lagos) is stored at
   once — the action that raised it is not delayed — but it does not appear
   in their inbox or count as unread until 07:00. Safeguarding and incidents
   are the exception: those reach people whatever the hour. Families are not
   held here: their own channel settings decide (guardian-comms.php). */

/** Quiet hours, Lagos wall clock: [start hour, end hour). */
const MAM_QUIET_HOURS = [21, 7];

/** Roles whose notices wait for the morning. */
const MAM_QUIET_ROLES = ['student', 'instructor'];

/** Notice types that are never held. */
const MAM_QUIET_EXEMPT = ['safeguarding', 'incident'];

/** "Now" for quiet hours. Production reads the clock; the test harness pins it
    to midday Lagos ($GLOBALS['__mam_quiet_now']), because otherwise every test
    that raises a notice and reads it back fails between 21:00 and 07:00 —
    the notice is correctly held. Tests of the window itself pass $ts. */
function mam_quiet_now(): int {
    return (int) ($GLOBALS['__mam_quiet_now'] ?? time());
}

/** The Lagos wall-clock moment for a timestamp. */
function mam_quiet_lagos(?int $ts = null): DateTimeImmutable {
    return (new DateTimeImmutable('@' . ($ts ?? mam_quiet_now())))->setTimezone(mam_session_tz());
}

/** True inside quiet hours. The window wraps midnight, so it is two tests, not one range. */
function mam_quiet_hours_now(?int $ts = null): bool {
    $h = (int) mam_quiet_lagos($ts)->format('G');
    [$from, $to] = MAM_QUIET_HOURS;
    return $from > $to ? ($h >= $from || $h < $to) : ($h >= $from && $h < $to);
}

/** When quiet hours end, as a UTC 'Y-m-d H:i:s' — the next 07:00 in Lagos. Null outside quiet hours. */
function mam_quiet_hours_end(?int $ts = null): ?string {
    if (!mam_quiet_hours_now($ts)) return null;
    $d = mam_quiet_lagos($ts);
    $end = $d->setTime(MAM_QUIET_HOURS[1], 0, 0);
    if ($end <= $d) $end = $end->modify('+1 day');
    return $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/** Whether a notice of this type to this user waits for the morning. */
function mam_quiet_applies(int $userId, string $type): bool {
    if (in_array($type, MAM_QUIET_EXEMPT, true)) return false;
    try {
        $roles = function_exists('mam_user_roles')
            ? mam_user_roles(mam_db_row('SELECT * FROM users WHERE id = ?', [$userId]) ?: [])
            : [(string) (mam_db_row('SELECT role FROM users WHERE id = ?', [$userId])['role'] ?? '')];
    } catch (\Throwable $e) { return false; }
    return (bool) array_intersect($roles, MAM_QUIET_ROLES);
}

/** SQL for "this notice has been delivered", against a column alias. */
function mam_notify_delivered_sql(): string {
    return '(deliver_after IS NULL OR deliver_after <= ?)';
}

/** Create an in-app notification for a user. Best-effort; returns the id, or 0. */
function mam_notify(int $userId, string $type, string $title, ?string $body = null, ?string $url = null, ?int $ts = null): int {
    if ($userId <= 0 || !function_exists('mam_db')) return 0;
    $title = trim($title);
    if ($title === '') return 0;
    $row = [
        'user_id' => $userId,
        'type'    => mb_substr($type, 0, 64),
        'title'   => mb_substr($title, 0, 200),
        'body'    => $body !== null ? mb_substr($body, 0, 2000) : null,
        'url'     => $url !== null ? mb_substr($url, 0, 500) : null,
    ];
    $hold = mam_quiet_hours_end($ts);
    if ($hold !== null && mam_quiet_applies($userId, $row['type'])) $row['deliver_after'] = $hold;
    try {
        return mam_db_insert('notifications', $row);
    } catch (\Throwable $e) {
        // Before v127 the column does not exist: deliver at once rather than lose the notice.
        if (!isset($row['deliver_after'])) return 0;
        unset($row['deliver_after']);
        try { return mam_db_insert('notifications', $row); } catch (\Throwable $e2) { return 0; }
    }
}

/** A user's notifications, newest first; optionally unread only. */
function mam_notifications(int $userId, bool $unreadOnly = false, int $limit = 50): array {
    if ($userId <= 0) return [];
    $sql = "SELECT id, type, title, body, url, read_at, created_at FROM notifications WHERE user_id = ? AND " . mam_notify_delivered_sql();
    if ($unreadOnly) $sql .= " AND read_at IS NULL";
    $sql .= " ORDER BY id DESC LIMIT " . max(1, min(200, $limit));
    try { return mam_db_all($sql, [$userId, gmdate('Y-m-d H:i:s')]); } catch (\Throwable $e) { return []; }
}

/** Count of a user's unread notifications. */
function mam_notifications_unread_count(int $userId): int {
    if ($userId <= 0) return 0;
    try { return (int)(mam_db_row("SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND read_at IS NULL AND " . mam_notify_delivered_sql(), [$userId, gmdate('Y-m-d H:i:s')])['n'] ?? 0); }
    catch (\Throwable $e) { return 0; }
}

/** Mark one notification read (owner-scoped). Returns true if it changed. */
function mam_notification_mark_read(int $userId, int $id): bool {
    if ($userId <= 0 || $id <= 0) return false;
    try {
        $row = mam_db_row("SELECT id, read_at FROM notifications WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (!$row || $row['read_at'] !== null) return false;
        mam_db_update('notifications', ['read_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        return true;
    } catch (\Throwable $e) { return false; }
}

/** Mark all of a user's unread notifications read. Returns the number affected. */
function mam_notifications_mark_all_read(int $userId): int {
    if ($userId <= 0) return 0;
    try {
        $n = mam_notifications_unread_count($userId);
        // Only what has been delivered: a notice still waiting for 07:00 stays unread.
        mam_db()->prepare("UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL AND " . mam_notify_delivered_sql())
                ->execute([date('Y-m-d H:i:s'), $userId, gmdate('Y-m-d H:i:s')]);
        return $n;
    } catch (\Throwable $e) { return 0; }
}
