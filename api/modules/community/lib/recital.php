<?php
/**
 * MAM Academy — the Recital Hall.
 * ─────────────────────────────────────────────────────────────
 * A recital is an EVENT with a curated running order, not a list of names.
 * This is the destination the rest of the academy was missing: repertoire a
 * student has polished, takes they have recorded, the cohort they belong to —
 * all of it now leads somewhere a family can sit down and watch.
 *
 * THE LIFECYCLE, and why each state exists
 *   draft      — being written. Invisible to everyone but staff.
 *   open       — the call for submissions. Students may propose pieces from
 *                their repertoire; staff accept or decline.
 *   programmed — the running order is LOCKED and the programme is public.
 *                Proposals close. This is the state the printed programme is
 *                generated from, so it must stop moving: a family reading a
 *                running order that silently changes underneath them is worse
 *                than no running order at all.
 *   completed  — it happened. Accepted items become 'performed', which is what
 *                promotes the piece in the student's repertoire.
 *   cancelled  — it did not. Deliberately terminal and distinct from deletion,
 *                because "the recital was called off" is information a family
 *                needs, and a deleted row cannot tell them.
 *
 * ITEM STATUSES are separate from the recital's, so a piece can be proposed,
 * declined, or withdrawn without destroying the record that it was offered.
 * A student who was turned down for the spring recital should still be able to
 * see that they put themselves forward.
 */
declare(strict_types=1);

const MAM_RECITAL_STATUSES = ['draft', 'open', 'programmed', 'completed', 'cancelled'];
const MAM_RECITAL_ITEM_STATUSES = ['proposed', 'accepted', 'declined', 'withdrawn', 'performed'];
/** Minutes, interval included, past which the console warns. Louisville caps a
 *  whole student recital at 75 minutes with changeovers and the interval; a
 *  child's audience is younger than a conservatoire's (research brief 2026-12-02). */
const MAM_RECITAL_GUIDE_MIN = 75;

/** Legal recital transitions. A programme cannot go back to a draft. */
function mam_recital_transitions(): array {
    return [
        'draft'      => ['open', 'programmed', 'cancelled'],
        // A programme can be re-opened for submissions if staff need more
        // pieces, but only BEFORE it completes.
        'open'       => ['programmed', 'draft', 'cancelled'],
        'programmed' => ['completed', 'open', 'cancelled'],
        'completed'  => [],
        'cancelled'  => [],
    ];
}

function mam_recital_can_transition(string $from, string $to): bool {
    return in_array($to, mam_recital_transitions()[$from] ?? [], true);
}

/** A URL-safe slug, uniquified against existing recitals. */
function mam_recital_slug(string $title, ?int $ignoreId = null): string {
    $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title) ?? '', '-'));
    if ($base === '') $base = 'recital';
    $base = substr($base, 0, 120);
    $slug = $base;
    for ($i = 2; $i < 200; $i++) {
        $row = mam_db_row('SELECT id FROM recitals WHERE slug = ?', [$slug]);
        if (!$row || ($ignoreId !== null && (int) $row['id'] === $ignoreId)) return $slug;
        $slug = $base . '-' . $i;
    }
    return $base . '-' . bin2hex(random_bytes(3));
}

function mam_recital_create(array $f, ?int $by = null): int {
    $title = trim((string) ($f['title'] ?? ''));
    if ($title === '') throw new InvalidArgumentException('title_required');
    $id = mam_db_insert('recitals', [
        'slug'                 => mam_recital_slug($title),
        'title'                => mb_substr($title, 0, 200),
        'subtitle'             => isset($f['subtitle']) ? mb_substr(trim((string) $f['subtitle']), 0, 200) : null,
        'venue'                => isset($f['venue']) ? mb_substr(trim((string) $f['venue']), 0, 200) : null,
        'starts_at'            => $f['starts_at']     ?? null,
        'doors_open_at'        => $f['doors_open_at'] ?? null,
        'submissions_close_at' => $f['submissions_close_at'] ?? null,
        'interval_min'         => isset($f['interval_min']) ? max(0, (int) $f['interval_min']) : 15,
        'description'          => $f['description']    ?? null,
        'programme_note'       => $f['programme_note'] ?? null,
        'status'               => 'draft',
        'created_by'           => $by,
    ]);
    if (function_exists('mam_audit')) mam_audit('recital_create', 'recital', $id, ['title' => $title]);
    return $id;
}

function mam_recital(int $id): ?array {
    return mam_db_row('SELECT * FROM recitals WHERE id = ?', [$id]) ?: null;
}

function mam_recital_by_slug(string $slug): ?array {
    return mam_db_row('SELECT * FROM recitals WHERE slug = ?', [trim($slug)]) ?: null;
}

/** Update editable fields. Retitling re-slugs only while still a draft — a
 *  public programme's URL has been shared by then and must not rot. */
function mam_recital_update(int $id, array $f, ?int $by = null): bool {
    $r = mam_recital($id);
    if (!$r) throw new RuntimeException('not_found');
    $set = [];
    foreach (['title', 'subtitle', 'venue', 'starts_at', 'doors_open_at', 'submissions_close_at', 'description', 'programme_note'] as $k) {
        if (array_key_exists($k, $f)) $set[$k] = $f[$k] === '' ? null : $f[$k];
    }
    if (array_key_exists('interval_min', $f))   $set['interval_min']   = max(0, (int) $f['interval_min']);
    if (array_key_exists('interval_after', $f)) $set['interval_after'] = $f['interval_after'] === null || $f['interval_after'] === '' ? null : (int) $f['interval_after'];
    // The day (recital-day.php): an empty value means "not limited".
    foreach (['capacity' => [1, 5000], 'guests_per_performer' => [0, 20], 'max_piece_min' => [1, 60]] as $k => [$lo, $hi]) {
        if (array_key_exists($k, $f)) $set[$k] = $f[$k] === null || $f[$k] === '' ? null : max($lo, min($hi, (int) $f[$k]));
    }
    if (!$set) return false;
    if (isset($set['title'])) {
        $set['title'] = mb_substr(trim((string) $set['title']), 0, 200);
        if ($set['title'] === '') throw new InvalidArgumentException('title_required');
        if ((string) $r['status'] === 'draft') $set['slug'] = mam_recital_slug($set['title'], $id);
    }
    $set['updated_at'] = date('Y-m-d H:i:s');
    mam_db_update('recitals', $set, ['id' => $id]);
    if (function_exists('mam_audit')) mam_audit('recital_update', 'recital', $id, ['fields' => array_keys($set), 'by' => $by]);
    return true;
}

/**
 * Move a recital through its lifecycle. Completing it marks every accepted
 * item 'performed' and promotes the student's repertoire entry — the single
 * moment where playing a piece in public becomes a fact in their record.
 */
function mam_recital_set_status(int $id, string $to, ?int $by = null, ?string $reason = null): bool {
    $r = mam_recital($id);
    if (!$r) throw new RuntimeException('not_found');
    $from = (string) $r['status'];
    if ($from === $to) return false;
    if (!in_array($to, MAM_RECITAL_STATUSES, true)) throw new InvalidArgumentException('bad_status');
    if (!mam_recital_can_transition($from, $to)) throw new RuntimeException('illegal_transition');
    // A programme with nobody on it is not a programme: publishing it would
    // email families an empty running order.
    if ($to === 'programmed' && !mam_recital_items($id, ['accepted'])) throw new RuntimeException('nothing_accepted');
    // A recital is completed only once it has happened. Completing it early
    // would mark every accepted piece performed before anyone played it.
    if ($to === 'completed' && !empty($r['starts_at']) && mam_recital_now() < str_replace('T', ' ', (string) $r['starts_at'])) {
        throw new RuntimeException('not_yet_happened');
    }
    $reason = $reason !== null ? trim($reason) : '';
    // Families already holding the link are owed a sentence, not a vanished page.
    if ($to === 'cancelled' && !empty($r['published_at']) && mb_strlen($reason) < 8) throw new InvalidArgumentException('reason_required');

    $set = ['status' => $to, 'updated_at' => date('Y-m-d H:i:s')];
    if ($to === 'programmed' && empty($r['published_at'])) $set['published_at'] = date('Y-m-d H:i:s');
    if ($to === 'cancelled' && $reason !== '') $set['cancelled_reason'] = mb_substr($reason, 0, 500);
    mam_db_update('recitals', $set, ['id' => $id]);

    if ($to === 'completed') {
        // Once the door register was kept (recital-day.php), a performer who was
        // never checked in did not play: their piece is recorded as not
        // performed, so no repertoire, badge or mastery claims a performance
        // that did not happen. Without a register, accepted means performed.
        $register = false; $arrived = [];
        try {
            foreach (mam_db_all('SELECT student_id FROM recital_attendance WHERE recital_id = ?', [$id]) as $a) { $register = true; $arrived[(int) $a['student_id']] = true; }
        } catch (\Throwable $e) { /* before v126 */ }
        foreach (mam_db_all("SELECT id, student_id, repertoire_id FROM recital_items WHERE recital_id = ? AND status = 'accepted'", [$id]) as $it) {
            if ($register && !isset($arrived[(int) $it['student_id']])) {
                mam_db_update('recital_items', ['status' => 'withdrawn', 'outcome_note' => 'Did not arrive on the night.'], ['id' => (int) $it['id']]);
                continue;
            }
            mam_db_update('recital_items', ['status' => 'performed'], ['id' => (int) $it['id']]);
            // Performing in public is what earns 'performed' in the repertoire.
            // Best-effort: a missing repertoire link must never block closing
            // out a recital that has already happened.
            if ($it['repertoire_id'] !== null && function_exists('mam_repertoire_update')) {
                try { mam_repertoire_update((int) $it['repertoire_id'], (int) $it['student_id'], ['status' => 'performed']); }
                catch (\Throwable $e) { if (function_exists('mam_log')) mam_log('warn', 'recital_promote_failed', ['item' => $it['id']]); }
            }
        }
    }
    if ($to === 'programmed') {
        mam_recital_notify_programmed($id);
        // Send the programme itself. Twenty SMTP sends must not make a curator
        // watch a spinner after clicking Publish, so under HTTP this is
        // deferred past the response. Under CLI — cron, a maintenance script,
        // the test suite — there is no client waiting to be got out of the way
        // of, and deferring to shutdown would only make the send invisible to
        // whatever asked for it. So CLI sends inline.
        if (PHP_SAPI !== 'cli' && function_exists('mam_after_response')) {
            mam_after_response(function () use ($id, $by) { mam_recital_email_programme($id, false, $by); });
        } else {
            mam_recital_email_programme($id, false, $by);
        }
    }
    if ($to === 'cancelled')  mam_recital_notify_cancelled($id);
    // Standing up is the achievement (recital-hall.php); best-effort.
    if ($to === 'completed' && function_exists('mam_recital_celebrate')) { try { mam_recital_celebrate($id); } catch (\Throwable $e) {} }

    if (function_exists('mam_audit')) mam_audit('recital_status', 'recital', $id, ['from' => $from, 'to' => $to, 'by' => $by]);
    return true;
}

/** Is this recital currently taking submissions? */
function mam_recital_accepting(array $r, ?string $now = null): bool {
    if ((string) $r['status'] !== 'open') return false;
    $close = $r['submissions_close_at'] ?? null;
    if ($close === null || $close === '') return true;
    // Every recital time is a LAGOS wall-clock time (typed into a
    // datetime-local by the office), so "now" must be Lagos too. date() is UTC
    // here and left the call open an hour after the published deadline.
    return ($now ?: mam_recital_now()) < str_replace('T', ' ', (string) $close);
}

/** A refusal code as a sentence for the office. Unknown text passes through
 *  (a handler's own InvalidArgumentException is already a sentence). */
function mam_recital_error_words(string $code): string {
    $w = [
        'programme_locked'  => 'The programme is published, so the running order is locked. Re-open it for submissions to change it — families will need the programme again.',
        'recital_closed'    => 'This recital has finished or been cancelled; it can no longer change.',
        'nothing_accepted'  => 'Accept at least one piece before publishing — an empty programme would be emailed to nobody.',
        'not_yet_happened'  => 'The recital has not started yet. Mark it performed after the night.',
        'reason_required'   => 'Write a reason — the family will read it.',
        'illegal_transition'=> 'That step is not possible from here.',
        'title_required'    => 'A title is needed.',
        'student_required'  => 'Choose an active student.',
        'withdrawn'         => 'That piece was withdrawn; the student can put it forward again.',
        'already_performed' => 'That piece has already been performed.',
        'not_their_recording' => 'That recording belongs to a different student.',
        'not_audio'         => 'Only an audio recording can be published to the gallery.',
        'not_found'         => 'That recital or piece no longer exists.',
        'too_long'          => 'That piece is longer than this recital allows. Choose a shorter piece or a movement of it.',
        'not_cleared'       => 'They have no current clearance to supervise children, and the academy requires one. Record their checks first.',
        'invalid_role'      => 'Choose a role.',
        'person_required'   => 'Choose a member of staff.',
        'not_an_adult_helper' => 'Students cannot be on the crew.',
        'not_performing'    => 'They are not on this programme.',
        'not_checked_in'    => 'They were never checked in.',
        'not_an_authorised_adult' => 'That adult is not a guardian on the account or someone a guardian named for this recital. Do not let the child go; call the guardian.',
        'not_your_child'    => 'That student is not linked to your account.',
        'collector_name_required' => 'Write the adult\'s full name.',
        'hall_full'         => 'The hall is full.',
        'over_allowance'    => 'That is more guests than each performer may bring.',
        'not_published'     => 'The programme is printed once it is published.',
    ];
    return $w[$code] ?? $code;
}

/** "Now" in the form recital times are stored in (Lagos wall clock). */
function mam_recital_now(): string {
    return function_exists('mam_session_now') ? mam_session_now() : date('Y-m-d H:i:s');
}

/** A stored recital time as an instant with Lagos's offset, for a browser or a calendar. */
function mam_recital_iso(?string $wall): ?string {
    if ($wall === null || $wall === '') return null;
    return function_exists('mam_session_iso') ? mam_session_iso($wall) : $wall;
}

/**
 * The running order is LOCKED once it is public. Changing who plays, or in what
 * order, behind a programme families have already been sent is the failure the
 * lifecycle exists to prevent — so a decision, a reorder or a staff-placed
 * piece is refused while the recital is programmed (re-open it first: that is a
 * deliberate, audited act) and after it has finished.
 */
function mam_recital_assert_editable(array $r): void {
    $st = (string) $r['status'];
    if ($st === 'programmed') throw new RuntimeException('programme_locked');
    if (in_array($st, ['completed', 'cancelled'], true)) throw new RuntimeException('recital_closed');
}

/** Recitals a student may currently propose a piece for. */
function mam_recital_open_calls(?string $now = null): array {
    $out = [];
    foreach (mam_db_all("SELECT * FROM recitals WHERE status = 'open' ORDER BY starts_at ASC, id ASC") as $r) {
        if (mam_recital_accepting($r, $now)) $out[] = $r;
    }
    return $out;
}

/**
 * Propose a piece. A student may put a given repertoire entry forward once per
 * recital — re-proposing the same piece is idempotent rather than an error,
 * because the honest reading of a double submit is "I want to play this", not
 * "I want to play this twice".
 */
function mam_recital_propose(int $recitalId, int $studentId, array $f): int {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    if (!mam_recital_accepting($r)) throw new RuntimeException('submissions_closed');

    $repId = isset($f['repertoire_id']) && $f['repertoire_id'] !== null ? (int) $f['repertoire_id'] : null;
    $title = trim((string) ($f['title'] ?? ''));
    $composer = isset($f['composer']) ? trim((string) $f['composer']) : null;

    if ($repId !== null) {
        // The piece must be the student's own. Proposing from someone else's
        // repertoire would put their work on the programme under another name.
        $rep = mam_db_row('SELECT id, student_id, title, composer FROM repertoire WHERE id = ?', [$repId]);
        if (!$rep || (int) $rep['student_id'] !== $studentId) throw new RuntimeException('not_your_piece');
        if ($title === '')    $title = (string) $rep['title'];
        if ($composer === null || $composer === '') $composer = $rep['composer'] !== null ? (string) $rep['composer'] : null;

        $dupe = mam_db_row("SELECT id FROM recital_items WHERE recital_id = ? AND student_id = ? AND repertoire_id = ? AND status IN ('proposed','accepted')", [$recitalId, $studentId, $repId]);
        if ($dupe) return (int) $dupe['id'];
    }
    if ($title === '') throw new InvalidArgumentException('title_required');
    // The recital's time cap per piece, stated when the call opened (recital-day.php).
    if (isset($r['max_piece_min']) && $r['max_piece_min'] !== null && (int) ($f['duration_min'] ?? 4) > (int) $r['max_piece_min']) {
        throw new InvalidArgumentException('too_long');
    }

    $id = mam_db_insert('recital_items', [
        'recital_id'    => $recitalId,
        'student_id'    => $studentId,
        'repertoire_id' => $repId,
        'submission_id' => isset($f['submission_id']) && $f['submission_id'] ? (int) $f['submission_id'] : null,
        'title'         => mb_substr($title, 0, 200),
        'composer'      => $composer !== null && $composer !== '' ? mb_substr($composer, 0, 160) : null,
        'arranger'      => isset($f['arranger']) && $f['arranger'] !== '' ? mb_substr(trim((string) $f['arranger']), 0, 160) : null,
        'movement'      => isset($f['movement']) && $f['movement'] !== '' ? mb_substr(trim((string) $f['movement']), 0, 160) : null,
        'instrument'    => isset($f['instrument']) && $f['instrument'] !== '' ? mb_substr(trim((string) $f['instrument']), 0, 80) : null,
        'accompanist'   => isset($f['accompanist']) && trim((string) $f['accompanist']) !== '' ? mb_substr(trim((string) $f['accompanist']), 0, 160) : null,
        // A duration is what makes a running order possible at all. Clamped so
        // one optimistic entry cannot push the interval past midnight.
        'duration_min'  => max(1, min(60, (int) ($f['duration_min'] ?? 4))),
        'note'          => isset($f['note']) && $f['note'] !== '' ? mb_substr(trim((string) $f['note']), 0, 1000) : null,
        'status'        => 'proposed',
        'sort_order'    => 0,
    ]);
    if (function_exists('mam_audit')) mam_audit('recital_propose', 'recital_item', $id, ['recital' => $recitalId, 'student' => $studentId]);
    // Readiness is the teacher's call: put the question in front of them (recital-hall.php).
    if (function_exists('mam_recital_notify_teachers')) { try { mam_recital_notify_teachers($id); } catch (\Throwable $e) {} }
    return $id;
}

/** A student withdraws their own proposal. */
function mam_recital_withdraw(int $itemId, int $studentId): bool {
    $it = mam_db_row('SELECT * FROM recital_items WHERE id = ?', [$itemId]);
    if (!$it) throw new RuntimeException('not_found');
    if ((int) $it['student_id'] !== $studentId) throw new RuntimeException('forbidden');
    if (in_array((string) $it['status'], ['performed', 'withdrawn'], true)) return false;
    mam_db_update('recital_items', ['status' => 'withdrawn'], ['id' => $itemId]);
    if (function_exists('mam_audit')) mam_audit('recital_withdraw', 'recital_item', $itemId, ['student' => $studentId]);
    return true;
}

/**
 * Staff take a piece off the programme — the child is unwell, or did not come
 * on the night. Allowed while the programme is public (the one change a locked
 * running order must still take), and before completing, so "performed" is
 * never written for a piece nobody played. The reason is kept on the item; the
 * family is told kindly.
 */
function mam_recital_staff_withdraw(int $itemId, string $reason, ?int $by = null): bool {
    $it = mam_db_row('SELECT ri.*, r.status AS recital_status FROM recital_items ri JOIN recitals r ON r.id = ri.recital_id WHERE ri.id = ?', [$itemId]);
    if (!$it) throw new RuntimeException('not_found');
    if (in_array((string) $it['recital_status'], ['completed', 'cancelled'], true)) throw new RuntimeException('recital_closed');
    if (!in_array((string) $it['status'], ['proposed', 'accepted'], true)) return false;
    $reason = trim($reason);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('reason_required');
    mam_db_update('recital_items', ['status' => 'withdrawn', 'outcome_note' => mb_substr($reason, 0, 300),
        'decided_by' => $by, 'decided_at' => date('Y-m-d H:i:s')], ['id' => $itemId]);
    if (function_exists('mam_notify')) {
        try {
            mam_notify((int) $it['student_id'], 'recital.withdrawn', 'Your piece is off this programme',
                '"' . $it['title'] . '" will not be played this time. Your teacher can talk about the next recital with you.',
                '/portal/student/#recitals');
        } catch (\Throwable $e) { /* never block the change on a notification */ }
    }
    if (function_exists('mam_audit')) mam_audit('recital_staff_withdraw', 'recital_item', $itemId, ['reason' => $reason, 'by' => $by]);
    return true;
}

/**
 * Staff place a piece directly — a teacher who knows what a student should
 * play does not need them to submit a form first. ONE implementation for the
 * console form and the JSON route (they used to insert separately, and neither
 * checked the recital, the student or the lock).
 */
function mam_recital_add_item(int $recitalId, int $studentId, array $f, ?int $by = null): int {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    mam_recital_assert_editable($r);
    $stu = mam_db_row("SELECT id FROM users WHERE id = ? AND status = 'active'", [$studentId]);
    if (!$stu) throw new InvalidArgumentException('student_required');
    $title = trim((string) ($f['title'] ?? ''));
    if ($title === '') throw new InvalidArgumentException('title_required');
    $opt = fn(string $k, int $n) => isset($f[$k]) && trim((string) $f[$k]) !== '' ? mb_substr(trim((string) $f[$k]), 0, $n) : null;
    $id = mam_db_insert('recital_items', [
        'recital_id'   => $recitalId,
        'student_id'   => $studentId,
        'title'        => mb_substr($title, 0, 200),
        'composer'     => $opt('composer', 160),
        'movement'     => $opt('movement', 160),
        'instrument'   => $opt('instrument', 80),
        'accompanist'  => $opt('accompanist', 160),
        'duration_min' => max(1, min(60, (int) ($f['duration_min'] ?? 4))),
        'status'       => 'proposed',
    ]);
    // Placed by staff means it is already a yes; decide() does the positioning
    // and the notification.
    mam_recital_decide($id, 'accepted', $by, null);
    return $id;
}

/**
 * Staff decision on a proposal. Accepting places the item at the end of its
 * section, so a curator's first job is only ever "yes or no" — ordering is a
 * separate, deliberate act (mam_recital_reorder).
 */
function mam_recital_decide(int $itemId, string $decision, ?int $by = null, ?string $note = null): bool {
    if (!in_array($decision, ['accepted', 'declined'], true)) throw new InvalidArgumentException('bad_decision');
    $it = mam_db_row('SELECT * FROM recital_items WHERE id = ?', [$itemId]);
    if (!$it) throw new RuntimeException('not_found');
    if ((string) $it['status'] === 'performed') throw new RuntimeException('already_performed');
    if ((string) $it['status'] === 'withdrawn') throw new RuntimeException('withdrawn');
    $r = mam_recital((int) $it['recital_id']);
    if (!$r) throw new RuntimeException('not_found');
    mam_recital_assert_editable($r);

    $set = ['status' => $decision, 'decided_by' => $by, 'decided_at' => date('Y-m-d H:i:s')];
    if ($note !== null && $note !== '') $set['note'] = mb_substr($note, 0, 1000);
    if ($decision === 'accepted' && (int) $it['sort_order'] === 0) {
        $max = mam_db_row("SELECT COALESCE(MAX(sort_order),0) AS m FROM recital_items WHERE recital_id = ? AND section = ? AND status = 'accepted'", [(int) $it['recital_id'], (string) $it['section']]);
        $set['sort_order'] = ((int) ($max['m'] ?? 0)) + 10;
    }
    mam_db_update('recital_items', $set, ['id' => $itemId]);
    mam_recital_notify_decision((int) $itemId, $decision);
    if (function_exists('mam_audit')) mam_audit('recital_decide', 'recital_item', $itemId, ['decision' => $decision, 'by' => $by]);
    return true;
}

/**
 * Set the running order. Positions are rewritten in tens, which leaves room to
 * drop a piece between two others later without renumbering the whole half.
 * @param array $order [[item_id, section], …] in the order they will be played
 */
function mam_recital_reorder(int $recitalId, array $order, ?int $by = null): int {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    mam_recital_assert_editable($r);
    $n = 0; $pos = [];
    foreach ($order as $row) {
        $itemId  = (int) ($row['id'] ?? $row[0] ?? 0);
        $section = (string) ($row['section'] ?? $row[1] ?? 'main');
        if ($itemId < 1) continue;
        if (!in_array($section, ['opening', 'main', 'finale'], true)) $section = 'main';
        $it = mam_db_row('SELECT id FROM recital_items WHERE id = ? AND recital_id = ?', [$itemId, $recitalId]);
        if (!$it) continue;   // silently ignore an item from another recital
        $pos[$section] = ($pos[$section] ?? 0) + 10;
        mam_db_update('recital_items', ['section' => $section, 'sort_order' => $pos[$section]], ['id' => $itemId]);
        $n++;
    }
    if ($n && function_exists('mam_audit')) mam_audit('recital_reorder', 'recital', $recitalId, ['items' => $n, 'by' => $by]);
    return $n;
}

/** Every item on a recital, newest proposals last. */
function mam_recital_items(int $recitalId, ?array $statuses = null): array {
    $sql = "SELECT ri.*, u.name AS student_name, u.avatar_url,
                   s.artifact_url, s.artifact_kind
              FROM recital_items ri
              JOIN users u ON u.id = ri.student_id
         LEFT JOIN submissions s ON s.id = ri.submission_id
             WHERE ri.recital_id = ?";
    $args = [$recitalId];
    if ($statuses) {
        $sql .= ' AND ri.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
        $args = array_merge($args, $statuses);
    }
    // Section first, then position, then id — the id tiebreak keeps the order
    // deterministic when two items share a position (which reorder avoids, but
    // a hand-edited row can still produce).
    $sql .= " ORDER BY CASE ri.section WHEN 'opening' THEN 0 WHEN 'main' THEN 1 ELSE 2 END, ri.sort_order ASC, ri.id ASC";
    return mam_db_all($sql, $args);
}

/**
 * The programme: the accepted running order with a CLOCK TIME against every
 * item, computed from the start time, each duration, and the interval.
 *
 * This is the thing that makes it a programme rather than a list. A parent
 * reading it wants to know when their child plays, and an academy that can
 * answer that to the minute looks like an institution rather than a class.
 *
 * @return array{recital:array,sections:array,total_min:int,ends_at:?string}
 */
function mam_recital_programme_full(int $recitalId): array {
    $r = mam_recital($recitalId);
    if (!$r) throw new RuntimeException('not_found');
    $items = mam_recital_items($recitalId, ['accepted', 'performed']);

    $startTs = null;
    if (!empty($r['starts_at'])) {
        $t = strtotime((string) $r['starts_at']);
        if ($t !== false) $startTs = $t;
    }
    $intervalAfter = $r['interval_after'] !== null ? (int) $r['interval_after'] : null;
    $intervalMin   = max(0, (int) ($r['interval_min'] ?? 15));

    $cursor = $startTs;
    $total  = 0;
    $rows   = [];
    $idx    = 0;
    foreach ($items as $it) {
        $idx++;
        $dur = max(1, (int) $it['duration_min']);
        $rows[] = [
            'id'            => (int) $it['id'],
            'position'      => $idx,
            'section'       => (string) $it['section'],
            'student_id'    => (int) $it['student_id'],
            'student_name'  => (string) $it['student_name'],
            'avatar_url'    => $it['avatar_url'],
            'title'         => (string) $it['title'],
            'composer'      => $it['composer'],
            'arranger'      => $it['arranger'],
            'movement'      => $it['movement'],
            'instrument'    => $it['instrument'],
            'accompanist'   => $it['accompanist'] ?? null,
            'duration_min'  => $dur,
            'status'        => (string) $it['status'],
            'note'          => $it['note'],
            'recording_url' => $it['artifact_kind'] === 'audio' ? $it['artifact_url'] : null,
            'at'            => $cursor !== null ? date('H:i', $cursor) : null,
        ];
        if ($cursor !== null) $cursor += $dur * 60;
        $total += $dur;

        // The interval sits AFTER the nth piece, so it can be placed by
        // position without the curator having to think in minutes.
        if ($intervalAfter !== null && $idx === $intervalAfter && $intervalMin > 0) {
            $rows[] = [
                'id' => null, 'position' => null, 'section' => 'interval', 'interval' => true,
                'title' => 'Interval', 'duration_min' => $intervalMin,
                'at' => $cursor !== null ? date('H:i', $cursor) : null,
            ];
            if ($cursor !== null) $cursor += $intervalMin * 60;
            $total += $intervalMin;
        }
    }

    // Group for rendering, preserving the computed order.
    $sections = [];
    foreach ($rows as $row) {
        $k = $row['section'];
        $sections[$k][] = $row;
    }

    return [
        'recital'   => $r,
        'items'     => $rows,
        'sections'  => $sections,
        'total_min' => $total,
        'ends_at'   => ($startTs !== null) ? date('H:i', $startTs + $total * 60) : null,
        'performer_count' => count(array_unique(array_column(array_filter($rows, fn($x) => !empty($x['student_id'])), 'student_id'))),
    ];
}

/** Recitals visible to the public: programmed or completed, newest first. */
function mam_recital_public_list(int $limit = 20): array {
    $lim = max(1, min(100, $limit));
    return mam_db_all("SELECT * FROM recitals WHERE " . mam_recital_public_where() . " ORDER BY COALESCE(starts_at, created_at) DESC LIMIT $lim");
}

/** SQL: recitals a visitor may see — a programme, a finished one, or one that
 *  was PUBLISHED and then cancelled (families hold the link; it must say so). */
function mam_recital_public_where(string $a = ''): string {
    $p = $a !== '' ? $a . '.' : '';
    return "({$p}status IN ('programmed','completed') OR ({$p}status = 'cancelled' AND {$p}published_at IS NOT NULL))";
}

/** May a visitor see this recital's page? */
function mam_recital_is_public(array $r): bool {
    $st = (string) $r['status'];
    return in_array($st, ['programmed', 'completed'], true) || ($st === 'cancelled' && !empty($r['published_at']));
}

/** Everything a student has ever put forward, across all recitals. */
function mam_recital_for_student(int $studentId): array {
    return mam_db_all(
        "SELECT ri.*, r.title AS recital_title, r.slug, r.status AS recital_status, r.starts_at, r.venue
           FROM recital_items ri JOIN recitals r ON r.id = ri.recital_id
          WHERE ri.student_id = ?
          ORDER BY COALESCE(r.starts_at, r.created_at) DESC, ri.id DESC",
        [$studentId]
    );
}

/** Admin listing with a proposal count, so the queue is visible at a glance. */
function mam_recital_admin_list(int $limit = 100): array {
    $lim = max(1, min(200, $limit));
    return mam_db_all(
        "SELECT r.*,
                (SELECT COUNT(*) FROM recital_items i WHERE i.recital_id = r.id AND i.status = 'proposed') AS proposed_count,
                (SELECT COUNT(*) FROM recital_items i WHERE i.recital_id = r.id AND i.status IN ('accepted','performed')) AS programmed_count
           FROM recitals r ORDER BY COALESCE(r.starts_at, r.created_at) DESC LIMIT $lim"
    );
}

/* ── notifications ─────────────────────────────────────────────────────────
   Every one of these is best-effort. A recital must never fail to be
   published because a mailbox was unreachable. */

function mam_recital_notify_decision(int $itemId, string $decision): void {
    if (!function_exists('mam_notify')) return;
    try {
        $it = mam_db_row('SELECT ri.*, r.title AS recital_title, r.slug FROM recital_items ri JOIN recitals r ON r.id = ri.recital_id WHERE ri.id = ?', [$itemId]);
        if (!$it) return;
        if ($decision === 'accepted') {
            mam_notify((int) $it['student_id'], 'recital.accepted',
                'You are on the programme for ' . $it['recital_title'],
                '"' . $it['title'] . '" has been accepted. Keep polishing — we will publish the running order soon.',
                '/recital/' . $it['slug']);
        } else {
            // Declining is the moment to be a teacher rather than a gatekeeper.
            mam_notify((int) $it['student_id'], 'recital.declined',
                'About your ' . $it['recital_title'] . ' submission',
                '"' . $it['title'] . '" is not on this programme. Your teacher can suggest what to bring to the next one — putting yourself forward is the hard part, and you did it.',
                '/portal/student/#recitals');
        }
    } catch (\Throwable $e) { /* never block a decision on a notification */ }
}

/** Tell performers and their guardians that the programme is live. */
function mam_recital_notify_programmed(int $recitalId): void {
    if (!function_exists('mam_notify')) return;
    try {
        $r = mam_recital($recitalId);
        if (!$r) return;
        $when = !empty($r['starts_at']) ? date('j M Y, H:i', strtotime((string) $r['starts_at'])) : 'a date to be confirmed';
        $seen = [];
        foreach (mam_recital_items($recitalId, ['accepted']) as $it) {
            $sid = (int) $it['student_id'];
            if (isset($seen[$sid])) continue;
            $seen[$sid] = true;
            mam_notify($sid, 'recital.programmed', 'The programme for ' . $r['title'] . ' is out',
                'You are performing on ' . $when . '. Share the programme with your family.', '/recital/' . $r['slug']);
            // Guardians get their own copy — the person who has to arrange the
            // lift is not usually the person holding the student login.
            if (function_exists('mam_parent_guardians_of')) {
                foreach (mam_parent_guardians_of($sid) as $g) {
                    mam_notify((int) $g['id'], 'recital.programmed', $r['title'] . ' — programme published',
                        $it['student_name'] . ' is performing on ' . $when . '.', '/recital/' . $r['slug']);
                }
            }
        }
    } catch (\Throwable $e) { /* publishing must not depend on the inbox */ }
}

function mam_recital_notify_cancelled(int $recitalId): void {
    if (!function_exists('mam_notify')) return;
    try {
        $r = mam_recital($recitalId);
        if (!$r) return;
        $seen = [];
        foreach (mam_recital_items($recitalId, ['accepted', 'proposed']) as $it) {
            $sid = (int) $it['student_id'];
            if (isset($seen[$sid])) continue;
            $seen[$sid] = true;
            $why = trim((string) ($r['cancelled_reason'] ?? ''));
            $body = 'We are sorry — this recital will not go ahead.' . ($why !== '' ? ' ' . $why : '') . ' Your teacher will be in touch about the next one.';
            mam_notify($sid, 'recital.cancelled', $r['title'] . ' has been cancelled', $body, '/portal/student/#recitals');
            // The guardian arranging the evening needs this more than anyone.
            if ((string) $it['status'] === 'accepted' && function_exists('mam_parent_guardians_of')) {
                foreach (mam_parent_guardians_of($sid) as $g) {
                    mam_notify((int) $g['id'], 'recital.cancelled', $r['title'] . ' has been cancelled', $body, '/recital/' . $r['slug']);
                }
            }
        }
    } catch (\Throwable $e) { /* a cancellation still stands if mail fails */ }
}

/* ── public shaping ────────────────────────────────────────────────────────
   Everything a logged-out visitor can see passes through these two functions.
   Treat them as the privacy boundary they are: a concert programme is meant to
   be forwarded to grandparents, so it goes out with no session behind it. */

/** The public face of a recital — no internal ids, no creator, no counts. */
function mam_recital_public_card(array $r): array {
    return [
        'slug'           => (string) $r['slug'],
        'title'          => (string) $r['title'],
        'subtitle'       => $r['subtitle'],
        'venue'          => $r['venue'],
        'starts_at'      => $r['starts_at'],
        'doors_open_at'  => $r['doors_open_at'],
        'status'         => (string) $r['status'],
        'description'    => $r['description'],
        'programme_note' => $r['programme_note'],
        'cancelled_reason' => (string) $r['status'] === 'cancelled' ? ($r['cancelled_reason'] ?? null) : null,
        'starts_iso'     => mam_recital_iso($r['starts_at'] ?? null),
        'url'            => '/recital/' . $r['slug'],
    ];
}

/**
 * How a performer is named in public.
 *
 * A printed concert programme names its performers — that is the honour, and
 * withholding it would make the programme meaningless. But this academy
 * teaches children and already runs a consent register (§8.4). So MEDIA
 * consent is what earns a full name on a page anyone can read; without it the
 * student still appears, still gets their piece printed, and is named as
 * FIRST NAME ONLY. (It was first name plus last initial until 2026-12-02;
 * NSPCC's guidance on publishing children's names is the first name alone, and
 * no source endorses the initial — a surname initial plus a school and a date is
 * often enough to find a child.)
 *
 * ⚠️ This used to borrow `mam_leaderboard_display_name()` behind a
 * `function_exists` guard, with this as the fallback. The cohort effort
 * leaderboard has been REMOVED (the 2026-08 portal redesign refuses a cohort
 * ranking outright), so the guard could never match again and the shorthand is
 * now stated here, where the rule actually belongs. Note the fallback was NOT
 * identical: `preg_split` on an empty string yields `['']`, so an empty name
 * returned '' rather than 'A student' — an unnamed performer in a printed
 * programme. Handled explicitly below.
 *
 * Never a silent omission: a child dropped from the programme because a form
 * was not signed would be the cruellest possible reading of a consent flag.
 */
function mam_recital_public_name(int $studentId, string $name): string {
    $full = function_exists('mam_consent_allows') ? mam_consent_allows($studentId, 'media') : true;
    if ($full) return $name;
    $trimmed = trim($name);
    if ($trimmed === '') return 'A student';
    $parts = preg_split('/\s+/', $trimmed) ?: [];
    return (string) $parts[0];
}

/**
 * One line of the public programme.
 *
 * The recording is deliberately NOT included. Takes are access-gated
 * (/api/media/take checks the caller), and publishing the URL on a page with
 * no session would hand out a recording of a child to anyone with the link —
 * exactly the policy that endpoint exists to prevent. Recordings appear in the
 * portals, where there is someone to check.
 */
function mam_recital_public_item(array $it): array {
    if (!empty($it['interval'])) {
        return ['interval' => true, 'title' => 'Interval', 'duration_min' => (int) $it['duration_min'], 'at' => $it['at']];
    }
    return [
        'position'     => $it['position'],
        'section'      => $it['section'],
        'performer'    => mam_recital_public_name((int) $it['student_id'], (string) $it['student_name']),
        'title'        => (string) $it['title'],
        'composer'     => $it['composer'],
        'arranger'     => $it['arranger'],
        'movement'     => $it['movement'],
        'instrument'   => $it['instrument'],
        'accompanist'  => $it['accompanist'] ?? null,
        'duration_min' => (int) $it['duration_min'],
        'at'           => $it['at'],
    ];
}

/* ── The recordings gallery ────────────────────────────────────────────────
   Listening back after the night.

   A RECITAL RECORDING IS NOT A PRACTICE TAKE, and the difference decides the
   access policy. A take is private work: /api/media/take lets the student,
   their own teacher, their own guardian and an admin hear it, and nobody else.
   Applying that rule to a recital gallery would give each parent a gallery
   containing exactly one child — which is not a gallery, it is a filing
   cabinet. The point of listening back is hearing the EVENING.

   So a published recital recording has its own, deliberately different gate:

     1. The recital must be COMPLETED. Nothing is listenable before the night;
        a programme is a promise, not an archive.
     2. The performer must have MEDIA consent. This is the same flag that earns
        a full name on the public programme, and it is the one that families
        actually understand as "you may record and share my child".
     3. The listener must be SIGNED IN to the academy. Not public — a recording
        of a child never goes on the open web, no matter how completed the
        recital is or how freely the family consented. The audience is the
        community that was in the room, or could have been.

   Staff attach the recording explicitly; nothing is published by accident. */

/** Audio submissions belonging to a student — what staff can attach. */
function mam_recital_available_recordings(int $studentId, int $limit = 30): array {
    $lim = max(1, min(100, $limit));
    return mam_db_all(
        "SELECT s.id, s.artifact_url, s.submitted_at, a.title AS assignment_title
           FROM submissions s
      LEFT JOIN assignments a ON a.id = s.assignment_id
          WHERE s.student_id = ? AND s.artifact_kind = 'audio' AND s.artifact_url IS NOT NULL
          ORDER BY s.id DESC LIMIT $lim",
        [$studentId]
    );
}

/**
 * Attach (or clear, with null) the recording published against a recital item.
 * The submission must belong to the SAME student as the item — publishing one
 * child's playing under another child's name on a programme is the worst
 * mistake this feature could make, so it is checked rather than trusted.
 */
function mam_recital_attach_recording(int $itemId, ?int $submissionId, ?int $by = null): bool {
    $it = mam_db_row('SELECT id, student_id, recital_id FROM recital_items WHERE id = ?', [$itemId]);
    if (!$it) throw new RuntimeException('not_found');

    if ($submissionId !== null) {
        $sub = mam_db_row('SELECT id, student_id, artifact_kind, artifact_url FROM submissions WHERE id = ?', [$submissionId]);
        if (!$sub) throw new RuntimeException('recording_not_found');
        if ((int) $sub['student_id'] !== (int) $it['student_id']) throw new RuntimeException('not_their_recording');
        if ((string) $sub['artifact_kind'] !== 'audio' || empty($sub['artifact_url'])) throw new RuntimeException('not_audio');
    }

    mam_db_update('recital_items', ['submission_id' => $submissionId], ['id' => $itemId]);
    if (function_exists('mam_audit')) {
        mam_audit($submissionId === null ? 'recital_recording_cleared' : 'recital_recording_attached',
            'recital_item', $itemId, ['submission' => $submissionId, 'by' => $by]);
    }
    return true;
}

/**
 * Is this recital item's recording publishable at all? (Rules 1 and 2 above —
 * the listener check is rule 3 and lives in mam_recital_can_hear.)
 */
function mam_recital_recording_published(int $itemId): bool {
    $row = mam_db_row(
        'SELECT ri.student_id, ri.submission_id, r.status
           FROM recital_items ri JOIN recitals r ON r.id = ri.recital_id
          WHERE ri.id = ?',
        [$itemId]
    );
    if (!$row) return false;
    if ($row['submission_id'] === null) return false;
    if ((string) $row['status'] !== 'completed') return false;
    if (function_exists('mam_consent_allows') && !mam_consent_allows((int) $row['student_id'], 'media')) return false;
    return true;
}

/**
 * May this signed-in user hear this item's recording?
 *
 * Being signed in is the whole audience test on top of the publication rules:
 * the academy community, never the open web. A performer, their guardian and
 * their teacher additionally keep access through the private-take route even
 * when the gallery rules do not apply — that is deliberate, and lives in
 * /api/media/take rather than here.
 */
function mam_recital_can_hear(?array $user, int $itemId): bool {
    if (!$user || (int) ($user['id'] ?? 0) < 1) return false;
    return mam_recital_recording_published($itemId);
}

/**
 * The gallery for a completed recital: every item whose recording may be
 * published, in running order.
 *
 * An item with no recording, or whose performer withheld media consent, is
 * simply absent — the gallery says nothing about why, because "no recording of
 * this child" is not a fact that needs explaining to a room full of other
 * families.
 */
function mam_recital_gallery(int $recitalId): array {
    $r = mam_recital($recitalId);
    if (!$r || (string) $r['status'] !== 'completed') return [];
    $out = [];
    foreach (mam_recital_items($recitalId, ['performed', 'accepted']) as $it) {
        if (!mam_recital_recording_published((int) $it['id'])) continue;
        $out[] = [
            'item_id'    => (int) $it['id'],
            'title'      => (string) $it['title'],
            'composer'   => $it['composer'],
            'movement'   => $it['movement'],
            'instrument' => $it['instrument'],
            // The gallery is signed-in only, but it is still a shared page, so
            // it follows the same naming rule as the printed programme.
            'performer'  => mam_recital_public_name((int) $it['student_id'], (string) $it['student_name']),
            'audio_url'  => '/api/media/recital-take?item=' . (int) $it['id'],
        ];
    }
    return $out;
}

/**
 * A guardian's view of one child's recital life: what is coming, and what they
 * have already played.
 *
 * `slot_at` is the clock time that child steps out — computed from the same
 * running order the printed programme uses, so a parent planning the evening
 * reads exactly what the programme says rather than a second, drifting answer.
 */
function mam_recital_for_guardian(int $studentId, ?int $guardianId = null): array {
    $upcoming = []; $past = [];
    foreach (mam_recital_for_student($studentId) as $it) {
        $status  = (string) $it['recital_status'];
        $itemSt  = (string) $it['status'];
        // A guardian is shown what is real: a piece on a published programme,
        // or one already performed. Proposals under consideration are the
        // student's own business until a teacher has decided.
        if (!in_array($itemSt, ['accepted', 'performed'], true)) continue;
        if (!in_array($status, ['programmed', 'completed'], true)) continue;
        // A child taken off a programme they were on is told directly
        // (mam_recital_staff_withdraw); the guardian list shows what is real.

        $slot = null;
        try {
            foreach (mam_recital_programme_full((int) $it['recital_id'])['items'] as $row) {
                if (!empty($row['id']) && (int) $row['id'] === (int) $it['id']) { $slot = $row['at']; break; }
            }
        } catch (\Throwable $e) { /* a missing programme must not hide the row */ }

        $entry = [
            'item_id'       => (int) $it['id'],
            'recital_title' => (string) $it['recital_title'],
            'slug'          => (string) $it['slug'],
            'venue'         => $it['venue'],
            'starts_at'     => mam_recital_iso($it['starts_at']),
            'title'         => (string) $it['title'],
            'composer'      => $it['composer'],
            'instrument'    => $it['instrument'],
            // A clock time on the recital's own day, read off the printed
            // programme — a label, not an instant.
            'slot_at'       => $slot,
            'programme_url' => '/recital/' . $it['slug'],
            'audio_url'     => mam_recital_recording_published((int) $it['id']) ? '/api/media/recital-take?item=' . (int) $it['id'] : null,
        ];
        // The evening's arrangements (recital-day.php): seats this guardian
        // reserved, and the adults named to collect the child. Upcoming only.
        if ($status === 'programmed' && $guardianId && function_exists('mam_recital_seats')) {
            $rid = (int) $it['recital_id'];
            $seats = mam_recital_seats($rid);
            $mine = mam_db_row('SELECT seats FROM recital_guests WHERE recital_id = ? AND user_id = ?', [$rid, $guardianId]);
            $entry['day'] = [
                'recital_id'   => $rid,
                'student_id'   => $studentId,
                'seats'        => $mine ? (int) $mine['seats'] : null,
                'per_performer'=> $seats['per_performer'],
                'seats_left'   => $seats['left'],
                'full'         => $seats['full'],
                'collectors'   => array_map(fn($c) => ['id' => (int) $c['id'], 'name' => (string) $c['name']],
                                    mam_db_all('SELECT id, name FROM recital_collectors WHERE recital_id = ? AND student_id = ? ORDER BY id', [$rid, $studentId])),
            ];
        }
        if ($status === 'completed') $past[] = $entry; else $upcoming[] = $entry;
    }
    return ['upcoming' => $upcoming, 'past' => $past];
}

/* ── Emailing the programme ────────────────────────────────────────────────
   Publishing a running order and leaving it in a portal assumes families log
   in. They do not, reliably, and the one thing they must not miss is when
   their child is on stage. So publishing sends the programme. */

/**
 * Email the running order to every performer and their guardians.
 *
 * Personalised: each recipient's own line is lifted to the top of the message
 * with the clock time in 30px type, because "you play at 18:39" is the fact
 * they opened the email for, and burying it in a list of twenty is how a
 * family arrives late.
 *
 * IDEMPOTENT via the `events` table, the same dedupe the reminder sweeps use.
 * Re-publishing a programme (open → programmed again after adding a piece) is
 * a normal thing for staff to do, and it must not mean everybody gets the
 * email twice. `$force` is the deliberate resend, for when the running order
 * really has changed and people need to know.
 *
 * NEVER THROWS. A recital is published the moment staff say so; a mail server
 * that is down cannot be allowed to undo that, and it certainly cannot be
 * allowed to leave the recital half-published.
 *
 * @return array{sent:int,skipped:int,recipients:int}
 */
function mam_recital_email_programme(int $recitalId, bool $force = false, ?int $by = null): array {
    $out = ['sent' => 0, 'skipped' => 0, 'recipients' => 0];
    if (!function_exists('mam_send') || !function_exists('mam_email_recital_programme')) return $out;
    // Honoured at the trigger point, like every other automation in this repo.
    if (function_exists('mam_automation_on') && !mam_automation_on('recital_programme') && !$force) return $out;

    try {
        $r = mam_recital($recitalId);
        if (!$r || !in_array((string) $r['status'], ['programmed', 'completed'], true)) return $out;

        if (!$force && function_exists('mam_db_row')) {
            $already = mam_db_row("SELECT id FROM events WHERE type = 'recital.programme_emailed' AND entity = 'recital' AND entity_id = ?", [$recitalId]);
            if ($already) { $out['skipped'] = 1; return $out; }
        }

        $prog  = mam_recital_programme_full($recitalId);
        $items = $prog['items'];
        if (!$items) return $out;

        // The email carries the same names the printed programme does, so a
        // family reading both does not see two different versions of a child.
        foreach ($items as &$row) {
            if (!empty($row['student_id'])) {
                $row['performer_display'] = mam_recital_public_name((int) $row['student_id'], (string) $row['student_name']);
            }
        }
        unset($row);

        $appUrl = rtrim((string) mam_env('APP_URL', ''), '/');
        $url    = $appUrl . '/recital/' . $r['slug'];
        $when   = !empty($r['starts_at']) ? date('j M', strtotime((string) $r['starts_at'])) : '';
        $subject = $r['title'] . ' — the programme' . ($when ? ' (' . $when . ')' : '');

        // One message per ADDRESS, not per item: a student with two pieces gets
        // one email, and a guardian of two performers gets one email naming the
        // first — not two competing copies of the same running order.
        $recipients = [];
        $addTo = function (array $u, int $itemId, string $lede, ?string $childName) use (&$recipients) {
            $email = trim((string) ($u['email'] ?? ''));
            if ($email === '') return;
            $key = strtolower($email);
            if (isset($recipients[$key])) return;
            $recipients[$key] = ['email' => $email, 'name' => (string) ($u['name'] ?? ''), 'item' => $itemId, 'lede' => $lede, 'child' => $childName];
        };

        foreach ($items as $it) {
            if (empty($it['id']) || empty($it['student_id'])) continue;
            $sid = (int) $it['student_id'];
            $stu = mam_db_row("SELECT id, name, email FROM users WHERE id = ? AND status = 'active'", [$sid]);
            if ($stu) $addTo($stu, (int) $it['id'], 'You perform at', null);
            if (function_exists('mam_parent_guardians_of')) {
                foreach (mam_parent_guardians_of($sid) as $g) {
                    $addTo($g, (int) $it['id'], trim(explode(' ', (string) $it['student_name'])[0] . ' performs at'), (string) $it['student_name']);
                }
            }
        }

        $out['recipients'] = count($recipients);
        foreach ($recipients as $rec) {
            $html = mam_email_recital_programme($r, $items, [
                'highlight_item_id' => $rec['item'],
                'highlight_lede'    => $rec['lede'],
                'url'               => $url,
            ]);
            // Each send is individually guarded: one bad address must not stop
            // the other nineteen families from being told.
            try {
                if (mam_send($rec['email'], $subject, $html, 'recital_programme', true)) $out['sent']++;
            } catch (\Throwable $e) { /* the outbox has already retained it */ }
        }

        if (function_exists('mam_event')) {
            mam_event('recital.programme_emailed', 'recital', $recitalId, ['sent' => $out['sent'], 'recipients' => $out['recipients'], 'by' => $by, 'forced' => $force]);
        }
        if (function_exists('mam_automation_touch')) mam_automation_touch('recital_programme');
        if (function_exists('mam_audit')) mam_audit('recital_programme_emailed', 'recital', $recitalId, $out + ['forced' => $force]);
    } catch (\Throwable $e) {
        if (function_exists('mam_log')) mam_log('warn', 'recital_programme_email_failed', ['recital' => $recitalId, 'error' => $e->getMessage()]);
    }
    return $out;
}

/**
 * The student's side of the Recital Hall in one read: the calls open for
 * submissions, what they have put forward, and the pieces they may offer.
 * Shared by GET /api/student/recitals and the student portal's Recitals screen.
 *
 * Only POLISHED or PERFORMED pieces may be offered — a recital is not the place
 * to debut something still being learned, and Repertoire is where a student
 * marks that transition. The public call card carries no row id (a logged-out
 * visitor has no use for one); a signed-in student proposes against it, so it
 * is added back here rather than widening the public shape.
 */
function mam_recital_student_view(int $studentId): array {
    $eligible = array_values(array_filter(
        mam_repertoire_list($studentId),
        fn($p) => in_array((string) $p['status'], ['polished', 'performed'], true)
    ));
    // Times go to the browser as instants with Lagos's offset, so a diaspora
    // family's phone does not read a Lagos wall time as its own.
    $calls = array_map(function (array $r) {
        $c = ['id' => (int) $r['id'], 'submissions_close_at' => mam_recital_iso($r['submissions_close_at'])] + mam_recital_public_card($r);
        $c['starts_at'] = mam_recital_iso($r['starts_at']);
        $c['doors_open_at'] = mam_recital_iso($r['doors_open_at']);
        return $c;
    }, mam_recital_open_calls());
    $subs = array_map(function (array $s) {
        $s['starts_at'] = mam_recital_iso($s['starts_at'] ?? null);
        return $s;
    }, mam_recital_for_student($studentId));
    return [
        'open_calls'  => $calls,
        'submissions' => $subs,
        'eligible'    => $eligible,
    ];
}
