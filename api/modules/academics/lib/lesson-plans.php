<?php
/**
 * Lesson plans (schema v130). A plan per session: its teacher writes it, the
 * office reviews it BEFORE the class, the teacher logs what was covered AFTER
 * it, and the office signs the log off. Every step is a lesson_plan_events row
 * (who, what, when, why). Nothing is a bare tick.
 *
 *   draft ──submit──▶ submitted ──approve──▶ approved ──(class ends)──▶ log ──▶ taught ──sign──▶ signed
 *     ▲                │  │                      │                                 │
 *     └──withdraw──────┘  └──changes (note)──▶ changes ──resubmit──▶ submitted     └──more (note)──▶ approved
 *     └──reopen (reason)───────────────────────┘
 *
 * The rules that are easy to "simplify":
 *  - 'none' (no row) and 'unlogged' (the class ended and no log) are DERIVED
 *    from the clock, never stored — a lesson that ended at 18:00 reads as
 *    unlogged at 18:00, not at the next cron run.
 *  - The reviewer is never the author. Deciding and signing off are
 *    compare-and-set on the status, so a plan withdrawn while the office was
 *    reading it is not then approved.
 *  - A plan is required only for sessions on or after `lesson_plans_since`.
 *    An install that has not set it raises no task and blocks nothing: the
 *    teacher can still plan, nobody is told they are behind.
 *  - The log's FAMILY note is what every family in the class reads
 *    (class_sessions.lesson_notes). It is screened by mam_space_screen(); a
 *    held note is NOT published — it waits on the plan for the office, and
 *    signing off publishes it (the office has read it). The private note is
 *    class_sessions.private_notes, staff only.
 *  - Times are Lagos wall clock (mam_session_ts), never strtotime.
 */
declare(strict_types=1);

const MAM_LP_STATUSES = ['draft', 'submitted', 'changes', 'approved', 'taught', 'signed'];
const MAM_LP_LOCKED   = ['submitted', 'approved', 'taught', 'signed'];
const MAM_LP_MAX_ITEMS = 20;
const MAM_LP_TEXT_MAX  = 2000;
const MAM_LP_COVER     = ['yes', 'part', 'no'];

/** What each state is called, and its tone + icon (the prototype's LP_ST). */
const MAM_LP_LABELS = [
    'none'      => ['Not planned', '', ''],
    'draft'     => ['Draft', '', ''],
    'submitted' => ['Waiting for review', 'wait', 'clock'],
    'changes'   => ['Changes asked', 'bad', 'corner-up-left'],
    'approved'  => ['Approved', 'ok', 'circle-check'],
    'taught'    => ['Log to sign off', 'wait', 'clipboard-check'],
    'signed'    => ['Signed off', 'ok', 'badge-check'],
    'unlogged'  => ['Not logged', 'bad', 'circle-alert'],
];

/** History lines, in words. */
const MAM_LP_EVENT_WORDS = [
    'draft' => 'Started a draft', 'saved' => 'Saved a draft', 'submitted' => 'Submitted for review',
    'resubmitted' => 'Resubmitted with changes', 'withdrawn' => 'Withdrew it to edit',
    'reopened' => 'Reopened an approved plan', 'approved' => 'Approved', 'changes' => 'Asked for changes',
    'logged' => 'Logged the lesson', 'signed' => 'Signed off the log', 'more' => 'Asked for more in the log',
];

/* ── Settings ─────────────────────────────────────────────────────────────── */

/** The first day plans are required, or null when the academy has not started. */
function mam_lp_required_since(): ?string {
    $v = trim((string) mam_setting('lesson_plans_since'));
    $d = $v !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
    return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

function mam_lp_required_for(array $sess): bool {
    $since = mam_lp_required_since();
    return $since !== null && substr((string) $sess['scheduled_at'], 0, 10) >= $since;
}

/** The named reviewer, if the academy chose one. */
function mam_lp_reviewer(): ?array {
    $id = (int) mam_setting('lesson_plan_reviewer_id');
    if ($id <= 0) return null;
    $u = mam_db_row("SELECT id, name FROM users WHERE id = ? AND status = 'active'", [$id]);
    return $u ? ['id' => (int) $u['id'], 'name' => (string) $u['name']] : null;
}

/** "Plans go to … for review": a person when one is named, the office otherwise. */
function mam_lp_reviewer_words(): string {
    $r = mam_lp_reviewer();
    return $r ? $r['name'] : 'the office';
}

/* ── The session and its place in the curriculum ──────────────────────────── */

function mam_lp_session(int $sessionId): ?array {
    return mam_db_row(
        "SELECT cs.*, co.title AS cohort_title, co.course_id, co.level_id, co.starts_on, co.instructor_id AS lead_id,
                c.name AS course_name
           FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
           LEFT JOIN courses c ON c.id = co.course_id
          WHERE cs.id = ?", [$sessionId]);
}

function mam_lp_start(array $s): int { return (int) mam_session_ts((string) $s['scheduled_at']); }
function mam_lp_end(array $s): int { return mam_lp_start($s) + 60 * max(1, (int) ($s['duration_min'] ?? 60)); }

/** Week of term (1-based), from the class's start date; null when it has none. */
function mam_lp_week(array $s): ?int {
    $from = (string) ($s['starts_on'] ?? '');
    if ($from === '') return null;
    $a = DateTimeImmutable::createFromFormat('!Y-m-d', substr($from, 0, 10));
    $b = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $s['scheduled_at'], 0, 10));
    if (!$a || !$b || $b < $a) return null;
    return intdiv((int) $a->diff($b)->days, 7) + 1;
}

/** The published lesson for this course at a week, preferring the class's level. */
function mam_lp_module(array $s, ?int $week): ?array {
    if ($week === null || empty($s['course_id'])) return null;
    return mam_db_row(
        "SELECT id, title, objectives, week FROM modules
          WHERE course_id = ? AND week = ? AND status = 'published'
            AND (level_id IS NULL OR level_id = ? OR ? IS NULL)
          ORDER BY CASE WHEN level_id = ? THEN 0 ELSE 1 END, id LIMIT 1",
        [(int) $s['course_id'], $week, $s['level_id'], $s['level_id'], $s['level_id']]);
}

/** What this lesson is about: the curriculum's week, else the session's own title. */
function mam_lp_topic(array $s): string {
    $m = mam_lp_module($s, mam_lp_week($s));
    if ($m) return (string) $m['title'];
    $t = trim((string) ($s['title'] ?? ''));
    return $t !== '' ? $t : 'Lesson';
}

/** The curriculum line beside the plan: this week's topic and next week's. */
function mam_lp_curriculum(array $s): array {
    $w = mam_lp_week($s);
    $next = $w !== null ? mam_lp_module($s, $w + 1) : null;
    return ['week' => $w, 'course' => (string) ($s['course_name'] ?? ''), 'topic' => mam_lp_topic($s),
            'next' => $next ? (string) $next['title'] : null];
}

/* ── Reading a plan ───────────────────────────────────────────────────────── */

function mam_lp_row(int $sessionId): ?array {
    return mam_db_row('SELECT * FROM lesson_plans WHERE session_id = ?', [$sessionId]);
}

function mam_lp_json(?string $j): array {
    $v = $j !== null && $j !== '' ? json_decode($j, true) : null;
    return is_array($v) ? $v : [];
}

/** A first draft, from the curriculum's objectives and a plain lesson shape. */
function mam_lp_default(array $s): array {
    $topic = mam_lp_topic($s);
    $m = mam_lp_module($s, mam_lp_week($s));
    $obj = $m ? array_values(array_filter(array_map('strval', mam_lp_json($m['objectives'] ?? null)), 'strlen')) : [];
    $dur = max(10, (int) ($s['duration_min'] ?? 60));
    // The prototype's shape for an hour (5 · 15 · 15 · 10 · 5 = 50 of 60, ten to spare), scaled to the class.
    $part = static fn (int $m) => max(1, (int) round($dur * $m / 60));
    return [
        'objectives' => $obj,
        'activities' => [[$part(5), 'Warm-up and last week’s piece'], [$part(15), 'Teach: ' . $topic],
                         [$part(15), 'Practise in pairs, then together'], [$part(10), 'Play-through and feedback'],
                         [$part(5), 'Set this week’s task']],
        'materials'  => '',
        'homework'   => '',
        'support'    => '',
    ];
}

/** The plan's content: stored, or the first draft when there is no row. */
function mam_lp_content(array $s, ?array $row): array {
    if (!$row) return mam_lp_default($s);
    return [
        'objectives' => array_values(array_map('strval', mam_lp_json($row['objectives_json']))),
        'activities' => array_values(array_map(static fn ($a) => [(int) ($a[0] ?? 0), (string) ($a[1] ?? '')], mam_lp_json($row['activities_json']))),
        'materials'  => (string) ($row['materials'] ?? ''),
        'homework'   => (string) ($row['homework'] ?? ''),
        'support'    => (string) ($row['support'] ?? ''),
    ];
}

/** The state a person sees: the stored status, or none / unlogged from the clock. */
function mam_lp_state(array $s, ?array $row, ?int $now = null): string {
    $now ??= time();
    $ended = mam_lp_end($s) <= $now;
    $st = $row ? (string) $row['status'] : 'none';
    if ($ended && !in_array($st, ['taught', 'signed'], true)) return 'unlogged';
    return $st;
}

function mam_lp_chip(string $state): array {
    [$label, $tone, $icon] = MAM_LP_LABELS[$state] ?? MAM_LP_LABELS['none'];
    return ['state' => $state, 'label' => $label, 'tone' => $tone, 'icon' => $icon];
}

function mam_lp_history(int $planId): array {
    $rows = mam_db_all(
        "SELECT e.what, e.note, e.created_at, u.name FROM lesson_plan_events e
           LEFT JOIN users u ON u.id = e.actor_id WHERE e.plan_id = ? ORDER BY e.id DESC", [$planId]);
    return array_map(static fn ($r) => ['what' => MAM_LP_EVENT_WORDS[$r['what']] ?? (string) $r['what'],
        // Stored in UTC; shown on the Lagos wall clock like every session time.
        'by' => (string) ($r['name'] ?? 'Someone'),
        'at' => mam_session_wall((new DateTimeImmutable((string) $r['created_at'], new DateTimeZone('UTC')))->getTimestamp()),
        'note' => $r['note'] !== null ? (string) $r['note'] : ''], $rows);
}

/** May this teacher work on this session's plan? (Its lead, assistant or cover.) */
function mam_lp_may_edit(int $me, int $sessionId): bool {
    return $me > 0 && mam_teaches_session($me, $sessionId);
}

/** Who is in the room, from the register (null before one is taken). */
function mam_lp_register(int $sessionId): ?array {
    $r = mam_db_row(
        "SELECT COUNT(*) n, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) here
           FROM session_attendance WHERE session_id = ?", [$sessionId]);
    return $r && (int) $r['n'] > 0 ? ['here' => (int) $r['here'], 'of' => (int) $r['n']] : null;
}

/** Everything the plan page shows. */
function mam_lp_view(int $me, int $sessionId): array {
    $s = mam_lp_session($sessionId);
    if (!$s) throw new RuntimeException('not_found');
    if (!mam_lp_may_edit($me, $sessionId)) throw new RuntimeException('forbidden');
    $row = mam_lp_row($sessionId);
    $state = mam_lp_state($s, $row);
    $ended = mam_lp_end($s) <= time();
    $content = mam_lp_content($s, $row);
    return [
        'session' => ['id' => (int) $s['id'], 'cohort_id' => (int) $s['cohort_id'], 'class' => (string) $s['cohort_title'],
                      'at' => (string) $s['scheduled_at'], 'duration_min' => (int) ($s['duration_min'] ?? 60),
                      'room' => (string) ($s['room'] ?? ''), 'mode' => (string) ($s['mode'] ?? ''), 'ended' => $ended],
        'curriculum' => mam_lp_curriculum($s),
        'chip' => mam_lp_chip($state),
        'plan' => $content,
        'review_note' => $row && $state === 'changes' ? (string) ($row['review_note'] ?? '') : '',
        'log' => [
            'coverage' => $row ? mam_lp_json($row['coverage_json']) : [],
            'family_note' => (string) ($s['lesson_notes'] ?? ''),
            'family_held' => $row && $row['family_note_hold'] !== null ? (string) $row['family_note_hold'] : null,
            'private_note' => (string) ($s['private_notes'] ?? ''),
            'register' => mam_lp_register($sessionId),
        ],
        'history' => $row ? mam_lp_history((int) $row['id']) : [],
        'can' => mam_lp_can($state, $ended),
        'reviewer' => mam_lp_reviewer_words(),
        'required' => mam_lp_required_for($s),
    ];
}

/** Which buttons a teacher has in each state. The server's answer; the page draws it. */
function mam_lp_can(string $state, bool $ended): array {
    if ($ended) return ['edit' => $state === 'unlogged', 'log' => $state === 'unlogged'];
    return [
        'edit'     => in_array($state, ['none', 'draft', 'changes'], true),
        'save'     => in_array($state, ['none', 'draft', 'changes'], true),
        'submit'   => in_array($state, ['none', 'draft', 'changes'], true),
        'withdraw' => $state === 'submitted',
        'reopen'   => $state === 'approved',
    ];
}

/* ── Writing ──────────────────────────────────────────────────────────────── */

function mam_lp_exec(string $sql, array $args): int {
    $st = mam_db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}

function mam_lp_event(int $planId, ?int $actor, string $what, string $note = ''): void {
    mam_db_insert('lesson_plan_events', ['plan_id' => $planId, 'actor_id' => $actor && $actor > 0 ? $actor : null,
        'what' => $what, 'note' => $note !== '' ? mb_substr($note, 0, MAM_LP_TEXT_MAX) : null,
        'created_at' => gmdate('Y-m-d H:i:s')]);
}

/** Clean what a teacher typed. Throws on anything that is not a plan. */
function mam_lp_clean(array $in): array {
    $txt = static fn ($v) => mb_substr(trim((string) $v), 0, MAM_LP_TEXT_MAX);
    $obj = [];
    foreach (array_slice((array) ($in['objectives'] ?? []), 0, MAM_LP_MAX_ITEMS) as $o) {
        $o = mb_substr(trim((string) $o), 0, 240);
        if ($o !== '') $obj[] = $o;
    }
    $act = [];
    foreach (array_slice((array) ($in['activities'] ?? []), 0, MAM_LP_MAX_ITEMS) as $a) {
        if (!is_array($a)) continue;
        $min = (int) ($a[0] ?? 0); $what = mb_substr(trim((string) ($a[1] ?? '')), 0, 240);
        if ($min === 0 && $what === '') continue;
        if ($min < 1 || $min > 600) throw new InvalidArgumentException('bad_minutes');
        $act[] = [$min, $what];
    }
    return ['objectives' => $obj, 'activities' => $act, 'materials' => $txt($in['materials'] ?? ''),
            'homework' => $txt($in['homework'] ?? ''), 'support' => $txt($in['support'] ?? '')];
}

/** The row, made if it is missing (a first save, or a first log without a plan). */
function mam_lp_ensure(array $s, int $me): array {
    $row = mam_lp_row((int) $s['id']);
    if ($row) return $row;
    $c = mam_lp_default($s);
    try {
        $id = mam_db_insert('lesson_plans', ['session_id' => (int) $s['id'], 'cohort_id' => (int) $s['cohort_id'],
            'author_id' => $me, 'status' => 'draft',
            'objectives_json' => json_encode($c['objectives'], JSON_UNESCAPED_UNICODE),
            'activities_json' => json_encode($c['activities'], JSON_UNESCAPED_UNICODE),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        mam_lp_event((int) $id, $me, 'draft');
    } catch (\Throwable $e) {
        // Two presses at once: the UNIQUE(session_id) let one through; read it.
    }
    return mam_lp_row((int) $s['id']);
}

function mam_lp_write_content(int $planId, array $c): void {
    mam_db_update('lesson_plans', [
        'objectives_json' => json_encode($c['objectives'], JSON_UNESCAPED_UNICODE),
        'activities_json' => json_encode($c['activities'], JSON_UNESCAPED_UNICODE),
        'materials' => $c['materials'] !== '' ? $c['materials'] : null,
        'homework' => $c['homework'] !== '' ? $c['homework'] : null,
        'support' => $c['support'] !== '' ? $c['support'] : null,
        'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $planId]);
}

/** The guard every teacher write starts with. Returns [session, row|null, state]. */
function mam_lp_open(int $me, int $sessionId): array {
    $s = mam_lp_session($sessionId);
    if (!$s) throw new RuntimeException('not_found');
    if (!mam_lp_may_edit($me, $sessionId)) throw new RuntimeException('forbidden');
    if (($s['status'] ?? '') === 'cancelled') throw new RuntimeException('cancelled');
    $row = mam_lp_row($sessionId);
    return [$s, $row, mam_lp_state($s, $row)];
}

/** Save a draft. Refused once it is with the office or approved. */
function mam_lp_save(int $me, int $sessionId, array $in): array {
    [$s, $row, $state] = mam_lp_open($me, $sessionId);
    if (mam_lp_end($s) <= time()) throw new RuntimeException('ended');
    if (!in_array($state, ['none', 'draft', 'changes'], true)) throw new RuntimeException('locked');
    $c = mam_lp_clean($in);
    $row = mam_lp_ensure($s, $me);
    mam_lp_write_content((int) $row['id'], $c);
    mam_lp_event((int) $row['id'], $me, 'saved');
    mam_audit('lesson_plan_save', 'lesson_plans', (int) $row['id'], ['session' => $sessionId]);
    return ['state' => mam_lp_state($s, mam_lp_row($sessionId))];
}

/** Why a plan cannot go to the office, or null. */
function mam_lp_submit_refusal(array $s, array $c): ?string {
    if (!$c['objectives']) return 'needs_objective';
    if (!$c['activities']) return 'needs_step';
    $total = array_sum(array_map(static fn ($a) => (int) $a[0], $c['activities']));
    if ($total > (int) ($s['duration_min'] ?? 60)) return 'too_long';
    return null;
}

/** Send it to the office. Compare-and-set from draft/changes. */
function mam_lp_submit(int $me, int $sessionId, array $in): array {
    [$s, $row, $state] = mam_lp_open($me, $sessionId);
    if (mam_lp_end($s) <= time()) throw new RuntimeException('ended');
    if (!in_array($state, ['none', 'draft', 'changes'], true)) throw new RuntimeException('locked');
    $c = mam_lp_clean($in);
    if ($why = mam_lp_submit_refusal($s, $c)) throw new InvalidArgumentException($why);
    $row = mam_lp_ensure($s, $me);
    $was = (string) $row['status'];
    mam_lp_write_content((int) $row['id'], $c);
    $n = mam_lp_exec("UPDATE lesson_plans SET status = 'submitted', submitted_at = ?, author_id = COALESCE(author_id, ?)
                       WHERE id = ? AND status IN ('draft','changes')", [gmdate('Y-m-d H:i:s'), $me, (int) $row['id']]);
    if ($n < 1) throw new RuntimeException('locked');
    mam_lp_event((int) $row['id'], $me, $was === 'changes' ? 'resubmitted' : 'submitted');
    mam_audit('lesson_plan_submit', 'lesson_plans', (int) $row['id'], ['session' => $sessionId]);
    mam_lp_tell_reviewer($s, 'plan');
    return ['state' => 'submitted', 'reviewer' => mam_lp_reviewer_words()];
}

function mam_lp_withdraw(int $me, int $sessionId): array {
    [$s, $row] = mam_lp_open($me, $sessionId);
    if (!$row || mam_lp_exec("UPDATE lesson_plans SET status = 'draft', updated_at = ? WHERE id = ? AND status = 'submitted'",
            [gmdate('Y-m-d H:i:s'), (int) $row['id']]) < 1) throw new RuntimeException('not_submitted');
    mam_lp_event((int) $row['id'], $me, 'withdrawn');
    mam_audit('lesson_plan_withdraw', 'lesson_plans', (int) $row['id'], []);
    return ['state' => 'draft'];
}

/** Change an approved plan: it goes back to draft, and the reason is on the record. */
function mam_lp_reopen(int $me, int $sessionId, string $reason): array {
    [$s, $row] = mam_lp_open($me, $sessionId);
    $reason = trim($reason);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('reason_required');
    if (mam_lp_end($s) <= time()) throw new RuntimeException('ended');
    if (!$row || mam_lp_exec("UPDATE lesson_plans SET status = 'draft', updated_at = ? WHERE id = ? AND status = 'approved'",
            [gmdate('Y-m-d H:i:s'), (int) $row['id']]) < 1) throw new RuntimeException('not_approved');
    mam_lp_event((int) $row['id'], $me, 'reopened', $reason);
    mam_audit('lesson_plan_reopen', 'lesson_plans', (int) $row['id'], []);
    return ['state' => 'draft'];
}

/**
 * After the class: how far each objective got, a note for every family in the
 * class, and a private note. Every objective needs an answer and the private
 * note needs a line ("how it went"). A plan that was never written is logged
 * against the objectives sent with the log.
 */
function mam_lp_log(int $me, int $sessionId, array $in): array {
    [$s, $row, $state] = mam_lp_open($me, $sessionId);
    if (mam_lp_end($s) > time()) throw new RuntimeException('not_ended');
    if ($state !== 'unlogged') throw new RuntimeException('already_logged');
    $c = $row && in_array((string) $row['status'], ['submitted', 'approved'], true) ? mam_lp_content($s, $row) : mam_lp_clean($in['plan'] ?? $in);
    if (!$c['objectives']) throw new InvalidArgumentException('needs_objective');
    $cover = [];
    foreach ($c['objectives'] as $i => $o) {
        $v = (string) (($in['coverage'] ?? [])[$i] ?? '');
        if (!in_array($v, MAM_LP_COVER, true)) throw new InvalidArgumentException('coverage_missing');
        $cover[$i] = $v;
    }
    $private = trim((string) ($in['private_note'] ?? ''));
    if (mb_strlen($private) < 3) throw new InvalidArgumentException('note_required');
    $family = mb_substr(trim((string) ($in['family_note'] ?? '')), 0, 8000);
    $screen = $family !== '' ? mam_space_screen($family) : ['hold' => null, 'safeguarding' => false];

    $row = $row ?: mam_lp_ensure($s, $me);
    if (in_array((string) $row['status'], ['draft', 'changes'], true)) mam_lp_write_content((int) $row['id'], $c);
    $n = mam_lp_exec("UPDATE lesson_plans SET status = 'taught', coverage_json = ?, logged_at = ?, family_note_hold = ?, updated_at = ?
                       WHERE id = ? AND status NOT IN ('taught','signed')",
        [json_encode($cover), gmdate('Y-m-d H:i:s'), $screen['hold'], gmdate('Y-m-d H:i:s'), (int) $row['id']]);
    if ($n < 1) throw new RuntimeException('already_logged');
    // Families read lesson_notes; a held note waits for the office (published at sign-off).
    mam_db_update('class_sessions', ['private_notes' => mb_substr($private, 0, 8000),
        'lesson_notes' => $screen['hold'] === null && $family !== '' ? $family : ($screen['hold'] === null ? null : $s['lesson_notes'])],
        ['id' => $sessionId]);
    if ($screen['hold'] !== null) {
        // The words wait on the plan's history for the office; sign-off publishes them.
        mam_lp_event((int) $row['id'], $me, 'logged', 'Family note held: ' . $screen['hold'] . "\n" . $family);
        if (!empty($screen['safeguarding'])) mam_sg_auto(null, 'session', $sessionId, 'wellbeing', 'Words in a lesson log meant for families were held for you to read.');
    } else {
        $yes = count(array_filter($cover, static fn ($v) => $v === 'yes'));
        mam_lp_event((int) $row['id'], $me, 'logged', $yes . ' of ' . count($cover) . ' objectives covered');
    }
    mam_audit('lesson_plan_log', 'lesson_plans', (int) $row['id'], ['session' => $sessionId, 'held' => $screen['hold'] !== null]);
    mam_lp_tell_reviewer($s, 'log');
    return ['state' => 'taught', 'held' => $screen['hold'],
            'names' => $family !== '' && $screen['hold'] === null && function_exists('mam_lesson_note_names') ? mam_lesson_note_names($sessionId, $family) : []];
}

/* ── The office ───────────────────────────────────────────────────────────── */

/** Approve, or ask for changes (with a note the teacher reads). Never the author. */
function mam_lp_decide(int $planId, string $decision, int $by, string $note = ''): void {
    if (!in_array($decision, ['approve', 'changes'], true)) throw new InvalidArgumentException('bad_decision');
    $row = mam_db_row('SELECT * FROM lesson_plans WHERE id = ?', [$planId]);
    if (!$row) throw new RuntimeException('not_found');
    if ($by <= 0) throw new RuntimeException('needs_named_person');
    if ((int) $row['author_id'] === $by) throw new RuntimeException('own_plan');
    $note = trim($note);
    if ($decision === 'changes' && mb_strlen($note) < 3) throw new InvalidArgumentException('reason_required');
    $to = $decision === 'approve' ? 'approved' : 'changes';
    $n = mam_lp_exec("UPDATE lesson_plans SET status = ?, review_note = ?, decided_by = ?, decided_at = ?, updated_at = ?
                       WHERE id = ? AND status = 'submitted'",
        [$to, $note !== '' ? mb_substr($note, 0, MAM_LP_TEXT_MAX) : null, $by, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), $planId]);
    if ($n < 1) throw new RuntimeException('not_submitted');
    mam_lp_event($planId, $by, $to === 'approved' ? 'approved' : 'changes', $note);
    mam_audit('lesson_plan_' . $to, 'lesson_plans', $planId, []);
    mam_lp_tell_teacher($row, $to === 'approved' ? 'Plan approved' : 'Changes asked on your plan', $note);
}

/** Sign the log off, or ask for more (back to unlogged, with a note). */
function mam_lp_signoff(int $planId, string $decision, int $by, string $note = ''): void {
    if (!in_array($decision, ['sign', 'more'], true)) throw new InvalidArgumentException('bad_decision');
    $row = mam_db_row('SELECT * FROM lesson_plans WHERE id = ?', [$planId]);
    if (!$row) throw new RuntimeException('not_found');
    if ($by <= 0) throw new RuntimeException('needs_named_person');
    if ((int) $row['author_id'] === $by) throw new RuntimeException('own_plan');
    $note = trim($note);
    if ($decision === 'more' && mb_strlen($note) < 3) throw new InvalidArgumentException('reason_required');
    $now = gmdate('Y-m-d H:i:s');
    $n = $decision === 'sign'
        ? mam_lp_exec("UPDATE lesson_plans SET status = 'signed', signed_by = ?, signed_at = ?, updated_at = ? WHERE id = ? AND status = 'taught'",
            [$by, $now, $now, $planId])
        : mam_lp_exec("UPDATE lesson_plans SET status = 'approved', review_note = ?, logged_at = NULL, updated_at = ? WHERE id = ? AND status = 'taught'",
            [mb_substr($note, 0, MAM_LP_TEXT_MAX), $now, $planId]);
    if ($n < 1) throw new RuntimeException('not_logged');
    // A family note held at logging is published once the office has signed it off.
    if ($decision === 'sign' && $row['family_note_hold'] !== null) {
        $held = mam_db_row("SELECT note FROM lesson_plan_events WHERE plan_id = ? AND what = 'logged' ORDER BY id DESC LIMIT 1", [$planId]);
        $txt = $held ? (string) preg_replace('/^Family note held:[^\n]*\n/', '', (string) $held['note']) : '';
        if ($txt !== '') mam_db_update('class_sessions', ['lesson_notes' => $txt], ['id' => (int) $row['session_id']]);
        mam_db_update('lesson_plans', ['family_note_hold' => null], ['id' => $planId]);
    }
    mam_lp_event($planId, $by, $decision === 'sign' ? 'signed' : 'more', $note);
    mam_audit('lesson_plan_' . ($decision === 'sign' ? 'signed' : 'more'), 'lesson_plans', $planId, []);
    mam_lp_tell_teacher($row, $decision === 'sign' ? 'Lesson log signed off' : 'More asked on your lesson log', $note);
}

/** The office's queue: plans waiting for review and logs waiting for sign-off. */
function mam_lp_queue(): array {
    $rows = mam_db_all(
        "SELECT lp.*, cs.scheduled_at, cs.duration_min, cs.room, cs.title AS session_title, cs.lesson_notes, cs.private_notes,
                co.title AS cohort_title, co.course_id, co.level_id, co.starts_on, c.name AS course_name, u.name AS author_name
           FROM lesson_plans lp JOIN class_sessions cs ON cs.id = lp.session_id
           JOIN cohorts co ON co.id = cs.cohort_id LEFT JOIN courses c ON c.id = co.course_id
           LEFT JOIN users u ON u.id = lp.author_id
          WHERE lp.status IN ('submitted','taught') ORDER BY cs.scheduled_at, lp.id");
    return array_map(static function ($r) {
        $c = mam_lp_content($r, $r);
        return ['id' => (int) $r['id'], 'session_id' => (int) $r['session_id'], 'kind' => $r['status'] === 'submitted' ? 'plan' : 'log',
            'class' => (string) $r['cohort_title'], 'at' => (string) $r['scheduled_at'], 'room' => (string) ($r['room'] ?? ''),
            'teacher' => (string) ($r['author_name'] ?? ''), 'author_id' => (int) $r['author_id'],
            'week' => mam_lp_week($r), 'topic' => mam_lp_topic($r), 'plan' => $c,
            'coverage' => mam_lp_json($r['coverage_json']), 'private_note' => (string) ($r['private_notes'] ?? ''),
            'family_note' => (string) ($r['lesson_notes'] ?? ''), 'family_held' => $r['family_note_hold']];
    }, $rows);
}

/* ── Telling people ───────────────────────────────────────────────────────── */

function mam_lp_tell_reviewer(array $s, string $kind): void {
    $r = mam_lp_reviewer();
    if (!$r || !function_exists('mam_notify')) return;
    try {
        mam_notify($r['id'], 'lesson_plan.' . $kind, ($kind === 'plan' ? 'Lesson plan to review · ' : 'Lesson log to sign off · ') . $s['cohort_title'],
            null, '/admin/console.php?v=curriculum#lesson-plans');
    } catch (\Throwable $e) { mam_log('error', 'lp_notify_failed', ['err' => $e->getMessage()]); }
}

function mam_lp_tell_teacher(array $row, string $title, string $note): void {
    if (empty($row['author_id']) || !function_exists('mam_notify')) return;
    try {
        $s = mam_lp_session((int) $row['session_id']);
        mam_notify((int) $row['author_id'], 'lesson_plan.reviewed', $title . ($s ? ' · ' . $s['cohort_title'] : ''),
            $note !== '' ? $note : null, '/portal/instructor/v3.html#plan/' . (int) $row['session_id']);
    } catch (\Throwable $e) { mam_log('error', 'lp_notify_failed', ['err' => $e->getMessage()]); }
}

/* ── The teacher's lists ──────────────────────────────────────────────────── */

/** This teacher's sessions from two weeks ago to two weeks ahead, with their plan states. */
function mam_lp_sessions(int $me, int $daysBack = 14, int $daysAhead = 14, ?int $now = null): array {
    $now ??= time();
    $from = mam_session_wall($now - $daysBack * 86400);
    $to   = mam_session_wall($now + $daysAhead * 86400);
    [$tw, $ta] = mam_teaching_session_sql('cs', $me);
    $rows = mam_db_all(
        "SELECT cs.*, co.title AS cohort_title, co.course_id, co.level_id, co.starts_on, c.name AS course_name,
                lp.id AS plan_id, lp.status AS plan_status, lp.review_note AS plan_review
           FROM class_sessions cs JOIN cohorts co ON co.id = cs.cohort_id
           LEFT JOIN courses c ON c.id = co.course_id
           LEFT JOIN lesson_plans lp ON lp.session_id = cs.id
          WHERE $tw AND cs.status <> 'cancelled' AND cs.scheduled_at >= ? AND cs.scheduled_at <= ?
          ORDER BY cs.scheduled_at, cs.id", array_merge($ta, [$from, $to]));
    $out = [];
    foreach ($rows as $r) {
        $row = $r['plan_id'] ? ['status' => $r['plan_status']] : null;
        $state = mam_lp_state($r, $row, $now);
        $out[] = ['session_id' => (int) $r['id'], 'class' => (string) $r['cohort_title'], 'at' => (string) $r['scheduled_at'],
            'duration_min' => (int) ($r['duration_min'] ?? 60), 'room' => (string) ($r['room'] ?? ''), 'mode' => (string) ($r['mode'] ?? ''),
            'week' => mam_lp_week($r), 'topic' => mam_lp_topic($r), 'state' => $state, 'chip' => mam_lp_chip($state),
            'ended' => mam_lp_end($r) <= $now, 'start' => mam_lp_start($r), 'required' => mam_lp_required_for($r),
            'review_note' => $state === 'changes' ? (string) ($r['plan_review'] ?? '') : ''];
    }
    return $out;
}

/** The Lesson plans screen: four tabs and their rows. */
function mam_lp_list(int $me, ?int $now = null): array {
    $now ??= time();
    // Whole weeks: from the Monday two weeks back to the Sunday two weeks ahead (Lagos days).
    $today = new DateTimeImmutable(mam_session_wall($now));
    $dow = (int) $today->format('N');
    $back = 14 + $dow - 1; $ahead = 14 + 7 - $dow;
    $all = mam_lp_sessions($me, $back + 1, $ahead + 1, $now);
    $lo = $today->modify('-' . $back . ' days')->format('Y-m-d'); $hi = $today->modify('+' . $ahead . ' days')->format('Y-m-d');
    $all = array_values(array_filter($all, static fn ($r) => substr($r['at'], 0, 10) >= $lo && substr($r['at'], 0, 10) <= $hi));
    $tabs = [
        'todo'   => array_values(array_filter($all, static fn ($r) => !$r['ended'] && in_array($r['state'], ['none', 'draft', 'changes'], true))),
        'log'    => array_values(array_filter($all, static fn ($r) => $r['ended'] && $r['state'] === 'unlogged' && $r['required'])),
        'review' => array_values(array_filter($all, static fn ($r) => in_array($r['state'], ['submitted', 'taught'], true))),
        'done'   => array_values(array_filter($all, static fn ($r) => in_array($r['state'], ['approved', 'signed'], true))),
    ];
    return ['tabs' => $tabs, 'reviewer' => mam_lp_reviewer_words(), 'required_since' => mam_lp_required_since()];
}

/**
 * Today's tasks: a class in the next seven days whose plan is not with the
 * office, and a class that ended without a log. Only where plans are required.
 * Overdue = a log more than two days late. Est. minutes: write 15, change 5, log 3.
 */
function mam_lp_tasks(int $me, ?int $now = null): array {
    $now ??= time();
    if (mam_lp_required_since() === null) return [];
    $out = [];
    foreach (mam_lp_sessions($me, 14, 7, $now) as $r) {
        if (!$r['required']) continue;
        $day = (new DateTimeImmutable('@' . $r['start']))->setTimezone(new DateTimeZone('Africa/Lagos'))->format('D j');
        if (!$r['ended'] && in_array($r['state'], ['none', 'draft', 'changes'], true)) {
            $out[] = ['kind' => 'plan', 'session_id' => $r['session_id'],
                'label' => ($r['state'] === 'changes' ? 'Make the changes to ' : 'Plan ') . $r['class'] . ' · ' . $day,
                'detail' => $r['state'] === 'changes' ? ($r['review_note'] !== '' ? $r['review_note'] : 'The office asked for changes') : ($r['week'] ? 'Week ' . $r['week'] . ': ' : '') . $r['topic'],
                'est_min' => $r['state'] === 'changes' ? 5 : 15, 'overdue' => false, 'due' => $r['start']];
        } elseif ($r['ended'] && $r['state'] === 'unlogged') {
            $end = $r['start'] + 60 * $r['duration_min'];
            $out[] = ['kind' => 'log', 'session_id' => $r['session_id'], 'label' => 'Log ' . $r['class'] . ' · ' . $day,
                'detail' => 'What was covered, in a minute', 'est_min' => 3, 'overdue' => $now - $end > 2 * 86400, 'due' => $end];
        }
    }
    usort($out, static fn ($a, $b) => [$b['overdue'], $a['due']] <=> [$a['overdue'], $b['due']]);
    return $out;
}

/** The readiness line on Today's class card. */
function mam_lp_readiness(int $sessionId): ?array {
    $s = mam_lp_session($sessionId);
    if (!$s) return null;
    $state = mam_lp_state($s, mam_lp_row($sessionId));
    if ($state === 'approved') return ['ok' => true, 'label' => 'Plan approved'];
    if ($state === 'submitted') return ['ok' => true, 'label' => 'Plan with the reviewer'];
    if (in_array($state, ['taught', 'signed', 'unlogged'], true)) return null;
    if (!mam_lp_required_for($s)) return null;
    return ['ok' => false, 'label' => $state === 'changes' ? 'Plan needs changes' : 'Plan not written'];
}
