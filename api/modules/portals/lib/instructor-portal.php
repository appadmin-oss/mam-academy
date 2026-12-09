<?php
/**
 * The instructor portal v2 — one read provider per screen.
 *
 * Built from the design's instructor mobile frame
 * (`docs/design/2026-08-portal-redesign/portals-mobile.dc.html`,
 * `data-phone="instructorv2"`): Home · Register · Marking · Students · More,
 * with Teach-backs, Termly report and Earnings behind More.
 *
 * ── WHY A PROVIDER LAYER AND NOT MORE ROUTES ──────────────────────────────
 * Everything these screens need already exists somewhere — `preclass.php` has
 * the teach-back queue, `wallet.php` the earnings statement, `vetting.php` the
 * clearance, `reports.php` the termly report, `marking.php` the grade sheet.
 * What did not exist is a single answer to "what does this instructor need to
 * do today", and assembling that in the browser would mean six round trips on
 * a phone on Nigerian mobile data. One provider per screen, one request per
 * screen.
 *
 * ── THE REFUSALS THIS FILE KEEPS ──────────────────────────────────────────
 * Three of the design's refusals are enforced here rather than in the markup,
 * because a refusal a template can forget is not a refusal:
 *
 *  1. **No risk score on the Students screen.** The design is explicit: "There
 *     is no risk score here — a label a child could be given is not a
 *     substitute for you ringing a guardian." So `mam_iportal_students()`
 *     returns a BAND and, where something needs a person, a plain sentence
 *     naming what happened. There is no numeric risk field to render, and a
 *     test asserts there never is one.
 *  2. **A lateness is recorded and charged to nobody.** The earnings screen
 *     shows "Noted for appraisal · no deduction". `late_charge_instructor_enabled`
 *     is off by default and Labour Act s.5(1) is why (gotcha #11); this screen
 *     states the amount as zero rather than omitting the row, because an
 *     instructor who sees nothing cannot tell whether it was recorded.
 *  3. **Teach-back is formative.** The queue carries the sentence with it.
 */
declare(strict_types=1);

/** The five destinations in the bottom bar, in order. */
const MAM_IPORTAL_TABS = ['home', 'register', 'marking', 'students', 'more'];

/** Every screen the portal can route to, bar included. */
const MAM_IPORTAL_SCREENS = ['home', 'register', 'marking', 'teachbacks', 'report', 'students', 'earnings', 'more',
    // Rebuilt from the retired classic dashboard (2026-11-30) — see the section at the foot of this file.
    'classes', 'cohort', 'session', 'assignments', 'handins', 'gradebook', 'grades', 'analytics', 'notices', 'account', 'record', 'recitals',
    // The teacher's desk (2026-12-08, instructor-desk.php).
    'messages', 'availability', 'training', 'search', 'plans', 'plan'];

/**
 * Which destination each rebuilt screen sits inside: one of the bar's five
 * (`more` is the sheet). Nothing lives outside them — the "Everything else"
 * escape hatch to the classic dashboard is gone.
 */
const MAM_IPORTAL_HOME_OF = [
    'classes' => 'more', 'cohort' => 'more', 'session' => 'more',
    'assignments' => 'marking', 'handins' => 'marking',
    'gradebook' => 'more', 'grades' => 'more', 'analytics' => 'more',
    'notices' => 'more', 'account' => 'more', 'record' => 'students', 'recitals' => 'more',
    'messages' => 'more', 'availability' => 'more', 'training' => 'more', 'search' => 'more',
];

/** Pieces the teacher's own students have offered for a recital, to say whether each is ready (recital-hall.php). */
function mam_iportal_recitals(int $me): array {
    $rows = function_exists('mam_recital_for_teacher') ? mam_recital_for_teacher($me) : [];
    return ['pieces' => $rows, 'waiting' => count(array_filter($rows, fn($r) => !empty($r['waiting']))),
            'rule' => 'Your answer goes to the office, who decide. "Not yet" goes to the student too, in your words — say what to work on.'];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Home — what needs doing, soonest first
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The next session this instructor teaches, and the rest of today.
 *
 * "Starts in 8 minutes" is the design's headline, so the payload carries the
 * MINUTES rather than a formatted string — a client that formats it can say
 * "in 8 minutes" or "started 3 minutes ago" without re-deriving anything, and
 * a negative value is a session already running rather than an error.
 */
function mam_iportal_home(int $instructorId): array {
    /* ⚠️ The window opens BEHIND now, not at it. A session that began ten
       minutes ago is the one an instructor most wants on their Home screen —
       it is the register they are about to take. Filtering on
       `scheduled_at >= now` dropped exactly that class and showed the next
       one instead, which is the wrong answer at the only moment the screen
       is being looked at. Two hours back covers a long lesson over-running. */
    // Compared with scheduled_at, which is Lagos wall-clock (session-time.php).
    $now = mam_session_wall(time() - 2 * 3600);
    $dayEnd = mam_session_today() . ' 23:59:59';

    // Their sessions today: every session of a class they lead or assist, and the one a cover is for (teaching.php).
    [$tsess, $tsargs] = mam_teaching_session_sql('cs', $instructorId);
    $sessions = mam_db_all(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, cs.room, cs.mode, cs.status,
                co.id AS cohort_id, co.title AS cohort_title, c.name AS course_name,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                  WHERE ce.cohort_id = co.id AND ce.status IN ('active','completed')) AS roster
           FROM class_sessions cs
           JOIN cohorts co ON co.id = cs.cohort_id
           LEFT JOIN courses c ON c.id = co.course_id
          WHERE $tsess
            AND cs.scheduled_at >= ? AND cs.scheduled_at <= ?
            AND cs.status IN ('scheduled','held')
          ORDER BY cs.scheduled_at", array_merge($tsargs, [$now, $dayEnd]));

    $next = $sessions ? $sessions[0] : null;
    if ($next) {
        $next['starts_in_min'] = (int) round(((mam_session_ts((string) $next['scheduled_at']) ?? false) - time()) / 60);
        $next['register_taken'] = (int) (mam_db_row(
            'SELECT COUNT(*) c FROM session_attendance WHERE session_id = ?', [(int) $next['id']])['c'] ?? 0) > 0;
    }

    /* The header's two lines. They are on the HOME payload rather than a
       whoami call of their own because the portal already makes exactly one
       request per screen, and a second round trip to print a name is the
       round trip this design is built to avoid. */
    $me = mam_db_row('SELECT id, name, avatar_url FROM users WHERE id = ?', [$instructorId]);
    $term = mam_iportal_try(fn() => mam_calendar_current_term(), null);
    $actions = mam_iportal_actions($instructorId);
    foreach ($actions as &$a) $a['est_min'] = mam_iportal_est_min($a);
    unset($a);
    $soon = $next ? null : mam_iportal_try(fn() => mam_iportal_soon($instructorId), null);
    if ($next) {
        $next['substitute_id'] = mam_db_row('SELECT substitute_id FROM class_sessions WHERE id = ?', [(int) $next['id']])['substitute_id'] ?? null;
    }
    // "Week 12 · Showcase run-through": the curriculum's week, read, never guessed.
    $topicOf = static function (?array $x): ?string {
        $ls = !empty($x['id']) ? mam_iportal_try(static fn () => mam_lp_session((int) $x['id']), null) : null;
        if (!$ls) return null;
        $w = mam_lp_week($ls);
        return ($w ? 'Week ' . $w . ' · ' : '') . mam_lp_topic($ls);
    };
    if ($next) $next['topic'] = $topicOf($next);
    if (is_array($soon)) $soon['topic'] = $topicOf($soon);

    return [
        'me'         => [
            'id'         => $instructorId,
            'name'       => (string) ($me['name'] ?? 'Instructor'),
            'avatar_url' => $me['avatar_url'] ?? null,
        ],
        /* Whichever the calendar gave — an authored term or the computed
           window. `mam_calendar_current_term()` tags which, and an install with
           an empty calendar still gets a printable label. */
        'term_label' => is_array($term) ? (string) ($term['term']['label'] ?? $term['label'] ?? '') : '',
        'next'       => $next,
        'actions'    => $actions,
        // Class-first Today (2026-12): the hero is today's next class, else the next one after today.
        'soon'       => $next ? null : $soon,
        'readiness'  => ($next ?? $soon) ? mam_iportal_readiness($instructorId, $next ?? $soon) : [],
        'week'       => mam_iportal_try(fn() => mam_iportal_week($instructorId), []),
        // The rail's "My classes" (2026-12 prototype): one row per class they teach now.
        'classes'    => $classes = mam_iportal_try(fn() => mam_iportal_my_classes($instructorId), []),
        // The rail's subtitle ("Piano and theory · teacher") and its Messages count.
        'subjects'   => mam_iportal_subjects($classes),
        'unread_messages' => (int) mam_iportal_try(static fn () => count(array_filter(
            mam_thread_inbox($instructorId, 200), static fn ($t) => $t['unread'])), 0),
        'hour'       => (int) (new DateTimeImmutable('@' . time()))->setTimezone(mam_session_tz())->format('G'),
        'today'      => mam_session_today(),
    ];
}

/**
 * Whether assignment `a` is this instructor's to mark — the ONE predicate the
 * action queue and the marking queue share, so the two counts cannot disagree.
 *
 * An assignment is theirs when they wrote it, when it was set to a cohort they
 * teach, or when it belongs to a group set to such a cohort. Cohort model
 * only: the legacy `classes` join is gone (mam_legacy_carry() copied every
 * class's assignments onto its cohort), and it was why an assignment set to a
 * COHORT never reached anybody's marking queue.
 */
function mam_iportal_assignment_mine_sql(string $a = 'a', int $instructorId = 0): string {
    // The cohorts they teach come from teaching.php; the params function binds them.
    $n = count(mam_instructor_cohort_ids($instructorId));
    $in = $n ? implode(',', array_fill(0, $n, '?')) : 'NULL';
    return "({$a}.author_id = ?
          OR {$a}.cohort_id IN ($in)
          OR EXISTS (SELECT 1 FROM assignment_groups mag WHERE mag.id = {$a}.group_id AND mag.cohort_id IN ($in)))";
}

/** @return int[] the bound parameters for mam_iportal_assignment_mine_sql(). */
function mam_iportal_assignment_mine_params(int $instructorId): array {
    $ids = mam_instructor_cohort_ids($instructorId);
    return array_merge([$instructorId], $ids, $ids);
}

/**
 * May $instructorId mark this submission (open its sheet, save the mark, pin a
 * note on the recording, ask for another go)? They teach the student
 * (teaching.php), or the work is on their marking queue by the predicate above.
 *
 * ONE answer for the sheet and every write that follows it. The sheet already
 * opened on this rule while the save (`instructor/feedback`) still asked "did
 * you write the assignment", so a cohort's second teacher could open a
 * performance from their own queue and then be refused the mark.
 */
function mam_iportal_may_mark(int $instructorId, int $submissionId): bool {
    if ($instructorId <= 0 || $submissionId <= 0) return false;
    $studentId = (int) (mam_db_row('SELECT student_id FROM submissions WHERE id = ?', [$submissionId])['student_id'] ?? 0);
    if ($studentId > 0 && mam_teaches_student($instructorId, $studentId)) return true;   // teaching.php
    return (bool) mam_db_row(
        "SELECT 1 AS ok FROM submissions s JOIN assignments a ON a.id = s.assignment_id
          WHERE s.id = ? AND " . mam_iportal_assignment_mine_sql('a', $instructorId),
        array_merge([$submissionId], mam_iportal_assignment_mine_params($instructorId)));
}

/**
 * The "Action required" queue — things a person must decide, oldest first.
 *
 * ⚠️ Every row carries `overdue_days` measured from when the WORK arrived, not
 * from now-minus-a-window. The design prints "4d late" and "Oldest submitted
 * 12 Aug", and an instructor deciding what to do first needs to know which
 * child has been waiting longest, not how many items there are.
 */
function mam_iportal_actions(int $instructorId): array {
    $out = [];

    $unmarked = mam_db_all(
        "SELECT s.id, s.submitted_at, u.name AS student_name, a.title
           FROM submissions s
           JOIN assignments a ON a.id = s.assignment_id
           JOIN users u ON u.id = s.student_id
          WHERE " . mam_iportal_assignment_mine_sql('a', $instructorId) . " AND s.status = 'submitted'
            AND NOT EXISTS (SELECT 1 FROM submission_reviews sr WHERE sr.submission_id = s.id)
          ORDER BY s.submitted_at
          LIMIT 50", mam_iportal_assignment_mine_params($instructorId));
    if ($unmarked) {
        $out[] = [
            'kind'    => 'marking',
            'count'   => count($unmarked),
            'label'   => count($unmarked) . ' performance' . (count($unmarked) === 1 ? '' : 's') . ' to mark',
            'oldest'  => (string) $unmarked[0]['submitted_at'],
            'days'    => mam_iportal_days_since((string) $unmarked[0]['submitted_at']),
            'screen'  => 'marking',
        ];
    }

    $tb = mam_iportal_try(fn() => mam_preclass_instructor_queue($instructorId, 'submitted'), []);
    if ($tb) {
        $oldest = null;
        foreach ($tb as $t) {
            $at = (string) ($t['submitted_at'] ?? $t['created_at'] ?? '');
            if ($at !== '' && ($oldest === null || $at < $oldest)) $oldest = $at;
        }
        $out[] = [
            'kind'   => 'teachbacks',
            'count'  => count($tb),
            'label'  => count($tb) . ' teach-back' . (count($tb) === 1 ? '' : 's') . ' waiting',
            'oldest' => $oldest,
            'days'   => $oldest ? mam_iportal_days_since($oldest) : null,
            'screen' => 'teachbacks',
        ];
    }

    // Registers for sessions that have already started and have no marks at all.
    [$osq, $osa] = mam_teaching_session_sql('cs', $instructorId);
    $open = (int) (mam_db_row(
        "SELECT COUNT(*) c FROM class_sessions cs
           JOIN cohorts co ON co.id = cs.cohort_id
          WHERE $osq AND cs.status IN ('scheduled','held') AND cs.scheduled_at < ?
            AND NOT EXISTS (SELECT 1 FROM session_attendance sa WHERE sa.session_id = cs.id)",
        array_merge($osa, [mam_session_now()]))['c'] ?? 0);
    if ($open > 0) {
        $out[] = ['kind' => 'register', 'count' => $open,
                  'label' => $open . ' register' . ($open === 1 ? '' : 's') . ' not taken',
                  'oldest' => null, 'days' => null, 'screen' => 'register'];
    }

    /* Progress reports still to write for classes already held — the classic
       overview's "What needs you" carried these, and they carry a two-hour
       deadline that records an overdue entry, so the first an instructor heard
       of one was the notice saying they had missed it. Grouped by class (six
       rows reading "1 progress report to write" say no more than one does),
       each opening the OLDEST session that still owes them. */
    $wl = mam_iportal_try(fn() => mam_lms2_instructor_worklist($instructorId, 20), null);
    $byClass = [];
    foreach ((is_array($wl) ? ($wl['reports_due'] ?? []) : []) as $r) {
        $k = (string) ($r['cohort_title'] ?? '');
        $g = $byClass[$k] ?? ['missing' => 0, 'overdue' => false, 'oldest' => null, 'session' => null];
        $g['missing'] += (int) $r['missing'];
        $g['overdue'] = $g['overdue'] || !empty($r['overdue']);
        if ($g['oldest'] === null || (string) $r['scheduled_at'] < $g['oldest']) { $g['oldest'] = (string) $r['scheduled_at']; $g['session'] = (int) $r['session_id']; }
        $byClass[$k] = $g;
    }
    foreach ($byClass as $title => $g) {
        $out[] = ['kind' => 'progress', 'count' => $g['missing'],
                  'label' => $g['missing'] . ' progress report' . ($g['missing'] === 1 ? '' : 's') . ' to write',
                  'detail' => $title !== '' ? $title : null, 'overdue' => $g['overdue'],
                  'oldest' => $g['oldest'], 'days' => mam_iportal_days_since($g['oldest']),
                  'screen' => 'session', 'arg' => $g['session']];
    }

    /* Family messages waiting (the 2026-12 prototype's "3 messages to read").
       Family threads only — a student is never in one (guardian-comms.php). */
    $unread = mam_iportal_try(static fn () => array_values(array_filter(
        mam_thread_inbox($instructorId, 200), static fn ($t) => $t['unread'])), []);
    if ($unread) {
        $n = count($unread);
        $oldestAt = min(array_map(static fn ($t) => (string) ($t['last']['at'] ?? $t['at']), $unread));
        $out[] = ['kind' => 'messages', 'count' => $n,
                  'label' => $n . ' message' . ($n === 1 ? '' : 's') . ' to read', 'detail' => 'Families',
                  'oldest' => $oldestAt, 'days' => mam_iportal_days_since($oldestAt), 'screen' => 'messages'];
    }

    /* Lesson plans to write and lessons to log (lesson-plans.php), one per
       class: "Plan Piano 1 · Wed 9", "Log Theory Grade 3 · Wed 25". Raised only
       for classes on or after the day the academy started asking for plans. */
    foreach (mam_iportal_try(static fn () => mam_lp_tasks($instructorId), []) as $t) {
        $out[] = ['kind' => $t['kind'] === 'log' ? 'lesson_log' : 'lesson_plan', 'count' => 1, 'label' => $t['label'],
                  'detail' => $t['detail'], 'overdue' => $t['overdue'], 'est' => $t['est_min'],
                  'oldest' => null, 'days' => $t['kind'] === 'log' ? max(0, (int) floor((time() - $t['due']) / 86400)) : null,
                  'due' => $t['due'], 'screen' => 'plan', 'arg' => $t['session_id']];
    }

    /* The prototype's order: anything overdue first, then by when it is due.
       A job with no date of its own is due by its kind — a register now,
       messages tomorrow, marking in two days (marked work before the next
       class). A plan is due when its class starts; a log two days after. */
    $soonBy = ['register' => 0, 'progress' => 0, 'messages' => 86400, 'marking' => 2 * 86400, 'teachbacks' => 2 * 86400];
    foreach ($out as &$o) {
        if (!isset($o['due'])) $o['due'] = time() + ($soonBy[$o['kind']] ?? 86400);
        elseif ($o['kind'] === 'lesson_log') $o['due'] += 2 * 86400;
    }
    unset($o);
    usort($out, static fn ($a, $b) => [(int) empty($a['overdue']), $a['due']] <=> [(int) empty($b['overdue']), $b['due']]);

    // A temporary password is changed before anything else (the classic page sent them to Account).
    $temp = (int) (mam_db_row('SELECT must_change_password FROM users WHERE id = ?', [$instructorId])['must_change_password'] ?? 0) === 1;
    if ($temp) array_unshift($out, ['kind' => 'password', 'count' => 1, 'label' => 'Choose your own password',
        'detail' => 'You are signed in with a temporary one.', 'oldest' => null, 'days' => null, 'screen' => 'account']);
    return $out;
}

function mam_iportal_days_since(?string $ts): ?int {
    if (!$ts) return null;
    $t = strtotime($ts);
    return $t ? (int) floor((time() - $t) / 86400) : null;
}

/** Best-effort read: a screen must not 500 because one panel's lib threw. */
function mam_iportal_try(callable $fn, $fallback) {
    try { return $fn(); } catch (Throwable $e) {
        mam_log('warn', 'iportal_panel_failed', ['err' => $e->getMessage()]);
        return $fallback;
    }
}

/* ─────────────────────────────────────────────────────────────────────────────
   Register
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The roster for one session, with whatever mark each student already has.
 *
 * ⚠️ An absence carries `authorised`, which the design surfaces as a second
 * row of choices under Absent. That distinction is not decoration: an
 * authorised absence is a guardian having told the academy, and treating the
 * two the same is how a family who did everything right ends up in an
 * attendance report beside one that did not.
 */
function mam_iportal_register(int $instructorId, int $sessionId): array {
    $session = mam_db_row(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.status, cs.mode,
                co.id AS cohort_id, co.title AS cohort_title, co.instructor_id
           FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
          WHERE cs.id = ?", [$sessionId]);
    if (!$session) return [];
    // The class's teachers, or the cover booked for THIS session (teaching.php) —
    // the register a cover is brought in to take. It used to read the class's
    // compatibility column and refused both the cover and an assistant.
    if (!mam_iportal_is_admin() && !mam_teaches_session($instructorId, $sessionId)) return [];
    // A class with children: an uncleared teacher sees no roster under `enforce` (vetting.php),
    // and is told why rather than handed an empty register that reads as nobody enrolled.
    if (!mam_iportal_is_admin() && function_exists('mam_vetting_may_see_cohort')
        && !mam_vetting_may_see_cohort($instructorId, (int) $session['cohort_id'])) {
        return ['session' => $session, 'roster' => [], 'marked' => 0, 'total' => 0, 'refused' => true,
                'save_notice' => 'Your safeguarding clearance is not complete, so this class\'s register is closed to you. The office can see what is missing.'];
    }

    $rows = mam_db_all(
        "SELECT u.id AS student_id, u.name,
                sa.status, sa.minutes_late, sa.notes, sa.checked_in_at
           FROM course_enrollments ce
           JOIN users u ON u.id = ce.student_id
           LEFT JOIN session_attendance sa ON sa.session_id = ? AND sa.student_id = u.id
          WHERE ce.cohort_id = ? AND ce.status IN ('active','completed')
          ORDER BY u.name", [$sessionId, (int) $session['cohort_id']]);
    // Make-up guests from another group: on THIS register only, said so on the row.
    foreach (mam_lms_makeup_guests($sessionId) as $g) {
        $a = mam_db_row('SELECT status, minutes_late, notes, checked_in_at FROM session_attendance WHERE session_id = ? AND student_id = ?',
            [$sessionId, (int) $g['student_id']]) ?: ['status' => null, 'minutes_late' => null, 'notes' => null, 'checked_in_at' => null];
        $rows[] = ['student_id' => (int) $g['student_id'], 'name' => $g['student_name'], 'guest' => true] + $a;
    }

    $marked = 0;
    foreach ($rows as &$r) {
        $r['marked'] = $r['status'] !== null;
        if ($r['marked']) $marked++;
        // A student who checked themselves in is stated as such — the design
        // prints "Checked herself in, 3:58 PM", because a mark the instructor
        // did not make should not look like one they did.
        $r['self_checked'] = $r['checked_in_at'] !== null && $r['status'] === 'present';
    }
    unset($r);

    // Sign-out (safeguarding.php, v104). Asked of an in-person class only — an
    // online student goes home from their own kitchen — and only of a child who
    // was there. `collect` is null where there is nothing to ask.
    if (function_exists('mam_collections_for_session') && ($session['mode'] ?? 'onsite') !== 'online') {
        $done = mam_collections_for_session((int) $session['id']);
        $ids = array_map(static fn ($r) => (int) $r['student_id'], $rows);
        $lists = [];
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach (mam_db_all("SELECT student_id, COUNT(*) AS n FROM authorised_collectors WHERE student_id IN ($ph) GROUP BY student_id", $ids) as $l) $lists[(int) $l['student_id']] = (int) $l['n'];
        }
        foreach ($rows as &$r) {
            $here = in_array($r['status'], ['present', 'late'], true);
            $c = $done[(int) $r['student_id']] ?? null;
            $r['collect'] = ($here || $c) ? [
                'done'      => $c ? ['name' => (string) $c['collector_name'], 'verdict' => (string) $c['verdict'], 'at' => (string) $c['collected_at']] : null,
                'on_file'   => $lists[(int) $r['student_id']] ?? 0,
            ] : null;
        }
        unset($r);
    }

    return [
        'session' => $session,
        'roster'  => $rows,
        'marked'  => $marked,
        'total'   => count($rows),
        // Stated as data so the screen cannot forget it. Each mark is its own
        // write precisely so a dropped signal loses one mark, not a register.
        'save_notice' => "Each mark saves on its own, so a dropped signal can't lose the register.",
    ];
}

function mam_iportal_is_admin(): bool {
    $u = function_exists('mam_current_user') ? mam_current_user() : null;
    return $u !== null && function_exists('mam_user_has_role') && mam_user_has_role($u, 'admin');
}

/* ─────────────────────────────────────────────────────────────────────────────
   Students — bands and sentences, never a score
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The instructor's students, each with a mastery BAND and, where something
 * needs a person, a plain sentence saying what.
 *
 * ⚠️ NO RISK SCORE, and no field that could become one. The design: "There is
 * no risk score here — a label a child could be given is not a substitute for
 * you ringing a guardian." The sentence names an OBSERVATION ("missed 3 in a
 * row"), which is checkable and about behaviour, rather than a rating, which
 * is about the child. `test_instructor_portal.php` asserts no key here matches
 * /risk|score|rating|flag/.
 *
 * Cohort model only: the legacy class roster was carried into
 * course_enrollments by mam_legacy_carry() and is no longer read.
 */
function mam_iportal_students(int $instructorId): array {
    [$tq, $targs] = mam_teaching_enrolment_sql('ce', $instructorId);
    [$hq, $hargs] = mam_teaching_cohort_sql('cs.cohort_id', $instructorId);
    $rows = mam_db_all(
        "SELECT DISTINCT u.id, u.name, u.avatar_url
           FROM users u
           JOIN course_enrollments ce ON ce.student_id = u.id
          WHERE $tq
            AND ce.status IN ('active','completed')
          ORDER BY u.name", $targs);

    $out = [];
    foreach ($rows as $r) {
        $sid = (int) $r['id'];
        $band = null;
        $m = mam_iportal_try(fn() => mam_mastery_score($sid), null);
        if (is_array($m)) {
            $pub = mam_iportal_try(fn() => mam_mastery_publishable($m), $m);
            $band = $pub['band'] ?? null;
        }
        /* The design's caption line — "Level 2 · 92% attended". These are
           STANDING FACTS about the teaching, not a judgement about the child:
           the level they are working at and how much of it they have been
           present for. Neither is derived from the mastery score, and neither
           is ordered or coloured anywhere. */
        $ctx = mam_db_row(
            "SELECT l.name AS level_name
               FROM course_enrollments ce
               LEFT JOIN cohorts co ON co.id = ce.cohort_id
               LEFT JOIN levels l ON l.id = COALESCE(ce.level_id, co.level_id)
              WHERE ce.student_id = ? AND $tq
                AND ce.status IN ('active','completed')
              ORDER BY ce.id DESC LIMIT 1", array_merge([$sid], $targs));
        $att = mam_db_row(
            "SELECT COUNT(*) total,
                    SUM(CASE WHEN sa.status IN ('present','late','excused','left_early') THEN 1 ELSE 0 END) attended
               FROM session_attendance sa
               JOIN class_sessions cs ON cs.id = sa.session_id
               JOIN cohorts co ON co.id = cs.cohort_id
              WHERE sa.student_id = ? AND $hq", array_merge([$sid], $hargs));
        $bits = [];
        if (!empty($ctx['level_name'])) $bits[] = (string) $ctx['level_name'];
        if ((int) ($att['total'] ?? 0) > 0) {
            $bits[] = (int) round(((int) $att['attended'] / (int) $att['total']) * 100) . '% attended';
        }

        $out[] = [
            'id'         => $sid,
            'name'       => (string) $r['name'],
            'avatar_url' => $r['avatar_url'] ?: null,
            // A band or nothing. Never a number, never a rating.
            'band'       => $band,
            'band_label' => $band ? ($band[0] . '–' . $band[1]) : 'Not enough yet',
            'summary'    => implode(' · ', $bits),
            'attention'  => mam_iportal_attention($sid, $instructorId),
        ];
    }
    return $out;
}

/**
 * The plain sentence, or null.
 *
 * ⚠️ Returns WORDS describing something that happened, never a level or a
 * score. "Missed 3 in a row — worth a call to the guardian" is actionable and
 * checkable; "risk: high" is a label the child would carry. Only the most
 * recent, most concrete observation is returned — a list of concerns is a
 * profile, which is the thing being refused.
 */
function mam_iportal_attention(int $studentId, int $instructorId): ?string {
    [$hq, $hargs] = mam_teaching_cohort_sql('cs.cohort_id', $instructorId);
    $recent = mam_db_all(
        "SELECT sa.status FROM session_attendance sa
           JOIN class_sessions cs ON cs.id = sa.session_id
          WHERE sa.student_id = ? AND $hq
          ORDER BY cs.scheduled_at DESC LIMIT 3", array_merge([$studentId], $hargs));
    if (count($recent) === 3) {
        $absent = 0;
        foreach ($recent as $r) if (in_array((string) $r['status'], ['absent', 'unauthorised'], true)) $absent++;
        if ($absent === 3) return 'Missed the last three — worth a call to the guardian.';
    }
    return null;
}

/* ─────────────────────────────────────────────────────────────────────────────
   Earnings — a statement, and a lateness charged to nobody
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The read-only earnings statement, the clearance state, and the punctuality
 * record.
 *
 * ⚠️ A recorded lateness appears with an amount of ZERO and the words "no
 * deduction", rather than being omitted. Two reasons, and the second is the
 * one that matters: `late_charge_instructor_enabled` is off by default because
 * Labour Act s.5(1) bars deductions from wages for fines absent an authorised
 * labour officer's written consent (gotcha #11) — and an instructor who sees
 * nothing at all cannot tell whether the academy noticed, disagreed, or simply
 * has not looked. Stating it at zero is the honest version of not charging.
 */
function mam_iportal_earnings(int $instructorId): array {
    $cents = (int) mam_iportal_try(fn() => mam_wallet_balance($instructorId), 0);
    $ledger = mam_iportal_try(fn() => mam_wallet_history($instructorId, 50), []);
    foreach ($ledger as &$l) {
        $l['reason_label'] = mam_iportal_try(fn() => mam_wallet_reason_label((string) $l['reason']), (string) $l['reason']);
    }
    unset($l);

    $fines = mam_db_all(
        /* amount_usd_cents, NOT amount_kobo: the kobo column is the CHARGE
           currency and summing it into a dollar figure is the bug the USD
           column exists to prevent (the same rule BI money follows). */
        "SELECT id, amount_usd_cents, status, reason, created_at
           FROM instructor_fines WHERE instructor_id = ?
          ORDER BY created_at DESC LIMIT 20", [$instructorId]);
    $recorded = 0; $deducted = 0;
    foreach ($fines as $f) { $recorded++; $deducted += (int) ($f['amount_usd_cents'] ?? 0); }

    return [
        'balance_cents' => $cents,
        'ledger'        => $ledger,
        'punctuality'   => [
            'recorded'       => $recorded,
            'deducted_cents' => $deducted,
            // The sentence is DATA, so the screen cannot render the count
            // without the explanation beside it.
            'notice'         => $deducted === 0
                ? 'Noted for appraisal · no deduction'
                : 'Deductions are recorded against your statement.',
        ],
        'clearance'     => mam_iportal_try(fn() => mam_vetting_for($instructorId), []),
        'statement_notice' => 'A statement recorded by the academy. Read-only — no top-up or withdrawal here.',
        'taught'        => mam_iportal_try(fn() => mam_iportal_taught($instructorId), null),
    ];
}

/**
 * What this teacher taught this month, read from the timetable and the clock —
 * research (Teachworks): "teachers check, not enter". The office still records
 * pay (wallet.php); this is the record both sides check it against, so it
 * carries no money: a rate is the academy's decision, not a figure to invent.
 *
 * A session counts once it is HELD and in a class this teacher teaches (or the
 * one session they covered). Minutes are the clock's when they clocked in AND
 * out, else the timetabled length, and the row says which.
 */
function mam_iportal_taught(int $instructorId, ?string $month = null): array {
    $month = $month && preg_match('/^\d{4}-\d{2}$/', $month) ? $month : substr(mam_session_today(), 0, 7);
    $from = $month . '-01 00:00:00';
    $to   = (new DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m-d') . ' 00:00:00';
    [$where, $args] = mam_teaching_session_sql('cs', $instructorId);
    $rows = mam_db_all(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, co.title AS cohort_title,
                ic.clock_in_at, ic.clock_out_at
           FROM class_sessions cs
           JOIN cohorts co ON co.id = cs.cohort_id
      LEFT JOIN instructor_clockins ic ON ic.session_id = cs.id AND ic.instructor_id = ?
          WHERE cs.status = 'held' AND cs.scheduled_at >= ? AND cs.scheduled_at < ? AND $where
          ORDER BY cs.scheduled_at",
        array_merge([$instructorId, $from, $to], $args));
    $out = []; $mins = 0; $clocked = 0;
    foreach ($rows as $r) {
        $m = (int) ($r['duration_min'] ?: 60); $src = 'timetable';
        if ($r['clock_in_at'] && $r['clock_out_at']) {
            $d = (int) round((strtotime((string) $r['clock_out_at']) - strtotime((string) $r['clock_in_at'])) / 60);
            if ($d > 0) { $m = $d; $src = 'clock'; $clocked++; }
        }
        $mins += $m;
        $out[] = ['session_id' => (int) $r['id'], 'title' => (string) ($r['title'] ?: $r['cohort_title']),
                  'cohort_title' => (string) $r['cohort_title'], 'scheduled_at' => (string) $r['scheduled_at'],
                  'minutes' => $m, 'source' => $src];
    }
    return ['month' => $month, 'sessions' => $out, 'count' => count($out), 'minutes' => $mins, 'clocked' => $clocked,
            'notice' => 'Read from the timetable and your clock-ins. The office records pay against it; tell them if a class is missing.'];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Marking + teach-back queues
   ───────────────────────────────────────────────────────────────────────── */

/** Submissions awaiting a mark, oldest first — the Grade entry worklist. */
function mam_iportal_marking(int $instructorId): array {
    $rows = mam_db_all(
        "SELECT s.id, s.submitted_at, s.artifact_kind, u.name AS student_name, a.title
           FROM submissions s
           JOIN assignments a ON a.id = s.assignment_id
           JOIN users u ON u.id = s.student_id
          WHERE " . mam_iportal_assignment_mine_sql('a', $instructorId) . " AND s.status = 'submitted'
            AND NOT EXISTS (SELECT 1 FROM submission_reviews sr WHERE sr.submission_id = s.id)
          ORDER BY s.submitted_at
          LIMIT 50", mam_iportal_assignment_mine_params($instructorId));
    foreach ($rows as &$r) {
        $r['days'] = mam_iportal_days_since((string) $r['submitted_at']);
        $r['second_marker'] = mam_marking_needs_second_marker((int) $r['id']);
    }
    unset($r);
    return ['queue' => $rows, 'audio_only_notice' => MAM_MARKING_AUDIO_NOTICE,
        /* Written answers to lesson questions (api/modules/learning/lib/lessons.php): a person
           marks these, never the machine. Only this teacher's students. */
        'lessons' => mam_iportal_try(fn() => function_exists('mam_lesson_marking_queue') ? mam_lesson_marking_queue($instructorId, 50) : [], []),
        /* Exam sittings with written answers to mark or an appeal to answer
           (lesson-exams.php) — only students this teacher teaches. */
        'exams' => mam_iportal_try(fn() => function_exists('mam_exam_teacher_queue') ? mam_exam_teacher_queue($instructorId) : [], []),
        /* Unmarked work handed in to a class space (spaces.php) of a cohort this
           teacher teaches. Marked here with the space's own review action. */
        'spaces' => mam_iportal_try(fn() => mam_space_marking_queue_for_instructor($instructorId), [])];
}

/** The teach-back queue, carrying the sentence that keeps it formative. */
function mam_iportal_teachbacks(int $instructorId): array {
    return [
        'queue'  => mam_iportal_try(fn() => mam_preclass_instructor_queue($instructorId, 'submitted'), []),
        'notice' => 'Formative only. This does not enter the assessment band and never triggers a charge.',
        // The optional 1–5 areas and the lesson statuses the review can set (preclass.php, lms2.php).
        'dimensions'      => defined('MAM_TEACHBACK_DIMENSIONS') ? MAM_TEACHBACK_DIMENSIONS : [],
        'module_statuses' => defined('MAM_MODULE_STATUSES') ? MAM_MODULE_STATUSES : [],
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Termly report — the facts already known, and the two things only a person
   can write
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The Termly report screen.
 *
 * ⚠️ THIS READS; IT DOES NOT BUILD. `mam_report_build()` WRITES a
 * `termly_reports` row, and a GET that creates an academic record every time an
 * instructor opens a screen would fill the table with drafts nobody asked for
 * and burn the one-report-per-slot rule (`mam_report_slot_taken()`) on a glance.
 * So: an existing draft is returned if there is one, and otherwise the panel is
 * assembled from the same sources the builder would read. The row is created by
 * the POST, when a person has actually written something.
 *
 * The design's "Filled in for you" panel is the whole point of the screen — an
 * instructor writing 24 reports should be typing the two paragraphs only they
 * can write, not copying an attendance percentage off another screen.
 *
 * `progress` is "5 of 24 written", counted over the students this instructor
 * actually teaches, because that is the number the Home screen's queue prints.
 */
function mam_iportal_report(int $instructorId, int $studentId = 0): array {
    $students = mam_iportal_students($instructorId);
    $total = count($students);

    $ids = array_map(fn($s) => (int) $s['id'], $students);
    $written = 0;
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $written = (int) (mam_db_row(
            "SELECT COUNT(DISTINCT student_id) c FROM termly_reports
              WHERE student_id IN ($in) AND status <> 'withdrawn'", $ids)['c'] ?? 0);
    }

    $progress = ['written' => $written, 'total' => $total];

    // No student chosen → the screen is a picker, which is what an instructor
    // with 24 reports to write opens it as.
    if ($studentId <= 0) return ['progress' => $progress, 'students' => $students, 'student' => null];

    // Ownership: this must be one of MY students, checked against the same
    // dual-read list the Students screen is built from rather than a fresh
    // query that could disagree with it.
    if (!in_array($studentId, $ids, true) && !mam_iportal_is_admin()) return [];

    $stu = mam_db_row('SELECT id, name FROM users WHERE id = ?', [$studentId]);
    if (!$stu) return [];

    /* The cohort this instructor teaches them in — it names the course and the
       level the report is ABOUT, and a student taught by two instructors must
       get the cohort belonging to the caller, not whichever row sorts first. */
    // The caller's own class for this student (teaching.php), so a student taught
    // by two instructors gets the cohort belonging to the caller.
    [$rq, $rargs] = mam_teaching_cohort_sql('co.id', $instructorId);
    $cohort = mam_db_row(
        "SELECT co.id, co.title, co.term, c.name AS course_name, l.name AS level_name, l.trinity_grades
           FROM course_enrollments ce
           JOIN cohorts co ON co.id = ce.cohort_id
           LEFT JOIN courses c ON c.id = co.course_id
           LEFT JOIN levels  l ON l.id = co.level_id
          WHERE ce.student_id = ? AND $rq
            AND ce.status IN ('active','completed')
          ORDER BY co.id DESC LIMIT 1", array_merge([$studentId], $rargs));

    $draft = mam_db_row(
        "SELECT id, status, instructor_comment, band_low, band_high, term_label
           FROM termly_reports
          WHERE student_id = ? AND status <> 'withdrawn'
          ORDER BY id DESC LIMIT 1", [$studentId]);

    $m = mam_iportal_try(fn() => mam_mastery_score($studentId), null);
    $pub = is_array($m) ? mam_iportal_try(fn() => mam_mastery_publishable($m), $m) : null;
    $band = $pub['band'] ?? null;

    [$rq2, $rargs2] = mam_teaching_cohort_sql('cs.cohort_id', $instructorId);
    $att = mam_db_row(
        "SELECT COUNT(*) total,
                SUM(CASE WHEN sa.status IN ('present','late','excused','left_early') THEN 1 ELSE 0 END) attended,
                SUM(CASE WHEN sa.status = 'late' THEN 1 ELSE 0 END) lates
           FROM session_attendance sa
           JOIN class_sessions cs ON cs.id = sa.session_id
          WHERE sa.student_id = ? AND $rq2", array_merge([$studentId], $rargs2));
    $attTotal = (int) ($att['total'] ?? 0);
    $attPct = $attTotal > 0 ? (int) round(((int) $att['attended'] / $attTotal) * 100) : null;

    $rep = mam_iportal_try(fn() => mam_repertoire_list($studentId), []);
    $repTitles = [];
    foreach (array_slice(is_array($rep) ? $rep : [], 0, 3) as $r) {
        if (!empty($r['title'])) $repTitles[] = (string) $r['title'];
    }

    return [
        'progress' => $progress,
        'students' => $students,
        'student'  => [
            'id'   => $studentId,
            'name' => (string) $stu['name'],
            'term_label' => (string) ($draft['term_label'] ?? ($cohort['term'] ?? '')),
            /* The panel, in the design's own order. Every value is a FACT the
               system already holds; null reads as "not recorded yet" on the
               screen rather than as a zero. */
            'known' => [
                'instrument'    => $cohort['course_name'] ?? null,
                'working_level' => $cohort['level_name']
                    ? $cohort['level_name'] . ($cohort['trinity_grades'] ? ' (≈ ' . $cohort['trinity_grades'] . ')' : '')
                    : null,
                'attendance'    => $attPct === null ? null
                    : $attPct . '% · ' . (int) $att['attended'] . ' present, ' . (int) $att['lates'] . ' late',
                'repertoire'    => $repTitles ? implode(' · ', $repTitles) : null,
                /* The BAND and the coverage, never the score. `raw_score` is the
                   number the coverage floor exists to withhold; it is not in
                   this payload and must not be added to it. */
                'assessment'    => $band
                    ? 'Band ' . $band[0] . '–' . $band[1]
                      . (isset($pub['coverage_pct']) ? ' · ' . (int) round((float) $pub['coverage_pct']) . '% of the assessment covered' : '')
                    : 'Not enough evidence yet',
            ],
            'comment'   => $draft['instructor_comment'] ?? '',
            'report_id' => isset($draft['id']) ? (int) $draft['id'] : null,
            'status'    => $draft['status'] ?? null,
            'cohort_id' => isset($cohort['id']) ? (int) $cohort['id'] : null,
        ],
        /* Carried with the payload, not written into the template: the screen
           may not promise a family anything before the panel has ratified. */
        'notice' => 'The panel ratifies marks and releases the report to the student and their guardian together. Nothing reaches a family before then.',
        'prompts' => 'Name one thing they can now do that they could not in September, and one thing to work on next term. Avoid comparisons with other students.',
    ];
}

/* ═════════════════════════════════════════════════════════════════════════════
   The screens rebuilt from the RETIRED classic dashboard (2026-11-30)

   `portal/instructor/classic.html` served thirteen tabs the redesign had not
   rebuilt. Each capability now has a screen here, one read provider each, and
   every write stays on the route it always used. Inventory, deliberate drops
   and owner decisions:
   docs/design/2026-08-portal-redesign/BUILD-NOTES-instructor-classic-retirement.md

   Every access check asks teaching.php (gotcha #16): mam_teaches_class (the
   whole class — lead, assistant, date-window cover), mam_teaches_session (a
   cover reaches their session), mam_teaches_enrolment, mam_teaches_student.
   A provider that refuses returns [] and the route answers 403.

   Refusals kept HERE, so a screen cannot render what is refused:
     · Gradebook shows a teacher the marks THEY gave and the course OUTCOME —
       never the weighted total, the grade letter or any composite;
     · Analytics is formative only: it carries MAM_ANALYTICS_INSTRUCTOR_NOTICE,
       withholds the averages below MAM_ANALYTICS_MIN_ROSTER, is ordered by
       NAME (never a metric) and names no child "at risk";
     · a session cover is shown their session, never the class's timetable;
     · actions the server would refuse are not offered (`can`).
   ═════════════════════════════════════════════════════════════════════════ */

/** The teaching line and the classes, plus the sessions this teacher only COVERS. */
function mam_iportal_classes(int $me): array {
    $admin = mam_iportal_is_admin();
    $whole = [];
    foreach (mam_instructor_cohort_ids($me) as $cid) {
        if (mam_teaches_class($me, $cid)) $whole[$cid] = mam_teaching_role($me, $cid);
    }
    $cohorts = [];
    if ($whole) {
        $in = implode(',', array_fill(0, count($whole), '?'));
        $cohorts = mam_db_all(
            "SELECT co.id, co.title, co.status, co.mode, co.capacity, co.starts_on, co.ends_on,
                    c.name AS course_name, l.name AS level_name,
                    (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                      WHERE ce.cohort_id = co.id AND ce.status IN ('active','completed')) AS students,
                    (SELECT MIN(cs.scheduled_at) FROM class_sessions cs
                      WHERE cs.cohort_id = co.id AND cs.status = 'scheduled' AND cs.scheduled_at >= ?) AS next_at
               FROM cohorts co
               LEFT JOIN courses c ON c.id = co.course_id
               LEFT JOIN levels l  ON l.id = co.level_id
              WHERE co.id IN ($in)
              ORDER BY co.title, co.id",
            array_merge([mam_session_now()], array_keys($whole)));
        foreach ($cohorts as &$c) {
            $c['role'] = $whole[(int) $c['id']] ?? null;
            $c['to_mark'] = (int) (mam_db_row(
                "SELECT COUNT(*) c FROM submissions s JOIN assignments a ON a.id = s.assignment_id
                  WHERE a.cohort_id = ? AND s.status = 'submitted'
                    AND NOT EXISTS (SELECT 1 FROM submission_reviews sr WHERE sr.submission_id = s.id)", [(int) $c['id']])['c'] ?? 0);
            $c['next_title'] = $c['next_at'] ? (mam_db_row("SELECT title FROM class_sessions WHERE cohort_id = ? AND status = 'scheduled' AND scheduled_at = ? LIMIT 1",
                [(int) $c['id'], $c['next_at']])['title'] ?? null) : null;
            $c['mode_label'] = mam_iportal_mode_label((string) ($c['mode'] ?? ''));
        }
        unset($c);
    }

    /* The sessions they cover in a class they do not otherwise teach. Listed as
       SESSIONS: a cover reaches the session they were booked for, not the class. */
    [$tsq, $tsa] = mam_teaching_session_sql('cs', $me);
    $notWhole = $whole ? ' AND cs.cohort_id NOT IN (' . implode(',', array_fill(0, count($whole), '?')) . ')' : '';
    $covers = mam_db_all(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.status, cs.room, cs.mode, co.title AS cohort_title
           FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
          WHERE $tsq $notWhole AND cs.status IN ('scheduled','held') AND cs.scheduled_at >= ?
          ORDER BY cs.scheduled_at LIMIT 20",
        array_merge($tsa, array_keys($whole), [mam_session_today() . ' 00:00:00']));

    $students = 0;
    if ($whole) {
        $in = implode(',', array_fill(0, count($whole), '?'));
        $students = (int) (mam_db_row("SELECT COUNT(DISTINCT student_id) c FROM course_enrollments
            WHERE cohort_id IN ($in) AND status IN ('active','completed')", array_keys($whole))['c'] ?? 0);
    }
    return ['cohorts' => $cohorts, 'covers' => $covers, 'students' => $students, 'is_admin' => $admin];
}

/** "Online", "In person", "Online and in person" — the class's mode, which its sessions inherit. */
function mam_iportal_mode_label(string $mode): string {
    return ['online' => 'Online', 'hybrid' => 'Online and in person', 'onsite' => 'In person'][strtolower($mode)] ?? 'In person';
}

/**
 * Smart defaults for the scheduling forms (2026-12, decision fatigue): the
 * class's LATEST timed session — not cancelled — sets the time, length, room
 * and kind, and the next free occurrence of its weekday after today and after
 * anything already booked. Null with no history: the form then shows its plain
 * defaults and makes no claim. Times are Lagos wall clock, as stored.
 * `basis` is the sentence the form shows, so a default is never silent.
 */
function mam_iportal_schedule_defaults(array $sessions, string $today): ?array {
    $timed = array_values(array_filter($sessions, static fn($s) => !empty($s['scheduled_at']) && ($s['status'] ?? '') !== 'cancelled'));
    if (!$timed) return null;
    usort($timed, static fn($a, $b) => strcmp((string) $b['scheduled_at'], (string) $a['scheduled_at']) ?: ((int) $b['id'] <=> (int) $a['id']));
    $last = $timed[0];
    $at = new DateTimeImmutable(substr((string) $last['scheduled_at'], 0, 19));
    $dow = (int) $at->format('w');
    $from = max($today, substr((string) $last['scheduled_at'], 0, 10));
    $next = new DateTimeImmutable($from);
    do { $next = $next->modify('+1 day'); } while ((int) $next->format('w') !== $dow);
    return ['time' => $at->format('H:i'), 'minutes' => (int) ($last['duration_min'] ?: 60), 'room' => (string) ($last['room'] ?? ''),
            'kind' => (string) ($last['kind'] ?? 'class'), 'weekday' => $dow, 'date' => $next->format('Y-m-d'),
            'basis' => 'Filled in from the last session, ' . $at->format('D j M') . ' at ' . $at->format('H:i') . '. Change anything.'];
}

/**
 * One class: its timetable, what each session needs, and the forms to add one
 * session or a weekly series. Refused ([]) unless they teach the WHOLE class.
 *
 * The session forms send NO mode: a session takes its class's mode
 * (`mam_lms_session_mode()`), which the payload states in words so the screen
 * says "Online, like the class" rather than asking again.
 */
function mam_iportal_cohort(int $me, int $cohortId): array {
    $co = $cohortId > 0 ? mam_lms_cohort($cohortId) : null;
    if (!$co) return [];
    if (!mam_iportal_is_admin() && !mam_teaches_class($me, $cohortId)) return [];

    $sessions = mam_db_all(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, cs.kind, cs.room, cs.mode, cs.status,
                cs.substitute_id, su.name AS cover_name,
                (SELECT COUNT(*) FROM session_attendance sa WHERE sa.session_id = cs.id) AS marked
           FROM class_sessions cs LEFT JOIN users su ON su.id = cs.substitute_id
          WHERE cs.cohort_id = ?
          ORDER BY cs.scheduled_at IS NULL, cs.scheduled_at, cs.id", [$cohortId]);
    $now = mam_session_now();
    $upcoming = []; $past = [];
    foreach ($sessions as $s) {
        $s['marked'] = (int) $s['marked'];
        if ($s['status'] === 'scheduled' && ($s['scheduled_at'] === null || (string) $s['scheduled_at'] >= substr($now, 0, 10))) $upcoming[] = $s;
        else $past[] = $s;
    }
    $past = array_slice(array_reverse($past), 0, 12);

    $fill = mam_iportal_try(fn() => mam_lms_cohort_fill_count($cohortId), null);

    // The week-by-week syllabus for this course and level, and what they have proposed for it.
    $outline = mam_iportal_try(function () use ($co) {
        $course = (string) (mam_db_row('SELECT code FROM courses WHERE id = ?', [(int) $co['course_id']])['code'] ?? '');
        if ($course === '') return null;
        $level = $co['level_id'] !== null ? (mam_db_row('SELECT code FROM levels WHERE id = ?', [(int) $co['level_id']])['code'] ?? null) : null;
        $prog  = $co['program_id'] !== null ? (mam_db_row('SELECT code FROM programs WHERE id = ?', [(int) $co['program_id']])['code'] ?? null) : null;
        return mam_lms_course_outline($course, $level, $prog);
    }, null);
    $proposals = array_values(array_filter(mam_iportal_try(fn() => mam_lms_instructor_proposals($me, 50), []),
        static fn ($p) => (int) ($p['course_id'] ?? 0) === (int) $co['course_id']));

    $mode = strtolower((string) ($co['mode'] ?? ''));
    return [
        'cohort' => [
            'id' => $cohortId, 'title' => (string) $co['title'], 'course_name' => $co['course_name'] ?? null,
            'level_name' => $co['level_name'] ?? null, 'status' => $co['status'] ?? null,
            'starts_on' => $co['starts_on'] ?? null, 'ends_on' => $co['ends_on'] ?? null,
            'mode' => in_array($mode, MAM_LMS_SESSION_MODES, true) ? $mode : 'onsite',
            'mode_label' => mam_iportal_mode_label($mode),
        ],
        'fill'      => $fill ? ['enrolled' => (int) ($fill['enrolled'] ?? 0), 'capacity' => (int) ($fill['capacity'] ?? 0) >= 999 ? null : (int) $fill['capacity'],
                                'waiting' => (int) ($fill['waitlist_count'] ?? 0)] : null,
        'schedule_defaults' => mam_iportal_try(fn() => mam_iportal_schedule_defaults($sessions, mam_session_today()), null),
        'upcoming'  => $upcoming,
        'past'      => $past,
        'kinds'     => ['class' => 'Class', 'revision' => 'Revision', 'exam' => 'Exam', 'makeup' => 'Make-up'],
        'weeks'     => is_array($outline) ? array_values($outline['weeks'] ?? []) : [],
        'proposals' => $proposals,
        'mode_rule' => 'Sessions take the class\'s mode — ' . mam_iportal_mode_label($mode) . ' — and an online session gets its call link when it is made.',
        'series_rule' => 'Holidays and breaks on the academy calendar are skipped, and so is any time this class already meets. A clash with another class is made and listed so you can move it.',
        'proposal_rule' => 'Proposals are reviewed by the academy before they change the live syllabus.',
        // Students' chat and screen sharing in this class's online sessions; only a lead or an admin may change it.
        'page'      => mam_iportal_try(fn() => mam_iportal_cohort_page($me, $cohortId), null),
        'live'      => function_exists('mam_live_class_prefs') ? mam_iportal_try(fn() => mam_live_class_prefs($cohortId) + [
                           'can_change' => mam_iportal_is_admin() || in_array(mam_teaching_role($me, $cohortId), ['lead', 'assistant'], true)], null) : null,
    ];
}

/**
 * One session: what can be done with it, by THIS teacher. A cover booked for it
 * may take its register, show its QR, clock in and out, keep its lesson record
 * and write its progress reports; only the class's teachers move, cancel or
 * remind (`can.manage` — the same rule instructor/sessions enforces).
 */
function mam_iportal_session(int $me, int $sessionId): array {
    $s = $sessionId > 0 ? mam_lms_session($sessionId) : null;
    if (!$s) return [];
    $admin = mam_iportal_is_admin();
    if (!$admin && !mam_teaches_session($me, $sessionId)) return [];
    $manage = $admin || mam_teaches_class($me, (int) $s['cohort_id']);

    $roster = (int) (mam_db_row("SELECT COUNT(DISTINCT student_id) c FROM course_enrollments
        WHERE cohort_id = ? AND status IN ('active','completed')", [(int) $s['cohort_id']])['c'] ?? 0);
    $marked = (int) (mam_db_row('SELECT COUNT(*) c FROM session_attendance WHERE session_id = ?', [$sessionId])['c'] ?? 0);
    $clock = mam_db_row('SELECT clock_in_at, clock_out_at, status, minutes_late FROM instructor_clockins WHERE session_id = ? AND instructor_id = ?', [$sessionId, $me]);

    $reports = null;
    if ($s['status'] === 'held') {
        $students = mam_iportal_try(fn() => mam_progress_report_students_for_session($sessionId), []);
        $done = mam_iportal_try(fn() => mam_progress_reports_for_session($sessionId), []);
        $tpl = mam_iportal_try(fn() => mam_progress_report_template(), null);
        $reports = [
            'template'  => $tpl ? ['title' => (string) ($tpl['title'] ?? ''), 'questions' => array_values($tpl['questions'] ?? [])] : null,
            // Names only: a student's contact details are the office's (instructor/student).
            'students'  => array_map(static function ($st) use ($done) {
                $r = $done[(int) $st['id']] ?? null;
                return ['id' => (int) $st['id'], 'name' => (string) $st['name'],
                        'answers' => $r['answers'] ?? null, 'narrative' => $r['narrative'] ?? null,
                        'sent' => $r ? (bool) ($r['email_sent'] ?? false) : false, 'written' => $r !== null];
            }, $students),
            'rule' => 'Write one for each student within two hours of the class. It goes to the student and their guardians.',
        ];
        $reports['written'] = count(array_filter($reports['students'], static fn ($x) => $x['written']));
    }

    $mode = strtolower((string) ($s['mode'] ?? 'onsite'));
    return [
        'session' => [
            'id' => $sessionId, 'title' => $s['title'] ?? null, 'cohort_id' => (int) $s['cohort_id'],
            'cohort_title' => (string) ($s['cohort_title'] ?? ''), 'scheduled_at' => $s['scheduled_at'] ?? null,
            'duration_min' => (int) ($s['duration_min'] ?? 60), 'room' => $s['room'] ?? null, 'kind' => $s['kind'] ?? 'class',
            'status' => (string) $s['status'], 'mode' => $mode, 'mode_label' => mam_iportal_mode_label($mode),
            'meeting_link' => mam_sportal_safe_link($s['meeting_link'] ?? null),
            'topics' => $s['topics'] ?? '', 'lesson_notes' => $s['lesson_notes'] ?? '', 'private_notes' => $s['private_notes'] ?? '', 'practice_set' => $s['practice_set'] ?? '', 'learning_outcomes' => $s['learning_outcomes'] ?? '',
            'cancellation_reason' => $s['cancellation_reason'] ?? null,
        ],
        'register' => ['marked' => $marked, 'total' => $roster + count(mam_lms_makeup_guests($sessionId))],
        // Families who booked a make-up into this class (guardian-comms.php).
        'makeup_guests' => array_map(static fn($g) => (string) $g['name'],
            mam_iportal_try(fn() => function_exists('mam_makeup_guests') ? mam_makeup_guests($sessionId) : [], [])),
        'clock'    => $clock ?: null,
        'reports'  => $reports,
        'can' => [
            'manage'   => $manage && $s['status'] === 'scheduled',   // move, cancel, mark held, remind, set the link
            'clock'    => $s['status'] !== 'cancelled',
            'register' => $s['status'] !== 'cancelled',
            'online'   => $mode !== 'onsite' && $s['status'] !== 'cancelled',
        ],
        'role' => $manage ? 'class' : 'cover',
    ];
}

/**
 * Assignments, as the SETS a teacher made. `instructor/assignment` writes one
 * row per student (so completion is tracked per pupil); a list of those rows
 * repeated one title thirty times. A set is the rows one press made: same
 * author, class, title, due date and minute.
 */
function mam_iportal_assignment_sets(int $me, ?string $onlyKey = null): array {
    $rows = mam_db_all(
        "SELECT a.id, a.student_id, a.author_id, a.cohort_id, a.title, a.instructions, a.due_on, a.status, a.created_at,
                a.reference_url, u.name AS student_name, co.title AS cohort_title,
                (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = a.id) AS handed_in,
                (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = a.id
                   AND EXISTS (SELECT 1 FROM feedback f WHERE f.submission_id = s.id)) AS answered
           FROM assignments a
           JOIN users u ON u.id = a.student_id
           LEFT JOIN cohorts co ON co.id = a.cohort_id
          WHERE " . mam_iportal_assignment_mine_sql('a', $me) . "
          ORDER BY a.created_at DESC, a.id DESC LIMIT 600", mam_iportal_assignment_mine_params($me));
    $sets = [];
    foreach ($rows as $r) {
        $key = implode('|', [(int) $r['author_id'], (int) $r['cohort_id'], (string) $r['title'], (string) $r['due_on'], substr((string) $r['created_at'], 0, 16)]);
        $k = substr(sha1($key), 0, 12);
        if ($onlyKey !== null && $k !== $onlyKey) continue;
        if (!isset($sets[$k])) {
            $sets[$k] = ['key' => $k, 'title' => (string) $r['title'], 'instructions' => $r['instructions'],
                'due_on' => $r['due_on'], 'created_at' => $r['created_at'], 'cohort_id' => $r['cohort_id'] !== null ? (int) $r['cohort_id'] : null,
                'cohort_title' => $r['cohort_title'], 'author_id' => (int) $r['author_id'], 'reference_url' => mam_sportal_safe_link($r['reference_url']),
                'ids' => [], 'students' => [], 'count' => 0, 'handed_in' => 0, 'answered' => 0, 'done' => 0];
        }
        $set = &$sets[$k];
        $set['ids'][] = (int) $r['id'];
        $set['students'][] = (string) $r['student_name'];
        $set['count']++;
        $set['handed_in'] += (int) $r['handed_in'] > 0 ? 1 : 0;
        $set['answered']  += (int) $r['answered'] > 0 ? 1 : 0;
        $set['done']      += $r['status'] === 'done' ? 1 : 0;
        unset($set);
    }
    foreach ($sets as &$set) {
        $set['for'] = $set['count'] === 1 ? $set['students'][0] : (($set['cohort_title'] ?: 'A class') . ' · ' . $set['count'] . ' students');
        // Offered only where the server would do it: their own set, nothing handed in yet.
        $set['can_remove'] = $set['author_id'] === $me && $set['handed_in'] === 0;
        unset($set['students']);
    }
    unset($set);
    return array_values($sets);
}

/** Assignments: the sets, and who they may be set to (the classes and students they teach). */
function mam_iportal_assignments(int $me): array {
    $targets = ['cohorts' => [], 'students' => []];
    foreach (mam_iportal_classes($me)['cohorts'] as $c) {
        $targets['cohorts'][] = ['id' => (int) $c['id'], 'title' => (string) $c['title'], 'students' => (int) $c['students']];
    }
    [$tq, $targs] = mam_teaching_enrolment_sql('ce', $me);
    $targets['students'] = mam_db_all(
        "SELECT DISTINCT u.id, u.name FROM course_enrollments ce JOIN users u ON u.id = ce.student_id
          WHERE $tq AND ce.status IN ('active','completed') ORDER BY u.name", $targs);
    return [
        'sets'    => mam_iportal_assignment_sets($me),
        'targets' => $targets,
        'marks_rule' => 'Performances are marked on the marking sheet, by ear first. Marks stay unpublished until the Examinations panel ratifies them.',
    ];
}

/**
 * Who has handed in one set, and what has been said back. A hand-in that has
 * not been marked opens the marking sheet (the audio-only control —
 * marking.php); this screen never takes a mark of its own. `rubric_json` is not
 * sent: the sheet is where marks are given and the panel where they are released.
 */
function mam_iportal_handins(int $me, string $key): array {
    if (!preg_match('/^[a-f0-9]{12}$/', $key)) return [];
    $sets = mam_iportal_assignment_sets($me, $key);
    if (!$sets) return [];
    $set = $sets[0];
    $in = implode(',', array_fill(0, count($set['ids']), '?'));
    $rows = mam_db_all(
        "SELECT a.id AS assignment_id, a.status AS assignment_status, u.id AS student_id, u.name AS student_name,
                s.id AS submission_id, s.status, s.submitted_at, s.artifact_kind, s.artifact_url, s.note,
                f.outcome AS feedback_outcome, f.comments AS feedback_comments
           FROM assignments a
           JOIN users u ON u.id = a.student_id
           LEFT JOIN submissions s ON s.id = (SELECT MAX(s2.id) FROM submissions s2 WHERE s2.assignment_id = a.id)
           LEFT JOIN feedback f ON f.submission_id = s.id
          WHERE a.id IN ($in) ORDER BY u.name", $set['ids']);
    foreach ($rows as &$r) {
        // A stored link reaches an href only if it is http(s) or our own media route.
        $r['artifact_url'] = mam_sportal_safe_link($r['artifact_url']);
        $r['state'] = $r['submission_id'] === null ? ($r['assignment_status'] === 'done' ? 'done' : 'waiting')
            : ($r['feedback_outcome'] === 'revise' ? 'redo' : ($r['feedback_outcome'] !== null ? 'marked' : 'to_mark'));
        $r['markers'] = $r['submission_id'] !== null
            ? array_map(static fn ($m) => ['id' => (int) $m['id'], 'at' => (int) floor((float) $m['at_seconds']), 'comment' => (string) $m['comment']],
                mam_iportal_try(fn() => mam_lms_markers((int) $r['submission_id']), []))
            : [];
    }
    unset($r);
    $set['rows'] = $rows;
    return ['set' => $set, 'marks_rule' => 'Marks given on the marking sheet stay unpublished until the Examinations panel ratifies them.'];
}

/** The gradebook: the enrolments they teach, by class, with the course OUTCOME and how many marks they gave. */
function mam_iportal_gradebook(int $me): array {
    $rows = mam_lms_instructor_gradebook($me);
    $groups = [];
    foreach ($rows as $r) {
        $mine = (int) (mam_db_row('SELECT COUNT(*) c FROM assessments WHERE enrollment_id = ? AND instructor_id = ?', [(int) $r['id'], $me])['c'] ?? 0);
        $g = (string) ($r['cohort_title'] ?? 'Not in a class');
        $groups[$g][] = [
            'id' => (int) $r['id'], 'student_name' => (string) $r['student_name'],
            'course' => trim((string) $r['course_name'] . ($r['level_name'] ? ' · ' . $r['level_name'] : '')),
            // The outcome, never the composite behind it (the weighted total and
            // the grade letter are not in this payload).
            'outcome' => mam_iportal_outcome_label($r['outcome'] ?? null, $mine),
            'my_marks' => $mine,
        ];
    }
    ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
    $out = [];
    foreach ($groups as $title => $list) $out[] = ['cohort_title' => $title, 'rows' => $list];
    return ['groups' => $out, 'rule' => 'You see the marks you gave and where each student stands. The weighted total is worked out by the academy and is not shown here.'];
}

function mam_iportal_outcome_label(?string $outcome, int $marks): string {
    if ($outcome === 'pass') return 'Passing';
    if ($outcome !== null && $outcome !== '') return 'Not passing yet';
    return $marks > 0 ? 'Not finalised' : 'No marks yet';
}

/**
 * One enrolment's marks — the ones THIS teacher gave, which are the only ones
 * instructor/assess lets them correct or void — the components, and the rubrics
 * they can score with.
 */
function mam_iportal_grades(int $me, int $enrolmentId): array {
    if ($enrolmentId <= 0) return [];
    if (!mam_iportal_is_admin() && !mam_teaches_enrolment($me, $enrolmentId)) return [];
    $e = mam_db_row(
        "SELECT ce.id, ce.cohort_id, u.name AS student_name, c.name AS course_name, l.name AS level_name, co.title AS cohort_title, r.outcome
           FROM course_enrollments ce JOIN users u ON u.id = ce.student_id JOIN courses c ON c.id = ce.course_id
           LEFT JOIN levels l ON l.id = ce.level_id LEFT JOIN cohorts co ON co.id = ce.cohort_id
           LEFT JOIN results r ON r.enrollment_id = ce.id
          WHERE ce.id = ?", [$enrolmentId]);
    if (!$e) return [];
    $marks = array_map(static fn ($m) => [
        'id' => (int) $m['id'], 'component' => (string) ($m['type_name'] ?? $m['type_code'] ?? ''), 'type_code' => $m['type_code'],
        'score' => (float) $m['score'], 'max' => (float) $m['max_score'], 'week' => $m['week'] !== null ? (int) $m['week'] : null,
        'notes' => $m['notes'], 'at' => $m['created_at'],
    ], mam_lms_enrollment_assessments($enrolmentId, $me));
    $rubrics = array_map(static fn ($r) => ['id' => (int) $r['id'], 'title' => (string) $r['title'],
        'criteria' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'label' => (string) $c['label'], 'max' => (float) $c['max_points']], $r['criteria'])],
        mam_iportal_try(fn() => mam_lms2_rubrics_with_criteria($e['cohort_id'] !== null ? (int) $e['cohort_id'] : null), []));
    return [
        'enrolment' => ['id' => $enrolmentId, 'student_name' => (string) $e['student_name'],
            'course' => trim((string) $e['course_name'] . ($e['level_name'] ? ' · ' . $e['level_name'] : '')),
            'cohort_title' => $e['cohort_title'], 'outcome' => mam_iportal_outcome_label($e['outcome'] ?? null, count($marks))],
        'marks'      => $marks,
        'components' => mam_db_all('SELECT code, name FROM assessment_types WHERE active = 1 ORDER BY sort_order'),
        'rubrics'    => $rubrics,
        'rule'       => 'Correcting a mark changes it in place; removing it takes it out. You can change only the marks you gave.',
    ];
}

/**
 * Their classes' figures, FORMATIVE ONLY (gotcha #13). Ordered by the class's
 * NAME — sorting by a figure makes a ranking whatever the heading says, the
 * same reason `mam_analytics2_instructor_performance()` is ORDER BY u.name.
 * The averages are withheld below MAM_ANALYTICS_MIN_ROSTER, where the interval
 * on them is wider than any difference they could show. No child is named:
 * the classic "at-risk students" list is gone (a label a child could be given).
 */
function mam_iportal_analytics(int $me): array {
    $cohorts = mam_iportal_try(fn() => mam_analytics2_instructor_cohorts($me), []);
    usort($cohorts, static fn ($a, $b) => strnatcasecmp((string) $a['title'], (string) $b['title']) ?: ((int) $a['cohort_id'] <=> (int) $b['cohort_id']));
    foreach ($cohorts as &$c) {
        $c['comparable'] = (int) $c['students'] >= MAM_ANALYTICS_MIN_ROSTER;
        if (!$c['comparable']) { $c['avg_mastery'] = null; $c['completion_pct'] = null; }
        unset($c['at_risk']);
    }
    unset($c);
    return [
        'cohorts' => $cohorts,
        'arrival' => mam_iportal_try(fn() => mam_analytics2_arrival($me), null),
        'notice'  => MAM_ANALYTICS_INSTRUCTOR_NOTICE,
        'min_roster' => MAM_ANALYTICS_MIN_ROSTER,
    ];
}

/** Announcements and resources for the classes they teach, and where they can post. */
function mam_iportal_notices(int $me): array {
    $classes = mam_iportal_classes($me)['cohorts'];
    $audiences = array_map(static fn ($c) => ['id' => (int) $c['id'], 'title' => (string) $c['title']], $classes);
    $ids = array_column($audiences, 'id');
    $ann = []; $res = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $ann = mam_db_all("SELECT an.id, an.title, an.body, an.created_at, co.title AS cohort_title, u.name AS author
                             FROM announcements an JOIN cohorts co ON co.id = an.cohort_id LEFT JOIN users u ON u.id = an.author_id
                            WHERE an.cohort_id IN ($in) ORDER BY an.created_at DESC, an.id DESC LIMIT 30", $ids);
        $res = mam_db_all("SELECT r.id, r.title, r.url, r.type, r.created_at, co.title AS cohort_title
                             FROM class_resources r JOIN cohorts co ON co.id = r.cohort_id
                            WHERE r.cohort_id IN ($in) ORDER BY r.created_at DESC, r.id DESC LIMIT 50", $ids);
        foreach ($res as &$r) $r['url'] = mam_sportal_safe_link($r['url']);
        unset($r);
    }
    return [
        'audiences' => $audiences, 'announcements' => $ann, 'resources' => $res,
        'drive_enabled' => function_exists('mam_drive_enabled') ? (bool) mam_drive_enabled() : false,
        'screen_rule' => 'An announcement goes straight to the class, so it is checked first: no phone numbers, email addresses or links (share a link as a resource), and nothing that asks to talk somewhere else.',
    ];
}

/** Their own account: details, the public profile, and whether the password is temporary. */
function mam_iportal_account(int $me): array {
    $u = mam_db_row('SELECT id, name, email, phone, must_change_password FROM users WHERE id = ?', [$me]);
    if (!$u) return [];
    $p = mam_db_row('SELECT specialties, years_experience, bio FROM instructor_profiles WHERE user_id = ?', [$me]) ?: [];
    return [
        'me' => ['name' => (string) $u['name'], 'email' => (string) $u['email'], 'phone' => (string) ($u['phone'] ?? ''),
                 'temp_password' => (int) ($u['must_change_password'] ?? 0) === 1],
        'profile' => ['specialties' => (string) ($p['specialties'] ?? ''), 'years_experience' => $p['years_experience'] ?? null, 'bio' => (string) ($p['bio'] ?? '')],
    ];
}

/**
 * One student's attendance with this teacher — the classic roster drill-down.
 * Names only: a student's contact details are the office's (instructor/student
 * says so too). Closed to an uncleared teacher under `enforce` (vetting.php).
 */
function mam_iportal_record(int $me, int $studentId): array {
    if ($studentId <= 0) return [];
    $admin = mam_iportal_is_admin();
    if (!$admin && !mam_teaches_student($me, $studentId, null, 'history')) return [];
    $st = mam_db_row("SELECT id, name, enrollment_ref FROM users WHERE id = ?", [$studentId]);
    if (!$st) return [];
    if (!$admin && function_exists('mam_vetting_may_see_child') && !mam_vetting_may_see_child($me, $studentId)) {
        return ['student' => ['id' => $studentId, 'name' => (string) $st['name']], 'refused' => true,
                'notice' => 'Your safeguarding clearance is not complete, so this child\'s record is closed to you. The office can see what is missing.'];
    }
    [$tq, $targs] = $admin ? ['1 = 1', []] : mam_teaching_enrolment_sql('ce', $me, null, 'history');
    $courses = mam_db_all(
        "SELECT ce.cohort_id, ce.status, c.name AS course_name, l.name AS level_name, co.title AS cohort_title
           FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id
           LEFT JOIN levels l ON l.id = ce.level_id LEFT JOIN cohorts co ON co.id = ce.cohort_id
          WHERE ce.student_id = ? AND $tq ORDER BY c.name", array_merge([$studentId], $targs));
    $cids = array_values(array_unique(array_filter(array_map(static fn ($c) => (int) $c['cohort_id'], $courses))));
    $rows = []; $sum = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
    if ($cids) {
        $in = implode(',', array_fill(0, count($cids), '?'));
        $rows = mam_db_all(
            "SELECT sa.status, sa.notes, cs.id AS session_id, cs.scheduled_at, cs.title AS session_title, co.title AS cohort_title
               FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id JOIN cohorts co ON co.id = cs.cohort_id
              WHERE sa.student_id = ? AND cs.cohort_id IN ($in)
              ORDER BY cs.scheduled_at DESC LIMIT 80", array_merge([$studentId], $cids));
        foreach ($rows as $r) {
            $k = $r['status'] === 'unauthorised' ? 'absent' : (string) $r['status'];
            if (isset($sum[$k])) $sum[$k]++;
        }
    }
    $total = array_sum($sum);
    return [
        'student' => ['id' => $studentId, 'name' => (string) $st['name'], 'ref' => $st['enrollment_ref'] ?? null],
        'courses' => $courses,
        'summary' => $sum + ['total' => $total,
            // A share of sessions marked, or null — "no records" is not 0%.
            'attended_pct' => $total > 0 ? (int) round(($sum['present'] + $sum['late']) / $total * 100) : null],
        'attendance' => $rows,
        'contact_rule' => 'Contact details are kept by the office. Ask them to reach the family.',
    ];
}

/* ═══ Class-first (the 2026-12 prototype, docs/design/2026-12-prototype) ═════
   Today is the next class with its checks, up to three jobs with a time
   estimate, and the week; a class is one page with tabs. Everything below is
   READ from records that already exist. Where the prototype shows something
   the academy does not record yet (a lesson plan's review state, a latest
   band per student) the payload has no key for it: a check that cannot be
   answered from a record is left out, never shown as a guess. */

/** Minutes a job usually takes, said as "about" on the screen. Never a deadline. */
const MAM_IPORTAL_EST_MIN = ['password' => 2, 'register' => 2, 'marking' => 4, 'teachbacks' => 3, 'progress' => 3, 'messages' => 1];

function mam_iportal_est_min(array $a): int {
    if (isset($a['est'])) return min(60, max(1, (int) $a['est']));
    $per = MAM_IPORTAL_EST_MIN[$a['kind'] ?? ''] ?? 3;
    // A register is one sitting however many are open; the rest scale, capped so a backlog reads as a backlog.
    $n = ($a['kind'] ?? '') === 'register' || ($a['kind'] ?? '') === 'password' ? 1 : max(1, (int) ($a['count'] ?? 1));
    return min(60, $per * $n);
}

/** Students not yet handed in for a class's latest piece of set work, and how many hand-ins wait for a mark. */
function mam_iportal_cohort_work(int $me, int $cohortId): array {
    $sets = array_values(array_filter(mam_iportal_try(fn() => mam_iportal_assignment_sets($me), []),
        static fn($s) => (int) ($s['cohort_id'] ?? 0) === $cohortId));
    $toMark = (int) (mam_db_row(
        "SELECT COUNT(*) c FROM submissions s JOIN assignments a ON a.id = s.assignment_id
          WHERE a.cohort_id = ? AND s.status = 'submitted'
            AND NOT EXISTS (SELECT 1 FROM submission_reviews sr WHERE sr.submission_id = s.id)", [$cohortId])['c'] ?? 0);
    $latest = $sets[0] ?? null;
    return ['sets' => $sets, 'to_mark' => $toMark,
            'latest' => $latest ? ['key' => $latest['key'], 'title' => $latest['title'], 'due_on' => $latest['due_on'],
                                   'handed_in' => (int) $latest['handed_in'], 'count' => (int) $latest['count']] : null];
}

/**
 * The checks beside a class on Today and on its page. Each is [ok, words] and
 * each is read from a record: who is teaching (cohort_staff / the session's
 * cover), the latest set work's hand-ins, the register for a session already
 * under way, and the roster. Order is fixed so the eye learns where to look.
 */
function mam_iportal_readiness(int $me, array $s, ?array $work = null): array {
    $out = [];
    $cover = (int) ($s['substitute_id'] ?? 0);
    if ($cover > 0 && $cover !== $me) {
        $who = (string) (mam_db_row('SELECT name FROM users WHERE id = ?', [$cover])['name'] ?? 'a cover');
        $out[] = ['ok' => true, 'text' => 'Covered by ' . $who];
    }
    // Teaching it yourself is the normal case and is not a check (the prototype shows none).
    // The lesson plan's review state (lesson-plans.php), only where the academy asks for plans.
    $plan = mam_iportal_try(static fn () => mam_lp_readiness((int) $s['id']), null);
    if ($plan) $out[] = ['ok' => (bool) $plan['ok'], 'text' => (string) $plan['label']];
    $w = $work ?? mam_iportal_cohort_work($me, (int) $s['cohort_id']);
    if ($w['latest']) {
        $l = $w['latest'];
        $out[] = ['ok' => $l['handed_in'] >= $l['count'], 'text' => 'Hand-ins ' . $l['handed_in'] . ' of ' . $l['count']];
    }
    $started = ($ts = mam_session_ts((string) ($s['scheduled_at'] ?? ''))) !== null && $ts <= time();
    if ($started) {
        $taken = (int) (mam_db_row('SELECT COUNT(*) c FROM session_attendance WHERE session_id = ?', [(int) $s['id']])['c'] ?? 0) > 0;
        $out[] = ['ok' => $taken, 'text' => $taken ? 'Register taken' : 'Register not taken'];
    }
    $n = (int) ($s['roster'] ?? 0);
    $out[] = ['ok' => true, 'text' => $n . ' ' . ($n === 1 ? 'student' : 'students')];
    return $out;
}

/**
 * "Piano and theory" from the courses a teacher's classes belong to — the
 * rail's subtitle. Words only, in the order first met, lower-cased after the
 * first so it reads as a phrase; empty when they teach nothing yet.
 */
function mam_iportal_subjects(array $classes): string {
    $seen = [];
    foreach ($classes as $c) {
        $n = trim((string) ($c['course_name'] ?? ''));
        if ($n === '') continue;
        $n = preg_replace(['/\s+(grade|level|stage)\s*\d+.*$/i', '/\s+of\s+music$/i', '/^music\s+/i'], '', $n);
        $k = strtolower($n);
        if (!isset($seen[$k])) $seen[$k] = $n;
    }
    $w = array_values($seen);
    foreach ($w as $i => $x) if ($i > 0) $w[$i] = strtolower($x);
    if (count($w) <= 1) return $w[0] ?? '';
    $last = array_pop($w);
    return implode(', ', $w) . ' and ' . $last;
}

/**
 * The seven days from today (Lagos), each with the classes this teacher has on
 * it. A day with none says Free — that is information, not an empty state.
 */
function mam_iportal_week(int $me): array {
    $today = new DateTimeImmutable(mam_session_today());
    $end = $today->modify('+6 days')->format('Y-m-d') . ' 23:59:59';
    [$tsq, $tsa] = mam_teaching_session_sql('cs', $me);
    $rows = mam_db_all(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, co.id AS cohort_id, co.title AS cohort_title
           FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
          WHERE $tsq AND cs.status IN ('scheduled','held')
            AND cs.scheduled_at >= ? AND cs.scheduled_at <= ?
          ORDER BY cs.scheduled_at", array_merge($tsa, [$today->format('Y-m-d') . ' 00:00:00', $end]));
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $d = $today->modify("+$i days");
        $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'dow' => $d->format('D'), 'day' => (int) $d->format('j'),
                                      'today' => $i === 0, 'sessions' => []];
    }
    foreach ($rows as $r) {
        $k = substr((string) $r['scheduled_at'], 0, 10);
        if (!isset($days[$k])) continue;
        /* "This week" is what is still AHEAD (the 2026-12 prototype): a class
           that has already finished today is not listed, so a teacher whose
           Saturday is over reads "Free", not three classes they have taught. */
        $ts = mam_session_ts((string) $r['scheduled_at']);
        if ($ts !== null && $ts + 60 * max(1, (int) ($r['duration_min'] ?? 60)) <= time()) continue;
        $days[$k]['sessions'][] = ['id' => (int) $r['id'], 'cohort_id' => (int) $r['cohort_id'],
            'time' => substr((string) $r['scheduled_at'], 11, 5), 'title' => (string) ($r['cohort_title'] ?: $r['title'])];
    }
    return array_values($days);
}

/** The next session of theirs after today, for a Today with no class left today. */
/**
 * The classes the rail lists under "My classes": every cohort this instructor
 * teaches today (teaching.php decides — a one-session cover is not the class),
 * by title, with the course name the rail's subtitle and Today's picture read.
 */
function mam_iportal_my_classes(int $me): array {
    $ids = mam_instructor_cohort_ids($me);
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = mam_db_all("SELECT co.id, co.title, c.name AS course_name
                          FROM cohorts co LEFT JOIN courses c ON c.id = co.course_id
                         WHERE co.id IN ($in) ORDER BY co.title, co.id", $ids);
    return array_map(static fn ($r) => ['id' => (int) $r['id'], 'title' => (string) $r['title'],
        'course_name' => $r['course_name'] !== null ? (string) $r['course_name'] : null], $rows);
}

function mam_iportal_soon(int $me): ?array {
    [$tsq, $tsa] = mam_teaching_session_sql('cs', $me);
    $s = mam_db_row(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, cs.room, cs.mode, cs.status, cs.substitute_id,
                co.id AS cohort_id, co.title AS cohort_title, c.name AS course_name,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                  WHERE ce.cohort_id = co.id AND ce.status IN ('active','completed')) AS roster
           FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
           LEFT JOIN courses c ON c.id = co.course_id
          WHERE $tsq AND cs.status = 'scheduled' AND cs.scheduled_at > ?
          ORDER BY cs.scheduled_at LIMIT 1", array_merge($tsa, [mam_session_today() . ' 23:59:59']));
    if (!$s) return null;
    $s['days_away'] = (int) (new DateTimeImmutable(mam_session_today()))->diff(new DateTimeImmutable(substr((string) $s['scheduled_at'], 0, 10)))->days;
    return $s;
}

/**
 * What a class's page adds to `mam_iportal_cohort()`: the next lesson and its
 * checks, what needs the teacher in THIS class, the roster with attendance, the
 * recent registers, the set work and three figures for the term. Attendance is
 * present-or-late over sessions whose register was taken; a student with fewer
 * than three marks has no percentage yet (null), because one absence is 0%.
 */
function mam_iportal_cohort_page(int $me, int $cohortId): array {
    $now = mam_session_now();
    $work = mam_iportal_cohort_work($me, $cohortId);

    $next = mam_db_row(
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, cs.room, cs.mode, cs.substitute_id, cs.cohort_id
           FROM class_sessions cs WHERE cs.cohort_id = ? AND cs.status = 'scheduled' AND cs.scheduled_at >= ?
          ORDER BY cs.scheduled_at LIMIT 1", [$cohortId, mam_session_wall(time() - 2 * 3600)]);

    $roster = mam_db_all(
        "SELECT DISTINCT u.id, u.name FROM course_enrollments ce JOIN users u ON u.id = ce.student_id
          WHERE ce.cohort_id = ? AND ce.status IN ('active','completed') ORDER BY u.name", [$cohortId]);
    $att = [];
    foreach (mam_db_all(
        "SELECT sa.student_id, COUNT(*) n, SUM(CASE WHEN sa.status IN ('present','late','left_early') THEN 1 ELSE 0 END) here
           FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id
          WHERE cs.cohort_id = ? GROUP BY sa.student_id", [$cohortId]) as $a) {
        $att[(int) $a['student_id']] = [(int) $a['n'], (int) $a['here']];
    }
    $low = [];
    foreach ($roster as &$r) {
        [$n, $here] = $att[(int) $r['id']] ?? [0, 0];
        $r['id'] = (int) $r['id'];
        $r['marked'] = $n;
        $r['attendance'] = $n >= 3 ? (int) round($here * 100 / $n) : null;
        if ($r['attendance'] !== null && $r['attendance'] < 75) $low[] = $r['name'];
    }
    unset($r);
    if ($next) $next['roster'] = count($roster);

    $past = mam_db_all(
        "SELECT cs.id, cs.title, cs.scheduled_at FROM class_sessions cs
          WHERE cs.cohort_id = ? AND cs.status IN ('scheduled','held') AND cs.scheduled_at < ?
          ORDER BY cs.scheduled_at DESC LIMIT 8", [$cohortId, $now]);
    $registers = [];
    $open = [];
    foreach ($past as $p) {
        $marks = mam_db_all(
            "SELECT u.name, sa.status FROM session_attendance sa JOIN users u ON u.id = sa.student_id
              WHERE sa.session_id = ? ORDER BY u.name", [(int) $p['id']]);
        $c = ['present' => 0, 'late' => 0, 'absent' => 0, 'other' => 0];
        foreach ($marks as $m) $c[isset($c[$m['status']]) ? $m['status'] : 'other']++;
        if (!$marks) $open[] = (int) $p['id'];
        $registers[] = ['id' => (int) $p['id'], 'title' => (string) $p['title'], 'scheduled_at' => $p['scheduled_at'],
            'marked' => count($marks), 'here' => $c['present'] + $c['late'], 'late' => $c['late'], 'absent' => $c['absent'],
            'pct' => $marks ? (int) round(($c['present'] + $c['late']) * 100 / count($marks)) : 0,
            'marks' => array_map(static fn($m) => ['name' => (string) $m['name'], 'status' => (string) $m['status']], $marks)];
    }

    $signals = [];
    if ($open) $signals[] = ['icon' => 'clipboard-check', 'text' => count($open) . ' register' . (count($open) === 1 ? '' : 's') . ' not taken',
                             'go' => 'session', 'arg' => $open[count($open) - 1], 'cta' => 'Take it'];
    if ($work['to_mark'] > 0) $signals[] = ['icon' => 'pen', 'text' => $work['to_mark'] . ' hand-in' . ($work['to_mark'] === 1 ? '' : 's') . ' to mark',
                             'go' => 'marking', 'arg' => null, 'cta' => 'Mark'];
    if ($low) $signals[] = ['icon' => 'arrow-trend-down', 'text' => count($low) . ' student' . (count($low) === 1 ? '' : 's') . ' under 75% attendance: '
                             . implode(', ', array_map(static fn($n) => explode(' ', trim($n))[0], $low)),
                             'go' => 'cohort', 'arg' => $cohortId . '/people', 'cta' => 'See them'];

    $tot = mam_db_row(
        "SELECT COUNT(*) n, SUM(CASE WHEN scheduled_at < ? THEN 1 ELSE 0 END) held
           FROM class_sessions WHERE cohort_id = ? AND status IN ('scheduled','held')", [$now, $cohortId]);
    $allMarks = array_sum(array_map(static fn($a) => $a[0], $att));
    $allHere  = array_sum(array_map(static fn($a) => $a[1], $att));
    return [
        'next'      => $next ? $next + ['readiness' => mam_iportal_readiness($me, $next, $work)] : null,
        'signals'   => $signals,
        'roster'    => $roster,
        'registers' => $registers,
        'work'      => $work,
        'kpi'       => ['attendance' => $allMarks ? (int) round($allHere * 100 / $allMarks) : null,
                        'held' => (int) ($tot['held'] ?? 0), 'sessions' => (int) ($tot['n'] ?? 0),
                        'latest' => $work['latest']],
        'register_rule' => 'Registers come from the door scanner, check-in and the call. Correct one only if the record is wrong; the change is kept with your name.',
    ];
}
