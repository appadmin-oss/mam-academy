<?php
/**
 * MAM Academy — the Recital Hall's judgement layer (HANDOFF §4z26).
 * ─────────────────────────────────────────────────────────────
 * recital.php is the record: who offered what, the running order, the
 * programme. This file is what the record is checked against — each piece of
 * it a question another part of the academy already answers:
 *
 *   is the piece ready?        the student's OWN teacher says (teaching.php)
 *   is the order well paced?   a suggestion, never an automatic reorder
 *   is the date sound?         closures (scheduling.php) and classes the
 *                              performers would otherwise be in
 *   will families remember?    a reminder two days out, with their own slot
 *                              (automations registry + run-jobs)
 *   is it celebrated?          a badge and a line in the family's wins
 *                              (achievements.php)
 *
 * Nothing here scores a child's playing, ranks performers, or decides on its
 * own: the teacher's word is advice to the office, the order is a proposal a
 * person accepts, and every warning names the fact behind it.
 */
declare(strict_types=1);

const MAM_RECITAL_VERDICTS = ['ready', 'not_yet'];
/** How far ahead the reminder goes out, in hours. */
const MAM_RECITAL_REMIND_HOURS = 48;
/** How much of the hall's time a performer's class is checked against, beyond the programme. */
const MAM_RECITAL_CLASH_MARGIN_MIN = 30;

/* ── Readiness: the teacher's word ────────────────────────────────────────── */

/**
 * The people who teach this student now: the enrolment's own teacher and the
 * leads and assistants of their classes. Every candidate is re-asked through
 * mam_teaches_student(), the one rule (CLAUDE.md gotcha #16), so a cover booked
 * for one session — or an ended row — never counts.
 */
function mam_recital_teachers_of(int $studentId): array {
    if ($studentId <= 0) return [];
    $ph = implode(',', array_fill(0, count(MAM_ENROLMENT_TEACHABLE), '?'));
    $ids = [];
    $rows = mam_db_all(
        "SELECT ce.instructor_id AS a, co.instructor_id AS b, ce.cohort_id
           FROM course_enrollments ce LEFT JOIN cohorts co ON co.id = ce.cohort_id
          WHERE ce.student_id = ? AND ce.status IN ($ph)", array_merge([$studentId], MAM_ENROLMENT_TEACHABLE));
    $cohorts = [];
    foreach ($rows as $r) {
        foreach (['a', 'b'] as $k) if ((int) ($r[$k] ?? 0) > 0) $ids[(int) $r[$k]] = true;
        if ((int) ($r['cohort_id'] ?? 0) > 0) $cohorts[(int) $r['cohort_id']] = true;
    }
    if ($cohorts) {
        $cp = implode(',', array_fill(0, count($cohorts), '?'));
        try {
            foreach (mam_db_all("SELECT DISTINCT instructor_id FROM cohort_staff WHERE cohort_id IN ($cp) AND role IN ('lead','assistant')
                                  AND session_id IS NULL AND ended_reason IS NULL", array_keys($cohorts)) as $s) {
                $ids[(int) $s['instructor_id']] = true;
            }
        } catch (\Throwable $e) { /* cohort_staff predates nothing here; the lead copy above still stands */ }
    }
    $out = [];
    foreach (array_keys($ids) as $id) {
        if (!mam_teaches_student($id, $studentId)) continue;
        $u = mam_db_row("SELECT id, name, email FROM users WHERE id = ? AND status = 'active'", [$id]);
        if ($u) $out[] = $u;
    }
    usort($out, fn($a, $b) => strcmp((string) $a['name'], (string) $b['name']));
    return $out;
}

/** Tell a student's teachers that a piece was put forward, so the readiness question reaches them. */
function mam_recital_notify_teachers(int $itemId): int {
    $it = mam_db_row('SELECT ri.*, r.title AS recital_title, u.name AS student_name FROM recital_items ri
                        JOIN recitals r ON r.id = ri.recital_id JOIN users u ON u.id = ri.student_id WHERE ri.id = ?', [$itemId]);
    if (!$it || !function_exists('mam_notify')) return 0;
    $n = 0;
    foreach (mam_recital_teachers_of((int) $it['student_id']) as $t) {
        try {
            $n += mam_notify((int) $t['id'], 'recital.proposed', $it['student_name'] . ' offered a piece for ' . $it['recital_title'],
                '"' . $it['title'] . '". Is it ready to be played in public? Your answer goes to the office before they decide.',
                '/portal/instructor/#recitals') > 0 ? 1 : 0;
        } catch (\Throwable $e) { /* a notice never blocks a proposal */ }
    }
    return $n;
}

/**
 * The teacher's answer. 'ready', or 'not_yet' with a sentence — which also goes
 * to the student, because "not yet, and here is what to work on" from their own
 * teacher is the teaching moment a bare refusal from the office is not.
 * Throws RuntimeException('not_found'|'not_your_student'|'recital_closed'|'already_decided'),
 * InvalidArgumentException('bad_verdict'|'note_required').
 */
function mam_recital_teacher_verdict(int $itemId, int $teacherId, string $verdict, ?string $note = null): bool {
    if (!in_array($verdict, MAM_RECITAL_VERDICTS, true)) throw new InvalidArgumentException('bad_verdict');
    $note = trim((string) $note);
    if ($verdict === 'not_yet' && mb_strlen($note) < 8) throw new InvalidArgumentException('note_required');
    $it = mam_db_row('SELECT ri.*, r.status AS recital_status, r.title AS recital_title FROM recital_items ri JOIN recitals r ON r.id = ri.recital_id WHERE ri.id = ?', [$itemId]);
    if (!$it) throw new RuntimeException('not_found');
    if (!mam_teaches_student($teacherId, (int) $it['student_id'])) throw new RuntimeException('not_your_student');
    if (in_array((string) $it['recital_status'], ['completed', 'cancelled'], true)) throw new RuntimeException('recital_closed');
    if (!in_array((string) $it['status'], ['proposed', 'accepted'], true)) throw new RuntimeException('already_decided');
    mam_db_update('recital_items', ['teacher_verdict' => $verdict, 'teacher_note' => $note !== '' ? mb_substr($note, 0, 600) : null,
        'teacher_id' => $teacherId, 'teacher_at' => date('Y-m-d H:i:s')], ['id' => $itemId]);
    if ($verdict === 'not_yet' && function_exists('mam_notify')) {
        try {
            mam_notify((int) $it['student_id'], 'recital.teacher', 'Your teacher on "' . $it['title'] . '"', $note, '/portal/student/#recitals');
        } catch (\Throwable $e) {}
    }
    if (function_exists('mam_audit')) mam_audit('recital_teacher_verdict', 'recital_item', $itemId, ['verdict' => $verdict, 'by' => $teacherId]);
    return true;
}

/** The pieces a teacher's own students have offered, for recitals still being put together or about to happen. */
function mam_recital_for_teacher(int $teacherId): array {
    $out = [];
    $rows = mam_db_all(
        "SELECT ri.id, ri.student_id, ri.title, ri.composer, ri.instrument, ri.duration_min, ri.status, ri.note,
                ri.teacher_verdict, ri.teacher_note, ri.teacher_id, ri.teacher_at,
                r.id AS recital_id, r.title AS recital_title, r.status AS recital_status, r.starts_at, r.slug, u.name AS student_name
           FROM recital_items ri JOIN recitals r ON r.id = ri.recital_id JOIN users u ON u.id = ri.student_id
          WHERE ri.status IN ('proposed','accepted') AND r.status IN ('draft','open','programmed')
          ORDER BY COALESCE(r.starts_at, r.created_at), ri.id LIMIT 300");
    foreach ($rows as $r) {
        if (!mam_teaches_student($teacherId, (int) $r['student_id'])) continue;
        $r['starts_at'] = mam_recital_iso($r['starts_at']);
        $r['waiting'] = $r['teacher_verdict'] === null && $r['status'] === 'proposed';
        $out[] = $r;
    }
    return $out;
}

/* ── Pacing: a suggested running order ────────────────────────────────────── */

/**
 * A proposed running order, never applied by itself. The rules come from how
 * teachers actually build student programmes (research brief 2026-12-02):
 * order by pacing, not by level (ordering by level ranks children in public);
 * short pieces — usually the youngest players — early; the longest pieces in the
 * middle, never last; no two pieces in a row on the same instrument where the
 * programme allows it; and the same child never twice running.
 *
 * $pieces: rows with id, section, instrument, duration_min, student_id.
 * Sections keep their own order (opening → main → finale).
 * @return array{order:array<int,array{0:int,1:string}>,interval_after:?int,reasons:string[]}
 */
function mam_recital_suggest_order(array $pieces): array {
    $bySec = ['opening' => [], 'main' => [], 'finale' => []];
    foreach ($pieces as $p) {
        $s = in_array((string) ($p['section'] ?? 'main'), ['opening', 'main', 'finale'], true) ? (string) $p['section'] : 'main';
        $bySec[$s][] = $p;
    }
    $reasons = [];
    $order = [];
    foreach ($bySec as $sec => $list) {
        if (!$list) continue;
        // Shortest first; ties by id so the suggestion is the same every time it is asked.
        usort($list, fn($a, $b) => [(int) $a['duration_min'], (int) $a['id']] <=> [(int) $b['duration_min'], (int) $b['id']]);
        // The longest piece goes to the middle rather than the end.
        if (count($list) >= 3) {
            $long = array_pop($list);
            array_splice($list, intdiv(count($list) + 1, 2), 0, [$long]);
        }
        // Spread instruments and children: when a neighbour repeats, pull forward
        // the nearest later piece that does not.
        $n = count($list);
        for ($i = 1; $i < $n; $i++) {
            $prev = $list[$i - 1];
            $same = fn($x) => (int) $x['student_id'] === (int) $prev['student_id']
                || (trim(mb_strtolower((string) ($x['instrument'] ?? ''))) !== '' && mb_strtolower(trim((string) $x['instrument'])) === mb_strtolower(trim((string) ($prev['instrument'] ?? ''))));
            if (!$same($list[$i])) continue;
            for ($j = $i + 1; $j < $n; $j++) {
                if (!$same($list[$j])) { $x = $list[$j]; array_splice($list, $j, 1); array_splice($list, $i, 0, [$x]); break; }
            }
        }
        foreach ($list as $p) $order[] = [(int) $p['id'], $sec];
    }
    $total = array_sum(array_map(fn($p) => max(1, (int) $p['duration_min']), $pieces));
    $interval = null;
    if ($total > 40 && count($order) >= 4) {
        // After the piece that passes half the music, so both halves are about equal.
        $run = 0; $byId = [];
        foreach ($pieces as $p) $byId[(int) $p['id']] = max(1, (int) $p['duration_min']);
        foreach ($order as $k => [$id]) { $run += $byId[$id] ?? 0; if ($run * 2 >= $total) { $interval = min($k + 1, count($order) - 1); break; } }
        $reasons[] = 'An interval after piece ' . $interval . ' splits ' . $total . ' minutes of music into two halves.';
    }
    if ($order) {
        $reasons[] = 'Shorter pieces first — usually the youngest players, who should not wait all evening.';
        if (count($order) >= 3) $reasons[] = 'The longest piece sits in the middle, not at the end.';
        $reasons[] = 'No two pieces in a row on the same instrument or by the same child, where the programme allows it.';
    }
    return ['order' => $order, 'interval_after' => $interval, 'reasons' => $reasons];
}

/* ── The date: closures, and classes the performers would be in ───────────── */

/**
 * Plain warnings about a recital's date, for the office (never shown publicly):
 * a holiday or break on the day, a date already past while still taking pieces,
 * and performers who have a class at the same time (they would miss it, or the
 * recital). Each warning names the fact; none blocks anything.
 * @return array<int,array{kind:string,text:string}>
 */
function mam_recital_date_checks(array $r, ?int $totalMin = null): array {
    $out = [];
    $start = !empty($r['starts_at']) ? mam_session_ts((string) $r['starts_at']) : null;
    if ($start === null) {
        if (in_array((string) $r['status'], ['open', 'programmed'], true)) $out[] = ['kind' => 'no_date', 'text' => 'No date is set — families cannot plan for it.'];
        return $out;
    }
    $day = mam_session_today($start);
    if (function_exists('mam_sched_closure_on') && ($c = mam_sched_closure_on($day))) {
        $out[] = ['kind' => 'closure', 'text' => 'The academy calendar has "' . $c['label'] . '" on ' . date('j M', $start) . '.'];
    }
    if (in_array((string) $r['status'], ['draft', 'open'], true) && $start < time()) {
        $out[] = ['kind' => 'past', 'text' => 'The date has passed and the programme is not published.'];
    }
    if (!empty($r['submissions_close_at']) && (string) $r['submissions_close_at'] > (string) $r['starts_at']) {
        $out[] = ['kind' => 'close_after', 'text' => 'Pieces close after the recital begins.'];
    }
    if (!empty($r['id'])) {
        $len = max(30, (int) ($totalMin ?? 60)) + MAM_RECITAL_CLASH_MARGIN_MIN;
        $from = mam_session_wall($start - MAM_RECITAL_CLASH_MARGIN_MIN * 60);
        $to = mam_session_wall($start + $len * 60);
        $endExpr = mam_db_driver() === 'mysql' ? 'DATE_ADD(cs.scheduled_at, INTERVAL cs.duration_min MINUTE)' : "datetime(cs.scheduled_at, '+' || cs.duration_min || ' minutes')";
        try {
            $rows = mam_db_all(
                "SELECT DISTINCT u.name, cs.title, cs.scheduled_at FROM recital_items ri
                   JOIN users u ON u.id = ri.student_id
                   JOIN course_enrollments ce ON ce.student_id = ri.student_id AND ce.status = 'active'
                   JOIN class_sessions cs ON cs.cohort_id = ce.cohort_id AND cs.status = 'scheduled'
                  WHERE ri.recital_id = ? AND ri.status IN ('proposed','accepted')
                    AND cs.scheduled_at < ? AND $endExpr > ?
                  ORDER BY cs.scheduled_at LIMIT 20", [(int) $r['id'], $to, $from]);
            if ($rows) {
                $names = array_values(array_unique(array_map(fn($x) => (string) $x['name'], $rows)));
                $out[] = ['kind' => 'class_clash', 'text' => count($names) . ' performer' . (count($names) === 1 ? ' has' : 's have')
                    . ' a class at the same time (' . implode(', ', array_slice($names, 0, 4)) . (count($names) > 4 ? '…' : '') . ').'];
            }
        } catch (\Throwable $e) { /* a check that cannot run says nothing rather than something wrong */ }
    }
    // The day: supervising adults, music rights, the hall (recital-day.php).
    if (function_exists('mam_recital_day_checks')) {
        try { $out = array_merge($out, mam_recital_day_checks($r)); } catch (\Throwable $e) {}
    }
    return $out;
}

/* ── Reminders: two days out, with each family's own slot ─────────────────── */

/**
 * Remind every performer and their guardians of a published recital starting in
 * the next MAM_RECITAL_REMIND_HOURS, once per recital (events dedupe, like the
 * session reminders). The line each family reads is THEIR slot, from the same
 * running order the programme prints. Gated by the `recital_reminder`
 * automation; never throws. Returns the number of people told.
 */
function mam_recital_reminder_sweep(?int $now = null): int {
    if (!function_exists('mam_automation_on') || !mam_automation_on('recital_reminder')) return 0;
    $now ??= time();
    $told = 0;
    try {
        $rs = mam_db_all("SELECT * FROM recitals WHERE status = 'programmed' AND starts_at IS NOT NULL AND starts_at > ? AND starts_at <= ?
                             AND NOT EXISTS (SELECT 1 FROM events e WHERE e.type = 'recital.reminded' AND e.entity_id = recitals.id)",
            [mam_session_wall($now), mam_session_wall($now + MAM_RECITAL_REMIND_HOURS * 3600)]);
    } catch (\Throwable $e) { return 0; }
    foreach ($rs as $r) {
        try {
            $prog = mam_recital_programme_full((int) $r['id']);
            $start = mam_session_ts((string) $r['starts_at']);
            $doors = !empty($r['doors_open_at']) ? mam_session_ts((string) $r['doors_open_at']) : null;
            $arrive = mam_session_clock(($doors ?? $start) - 15 * 60, 'H:i');
            $seen = [];
            foreach ($prog['items'] as $row) {
                if (empty($row['id']) || empty($row['student_id'])) continue;
                $sid = (int) $row['student_id'];
                $first = trim(explode(' ', (string) $row['student_name'])[0]);
                $when = mam_session_clock($start, 'l j F');
                $slot = $row['at'] ? ' at about ' . $row['at'] : '';
                $body = '"' . $row['title'] . '"' . $slot . ' on ' . $when . (!empty($r['venue']) ? ', ' . $r['venue'] : '')
                    . '. Performers arrive by ' . $arrive . '.';
                if (!isset($seen['s' . $sid])) {
                    $seen['s' . $sid] = true;
                    $told += mam_notify($sid, 'recital.reminder', 'You perform in ' . $r['title'] . ' soon', $body, '/recital/' . $r['slug']) > 0 ? 1 : 0;
                }
                if (function_exists('mam_parent_guardians_of')) {
                    foreach (mam_parent_guardians_of($sid) as $g) {
                        if (isset($seen['g' . $g['id'] . ':' . $sid])) continue;
                        $seen['g' . $g['id'] . ':' . $sid] = true;
                        $told += mam_notify((int) $g['id'], 'recital.reminder', $first . ' performs in ' . $r['title'] . ' soon', $body, '/recital/' . $r['slug']) > 0 ? 1 : 0;
                    }
                }
            }
            if (function_exists('mam_event')) mam_event('recital.reminded', 'recital', (int) $r['id'], ['told' => $told]);
        } catch (\Throwable $e) {
            if (function_exists('mam_log')) mam_log('warn', 'recital_reminder_failed', ['recital' => (int) $r['id'], 'error' => $e->getMessage()]);
        }
    }
    if ($rs && function_exists('mam_automation_touch')) mam_automation_touch('recital_reminder');
    return $told;
}

/* ── Celebration ──────────────────────────────────────────────────────────── */

/**
 * After the night: every child who played gets the "Performed in a recital"
 * badge (once, ever — achievements.php is idempotent), which also puts the
 * moment in the family's wins. Courage, not quality: it is awarded for
 * standing up, never for how it went.
 */
function mam_recital_celebrate(int $recitalId): int {
    if (!function_exists('mam_ach_award') || !function_exists('mam_ach_defs')) return 0;
    $title = mam_ach_defs()['first_recital'][0] ?? 'Performed in a recital';
    $n = 0;
    foreach (mam_db_all("SELECT DISTINCT student_id FROM recital_items WHERE recital_id = ? AND status = 'performed'", [$recitalId]) as $r) {
        if (mam_ach_award((int) $r['student_id'], 'first_recital', $title)) $n++;
    }
    return $n;
}
