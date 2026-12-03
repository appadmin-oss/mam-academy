<?php
/**
 * The Recital Hall on the day (schema v126) — what music schools, festivals
 * and studio recital software treat as standard, and the Hall did not have:
 *
 *  - a CREW: a lead, chaperones, a stage manager, page-turners, ushers.
 *    Supervising children is a safeguarding role, so a chaperone goes through
 *    the same vetting gate as a teacher (vetting.php), and the date checks say
 *    when a programme with children has fewer than two cleared adults (NSPCC's
 *    "at least two adults") or fewer than one per ten children;
 *  - CHECK-IN AND SIGN-OUT: a performer is checked in when they arrive and
 *    signed out when they leave. A child leaves only with a linked guardian or
 *    an adult a guardian named for this recital; an adult signs themself out.
 *    A child still here after the collection window goes to the safeguarding
 *    officer (mam_sg_auto), and checked-in is what "performed" now reads from;
 *  - a HALL: a capacity, a guest allowance per performer, and a family RSVP,
 *    so the hall cannot over-fill and the public page can say "full";
 *  - a TIME CAP per piece, checked when a piece is put forward;
 *  - STAGE NOTES per piece and a RUN SHEET for whoever runs the stage;
 *  - MUSIC RIGHTS: a public performance of a work in copyright needs a
 *    licence (Copyright Act 2022, life + 70 years). The composer's dates, when
 *    given, say which pieces are public domain; the rest are flagged;
 *  - a PRINTED PROGRAMME, with the same naming rule as the public page.
 *
 * Every time here is a Lagos wall-clock time, like the rest of the Hall.
 */
declare(strict_types=1);

const MAM_RECITAL_ROLES = [
    'lead'          => 'Lead',
    'chaperone'     => 'Chaperone',
    'stage_manager' => 'Stage manager',
    'page_turner'   => 'Page-turner',
    'usher'         => 'Usher',
    'accompanist'   => 'Accompanist',
];
/** Roles that supervise children: they go through the vetting gate. */
const MAM_RECITAL_SUPERVISING = ['lead', 'chaperone', 'stage_manager'];
const MAM_RECITAL_MIN_ADULTS = 2;          // NSPCC: at least two adults supervising
const MAM_RECITAL_CHILDREN_PER_ADULT = 10;
const MAM_RECITAL_COLLECT_GRACE_MIN = 30;  // after the programme ends, before the officer is told
const MAM_RECITAL_RIGHTS = ['public_domain' => 'Public domain', 'licensed' => 'Covered by our licence', 'own' => 'Own composition', 'unknown' => 'Not checked'];
const MAM_RECITAL_COPYRIGHT_YEARS = 70;    // Copyright Act 2022: life of the author + 70 years

/* ─── The crew ─────────────────────────────────────────────────────────── */

/** Is anyone on this recital's programme a child (or of unknown age, which counts as one)? */
function mam_recital_child_ids(int $recitalId): array {
    $ids = [];
    foreach (mam_db_all("SELECT DISTINCT student_id FROM recital_items WHERE recital_id = ? AND status IN ('accepted','performed')", [$recitalId]) as $r) {
        $minor = function_exists('mam_vetting_student_is_minor') ? mam_vetting_student_is_minor((int) $r['student_id']) : true;
        if ($minor !== false) $ids[] = (int) $r['student_id'];
    }
    return $ids;
}

/** The crew, with each supervising adult's clearance. */
function mam_recital_crew(int $recitalId): array {
    $rows = mam_db_all("SELECT rs.id, rs.user_id, rs.role, u.name FROM recital_staff rs JOIN users u ON u.id = rs.user_id
                         WHERE rs.recital_id = ? ORDER BY rs.role, u.name", [$recitalId]);
    foreach ($rows as &$r) {
        $r['role_label'] = MAM_RECITAL_ROLES[$r['role']] ?? $r['role'];
        $r['supervises'] = in_array($r['role'], MAM_RECITAL_SUPERVISING, true);
        $r['cleared'] = null;
        if ($r['supervises'] && function_exists('mam_vetting_may_teach_minors')) $r['cleared'] = (bool) mam_vetting_may_teach_minors((int) $r['user_id'])['ok'];
    }
    return $rows;
}

/**
 * Put somebody on the crew. A supervising role on a recital with children is
 * vetting-checked: refused under `enforce`, added with a warning under `warn`
 * (the gate's own modes, so a recital is never stricter or looser than a class).
 */
function mam_recital_crew_add(int $recitalId, int $userId, string $role, ?int $by = null): array {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    if (in_array((string) $r['status'], ['completed', 'cancelled'], true)) throw new RuntimeException('recital_closed');
    if (!isset(MAM_RECITAL_ROLES[$role])) throw new InvalidArgumentException('invalid_role');
    $u = mam_db_row("SELECT id, role FROM users WHERE id = ? AND status = 'active'", [$userId]);
    if (!$u) throw new InvalidArgumentException('person_required');
    if (function_exists('mam_user_has_role') ? mam_user_has_role($u, 'student') && !mam_user_has_role($u, 'instructor') && !mam_user_has_role($u, 'admin') : $u['role'] === 'student') {
        throw new InvalidArgumentException('not_an_adult_helper');
    }
    $warning = null;
    if (in_array($role, MAM_RECITAL_SUPERVISING, true) && mam_recital_child_ids($recitalId) && function_exists('mam_vetting_may_teach_minors')) {
        $gate = mam_vetting_may_teach_minors($userId);
        if (!$gate['ok']) {
            if ($gate['blocking']) throw new RuntimeException('not_cleared');
            $warning = 'Added, but they have no current clearance to supervise children (' . (function_exists('mam_vetting_explain') ? mam_vetting_explain($gate) : 'checks missing') . ').';
        }
    }
    if (!mam_db_row('SELECT id FROM recital_staff WHERE recital_id = ? AND user_id = ? AND role = ?', [$recitalId, $userId, $role])) {
        $id = (int) mam_db_insert('recital_staff', ['recital_id' => $recitalId, 'user_id' => $userId, 'role' => $role, 'created_by' => $by]);
        if (function_exists('mam_audit')) mam_audit('recital_crew_add', 'recital', $recitalId, ['user' => $userId, 'role' => $role, 'by' => $by, 'uncleared' => $warning !== null]);
    }
    return ['warning' => $warning];
}

function mam_recital_crew_remove(int $staffId, ?int $by = null): bool {
    $row = mam_db_row('SELECT * FROM recital_staff WHERE id = ?', [$staffId]);
    if (!$row) return false;
    mam_db()->prepare('DELETE FROM recital_staff WHERE id = ?')->execute([$staffId]);
    if (function_exists('mam_audit')) mam_audit('recital_crew_remove', 'recital', (int) $row['recital_id'], ['user' => (int) $row['user_id'], 'role' => $row['role'], 'by' => $by]);
    return true;
}

/** How many cleared supervising adults the programme's children need, and have. */
function mam_recital_supervision(int $recitalId): array {
    $children = count(mam_recital_child_ids($recitalId));
    $cleared = 0;
    foreach (mam_recital_crew($recitalId) as $c) if ($c['supervises'] && $c['cleared']) $cleared++;
    $need = $children ? max(MAM_RECITAL_MIN_ADULTS, (int) ceil($children / MAM_RECITAL_CHILDREN_PER_ADULT)) : 0;
    return ['children' => $children, 'cleared_adults' => $cleared, 'needed' => $need, 'ok' => $cleared >= $need];
}

/* ─── Arrival and collection ───────────────────────────────────────────── */

/** Performers on the night: everyone with an accepted (or performed) piece, with their arrival and collection. */
function mam_recital_register(int $recitalId): array {
    $rows = mam_db_all(
        "SELECT ri.student_id, u.name, MIN(ri.sort_order) AS first_order, COUNT(*) AS pieces,
                ra.arrived_at, ra.collected_at, ra.collector_name, cu.name AS collected_by_name
           FROM recital_items ri JOIN users u ON u.id = ri.student_id
      LEFT JOIN recital_attendance ra ON ra.recital_id = ri.recital_id AND ra.student_id = ri.student_id
      LEFT JOIN users cu ON cu.id = ra.collected_by
          WHERE ri.recital_id = ? AND ri.status IN ('accepted','performed')
          GROUP BY ri.student_id, u.name, ra.arrived_at, ra.collected_at, ra.collector_name, cu.name
          ORDER BY first_order, u.name", [$recitalId]);
    $children = array_flip(mam_recital_child_ids($recitalId));
    foreach ($rows as &$r) {
        $r['student_id'] = (int) $r['student_id'];
        $r['child'] = isset($children[$r['student_id']]);
        $r['state'] = $r['collected_at'] ? 'gone' : ($r['arrived_at'] ? 'here' : 'expected');
        $r['collectors'] = $r['child'] ? mam_recital_collectors($recitalId, $r['student_id']) : [];
    }
    return $rows;
}

/** Check a performer in. Idempotent: the first arrival time stands. */
function mam_recital_check_in(int $recitalId, int $studentId, ?int $by = null): bool {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    if ((string) $r['status'] === 'cancelled') throw new RuntimeException('recital_closed');
    if (!mam_db_row("SELECT id FROM recital_items WHERE recital_id = ? AND student_id = ? AND status IN ('accepted','performed')", [$recitalId, $studentId])) {
        throw new RuntimeException('not_performing');
    }
    if (mam_db_row('SELECT id FROM recital_attendance WHERE recital_id = ? AND student_id = ?', [$recitalId, $studentId])) return false;
    mam_db_insert('recital_attendance', ['recital_id' => $recitalId, 'student_id' => $studentId, 'arrived_at' => mam_recital_now(), 'arrived_by' => $by]);
    if (function_exists('mam_audit')) mam_audit('recital_check_in', 'recital', $recitalId, ['student' => $studentId, 'by' => $by]);
    return true;
}

/** The adults a guardian has named to collect their child from this recital. */
function mam_recital_collectors(int $recitalId, int $studentId): array {
    return mam_db_all('SELECT rc.id, rc.name, rc.phone, u.name AS named_by FROM recital_collectors rc LEFT JOIN users u ON u.id = rc.added_by
                        WHERE rc.recital_id = ? AND rc.student_id = ? ORDER BY rc.id', [$recitalId, $studentId]);
}

/** A guardian names another adult (a grandparent, a driver) who may collect their child from this recital. */
function mam_recital_collector_add(int $recitalId, int $studentId, int $guardianId, string $name, ?string $phone = null): int {
    if (!mam_recital($recitalId)) throw new RuntimeException('not_found');
    if (!mam_db_row('SELECT id FROM parent_links WHERE parent_id = ? AND student_id = ?', [$guardianId, $studentId])) throw new RuntimeException('not_your_child');
    $name = trim(mb_substr($name, 0, 120));
    if (mb_strlen($name) < 3) throw new InvalidArgumentException('collector_name_required');
    $id = (int) mam_db_insert('recital_collectors', ['recital_id' => $recitalId, 'student_id' => $studentId, 'name' => $name,
        'phone' => $phone !== null && trim($phone) !== '' ? mb_substr(trim($phone), 0, 40) : null, 'added_by' => $guardianId]);
    if (function_exists('mam_audit')) mam_audit('recital_collector_add', 'recital', $recitalId, ['student' => $studentId, 'by' => $guardianId]);
    return $id;
}

/**
 * Sign a performer out. A child goes only with a linked guardian (by account)
 * or an adult a guardian named for this recital (by name, which the person on
 * the door checks against ID). An adult performer signs themself out.
 */
function mam_recital_collect(int $recitalId, int $studentId, ?int $by, ?int $guardianId = null, ?string $collectorName = null): bool {
    $row = mam_db_row('SELECT * FROM recital_attendance WHERE recital_id = ? AND student_id = ?', [$recitalId, $studentId]);
    if (!$row) throw new RuntimeException('not_checked_in');
    if (!empty($row['collected_at'])) return false;
    $child = in_array($studentId, mam_recital_child_ids($recitalId), true);
    $set = ['collected_at' => mam_recital_now(), 'collected_marked_by' => $by];
    if ($child) {
        if ($guardianId) {
            if (!mam_db_row('SELECT id FROM parent_links WHERE parent_id = ? AND student_id = ?', [$guardianId, $studentId])) throw new RuntimeException('not_an_authorised_adult');
            $set['collected_by'] = $guardianId;
        } else {
            $want = mb_strtolower(trim((string) $collectorName));
            $ok = $want !== '' && (bool) array_filter(mam_recital_collectors($recitalId, $studentId), fn($c) => mb_strtolower(trim((string) $c['name'])) === $want);
            if (!$ok) throw new RuntimeException('not_an_authorised_adult');
            $set['collector_name'] = trim((string) $collectorName);
        }
    }
    mam_db_update('recital_attendance', $set, ['id' => (int) $row['id']]);
    if (function_exists('mam_audit')) mam_audit('recital_collect', 'recital', $recitalId, ['student' => $studentId, 'by' => $by, 'child' => $child]);
    return true;
}

/** When the programme ends (Lagos wall clock), or null without a date. */
function mam_recital_ends_at(array $r): ?int {
    if (empty($r['starts_at'])) return null;
    $start = mam_session_ts((string) $r['starts_at']);
    if ($start === null) return null;
    $total = (int) (mam_recital_programme_full((int) $r['id'])['total_min'] ?? 0);   // the interval is already in it
    return $start + max(30, $total) * 60;
}

/**
 * Children checked in and not signed out once the programme has ended and the
 * collection window passed. Each is raised to the safeguarding officer, once
 * (mam_sg_auto keeps one automatic concern per child per day).
 */
function mam_recital_uncollected_sweep(?int $now = null): int {
    $now ??= time();
    $n = 0;
    $since = mam_session_wall($now - 2 * 86400);
    foreach (mam_db_all("SELECT * FROM recitals WHERE status IN ('programmed','completed') AND starts_at >= ? AND starts_at <= ?", [$since, mam_session_wall($now)]) as $r) {
        $end = mam_recital_ends_at($r);
        if ($end === null || $now < $end + MAM_RECITAL_COLLECT_GRACE_MIN * 60) continue;
        $children = array_flip(mam_recital_child_ids((int) $r['id']));
        foreach (mam_db_all('SELECT * FROM recital_attendance WHERE recital_id = ? AND collected_at IS NULL AND flagged_at IS NULL', [(int) $r['id']]) as $a) {
            if (!isset($children[(int) $a['student_id']])) continue;
            if (function_exists('mam_sg_auto')) mam_sg_auto((int) $a['student_id'], 'user', (int) $a['student_id'], 'wellbeing',
                'Checked in at "' . $r['title'] . '" and not signed out ' . MAM_RECITAL_COLLECT_GRACE_MIN . ' minutes after the programme ended.');
            mam_db_update('recital_attendance', ['flagged_at' => gmdate('Y-m-d H:i:s', $now)], ['id' => (int) $a['id']]);
            $n++;
        }
    }
    return $n;
}

/* ─── The hall ─────────────────────────────────────────────────────────── */

/** Seats: how many the hall holds, how many families have asked for, and whether it is full. Null capacity = not limited. */
function mam_recital_seats(int $recitalId): array {
    $r = mam_recital($recitalId);
    $cap = $r && $r['capacity'] !== null ? (int) $r['capacity'] : null;
    $taken = (int) (mam_db_row('SELECT COALESCE(SUM(seats), 0) AS n FROM recital_guests WHERE recital_id = ?', [$recitalId])['n'] ?? 0);
    $per = $r && $r['guests_per_performer'] !== null ? (int) $r['guests_per_performer'] : null;
    return ['capacity' => $cap, 'taken' => $taken, 'left' => $cap === null ? null : max(0, $cap - $taken),
            'full' => $cap !== null && $taken >= $cap, 'per_performer' => $per];
}

/**
 * A family says how many guests are coming to see their performer. Replaces an
 * earlier answer. Refused past the allowance or the hall's capacity.
 */
function mam_recital_rsvp(int $recitalId, int $userId, int $studentId, int $seats): array {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    if (!in_array((string) $r['status'], ['open', 'programmed'], true)) throw new RuntimeException('recital_closed');
    $mine = $userId === $studentId || mam_db_row('SELECT id FROM parent_links WHERE parent_id = ? AND student_id = ?', [$userId, $studentId]);
    if (!$mine) throw new RuntimeException('not_your_child');
    if (!mam_db_row("SELECT id FROM recital_items WHERE recital_id = ? AND student_id = ? AND status IN ('proposed','accepted')", [$recitalId, $studentId])) throw new RuntimeException('not_performing');
    $seats = max(0, $seats);
    if ($r['guests_per_performer'] !== null && $seats > (int) $r['guests_per_performer']) throw new InvalidArgumentException('over_allowance');
    $prev = mam_db_row('SELECT id, seats FROM recital_guests WHERE recital_id = ? AND user_id = ?', [$recitalId, $userId]);
    $s = mam_recital_seats($recitalId);
    if ($s['capacity'] !== null && $s['taken'] - (int) ($prev['seats'] ?? 0) + $seats > $s['capacity']) throw new RuntimeException('hall_full');
    if ($prev) mam_db_update('recital_guests', ['seats' => $seats, 'student_id' => $studentId, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => (int) $prev['id']]);
    else mam_db_insert('recital_guests', ['recital_id' => $recitalId, 'user_id' => $userId, 'student_id' => $studentId, 'seats' => $seats]);
    return mam_recital_seats($recitalId);
}

/* ─── Music rights ─────────────────────────────────────────────────────── */

/** The composer's death year from "Bach (1685–1750)" or "J. S. Bach, 1685-1750"; null when no dates, or still living ("b. 1970"). */
function mam_recital_composer_death_year(?string $composer): ?int {
    if ($composer === null) return null;
    if (preg_match('/(1[0-9]{3}|20[0-9]{2})\s*[–—\-]\s*(1[0-9]{3}|20[0-9]{2})/u', $composer, $m)) return (int) $m[2];
    return null;
}

/** What the rights look like for one piece: what was recorded, or what the composer's dates say. */
function mam_recital_rights_of(array $it, ?int $year = null): string {
    $set = (string) ($it['rights'] ?? '');
    if (isset(MAM_RECITAL_RIGHTS[$set]) && $set !== 'unknown') return $set;
    $year ??= (int) gmdate('Y');
    $died = mam_recital_composer_death_year($it['composer'] ?? null);
    // Protected for the life of the author and 70 years from the END of the year they died.
    if ($died !== null && $died + MAM_RECITAL_COPYRIGHT_YEARS < $year) return 'public_domain';
    return 'unknown';
}

/* ─── Checks the office sees ───────────────────────────────────────────── */

/** The day's checks, added to mam_recital_date_checks(): supervision, music rights, the hall. */
function mam_recital_day_checks(array $r): array {
    if (empty($r['id'])) return [];
    $out = [];
    $sup = mam_recital_supervision((int) $r['id']);
    if ($sup['children'] && !$sup['ok']) {
        $out[] = ['kind' => 'supervision', 'text' => $sup['children'] . ' child' . ($sup['children'] === 1 ? '' : 'ren') . ' on the programme and '
            . $sup['cleared_adults'] . ' cleared supervising adult' . ($sup['cleared_adults'] === 1 ? '' : 's') . ' — ' . $sup['needed'] . ' needed.'];
    }
    $unchecked = 0;
    foreach (mam_recital_items((int) $r['id'], ['accepted']) as $it) if (mam_recital_rights_of($it) === 'unknown') $unchecked++;
    if ($unchecked) {
        $out[] = ['kind' => 'rights', 'text' => $unchecked . ' piece' . ($unchecked === 1 ? '' : 's') . ' may still be in copyright — check they are covered by the academy\'s performance licence.'];
    }
    $s = mam_recital_seats((int) $r['id']);
    if ($s['full']) $out[] = ['kind' => 'full', 'text' => 'The hall is full: ' . $s['taken'] . ' of ' . $s['capacity'] . ' seats asked for.'];
    return $out;
}

/* ─── The run sheet and the printed programme ──────────────────────────── */

/** For whoever runs the stage: clock time, who is on, who is next, the set change, and whether they are here. Full names — staff only. */
function mam_recital_run_sheet(int $recitalId): array {
    $prog = mam_recital_programme_full($recitalId);
    $here = [];
    foreach (mam_db_all('SELECT student_id, arrived_at, collected_at FROM recital_attendance WHERE recital_id = ?', [$recitalId]) as $a) {
        $here[(int) $a['student_id']] = $a['collected_at'] ? 'gone' : 'here';
    }
    $notes = [];
    foreach (mam_db_all('SELECT id, stage_notes, rights, composer FROM recital_items WHERE recital_id = ?', [$recitalId]) as $x) $notes[(int) $x['id']] = $x;
    $items = $prog['items'] ?? [];
    $out = [];
    foreach ($items as $i => $it) {
        if (!empty($it['interval'])) { $out[] = ['interval' => true, 'at' => $it['at'], 'minutes' => $it['duration_min']]; continue; }
        $next = null;
        for ($j = $i + 1; $j < count($items); $j++) if (empty($items[$j]['interval'])) { $next = $items[$j]; break; }
        $out[] = [
            'position' => $it['position'], 'at' => $it['at'], 'section' => $it['section'],
            'performer' => $it['student_name'], 'piece' => $it['title'], 'composer' => $it['composer'],
            'accompanist' => $it['accompanist'], 'minutes' => $it['duration_min'],
            'stage' => $notes[$it['id']]['stage_notes'] ?? null,
            'rights' => mam_recital_rights_of($notes[$it['id']] ?? $it),
            'presence' => $here[$it['student_id']] ?? 'expected',
            'next' => $next ? $next['student_name'] : null,
        ];
    }
    return ['recital' => $prog['recital'] ?? mam_recital($recitalId), 'rows' => $out, 'total_min' => $prog['total_min'] ?? null];
}

/** Text for FPDF's core fonts (cp1252): keep what cp1252 can carry, strip a Yoruba underdot to its base letter. */
function mam_recital_pdf_text(string $s): string {
    $s = strtr($s, ['ẹ' => 'e', 'Ẹ' => 'E', 'ọ' => 'o', 'Ọ' => 'O', 'ṣ' => 's', 'Ṣ' => 'S', '–' => "\x96", '—' => "\x97", '’' => "\x92", '‘' => "\x91", '“' => "\x93", '”' => "\x94"]);
    $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    return $out === false ? preg_replace('/[^\x20-\x7E]/', '', $s) : $out;
}

/**
 * What the printed programme says, as lines — [kind, text] with kind in
 * title | meta | piece | by | who | interval | note. The PDF draws exactly
 * these, so what a child's name looks like on paper is testable.
 */
function mam_recital_programme_lines(int $recitalId): array {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    if (!in_array((string) $r['status'], ['programmed', 'completed'], true)) throw new RuntimeException('not_published');
    $prog = mam_recital_programme_full($recitalId);
    $out = [['title', (string) $r['title']]];
    $when = !empty($r['starts_at']) && ($ts = mam_session_ts((string) $r['starts_at'])) ? date('l j F Y, g:i a', $ts) : '';
    foreach (array_filter([(string) ($r['subtitle'] ?? ''), $when, (string) ($r['venue'] ?? '')]) as $line) $out[] = ['meta', $line];
    foreach ($prog['items'] ?? [] as $it) {
        if (!empty($it['interval'])) { $out[] = ['interval', 'Interval — ' . (int) $it['duration_min'] . ' minutes']; continue; }
        $out[] = ['piece', (string) $it['title'] . (!empty($it['movement']) ? ' — ' . $it['movement'] : '')];
        $by = trim((string) ($it['composer'] ?? '') . (!empty($it['arranger']) ? ', arr. ' . $it['arranger'] : ''));
        if ($by !== '') $out[] = ['by', $by];
        $out[] = ['who', mam_recital_public_name((int) $it['student_id'], (string) $it['student_name'])
            . (!empty($it['instrument']) ? ', ' . $it['instrument'] : '')
            . (!empty($it['accompanist']) ? ' · with ' . $it['accompanist'] : '')];
    }
    if (!empty($r['programme_note'])) $out[] = ['note', (string) $r['programme_note']];
    return $out;
}

/**
 * The printed programme, as PDF bytes (A5). Only a published (or completed)
 * programme is printed, with the PUBLIC naming rule — a child without media
 * consent is a first name here too — and never a recording or a note.
 */
function mam_recital_programme_pdf(int $recitalId): string {
    $lines = mam_recital_programme_lines($recitalId);
    if (!class_exists('FPDF', false)) require_once dirname(__DIR__, 3) . '/vendor/fpdf/fpdf.php';
    $T = 'mam_recital_pdf_text';
    $pdf = new FPDF('P', 'mm', 'A5');
    $pdf->SetMargins(16, 16, 16);
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->SetTitle((string) $lines[0][1], true);
    // The academy's own faces, embedded as the admission letters embed them (no core fonts are vendored).
    $pdf->AddFont('Inter', '', 'Inter-Regular.php');
    $pdf->AddFont('Inter', 'B', 'Inter-SemiBold.php');
    $pdf->AddFont('Cormorant', 'B', 'CormorantGaramond-Bold.php');
    $pdf->AddPage();
    $metaDone = false;
    foreach ($lines as [$kind, $text]) {
        if ($kind !== 'title' && $kind !== 'meta' && !$metaDone) { $pdf->Ln(6); $metaDone = true; }
        switch ($kind) {
            case 'title':    $pdf->SetFont('Cormorant', 'B', 22); $pdf->MultiCell(0, 9, $T($text), 0, 'C'); break;
            case 'meta':     $pdf->SetFont('Inter', '', 10); $pdf->MultiCell(0, 5, $T($text), 0, 'C'); break;
            case 'interval': $pdf->SetFont('Inter', 'B', 9.5); $pdf->MultiCell(0, 6, $T($text), 0, 'C'); $pdf->Ln(2); break;
            case 'piece':    $pdf->SetFont('Inter', 'B', 11); $pdf->MultiCell(0, 5.5, $T($text)); break;
            case 'by':       $pdf->SetFont('Inter', '', 9.5); $pdf->MultiCell(0, 4.6, $T($text)); break;
            case 'who':      $pdf->SetFont('Inter', '', 9.5); $pdf->MultiCell(0, 4.6, $T($text)); $pdf->Ln(3); break;
            case 'note':     $pdf->Ln(2); $pdf->SetFont('Inter', '', 9); $pdf->MultiCell(0, 4.4, $T($text)); break;
        }
    }
    return $pdf->Output('S');
}
