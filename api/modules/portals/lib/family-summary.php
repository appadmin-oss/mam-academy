<?php
/**
 * MAM Academy — the family's weekly summary, and quiet hours.
 * ─────────────────────────────────────────────────────────────
 * One message a week per guardian, covering every child they follow: the next
 * class, what is waiting to be handed in, and how many days the child practised.
 * Research (docs/design/2026-12-prototype/README.md): a weekly digest beats a
 * notification per post, and a family reads one message where it ignores ten.
 *
 * Rules, each easy to "simplify" away:
 *   • The summary is built ONLY from what the guardian's scope already grants
 *     (mam_parent_scope_allows): a billing-only contact gets no class, no work
 *     and no practice, and a guardian with nothing they may see gets no email.
 *   • Practice is PROGRESS, never the log (MAM_PARENT_NEVER names the log): the
 *     number of days, nothing about minutes per day, focus or notes.
 *   • Once per guardian per ISO week, deduped through the `events` table, so a
 *     re-run cron or a second job runner never sends it twice.
 *   • Nothing goes out in quiet hours (21:00–07:00, Lagos). The sweep simply
 *     sends nothing then; the next run after 07:00 picks the week up.
 *   • A guardian who switched email off in their channel settings is skipped.
 *     The summary is 'general', never one of the topics that always reach them.
 *   • Off by default (automation `family_weekly_summary`): an academy turns it
 *     on when the wording has been read.
 */
declare(strict_types=1);

/** The summary goes from this weekday (ISO: 7 = Sunday) and hour (Lagos) onwards. */
const MAM_FAMILY_SUMMARY_DAY  = 7;
const MAM_FAMILY_SUMMARY_HOUR = 18;

/** The Lagos wall-clock moment for a timestamp. */
function mam_family_lagos(?int $ts = null): DateTimeImmutable {
    return mam_quiet_lagos($ts);
}

/** The week key the dedupe uses: ISO year + week, Lagos. */
function mam_family_summary_week(?int $ts = null): string {
    return mam_family_lagos($ts)->format('o-\WW');
}

/** Is the summary due now? The chosen day from the chosen hour, outside quiet hours. */
function mam_family_summary_due(?int $ts = null): bool {
    $d = mam_family_lagos($ts);
    if ((int) $d->format('N') !== MAM_FAMILY_SUMMARY_DAY) return false;
    if ((int) $d->format('G') < MAM_FAMILY_SUMMARY_HOUR) return false;
    return !mam_quiet_hours_now($ts);
}

/**
 * What one guardian's summary says, child by child, limited to their scope.
 * Returns ['children' => [...], 'empty' => bool]. Each child carries only the
 * parts the guardian may see; a part they may not see is absent, not null.
 */
function mam_family_summary_for(int $guardianId, ?int $now = null): array {
    $out = [];
    foreach (mam_parent_children($guardianId) as $c) {
        $sid = (int) $c['student_id'];
        $first = trim(explode(' ', (string) ($c['student_name'] ?? ''))[0]) ?: 'Your child';
        $row = ['student_id' => $sid, 'first' => $first, 'course' => $c['course_name'] ?? $c['cohort_title'] ?? null];
        if (mam_parent_scope_allows($guardianId, $sid, 'timetable')) {
            $next = null;
            try { $next = function_exists('mam_checkin_next_class') ? mam_checkin_next_class($sid) : null; } catch (\Throwable $e) {}
            $row['next_class'] = $next ? [
                'title' => (string) ($next['session']['title'] ?? $next['title'] ?? $next['cohort_title'] ?? 'Class'),
                'at'    => (string) ($next['session']['scheduled_at'] ?? $next['scheduled_at'] ?? ''),
            ] : null;
        }
        if (mam_parent_scope_allows($guardianId, $sid, 'reports')) {
            $open = 0; $due = null;
            try {
                foreach (mam_student_assignments($sid) as $a) {
                    if ((string) $a['status'] === 'done') continue;
                    $open++;
                    if (!empty($a['due_on']) && ($due === null || $a['due_on'] < $due)) $due = (string) $a['due_on'];
                }
            } catch (\Throwable $e) {}
            $row['work'] = ['open' => $open, 'next_due' => $due];
            $days = 0;
            try {
                $ps = mam_practice_stats($sid, $now);
                foreach (($ps['practiceStats']['weekDays'] ?? []) as $d) if (!empty($d['on'])) $days++;
            } catch (\Throwable $e) {}
            $row['practice_days'] = $days;
        }
        if (count($row) > 3) $out[] = $row;
    }
    return ['children' => $out, 'empty' => !$out];
}

/** The email body: plain sentences, one block per child. Escaped. */
function mam_family_summary_html(string $guardianFirst, array $summary): string {
    $e = static fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $h = '<p>Hello ' . $e($guardianFirst) . ', here is the week ahead at MAM Academy.</p>';
    foreach ($summary['children'] as $c) {
        $h .= '<h3>' . $e($c['first']) . ($c['course'] ? ' · ' . $e($c['course']) : '') . '</h3><ul>';
        if (array_key_exists('next_class', $c)) {
            $h .= '<li>' . ($c['next_class'] && $c['next_class']['at'] !== ''
                ? 'Next class: ' . $e($c['next_class']['title']) . ', ' . $e(mam_session_fmt($c['next_class']['at']))
                : 'No class booked yet.') . '</li>';
        }
        if (isset($c['work'])) {
            $h .= '<li>' . ($c['work']['open'] > 0
                ? $e($c['work']['open'] . ' piece' . ($c['work']['open'] === 1 ? '' : 's') . ' of work to hand in')
                  . ($c['work']['next_due'] ? ', the next by ' . $e(date('D j M', (int) strtotime($c['work']['next_due'] . ' 12:00:00'))) : '')
                : 'Nothing waiting to be handed in.') . '</li>';
        }
        if (isset($c['practice_days'])) {
            $h .= '<li>Practised on ' . $e($c['practice_days'] . ' of the last 7 days') . '.</li>';
        }
        $h .= '</ul>';
    }
    $h .= '<p>You can change how we reach you in the family portal, under Messages.</p>';
    return $h;
}

/**
 * The weekly sweep. Sends nothing unless the automation is on and the summary
 * is due ($ts lets a test name the moment). Returns how many were sent.
 */
function mam_family_summary_sweep(?int $ts = null, int $limit = 500): int {
    if (!function_exists('mam_automation_on') || !mam_automation_on('family_weekly_summary')) return 0;
    if (!mam_family_summary_due($ts)) return 0;
    $week = mam_family_summary_week($ts);
    try {
        $guardians = mam_db_all(
            "SELECT DISTINCT u.id, u.name, u.email FROM parent_links pl JOIN users u ON u.id = pl.parent_id
              WHERE u.status = 'active' AND u.email IS NOT NULL AND u.email <> '' LIMIT " . max(1, $limit)
        );
    } catch (\Throwable $e) { return 0; }
    $sent = 0;
    foreach ($guardians as $g) {
        $gid = (int) $g['id'];
        try {
            if (mam_db_row("SELECT id FROM events WHERE type = 'family.summary' AND entity_id = ? AND payload LIKE ?",
                [$gid, '%"week":"' . $week . '"%'])) continue;
        } catch (\Throwable $e) { continue; }
        if (function_exists('mam_guardian_channels') && !in_array('email', mam_guardian_channels($gid)['channels'] ?? [], true)) continue;
        $sum = mam_family_summary_for($gid, $ts);
        if ($sum['empty']) continue;
        $first = trim(explode(' ', (string) ($g['name'] ?? ''))[0]) ?: 'there';
        try {
            if (!mam_send((string) $g['email'], 'Your week at MAM Academy', mam_family_summary_html($first, $sum), 'family_summary', true)) continue;
        } catch (\Throwable $e) { continue; }
        mam_event('family.summary', 'user', $gid, ['week' => $week]);
        if (function_exists('mam_automation_touch')) mam_automation_touch('family_weekly_summary');
        $sent++;
    }
    return $sent;
}
