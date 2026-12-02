<?php
/**
 * Practice-log helpers — server-side stats for the student portal so streaks
 * and totals persist across devices (they used to live only in localStorage).
 */
declare(strict_types=1);

/**
 * Aggregate a student's practice logs into the same shape the dashboard UI
 * expects: a recent list plus { streak, weekMin, total, sessions }.
 * The streak counts consecutive days up to today (a session logged yesterday
 * keeps the streak alive until end of today).
 *
 * ⚠️ "Today" is a LAGOS day (mam_session_today()), never the server's UTC one.
 * Between midnight and 1am WAT the two disagree: a child practising at 00:30
 * on Monday was filed under Sunday, the week strip lit Sunday, and the home
 * screen still said "Practise today". `$now` exists so a test can stand at
 * that hour; the product never passes it.
 */
function mam_practice_stats(int $studentId, ?int $now = null): array {
    $rows = mam_db_all(
        'SELECT id, minutes, focus, notes, logged_on, created_at
           FROM practice_logs WHERE student_id = ? ORDER BY logged_on DESC, id DESC LIMIT 60',
        [$studentId]
    );
    $today = new DateTimeImmutable(mam_session_today($now), mam_session_tz());
    $ymd   = static fn (DateTimeImmutable $d): string => $d->format('Y-m-d');
    $total = 0; $weekMin = 0; $days = [];
    $weekAgo = $ymd($today->modify('-6 days'));
    foreach ($rows as $r) {
        $m = (int)$r['minutes']; $total += $m;
        $d = (string)$r['logged_on'];
        if ($d !== '' && $d >= $weekAgo) $weekMin += $m;
        if ($d !== '') $days[$d] = true;
    }
    $streak = 0;
    $cur = $today;
    if (!isset($days[$ymd($cur)])) $cur = $cur->modify('-1 day'); // grace for "today not yet logged"
    while (isset($days[$ymd($cur)])) { $streak++; $cur = $cur->modify('-1 day'); }
    // This week's practice as a Mon–Sun strip (real data) — powers the KTAMS
    // kids "week dots" and any weekly tracker. Each: day initial + whether a
    // session was logged that day + whether it's today.
    $dow = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];
    $monday = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
    $weekDays = [];
    for ($i = 0; $i < 7; $i++) {
        $dt = $ymd($monday->modify('+' . $i . ' days'));
        $weekDays[] = ['d' => $dow[$i], 'on' => isset($days[$dt]), 'today' => $dt === $ymd($today)];
    }
    return [
        'practice'      => $rows,
        'practiceStats' => ['streak' => $streak, 'weekMin' => $weekMin, 'total' => $total, 'sessions' => count($rows), 'weekDays' => $weekDays],
    ];
}

/**
 * The Lagos day a practice log is filed under: today, or yesterday when the
 * student says so - never another day. Yesterday exists so one evening a child
 * forgot to log does not quietly end a streak they actually kept; anything
 * further back (or in the future) is today. The client cannot choose a date.
 */
function mam_practice_log_day(?string $asked, ?int $now = null): string {
    $today = mam_session_today($now);
    $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
    return $asked === $yesterday ? $yesterday : $today;
}
