<?php
/**
 * What goes on in an online class, and who is accountable for it
 * (schema v122: live_events widened, live_chat, live_class_summaries).
 * HANDOFF §4z20 item 2 — "upgrade the features and accountability" and "we
 * also need to know what goes on in the class".
 *
 * live-classes.php puts people in the call and works out attendance; this file
 * keeps the CLASS RECORD:
 *   · a timeline — the room opening, joins and leaves, hands raised, screen
 *     shares, recording, the lobby (knocks, admitted, refused), moderator
 *     actions (mute everyone, remove), breakout rooms, connection-quality drops,
 *     an observer joining, chat. Reported by the class page through Jitsi's own
 *     events; the person reporting is the signed-in user, and only a moderator's
 *     page may report a moderator's action;
 *   · public chat, screened as it is posted (mam_space_screen): words that read
 *     as a child at risk go to the safeguarding officer, contact details are
 *     held. Private chat is always off. Chat is OFF in a class with children
 *     unless the academy turns it on (`live_chat_minors`);
 *   · a summary per class — FACTS, never a score: when the teacher arrived and
 *     left, late start / early end / no-show, how many students came of how
 *     many expected, adults present (one adult alone with children is flagged),
 *     hands, shares, whether it was recorded, chat held, observers, connection
 *     drops, and whether the post-class note was written by its deadline;
 *   · the teacher's clock-in, filled from the call when they did not clock in by
 *     hand (a person's own clock-in is never overwritten). A late start goes
 *     through mam_accountability_charge(), which is gated inside and off by
 *     default — this file never charges anybody itself;
 *   · two views: the full record for admins and the safeguarding officer (and a
 *     teacher's own classes, without the words of a held message), and a
 *     FAMILY-SAFE summary for a student or guardian — that child's own
 *     attendance and what the class covered, with no other child's name, no
 *     chat and no poll answers.
 *
 * Observing is VISIBLE: an observer joins under their own name marked
 * "(Observer)", with the camera and microphone off, and the joining is on the
 * timeline. There is no hidden monitoring.
 *
 * Recording and transcription need the academy's switch AND a recorded yes to
 * media consent from every child enrolled in the class (mam_live_capture_ok).
 */
declare(strict_types=1);

/** What a class page may report, and whose page may report it. */
/** The connection reasons a student's page may report; anything else is dropped. */
const MAM_LIVE_QUALITY_REASONS = ['connection failed', 'connection interrupted', 'reconnected', 'poor connection', 'camera error', 'microphone error'];
/** Events one student's page may add to one class. */
const MAM_LIVE_STUDENT_EVENT_CAP = 120;
const MAM_LIVE_PAGE_KINDS = [
    'hand_up' => 'self', 'hand_down' => 'self', 'share_on' => 'self', 'share_off' => 'self', 'quality' => 'self',
    'rec_on' => 'moderator', 'rec_off' => 'moderator', 'mute_all' => 'moderator', 'removed' => 'moderator',
    'knock' => 'moderator', 'admitted' => 'moderator', 'denied' => 'moderator',
    'lobby_on' => 'moderator', 'lobby_off' => 'moderator', 'breakout' => 'moderator',
];
const MAM_LIVE_KIND_WORDS = [
    'opened' => 'opened the class page', 'joined' => 'joined the call', 'left' => 'left the call',
    'hand_up' => 'raised a hand', 'hand_down' => 'lowered a hand', 'share_on' => 'started sharing a screen',
    'share_off' => 'stopped sharing a screen', 'rec_on' => 'started recording', 'rec_off' => 'stopped recording',
    'mute_all' => 'muted everyone', 'removed' => 'removed someone from the call', 'knock' => 'was told someone is waiting in the lobby',
    'admitted' => 'let someone in from the lobby', 'denied' => 'turned someone away from the lobby',
    'lobby_on' => 'turned the lobby on', 'lobby_off' => 'turned the lobby off', 'breakout' => 'changed the breakout rooms',
    'quality' => 'had a poor connection', 'observer' => 'joined as an observer', 'chat' => 'wrote in the chat',
];
const MAM_LIVE_NOTE_HOURS = 2;        // the post-class note is due with the progress reports
const MAM_LIVE_LATE_START_MIN = 5;    // a teacher arriving later than this is a late start
const MAM_LIVE_EARLY_END_MIN = 10;    // and leaving this much before the end is an early end

/* ─── Small helpers ──────────────────────────────────────────────────────── */

/** A session's start as an ISO instant (its stored time is Lagos wall-clock), or null. */
function mam_live_iso(array $sess): ?string {
    $ts = !empty($sess['scheduled_at']) ? mam_session_ts((string) $sess['scheduled_at']) : null;
    return $ts ? gmdate('c', (int) $ts) : null;
}

function mam_live_is_dso(array $user): bool {
    $d = function_exists('mam_vetting_dso') ? mam_vetting_dso() : null;
    return $d && (int) $d['id'] === (int) $user['id'];
}

/** Every student actively enrolled in the session's class. */
function mam_live_enrolled(array $sess): array {
    if (empty($sess['cohort_id'])) return [];
    return array_map('intval', array_column(mam_db_all(
        "SELECT DISTINCT student_id FROM course_enrollments WHERE cohort_id = ? AND status IN ('active','completed')", [(int) $sess['cohort_id']]), 'student_id'));
}

/** A child, or a learner of unknown age — unknown counts as a child, as everywhere else. */
function mam_live_is_minor(int $studentId): bool {
    $r = mam_db_row('SELECT c.dob FROM users u LEFT JOIN customers c ON c.id = u.customer_id WHERE u.id = ?', [$studentId]);
    $dob = trim((string) ($r['dob'] ?? ''));
    if ($dob === '' || !strtotime($dob)) return true;
    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : gmdate('Y-m-d');
    return (new DateTime($dob))->diff(new DateTime($today))->y < 18;
}

/**
 * May this class be recorded (or transcribed)? The academy's switch, and a
 * recorded yes to media consent from EVERY child enrolled. One child without it
 * and nothing is captured — a recording cannot leave one child out.
 */
function mam_live_capture_ok(array $sess, string $what = 'recording'): bool {
    $key = $what === 'transcription' ? 'live_transcription_enabled' : 'live_recording_enabled';
    if ((string) mam_setting_or_default($key, '0') !== '1') return false;
    foreach (mam_live_enrolled($sess) as $sid) {
        if (mam_live_is_minor($sid) && !mam_consent_allows($sid, 'media')) return false;
    }
    return true;
}

/*
 * Students' chat and screen sharing: the academy's default, and each CLASS's
 * choice over it (schema v125). The safest answer is the default everywhere —
 * chat off where a child is in the class, students never share — and a class's
 * lead (or an admin) may turn either on for THAT class, on purpose, audited.
 * What no choice can change: private chat does not exist, every message is
 * screened (mam_space_screen) and a safeguarding word reaches the officer,
 * children still wait for their teacher, and a moderator can stop a share.
 */
const MAM_LIVE_CLASS_CHOICES = ['default', 'on', 'off'];

/** A class's stored choice for 'chat' or 'share': 'default' (follow the academy), 'on' or 'off'. */
function mam_live_class_choice(?int $cohortId, string $what): string {
    if (!$cohortId) return 'default';
    $col = $what === 'share' ? 'live_share' : 'live_chat';
    try { $v = (string) (mam_db_row("SELECT $col AS v FROM cohorts WHERE id = ?", [$cohortId])['v'] ?? ''); }
    catch (Throwable $e) { return 'default'; }   // before v125
    return in_array($v, ['on', 'off'], true) ? $v : 'default';
}

/** Is chat on for this class? The class's choice first; otherwise off where a child is in it, unless the academy chose otherwise. */
function mam_live_chat_on(array $sess): bool {
    $choice = mam_live_class_choice(!empty($sess['cohort_id']) ? (int) $sess['cohort_id'] : null, 'chat');
    if ($choice !== 'default') return $choice === 'on';
    $minors = function_exists('mam_vetting_cohort_has_minor') && !empty($sess['cohort_id']) ? mam_vetting_cohort_has_minor((int) $sess['cohort_id']) : true;
    return !$minors || (string) mam_setting_or_default('live_chat_minors', '0') === '1';
}

/** May STUDENTS share their screen in this class? The class's choice first, then the academy's (off). Staff always may. */
function mam_live_student_share_on(array $sess): bool {
    $choice = mam_live_class_choice(!empty($sess['cohort_id']) ? (int) $sess['cohort_id'] : null, 'share');
    if ($choice !== 'default') return $choice === 'on';
    return (string) mam_setting_or_default('live_screenshare_students', '0') === '1';
}

/** What a class's teacher sees: each choice, what it means today, and the academy default it overrides. */
function mam_live_class_prefs(int $cohortId): array {
    $sess = ['cohort_id' => $cohortId];
    $minors = function_exists('mam_vetting_cohort_has_minor') ? mam_vetting_cohort_has_minor($cohortId) : true;
    $academyChat = !$minors || (string) mam_setting_or_default('live_chat_minors', '0') === '1';
    $academyShare = (string) mam_setting_or_default('live_screenshare_students', '0') === '1';
    return [
        'chat' => mam_live_class_choice($cohortId, 'chat'), 'share' => mam_live_class_choice($cohortId, 'share'),
        'chat_on' => mam_live_chat_on($sess), 'share_on' => mam_live_student_share_on($sess),
        'academy_chat' => $academyChat, 'academy_share' => $academyShare, 'minors' => $minors,
        'rule' => 'Private messages never exist. Every chat message is screened, and anything worrying goes to the safeguarding officer. You can stop a student\'s share from the call.',
    ];
}

/**
 * Set a class's choices. Only the class's lead or assistant, or an admin —
 * never a one-session cover. Audited from → to. Returns the new prefs.
 */
function mam_live_class_prefs_set(int $cohortId, int $by, string $chat, string $share, bool $isAdmin = false): array {
    if (!in_array($chat, MAM_LIVE_CLASS_CHOICES, true) || !in_array($share, MAM_LIVE_CLASS_CHOICES, true)) throw new InvalidArgumentException('invalid_choice');
    if (!mam_db_row('SELECT id FROM cohorts WHERE id = ?', [$cohortId])) throw new RuntimeException('not_found');
    if (!$isAdmin && !in_array(mam_teaching_role($by, $cohortId), ['lead', 'assistant'], true)) throw new RuntimeException('not_your_class');
    $before = ['chat' => mam_live_class_choice($cohortId, 'chat'), 'share' => mam_live_class_choice($cohortId, 'share')];
    mam_db_update('cohorts', ['live_chat' => $chat === 'default' ? null : $chat, 'live_share' => $share === 'default' ? null : $share], ['id' => $cohortId]);
    if ($before !== ['chat' => $chat, 'share' => $share] && function_exists('mam_audit')) {
        mam_audit('live_class_prefs', 'cohort', $cohortId, ['by' => $by, 'from' => $before, 'to' => ['chat' => $chat, 'share' => $share]]);
    }
    return mam_live_class_prefs($cohortId);
}

/* ─── What the class page reports ───────────────────────────────────────── */

/** Only these keys, short, ever reach the record from a page. */
function mam_live_clean_data(array $d): array {
    $out = [];
    foreach (['name' => 80, 'reason' => 80, 'mode' => 20] as $k => $len) {
        if (isset($d[$k]) && is_scalar($d[$k])) $out[$k] = mb_substr(trim((string) $d[$k]), 0, $len);
    }
    if (isset($d['count']) && is_numeric($d['count'])) $out['count'] = max(0, min(500, (int) $d['count']));
    return $out;
}

/**
 * One thing the class page saw. Throws RuntimeException('not_yours' |
 * 'bad_kind' | 'moderator_only'). Returns false for a duplicate or out of window.
 */
function mam_live_page_event(int $sid, array $user, string $kind, array $data = [], ?int $now = null): bool {
    $now ??= time();
    $sess = mam_live_session($sid);
    if (!$sess) throw new RuntimeException('not_found');
    $role = mam_live_role($sess, $user);
    if (!$role) throw new RuntimeException('not_yours');
    $who = MAM_LIVE_PAGE_KINDS[$kind] ?? null;
    if ($who === null) throw new RuntimeException('bad_kind');
    if ($who === 'moderator' && $role === 'student') throw new RuntimeException('moderator_only');
    [$open, $close] = mam_live_window($sess);
    if ($now < $open - 3600 || $now > $close + 600) return false;
    $clean = mam_live_clean_data($data);
    if ($role === 'student') {
        // Free text from a child reaching staff unscreened is a channel around
        // the chat rules. A student's own events keep a reason only from a
        // fixed list, and nothing else.
        $clean = isset($clean['reason']) && in_array($clean['reason'], MAM_LIVE_QUALITY_REASONS, true) ? ['reason' => $clean['reason']] : [];
        // And a page cannot flood the timeline (or inflate the hand count).
        $n = (int) (mam_db_row('SELECT COUNT(*) AS n FROM live_events WHERE session_id = ? AND user_id = ? AND source = ?', [$sid, (int) $user['id'], 'api'])['n'] ?? 0);
        if ($n >= MAM_LIVE_STUDENT_EVENT_CAP) return false;
    }
    $raw = $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE) : '';
    // A connection drop is counted at most once in five minutes per person —
    // measured from the last one, not by clock buckets (a bucket boundary let
    // two drops thirty seconds apart both count).
    if ($kind === 'quality' && mam_db_row("SELECT 1 FROM live_events WHERE session_id = ? AND user_id = ? AND kind = 'quality' AND at > ? AND at <= ?",
            [$sid, (int) $user['id'], gmdate('Y-m-d H:i:s', $now - 300), gmdate('Y-m-d H:i:s', $now)])) return false;
    $bucket = gmdate('YmdHis', $now);
    $idem = 'pg:' . $kind . ':' . $sid . ':' . (int) $user['id'] . ':' . $bucket . ':' . substr(hash('sha256', $raw), 0, 12);
    return mam_live_event($sid, (int) $user['id'], $kind, $now, 'api', $idem, $raw);
}

/**
 * Public chat, screened. Returns ['held' => ?string, 'id' => int]. Throws
 * RuntimeException('chat_off' | 'not_yours' | 'empty').
 *
 * ⚠️ Jitsi has already shown the message in the call by the time the page
 * sends it here: screening cannot unsay it. What it does is put it in front of
 * the safeguarding officer and keep the record — which is why chat is OFF in a
 * class with children unless the academy turns it on.
 */
function mam_live_chat_post(int $sid, array $user, string $text, ?int $now = null): array {
    $now ??= time();
    $sess = mam_live_session($sid);
    if (!$sess) throw new RuntimeException('not_found');
    $role = mam_live_role($sess, $user);
    if (!$role) throw new RuntimeException('not_yours');
    if (!mam_live_chat_on($sess)) throw new RuntimeException('chat_off');
    $text = trim(mb_substr($text, 0, 1000));
    if ($text === '') throw new RuntimeException('empty');
    $screen = mam_space_screen($text);
    $held = $screen['hold'] ?? null;
    $concern = null;
    if (!empty($screen['safeguarding']) && function_exists('mam_sg_auto')) {
        $about = $role === 'student' ? (int) $user['id'] : null;
        $concern = mam_sg_auto($about, 'session', $sid, 'wellbeing', 'Words in a live class chat were held for you to read.');
    }
    $id = (int) mam_db_insert('live_chat', ['session_id' => $sid, 'user_id' => (int) $user['id'], 'body' => $text,
        'held' => $held, 'concern_id' => $concern, 'at' => gmdate('Y-m-d H:i:s', $now)]);
    // The timeline says a message was written, and whether it was held — never the words.
    mam_live_event($sid, (int) $user['id'], 'chat', $now, 'api', 'chat:' . $id, $held ? '{"held":true}' : '');
    return ['held' => $held, 'id' => $id];
}

/* ─── The summary: facts per class ─────────────────────────────────────── */

/**
 * Work out the class's summary and store it (upsert). Also fills the teacher's
 * clock-in from the call when they did not clock in by hand. Never throws for a
 * missing piece; throws RuntimeException('not_found') for no session.
 */
function mam_live_summarise(int $sid, ?int $now = null): array {
    $now ??= time();
    $sess = mam_live_session($sid);
    if (!$sess) throw new RuntimeException('not_found');
    [, , $start, $len] = mam_live_window($sess);
    $end = $start + $len * 60;
    $teacherFirst = null; $teacherLast = null; $teacherMins = 0; $teacherId = null;
    $present = 0; $adults = 0;
    foreach (mam_live_intervals($sid) as $uid => $iv) {
        if (!$iv) continue;
        $u = mam_db_row('SELECT * FROM users WHERE id = ?', [$uid]);
        if (!$u) continue;
        $role = mam_live_role($sess, $u, $start);
        if ($role === null) continue;   // not counted as an adult present, nor as a student
        $secs = 0; foreach ($iv as [$a, $b]) $secs += max(0, $b - $a);
        $mins = (int) round($secs / 60);
        if ($role === 'student') { if ($mins >= 3) $present++; continue; }
        if ($mins >= 5) $adults++;
        if ($role === 'teacher') {
            $f = $iv[0][0]; $l = $iv[count($iv) - 1][1];
            if ($teacherFirst === null || $f < $teacherFirst) { $teacherFirst = $f; $teacherId = $uid; }
            $teacherLast = max((int) $teacherLast, $l);
            $teacherMins += $mins;
        }
    }
    $count = static fn(string $kind) => (int) (mam_db_row('SELECT COUNT(*) AS n FROM live_events WHERE session_id = ? AND kind = ?', [$sid, $kind])['n'] ?? 0);
    $minors = function_exists('mam_vetting_cohort_has_minor') && !empty($sess['cohort_id']) ? mam_vetting_cohort_has_minor((int) $sess['cohort_id']) : true;
    $note = trim((string) ($sess['lesson_notes'] ?? '')) !== '' || trim((string) ($sess['topics'] ?? '')) !== '';
    $chat = mam_db_row('SELECT COUNT(*) AS n, SUM(CASE WHEN held IS NOT NULL THEN 1 ELSE 0 END) AS h FROM live_chat WHERE session_id = ?', [$sid]) ?: [];
    $row = [
        'teacher_id' => $teacherId, 'teacher_first_at' => $teacherFirst ? gmdate('Y-m-d H:i:s', $teacherFirst) : null,
        'teacher_minutes' => $teacherMins,
        'late_start_min' => $teacherFirst ? max(0, (int) floor(($teacherFirst - $start) / 60)) : 0,
        'early_end_min' => $teacherLast && $teacherLast < $end ? (int) floor(($end - $teacherLast) / 60) : 0,
        'no_show' => $teacherFirst ? 0 : 1,
        'students_expected' => count(mam_live_enrolled($sess)), 'students_present' => $present, 'adults' => $adults,
        'single_adult' => $minors && $present > 0 && $adults < 2 ? 1 : 0,
        'hands' => $count('hand_up'), 'shares' => $count('share_on'), 'recorded' => $count('rec_on') > 0 ? 1 : 0,
        'chat_messages' => (int) ($chat['n'] ?? 0), 'chat_held' => (int) ($chat['h'] ?? 0),
        'observers' => (int) (mam_db_row("SELECT COUNT(DISTINCT user_id) AS n FROM live_events WHERE session_id = ? AND kind = 'observer'", [$sid])['n'] ?? 0),
        'quality_drops' => $count('quality'),
        'note_due_at' => gmdate('Y-m-d H:i:s', $end + MAM_LIVE_NOTE_HOURS * 3600), 'note_written' => $note ? 1 : 0,
        'computed_at' => gmdate('Y-m-d H:i:s', $now),
    ];
    if (mam_db_row('SELECT 1 FROM live_class_summaries WHERE session_id = ?', [$sid])) mam_db_update('live_class_summaries', $row, ['session_id' => $sid]);
    else mam_db_insert('live_class_summaries', $row + ['session_id' => $sid]);

    // The teacher's clock from the call — only where they did not clock in themselves.
    // Only once the class is over: a register run mid-class used to write the
    // clock-out as "now" and then never correct it. A row the call wrote
    // (source 'live') is recomputed; a row the teacher wrote is never touched.
    if ($teacherId && $teacherFirst && $now >= $end) {
        $have = mam_db_row('SELECT * FROM instructor_clockins WHERE session_id = ? AND instructor_id = ?', [$sid, $teacherId]);
        $first = !$have || !$have['clock_in_at'];
        if ($first || (string) ($have['source'] ?? '') === 'live') {
            $grace = (int) (function_exists('mam_meeting_config') ? (mam_meeting_config()['clockin_grace_min'] ?? 5) : 5);
            $late = $row['late_start_min'] > $grace;
            $fields = ['clock_in_at' => gmdate('Y-m-d H:i:s', $teacherFirst), 'clock_out_at' => gmdate('Y-m-d H:i:s', (int) $teacherLast),
                       'status' => $late ? 'late' : 'present', 'minutes_late' => $late ? $row['late_start_min'] : 0, 'source' => 'live'];
            if ($have) mam_db_update('instructor_clockins', $fields, ['id' => (int) $have['id']]);
            else mam_db_insert('instructor_clockins', $fields + ['session_id' => $sid, 'instructor_id' => $teacherId]);
            if ($first) {
                mam_audit('instructor_clock_from_call', 'class_session', $sid, ['instructor' => $teacherId, 'late' => $row['late_start_min']]);
                // Gated inside, off by default, and separate from the student gate (CLAUDE.md gotcha #11). Once.
                if ($late && function_exists('mam_accountability_charge')) mam_accountability_charge('instructor', $teacherId, $sid, 'instructor_late', $row['late_start_min']);
            }
        }
    }
    return $row + ['session_id' => $sid];
}

/** Why a summary is worth an admin's attention — the console's exception filters. */
function mam_live_flags(array $s, ?int $now = null): array {
    $now ??= time();
    $f = [];
    if ((int) $s['no_show']) $f[] = 'no_show';
    if ((int) $s['late_start_min'] > MAM_LIVE_LATE_START_MIN) $f[] = 'late_start';
    if ((int) $s['early_end_min'] > MAM_LIVE_EARLY_END_MIN) $f[] = 'early_end';
    if ((int) $s['single_adult']) $f[] = 'single_adult';
    if ((int) $s['chat_held']) $f[] = 'chat_held';
    if (!(int) $s['note_written'] && $s['note_due_at'] && strtotime($s['note_due_at'] . ' UTC') < $now) $f[] = 'note_missing';
    return $f;
}

const MAM_LIVE_FLAG_WORDS = [
    'no_show' => 'Teacher never joined', 'late_start' => 'Started late', 'early_end' => 'Ended early',
    'single_adult' => 'One adult with children', 'chat_held' => 'Chat held for the officer', 'note_missing' => 'No class note after the deadline',
];

/** The console report: classes with a flag, newest first, and the count per flag. */
function mam_live_exceptions(string $only = '', int $days = 30, ?int $now = null): array {
    $now ??= time();
    $rows = [];
    $counts = array_fill_keys(array_keys(MAM_LIVE_FLAG_WORDS), 0);
    $since = gmdate('Y-m-d H:i:s', $now - $days * 86400);
    foreach (mam_db_all('SELECT s.*, cs.title, cs.scheduled_at, cs.cohort_id, u.name AS teacher_name
                           FROM live_class_summaries s JOIN class_sessions cs ON cs.id = s.session_id
                           LEFT JOIN users u ON u.id = s.teacher_id
                          WHERE s.computed_at >= ? ORDER BY cs.scheduled_at DESC LIMIT 500', [$since]) as $s) {
        $flags = mam_live_flags($s, $now);
        foreach ($flags as $f) $counts[$f]++;
        if (!$flags || ($only !== '' && !in_array($only, $flags, true))) continue;
        $rows[] = $s + ['flags' => $flags];
    }
    return ['rows' => array_slice($rows, 0, 200), 'counts' => $counts, 'days' => $days];
}

/* ─── The two views ─────────────────────────────────────────────────────── */

/**
 * The full record. Admins and the safeguarding officer see everything; a
 * teacher sees their own class, with a held message's words replaced by the
 * fact that it was held. Throws RuntimeException('not_yours').
 */
function mam_live_record(int $sid, array $viewer): array {
    $sess = mam_live_session($sid);
    if (!$sess) throw new RuntimeException('not_found');
    $full = mam_user_has_role($viewer, 'admin') || mam_live_is_dso($viewer);
    if (!$full && mam_live_role($sess, $viewer) !== 'teacher') throw new RuntimeException('not_yours');
    $sum = mam_db_row('SELECT * FROM live_class_summaries WHERE session_id = ?', [$sid]) ?: mam_live_summarise($sid);
    $timeline = [];
    foreach (mam_db_all("SELECT e.kind, e.at, e.raw, e.source, u.name FROM live_events e LEFT JOIN users u ON u.id = e.user_id
                          WHERE e.session_id = ? AND e.kind <> 'beat' ORDER BY e.at, e.id LIMIT 2000", [$sid]) as $e) {
        $d = json_decode((string) ($e['raw'] ?? ''), true) ?: [];
        $timeline[] = ['at' => $e['at'], 'who' => (string) ($e['name'] ?? 'Someone'), 'kind' => (string) $e['kind'],
                       'what' => MAM_LIVE_KIND_WORDS[(string) $e['kind']] ?? (string) $e['kind'],
                       'detail' => array_intersect_key($d, array_flip(['name', 'reason', 'count', 'mode', 'held']))];
    }
    $chat = [];
    foreach (mam_db_all('SELECT c.*, u.name FROM live_chat c LEFT JOIN users u ON u.id = c.user_id WHERE c.session_id = ? ORDER BY c.at, c.id', [$sid]) as $c) {
        // A teacher sees THAT a message was held, in one wording for every kind
        // of hold: "held for the safeguarding officer" would tell the teacher a
        // child had raised something — and the concern may be about them.
        $chat[] = ['at' => $c['at'], 'who' => (string) ($c['name'] ?? 'Someone'),
                   'held' => $c['held'] ? ($full ? $c['held'] : 'Held.') : null,
                   'body' => $c['held'] && !$full ? null : (string) $c['body']];
    }
    $att = mam_db_all("SELECT r.display_name AS name, r.subject_type AS role, r.minutes, r.join_at, r.leave_at, sa.status
                         FROM meeting_reconciliation r LEFT JOIN session_attendance sa ON sa.session_id = r.session_id AND sa.student_id = r.subject_id
                        WHERE r.session_id = ? AND r.source = 'live' ORDER BY r.subject_type, r.display_name", [$sid]);
    // scheduled_at is Lagos wall-clock (session-time.php); the page gets the instant, so it shows the right hour anywhere.
    return ['session' => ['id' => $sid, 'title' => (string) ($sess['title'] ?: 'Class'), 'scheduled_at' => mam_live_iso($sess),
                          'minutes' => (int) ($sess['duration_min'] ?? 60), 'topics' => $sess['topics'], 'practice_set' => $sess['practice_set'] ?? null],
            'summary' => $sum, 'flags' => array_map(static fn($f) => MAM_LIVE_FLAG_WORDS[$f], mam_live_flags($sum)),
            'timeline' => $timeline, 'chat' => $chat, 'attendance' => $att, 'full' => $full];
}

/**
 * The family's view of one class for one child: did it happen, the child's own
 * attendance, and what the class covered and was set to practise. No other
 * child's name, no chat, no poll answers, no counts of anybody else.
 * $studentId is the child; the viewer is that child or a linked guardian.
 */
function mam_live_family_summary(int $sid, int $studentId, array $viewer): array {
    $sess = mam_live_session($sid);
    if (!$sess) throw new RuntimeException('not_found');
    $vid = (int) $viewer['id'];
    $ok = $vid === $studentId || (function_exists('mam_parent_can_view') && mam_parent_can_view($vid, $studentId)
        && (!function_exists('mam_parent_scope_allows') || mam_parent_scope_allows($vid, $studentId, 'attendance')));
    if (!$ok || !in_array($studentId, mam_live_enrolled($sess), true)) throw new RuntimeException('not_yours');
    $sum = mam_db_row('SELECT no_show, late_start_min FROM live_class_summaries WHERE session_id = ?', [$sid]);
    $a = mam_db_row('SELECT status, duration_min, minutes_late FROM session_attendance WHERE session_id = ? AND student_id = ?', [$sid, $studentId]);
    return [
        'title' => (string) ($sess['title'] ?: 'Class'), 'scheduled_at' => mam_live_iso($sess), 'minutes' => (int) ($sess['duration_min'] ?? 60),
        'held' => $sum ? !(int) $sum['no_show'] : null,
        'you' => $a ? ['status' => (string) $a['status'], 'minutes' => $a['duration_min'] !== null ? (int) $a['duration_min'] : null,
                       'late' => (int) ($a['minutes_late'] ?? 0)] : null,
        'covered' => trim((string) ($sess['topics'] ?? '')) ?: null,
        'can_now' => trim((string) ($sess['learning_outcomes'] ?? '')) ?: null,
        'practise' => trim((string) ($sess['practice_set'] ?? '')) ?: null,
    ];
}
