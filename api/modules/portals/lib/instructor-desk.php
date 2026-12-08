<?php
/**
 * The teacher's desk — the five things the 2026-12 prototype's teacher frame
 * carries beyond the teaching screens: Search, Messages, Availability,
 * Training and Ask (owner, 2026-12-08: "Build Search, Messages, Availability,
 * Training and Ask too").
 *
 * Each one reads an existing authority rather than starting a second one:
 *
 *   Availability  instructor_availability (v65) — the table the slot finder
 *                 and mam_lms2_instructor_available() already treat as a HARD
 *                 limit once it has a row. The grid writes it; nothing else
 *                 about scheduling changes. Time off is new (v128) and is a
 *                 REQUEST: the office decides, and nothing moves a class.
 *   Training      "Your checks" is vetting.php's record, read, never edited
 *                 here. Courses (v128) are what the office offers; Book is a
 *                 request the office confirms.
 *   Messages      the guardian threads (guardian-comms.php). A student is never
 *                 a participant — that rule is the threads', and the reason the
 *                 prototype's teacher-to-student conversations are not built.
 *   Ask           rules over the teacher's OWN records, worked out on the
 *                 server when asked — the prototype's own "Answers come from
 *                 your records". Not a model: nothing leaves the academy, and
 *                 an answer can always say where it came from.
 *   Search        the client's ⌘K palette over pages, actions, and the classes
 *                 and students this teacher teaches (mam_desk_search_index()).
 */
declare(strict_types=1);

/** The grid's hours: a cell `h` is h:00–(h+1):00, Lagos wall clock. */
const MAM_DESK_HOURS = [9, 10, 11, 12, 13, 14, 15, 16, 17, 18];
/** Monday first, as the prototype draws it; the values are PHP's `date('w')`. */
const MAM_DESK_DAYS = ['Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6, 'Sun' => 0];
const MAM_DESK_TIME_OFF_DAYS_AHEAD = 365;
const MAM_DESK_REASON_MAX = 500;

/* ─────────────────────────────────────────────────────────────────────────
   Availability
   ───────────────────────────────────────────────────────────────────────── */

/** "HH:MM[:SS]" → minutes after midnight. */
function mam_desk_min(string $t): int {
    [$h, $m] = array_map('intval', array_pad(explode(':', $t), 2, '0'));
    return $h * 60 + $m;
}
function mam_desk_hhmm(int $min): string { return sprintf('%02d:%02d', intdiv($min, 60), $min % 60); }

/** A write whose row count is the answer (compare-and-set). */
function mam_desk_exec(string $sql, array $args): int {
    $st = mam_db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}

/** The rows in force today (active, and not dated out of effect). */
function mam_desk_availability_rows(int $me): array {
    $today = mam_session_today();
    return array_values(array_filter(
        mam_db_all('SELECT * FROM instructor_availability WHERE instructor_id = ? AND active = 1 ORDER BY day_of_week, start_time', [$me]),
        static fn ($r) => !(($r['effective_from'] ?? '') !== '' && $r['effective_from'] !== null && $today < (string) $r['effective_from'])
                       && !(($r['effective_to'] ?? '') !== '' && $r['effective_to'] !== null && $today > (string) $r['effective_to'])));
}

/**
 * The grid: which hours are ticked, which are the teacher's own classes this
 * coming week, and any window on file outside the grid's hours (kept as it is
 * on save, and said so, rather than silently dropped).
 */
function mam_desk_availability(int $me): array {
    $gridFrom = MAM_DESK_HOURS[0] * 60; $gridTo = (MAM_DESK_HOURS[count(MAM_DESK_HOURS) - 1] + 1) * 60;
    $on = []; $outside = [];
    foreach (mam_desk_availability_rows($me) as $r) {
        $dow = (int) $r['day_of_week']; $a = mam_desk_min((string) $r['start_time']); $b = mam_desk_min((string) $r['end_time']);
        foreach (MAM_DESK_HOURS as $h) if ($a <= $h * 60 && $b >= ($h + 1) * 60) $on[$dow . '|' . $h] = true;
        if ($a < $gridFrom || $b > $gridTo) $outside[] = ['day' => array_search($dow, MAM_DESK_DAYS, true) ?: (string) $dow,
            'from' => mam_desk_hhmm($a), 'to' => mam_desk_hhmm($b)];
    }

    /* The teacher's classes over the next seven days, by the hours they cover.
       A class cell is not a tick: it is drawn "your class" and cannot be
       unticked here (the prototype's `teach` cell), because changing a class's
       time is the office's. */
    [$tsq, $tsa] = mam_teaching_session_sql('cs', $me);
    $today = mam_session_today();
    $until = (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');
    $teach = [];
    foreach (mam_db_all("SELECT cs.scheduled_at, cs.duration_min, co.title FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
                          WHERE $tsq AND cs.status = 'scheduled' AND cs.scheduled_at >= ? AND cs.scheduled_at < ?",
                         array_merge($tsa, [$today . ' 00:00:00', $until . ' 00:00:00'])) as $s) {
        $w = mam_desk_wall((string) $s['scheduled_at']); if (!$w) continue;
        $dow = (int) $w->format('w'); $start = (int) $w->format('G') * 60 + (int) $w->format('i');
        $end = $start + max(15, (int) ($s['duration_min'] ?: 60));
        foreach (MAM_DESK_HOURS as $h) if ($start < ($h + 1) * 60 && $end > $h * 60) $teach[$dow . '|' . $h] = (string) $s['title'];
    }
    $days = [];
    foreach (MAM_DESK_DAYS as $label => $dow) $days[] = ['label' => $label, 'dow' => $dow];
    return ['days' => $days, 'hours' => MAM_DESK_HOURS, 'on' => array_keys($on), 'teach' => $teach,
            'outside' => $outside, 'configured' => (bool) mam_desk_availability_rows($me)];
}

/**
 * Save the grid. `$cells` is a list of "dow|hour". Consecutive hours on a day
 * become one window. The rows in force are ENDED (active = 0), never deleted;
 * any part of an old window outside the grid's hours is carried into a new row,
 * so a 07:00 start somebody set elsewhere survives a save from a 09:00 grid.
 *
 * ⚠️ An EMPTY grid means "no availability on file", which the slot finder reads
 * as UNCONSTRAINED — free at any time. The result says so; the screen repeats it.
 */
function mam_desk_availability_save(int $me, array $cells): array {
    $hours = array_flip(MAM_DESK_HOURS); $dows = array_flip(array_values(MAM_DESK_DAYS));
    $byDay = [];
    foreach ($cells as $c) {
        if (!is_string($c) || !preg_match('/^([0-6])\|(\d{1,2})$/', $c, $m)) throw new InvalidArgumentException('bad_cell');
        $d = (int) $m[1]; $h = (int) $m[2];
        if (!isset($dows[$d], $hours[$h])) throw new InvalidArgumentException('bad_cell');
        $byDay[$d][$h] = true;
    }
    $gridFrom = MAM_DESK_HOURS[0] * 60; $gridTo = (MAM_DESK_HOURS[count(MAM_DESK_HOURS) - 1] + 1) * 60;
    $windows = [];
    foreach (mam_desk_availability_rows($me) as $r) {
        $a = mam_desk_min((string) $r['start_time']); $b = mam_desk_min((string) $r['end_time']); $d = (int) $r['day_of_week'];
        if ($a < $gridFrom) $windows[] = [$d, $a, min($b, $gridFrom)];
        if ($b > $gridTo)   $windows[] = [$d, max($a, $gridTo), $b];
    }
    foreach ($byDay as $d => $hs) {
        $hs = array_keys($hs); sort($hs);
        $start = null; $prev = null;
        foreach ($hs as $h) {
            if ($start === null) { $start = $prev = $h; continue; }
            if ($h === $prev + 1) { $prev = $h; continue; }
            $windows[] = [$d, $start * 60, ($prev + 1) * 60]; $start = $prev = $h;
        }
        if ($start !== null) $windows[] = [$d, $start * 60, ($prev + 1) * 60];
    }

    $pdo = mam_db(); $pdo->beginTransaction();
    try {
        mam_desk_exec('UPDATE instructor_availability SET active = 0 WHERE instructor_id = ? AND active = 1', [$me]);
        foreach ($windows as [$d, $a, $b]) {
            if ($b <= $a) continue;
            mam_db_insert('instructor_availability', ['instructor_id' => $me, 'day_of_week' => $d,
                'start_time' => mam_desk_hhmm($a) . ':00', 'end_time' => mam_desk_hhmm($b) . ':00', 'active' => 1]);
        }
        $pdo->commit();
    } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
    mam_audit('availability_save', 'user', $me, ['cells' => count($cells), 'windows' => count($windows)]);
    return ['saved' => true, 'cells' => count($cells), 'unconstrained' => !$windows,
            'message' => $windows ? 'Saved. The office uses this to place new classes and find cover.'
                                  : 'Saved with nothing ticked. The office will treat you as free at any time until you tick some hours.'];
}

/* ─────────────────────────────────────────────────────────────────────────
   Time off
   ───────────────────────────────────────────────────────────────────────── */

/** The classes this teacher teaches on a Lagos date. */
function mam_desk_classes_on(int $me, string $date): array {
    [$tsq, $tsa] = mam_teaching_session_sql('cs', $me);
    return mam_db_all("SELECT cs.id, cs.scheduled_at, co.title FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
                        WHERE $tsq AND cs.status = 'scheduled' AND cs.scheduled_at >= ? AND cs.scheduled_at <= ?
                        ORDER BY cs.scheduled_at", array_merge($tsa, [$date . ' 00:00:00', $date . ' 23:59:59']));
}

function mam_desk_affect_words(array $classes): string {
    $n = count($classes);
    return $n === 0 ? 'No classes that day' : ($n === 1 ? '1 class needs cover' : $n . ' classes need cover');
}

/** Ask for a day off. A request: the office decides, and nothing moves a class. */
function mam_desk_time_off_request(int $me, string $date, string $reason): array {
    $date = trim($date); $reason = trim($reason);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('bad_date');
    $today = mam_session_today();
    if ($date <= $today) throw new InvalidArgumentException('date_not_future');
    if ($date > (new DateTimeImmutable($today))->modify('+' . MAM_DESK_TIME_OFF_DAYS_AHEAD . ' days')->format('Y-m-d')) throw new InvalidArgumentException('date_too_far');
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('reason_required');
    if (mb_strlen($reason) > MAM_DESK_REASON_MAX) throw new InvalidArgumentException('reason_too_long');
    if (mam_db_row("SELECT id FROM instructor_time_off WHERE instructor_id = ? AND on_date = ? AND status IN ('pending','approved')", [$me, $date])) {
        throw new RuntimeException('already_asked');
    }
    $id = mam_db_insert('instructor_time_off', ['instructor_id' => $me, 'on_date' => $date, 'reason' => $reason,
        'status' => 'pending', 'created_at' => date('Y-m-d H:i:s')]);
    $classes = mam_desk_classes_on($me, $date);
    mam_audit('time_off_request', 'instructor_time_off', $id, ['date' => $date, 'classes' => count($classes)]);
    return ['id' => $id, 'classes' => array_map(static fn ($c) => (string) $c['title'], $classes), 'affect' => mam_desk_affect_words($classes)];
}

/** Withdraw a request that is still waiting. */
function mam_desk_time_off_withdraw(int $me, int $id): void {
    $n = mam_desk_exec("UPDATE instructor_time_off SET status = 'withdrawn' WHERE id = ? AND instructor_id = ? AND status = 'pending'", [$id, $me]);
    if ($n < 1) throw new RuntimeException('not_pending');
    mam_audit('time_off_withdraw', 'instructor_time_off', $id, []);
}

function mam_desk_time_off_row(array $r, ?int $me = null): array {
    $classes = mam_desk_classes_on($me ?? (int) $r['instructor_id'], (string) $r['on_date']);
    return ['id' => (int) $r['id'], 'date' => (string) $r['on_date'], 'reason' => (string) $r['reason'],
            'status' => (string) $r['status'], 'office_note' => $r['office_note'] !== null ? (string) $r['office_note'] : null,
            'affect' => mam_desk_affect_words($classes), 'classes' => array_map(static fn ($c) => (string) $c['title'], $classes)];
}

/** This teacher's requests from a month ago onward, soonest first. */
function mam_desk_time_off_list(int $me): array {
    $from = (new DateTimeImmutable(mam_session_today()))->modify('-30 days')->format('Y-m-d');
    return array_map(static fn ($r) => mam_desk_time_off_row($r, $me),
        mam_db_all("SELECT * FROM instructor_time_off WHERE instructor_id = ? AND on_date >= ? AND status <> 'withdrawn'
                     ORDER BY on_date, id", [$me, $from]));
}

/** The office's queue: every request still waiting, soonest first. */
function mam_desk_time_off_queue(): array {
    $rows = mam_db_all("SELECT t.*, u.name AS instructor_name FROM instructor_time_off t JOIN users u ON u.id = t.instructor_id
                         WHERE t.status = 'pending' ORDER BY t.on_date, t.id");
    return array_map(static fn ($r) => mam_desk_time_off_row($r) + ['instructor_id' => (int) $r['instructor_id'],
        'instructor_name' => (string) $r['instructor_name']], $rows);
}

/**
 * The office decides. Compare-and-set on `pending`, so a request withdrawn while
 * the office was reading it is not then approved. Approving does NOT book cover
 * or move a class — the office does that on the timetable, and the notice says so.
 */
function mam_desk_time_off_decide(int $id, string $decision, ?int $by, string $note = ''): void {
    if (!in_array($decision, ['approved', 'declined'], true)) throw new InvalidArgumentException('bad_decision');
    $note = trim($note);
    if ($decision === 'declined' && mb_strlen($note) < 3) throw new InvalidArgumentException('reason_required');
    $r = mam_db_row('SELECT * FROM instructor_time_off WHERE id = ?', [$id]);
    if (!$r) throw new RuntimeException('not_found');
    $n = mam_desk_exec("UPDATE instructor_time_off SET status = ?, office_note = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status = 'pending'",
        [$decision, $note !== '' ? mb_substr($note, 0, MAM_DESK_REASON_MAX) : null, $by && $by > 0 ? $by : null, date('Y-m-d H:i:s'), $id]);
    if ($n < 1) throw new RuntimeException('not_pending');
    mam_audit('time_off_' . $decision, 'instructor_time_off', $id, ['instructor' => (int) $r['instructor_id'], 'date' => $r['on_date']]);
    if (function_exists('mam_notify')) {
        try {
            $day = (new DateTimeImmutable((string) $r['on_date']))->format('D j M');
            mam_notify((int) $r['instructor_id'], 'time_off.' . $decision,
                $decision === 'approved' ? 'Time off approved · ' . $day : 'Time off not approved · ' . $day,
                $decision === 'approved' ? 'The office will arrange cover for any class that day.' : $note,
                '/portal/instructor/#availability');
        } catch (\Throwable $e) { mam_log('error', 'time_off_notify_failed', ['id' => $id, 'err' => $e->getMessage()]); }
    }
}

/* ─────────────────────────────────────────────────────────────────────────
   Training
   ───────────────────────────────────────────────────────────────────────── */

/**
 * "Your checks" (vetting.php, read only) and the courses on offer with this
 * teacher's booking. A required check with no record is listed as missing —
 * a list of only what is on file reads as complete when it is not.
 */
function mam_desk_training(int $me): array {
    $rows = mam_iportal_try(fn () => mam_vetting_for($me), []);
    $byType = [];
    foreach ($rows as $r) $byType[(string) $r['clearance_type']] = $r;
    $checks = [];
    foreach ($rows as $r) {
        $exp = $r['expires_on'] ?? null;
        $checks[] = ['type' => (string) $r['clearance_type'], 'label' => (string) $r['label'], 'state' => (string) $r['state'],
            'note' => $exp ? (($r['state'] === 'expired' ? 'Expired ' : 'Valid until ') . (new DateTimeImmutable((string) $exp))->format('j M Y'))
                           : 'On file'];
    }
    foreach (MAM_VETTING_REQUIRED as $t) {
        if (isset($byType[$t])) continue;
        $alt = false;
        foreach (MAM_VETTING_ALTERNATIVES[$t] ?? [] as $a) if (isset($byType[$a])) $alt = true;
        if ($alt) continue;
        $checks[] = ['type' => $t, 'label' => (string) (MAM_VETTING_TYPES[$t]['label'] ?? $t), 'state' => 'missing',
                     'note' => 'Not on file yet. The office records it when you bring it in.'];
    }
    $gate = mam_iportal_try(fn () => mam_vetting_may_teach_minors($me), ['ok' => null]);

    $courses = mam_db_all("SELECT c.*, b.status AS booking FROM training_courses c
                            LEFT JOIN training_bookings b ON b.course_id = c.id AND b.instructor_id = ?
                           WHERE c.active = 1 ORDER BY CASE WHEN c.next_on IS NULL THEN 1 ELSE 0 END, c.next_on, c.title", [$me]);
    return ['checks' => $checks, 'cleared' => $gate['ok'] ?? null,
            'courses' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'title' => (string) $c['title'],
                'detail' => $c['detail'] !== null ? (string) $c['detail'] : '',
                'next_on' => $c['next_on'] !== null ? (string) $c['next_on'] : null,
                'booking' => $c['booking'] !== null && $c['booking'] !== 'cancelled' ? (string) $c['booking'] : null], $courses)];
}

/** Ask for a place. The office confirms it (booked), or marks it done. */
function mam_desk_training_book(int $me, int $courseId): void {
    $c = mam_db_row('SELECT id, title, active FROM training_courses WHERE id = ?', [$courseId]);
    if (!$c || (int) $c['active'] !== 1) throw new RuntimeException('course_not_found');
    $b = mam_db_row('SELECT id, status FROM training_bookings WHERE course_id = ? AND instructor_id = ?', [$courseId, $me]);
    if ($b && $b['status'] !== 'cancelled') throw new RuntimeException('already_booked');
    if ($b) mam_db_update('training_bookings', ['status' => 'requested', 'decided_by' => null, 'decided_at' => null], ['id' => (int) $b['id']]);
    else mam_db_insert('training_bookings', ['course_id' => $courseId, 'instructor_id' => $me, 'status' => 'requested', 'created_at' => date('Y-m-d H:i:s')]);
    mam_audit('training_request', 'training_course', $courseId, ['instructor' => $me]);
}

/** Take back a request the office has not confirmed. */
function mam_desk_training_cancel(int $me, int $courseId): void {
    $n = mam_desk_exec("UPDATE training_bookings SET status = 'cancelled' WHERE course_id = ? AND instructor_id = ? AND status = 'requested'", [$courseId, $me]);
    if ($n < 1) throw new RuntimeException('not_requested');
    mam_audit('training_cancel', 'training_course', $courseId, ['instructor' => $me]);
}

/** The office adds a course (or edits one: pass `id`). */
function mam_desk_course_save(array $in, ?int $by): int {
    $title = trim((string) ($in['title'] ?? ''));
    if ($title === '' || mb_strlen($title) > 200) throw new InvalidArgumentException('title_required');
    $detail = trim((string) ($in['detail'] ?? ''));
    $next = trim((string) ($in['next_on'] ?? ''));
    if ($next !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $next)) throw new InvalidArgumentException('bad_date');
    $row = ['title' => $title, 'detail' => $detail !== '' ? mb_substr($detail, 0, 300) : null, 'next_on' => $next !== '' ? $next : null];
    $id = (int) ($in['id'] ?? 0);
    if ($id > 0) { mam_db_update('training_courses', $row, ['id' => $id]); mam_audit('training_course_edit', 'training_course', $id, $row); return $id; }
    $id = mam_db_insert('training_courses', $row + ['active' => 1, 'created_by' => $by && $by > 0 ? $by : null, 'created_at' => date('Y-m-d H:i:s')]);
    mam_audit('training_course_add', 'training_course', $id, $row);
    return $id;
}

/** Take a course off the list. Bookings stay, so a record of who did it survives. */
function mam_desk_course_retire(int $id): void {
    mam_db_update('training_courses', ['active' => 0], ['id' => $id]);
    mam_audit('training_course_retire', 'training_course', $id, []);
}

/** The office sets a booking: booked (a place confirmed), done, or cancelled. */
function mam_desk_booking_set(int $bookingId, string $status, ?int $by): void {
    if (!in_array($status, ['booked', 'done', 'cancelled'], true)) throw new InvalidArgumentException('bad_status');
    $b = mam_db_row('SELECT b.*, c.title FROM training_bookings b JOIN training_courses c ON c.id = b.course_id WHERE b.id = ?', [$bookingId]);
    if (!$b) throw new RuntimeException('not_found');
    mam_db_update('training_bookings', ['status' => $status, 'decided_by' => $by && $by > 0 ? $by : null, 'decided_at' => date('Y-m-d H:i:s')], ['id' => $bookingId]);
    mam_audit('training_booking_' . $status, 'training_booking', $bookingId, ['instructor' => (int) $b['instructor_id']]);
    if ($status === 'booked' && function_exists('mam_notify')) {
        try { mam_notify((int) $b['instructor_id'], 'training.booked', 'Place confirmed · ' . $b['title'], 'The office has booked your place.', '/portal/instructor/#training'); }
        catch (\Throwable $e) { mam_log('error', 'training_notify_failed', ['id' => $bookingId, 'err' => $e->getMessage()]); }
    }
}

/** The office's view: courses with their requests, and the open requests on their own. */
function mam_desk_training_office(): array {
    $courses = mam_db_all('SELECT * FROM training_courses ORDER BY active DESC, CASE WHEN next_on IS NULL THEN 1 ELSE 0 END, next_on, title');
    $bookings = mam_db_all("SELECT b.id, b.course_id, b.status, b.created_at, u.name AS instructor_name, c.title
                              FROM training_bookings b JOIN users u ON u.id = b.instructor_id JOIN training_courses c ON c.id = b.course_id
                             WHERE b.status IN ('requested','booked') ORDER BY b.status DESC, b.created_at");
    return ['courses' => $courses, 'bookings' => $bookings];
}

/* ─────────────────────────────────────────────────────────────────────────
   Messages (guardian threads)
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The teacher's conversations with families, plus who they may start one with:
 * each student they teach who has a guardian on file. A student is never a
 * participant (guardian-comms.php), so there is no "message a student" here.
 */
function mam_desk_threads(int $me): array {
    $threads = mam_thread_inbox($me, 100);
    $can = [];
    // The light list (no mastery reads): who this teacher teaches.
    foreach (mam_desk_search_index($me)['students'] as $s) {
        $sid = (int) $s['id'];
        $g = function_exists('mam_parent_guardians_of') ? mam_parent_guardians_of($sid) : [];
        if (!$g) continue;
        $can[] = ['student_id' => $sid, 'student_name' => (string) $s['name'],
                  'guardians' => array_values(array_map(static fn ($x) => (string) $x['name'], $g))];
    }
    return ['threads' => $threads, 'unread' => count(array_filter($threads, static fn ($t) => $t['unread'])),
            'can_open' => $can, 'kinds' => MAM_THREAD_KINDS,
            'notice' => 'Families read what you write here. The office can read every conversation. Students are not messaged here.'];
}

/** One conversation, marked read for this teacher. */
function mam_desk_thread(int $me, int $threadId): array {
    $t = mam_thread_get($threadId, $me);
    if (!$t) throw new RuntimeException('thread_not_found');
    mam_thread_mark_read($threadId, $me);
    return $t;
}

/**
 * Reply, or open a conversation with a taught student's family. A
 * `safeguarding` message is not a conversation: it goes to the safeguarding
 * officer as a concern, exactly as the family portal's does.
 */
function mam_desk_thread_post(int $me, array $in): array {
    $body = trim((string) ($in['body'] ?? ''));
    if ($body === '') throw new InvalidArgumentException('body_required');
    $tid = (int) ($in['thread_id'] ?? 0);
    if ($tid > 0) return ['thread_id' => $tid, 'message_id' => mam_thread_post($tid, $me, $body)];

    $sid = (int) ($in['student_id'] ?? 0);
    $subject = trim((string) ($in['subject'] ?? ''));
    $kind = (string) ($in['kind'] ?? 'general');
    if ($sid < 1 || $subject === '') throw new InvalidArgumentException('subject_required');
    if (!mam_iportal_is_admin() && !mam_teaches_student($me, $sid)) throw new RuntimeException('forbidden');
    if ($kind === 'safeguarding') {
        $cid = mam_sg_raise($me, ['category' => 'wellbeing', 'about_id' => $sid, 'ref_type' => 'user', 'ref_id' => $sid,
            'body' => $subject . "\n\n" . $body]);
        return ['concern_id' => $cid, 'message' => MAM_SG_RECEIVED];
    }
    if (function_exists('mam_parent_guardians_of') && !mam_parent_guardians_of($sid)) throw new RuntimeException('no_guardian');
    $tid = mam_thread_open($sid, $subject, $kind, $me);
    return ['thread_id' => $tid, 'message_id' => mam_thread_post($tid, $me, $body)];
}

/* ─────────────────────────────────────────────────────────────────────────
   Search index
   ───────────────────────────────────────────────────────────────────────── */

/** What the ⌘K palette searches beyond pages and actions: this teacher's classes and students. */
function mam_desk_search_index(int $me): array {
    $classes = array_map(static fn ($c) => ['id' => $c['id'], 'title' => $c['title'], 'course' => $c['course_name']], mam_iportal_my_classes($me));
    [$tq, $targs] = mam_teaching_enrolment_sql('ce', $me);
    $students = mam_db_all("SELECT u.id, u.name, MIN(co.title) AS cohort_title
                              FROM users u JOIN course_enrollments ce ON ce.student_id = u.id
                              LEFT JOIN cohorts co ON co.id = ce.cohort_id
                             WHERE $tq AND ce.status IN ('active','completed')
                             GROUP BY u.id, u.name ORDER BY u.name LIMIT 500", $targs);
    return ['classes' => $classes,
            'students' => array_map(static fn ($s) => ['id' => (int) $s['id'], 'name' => (string) $s['name'],
                'class' => $s['cohort_title'] !== null ? (string) $s['cohort_title'] : ''], $students)];
}

/* ─────────────────────────────────────────────────────────────────────────
   Ask
   ───────────────────────────────────────────────────────────────────────── */

/** The suggestions the panel shows, in the order it shows them. */
const MAM_DESK_ASK_SUGGEST = [
    'What needs me today?',
    'Which registers haven’t I taken?',
    'Who has missed classes?',
    'What’s on this week?',
    'Am I cleared to teach?',
];

/** A session's Lagos wall-clock time as a date object in Lagos (session-time.php), or null. */
function mam_desk_wall(string $wall): ?DateTimeImmutable {
    $ts = mam_session_ts($wall);
    return $ts === null ? null : (new DateTimeImmutable('@' . $ts))->setTimezone(mam_session_tz());
}

function mam_desk_day(string $wall): string {
    $w = mam_desk_wall($wall);
    return $w ? $w->format('D j M · H:i') : $wall;
}

/**
 * Answer a question from the teacher's own records. Rules, tried in order; the
 * first that matches answers. Each answer names where it came from (`src`) and
 * the screen that holds it (`go`), so a teacher can check it.
 */
function mam_desk_ask(int $me, string $q): array {
    $q = trim($q);
    if ($q === '') throw new InvalidArgumentException('question_required');
    $q = mb_substr($q, 0, 300);
    $rules = [
        // "What do I teach today?" asks for the day's classes, not the to-do list.
        ['/(teach|class|lesson|session)\w*\b.*\btoday|\btoday\b.*(teach|class|lesson|session)/i', fn () => mam_desk_ask_teach_today($me)],
        ['/need(s)? me|today|urgent|first|to do/i', fn () => mam_desk_ask_today($me)],
        ['/register|not taken|attendance (is )?missing/i', fn () => mam_desk_ask_registers($me)],
        ['/missed|absen|away|follow/i', fn () => mam_desk_ask_missed($me)],
        ['/mark|hand.?in|submission|teach.?back/i', fn () => mam_desk_ask_marking($me)],
        ['/time off|holiday|leave|day off/i', fn () => mam_desk_ask_time_off($me)],
        ['/clear|vett|police|check|training|course/i', fn () => mam_desk_ask_cleared($me)],
        ['/taught|hours|pay|earn|month/i', fn () => mam_desk_ask_taught($me)],
        ['/week|next|timetable|schedule|class|when/i', fn () => mam_desk_ask_week($me)],
    ];
    foreach ($rules as [$re, $fn]) if (preg_match($re, $q)) return ['q' => $q] + $fn();

    // No rule: look the words up among this teacher's classes and students.
    $idx = mam_desk_search_index($me);
    $words = array_values(array_filter(preg_split('/\s+/', mb_strtolower($q)), static fn ($w) => mb_strlen($w) > 2));
    $hits = [];
    if ($words) {
        foreach ($idx['students'] as $s) {
            $hay = mb_strtolower($s['name'] . ' ' . $s['class']);
            if (array_filter($words, static fn ($w) => str_contains($hay, $w))) $hits[] = 'Student · ' . $s['name'] . ($s['class'] ? ' · ' . $s['class'] : '');
        }
        foreach ($idx['classes'] as $c) {
            $hay = mb_strtolower($c['title'] . ' ' . ($c['course'] ?? ''));
            if (array_filter($words, static fn ($w) => str_contains($hay, $w))) $hits[] = 'Class · ' . $c['title'];
        }
    }
    $hits = array_slice($hits, 0, 6);
    return ['q' => $q, 't' => $hits ? "I found:\n" . implode("\n", $hits)
                                     : 'I couldn’t answer that from your records. Try “what needs me today?” or a student’s name.',
            'src' => $hits ? 'Your classes and students' : '', 'go' => $hits ? 'students' : null];
}

function mam_desk_ask_today(int $me): array {
    $acts = mam_iportal_try(fn () => mam_iportal_actions($me), []);
    $lines = array_map(static fn ($a) => (string) $a['label'] . (isset($a['days']) && $a['days'] ? ' · oldest ' . $a['days'] . 'd' : ''), $acts);
    $soon = mam_iportal_try(fn () => mam_iportal_home($me)['next'] ?? null, null);
    if ($soon) array_unshift($lines, 'Next class: ' . ($soon['cohort_title'] ?? $soon['title'] ?? 'Class') . ' · ' . mam_desk_day((string) $soon['scheduled_at']));
    return ['t' => $lines ? implode("\n", $lines) : 'Nothing is waiting for you. No registers, marking or reports are owed.', 'src' => 'Today', 'go' => 'home'];
}

function mam_desk_ask_registers(int $me): array {
    [$sq, $sa] = mam_teaching_session_sql('cs', $me);
    $rows = mam_db_all("SELECT cs.id, cs.scheduled_at, co.title FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
                         WHERE $sq AND cs.status IN ('scheduled','held') AND cs.scheduled_at < ?
                           AND NOT EXISTS (SELECT 1 FROM session_attendance sa WHERE sa.session_id = cs.id)
                         ORDER BY cs.scheduled_at DESC LIMIT 8", array_merge($sa, [mam_session_now()]));
    return ['t' => $rows ? implode("\n", array_map(static fn ($r) => $r['title'] . ' · ' . mam_desk_day((string) $r['scheduled_at']), $rows))
                         : 'Every register is taken.', 'src' => 'Registers', 'go' => 'register'];
}

function mam_desk_ask_missed(int $me): array {
    /* Two or more absences in a row at the student's latest marked sessions in
       a class this teacher teaches — the prototype's "Follow up" list. */
    [$sq, $sa] = mam_teaching_session_sql('cs', $me);
    $rows = mam_db_all("SELECT sa.student_id, u.name, co.title, sa.status, cs.scheduled_at
                          FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id
                          JOIN cohorts co ON co.id = cs.cohort_id JOIN users u ON u.id = sa.student_id
                         WHERE $sq AND cs.scheduled_at < ?
                         ORDER BY sa.student_id, co.id, cs.scheduled_at DESC", array_merge($sa, [mam_session_now()]));
    $run = []; $done = [];
    foreach ($rows as $r) {
        $k = $r['student_id'] . '|' . $r['title'];
        if (isset($done[$k])) continue;
        if ($r['status'] === 'absent') { $run[$k] = ['name' => $r['name'], 'cls' => $r['title'], 'n' => ($run[$k]['n'] ?? 0) + 1]; continue; }
        $done[$k] = true;
    }
    $list = array_filter($run, static fn ($x) => $x['n'] >= 2);
    return ['t' => $list ? implode("\n", array_map(static fn ($x) => $x['name'] . ' · ' . $x['n'] . ' in a row · ' . $x['cls'], $list))
                         : 'Nobody has missed two classes in a row.', 'src' => 'Registers', 'go' => 'students'];
}

function mam_desk_ask_marking(int $me): array {
    $q = mam_iportal_try(fn () => mam_iportal_marking($me)['queue'], []);
    $lines = array_map(static fn ($r) => ($r['student_name'] ?? 'A student') . ' · ' . ($r['title'] ?? 'Hand-in'), array_slice($q, 0, 8));
    return ['t' => $lines ? count($q) . " waiting:\n" . implode("\n", $lines) : 'Nothing is waiting to be marked.', 'src' => 'Marking', 'go' => 'marking'];
}

function mam_desk_ask_time_off(int $me): array {
    $l = mam_desk_time_off_list($me);
    $word = ['pending' => 'waiting for the office', 'approved' => 'approved', 'declined' => 'not approved'];
    return ['t' => $l ? implode("\n", array_map(static fn ($r) => (new DateTimeImmutable($r['date']))->format('D j M') . ' · ' . ($word[$r['status']] ?? $r['status']) . ' · ' . $r['affect'], $l))
                      : 'You have no time off booked or asked for.', 'src' => 'Availability', 'go' => 'availability'];
}

function mam_desk_ask_cleared(int $me): array {
    $t = mam_desk_training($me);
    $gaps = array_filter($t['checks'], static fn ($c) => in_array($c['state'], ['missing', 'expired', 'expiring'], true));
    $head = $t['cleared'] === true ? 'Yes. Every check the academy needs is on file.' : ($t['cleared'] === false ? 'Not yet.' : 'The office has not set up the checks yet.');
    return ['t' => $head . ($gaps ? "\n" . implode("\n", array_map(static fn ($c) => $c['label'] . ' · ' . $c['note'], $gaps)) : ''),
            'src' => 'Training · your checks', 'go' => 'training'];
}

function mam_desk_ask_taught(int $me): array {
    $t = mam_iportal_try(fn () => mam_iportal_taught($me), null);
    if (!$t) return ['t' => 'I couldn’t read this month’s classes just now.', 'src' => '', 'go' => null];
    $h = intdiv((int) $t['minutes'], 60); $m = (int) $t['minutes'] % 60;
    return ['t' => $t['count'] . ' class' . ($t['count'] === 1 ? '' : 'es') . ' taught this month · ' . $h . 'h' . ($m ? ' ' . $m . 'm' : '')
                   . "\nThe office records pay against these; this is not a pay figure.", 'src' => 'Earnings · taught this month', 'go' => 'earnings'];
}

function mam_desk_ask_teach_today(int $me): array {
    [$sq, $sa] = mam_teaching_session_sql('cs', $me);
    $today = mam_session_today();
    $rows = mam_db_all("SELECT cs.scheduled_at, cs.room, cs.status, co.title FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
                         WHERE $sq AND cs.status IN ('scheduled','held') AND cs.scheduled_at >= ? AND cs.scheduled_at <= ?
                         ORDER BY cs.scheduled_at", array_merge($sa, [$today . ' 00:00:00', $today . ' 23:59:59']));
    return ['t' => $rows ? implode("\n", array_map(static fn ($r) => $r['title'] . ' · ' . (mam_desk_wall((string) $r['scheduled_at'])?->format('H:i') ?? '')
                                . ($r['room'] ? ' · ' . $r['room'] : '') . ($r['status'] === 'held' ? ' · held' : ''), $rows))
                         : 'No classes today.', 'src' => 'Your timetable', 'go' => 'classes'];
}

function mam_desk_ask_week(int $me): array {
    [$sq, $sa] = mam_teaching_session_sql('cs', $me);
    $today = mam_session_today();
    $rows = mam_db_all("SELECT cs.scheduled_at, cs.room, co.title FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
                         WHERE $sq AND cs.status = 'scheduled' AND cs.scheduled_at >= ? AND cs.scheduled_at < ?
                         ORDER BY cs.scheduled_at LIMIT 12",
                       array_merge($sa, [mam_session_now(), (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d') . ' 00:00:00']));
    return ['t' => $rows ? implode("\n", array_map(static fn ($r) => $r['title'] . ' · ' . mam_desk_day((string) $r['scheduled_at']) . ($r['room'] ? ' · ' . $r['room'] : ''), $rows))
                         : 'No classes in the next seven days.', 'src' => 'Your timetable', 'go' => 'classes'];
}
