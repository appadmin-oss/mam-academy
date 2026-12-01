<?php
/**
 * The admissions model (restructure §5 — schema v115).
 * ─────────────────────────────────────────────────────────────
 * One model for every way in. Each old intake table stays the SOURCE
 * (strangler): applications (kind student), summer_applications (summer),
 * scholarship_applications (scholarship), instructor_applications
 * (instructor). Beside them:
 *
 *   admission_applications  one header per application, keyed (source_table,
 *                           source_id): kind, the applicant and submitting
 *                           PERSON, relationship, intake, answers_json, and
 *                           ONE stage machine for every kind
 *   application_choices     course / level (NULL = assess) / programme / rank / mode
 *   admission_decisions     outcome, placement, aid, reason, expiry, acceptance
 *   admission_events        every stage move
 *   admission_notices       the family-notification outbox
 *
 * The stage machine, in the words a family reads:
 *   draft → submitted → under_review → assessment → decision_made →
 *   (offer_accepted) → enrolled | closed (declined / withdrawn / expired /
 *   duplicate / not this intake).
 * What each kind may do is ONE table keyed by kind (mam_adm_transitions()).
 *
 * The one writer is mam_adm_transition(): it writes the stage, the event, the
 * OLD status column (kept in step, so nothing that reads it breaks) and queues
 * the family's notification. Old writers that still exist (settlement, the
 * refund, the invoice expiry sweep, the faculty screen) keep working: they
 * write the old column and the header FOLLOWS (mam_adm_follow), never the
 * other way round, so neither side can drift.
 *
 * Nothing here merges or deletes. A possible duplicate (the same PERSON
 * applying twice, or through /apply and /summer) is shown on the console card
 * with a "close as duplicate" decision; it is never closed by code.
 */
declare(strict_types=1);

const MAM_ADM_KINDS = ['student', 'summer', 'scholarship', 'bursary', 'instructor'];
const MAM_ADM_STAGES = ['draft', 'submitted', 'under_review', 'assessment', 'decision_made', 'offer_accepted', 'enrolled', 'closed'];
const MAM_ADM_CLOSED_REASONS = ['declined', 'withdrawn', 'expired', 'duplicate', 'not_this_intake'];
const MAM_ADM_OUTCOMES = ['offer', 'waitlist', 'decline'];
const MAM_ADM_AID = ['scholarship', 'bursary', 'sibling', 'waiver'];

/** Kind → the old table it is copied from. Bursary is NOT here: a bursary is a
 *  guardian's request for aid on an enrolled learner's invoice (fees.php), not
 *  a way in — its outcome is aid on a decision, not an application of its own. */
const MAM_ADM_SOURCES = [
    'student' => 'applications', 'summer' => 'summer_applications',
    'scholarship' => 'scholarship_applications', 'instructor' => 'instructor_applications',
];

/** The academy's contact for admissions questions (the site footer's own). */
const MAM_ADM_CONTACT = ['email' => 'academy@mamcentre.org', 'phone' => '+234 704 444 6517', 'tel' => '+2347044446517'];

/* ── The one stage machine, per kind ─────────────────────────────────────── */

/**
 * Allowed moves, keyed by kind then from-stage. Each list is a SUPERSET of the
 * old per-kind machine mapped onto the new stages, so whatever an old writer
 * does can be followed without forcing.
 */
function mam_adm_transitions(): array {
    $student = [
        'draft'          => ['submitted', 'closed'],
        'submitted'      => ['under_review', 'assessment', 'decision_made', 'offer_accepted', 'enrolled', 'closed'],
        'under_review'   => ['assessment', 'decision_made', 'offer_accepted', 'enrolled', 'closed'],
        'assessment'     => ['under_review', 'decision_made', 'offer_accepted', 'enrolled', 'closed'],
        'decision_made'  => ['under_review', 'assessment', 'offer_accepted', 'enrolled', 'closed'],
        // under_review: a refunded tuition payment returns it to the office.
        'offer_accepted' => ['under_review', 'decision_made', 'enrolled', 'closed'],
        'enrolled'       => [],
        'closed'         => [],
    ];
    return [
        'student' => $student,
        'summer' => [
            'draft'         => ['submitted', 'closed'],
            'submitted'     => ['under_review', 'decision_made', 'closed'],
            'under_review'  => ['decision_made', 'closed'],
            'decision_made' => ['enrolled', 'closed'],
            // A confirmed place can still fall through after enrolment.
            'enrolled'      => ['closed'],
            'closed'        => [],
        ],
        'scholarship' => [
            'draft'          => ['submitted', 'closed'],
            'submitted'      => ['under_review', 'assessment', 'decision_made', 'closed'],
            'under_review'   => ['assessment', 'decision_made', 'closed'],
            'assessment'     => ['under_review', 'decision_made', 'closed'],
            'decision_made'  => ['under_review', 'offer_accepted', 'closed'],
            'offer_accepted' => ['closed'],
            'closed'         => [],
        ],
        'instructor' => [
            'draft'         => ['submitted', 'closed'],
            'submitted'     => ['under_review', 'assessment', 'decision_made', 'enrolled', 'closed'],
            'under_review'  => ['assessment', 'decision_made', 'enrolled', 'closed'],
            'assessment'    => ['under_review', 'decision_made', 'enrolled', 'closed'],
            'decision_made' => ['under_review', 'enrolled', 'closed'],
            'enrolled'      => [],
            // A declined candidate can be reopened (the old machine allowed it).
            'closed'        => ['under_review'],
        ],
        'bursary' => [
            'submitted'     => ['under_review', 'decision_made', 'closed'],
            'under_review'  => ['decision_made', 'closed'],
            'decision_made' => ['closed'],
            'closed'        => [],
        ],
    ];
}

function mam_adm_can(string $kind, string $from, string $to): bool {
    return in_array($to, mam_adm_transitions()[$kind][$from] ?? [], true);
}

/** The academy's proper name, as every page and letter spells it. */
const MAM_ACADEMY_NAME = 'MAM Academy';

/**
 * What the kind is called INSIDE a sentence ("your application to MAM Academy").
 * ⚠️ Never lowercase mam_adm_kind_label() to get this: the labels carry proper
 * names (MAM Academy, the Scholars Initiative), and strtolower() on the whole
 * string printed "your application to mam academy" on /offer and in letters.
 */
function mam_adm_kind_phrase(string $kind): string {
    return ['student' => 'application to ' . MAM_ACADEMY_NAME, 'summer' => 'summer programme application',
            'scholarship' => MAM_SCHOLARS_NAME . ' application', 'instructor' => 'faculty application',
            'bursary' => 'bursary application'][$kind] ?? 'application';
}

/** What the kind is called on a family's screen (the phrase, capitalised at its first letter only). */
function mam_adm_kind_label(string $kind): string {
    return ucfirst(mam_adm_kind_phrase($kind));
}

/** "Wale, your application to MAM Academy" / "Tobi’s application to MAM Academy" / "Your …". */
function mam_adm_kind_heading(string $kind, string $first, bool $forChild): string {
    $phrase = mam_adm_kind_phrase($kind);
    if ($first === '') return 'Your ' . $phrase;
    return $forChild ? $first . '’s ' . $phrase : $first . ', your ' . $phrase;
}

/** The office's short name for a kind (console). */
function mam_adm_kind_short(string $kind): string {
    return ['student' => 'Year-round', 'summer' => 'Summer', 'scholarship' => 'Scholars Initiative',
            'instructor' => 'Faculty', 'bursary' => 'Bursary'][$kind] ?? ucfirst($kind);
}

/** The steps a family sees on the timeline for a kind, in order. */
function mam_adm_steps(string $kind): array {
    switch ($kind) {
        case 'summer':
            return ['submitted' => 'Application received', 'under_review' => 'Under review', 'decision_made' => 'Decision', 'enrolled' => 'Enrolled'];
        case 'scholarship':
            return ['submitted' => 'Application received', 'under_review' => 'With the committee', 'assessment' => 'Interview',
                    'decision_made' => 'Decision', 'offer_accepted' => 'Award accepted'];
        case 'instructor':
            return ['submitted' => 'Application received', 'under_review' => 'With the faculty panel', 'assessment' => 'Interview',
                    'decision_made' => 'Decision', 'enrolled' => 'Joined the faculty'];
        case 'bursary':
            return ['submitted' => 'Request received', 'under_review' => 'Under review', 'decision_made' => 'Decision'];
        default:
            return ['submitted' => 'Application received', 'under_review' => 'Under review', 'assessment' => 'Assessment',
                    'decision_made' => 'Decision', 'offer_accepted' => 'Offer accepted', 'enrolled' => 'Enrolled'];
    }
}

/** Steps that a run may pass without reaching (they are not drawn as done). */
function mam_adm_optional_steps(string $kind): array {
    return $kind === 'student' ? ['assessment', 'offer_accepted'] : ['assessment', 'offer_accepted', 'under_review'];
}

/** The closed reasons, as a family reads them. */
function mam_adm_closed_label(string $kind, ?string $reason): string {
    $declined = ['scholarship' => 'Not awarded this time', 'instructor' => 'Not taken forward this time'][$kind] ?? 'Not offered a place this time';
    return ['declined' => $declined, 'withdrawn' => 'Withdrawn', 'expired' => 'Lapsed',
            'duplicate' => 'Closed: a repeat of another application', 'not_this_intake' => 'Not this intake'][(string) $reason] ?? 'Closed';
}

/** The stage label a family reads (with the outcome for a decision). */
function mam_adm_stage_label(string $kind, string $stage, ?string $closedReason = null, ?string $outcome = null): string {
    if ($stage === 'closed') return mam_adm_closed_label($kind, $closedReason);
    if ($stage === 'decision_made') {
        if ($outcome === 'waitlist') return 'On the waiting list';
        if ($outcome === 'offer') return ['scholarship' => 'Award offered', 'instructor' => 'Offer made', 'summer' => 'Place confirmed'][$kind] ?? 'Place offered';
        return 'Decision made';
    }
    if ($stage === 'draft') return 'Not sent yet';
    return mam_adm_steps($kind)[$stage] ?? ucfirst(str_replace('_', ' ', $stage));
}

/**
 * The stage label with what the decision adds: an accepted offer waiting for
 * its deposit reads "Offer accepted, deposit due", and an offer closed for an
 * unpaid deposit says so (admission-policy.php). Reads only.
 */
function mam_adm_stage_label_for(array $h, ?array $d): string {
    $kind = (string) $h['kind'];
    $stage = (string) $h['stage'];
    if ($d && (int) ($d['deposit_cents'] ?? 0) > 0) {
        if ($stage === 'offer_accepted') return empty($d['deposit_paid_at']) ? 'Offer accepted, deposit due' : 'Offer accepted, deposit paid';
        if ($stage === 'closed' && (string) ($d['response'] ?? '') === 'no_deposit') return 'Closed: deposit not paid';
    }
    return mam_adm_stage_label($kind, $stage, $h['closed_reason'] ?? null, $d['outcome'] ?? null);
}

/* ── Reading ─────────────────────────────────────────────────────────────── */

function mam_adm_get(int $id): ?array {
    return $id > 0 ? (mam_db_row('SELECT * FROM admission_applications WHERE id = ?', [$id]) ?: null) : null;
}

function mam_adm_for_source(string $table, int $id): ?array {
    return mam_db_row('SELECT * FROM admission_applications WHERE source_table = ? AND source_id = ?', [$table, $id]) ?: null;
}

function mam_adm_kind_of_table(string $table): ?string {
    $k = array_search($table, MAM_ADM_SOURCES, true);
    return $k === false ? null : (string) $k;
}

/** The current decision (the one not superseded), or null. */
function mam_adm_decision(int $id): ?array {
    return mam_db_row('SELECT * FROM admission_decisions WHERE admission_id = ? AND superseded_at IS NULL ORDER BY id DESC LIMIT 1', [$id]) ?: null;
}

/** The old row, as the per-kind shape needs it. */
function mam_adm_source_row(string $table, int $id): ?array {
    switch ($table) {
        case 'applications':
            return mam_db_row('SELECT a.*, c.first_name AS c_first, c.last_name AS c_last, c.email AS c_email, c.dob AS c_dob, c.phone AS c_phone
                                 FROM applications a LEFT JOIN customers c ON c.id = a.customer_id WHERE a.id = ?', [$id]) ?: null;
        case 'summer_applications':
        case 'scholarship_applications':
        case 'instructor_applications':
            return mam_db_row("SELECT * FROM $table WHERE id = ?", [$id]) ?: null;
    }
    return null;
}

/** id of a code in courses / levels / programs, or null. */
function mam_adm_code_id(string $table, ?string $code): ?int {
    $code = trim((string) $code);
    if ($code === '' || !in_array($table, ['courses', 'levels', 'programs'], true)) return null;
    $r = mam_db_row("SELECT id FROM $table WHERE code = ?", [$code]);
    return $r ? (int) $r['id'] : null;
}

/* ── Old status ↔ stage ──────────────────────────────────────────────────── */

/**
 * Map an old row's status onto the stage machine. Returns
 * ['stage','closed_reason','outcome'] or null for a status the copy does not
 * know (that row goes to the review queue — it is never guessed).
 * $closedHint names the closed reason when the writer knows it.
 */
function mam_adm_legacy_map(string $kind, array $row, ?string $closedHint = null): ?array {
    $st = strtolower(trim((string) ($row['status'] ?? '')));
    $m = static fn(string $stage, ?string $cr = null, ?string $o = null) => ['stage' => $stage, 'closed_reason' => $cr, 'outcome' => $o];
    switch ($kind) {
        case 'student':
            switch ($st) {
                case '': case 'pending': case 'submitted': return $m('submitted');
                case 'in_review': case 'reviewing': return $m('under_review');
                case 'accepted': return $m('decision_made', null, 'offer');
                case 'waitlisted': return $m('decision_made', null, 'waitlist');
                case 'paid': return $m('offer_accepted');
                case 'enrolled': return $m('enrolled');
                case 'expired': return $m('closed', 'expired');
                case 'cancelled': return $m('closed', $closedHint ?? mam_adm_student_closed_reason((int) ($row['id'] ?? 0)), null);
            }
            return null;
        case 'summer':
            switch ($st) {
                case '': case 'submitted': return $m('submitted');
                case 'confirmed': return $m('decision_made', null, 'offer');
                case 'waitlisted': return $m('decision_made', null, 'waitlist');
                case 'enrolled': return $m('enrolled');
                case 'rejected': return $m('closed', 'declined', 'decline');
                case 'cancelled': return $m('closed', $closedHint ?? 'withdrawn');
            }
            return null;
        case 'scholarship':
            switch ($st) {
                case '': case 'submitted': return $m('submitted');
                case 'reviewing': return $m('under_review');
                case 'awarded': return $m('decision_made', null, 'offer');
                case 'declined': return $m('closed', 'declined', 'decline');
            }
            return null;
        case 'instructor':
            switch ($st) {
                case '': case 'submitted': return $m('submitted');
                case 'reviewing': return $m('under_review');
                case 'approved': return $m('enrolled', null, 'offer');
                case 'declined': return $m('closed', 'declined', 'decline');
            }
            return null;
    }
    return null;
}

/**
 * Why a year-round application was 'cancelled', when nothing says so: the old
 * status served both a refusal (which must carry a reason the family read) and
 * a withdrawal (the console's "cancelled by an admin"). A decline decision
 * settles it; otherwise a written reason other than the default reads as a
 * refusal. Only the family-facing label depends on it; the reason itself is
 * shown either way.
 */
function mam_adm_student_closed_reason(int $appId): string {
    $h = mam_adm_for_source('applications', $appId);
    if ($h) {
        $d = mam_adm_decision((int) $h['id']);
        if ($d && $d['outcome'] === 'decline') return 'declined';
    }
    $ev = mam_db_row("SELECT reason FROM application_events WHERE application_id = ? AND to_status = 'cancelled' ORDER BY id DESC LIMIT 1", [$appId]);
    $r = strtolower(trim((string) ($ev['reason'] ?? '')));
    return ($r === '' || $r === 'cancelled by an admin' || $r === 'bulk update') ? 'withdrawn' : 'declined';
}

/** The old status a stage writes back (null = leave the old column as it is). */
function mam_adm_legacy_target(string $kind, string $stage, ?string $closedReason, ?string $outcome, string $current): ?string {
    switch ($kind) {
        case 'student':
            $t = ['submitted' => 'submitted', 'under_review' => 'in_review', 'assessment' => 'in_review', 'enrolled' => 'enrolled'][$stage] ?? null;
            if ($stage === 'decision_made') $t = $outcome === 'waitlist' ? 'waitlisted' : 'accepted';
            if ($stage === 'closed') $t = $closedReason === 'expired' ? 'expired' : 'cancelled';
            // 'in_review' from 'paid' is the refund path; from anything later it is not a step back the old machine knows.
            break;
        case 'summer':
            $t = null;
            if ($stage === 'decision_made') $t = $outcome === 'waitlist' ? 'waitlisted' : 'confirmed';
            if ($stage === 'enrolled') $t = 'enrolled';
            if ($stage === 'closed') $t = $closedReason === 'declined' ? 'rejected' : 'cancelled';
            break;
        case 'scholarship':
            $t = ['under_review' => 'reviewing', 'assessment' => 'reviewing'][$stage] ?? null;
            if ($stage === 'decision_made') $t = $outcome === 'offer' ? 'awarded' : 'reviewing';
            if ($stage === 'closed') $t = 'declined';
            break;
        case 'instructor':
            $t = ['under_review' => 'reviewing', 'assessment' => 'reviewing', 'decision_made' => 'reviewing', 'enrolled' => 'approved'][$stage] ?? null;
            if ($stage === 'closed') $t = 'declined';
            break;
        default:
            $t = null;
    }
    return ($t === null || $t === $current) ? null : $t;
}

/**
 * The old statuses a header's stage is consistent with. Two stages can share
 * one old status (the assessment and under review are both `in_review`; an
 * accepted offer is `accepted` until it is paid), so "in step" is membership,
 * not equality — otherwise following the old column would undo a move the old
 * machine has no word for.
 */
function mam_adm_compatible(string $kind, string $stage, ?string $closedReason, ?string $outcome): array {
    $wl = $outcome === 'waitlist';
    switch ($kind) {
        case 'student':
            return ['draft' => [], 'submitted' => ['', 'pending', 'submitted'], 'under_review' => ['in_review', 'reviewing'],
                    'assessment' => ['in_review', 'reviewing'], 'decision_made' => $wl ? ['waitlisted'] : ['accepted'],
                    'offer_accepted' => ['paid', 'accepted'], 'enrolled' => ['enrolled'],
                    'closed' => $closedReason === 'expired' ? ['expired'] : ['cancelled']][$stage] ?? [];
        case 'summer':
            return ['submitted' => ['', 'submitted'], 'under_review' => ['submitted'], 'decision_made' => $wl ? ['waitlisted'] : ['confirmed'],
                    'enrolled' => ['enrolled'], 'closed' => $closedReason === 'declined' ? ['rejected'] : ['cancelled']][$stage] ?? [];
        case 'scholarship':
            return ['submitted' => ['', 'submitted'], 'under_review' => ['reviewing'], 'assessment' => ['reviewing'],
                    'decision_made' => $wl ? ['reviewing'] : ['awarded'], 'offer_accepted' => ['awarded'], 'closed' => ['declined']][$stage] ?? [];
        case 'instructor':
            return ['submitted' => ['', 'submitted'], 'under_review' => ['reviewing'], 'assessment' => ['reviewing'], 'decision_made' => ['reviewing'],
                    'enrolled' => ['approved'], 'closed' => ['declined']][$stage] ?? [];
    }
    return [];
}

/**
 * Keep the OLD status column in step with a stage move, through each kind's
 * own rules (the old state machines stay enforced). Throws illegal_transition
 * when the old machine refuses, so the header never moves without it.
 */
function mam_adm_legacy_write(array $h, string $stage, ?string $closedReason, ?string $outcome, ?int $by, ?string $reason): ?string {
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']);
    if (!$row) return null;
    $cur = (string) ($row['status'] ?? '');
    $to = mam_adm_legacy_target((string) $h['kind'], $stage, $closedReason, $outcome, $cur);
    if ($to === null) return null;
    $now = date('Y-m-d H:i:s');
    switch ((string) $h['kind']) {
        case 'student':
            mam_admissions_legacy_write((int) $h['source_id'], $to, $by, $reason);
            break;
        case 'summer':
            if (!mam_summer_can_transition($cur, $to)) throw new RuntimeException('illegal_transition');
            $upd = ['status' => $to, 'updated_at' => $now];
            if ($reason !== null && trim($reason) !== '') $upd['decision_reason'] = mb_substr(trim($reason), 0, 2000);
            mam_db_update('summer_applications', $upd, ['id' => (int) $h['source_id']]);
            mam_audit('summer_status', 'summer_application', (int) $h['source_id'], ['from' => $cur, 'to' => $to, 'reason' => $reason, 'by' => $by]);
            break;
        case 'scholarship':
            mam_db_update('scholarship_applications', ['status' => $to], ['id' => (int) $h['source_id']]);
            mam_audit('scholarship_status', 'scholarship_application', (int) $h['source_id'], ['from' => $cur, 'to' => $to, 'by' => $by]);
            break;
        case 'instructor':
            if (!mam_faculty_app_can_transition($cur, $to)) throw new RuntimeException('illegal_transition');
            mam_db_update('instructor_applications', ['status' => $to], ['id' => (int) $h['source_id']]);
            mam_audit('faculty_app_status', 'instructor_application', (int) $h['source_id'], ['from' => $cur, 'to' => $to, 'by' => $by]);
            break;
    }
    return $to;
}

/* ── The header: shape, capture, follow ──────────────────────────────────── */

/**
 * The authored academic term an application is for — `admission_applications.intake_term_id`.
 *
 * Only ever an AUTHORED row of `academic_terms` (calendar.php); a computed
 * window has no id and is never stored. Never a guess: an application that
 * names no intake has none, and when no authored term matches the field stays
 * NULL and the header keeps its label (`intake_label`).
 *   • summer: the authored `summer` term of the application's session_year;
 *   • year-round: the term coded as `applications.session` (toni / medi /
 *     summer / domi) that had not yet ended on the day the application was
 *     submitted — the one the applicant could still join. No session, no term;
 *   • scholarship and faculty applications name no intake.
 */
function mam_adm_intake_term(string $kind, array $row): ?int {
    try {
        if ($kind === 'summer') {
            $y = (int) ($row['session_year'] ?? 0);
            if ($y <= 0) return null;
            $t = mam_db_row("SELECT id FROM academic_terms WHERE code = 'summer' AND year_label = ? ORDER BY starts_on LIMIT 1", [(string) $y]);
            return $t ? (int) $t['id'] : null;
        }
        if ($kind === 'student') {
            $code = strtolower(trim((string) ($row['session'] ?? '')));
            if (!in_array($code, ['toni', 'medi', 'summer', 'domi'], true)) return null;
            $on = substr((string) ($row['created_at'] ?? ''), 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $on)) return null;
            $t = mam_db_row('SELECT id FROM academic_terms WHERE code = ? AND ends_on >= ? ORDER BY starts_on LIMIT 1', [$code, $on]);
            return $t ? (int) $t['id'] : null;
        }
    } catch (Throwable $e) {
        mam_log('warn', 'admission_intake_term_failed', ['kind' => $kind, 'err' => $e->getMessage()]);
    }
    return null;
}

/** The header fields and choices an old row gives. Pure apart from code lookups. */
function mam_adm_shape(string $kind, array $row): array {
    $norm = static fn($e) => function_exists('mam_id_norm_email') ? mam_id_norm_email((string) $e) : strtolower(trim((string) $e));
    $json = static fn(array $a) => json_encode(array_filter($a, static fn($v) => $v !== null && $v !== ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $out = ['kind' => $kind, 'choices' => [], 'intake_term_id' => mam_adm_intake_term($kind, $row)];
    switch ($kind) {
        case 'student':
            $hold = mam_application_identity_held($row);
            $first = (string) ($hold['submitted']['first_name'] ?? $row['c_first'] ?? '');
            $last = (string) ($hold['submitted']['last_name'] ?? $row['c_last'] ?? '');
            $contact = mam_application_contact($row);
            $out += [
                'reference' => (string) $row['reference'],
                'applicant_name' => trim($first . ' ' . $last),
                'applicant_email' => $norm($row['c_email'] ?? ''),
                'guardian_name' => trim((string) ($row['parent_name'] ?? '')) ?: null,
                'guardian_email' => $norm($row['parent_email'] ?? '') ?: null,
                'applicant_dob' => mam_id_date((string) ($hold['submitted']['dob'] ?? $row['c_dob'] ?? '')),
                'relationship' => $contact['guardian'] ? 'guardian' : 'self',
                'intake_label' => trim((string) ($row['session'] ?? '')) !== '' ? ucfirst((string) $row['session']) . ' session' : null,
                'needs_assessment' => mam_enrol_needs_assessment($row) !== null ? 1 : 0,
                'submitted_at' => (string) ($row['created_at'] ?? '') ?: null,
                'answers_json' => $json(['pathway' => $row['pathway'] ?? null, 'focus' => $row['program'] ?? null, 'experience' => $row['experience'] ?? null,
                    'goals' => $row['goals'] ?? null, 'referrer' => $row['referrer'] ?? null, 'courses_label' => $row['courses_label'] ?? null,
                    'extra_courses' => (int) ($row['extra_courses'] ?? 0) ?: null, 'program_track' => $row['program_track'] ?? null,
                    'readiness' => $row['readiness_signal'] ?? null, 'identity_held' => $hold ? true : null]),
            ];
            $courseCode = mam_enrol_course_code((string) ($row['discipline'] ?? ''));
            $levelled = in_array((string) ($row['pathway'] ?? ''), ['standard', 'certified-musician', 'grand-musician'], true);
            // ONE choice row, Grand included: Grand is one instrument in all three
            // expressions (the owner, 2026-11-28), recorded as expression 'all'.
            $out['choices'][] = [
                'choice_rank' => 1,
                'course_id' => mam_adm_code_id('courses', $courseCode),
                'level_id' => mam_adm_code_id('levels', (string) ($row['level'] ?? '')),
                'programme_id' => mam_adm_code_id('programs', mam_enrol_programme_code($row['pathway'] ?? null, $row['program_track'] ?? null)),
                'mode' => (string) ($row['mode'] ?? '') ?: null,
                'expression' => (string) ($row['expression'] ?? '') ?: null,
                'instrument_text' => (string) ($row['discipline'] ?? '') ?: null,
                'needs_assessment' => ($courseCode === null || ($levelled && trim((string) ($row['level'] ?? '')) === '')) ? 1 : 0,
            ];
            break;
        case 'summer':
            $c = mam_summer_contact($row);
            $courseCode = mam_enrol_course_code((string) ($row['discipline'] ?? ''));
            $out += [
                'reference' => (string) $row['reference'],
                'applicant_name' => trim((string) $row['first_name'] . ' ' . (string) $row['last_name']),
                'applicant_email' => $norm($row['email'] ?? ''),
                'guardian_name' => trim((string) ($row['guardian_name'] ?? '')) ?: null,
                'guardian_email' => $norm($row['guardian_email'] ?? '') ?: null,
                'applicant_dob' => mam_id_date((string) ($row['dob'] ?? '')),
                'relationship' => $c['guardian'] ? 'guardian' : 'self',
                'intake_label' => 'Summer ' . ((int) ($row['session_year'] ?? 0) ?: (int) date('Y')),
                'needs_assessment' => $courseCode === null ? 1 : 0,
                'submitted_at' => (string) ($row['created_at'] ?? '') ?: null,
                'answers_json' => $json(['experience' => $row['experience'] ?? null, 'goals' => $row['goals'] ?? null, 'referrer' => $row['referrer'] ?? null,
                    'session_year' => $row['session_year'] ?? null, 'fee_snapshot_usd' => $row['fee_snapshot_usd'] ?? null,
                    'country' => $row['country'] ?? null, 'city' => $row['city'] ?? null, 'identity_held' => !empty($row['identity_hold']) ? true : null]),
            ];
            $out['choices'][] = ['choice_rank' => 1, 'course_id' => mam_adm_code_id('courses', $courseCode), 'level_id' => null,
                'programme_id' => mam_adm_code_id('programs', MAM_SUMMER_PROGRAMME_CODE), 'mode' => null, 'expression' => null,
                'instrument_text' => (string) ($row['discipline'] ?? '') ?: null, 'needs_assessment' => $courseCode === null ? 1 : 0];
            break;
        case 'scholarship':
            $out += [
                'reference' => (string) $row['reference'],
                'applicant_name' => trim((string) $row['full_name']),
                'applicant_email' => $norm($row['email'] ?? ''),
                'guardian_name' => null, 'guardian_email' => null, 'applicant_dob' => null,
                'relationship' => 'self', 'intake_label' => null, 'needs_assessment' => 0,
                'submitted_at' => (string) ($row['created_at'] ?? '') ?: null,
                'answers_json' => $json(['age_band' => $row['age_band'] ?? null, 'experience' => $row['experience'] ?? null,
                    'financial_need' => $row['financial_need'] ?? null, 'musical_journey' => $row['musical_journey'] ?? null,
                    'values_alignment' => $row['values_alignment'] ?? null, 'community_impact' => $row['community_impact'] ?? null,
                    'commitment_ack' => (int) ($row['commitment_ack'] ?? 0) ?: null, 'readiness' => $row['readiness_signal'] ?? null,
                    'application_reference' => $row['application_reference'] ?? null]),
            ];
            break;
        case 'instructor':
            $out += [
                'reference' => 'FAC-' . (int) $row['id'],
                'applicant_name' => trim((string) ($row['full_name'] ?? '')),
                'applicant_email' => $norm($row['email'] ?? ''),
                'guardian_name' => null, 'guardian_email' => null, 'applicant_dob' => null,
                'relationship' => 'self', 'intake_label' => null, 'needs_assessment' => 0,
                'submitted_at' => (string) (($row['submitted_at'] ?? '') ?: ($row['created_at'] ?? '')) ?: null,
                'answers_json' => $json(['disciplines' => $row['disciplines'] ?? null, 'experience_years' => $row['experience_years'] ?? null,
                    'location' => $row['location'] ?? null, 'qualifications' => $row['qualifications'] ?? null,
                    'teaching_modes' => $row['teaching_modes'] ?? null, 'weekly_hours' => $row['weekly_hours'] ?? null,
                    'earliest_start' => $row['earliest_start'] ?? null, 'readiness' => $row['readiness_signal'] ?? null]),
            ];
            $rank = 0;
            foreach (mam_db_all('SELECT course_id, level_id FROM instructor_application_subjects WHERE application_id = ? ORDER BY id', [(int) $row['id']]) as $s) {
                $out['choices'][] = ['choice_rank' => ++$rank, 'course_id' => (int) $s['course_id'] ?: null, 'level_id' => $s['level_id'] !== null ? (int) $s['level_id'] : null,
                    'programme_id' => null, 'mode' => null, 'expression' => null, 'instrument_text' => null, 'needs_assessment' => 0];
            }
            break;
    }
    return $out;
}

/**
 * The applicant and submitting PERSON for an old row, read from the identity
 * module — never made here, and never by address alone. An application held
 * for identity (its address belongs to someone else) has no person until the
 * office decides who it is.
 */
function mam_adm_people(string $kind, array $row, array $shape): array {
    $p = null;
    try {
        switch ($kind) {
            case 'student':
                if (mam_application_identity_held($row) !== null) break;
                $p = mam_id_ref_person('applications', (int) $row['id']) ?: mam_id_ref_person('customers', (int) ($row['customer_id'] ?? 0));
                if (!$p && !empty($row['customer_id'])) {
                    $u = mam_db_row('SELECT id FROM users WHERE customer_id = ? ORDER BY id LIMIT 1', [(int) $row['customer_id']]);
                    if ($u) $p = mam_id_person_for_user((int) $u['id']);
                }
                break;
            case 'summer':
                if (!empty($row['identity_hold'])) break;
                $p = mam_id_ref_person('summer_applications', (int) $row['id'])
                    ?: mam_id_match_person((string) $row['email'], $shape['applicant_name'], (string) ($row['dob'] ?? ''));
                break;
            case 'scholarship':
            case 'instructor':
                $p = mam_id_match_person((string) ($row['email'] ?? ''), $shape['applicant_name'], null);
                break;
        }
    } catch (Throwable $e) { $p = null; }
    $by = null;
    if ($p && $shape['relationship'] === 'self') $by = $p;
    if ($p && $shape['relationship'] === 'guardian' && !empty($shape['guardian_email'])) {
        $g = mam_db_all("SELECT DISTINCT g.guardian_person_id FROM guardianships g
                           JOIN contact_points cp ON cp.person_id = g.guardian_person_id AND cp.kind = 'email' AND cp.value_norm = ?
                          WHERE g.learner_person_id = ? AND g.status <> 'ended'", [(string) $shape['guardian_email'], $p]);
        if (count($g) === 1) $by = (int) $g[0]['guardian_person_id'];
    }
    return ['applicant' => $p ?: null, 'submitted_by' => $by];
}

/** Write the choices when they differ from what is stored (a rerun changes nothing). */
function mam_adm_write_choices(int $admId, array $choices): bool {
    $cols = ['choice_rank', 'course_id', 'level_id', 'programme_id', 'mode', 'expression', 'instrument_text', 'needs_assessment'];
    $have = mam_db_all('SELECT ' . implode(', ', $cols) . ' FROM application_choices WHERE admission_id = ? ORDER BY choice_rank', [$admId]);
    $sig = static fn(array $rows) => json_encode(array_map(static fn($r) => array_map(static fn($c) => $r[$c] === null ? null : (string) $r[$c], array_combine($cols, $cols)), $rows));
    if ($sig($have) === $sig($choices)) return false;
    mam_db()->prepare('DELETE FROM application_choices WHERE admission_id = ?')->execute([$admId]);
    foreach ($choices as $c) mam_db_insert('application_choices', ['admission_id' => $admId] + array_intersect_key($c, array_flip($cols)));
    return true;
}

/**
 * Create or refresh the header for an old row. Returns the admission id, or
 * null when the old row is missing or its status is one nobody mapped (the
 * copy queues that for a person). Never moves the stage of an existing header
 * — that is mam_adm_follow()'s job — and never repoints a person already set.
 *
 * $o: source ('capture' | 'copy'), actor.
 */
function mam_adm_capture(string $table, int $id, array $o = []): ?int {
    $kind = mam_adm_kind_of_table($table);
    if ($kind === null || $id <= 0) return null;
    $row = mam_adm_source_row($table, $id);
    if (!$row) return null;
    $shape = mam_adm_shape($kind, $row);
    $people = mam_adm_people($kind, $row, $shape);
    $now = date('Y-m-d H:i:s');
    $fields = array_intersect_key($shape, array_flip(['reference', 'applicant_name', 'applicant_email', 'guardian_name', 'guardian_email',
        'applicant_dob', 'relationship', 'intake_label', 'needs_assessment', 'submitted_at', 'answers_json']));
    $existing = mam_adm_for_source($table, $id);
    if ($existing) {
        $upd = [];
        foreach ($fields as $k => $v) {
            if ((string) ($existing[$k] ?? '') !== (string) ($v ?? '')) $upd[$k] = $v;
        }
        if (empty($existing['applicant_person_id']) && $people['applicant']) $upd['applicant_person_id'] = $people['applicant'];
        if (empty($existing['submitted_by_person_id']) && $people['submitted_by']) $upd['submitted_by_person_id'] = $people['submitted_by'];
        // Filled once an authored term matches; never repointed afterwards (a
        // term's dates edited later must not move an application between terms).
        if (empty($existing['intake_term_id']) && !empty($shape['intake_term_id'])) $upd['intake_term_id'] = (int) $shape['intake_term_id'];
        if ((string) ($existing['legacy_status'] ?? '') !== (string) ($row['status'] ?? '')) $upd['legacy_status'] = (string) ($row['status'] ?? '');
        if ($upd) { $upd['updated_at'] = $now; mam_db_update('admission_applications', $upd, ['id' => (int) $existing['id']]); }
        mam_adm_write_choices((int) $existing['id'], $shape['choices']);
        return (int) $existing['id'];
    }
    $map = mam_adm_legacy_map($kind, $row);
    if ($map === null) return null;
    $admId = (int) mam_db_insert('admission_applications', $fields + [
        'kind' => $kind, 'source_table' => $table, 'source_id' => $id,
        'applicant_person_id' => $people['applicant'], 'submitted_by_person_id' => $people['submitted_by'],
        'intake_term_id' => $shape['intake_term_id'] ?: null,
        'stage' => $map['stage'], 'closed_reason' => $map['closed_reason'], 'legacy_status' => (string) ($row['status'] ?? ''),
        'stage_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    mam_adm_write_choices($admId, $shape['choices']);
    mam_db_insert('admission_events', ['admission_id' => $admId, 'from_stage' => null, 'to_stage' => $map['stage'], 'closed_reason' => $map['closed_reason'],
        'what' => ($o['source'] ?? 'capture') === 'copy' ? 'copied' : 'captured',
        'reason' => 'From ' . $table . ' (status ' . ((string) ($row['status'] ?? '') ?: 'none') . ')', 'actor_id' => mam_adm_actor($o['actor'] ?? null)]);
    // A decision the old status already records (an offer, a waiting-list place,
    // a refusal) is carried as one — marked as copied, not as someone's new act.
    if ($map['outcome'] !== null) mam_adm_decision_insert($admId, $map['outcome'], ['source' => 'legacy',
        'reason' => $map['outcome'] === 'decline' ? mam_adm_legacy_reason($kind, $row) : null]);
    return $admId;
}

/** The reason the old row recorded for a refusal, if any. */
function mam_adm_legacy_reason(string $kind, array $row): ?string {
    if ($kind === 'summer') return trim((string) ($row['decision_reason'] ?? '')) ?: null;
    if ($kind === 'student') {
        $ev = mam_db_row("SELECT reason FROM application_events WHERE application_id = ? AND to_status = 'cancelled' AND reason IS NOT NULL AND reason <> '' ORDER BY id DESC LIMIT 1", [(int) $row['id']]);
        return $ev ? (string) $ev['reason'] : null;
    }
    return null;
}

function mam_adm_actor($by): ?int { return $by !== null && (int) $by > 0 ? (int) $by : null; }

/**
 * An old writer moved the old status: bring the header into step. Dual-write
 * discipline: logs and never throws, because the old write has already
 * happened and must not be undone by the new model. Creates the header when
 * there is none (a row from before the copy).
 */
function mam_adm_follow(string $table, int $id, ?int $by = null, ?string $reason = null, array $o = []): ?int {
    try {
        $h = mam_adm_for_source($table, $id);
        if (!$h) return mam_adm_capture($table, $id, ['actor' => $by]);
        $row = mam_adm_source_row($table, $id);
        if (!$row) return (int) $h['id'];
        $map = mam_adm_legacy_map((string) $h['kind'], $row, $o['closed_reason'] ?? null);
        if ($map === null) return (int) $h['id'];
        $cur = mam_adm_decision((int) $h['id']);
        $inStep = in_array(strtolower((string) ($row['status'] ?? '')),
            mam_adm_compatible((string) $h['kind'], (string) $h['stage'], $h['closed_reason'] ?? null, $cur['outcome'] ?? null), true);
        // A writer that names why it closes overrides the inferred reason.
        if ($inStep && $map['stage'] === 'closed' && isset($o['closed_reason']) && $o['closed_reason'] !== $h['closed_reason']) $inStep = false;
        if (!$inStep) {
            mam_adm_transition((int) $h['id'], $map['stage'], ['force' => true, 'legacy' => false, 'notify' => false, 'actor' => $by,
                'reason' => $reason, 'closed_reason' => $map['closed_reason'], 'what' => 'followed']);
        } elseif ((string) ($h['legacy_status'] ?? '') !== (string) ($row['status'] ?? '')) {
            mam_db_update('admission_applications', ['legacy_status' => (string) ($row['status'] ?? ''), 'updated_at' => date('Y-m-d H:i:s')], ['id' => (int) $h['id']]);
        }
        if ($map['outcome'] !== null) {
            $d = mam_adm_decision((int) $h['id']);
            if (!$d || $d['outcome'] !== $map['outcome']) {
                mam_adm_decision_insert((int) $h['id'], $map['outcome'], ['source' => 'legacy', 'by' => $by,
                    'reason' => $map['outcome'] === 'decline' ? ($reason ?? mam_adm_legacy_reason((string) $h['kind'], $row)) : null]);
            }
        }
        return (int) $h['id'];
    } catch (Throwable $e) {
        mam_log('warn', 'admission_follow_failed', ['table' => $table, 'id' => $id, 'err' => $e->getMessage()]);
        return null;
    }
}

/** The header for an old row, made if missing. Throws not_found when there is no such row. */
function mam_adm_ensure(string $table, int $id): int {
    $h = mam_adm_for_source($table, $id);
    if ($h) return (int) $h['id'];
    $aid = mam_adm_capture($table, $id);
    if (!$aid) throw new RuntimeException('application_not_found');
    return $aid;
}

/** Bring an existing header up to date with its old row before acting on it. */
function mam_adm_refresh(int $id): ?array {
    $h = mam_adm_get($id);
    if (!$h) return null;
    mam_adm_follow((string) $h['source_table'], (int) $h['source_id']);
    mam_adm_capture((string) $h['source_table'], (int) $h['source_id']);
    return mam_adm_get($id);
}

/* ── The one writer ──────────────────────────────────────────────────────── */

/**
 * Move an application to a stage: the per-kind table, the event, the old
 * status kept in step, the family's notification, the audit.
 *
 * $o: actor, reason, closed_reason (required for 'closed'), outcome (the
 *     decision a decision_made move writes back as), duplicate_of,
 *     notify (default true), force (follow only: the old writer already moved),
 *     legacy (default true: write the old column), what (event label).
 * Throws RuntimeException: not_found, bad_stage, closed_reason_required,
 * illegal_transition. Returns ['ok','changed','from','to','event_id','notice'].
 */
function mam_adm_transition(int $id, string $to, array $o = []): array {
    $h = mam_adm_get($id);
    if (!$h) throw new RuntimeException('not_found');
    if (!in_array($to, MAM_ADM_STAGES, true)) throw new RuntimeException('bad_stage');
    $cr = $to === 'closed' ? ($o['closed_reason'] ?? null) : null;
    if ($to === 'closed' && !in_array($cr, MAM_ADM_CLOSED_REASONS, true)) throw new RuntimeException('closed_reason_required');
    $from = (string) $h['stage'];
    $kind = (string) $h['kind'];
    $redecide = $from === $to && $to === 'decision_made' && !empty($o['outcome']);
    if ($from === $to && !$redecide && ($to !== 'closed' || $cr === $h['closed_reason'])) {
        return ['ok' => true, 'changed' => false, 'from' => $from, 'to' => $to, 'event_id' => null, 'notice' => null];
    }
    if (empty($o['force']) && !$redecide && !mam_adm_can($kind, $from, $to)) throw new RuntimeException('illegal_transition');
    if (!empty($o['force']) && !$redecide && $from !== $to && !mam_adm_can($kind, $from, $to)) {
        mam_log('info', 'admission_followed_outside_table', ['id' => $id, 'kind' => $kind, 'from' => $from, 'to' => $to]);
    }
    $by = mam_adm_actor($o['actor'] ?? null);
    $reason = isset($o['reason']) && trim((string) $o['reason']) !== '' ? trim((string) $o['reason']) : null;
    $db = mam_db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        if (($o['legacy'] ?? true) !== false) mam_adm_legacy_write($h, $to, $cr, $o['outcome'] ?? null, $by, $reason);
        $src = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']);
        $now = date('Y-m-d H:i:s');
        $upd = ['stage' => $to, 'closed_reason' => $cr, 'stage_at' => $now, 'updated_at' => $now,
                'legacy_status' => $src ? (string) ($src['status'] ?? '') : $h['legacy_status']];
        if (isset($o['duplicate_of'])) $upd['duplicate_of'] = (int) $o['duplicate_of'] ?: null;
        if ($redecide) unset($upd['stage_at']);
        mam_db_update('admission_applications', $upd, ['id' => $id]);
        $eventId = (int) mam_db_insert('admission_events', ['admission_id' => $id, 'from_stage' => $from, 'to_stage' => $to, 'closed_reason' => $cr,
            'what' => (string) ($o['what'] ?? ($redecide ? 'decision' : 'stage')), 'reason' => $reason !== null ? mb_substr($reason, 0, 2000) : null, 'actor_id' => $by]);
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mam_audit('admission_transition', 'admission', $id, ['kind' => $kind, 'from' => $from, 'to' => $to, 'closed_reason' => $cr, 'by' => $by, 'what' => $o['what'] ?? 'stage']);
    $notice = null;
    if (($o['notify'] ?? true) !== false) {
        $tpl = mam_adm_notice_template($to, $cr, $o['outcome'] ?? null);
        if ($tpl !== null) $notice = mam_adm_notify($id, $tpl, $eventId);
    }
    return ['ok' => true, 'changed' => true, 'from' => $from, 'to' => $to, 'event_id' => $eventId, 'notice' => $notice];
}

/** Which notification a stage move sends (null = none: under review is shown on /status, not mailed). */
function mam_adm_notice_template(string $to, ?string $closedReason, ?string $outcome): ?string {
    if ($to === 'decision_made') return $outcome ? 'decision_' . $outcome : null;
    if ($to === 'closed') return $closedReason === 'declined' ? 'decision_decline' : 'closed_' . (string) $closedReason;
    if ($to === 'assessment' || $to === 'enrolled') return $to;
    return null;
}

/* ── Decisions ───────────────────────────────────────────────────────────── */

/** Insert a decision, superseding the current one. Low-level: no stage move, no mail. */
function mam_adm_decision_insert(int $admId, string $outcome, array $d = []): int {
    if (!in_array($outcome, MAM_ADM_OUTCOMES, true)) throw new RuntimeException('bad_outcome');
    $now = date('Y-m-d H:i:s');
    mam_db()->prepare('UPDATE admission_decisions SET superseded_at = ? WHERE admission_id = ? AND superseded_at IS NULL')->execute([$now, $admId]);
    return (int) mam_db_insert('admission_decisions', [
        'admission_id' => $admId, 'outcome' => $outcome,
        'course_id' => $d['course_id'] ?? null, 'level_id' => $d['level_id'] ?? null, 'programme_id' => $d['programme_id'] ?? null,
        'cohort_id' => $d['cohort_id'] ?? null,
        'aid_kind' => $d['aid_kind'] ?? null, 'aid_pct' => $d['aid_pct'] ?? null, 'aid_amount' => $d['aid_amount'] ?? null, 'aid_note' => $d['aid_note'] ?? null,
        'reason_for_family' => isset($d['reason']) && trim((string) $d['reason']) !== '' ? mb_substr(trim((string) $d['reason']), 0, 2000) : null,
        'decided_by' => mam_adm_actor($d['by'] ?? null), 'decided_at' => $now,
        'expires_at' => $d['expires_at'] ?? null, 'source' => $d['source'] ?? 'office',
        'held_at' => !empty($d['hold']) ? $now : null,
        'reason_code' => isset($d['reason_code']) && trim((string) $d['reason_code']) !== '' ? mb_substr(trim((string) $d['reason_code']), 0, 32) : null,
    ]);
}

/**
 * Take a decision — every kind, one function. Writes admission_decisions
 * (history kept), moves the stage (an offer or a waiting-list place to
 * decision_made, a refusal to closed/declined) through mam_adm_transition, and
 * sends the family their letter.
 *
 * $d: outcome (offer|waitlist|decline), reason (what the family reads —
 *     required for a decline), course / level / programme (codes) or *_id,
 *     cohort_id, aid_kind (scholarship|bursary|sibling|waiver), aid_pct /
 *     aid_amount, aid_note, expires_at (Y-m-d), notify (default true).
 * Throws: not_found, bad_outcome, reason_required, illegal_transition,
 *         bad_aid, aid_needs_amount.
 */
function mam_adm_decide(int $id, array $d, ?int $by = null): array {
    $h = mam_adm_refresh($id);
    if (!$h) throw new RuntimeException('not_found');
    $outcome = (string) ($d['outcome'] ?? '');
    if (!in_array($outcome, MAM_ADM_OUTCOMES, true)) throw new RuntimeException('bad_outcome');
    $reason = trim((string) ($d['reason'] ?? ''));
    if ($outcome === 'decline' && $reason === '') throw new RuntimeException('reason_required');
    $aid = trim((string) ($d['aid_kind'] ?? ''));
    if ($aid !== '' && !in_array($aid, MAM_ADM_AID, true)) throw new RuntimeException('bad_aid');
    $pct = isset($d['aid_pct']) && $d['aid_pct'] !== '' && $d['aid_pct'] !== null ? (float) $d['aid_pct'] : null;
    $amt = isset($d['aid_amount']) && trim((string) $d['aid_amount']) !== '' ? trim((string) $d['aid_amount']) : null;
    if ($aid !== '' && $pct === null && $amt === null) throw new RuntimeException('aid_needs_amount');
    if ($pct !== null && ($pct <= 0 || $pct > 100)) throw new RuntimeException('aid_needs_amount');
    if ($outcome !== 'offer') { $aid = ''; $pct = null; $amt = null; }

    $to = $outcome === 'decline' ? 'closed' : 'decision_made';
    $from = (string) $h['stage'];
    $cur = mam_adm_decision($id);
    $id_of = static fn(string $t, $code, $idv) => $idv !== null && (int) $idv > 0 ? (int) $idv : mam_adm_code_id($t, is_string($code) ? $code : null);
    $placement = [
        'course_id' => $id_of('courses', $d['course'] ?? null, $d['course_id'] ?? null),
        'level_id' => $id_of('levels', $d['level'] ?? null, $d['level_id'] ?? null),
        'programme_id' => $id_of('programs', $d['programme'] ?? null, $d['programme_id'] ?? null),
        'cohort_id' => isset($d['cohort_id']) && (int) $d['cohort_id'] > 0 ? (int) $d['cohort_id'] : null,
    ];
    // Re-asserting the decision already in force is not a new decision (and not
    // a second letter): the old console treated "same status" as no change.
    if ($from === $to && $cur && $cur['outcome'] === $outcome && $to !== 'decision_made') {
        return ['ok' => true, 'changed' => false, 'from' => $from, 'to' => $to, 'decision_id' => (int) $cur['id'], 'emailed' => false, 'notice' => null];
    }
    if ($from === $to && $cur && $cur['outcome'] === $outcome && $to === 'decision_made'
        && !array_filter($placement) && $aid === '' && $reason === '') {
        return ['ok' => true, 'changed' => false, 'from' => $from, 'to' => $to, 'decision_id' => (int) $cur['id'], 'emailed' => false, 'notice' => null];
    }
    if (!($from === $to && $to === 'decision_made') && !mam_adm_can((string) $h['kind'], $from, $to)) throw new RuntimeException('illegal_transition');

    $db = mam_db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $decisionId = mam_adm_decision_insert($id, $outcome, $placement + [
            'aid_kind' => $aid !== '' ? $aid : null, 'aid_pct' => $pct, 'aid_amount' => $amt,
            'aid_note' => trim((string) ($d['aid_note'] ?? '')) ?: null, 'reason' => $reason, 'by' => $by,
            'reason_code' => ($d['reason_code'] ?? '') !== '' ? $d['reason_code'] : null,
            // Decide ≠ release (admission-decide.php): a held offer or waiting-list
            // place is recorded but not shown or sent until a person releases it.
            // A refusal closes the application, so it is never held.
            'hold' => !empty($d['hold']) && $outcome !== 'decline',
            'expires_at' => mam_id_date((string) ($d['expires_at'] ?? '')), 'source' => 'office']);
        $res = mam_adm_transition($id, $to, ['actor' => $by, 'reason' => $reason !== '' ? $reason : null, 'outcome' => $outcome,
            'closed_reason' => $outcome === 'decline' ? 'declined' : null, 'notify' => false, 'what' => 'decision']);
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mam_audit('admission_decision', 'admission', $id, ['outcome' => $outcome, 'decision' => $decisionId, 'aid' => $aid ?: null, 'by' => $by]);
    $held = !empty($d['hold']) && $outcome !== 'decline';
    $notice = (($d['notify'] ?? true) !== false && !$held) ? mam_adm_notify($id, 'decision_' . $outcome, $res['event_id']) : null;
    return ['ok' => true, 'changed' => true, 'from' => $from, 'to' => $to, 'decision_id' => $decisionId,
            'emailed' => (bool) ($notice['sent'] ?? false), 'notice' => $notice];
}

/** The family accepted the offer (said yes, or paid). Stamps the decision and moves on where the kind has the step. */
function mam_adm_accept_offer(int $id, ?int $by = null): array {
    $h = mam_adm_refresh($id);
    if (!$h) throw new RuntimeException('not_found');
    $d = mam_adm_decision($id);
    if (!$d || $d['outcome'] !== 'offer') throw new RuntimeException('no_offer');
    if (empty($d['accepted_at'])) mam_db_update('admission_decisions', ['accepted_at' => date('Y-m-d H:i:s')], ['id' => (int) $d['id']]);
    if (mam_adm_can((string) $h['kind'], (string) $h['stage'], 'offer_accepted')) {
        return mam_adm_transition($id, 'offer_accepted', ['actor' => $by, 'reason' => 'Offer accepted', 'notify' => false]);
    }
    return ['ok' => true, 'changed' => false, 'from' => $h['stage'], 'to' => $h['stage']];
}

/** Close an application as a repeat of another — a person's decision, never code's. */
function mam_adm_close_duplicate(int $id, int $ofId, ?int $by, string $note = ''): array {
    if ($id === $ofId) throw new RuntimeException('same_application');
    $h = mam_adm_refresh($id);
    $of = mam_adm_get($ofId);
    if (!$h || !$of) throw new RuntimeException('not_found');
    return mam_adm_transition($id, 'closed', ['closed_reason' => 'duplicate', 'duplicate_of' => $ofId, 'actor' => $by,
        'reason' => trim($note) !== '' ? trim($note) : 'A repeat of ' . $of['reference']]);
}

/** The sentence the office reads when a move was refused. */
function mam_adm_refusal(string $code): string {
    return [
        'not_found' => 'That application no longer exists.',
        'application_not_found' => 'That application no longer exists.',
        'bad_stage' => 'That is not a stage.',
        'bad_outcome' => 'Choose offer, waiting list or decline.',
        'closed_reason_required' => 'Say why the application is closing.',
        'illegal_transition' => 'That move isn’t allowed from the current stage.',
        'reason_required' => 'A refusal needs a reason the family can read.',
        'bad_aid' => 'That is not a kind of aid.',
        'aid_needs_amount' => 'Aid needs a percentage (1–100) or an amount.',
        'no_offer' => 'There is no offer to accept.',
        'same_application' => 'An application cannot be a duplicate of itself.',
        'not_convertible' => 'This kind of application is not converted into an enrolment.',
        'not_ready' => 'Not enough is known to enrol yet — see the questions below.',
    ][$code] ?? 'The change was not saved.';
}

/* ── Duplicates, keyed on the PERSON ─────────────────────────────────────── */

/**
 * Other open applications by the same learner: the same PERSON (identity
 * module), across /apply and /summer, or the same one twice. Where neither
 * application has a person yet (the identity copy has not reached them), the
 * same name AND birth date AND an address in common is shown too, labelled as
 * such. Shown, never acted on.
 */
function mam_adm_possible_duplicates(array $h): array {
    if (!in_array((string) $h['kind'], ['student', 'summer'], true) || (string) $h['stage'] === 'closed') return [];
    $out = [];
    $seen = static function (int $other) use ($h): bool {
        $lo = min((int) $h['id'], $other); $hi = max((int) $h['id'], $other);
        return (bool) mam_db_row("SELECT 1 FROM admission_review WHERE subject_key = ? AND status <> 'open'", ['dup:' . $lo . ':' . $hi]);
    };
    $pid = (int) ($h['applicant_person_id'] ?? 0);
    if ($pid > 0) {
        $ids = [$pid];
        foreach (mam_db_all("SELECT id FROM people WHERE merged_into = ?", [$pid]) as $m) $ids[] = (int) $m['id'];
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (mam_db_all("SELECT id, kind, reference, stage, closed_reason, created_at FROM admission_applications
                              WHERE applicant_person_id IN ($in) AND id <> ? AND kind IN ('student','summer') AND stage <> 'closed' ORDER BY id",
                              array_merge($ids, [(int) $h['id']])) as $r) {
            if ($seen((int) $r['id'])) continue;
            $out[] = $r + ['basis' => 'person'];
        }
    }
    $name = mam_id_norm_name((string) ($h['applicant_name'] ?? ''));
    if ($name !== '' && !empty($h['applicant_dob'])) {
        foreach (mam_db_all("SELECT id, kind, reference, stage, closed_reason, created_at, applicant_name, applicant_email, guardian_email, applicant_person_id
                               FROM admission_applications WHERE applicant_dob = ? AND id <> ? AND kind IN ('student','summer') AND stage <> 'closed'",
                               [(string) $h['applicant_dob'], (int) $h['id']]) as $r) {
            if (mam_id_norm_name((string) $r['applicant_name']) !== $name) continue;
            if ($pid > 0 && (int) ($r['applicant_person_id'] ?? 0) > 0) continue;      // both have people: the person decides
            $mails = array_filter([(string) $h['applicant_email'], (string) $h['guardian_email']]);
            if (!array_intersect($mails, array_filter([(string) $r['applicant_email'], (string) $r['guardian_email']]))) continue;
            if ($seen((int) $r['id'])) continue;
            foreach ($out as $o) if ((int) $o['id'] === (int) $r['id']) continue 2;
            $out[] = ['id' => $r['id'], 'kind' => $r['kind'], 'reference' => $r['reference'], 'stage' => $r['stage'],
                      'closed_reason' => $r['closed_reason'], 'created_at' => $r['created_at'], 'basis' => 'name_dob_email'];
        }
    }
    return $out;
}

/* ── Family notifications: queue, send, retry ────────────────────────────── */

/** Who an application's mail goes to and whom it greets (per kind). */
function mam_adm_contact(array $h): array {
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    switch ((string) $h['kind']) {
        case 'student': return $row ? mam_application_contact($row) : ['email' => null, 'greet' => 'there', 'guardian' => false, 'learner' => 'you'];
        case 'summer': return $row ? mam_summer_contact($row) : ['email' => null, 'greet' => 'there', 'guardian' => false, 'learner' => 'you'];
    }
    $e = mam_id_norm_email((string) ($row['email'] ?? $h['applicant_email'] ?? ''));
    return ['email' => $e !== '' ? $e : null, 'greet' => mam_admissions_first_word((string) $h['applicant_name']), 'guardian' => false, 'learner' => 'you'];
}

/** Queue a notification and try to send it now. Returns ['id','sent','to']. Never throws. */
function mam_adm_notify(int $id, string $template, ?int $eventId = null): ?array {
    try {
        // One decision letter per family per day: the same letter sent (or still
        // being retried) in the last 24 hours is not sent again on a rapid re-decision (Slate refuses a second
        // decision email within a day). A DIFFERENT outcome is a correction and goes.
        if (strncmp($template, 'decision_', 9) === 0
            && mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = ? AND status IN ('sent','queued','failed') AND created_at >= ?",
                [$id, $template, date('Y-m-d H:i:s', time() - 86400)])) {
            $nid = (int) mam_db_insert('admission_notices', ['admission_id' => $id, 'event_id' => $eventId, 'template' => $template, 'status' => 'skipped',
                'last_error' => 'sent_within_24h']);
            return ['id' => $nid, 'sent' => false, 'to' => null, 'skipped' => 'sent_within_24h'];
        }
        $nid = (int) mam_db_insert('admission_notices', ['admission_id' => $id, 'event_id' => $eventId, 'template' => $template, 'status' => 'queued']);
        return mam_adm_notice_send($nid);
    } catch (Throwable $e) {
        mam_log('warn', 'admission_notice_queue_failed', ['id' => $id, 'template' => $template, 'err' => $e->getMessage()]);
        return null;
    }
}

/**
 * Send one queued notice. Year-round and summer decisions go through their
 * existing letters (the same mail_log contexts the office already reads);
 * every other notice is built here. Marks the row sent / failed / skipped.
 */
function mam_adm_notice_send(int $noticeId): array {
    $n = mam_db_row('SELECT * FROM admission_notices WHERE id = ?', [$noticeId]);
    $out = ['id' => $noticeId, 'sent' => false, 'to' => null];
    if (!$n || in_array((string) $n['status'], ['sent', 'skipped'], true)) return $out + ['sent' => $n && $n['status'] === 'sent'];
    $h = mam_adm_get((int) $n['admission_id']);
    $err = null; $sent = false; $skip = false;
    try {
        if (!$h) throw new RuntimeException('application_gone');
        $tpl = (string) $n['template'];
        $c = mam_adm_contact($h);
        $out['to'] = $c['email'] ?? null;
        $d = mam_adm_decision((int) $h['id']);
        $reason = $d['reason_for_family'] ?? null;
        // The admission letter this notice carries (admission-letters.php): issued
        // here if it is not yet, linked and attached to THIS email — never a second
        // one. Best-effort: null when there is none or it failed (logged, shown on
        // the card); the notice goes either way.
        $letter = function_exists('mam_letter_for_notice') ? mam_letter_for_notice($h, $tpl) : null;
        $legacyStudent = ['decision_offer' => 'accepted', 'decision_waitlist' => 'waitlisted', 'decision_decline' => 'cancelled'];
        $legacySummer = ['decision_offer' => 'confirmed', 'decision_waitlist' => 'waitlisted', 'decision_decline' => 'rejected', 'enrolled' => 'enrolled'];
        if (($c['email'] ?? null) === null) {
            $skip = true; $err = 'no_recipient';
        } elseif ($h['kind'] === 'student' && isset($legacyStudent[$tpl])) {
            $sent = mam_admissions_decision_email((int) $h['source_id'], $legacyStudent[$tpl], $reason, $letter ?? []);
        } elseif ($h['kind'] === 'summer' && isset($legacySummer[$tpl])) {
            $sent = mam_summer_decision_email((int) $h['source_id'], $legacySummer[$tpl], $reason, $letter ?? []);
        } else {
            $m = mam_adm_notice_message($h, $tpl, $c, $d, (string) ($letter['html'] ?? ''));
            $sent = mam_send((string) $c['email'], $m['subject'], $m['html'], 'admission_' . $tpl, true, $letter ? ['attachments' => $letter['attachments']] : []);
            $mailId = function_exists('mam_mail_last_log_id') ? mam_mail_last_log_id() : 0;
            mam_admissions_child_copy($c, $m['subject'], $m['html'], 'admission_' . $tpl);
            $GLOBALS['MAM_MAIL_LAST_LOG_ID'] = $mailId;
        }
        if ($letter && !$skip) mam_letter_mark_emailed((int) $letter['letter']['id'], $noticeId, $sent);
        if (!$sent && !$skip) $err = 'mailer_refused';
    } catch (Throwable $e) { $err = $e->getMessage(); }
    mam_db_update('admission_notices', [
        'status' => $sent ? 'sent' : ($skip ? 'skipped' : 'failed'), 'attempts' => (int) ($n['attempts'] ?? 0) + 1,
        'to_email' => $out['to'], 'last_error' => $err, 'sent_at' => $sent ? date('Y-m-d H:i:s') : null,
    ], ['id' => $noticeId]);
    if (!$sent) mam_log($skip ? 'info' : 'warn', 'admission_notice_not_sent', ['notice' => $noticeId, 'err' => $err]);
    return ['id' => $noticeId, 'sent' => $sent, 'to' => $out['to']];
}

/** The job runner's retry: failed or still-queued notices, five attempts each. */
function mam_adm_notice_sweep(int $limit = 50): int {
    $n = 0;
    foreach (mam_db_all("SELECT id FROM admission_notices WHERE status IN ('queued','failed') AND attempts < 5 ORDER BY id LIMIT " . max(1, $limit)) as $r) {
        if (mam_adm_notice_send((int) $r['id'])['sent']) $n++;
    }
    return $n;
}

/** The letter for a notice built here (every kind's stage moves that have no older letter). Pure. */
function mam_adm_notice_message(array $h, string $tpl, array $c, ?array $d, string $letterHtml = ''): array {
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $kind = (string) $h['kind'];
    $ref = (string) $h['reference'];
    $g = !empty($c['guardian']);
    $who = $g ? (string) $c['learner'] : 'you';
    $is = $g ? ' is' : ' are';
    $prog = mam_adm_programme_label($h);
    $p = static fn($t) => "<p style='margin:0 0 12px;font-size:15px;line-height:1.7;color:#4A3624'>$t</p>";
    $why = static function (?string $r) use ($e) {
        $r = trim((string) $r);
        return $r === '' ? '' : "<p style='margin:0 0 6px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#9A6B1E;font-weight:700'>Why</p>"
            . "<p style='margin:0 0 14px;padding:14px 16px;border-left:3px solid #B8721B;background:#FBF4E8;font-size:15px;line-height:1.7;color:#1A120B;white-space:pre-wrap'>" . $e($r) . '</p>';
    };
    $body = "<h2 style='font-family:Georgia,serif;margin:0 0 14px;font-size:22px;color:#1A120B'>Dear " . $e($c['greet'] ?? 'there') . ',</h2>';
    $last = $h['closed_reason'] ?? null;
    switch ($tpl) {
        case 'assessment':
            $subject = ['instructor' => 'Your interview with the MAM Academy faculty panel', 'scholarship' => 'Your ' . MAM_SCHOLARS_NAME . ' interview'][$kind] ?? 'The next step: your MAM Auditer assessment';
            $body .= $kind === 'student'
                ? $p('The next step for ' . $e($who) . ' is the MAM Auditer assessment, which sets the level and confirms the course.')
                  . mam_email_button(mam_admissions_url('/book?ref=' . rawurlencode($ref)), 'Choose an assessment time')
                : $p(($kind === 'instructor' ? 'The faculty panel' : 'The committee') . ' would like to meet you. We will contact you to arrange a time; there is nothing to book.');
            break;
        case 'decision_offer':
            $subject = ['instructor' => 'An offer to join the MAM Academy faculty', 'scholarship' => 'An award from the ' . MAM_SCHOLARS_NAME][$kind] ?? 'An offer from MAM Academy';
            $body .= $kind === 'instructor'
                ? $p('We would like to offer you a place on the MAM Academy faculty.') . $p('Because you would be teaching children, the offer is completed by safer-recruitment checks: we take up your references and confirm your clearances before any teaching begins. We will contact you about each step.')
                : ($kind === 'scholarship'
                    ? $p('The committee has offered ' . $e($who) . ' an award from the ' . $e(MAM_SCHOLARS_NAME) . '.') . ($d && $d['aid_kind'] ? $p('The award: ' . $e(mam_adm_aid_label($d)) . '.') : '')
                      . $p('Please accept or decline it on the status page' . (!empty($d['expires_at']) ? ' by <strong>' . $e(mam_adm_date_words($d['expires_at'])) . '</strong>' : '') . '.')
                      . mam_email_button((function_exists('mam_adm_offer_link') ? mam_adm_offer_link($h) : '') ?: mam_admissions_url('/status?ref=' . rawurlencode($ref)), 'Accept or decline the award')
                    : $p('We are delighted to offer ' . $e($who) . ' a place on ' . $e($prog) . '.'));
            break;
        case 'decision_waitlist':
            $subject = 'You are on the MAM Academy waiting list';
            $body .= $p(ucfirst($e($who)) . $is . ' on our waiting list. There is nothing you need to do: if a place opens, we will email you.');
            break;
        case 'decision_decline':
            $subject = 'Your ' . mam_adm_kind_phrase($kind);
            $body .= $p('Thank you for applying. We are sorry: ' . ($kind === 'instructor' ? 'we are not taking your application forward this time.' : ($kind === 'scholarship' ? 'the committee has not made an award this time.' : 'we cannot offer ' . $e($who) . ' a place this time.')))
                . $why($d['reason_for_family'] ?? null) . $p('If you have a question about this decision, reply to this email.');
            break;
        case 'enrolled':
            $subject = $kind === 'instructor' ? 'Welcome to the MAM Academy faculty' : 'Enrolled at MAM Academy';
            $body .= $kind === 'instructor'
                ? $p('Welcome to the faculty. If an account was made for you, a separate email carries the link to choose a password. Links are never sent with a password in them.')
                : $p(ucfirst($e($who)) . $is . ' enrolled on ' . $e($prog) . '.') . $p('If an account was made, a separate email carries the link to choose its password. The timetable appears in the portal.');
            break;
        case 'closed_withdrawn':
            if ($d && ($d['response'] ?? '') === 'declined') {
                // The family turned the offer down (admission-decide.php).
                $subject = 'You declined the offer';
                $body .= $p('Thank you for telling us. The offer for ' . $e($who) . ' is declined and the application is closed, so the place can go to someone on the waiting list.')
                    . $why($d['response_note'] ?? null) . $p('You are welcome to apply again at any time.');
                break;
            }
            $subject = 'Your application is closed';
            $body .= $p('This application is now closed as withdrawn.') . $why(mam_adm_last_reason((int) $h['id'])) . $p('You are welcome to apply again at any time.');
            break;
        case 'closed_expired':
            if ($d && $d['outcome'] === 'offer' && !empty($d['expires_at'])) {
                // An offer nobody answered by its date (mam_adm_offer_expiry_sweep).
                $subject = 'The offer has lapsed';
                $body .= $p('We offered ' . $e($who) . ' a place and held it until ' . $e(mam_adm_date_words($d['expires_at'])) . '. We did not hear back by then, so the offer has lapsed and the place goes to someone else.')
                    . $p('If this is a mistake, reply to this email straight away and we will see what we can do. You are welcome to apply again.');
                break;
            }
            $subject = 'Your application has lapsed';
            $body .= $p('This application lapsed because it was not completed in time.') . $p('You are welcome to apply again; nothing you paid is lost without our telling you.');
            break;
        case 'closed_duplicate':
            $of = !empty($h['duplicate_of']) ? mam_adm_get((int) $h['duplicate_of']) : null;
            $subject = 'We have combined your applications';
            $body .= $p('We have closed this application because it repeats another one for ' . $e($who) . ($of ? ' (reference <strong>' . $e($of['reference']) . '</strong>)' : '') . '. That application carries on, and nothing in it is lost.');
            break;
        case 'place_confirmed':
            // The place is confirmed (admission-policy.php: on payment by default,
            // or on acceptance); the letter confirming it rides here.
            $subject = 'Your place is confirmed';
            $paid = $d && !empty($d['deposit_paid_at']);
            $body .= $p(($paid ? 'Thank you for your payment. ' : 'Thank you for accepting the offer. ') . 'The place for ' . $e($who) . ' on ' . $e($prog) . ' is confirmed, and the letter below says so on our letterhead.')
                . $p($paid ? 'We are completing the enrolment; the timetable and how to sign in follow by email.'
                    : 'The next step is to pay the tuition, which holds the place.');
            break;
        case 'offer_accepted':
            // The family said yes (admission-policy.php): a short acknowledgement
            // with how to pay. The place-confirmed letter waits for the money
            // unless the academy issues it on acceptance (letters_confirm_on).
            $subject = 'Thank you for accepting the offer';
            $ds = function_exists('mam_adm_deposit_state') ? mam_adm_deposit_state($h, $d) : ['required' => false];
            $body .= $p('Thank you for accepting the offer of a place for ' . $e($who) . ' on ' . $e($prog) . '.');
            if (!empty($ds['required']) && empty($ds['paid'])) {
                $amt = mam_adm_usd((int) $ds['cents']);
                $body .= $p('To secure the place, please pay the acceptance deposit of <strong>' . $e($amt) . '</strong>'
                        . (!empty($ds['due']) ? ' by <strong>' . $e(mam_adm_date_words((string) $ds['due'])) . '</strong>' : '') . '. It is part of the tuition, not an extra charge.')
                    . mam_email_button(mam_admissions_url('/tuition?ref=' . rawurlencode($ref)), 'Pay the deposit')
                    . $p('To pay by bank transfer instead: ' . $e(mam_bank_instructions($ref, $amt)))
                    . $p('Once the payment is received we confirm the place in a letter and complete the enrolment. If the deposit is not paid by then, the place is released to another applicant.');
            } else {
                $body .= $p('We are completing the enrolment. The timetable and how to sign in follow by email.');
            }
            break;
        case 'closed_no_deposit':
            // An accepted offer whose deposit was not paid by its date (mam_adm_deposit_sweep).
            $subject = 'The place has been released';
            $body .= $p('We held the place for ' . $e($who) . ' on ' . $e($prog) . ($d && !empty($d['deposit_due']) ? ' until ' . $e(mam_adm_date_words((string) $d['deposit_due'])) : '')
                    . ' for the acceptance deposit. We have not received it, so the place has been released to another applicant.')
                . $p('If you have paid, reply to this email with the payment reference straight away and we will check it. You are welcome to apply again.');
            break;
        case 'letter_offer':
        case 'letter_place_confirmed':
        case 'letter_award':
            // A copy of a letter already issued, sent again from the console.
            $subject = 'A copy of your letter from MAM Academy';
            $body .= $p('As asked, here is a copy of the letter we issued for ' . $e($who) . '. Nothing about the application has changed.');
            break;
        case 'closed_not_this_intake':
        default:
            $subject = 'Your application — not this intake';
            $body .= $p('We cannot offer ' . $e($who) . ' a place this intake.') . $why(mam_adm_last_reason((int) $h['id'])) . $p('You are welcome to apply for a later intake.');
    }
    $subject .= ' (' . $ref . ')';
    $body .= $letterHtml . mam_adm_email_status_block($h);
    return ['subject' => $subject, 'html' => mam_email_layout(['header' => 'MAM ACADEMY', 'preheader' => $subject,
        'reason' => 'You received this because of your ' . mam_adm_kind_phrase($kind) . ' ' . $ref . '.', 'body' => $body])];
}

/** The reason recorded on the last stage move, if any. */
function mam_adm_last_reason(int $id): ?string {
    $r = mam_db_row("SELECT reason FROM admission_events WHERE admission_id = ? AND reason IS NOT NULL AND reason <> '' AND what <> 'copied' AND what <> 'captured' ORDER BY id DESC LIMIT 1", [$id]);
    return $r ? (string) $r['reason'] : null;
}

/** What an aid award reads as. */
function mam_adm_aid_label(array $d): string {
    if (empty($d['aid_kind'])) return '';
    $k = ['scholarship' => 'Scholarship', 'bursary' => 'Bursary', 'sibling' => 'Sibling discount', 'waiver' => 'Fee waiver'][$d['aid_kind']] ?? ucfirst((string) $d['aid_kind']);
    $v = $d['aid_pct'] !== null && $d['aid_pct'] !== '' ? rtrim(rtrim(number_format((float) $d['aid_pct'], 2, '.', ''), '0'), '.') . '% of the fee' : (string) ($d['aid_amount'] ?? '');
    return trim($k . ($v !== '' ? ': ' . $v : ''));
}

/** The programme an application is for, in a family's words. */
function mam_adm_programme_label(array $h): string {
    switch ((string) $h['kind']) {
        case 'summer': return (string) mam_setting('summer_prog_name', 'MAM Summer Music Camp');
        case 'scholarship': return MAM_SCHOLARS_NAME;
        case 'instructor': return 'the MAM Academy faculty';
    }
    $a = json_decode((string) ($h['answers_json'] ?? ''), true) ?: [];
    return mam_admissions_programme_label($a['pathway'] ?? null);
}

/* ── What a family sees: the status view and the email block ─────────────── */

/** Add working days (Mon–Fri) to a date. */
function mam_adm_add_working_days(string $date, int $n): string {
    $t = new DateTimeImmutable(substr($date, 0, 10));
    while ($n > 0) { $t = $t->modify('+1 day'); if ((int) $t->format('N') <= 5) $n--; }
    return $t->format('Y-m-d');
}

/** How long the office aims to take to reply (working days; setting admissions_reply_days, default 10). */
function mam_adm_reply_days(): int {
    $n = (int) mam_setting_num('admissions_reply_days', 10);
    return $n > 0 ? $n : 10;
}

/** A date as a family reads it: "4 December 2026". */
function mam_adm_date_words(?string $d): string {
    $d = trim((string) $d);
    if ($d === '') return '';
    $ts = strtotime(substr($d, 0, 10));
    return $ts === false ? '' : date('j F Y', $ts);
}

/** Who to contact about this kind of application. */
function mam_adm_contact_for(string $kind): array {
    $email = MAM_ADM_CONTACT['email'];
    if ($kind === 'summer') {
        $s = trim((string) mam_setting('summer_contact_email', ''));
        if ($s !== '' && filter_var($s, FILTER_VALIDATE_EMAIL)) $email = $s;
    }
    return ['email' => $email, 'phone' => MAM_ADM_CONTACT['phone'], 'tel' => MAM_ADM_CONTACT['tel'],
            'whatsapp' => 'https://wa.me/' . ltrim(MAM_ADM_CONTACT['tel'], '+'),
            'note' => 'Quote your reference. Calls and WhatsApp on the same number, Monday to Friday.'];
}

/** The family's timeline: each step done / current / upcoming, with dates. */
function mam_adm_timeline(array $h, ?array $d = null): array {
    $kind = (string) $h['kind'];
    $steps = mam_adm_steps($kind);
    $keys = array_keys($steps);
    $stage = (string) $h['stage'];
    $first = [];
    foreach (mam_db_all('SELECT to_stage, created_at FROM admission_events WHERE admission_id = ? ORDER BY id', [(int) $h['id']]) as $ev) {
        if (!isset($first[$ev['to_stage']])) $first[$ev['to_stage']] = (string) $ev['created_at'];
    }
    $first['submitted'] = (string) ($h['submitted_at'] ?? '') ?: ($first['submitted'] ?? '');
    $optional = mam_adm_optional_steps($kind);
    $out = [];
    if ($stage === 'closed') {
        foreach ($keys as $k) {
            if (isset($first[$k]) && $first[$k] !== '') $out[] = ['key' => $k, 'label' => $steps[$k], 'state' => 'done', 'date' => substr($first[$k], 0, 10)];
        }
        $out[] = ['key' => 'closed', 'label' => mam_adm_closed_label($kind, $h['closed_reason'] ?? null), 'state' => 'current',
                  'date' => substr((string) ($h['stage_at'] ?? ''), 0, 10)];
        return $out;
    }
    $cur = array_search($stage, $keys, true);
    if ($cur === false) $cur = 0;
    foreach ($keys as $i => $k) {
        $label = $steps[$k];
        if ($k === 'decision_made' && $i <= $cur) $label = mam_adm_stage_label($kind, 'decision_made', null, $d['outcome'] ?? null);
        if ($i < $cur) {
            if (!isset($first[$k]) && in_array($k, $optional, true)) continue;
            $out[] = ['key' => $k, 'label' => $label, 'state' => 'done', 'date' => substr((string) ($first[$k] ?? ''), 0, 10)];
        } elseif ($i === $cur) {
            $out[] = ['key' => $k, 'label' => $label, 'state' => 'current', 'date' => substr((string) ($first[$k] ?? $h['stage_at'] ?? ''), 0, 10)];
        } else {
            $out[] = ['key' => $k, 'label' => $label, 'state' => 'upcoming', 'date' => ''];
        }
    }
    return $out;
}

/**
 * What happens next, by when, and whether a real email was sent about it:
 * ['text','by','by_words','action'=>['label','href']|null,'emailed'=>date|null,'reason'].
 * Every promise here is backed by something the system does: a waiting-list
 * family is told "we will email you" because a new decision sends one.
 */
function mam_adm_next(array $h, ?array $d = null): array {
    $kind = (string) $h['kind'];
    $stage = (string) $h['stage'];
    $ref = (string) $h['reference'];
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    $minor = (string) ($h['relationship'] ?? '') === 'guardian';
    $who = $minor ? mam_admissions_first_word((string) $h['applicant_name'], 'your child') : 'you';
    $out = ['text' => '', 'by' => null, 'by_words' => '', 'action' => null, 'emailed' => null, 'reason' => null];
    $act = static fn(string $l, string $href) => ['label' => $l, 'href' => $href];
    switch ($stage) {
        case 'draft':
            $out['text'] = 'This application has not been sent yet.';
            break;
        case 'submitted':
        case 'under_review':
            $due = mam_adm_add_working_days((string) ($h['submitted_at'] ?: date('Y-m-d')), mam_adm_reply_days());
            if ($kind === 'student' && empty($row['booking_fee_paid_at']) && empty($row['fee_waiver'])) {
                $out['text'] = 'Pay the $5 registration and choose a time for the MAM Auditer assessment. The review starts once it is paid.';
                $out['action'] = $act('Pay and book the assessment', '/book?ref=' . rawurlencode($ref));
            } elseif (date('Y-m-d') > $due) {
                $out['text'] = 'We aimed to reply by ' . mam_adm_date_words($due) . ' and have not yet. We are sorry for the wait. Contact us and we will tell you where it stands.';
            } else {
                $out['text'] = ($stage === 'submitted' ? 'We have the application.' : 'We are reading the application.') . ' We aim to reply by ' . mam_adm_date_words($due) . '.';
                $out['by'] = $due;
            }
            break;
        case 'assessment':
            if ($kind === 'student') {
                $out['text'] = 'The next step is the MAM Auditer assessment, which sets the level and confirms the course. If you have not chosen a time yet, choose one now.';
                $out['action'] = $act('Choose an assessment time', '/book?ref=' . rawurlencode($ref));
            } else {
                $out['text'] = ($kind === 'instructor' ? 'The faculty panel' : 'The committee') . ' will contact you to arrange the interview. There is nothing to book.';
            }
            break;
        case 'decision_made':
            if (($d['outcome'] ?? '') === 'waitlist') {
                $out['text'] = ucfirst($who) . ($minor ? ' is' : ' are') . ' on the waiting list. There is nothing you need to do: if a place opens, we will email you.';
                break;
            }
            if ($kind === 'student') {
                $inv = !empty($h['fee_invoice_id']) ? mam_db_row('SELECT public_ref, status FROM fee_invoices WHERE id = ?', [(int) $h['fee_invoice_id']]) : null;
                if ($inv) {
                    $out['text'] = 'Pay invoice ' . $inv['public_ref'] . ' in the family portal to hold the place.';
                    $out['action'] = $act('Open the family portal', '/portal/login');
                } else {
                    // The family answers the offer first (admission-decide.php); paying follows.
                    $out['text'] = 'A place is offered. Accept or decline it here; once it is accepted, paying the tuition holds it and the timetable follows.';
                    $out['action'] = $act('Accept or decline the offer', '/status?ref=' . rawurlencode($ref));
                }
                if (!empty($d['expires_at'])) { $out['by'] = (string) $d['expires_at']; $out['text'] .= ' The offer is held until ' . mam_adm_date_words($d['expires_at']) . '.'; }
            } elseif ($kind === 'summer') {
                $start = (string) mam_setting('summer_session_start', '');
                $out['text'] = 'The place is confirmed. The office completes the enrolment' . ($start !== '' ? ' before the programme starts on ' . mam_adm_date_words($start) : ' before the programme starts') . '.';
                if ($start !== '') $out['by'] = $start;
            } elseif ($kind === 'scholarship') {
                $out['text'] = 'The committee has offered an award' . ($d && $d['aid_kind'] ? ' (' . mam_adm_aid_label($d) . ')' : '') . '.';
                $out['action'] = $act('Accept or decline the award', '/status?ref=' . rawurlencode($ref));
                if (!empty($d['expires_at'])) { $out['by'] = (string) $d['expires_at']; $out['text'] .= ' Please reply by ' . mam_adm_date_words($d['expires_at']) . '.'; }
            } else {
                $out['text'] = 'An offer is made. We will contact you about references and checks before any teaching begins.';
            }
            break;
        case 'offer_accepted':
            if ($kind === 'scholarship') {
                $out['text'] = 'The award is accepted. It is applied to the fee invoice when the place is confirmed.';
                break;
            }
            // The next step after a yes is money, through the paths that already
            // exist: the placement's invoice once it is issued, else /tuition.
            $inv = !empty($h['fee_invoice_id']) ? mam_db_row('SELECT public_ref FROM fee_invoices WHERE id = ?', [(int) $h['fee_invoice_id']]) : null;
            $paid = $kind === 'student' && (!empty($row['status']) && $row['status'] === 'paid');
            $ds = $kind === 'student' && function_exists('mam_adm_deposit_state') ? mam_adm_deposit_state($h, $d) : ['required' => false];
            if (!empty($ds['required']) && empty($ds['paid'])) {
                $out['text'] = 'Thank you for accepting. Pay the acceptance deposit of ' . mam_adm_usd((int) $ds['cents'])
                    . (!empty($ds['due']) ? ' by ' . mam_adm_date_words((string) $ds['due']) : '') . ' to secure the place; once it is received we confirm the place in a letter and enrol ' . $who . '.';
                $out['action'] = $act('Pay the deposit', '/tuition?ref=' . rawurlencode($ref));
                if (!empty($ds['due'])) $out['by'] = (string) $ds['due'];
            } elseif ($inv) {
                $out['text'] = 'Thank you for accepting. Pay invoice ' . $inv['public_ref'] . ' in the family portal; the timetable follows.';
                $out['action'] = $act('Open the family portal', '/portal/login');
            } elseif (!empty($ds['required']) && !empty($ds['paid'])) {
                $out['text'] = 'Thank you: the deposit is paid and the place is confirmed. We are placing ' . $who . ' in a class; the timetable appears in the portal.';
            } elseif ($kind === 'student' && !$paid) {
                $out['text'] = 'Thank you for accepting. Pay the tuition to hold the place; once it is paid we place ' . $who . ' in a class and the timetable appears in the portal.';
                $out['action'] = $act('Pay tuition', '/tuition?ref=' . rawurlencode($ref));
            } else {
                $out['text'] = 'Thank you. We are placing ' . $who . ' in a class; the timetable appears in the portal.';
            }
            break;
        case 'enrolled':
            $out['text'] = $kind === 'instructor' ? 'Welcome to the faculty. Sign in to the instructor portal.' : ucfirst($who) . ($minor ? ' is' : ' are') . ' enrolled. Sign in to the portal to see the timetable.';
            $out['action'] = $act('Sign in', '/portal/login');
            break;
        case 'closed':
            $cr = (string) ($h['closed_reason'] ?? '');
            $reason = ($d && $d['outcome'] === 'decline') ? ($d['reason_for_family'] ?? null) : mam_adm_last_reason((int) $h['id']);
            if ($cr === 'duplicate') {
                $of = !empty($h['duplicate_of']) ? mam_adm_get((int) $h['duplicate_of']) : null;
                $out['text'] = 'This application repeated another one' . ($of ? ' (' . $of['reference'] . ')' : '') . ', which carries on. Nothing in it is lost.';
                $reason = null;
            } elseif ($cr === 'expired' && $d && (string) ($d['response'] ?? '') === 'no_deposit') {
                $out['text'] = 'The place was released because the acceptance deposit was not paid by ' . mam_adm_date_words((string) ($d['deposit_due'] ?? '')) . '. If you have paid, contact us with the payment reference. You are welcome to apply again.';
                $reason = null;
            } elseif ($cr === 'expired') {
                $out['text'] = 'This application lapsed because it was not completed in time. You are welcome to apply again.';
            } elseif ($cr === 'withdrawn') {
                $out['text'] = 'This application is closed.';
            } else {
                $out['text'] = 'This application is closed. You are welcome to apply again for a later intake.';
            }
            $out['reason'] = $reason !== null && trim($reason) !== '' && !in_array(strtolower(trim($reason)), ['cancelled by an admin', 'invoice_expired', 'bulk update'], true) ? trim($reason) : null;
            break;
    }
    if ($out['by'] !== null) $out['by_words'] = mam_adm_date_words($out['by']);
    // Only a message that really went out is mentioned.
    $tpl = mam_adm_notice_template($stage, $h['closed_reason'] ?? null, $d['outcome'] ?? null);
    if ($tpl !== null) {
        $n = mam_db_row("SELECT sent_at FROM admission_notices WHERE admission_id = ? AND template = ? AND status = 'sent' ORDER BY id DESC LIMIT 1", [(int) $h['id'], $tpl]);
        if ($n) $out['emailed'] = substr((string) $n['sent_at'], 0, 10);
    }
    return $out;
}

/**
 * The /status view of an application, the same shape for every kind. No
 * internal codes: every string in it is written for the family.
 */
function mam_adm_status_view(array $h): array {
    $d = mam_adm_decision((int) $h['id']);
    // A decision taken but not released yet is not the family's to see: until a
    // person releases it, the application reads as still under review.
    if ($d && !empty($d['held_at']) && empty($d['released_at'])) {
        $h = ['stage' => 'under_review', 'closed_reason' => null, 'stage_at' => $d['decided_at']] + $h;
        $h['stage'] = 'under_review'; $h['closed_reason'] = null;
        $d = null;
    }
    $kind = (string) $h['kind'];
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    $name = trim((string) $h['applicant_name']);
    $first = mam_admissions_first_word($name, '');
    $next = mam_adm_next($h, $d);
    $view = [
        'reference' => (string) $h['reference'],
        'kind' => $kind,
        'kind_label' => mam_adm_kind_label($kind),
        'kind_heading' => mam_adm_kind_heading($kind, $first, (string) ($h['relationship'] ?? '') === 'guardian'),
        'first_name' => $first,
        'programme' => mam_adm_programme_label($h),
        'stage' => (string) $h['stage'],
        'stage_label' => mam_adm_stage_label_for($h, $d),
        'closed' => (string) $h['stage'] === 'closed',
        'timeline' => mam_adm_timeline($h, $d),
        'next' => $next,
        'next_step' => $next['text'],
        'reason' => $next['reason'],
        'submitted_at' => substr((string) ($h['submitted_at'] ?? ''), 0, 10),
        'submitted_words' => mam_adm_date_words($h['submitted_at'] ?? null),
        'for_child' => (string) ($h['relationship'] ?? '') === 'guardian',
        'contact' => mam_adm_contact_for($kind),
        'headshot_url' => in_array($kind, ['student', 'summer'], true) ? (string) ($row['headshot_url'] ?? '') : '',
        'is_summer' => $kind === 'summer', 'is_scholarship' => $kind === 'scholarship', 'is_instructor' => $kind === 'instructor',
    ];
    if ($kind === 'summer') {
        $view['session_start'] = (string) mam_setting('summer_session_start', '');
        $view['session_end'] = (string) mam_setting('summer_session_end', '');
    }
    if ($d && $d['outcome'] === 'offer') {
        $place = [];
        foreach ([['courses', 'course_id'], ['levels', 'level_id'], ['programs', 'programme_id']] as [$t, $c]) {
            if (!empty($d[$c])) { $r = mam_db_row("SELECT name FROM $t WHERE id = ?", [(int) $d[$c]]); if ($r) $place[] = (string) $r['name']; }
        }
        $view['offer'] = ['placement' => implode(' · ', $place), 'aid' => mam_adm_aid_label($d), 'expires' => mam_adm_date_words($d['expires_at'] ?? null),
            'response' => (string) ($d['response'] ?? '') ?: (!empty($d['accepted_at']) ? 'accepted' : ''),
            'fee' => function_exists('mam_adm_offer_fee_words') ? mam_adm_offer_fee_words($h, $d) : ''];
    }
    return $view;
}

/**
 * Find an application by its reference and an email that belongs to it —
 * the applicant's own or the guardian's (a child's application is followed by
 * the parent who made it). Both are required, so references are not
 * enumerable. Returns the status view, or null.
 */
function mam_adm_status_lookup(string $reference, string $email): ?array {
    $ref = strtoupper(trim($reference));
    $mail = strtolower(trim($email));
    if ($ref === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) return null;
    $h = mam_db_row('SELECT * FROM admission_applications WHERE UPPER(reference) = ?', [$ref]);
    if (!$h) {
        // An application from before the copy: find its old row by reference and make its header.
        $src = null;
        if (preg_match('/^FAC-(\d+)$/', $ref, $m)) $src = ['instructor_applications', (int) $m[1]];
        else foreach (['applications', 'summer_applications', 'scholarship_applications'] as $t) {
            $r = mam_db_row("SELECT id FROM $t WHERE UPPER(reference) = ?", [$ref]);
            if ($r) { $src = [$t, (int) $r['id']]; break; }
        }
        if ($src === null) return null;
        $id = mam_adm_capture($src[0], $src[1]);
        $h = $id ? mam_adm_get($id) : null;
        if (!$h) return null;
    } else {
        $h = mam_adm_refresh((int) $h['id']) ?? $h;
    }
    $mails = array_filter([strtolower((string) $h['applicant_email']), strtolower((string) $h['guardian_email'])]);
    // The old rows' own addresses too (a year-round applicant's record, the
    // guardian named on it): the header normalises a placeholder away.
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    foreach (['c_email', 'parent_email', 'email', 'guardian_email'] as $k) {
        if (!empty($row[$k])) $mails[] = strtolower(trim((string) $row[$k]));
    }
    if (!in_array($mail, $mails, true)) return null;
    $view = mam_adm_status_view($h);
    // Only someone who proved the reference AND an email may answer an offer:
    // the token is handed out here and nowhere else (admission-decide.php).
    if (isset($view['offer']) && function_exists('mam_adm_family_can_respond') && mam_adm_family_can_respond($h)) {
        $view['offer']['respond'] = mam_adm_respond_block($h);
    }
    // The family's admission letters, with their tokened links — here, after the
    // reference AND an email were proved, and nowhere unauthenticated.
    if (function_exists('mam_letters_family')) $view['letters'] = mam_letters_family((int) $h['id']);
    return $view;
}

/**
 * The "where it stands" block for an email: the same steps as /status, the
 * next step, the reference, the link and who to contact. Inline styles only
 * (mail clients). Pure apart from reads.
 */
function mam_adm_email_status_block(array $h): string {
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $d = mam_adm_decision((int) $h['id']);
    $rows = '';
    foreach (mam_adm_timeline($h, $d) as $s) {
        $mark = $s['state'] === 'done' ? '&#10003;' : ($s['state'] === 'current' ? '&#9679;' : '&#9675;');
        $col = $s['state'] === 'upcoming' ? '#9A8C7C' : '#1A120B';
        $w = $s['state'] === 'current' ? '700' : '400';
        $rows .= "<tr><td style='padding:4px 10px 4px 0;color:#B8721B;font-size:14px;width:18px;vertical-align:top'>$mark</td>"
            . "<td style='padding:4px 0;color:$col;font-size:14px;font-weight:$w'>" . $e($s['label'])
            . ($s['date'] !== '' && $s['state'] !== 'upcoming' ? " <span style='color:#9A8C7C;font-weight:400'>&middot; " . $e(mam_adm_date_words($s['date'])) . '</span>' : '') . '</td></tr>';
    }
    $n = mam_adm_next($h, $d);
    $c = mam_adm_contact_for((string) $h['kind']);
    $url = mam_admissions_url('/status?ref=' . rawurlencode((string) $h['reference']));
    return "<div style='margin:22px 0 6px;padding:18px 20px;border:1px solid #ECDFC4;border-radius:12px;background:#FFFDF8'>"
        . "<p style='margin:0 0 8px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#9A6B1E;font-weight:700'>Where it stands</p>"
        . "<table role='presentation' cellpadding='0' cellspacing='0' border='0' style='margin:0 0 12px'>$rows</table>"
        . ($n['text'] !== '' ? "<p style='margin:0 0 10px;font-size:14px;line-height:1.6;color:#1A120B'><strong>What happens next:</strong> " . $e($n['text']) . '</p>' : '')
        . "<p style='margin:0 0 6px;font-size:14px;color:#4A3624'>Reference <strong>" . $e($h['reference']) . "</strong> &middot; <a href='" . $e($url) . "' style='color:#B8721B;font-weight:600'>Track it online</a></p>"
        . "<p style='margin:0;font-size:13px;color:#7A5C3D'>Questions: <a href='mailto:" . $e($c['email']) . "' style='color:#B8721B'>" . $e($c['email']) . '</a> &middot; ' . $e($c['phone']) . ' (calls and WhatsApp)</p>'
        . '</div>';
}

/** The status block for an old row (the per-kind letters and confirmations call this). '' when there is no header. */
function mam_adm_email_status_block_for(string $table, int $id): string {
    try {
        $aid = mam_adm_for_source($table, $id)['id'] ?? mam_adm_capture($table, $id);
        $h = $aid ? mam_adm_get((int) $aid) : null;
        return $h ? mam_adm_email_status_block($h) : '';
    } catch (Throwable $e) {
        mam_log('warn', 'admission_status_block_failed', ['table' => $table, 'id' => $id, 'err' => $e->getMessage()]);
        return '';
    }
}

/* ── The console: one list across every kind, and the card ──────────────── */

/** The unified list. $f: kind, stage, q, limit. */
function mam_adm_list(array $f = []): array {
    $w = []; $a = [];
    $kind = (string) ($f['kind'] ?? '');
    if (in_array($kind, MAM_ADM_KINDS, true)) { $w[] = 'h.kind = ?'; $a[] = $kind; }
    $stage = (string) ($f['stage'] ?? '');
    $cur = "(SELECT %s FROM admission_decisions d WHERE d.admission_id = h.id AND d.superseded_at IS NULL ORDER BY d.id DESC LIMIT 1)";
    // Open = what needs the office: a waiting-list place has left the reviewers'
    // queue (it has its own tab), as Slate moves a waitlisted file out of the bins.
    if ($stage === 'open') $w[] = "h.stage NOT IN ('enrolled','closed') AND NOT (h.stage = 'decision_made' AND " . sprintf($cur, 'outcome') . " = 'waitlist')";
    elseif ($stage === 'waitlist') $w[] = "h.stage = 'decision_made' AND " . sprintf($cur, 'outcome') . " = 'waitlist'";
    // Accepted, not yet a learner (NGG's "unfinished").
    elseif ($stage === 'unfinished') $w[] = "(h.stage = 'offer_accepted' OR (h.stage = 'decision_made' AND " . sprintf($cur, 'accepted_at') . " IS NOT NULL))";
    // Decided, not yet released to the family (decide ≠ release).
    elseif ($stage === 'unreleased') $w[] = sprintf($cur, 'held_at') . " IS NOT NULL AND " . sprintf($cur, 'released_at') . " IS NULL AND h.stage <> 'closed'";
    // An offer out with the family: released (or never held), not answered yet.
    elseif ($stage === 'offer') $w[] = "h.stage = 'decision_made' AND " . sprintf($cur, 'outcome') . " = 'offer' AND " . sprintf($cur, 'accepted_at') . " IS NULL AND ("
        . sprintf($cur, 'held_at') . " IS NULL OR " . sprintf($cur, 'released_at') . " IS NOT NULL)";
    // A flag, not a stage: still open and the assessment has to place them.
    elseif ($stage === 'assess') $w[] = "h.stage NOT IN ('enrolled','closed') AND h.needs_assessment = 1";
    elseif (in_array($stage, MAM_ADM_STAGES, true)) { $w[] = 'h.stage = ?'; $a[] = $stage; }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $w[] = '(h.reference LIKE ? OR h.applicant_name LIKE ? OR h.applicant_email LIKE ? OR h.guardian_email LIKE ? OR h.guardian_name LIKE ?)';
        $like = '%' . $q . '%';
        array_push($a, $like, $like, $like, $like, $like);
    }
    $limit = max(1, min(500, (int) ($f['limit'] ?? 200)));
    // `applying_for`: the first choice's course, or the instrument as written when it is not one (the inbox row's meta line).
    $rows = mam_db_all('SELECT h.*, (SELECT outcome FROM admission_decisions d WHERE d.admission_id = h.id AND d.superseded_at IS NULL ORDER BY d.id DESC LIMIT 1) AS outcome,
                               (SELECT deposit_cents FROM admission_decisions d WHERE d.admission_id = h.id AND d.superseded_at IS NULL ORDER BY d.id DESC LIMIT 1) AS deposit_cents,
                               (SELECT deposit_paid_at FROM admission_decisions d WHERE d.admission_id = h.id AND d.superseded_at IS NULL ORDER BY d.id DESC LIMIT 1) AS deposit_paid_at,
                               (SELECT response FROM admission_decisions d WHERE d.admission_id = h.id AND d.superseded_at IS NULL ORDER BY d.id DESC LIMIT 1) AS response,
                               (SELECT COALESCE(c.name, ch.instrument_text) FROM application_choices ch LEFT JOIN courses c ON c.id = ch.course_id
                                 WHERE ch.admission_id = h.id ORDER BY ch.choice_rank LIMIT 1) AS applying_for
                          FROM admission_applications h' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY h.id DESC LIMIT ' . $limit, $a);
    foreach ($rows as &$r) {
        $r['applying_for'] = mam_adm_instrument_words((string) ($r['applying_for'] ?? ''));
        $r['stage_label'] = mam_adm_stage_label_for($r, ['outcome' => $r['outcome'] ?? null, 'deposit_cents' => $r['deposit_cents'] ?? null,
            'deposit_paid_at' => $r['deposit_paid_at'] ?? null, 'response' => $r['response'] ?? null]);
        $r['kind_short'] = mam_adm_kind_short((string) $r['kind']);
        $r['duplicates'] = count(mam_adm_possible_duplicates($r));
        // "Already ours" and how many times before (NGG): the address is on a
        // person the academy already has; earlier applications by the same learner.
        $mail = (string) ($r['applicant_email'] ?: $r['guardian_email']);
        $r['known'] = $mail !== '' && (bool) mam_db_row("SELECT 1 FROM users WHERE LOWER(email) = ? AND role IN ('student','parent') LIMIT 1", [strtolower($mail)]);
        $r['earlier'] = (int) (mam_db_row('SELECT COUNT(*) AS n FROM admission_applications WHERE id < ? AND ((applicant_person_id IS NOT NULL AND applicant_person_id = ?)
                                             OR (applicant_email <> \'\' AND applicant_email = ?))', [(int) $r['id'], (int) ($r['applicant_person_id'] ?? 0), (string) $r['applicant_email']])['n'] ?? 0);
    }
    unset($r);
    return $rows;
}

/**
 * An instrument as the family typed it, in Title Case when they typed it all
 * lower case ("violin" → "Violin", "steel pan" → "Steel Pan"); anything with
 * capitals of its own ("Piano", "MetaMusic") is left as written.
 */
function mam_adm_instrument_words(string $t): string {
    $t = trim(preg_replace('/\s+/', ' ', $t) ?? '');
    return $t !== '' && $t === mb_strtolower($t) ? mb_convert_case($t, MB_CASE_TITLE) : $t;
}

/**
 * A programme by its catalogue name — the one the public site, the apply form
 * and config.js print ("Standard", "Certified Musician") — not the seed row's
 * "Standard Program". Unknown codes keep the row's own name.
 */
function mam_adm_programme_name(?string $code, ?string $name = null): string {
    return [
        'standard' => 'Standard', 'certified-musician' => 'Certified Musician', 'grand-musician' => 'Grand Musician',
        'crash' => 'Crash Programme', 'meta-order' => 'The MetaMusic Order',
    ][strtolower(trim((string) $code))] ?? trim((string) $name);
}

/**
 * The open application's key facts, as a record page's highlights strip
 * (Salesforce's compact layout, Linear's issue properties): a short label and
 * a clean value each — never a raw ISO date, never a lower-case instrument,
 * never "level: the assessment sets it" glued into one string. Reads the card
 * (mam_adm_card) only; no query. Returns:
 *   facts    [['label', 'value', 'note' (muted, after the value), 'title']] — up to seven
 *   learner  the learner's own contact line
 *   guardian the guardian's line, or null when the learner applied for themself
 */
function mam_adm_highlights(array $h, ?string $today = null): array {
    $kind = (string) ($h['kind'] ?? '');
    $choices = array_values($h['choices'] ?? []);
    $c0 = $choices[0] ?? [];
    $facts = [];
    $add = static function (string $label, string $value, string $note = '', string $title = '') use (&$facts) {
        if ($value !== '') $facts[] = ['label' => $label, 'value' => $value, 'note' => $note, 'title' => $title];
    };
    if ($kind === 'instructor') {
        $add('Would teach', implode(', ', array_values(array_filter(array_map(static fn($c) => (string) ($c['course_name'] ?? ''), $choices)))) ?: '—');
    } else {
        $course = (string) ($c0['course_name'] ?? '');
        $instr = mam_adm_instrument_words((string) ($c0['instrument_text'] ?? ''));
        $add($course !== '' ? 'Course' : 'Instrument', $course !== '' ? $course : ($instr !== '' ? $instr : '—'),
            $course === '' && $instr !== '' ? 'needs assessment' : '', $course === '' && $instr !== '' ? 'Not a course on the catalogue: the assessment places them' : '');
        $add('Programme', mam_adm_programme_name((string) ($c0['programme_code'] ?? ''), (string) ($c0['programme_name'] ?? '')));
        if ($kind === 'student' || (string) ($c0['level_name'] ?? '') !== '') $add('Level', (string) ($c0['level_name'] ?? '') ?: 'Set by assessment');
        $mode = strtolower(trim((string) ($c0['mode'] ?? '')));
        $add('Mode', $mode === '' ? '' : (['onsite' => 'Onsite', 'online' => 'Online', 'hybrid' => 'Hybrid'][$mode] ?? ucfirst($mode)));
        $ex = strtolower(trim((string) ($c0['expression'] ?? '')));
        $add('Expression', $ex === '' ? '' : ($ex === 'all' ? 'All three' : ucfirst($ex)));
        $more = array_values(array_filter(array_map(static fn($c) => (string) ($c['course_name'] ?? '') ?: mam_adm_instrument_words((string) ($c['instrument_text'] ?? '')), array_slice($choices, 1))));
        if ($more) $add('Also', implode(', ', $more));
    }
    $add('Applied', mam_adm_date_words($h['submitted_at'] ?? null) ?: mam_adm_date_words($h['created_at'] ?? null));
    $dob = substr(trim((string) ($h['applicant_dob'] ?? '')), 0, 10);
    $today = $today ?? mam_session_today();
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) && $dob <= $today) {
        $age = (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($dob))->y;
        $add('Age', (string) $age, '', 'Born ' . mam_adm_date_words($dob));
    }
    $facts = array_slice($facts, 0, 7);
    $learner = trim((string) ($h['applicant_email'] ?? '')) ?: 'No email of their own';
    $guardian = (string) ($h['relationship'] ?? '') === 'guardian'
        ? (implode(' · ', array_filter([trim((string) ($h['guardian_name'] ?? '')), trim((string) ($h['guardian_email'] ?? ''))])) ?: 'Not named')
        : null;
    return ['facts' => $facts, 'learner' => $learner, 'guardian' => $guardian];
}

/** Counts by kind and by stage, for the filters. */
function mam_adm_counts(): array {
    $k = []; $s = [];
    foreach (mam_db_all('SELECT kind, COUNT(*) AS n FROM admission_applications GROUP BY kind') as $r) $k[(string) $r['kind']] = (int) $r['n'];
    foreach (mam_db_all('SELECT stage, COUNT(*) AS n FROM admission_applications GROUP BY stage') as $r) $s[(string) $r['stage']] = (int) $r['n'];
    $cur = "(SELECT %s FROM admission_decisions d WHERE d.admission_id = h.id AND d.superseded_at IS NULL ORDER BY d.id DESC LIMIT 1)";
    $s['waitlist'] = (int) (mam_db_row("SELECT COUNT(*) AS n FROM admission_applications h WHERE h.stage = 'decision_made' AND " . sprintf($cur, 'outcome') . " = 'waitlist'")['n'] ?? 0);
    $s['open'] = array_sum(array_diff_key($s, ['enrolled' => 1, 'closed' => 1, 'waitlist' => 1])) - $s['waitlist'];
    $s['unfinished'] = (int) (mam_db_row("SELECT COUNT(*) AS n FROM admission_applications h WHERE h.stage = 'offer_accepted' OR (h.stage = 'decision_made' AND " . sprintf($cur, 'accepted_at') . " IS NOT NULL)")['n'] ?? 0);
    $s['offer'] = (int) (mam_db_row("SELECT COUNT(*) AS n FROM admission_applications h WHERE h.stage = 'decision_made' AND " . sprintf($cur, 'outcome') . " = 'offer' AND "
        . sprintf($cur, 'accepted_at') . " IS NULL AND (" . sprintf($cur, 'held_at') . " IS NULL OR " . sprintf($cur, 'released_at') . " IS NOT NULL)")['n'] ?? 0);
    $s['assess'] = (int) (mam_db_row("SELECT COUNT(*) AS n FROM admission_applications WHERE stage NOT IN ('enrolled','closed') AND needs_assessment = 1")['n'] ?? 0);
    $s['unreleased'] = (int) (mam_db_row("SELECT COUNT(*) AS n FROM admission_applications h WHERE h.stage <> 'closed' AND " . sprintf($cur, 'held_at') . " IS NOT NULL AND " . sprintf($cur, 'released_at') . " IS NULL")['n'] ?? 0);
    return ['kind' => $k, 'stage' => $s, 'total' => array_sum($k)];
}

/** Everything the console card needs about one application. */
function mam_adm_card(int $id): ?array {
    $h = mam_adm_refresh($id);
    if (!$h) return null;
    $kind = (string) $h['kind'];
    $h['kind_short'] = mam_adm_kind_short($kind);
    $h['decision'] = mam_adm_decision($id);
    // The intake: the authored term when one matched (mam_adm_intake_term), else the label only.
    $h['intake_term'] = !empty($h['intake_term_id'])
        ? (mam_db_row('SELECT id, code, label, year_label, starts_on, ends_on FROM academic_terms WHERE id = ?', [(int) $h['intake_term_id']]) ?: null) : null;
    $h['stage_label'] = mam_adm_stage_label_for($h, $h['decision']);
    $h['decisions'] = mam_db_all('SELECT d.*, u.name AS decided_by_name, c.name AS course_name, l.name AS level_name, p.name AS programme_name
                                    FROM admission_decisions d LEFT JOIN users u ON u.id = d.decided_by LEFT JOIN courses c ON c.id = d.course_id
                                    LEFT JOIN levels l ON l.id = d.level_id LEFT JOIN programs p ON p.id = d.programme_id
                                   WHERE d.admission_id = ? ORDER BY d.id DESC', [$id]);
    $h['choices'] = mam_db_all('SELECT ch.*, c.name AS course_name, c.code AS course_code, l.name AS level_name, l.code AS level_code, p.name AS programme_name, p.code AS programme_code
                                  FROM application_choices ch LEFT JOIN courses c ON c.id = ch.course_id LEFT JOIN levels l ON l.id = ch.level_id
                                  LEFT JOIN programs p ON p.id = ch.programme_id WHERE ch.admission_id = ? ORDER BY ch.choice_rank', [$id]);
    $h['events'] = mam_db_all('SELECT e.*, u.name AS actor_name FROM admission_events e LEFT JOIN users u ON u.id = e.actor_id WHERE e.admission_id = ? ORDER BY e.id DESC LIMIT 30', [$id]);
    $h['notices'] = mam_db_all('SELECT * FROM admission_notices WHERE admission_id = ? ORDER BY id DESC LIMIT 20', [$id]);
    $h['duplicates'] = mam_adm_possible_duplicates($h);
    $h['moves'] = array_values(array_diff(mam_adm_transitions()[$kind][(string) $h['stage']] ?? [], ['decision_made', 'enrolled', 'offer_accepted']));
    $h['answers'] = json_decode((string) ($h['answers_json'] ?? ''), true) ?: [];
    $h['family_view'] = mam_adm_status_view($h);
    $h['convertible'] = in_array($kind, ['student', 'summer', 'instructor'], true) && !in_array((string) $h['stage'], ['enrolled', 'closed'], true);
    $h['old_link'] = ['student' => ['admissions', ['app' => (int) $h['source_id']]], 'summer' => ['admissions', ['type' => 'summer', 'app' => (int) $h['source_id']]],
                      'scholarship' => ['admissions', ['type' => 'scholarship', 'app' => (int) $h['source_id']]], 'instructor' => ['faculty', ['app' => (int) $h['source_id']]]][$kind] ?? null;
    return $h;
}
