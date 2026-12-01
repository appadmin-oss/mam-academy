<?php
/**
 * The guided decision (2026-11-30 — schema v117).
 * ─────────────────────────────────────────────────────────────
 * The console card used to decide an application with a "Move to: Choose the
 * next step…" select and a reason box: every legal move looked the same, the
 * consequences were in a hint under the button, and nothing said that the
 * guardian had not been linked or the class was full until the move was made.
 * This file is what the card asks instead. The SERVER decides; the page only
 * renders what it is told.
 *
 *   mam_adm_readiness($h)        the checklist, DERIVED from the records, never
 *                                ticked: identity, guardian, consents, the
 *                                registration fee, the assessment, placement,
 *                                capacity, duplicates — each with where to fix it
 *   mam_adm_stepper($h)          the stages of the kind, the current one, days
 *                                in it and the promise it is measured against
 *   mam_adm_next_actions($id)    the moves allowed from here: a verb, what it
 *                                does in plain words, ONE recommended with why,
 *                                and the refused ones listed with their reason
 *   mam_adm_act($id, $act, …)    does one of them — through mam_adm_decide /
 *                                mam_adm_transition / mam_admission_convert /
 *                                mam_faculty_set_status, never a second
 *                                implementation — after re-checking it is allowed
 *   mam_adm_bulk_actions / _bulk the moves valid for EVERY selected application
 *   mam_adm_family_respond()     the family accepts or declines an offer
 *   mam_adm_offer_expiry_sweep() the nightly job: an offer nobody answered by
 *                                its date closes as expired, with a letter
 *   mam_adm_ai_suggestion()      advisory only, off unless ai_provider is set
 *
 * Nothing here decides on its own. The recommendation is a suggestion the
 * office can ignore; the AI's is labelled as one; the expiry sweep only acts
 * on a date a person wrote into the offer.
 *
 * What it adopts from how admissions systems structure decisions is in
 * docs/design/2026-11-design-system/ADMISSIONS-DECISIONS.md.
 */
declare(strict_types=1);


/** Moves that may be taken on many applications at once. A refusal is never one. */
const MAM_ADM_BULK_ACTS = ['review', 'assess', 'waitlist', 'offer', 'release'];

/** How long each stage should take before the stepper calls it overdue (days). */
const MAM_ADM_STAGE_SLA = ['submitted' => 5, 'assessment' => 14, 'offer_accepted' => 7];

/** Days an offer is held for (setting admissions_offer_days; its default is in mam_settings_schema()). */
function mam_adm_offer_days(): int {
    return mam_adm_policy()['offer_days'];
}

/**
 * The date an offer made today is held until: the application's intake's own
 * reply-by date when one is set and still ahead (admission-policy.php), else a
 * Lagos day plus the setting.
 */
function mam_adm_offer_expiry_default(?string $today = null, ?array $h = null): string {
    $today = $today ?? mam_session_today();
    $intake = mam_adm_intake_reply_by($h, $today);
    if ($intake !== null) return $intake;
    return (new DateTimeImmutable($today))->modify('+' . mam_adm_offer_days() . ' days')->format('Y-m-d');
}

/** Whether a family answers an offer for this kind (the table has offer_accepted after decision_made). */
function mam_adm_kind_takes_response(string $kind): bool {
    return mam_adm_can($kind, 'decision_made', 'offer_accepted');
}

/** The reason codes for a refusal, per kind, each with the sentence the family reads by default. */
function mam_adm_decline_codes(string $kind): array {
    $who = '{who}';
    switch ($kind) {
        case 'instructor':
            return [
                'subjects' => ['label' => 'Not recruiting for these subjects', 'sentence' => 'We are not taking on teachers for the subjects you offered at the moment.'],
                'experience' => ['label' => 'Experience does not match the role', 'sentence' => 'The panel was looking for more teaching experience at the levels we need.'],
                'interview' => ['label' => 'After the interview', 'sentence' => 'After the interview, the panel decided not to take the application forward this time.'],
                'other' => ['label' => 'Another reason (write it)', 'sentence' => ''],
            ];
        case 'scholarship':
            return [
                'funds' => ['label' => 'Awards are fully committed', 'sentence' => 'Every award in this round has been made, and the committee could not make another.'],
                'criteria' => ['label' => 'Does not meet the published criteria', 'sentence' => 'The committee read the application against the published criteria and could not make an award this time.'],
                'other' => ['label' => 'Another reason (write it)', 'sentence' => ''],
            ];
    }
    return [
        'capacity' => ['label' => 'No place left this intake', 'sentence' => 'Every place in the class this intake is taken.'],
        'level' => ['label' => 'Not the right level yet', 'sentence' => "The assessment showed the course would not be the right level for $who yet."],
        'schedule' => ['label' => 'The timetable does not fit', 'sentence' => 'The class times this intake do not fit the times you told us you can attend.'],
        'incomplete' => ['label' => 'The application is incomplete', 'sentence' => 'The application is missing information we asked for, and we could not reach you to complete it.'],
        'other' => ['label' => 'Another reason (write it)', 'sentence' => ''],
    ];
}

/** The verbs on the family's two buttons, per kind. */
function mam_adm_respond_labels(string $kind): array {
    return $kind === 'scholarship' ? ['accept' => 'Accept the award', 'decline' => 'Decline the award', 'wait' => '']
        : ['accept' => 'Accept the place', 'decline' => 'Decline the place', 'wait' => 'We would rather wait for our first choice'];
}

/** The respond block a family's surface draws: the token, the labels, and whether "wait" applies. */
function mam_adm_respond_block(array $h): array {
    $d = mam_adm_decision((int) $h['id']);
    $l = mam_adm_respond_labels((string) $h['kind']);
    if ((string) ($d['reason_code'] ?? '') !== 'alternative') $l['wait'] = '';
    return ['token' => mam_adm_respond_token($h)] + $l;
}

/** The one-tap answer link for an offer (the no-JS /offer page), or '' when it cannot be answered. */
function mam_adm_offer_link(array $h): string {
    if ((string) $h['stage'] !== 'decision_made' || !mam_adm_kind_takes_response((string) $h['kind'])) return '';
    return mam_admissions_url('/offer?ref=' . rawurlencode((string) $h['reference']) . '&t=' . rawurlencode(mam_adm_respond_token($h)));
}

/* ── Facts ───────────────────────────────────────────────────────────────── */

/**
 * Everything the checklist and the moves are worked out from, read once.
 * Pure apart from reads; never writes (opening a card must not change it).
 */
function mam_adm_facts(array $h): array {
    $kind = (string) $h['kind'];
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    $d = mam_adm_decision((int) $h['id']);
    $age = function_exists('mam_age_from_dob') ? mam_age_from_dob((string) ($h['applicant_dob'] ?? '') ?: null) : null;
    $choice = mam_db_row('SELECT * FROM application_choices WHERE admission_id = ? ORDER BY choice_rank LIMIT 1', [(int) $h['id']]) ?: [];
    $f = [
        'kind' => $kind, 'stage' => (string) $h['stage'], 'row' => $row, 'decision' => $d, 'age' => $age,
        'minor' => $age === null ? null : $age < MAM_ADULT_AGE,
        'guardian' => trim((string) ($h['guardian_email'] ?? '')) !== '' || trim((string) ($row['parent_email'] ?? '')) !== '',
        'hold' => null, 'consents' => null, 'fee' => null, 'assessment' => null,
        'course_id' => (int) ($d['course_id'] ?? 0) ?: ((int) ($choice['course_id'] ?? 0) ?: null),
        'level_id' => (int) ($d['level_id'] ?? 0) ?: ((int) ($choice['level_id'] ?? 0) ?: null),
        'programme_id' => (int) ($d['programme_id'] ?? 0) ?: ((int) ($choice['programme_id'] ?? 0) ?: null),
        'instrument_text' => (string) ($choice['instrument_text'] ?? ''),
        'cohort' => null, 'duplicates' => mam_adm_possible_duplicates($h),
        'contact' => mam_adm_contact($h),
        'held' => $d && !empty($d['held_at']) && empty($d['released_at']),
        'alternatives' => [],
    ];
    if ($kind === 'student') {
        $hold = $row ? mam_application_identity_held($row) : null;
        $f['hold'] = $hold ? mam_application_identity_hold_text($hold, null) : null;
        $f['consents'] = ['photo' => $row['photo_consent'] ?? null, 'media' => $row['media_consent'] ?? null];
        $settled = $row ? mam_enrol_fee_settled($row) : false;
        $claim = $row ? mam_db_row("SELECT c.id FROM fee_transfer_claims c JOIN payments p ON p.id = c.payment_id
                                     WHERE p.application_id = ? AND p.purpose = 'booking_fee' AND c.status = 'pending' LIMIT 1", [(int) $row['id']]) : null;
        $f['fee'] = $settled ? (!empty($row['fee_waiver']) ? 'waived' : 'paid') : ($claim ? 'claim' : 'unpaid');
    } elseif ($kind === 'summer') {
        $f['hold'] = (string) ($row['identity_hold'] ?? '') !== '' ? mam_summer_identity_hold_text(json_decode((string) $row['identity_hold'], true) ?: []) : null;
    }
    // The assessment: needed for an instrument that is not a course or a level
    // nobody chose; done once the application has been through the stage or a
    // placement was recorded.
    if (in_array($kind, ['student', 'scholarship', 'instructor'], true)) {
        $been = (bool) mam_db_row("SELECT 1 FROM admission_events WHERE admission_id = ? AND from_stage = 'assessment' AND to_stage <> 'assessment' LIMIT 1", [(int) $h['id']]);
        $placed = $kind === 'student' && !empty($row['customer_id'])
            && (bool) mam_db_row('SELECT 1 FROM auditer_results r JOIN users u ON u.id = r.student_id WHERE u.customer_id = ? LIMIT 1', [(int) $row['customer_id']]);
        $needed = $kind === 'student' ? ((int) ($h['needs_assessment'] ?? 0) === 1 || $f['level_id'] === null) : $kind === 'instructor';
        $byOffer = !$been && !$placed && $kind === 'student' && !empty($d['level_id']);
        $f['assessment'] = ['needed' => $needed, 'done' => $been || $placed || $byOffer, 'now' => (string) $h['stage'] === 'assessment', 'by_offer' => $byOffer];
    }
    if (in_array($kind, ['student', 'summer'], true) && $f['course_id']) $f['cohort'] = mam_adm_target_cohort($h, $f['course_id'], $f['level_id'], $f['programme_id']);
    if ($f['cohort'] && $f['cohort']['full']) $f['alternatives'] = mam_adm_alternatives($h, (int) $f['course_id'], (int) ($f['cohort']['id'] ?? 0));
    return $f;
}

/**
 * Other classes of the same course with a seat, for an offer when the first
 * choice is full (NGG's capacity-aware offer, where it lists centres by
 * distance; here, the course's other active classes). Read-only. Summer has
 * one class per course and year, so it has no alternatives.
 */
function mam_adm_alternatives(array $h, int $courseId, int $exceptCohort = 0): array {
    if ((string) $h['kind'] !== 'student' || $courseId <= 0) return [];
    $out = [];
    foreach (mam_db_all("SELECT * FROM cohorts WHERE course_id = ? AND status = 'active' AND legacy_class_id IS NULL AND id <> ?
                          AND (term IS NULL OR term NOT LIKE 'SUMMER-%') ORDER BY id LIMIT 20", [$courseId, $exceptCohort]) as $co) {
        $taken = function_exists('mam_lms_cohort_fill_count') ? (int) (mam_lms_cohort_fill_count((int) $co['id'])['enrolled'] ?? 0) : 0;
        $cap = $co['capacity'] === null ? null : (int) $co['capacity'];
        if ($cap !== null && $taken >= $cap) continue;
        $out[] = ['id' => (int) $co['id'], 'title' => (string) $co['title'], 'level_id' => $co['level_id'] !== null ? (int) $co['level_id'] : null,
                  'programme_id' => $co['program_id'] !== null ? (int) $co['program_id'] : null, 'left' => $cap === null ? null : $cap - $taken,
                  'words' => (string) $co['title'] . ' — ' . ($cap === null ? 'no seat limit' : ($cap - $taken) . ' of ' . $cap . ' seats left')];
        if (count($out) >= 5) break;
    }
    return $out;
}

/**
 * The class a placement lands in, read-only (never creates one): its title,
 * capacity, seats taken and left, and whether it is full. A placement with no
 * class yet reads `new` — a class is made on enrolment.
 */
function mam_adm_target_cohort(array $h, int $courseId, ?int $levelId, ?int $programmeId): array {
    $out = ['id' => null, 'title' => '', 'capacity' => null, 'filled' => 0, 'left' => null, 'full' => false, 'new' => true];
    try {
        if ((string) $h['kind'] === 'summer') {
            $row = mam_adm_source_row('summer_applications', (int) $h['source_id']) ?? [];
            $co = mam_db_row("SELECT * FROM cohorts WHERE course_id = ? AND term = ? ORDER BY id LIMIT 1", [$courseId, 'SUMMER-' . ((int) ($row['session_year'] ?? 0) ?: date('Y'))]);
        } else {
            $cid = function_exists('mam_lms_find_cohort') ? mam_lms_find_cohort($courseId, $levelId, $programmeId) : null;
            $co = $cid ? mam_db_row('SELECT * FROM cohorts WHERE id = ?', [$cid]) : null;
        }
        if (!$co) {
            $out['title'] = function_exists('mam_lms_cohort_default_title') ? mam_lms_cohort_default_title($courseId, $levelId) : '';
            return $out;
        }
        $fill = function_exists('mam_lms_cohort_fill_count') ? mam_lms_cohort_fill_count((int) $co['id']) : ['enrolled' => 0];
        $cap = $co['capacity'] === null ? null : (int) $co['capacity'];
        $taken = (int) ($fill['enrolled'] ?? 0);
        return ['id' => (int) $co['id'], 'title' => (string) $co['title'], 'capacity' => $cap, 'filled' => $taken,
                'left' => $cap === null ? null : max(0, $cap - $taken), 'full' => $cap !== null && $taken >= $cap, 'new' => false];
    } catch (Throwable $e) {
        mam_log('warn', 'admission_cohort_lookup_failed', ['id' => (int) $h['id'], 'err' => $e->getMessage()]);
        return $out;
    }
}

/* ── The readiness checklist ─────────────────────────────────────────────── */

/**
 * One row per thing that must be true before a place is offered or taken up.
 * state: ok | todo | wait (someone else's move: a payment claim waiting for a
 * second check) | na. Each todo names where it is fixed: ['label', 'screen',
 * 'params'] for a console screen, or ['label', 'act'] for a move on this card.
 */
function mam_adm_readiness(array $h, ?array $f = null): array {
    $f = $f ?? mam_adm_facts($h);
    $kind = $f['kind'];
    $items = [];
    $add = static function (string $key, string $label, string $state, string $detail, ?array $fix = null) use (&$items) {
        $items[] = ['key' => $key, 'label' => $label, 'state' => $state, 'detail' => $detail, 'fix' => $fix];
    };
    $open = static fn(string $screen, array $p = []) => ['screen' => $screen, 'params' => $p];

    if (in_array($kind, ['student', 'summer'], true)) {
        $add('identity', 'Identity clear', $f['hold'] ? 'todo' : 'ok',
            $f['hold'] ? 'Held: the email already belongs to someone else.' : 'No other person holds this email.',
            $f['hold'] ? ['label' => 'Release hold', 'act' => 'identity'] : null);
        if ($f['minor'] === false) {
            $add('guardian', 'Guardian', 'na', 'An adult applying for themself.');
        } else {
            $add('guardian', 'Guardian', $f['guardian'] ? 'ok' : 'todo',
                $f['guardian'] ? 'Named on the application' . ((string) ($h['guardian_name'] ?? '') !== '' ? ': ' . $h['guardian_name'] : '') . '.'
                    : ($f['minor'] === null ? 'Age unknown and no guardian named — an unknown age counts as a child.' : 'Under 18 and no guardian named.'),
                $f['guardian'] ? null : ['label' => 'Link guardian'] + $open('guardians'));
        }
    }
    if ($kind === 'student') {
        $c = $f['consents'];
        $unanswered = ($c['photo'] === null || $c['photo'] === '') || ($c['media'] === null || $c['media'] === '');
        $add('consents', 'Consents answered', $unanswered ? 'todo' : 'ok',
            $unanswered ? 'Photos or recordings not answered yet. A no is an answer; a blank is not.' : 'Photos and recordings both answered.',
            $unanswered ? ['label' => 'Ask family'] + $open('admissions', ['app' => (int) $h['source_id']]) : null);
        $fee = $f['fee'];
        $add('fee', 'Registration fee', ['paid' => 'ok', 'waived' => 'ok', 'claim' => 'wait', 'unpaid' => 'todo'][$fee],
            ['paid' => 'Paid.', 'waived' => 'Waived, with the reason on the application.', 'claim' => 'Recorded at the office; waiting for a second check.',
             'unpaid' => 'Not paid. Record a payment that arrived, or a waiver with a reason.'][$fee],
            $fee === 'unpaid' ? ['label' => 'Record waiver', 'act' => 'waiver'] : ($fee === 'claim' ? ['label' => 'Check payment'] + $open('invoices') : null));
    }
    if ($kind === 'student' && $f['decision'] && (int) ($f['decision']['deposit_cents'] ?? 0) > 0) {
        $ds = mam_adm_deposit_state($h, $f['decision']);
        $add('deposit', 'Acceptance deposit', $ds['paid'] ? 'ok' : 'wait', $ds['words'] . ($ds['paid'] ? '' : ' The family pays it online or at the office.'),
            $ds['paid'] ? null : ['label' => 'Check payment'] + $open('invoices'));
    }
    if ($f['assessment'] !== null) {
        $a = $f['assessment'];
        $word = $kind === 'student' ? 'Assessment' : 'Interview';
        if (!$a['needed'] && !$a['done']) {
            $add('assessment', $word, 'na', $kind === 'student' ? 'Not needed: the course and level are known.' : 'Optional for this kind.');
        } else {
            $add('assessment', $word, $a['done'] ? 'ok' : ($a['now'] ? 'wait' : 'todo'),
                $a['done'] ? (!empty($a['by_offer']) ? 'No assessment: the offer set the level.' : 'Held.') : ($a['now'] ? 'Booked — waiting for it to happen.'
                    : ($kind === 'student' ? ($f['instrument_text'] !== '' && !$f['course_id'] ? mam_adm_instrument_words($f['instrument_text']) . ' is not a course: the assessment places them.' : 'The level is not known: the assessment sets it.')
                        : 'The panel has not met the candidate yet.')),
                $a['done'] || $a['now'] ? null : ['label' => $kind === 'student' ? 'Book assessment' : 'Invite to interview', 'act' => 'assess']);
        }
    }
    if (in_array($kind, ['student', 'summer'], true)) {
        $add('placement', 'Placement chosen', $f['course_id'] ? 'ok' : 'todo',
            $f['course_id'] ? mam_adm_placement_words($f['course_id'], $f['level_id'], $f['programme_id']) : 'No course yet. Choose one in the offer.',
            $f['course_id'] ? null : ['label' => 'Choose placement', 'act' => 'offer']);
        $co = $f['cohort'];
        if (!$co) {
            $add('capacity', 'A seat in the class', 'na', 'Known once a course is chosen.');
        } elseif ($co['new']) {
            $add('capacity', 'A seat in the class', 'ok', 'No class yet for this placement; one is made on enrolment.');
        } else {
            $add('capacity', 'A seat in the class', $co['full'] ? 'todo' : 'ok',
                $co['title'] . ': ' . ($co['capacity'] === null ? 'no limit' : $co['filled'] . ' of ' . $co['capacity'] . ' taken'
                    . ($co['full'] ? ' — full.' : ', ' . $co['left'] . ' left.')),
                $co['full'] ? ['label' => 'Put on waiting list', 'act' => 'waitlist'] : null);
        }
        $add('duplicates', 'No duplicate', $f['duplicates'] ? 'todo' : 'ok',
            $f['duplicates'] ? count($f['duplicates']) . ' other open application' . (count($f['duplicates']) === 1 ? '' : 's') . ' for the same learner.' : 'No other open application for this learner.',
            $f['duplicates'] ? ['label' => 'Close duplicate', 'act' => 'duplicate'] : null);
    }
    if ($kind === 'instructor') {
        $ack = (int) ($f['row']['safeguarding_ack'] ?? 0) === 1;
        $add('safeguarding', 'Safeguarding acknowledged', $ack ? 'ok' : 'todo',
            $ack ? 'Signed on the application. References and clearances follow the offer.' : 'Not acknowledged on the application. Ask the candidate before an offer.');
    }
    return $items;
}

/** "Piano · Grade 2 · Standard", from ids. */
function mam_adm_placement_words(?int $courseId, ?int $levelId, ?int $programmeId): string {
    $out = [];
    foreach ([['courses', $courseId], ['levels', $levelId], ['programs', $programmeId]] as [$t, $id]) {
        if ($id) { $r = mam_db_row("SELECT name FROM $t WHERE id = ?", [$id]); if ($r) $out[] = (string) $r['name']; }
    }
    return implode(' · ', $out);
}

/* ── The stage stepper ───────────────────────────────────────────────────── */

/**
 * The kind's stages in order, the current one, how long it has been there and
 * whether that is past the promise for the stage: the reply-by date while it is
 * being read, the SLA table for the rest, the offer's own date while it waits
 * for the family.
 */
function mam_adm_stepper(array $h, ?array $d = null): array {
    $kind = (string) $h['kind'];
    $stage = (string) $h['stage'];
    $d = $d ?? mam_adm_decision((int) $h['id']);
    $steps = [];
    // A FINAL stage is not a step in progress: enrolled (or any stage the kind
    // cannot leave) is drawn done, and a closed application ends on its
    // outcome ("Not offered a place", "Withdrawn", …), never on a "now" step.
    $final = in_array($stage, ['enrolled', 'closed'], true) || !(mam_adm_transitions()[$kind][$stage] ?? ['?']);
    foreach (mam_adm_timeline($h, $d) as $s) {
        $state = $s['state'];
        if ($final && $state === 'current') $state = $s['key'] === 'closed' ? 'outcome' : 'done';
        $steps[] = ['key' => $s['key'], 'label' => $s['label'], 'state' => $state];
    }
    $since = substr((string) ($h['stage_at'] ?: ($h['submitted_at'] ?: $h['created_at'])), 0, 10);
    $today = mam_session_today();
    $days = $since !== '' ? max(0, (int) ((strtotime($today) - strtotime($since)) / 86400)) : 0;
    $sla = null; $overdue = false;
    if (in_array($stage, ['submitted', 'under_review'], true)) {
        $due = mam_adm_add_working_days((string) ($h['submitted_at'] ?: $h['created_at'] ?: $today), mam_adm_reply_days());
        $overdue = $today > $due;
        $sla = ($overdue ? 'Past the reply-by date, ' : 'Reply by ') . mam_adm_date_words($due) . ($overdue ? '. The family was promised an answer by then.' : '.');
        if ($stage === 'submitted' && $days > MAM_ADM_STAGE_SLA['submitted']) { $overdue = true; $sla = 'Nobody has looked in ' . $days . ' days. ' . $sla; }
    } elseif ($stage === 'decision_made' && ($d['outcome'] ?? '') === 'offer' && !empty($d['expires_at'])) {
        $overdue = $today > (string) $d['expires_at'];
        $sla = ($overdue ? 'The offer lapsed on ' : 'Held until ') . mam_adm_date_words((string) $d['expires_at']) . '.';
    } elseif ($stage === 'offer_accepted' && (int) ($d['deposit_cents'] ?? 0) > 0 && empty($d['deposit_paid_at']) && !empty($d['deposit_due'])) {
        $overdue = $today > (string) $d['deposit_due'];
        $sla = ($overdue ? 'The deposit was due on ' : 'Deposit due by ') . mam_adm_date_words((string) $d['deposit_due']) . '.';
    } elseif (isset(MAM_ADM_STAGE_SLA[$stage])) {
        $overdue = $days > MAM_ADM_STAGE_SLA[$stage];
        $sla = $overdue ? 'Longer than the ' . MAM_ADM_STAGE_SLA[$stage] . ' days this step should take.' : null;
    }
    return ['steps' => $steps, 'stage' => $stage, 'label' => mam_adm_stage_label_for($h, $d),
            'days' => $days, 'since' => $since, 'sla' => $final ? null : $sla, 'overdue' => $overdue && !$final, 'final' => $final];
}

/* ── The triage inbox (2026-11-30, the Applications screen) ───────────────── */

/**
 * How long an application has waited at its stage, against the promise for
 * that stage — the inbox row's waiting time and tone, after NGG's crInboxSla:
 * '' (fine), 'warn' at two thirds of the allowance, 'bad' once past it. The
 * rules are the stepper's (mam_adm_stepper), read from the header alone so a
 * 200-row list costs no extra query: the reply-by date while it is being read,
 * MAM_ADM_STAGE_SLA for assessment and offer accepted. A decision waiting on
 * the family, the waiting list and a final stage carry no tone.
 */
function mam_adm_sla(array $h, ?string $today = null): array {
    $today = $today ?? mam_session_today();
    $stage = (string) ($h['stage'] ?? '');
    $since = substr((string) (($h['stage_at'] ?? '') ?: (($h['submitted_at'] ?? '') ?: ($h['created_at'] ?? ''))), 0, 10);
    $days = $since !== '' ? max(0, (int) ((strtotime($today) - strtotime($since)) / 86400)) : 0;
    $out = ['days' => $days, 'since' => $since, 'due' => null, 'overdue' => false, 'tone' => '',
            'open' => !in_array($stage, ['enrolled', 'closed', 'draft'], true)];
    if (!$out['open']) return $out;
    if (in_array($stage, ['submitted', 'under_review'], true)) {
        $start = substr((string) (($h['submitted_at'] ?? '') ?: (($h['created_at'] ?? '') ?: $today)), 0, 10);
        $due = mam_adm_add_working_days($start, mam_adm_reply_days());
        $over = $today > $due || ($stage === 'submitted' && $days > MAM_ADM_STAGE_SLA['submitted']);
    } elseif (isset(MAM_ADM_STAGE_SLA[$stage])) {
        $start = $since ?: $today;
        $due = date('Y-m-d', strtotime($start . ' +' . MAM_ADM_STAGE_SLA[$stage] . ' days'));
        $over = $days > MAM_ADM_STAGE_SLA[$stage];
    } else {
        return $out;
    }
    $span = max(1, (strtotime($due) - strtotime($start)) / 86400);
    $used = (strtotime($today) - strtotime($start)) / 86400;
    $out['due'] = $due;
    $out['overdue'] = $over;
    $out['tone'] = $over ? 'bad' : ($used >= $span * 0.66 ? 'warn' : '');
    return $out;
}

/**
 * Order the list and cut it into runs, as NGG's inbox does (crInboxSort /
 * crInboxGroups). "triage" (the default) puts first what is costing somebody
 * most — overdue, then new (nobody has started reading), then the longest
 * waiting — and labels the runs Overdue · New · Waiting (a finished
 * application, in the Enrolled, Closed or Everything views, is Done). "newest"
 * and "oldest" are plain time, one run. Each row needs `sla` (mam_adm_sla).
 * Empty runs are dropped.
 */
function mam_adm_triage(array $rows, string $sort = 'triage'): array {
    $at = static fn(array $r) => (string) (($r['submitted_at'] ?? '') ?: ($r['created_at'] ?? ''));
    if ($sort === 'newest' || $sort === 'oldest') {
        usort($rows, static fn($a, $b) => $sort === 'newest' ? [$at($b), (int) $b['id']] <=> [$at($a), (int) $a['id']] : [$at($a), (int) $a['id']] <=> [$at($b), (int) $b['id']]);
        return $rows ? [['key' => 'all', 'label' => '', 'rows' => $rows]] : [];
    }
    $run = static function (array $r): string {
        if (empty($r['sla']['open'])) return 'done';
        if (!empty($r['sla']['overdue'])) return 'overdue';
        return (string) ($r['stage'] ?? '') === 'submitted' ? 'fresh' : 'waiting';
    };
    $rank = ['overdue' => 0, 'fresh' => 1, 'waiting' => 2, 'done' => 3];
    usort($rows, static fn($a, $b) => [$rank[$run($a)], (string) ($a['sla']['since'] ?? ''), (int) $a['id']] <=> [$rank[$run($b)], (string) ($b['sla']['since'] ?? ''), (int) $b['id']]);
    $g = [];
    foreach ($rows as $r) $g[$run($r)][] = $r;
    $out = [];
    foreach (['overdue' => 'Overdue', 'fresh' => 'New', 'waiting' => 'Waiting', 'done' => 'Done'] as $k => $l) {
        if (!empty($g[$k])) $out[] = ['key' => $k, 'label' => $l, 'rows' => $g[$k]];
    }
    return $out;
}

/** The order the action bar offers moves in after the primary: decisions first (NGG's 1 Accept · 2 Waitlist · 3 Reject), then the rest. */
const MAM_ADM_BAR_ORDER = ['enrol', 'offer', 'approve', 'release', 'accept', 'waitlist', 'decline', 'assess', 'review', 'ask', 'duplicate', 'withdraw'];

/**
 * Split mam_adm_next_actions() into the card's action bar: ONE primary (the
 * recommended move; with none, the decision this stage is heading for —
 * enrol, offer or approve — even when it is refused, so its blocker is the
 * first thing read), up to $n secondary buttons (allowed moves, in
 * MAM_ADM_BAR_ORDER), and everything else for the More menu — allowed moves,
 * then the refused ones, which stay LISTED with their reasons. Presentation
 * only: what is allowed is still the server's answer, re-asked on submit.
 */
function mam_adm_action_bar(array $na, int $n = 3): array {
    $by = [];
    foreach ($na['actions'] as $a) $by[$a['key']] = $a;
    $pos = array_flip(MAM_ADM_BAR_ORDER);
    uasort($by, static fn($a, $b) => ($pos[$a['key']] ?? 99) <=> ($pos[$b['key']] ?? 99));
    $primary = null;
    if (!empty($na['primary']) && isset($by[$na['primary']])) {
        $primary = $by[$na['primary']];
    } else {
        foreach (['enrol', 'offer', 'approve'] as $k) if (isset($by[$k])) { $primary = $by[$k]; break; }
        if (!$primary) foreach ($by as $a) if ($a['enabled']) { $primary = $a; break; }
    }
    if ($primary) unset($by[$primary['key']]);
    $secondary = [];
    foreach ($by as $k => $a) {
        if (count($secondary) >= $n) break;
        if ($a['enabled']) { $secondary[] = $a; unset($by[$k]); }
    }
    $more = array_merge(array_values(array_filter($by, static fn($a) => $a['enabled'])), array_values(array_filter($by, static fn($a) => !$a['enabled'])));
    return ['primary' => $primary, 'secondary' => $secondary, 'more' => $more];
}

/** Whether a move needs anything typed or chosen before it can go (else the button posts it at once). */
function mam_adm_act_needs_form(array $a, string $kind): bool {
    return in_array($a['composer'], ['offer', 'waitlist', 'decline', 'duplicate', 'withdraw', 'ask'], true)
        || ($a['composer'] === 'enrol' && $kind === 'student');
}

/* ── The moves ───────────────────────────────────────────────────────────── */

/** Who the family's letter goes to, in words. */
function mam_adm_who_hears(array $f): string {
    $c = $f['contact'];
    if (empty($c['email'])) return 'nobody (there is no address to write to)';
    return (!empty($c['guardian']) ? 'the guardian' : ($f['kind'] === 'instructor' ? 'the candidate' : 'the applicant')) . ' (' . $c['email'] . ')';
}

/**
 * The moves allowed from here, each:
 *   key, label (a verb), consequence (one line: who is told, what is held, by
 *   when), composer (which form the card draws), recommended (bool), why
 *   (when recommended), blockers [['text','fix']] — any blocker refuses the
 *   move, cautions [text] — shown, not refusing, enabled, bulk (bool), cap.
 * Plus: primary (the recommended key or null) and why_none when nothing is
 * recommended. Refused moves are LISTED, disabled, with their reason.
 */
function mam_adm_next_actions(int $id, ?int $viewer = null): array {
    $h = mam_adm_refresh($id);
    if (!$h) throw new RuntimeException('not_found');
    $f = mam_adm_facts($h);
    $kind = $f['kind'];
    $stage = $f['stage'];
    $d = $f['decision'];
    $out = ['id' => $id, 'kind' => $kind, 'stage' => $stage, 'actions' => [], 'primary' => null, 'why_none' => null,
            'readiness' => mam_adm_readiness($h, $f), 'stepper' => mam_adm_stepper($h, $d)];
    if (in_array($stage, ['enrolled', 'closed', 'draft'], true)) {
        $out['why_none'] = $stage === 'draft' ? 'Not sent yet: nothing to decide.' : 'Final: ' . $out['stepper']['label'] . '. Nothing further to decide.';
        return $out;
    }
    $can = static fn(string $to) => mam_adm_can($kind, $stage, $to);
    $who = mam_adm_who_hears($f);
    $isOffer = $d && $d['outcome'] === 'offer' && $stage === 'decision_made';
    $held = $d && !empty($d['held_at']) && empty($d['released_at']);
    $isWait = $d && $d['outcome'] === 'waitlist' && $stage === 'decision_made';
    $accepted = $stage === 'offer_accepted' || ($d && !empty($d['accepted_at']));
    $holdB = $f['hold'] ? [['text' => 'Identity hold — the email belongs to someone else', 'fix' => ['label' => 'Release hold', 'act' => 'identity']]] : [];
    $guardB = (in_array($kind, ['student', 'summer'], true) && $f['minor'] !== false && !$f['guardian'])
        ? [['text' => 'Guardian not yet linked', 'fix' => ['label' => 'Link guardian', 'screen' => 'guardians', 'params' => []]]] : [];
    $dupB = $f['duplicates'] ? [['text' => 'Possible duplicate — decide which application to keep first', 'fix' => ['label' => 'Close duplicate', 'act' => 'duplicate']]] : [];
    $fullB = ($f['cohort'] && $f['cohort']['full'] && !$f['alternatives'])
        ? [['text' => 'Cohort full — waitlist instead', 'fix' => ['label' => 'Put on waiting list', 'act' => 'waitlist']]] : [];
    $altC = ($f['cohort'] && $f['cohort']['full'] && $f['alternatives'])
        ? 'Their first choice (' . $f['cohort']['title'] . ') is full. Offer one of ' . count($f['alternatives']) . ' other class' . (count($f['alternatives']) === 1 ? '' : 'es') . ' with room; the family can say they would rather wait.' : '';
    // Applications wait for months: the age is checked again now, not as it was on the form (NGG).
    $ageNow = $f['age'];
    $ageC = '';
    if ($ageNow !== null && (string) ($h['relationship'] ?? '') === 'guardian' && $ageNow >= MAM_ADULT_AGE) $ageC = 'Now ' . $ageNow . ': an adult signs and is written to in their own name. Check the guardian is still the right contact.';
    $progCode = $f['programme_id'] ? (string) (mam_db_row('SELECT code FROM programs WHERE id = ?', [$f['programme_id']])['code'] ?? '') : '';
    if ($ageNow !== null && $progCode === 'ktams' && $ageNow >= 16) $ageC = trim($ageC . ' Now ' . $ageNow . ': KTAMS is the under-16 programme — choose another.');
    // Two-person release (admission-policy.php): who is LOOKING decides whether
    // Release is open to them; the decider never releases their own decision.
    $relB = [];
    if ($f['held'] && $d && ($why = mam_adm_release_check($d, $viewer)) !== null) {
        $relB[] = ['text' => mam_adm_act_refusal($why), 'fix' => null];
    }
    // The acceptance deposit frozen at the yes (admission-policy.php).
    $dep = $kind === 'student' ? mam_adm_deposit_state($h, $d) : ['required' => false, 'paid' => false];
    $acts = [];
    $mk = static function (string $key, string $label, string $consequence, string $composer, array $blockers = [], array $cautions = [], string $cap = 'admissions') {
        return ['key' => $key, 'label' => $label, 'consequence' => $consequence, 'composer' => $composer, 'recommended' => false, 'why' => '',
                'blockers' => $blockers, 'cautions' => array_values(array_filter($cautions)), 'enabled' => !$blockers,
                'bulk' => in_array($key, MAM_ADM_BULK_ACTS, true), 'cap' => $cap];
    };

    // Start the review.
    if ($stage === 'submitted' && $can('under_review')) {
        $acts['review'] = $mk('review', 'Start the review', 'Marks it as being read. No email; the family’s status page says we are reading it.', 'confirm');
    }
    // The assessment / interview.
    if ($can('assessment') && $stage !== 'assessment' && !in_array($stage, ['decision_made', 'offer_accepted'], true)) {
        if ($kind === 'student') {
            $acts['assess'] = $mk('assess', 'Book the assessment', 'Emails ' . $who . ' a link to choose an MAM Auditer assessment time. The stage shows Assessment.', 'confirm');
        } else {
            $acts['assess'] = $mk('assess', 'Invite to interview', 'Emails ' . $who . ' that ' . ($kind === 'instructor' ? 'the panel' : 'the committee') . ' will arrange an interview. There is nothing for them to book.', 'confirm');
        }
    }
    // The offer (for a teacher: approve, which takes them on).
    if ($kind === 'instructor') {
        if ($can('enrolled')) {
            $acts['approve'] = $mk('approve', 'Approve and take on',
                'Makes the instructor account and emails ' . $who . ' an invitation to choose a password (never a password), then the welcome letter. References and clearances follow.',
                'approve', [], [$f['assessment'] && !$f['assessment']['done'] ? 'No interview is recorded yet.' : ''], 'users');
        }
    } elseif (($can('decision_made') || $isWait || $isOffer) && !$accepted) {
        $expiry = mam_adm_kind_takes_response($kind) ? ' and holds the place until ' . mam_adm_date_words(mam_adm_offer_expiry_default(null, $h)) . ' for them to accept' : '';
        $label = ['scholarship' => 'Offer an award', 'summer' => 'Confirm a place'][$kind] ?? 'Make an offer';
        $cautions = [];
        if ($f['assessment'] && $f['assessment']['needed'] && !$f['assessment']['done']) $cautions[] = $kind === 'student' ? 'No assessment yet: the offer will name the level you choose.' : 'No interview recorded.';
        if ($kind === 'student' && $f['fee'] === 'unpaid') $cautions[] = 'The registration fee is unpaid; enrolment will need it paid or waived.';
        if ($kind === 'student' && $f['consents'] && ($f['consents']['photo'] === null || $f['consents']['media'] === null)) $cautions[] = 'A consent is unanswered.';
        if ($altC !== '') $cautions[] = $altC;
        if ($ageC !== '') $cautions[] = $ageC;
        if ($isOffer) $label = 'Change the offer';
        $acts['offer'] = $mk('offer', $label, ($isOffer ? 'Replaces the offer (the earlier one stays in the history) and e' : 'E') . 'mails ' . $who . ' the offer letter' . $expiry
            . ($isOffer ? '; the same letter is not sent twice in a day' : '') . '. Earlier decisions are kept.', 'offer',
            array_merge($holdB, $guardB, $dupB, $kind === 'scholarship' ? [] : $fullB), $cautions);
    }
    // The waiting list.
    if ($kind !== 'instructor' && ($can('decision_made') || $isOffer) && !$isWait && !$accepted && !($kind === 'summer' && $isOffer)) {
        $pos = mam_adm_waitlist_position($h, $f) ;
        $acts['waitlist'] = $mk('waitlist', 'Put on the waiting list',
            'Emails ' . $who . ' that they are on the waiting list (they would be number ' . $pos . '). Nothing is held; a later offer replaces this.', 'waitlist', $dupB);
    }
    // The family's yes, recorded by the office (a phone call, the front desk).
    if ($isOffer && empty($d['accepted_at']) && mam_adm_kind_takes_response($kind)) {
        $p0 = mam_adm_policy();
        $acts['accept'] = $mk('accept', 'Record the family’s yes', 'For a yes given by phone or at the desk. Moves it to Offer accepted and '
            . ($kind === 'student' && $p0['deposit'] !== 'none' ? 'emails ' . $who . ' how to pay the acceptance deposit; the learner is enrolled when it is paid.'
                : ($kind === 'student' ? 'enrols the learner at once when nothing blocks it.' : 'sends no email.'))
            . ' The family can also answer on the status page.', 'confirm');
    }
    // Enrol.
    if (in_array($kind, ['student', 'summer'], true) && ($isOffer || $stage === 'offer_accepted') && $can('enrolled')) {
        $bl = array_merge($holdB, $guardB);
        if ($kind === 'student' && $f['fee'] === 'unpaid') $bl[] = ['text' => 'Registration fee unpaid — record a waiver or payment', 'fix' => ['label' => 'Record waiver', 'act' => 'waiver']];
        if ($kind === 'student' && $f['fee'] === 'claim') $bl[] = ['text' => 'The registration fee is waiting for a second check', 'fix' => ['label' => 'Check payment', 'screen' => 'invoices', 'params' => []]];
        if (!$f['course_id']) $bl[] = ['text' => 'No course chosen — make the offer with a course first', 'fix' => ['label' => 'Make an offer', 'act' => 'offer']];
        if ($held) $bl[] = $relB ? ['text' => 'The offer is held — a second admissions person releases it', 'fix' => null]
            : ['text' => 'The offer is held — release it first', 'fix' => ['label' => 'Release the decision', 'act' => 'release']];
        if ($dep['required'] && !$dep['paid']) $bl[] = ['text' => 'Acceptance deposit not paid yet — ' . mam_adm_usd((int) $dep['cents']) . ' due' . (!empty($dep['due']) ? ' by ' . mam_adm_date_words((string) $dep['due']) : '')
            . '. When it is paid (online, or recorded at the office and checked by a second person) the learner is enrolled', 'fix' => ['label' => 'Check payment', 'screen' => 'invoices', 'params' => []]];
        $co = $f['cohort'];
        $where = $co ? ($co['new'] ? 'a new class (' . $co['title'] . ')' : $co['title'] . ($co['full'] ? ' — full, so its waiting list' : '')) : 'the class the offer names';
        $acts['enrol'] = $mk('enrol', 'Enrol',
            'Makes the learner’s account and the guardian’s (invitations, never passwords), places them in ' . $where . ', issues the fee invoice with any aid, the ID card, and emails ' . $who . '.',
            'enrol', $bl, [$kind === 'student' && $isOffer && empty($d['accepted_at']) ? 'The family has not accepted yet.' : '', $ageC]);
    }
    // Release a held decision (decide ≠ release).
    if ($f['held']) {
        $acts['release'] = $mk('release', 'Release the decision',
            'Shows it on the family’s status page and emails ' . $who . ' the ' . (['offer' => 'offer', 'waitlist' => 'waiting-list'][$d['outcome']] ?? '') . ' letter'
            . ($d['outcome'] === 'offer' && !empty($d['expires_at']) ? '; the offer is held until ' . mam_adm_date_words(max((string) $d['expires_at'], mam_adm_offer_expiry_default(null, $h))) : '') . '.', 'confirm', $relB,
            [($sch = mam_adm_release_scheduled_for($id)) ? 'Already scheduled to be released at ' . mam_adm_release_when_words((string) $sch['run_at_local']) . '.' : '']);
        unset($acts['accept']);
    }
    // Ask the family for something, without deciding (NGG's "ask the applicant").
    if (in_array($stage, ['submitted', 'under_review', 'assessment'], true) || $isWait) {
        $acts['ask'] = $mk('ask', 'Ask the family for something',
            'Emails ' . $who . ' your question and keeps it on the application. Decides nothing' . ($stage === 'submitted' ? '; the stage moves to under review' : '') . '.', 'ask',
            empty($f['contact']['email']) ? [['text' => 'No email address — call them instead', 'fix' => null]] : []);
    }
    // Close as a duplicate.
    if ($f['duplicates'] && $can('closed')) {
        $acts['duplicate'] = $mk('duplicate', 'Close as duplicate', 'Closes THIS application as a repeat of the one you keep. ' . ucfirst($who) . ' is told; nothing in either is lost.', 'duplicate');
    }
    // The refusal.
    // (A confirmed summer place cannot be refused by the old machine: it is withdrawn.)
    if ($can('closed') && !$accepted && !($kind === 'summer' && $isOffer)) {
        $label = ['scholarship' => 'Not awarded this time', 'instructor' => 'Decline'][$kind] ?? 'Not this intake';
        $acts['decline'] = $mk('decline', $label, 'Closes the application and emails ' . $who . ' the sentence you write, in those words.', 'decline');
    }
    // Withdrawn (the family asked; no letter).
    if ($can('closed')) {
        $acts['withdraw'] = $mk('withdraw', 'Close as withdrawn', 'For a family who asked to stop. Closes it with no letter; the note is kept in the history.', 'withdraw');
    }

    // ONE recommendation, with its reason. It must be a move that is allowed.
    $rec = null; $why = '';
    $pick = static function (string $k, string $w) use (&$rec, &$why, $acts) { if ($rec === null && isset($acts[$k]) && $acts[$k]['enabled']) { $rec = $k; $why = $w; } };
    if ($f['duplicates']) $pick('duplicate', 'Another open application is for the same learner. Decide which one carries on before anything else.');
    if ($stage === 'submitted') $pick('review', 'Nobody has started reading it yet.');
    if ($stage === 'offer_accepted') $pick('enrol', 'The family accepted. Enrolling places them and bills the placement.');
    if ($isOffer && $kind === 'summer') $pick('enrol', 'The place is confirmed; enrolling makes the accounts and the class place.');
    if ($isOffer && !empty($d['accepted_at'])) $pick('enrol', 'The family accepted.');
    if ($f['assessment'] && $f['assessment']['needed'] && !$f['assessment']['done'] && !$f['assessment']['now'])
        $pick('assess', $kind === 'student' ? 'The level or the course is not known yet; the assessment settles it.' : 'The panel has not met the candidate.');
    if ($f['held']) $pick('release', 'The decision is taken but the family has not been told yet.');
    if ($f['cohort'] && $f['cohort']['full'] && !$isWait && $f['alternatives']) $pick('offer', 'Their first choice is full, but ' . count($f['alternatives']) . ' other class' . (count($f['alternatives']) === 1 ? ' has' : 'es have') . ' room.');
    if ($f['cohort'] && $f['cohort']['full'] && !$isWait) $pick('waitlist', 'The class this placement lands in is full.');
    if (!$isOffer && !$isWait) {
        $pick('approve', 'The interview is done; approving takes the candidate on.');
        $pick('offer', 'Everything the checklist needs is in place.');
    }
    // The waiting list's release path: a seat is free and this one is first in the queue.
    if ($isWait && $f['cohort'] && !$f['cohort']['full'] && mam_adm_waitlist_position($h, $f) === 1)
        $pick('offer', 'A seat is free in ' . ($f['cohort']['title'] ?: 'the class') . ' and they are first on the waiting list.');
    if ($rec !== null) {
        $acts[$rec]['recommended'] = true;
        $acts[$rec]['why'] = $why;
        $out['primary'] = $rec;
    } elseif ($stage === 'offer_accepted' && $dep['required'] && !$dep['paid']) {
        $out['why_none'] = 'Waiting for the acceptance deposit (' . mam_adm_usd((int) $dep['cents']) . ')' . (!empty($dep['due']) ? ' by ' . mam_adm_date_words((string) $dep['due']) : '')
            . '. When it is paid the learner is enrolled and the place-confirmed letter goes; unpaid by then, the place is released.';
    } elseif ($isOffer && empty($d['accepted_at']) && !$held) {
        $out['why_none'] = 'Waiting for the family to answer' . (!empty($d['expires_at']) ? ' by ' . mam_adm_date_words((string) $d['expires_at']) : '') . '. Nothing is needed from the office until then.';
    } else {
        $blocked = array_filter($acts, static fn($a) => !$a['enabled']);
        $out['why_none'] = $blocked ? 'Clear the blockers below first.' : 'Nothing is recommended; choose a move below.';
    }
    // The recommended move first, then the allowed ones, then the refused.
    uasort($acts, static fn($a, $b) => [$b['recommended'], $b['enabled']] <=> [$a['recommended'], $a['enabled']]);
    $out['actions'] = array_values($acts);
    return $out;
}

/** Where this application would sit on the waiting list (same kind and first-choice course). */
function mam_adm_waitlist_position(array $h, ?array $f = null): int {
    $f = $f ?? mam_adm_facts($h);
    $args = [(string) $h['kind'], (int) $h['id']];
    $sql = "SELECT COUNT(*) AS n FROM admission_applications a JOIN admission_decisions d ON d.admission_id = a.id AND d.superseded_at IS NULL AND d.outcome = 'waitlist'
             WHERE a.kind = ? AND a.stage = 'decision_made' AND a.id <> ?";
    if ($f['course_id']) {
        $sql .= ' AND EXISTS (SELECT 1 FROM application_choices c WHERE c.admission_id = a.id AND c.choice_rank = 1 AND c.course_id = ?)';
        $args[] = (int) $f['course_id'];
    }
    $d = $f['decision'];
    if ($d && $d['outcome'] === 'waitlist') { $sql .= ' AND d.decided_at < ?'; $args[] = (string) $d['decided_at']; }
    return (int) (mam_db_row($sql, $args)['n'] ?? 0) + 1;
}

/* ── What the composers show ─────────────────────────────────────────────── */

/**
 * The offer form's preview: placement choices prefilled from the decision,
 * the application's first choice, or the assessment; the class and its seats;
 * the fee with the aid applied; the default expiry; the family's letter.
 * $draft carries what the form has (course_id, level_id, programme_id, aid_*)
 * so a re-render previews exactly that.
 */
function mam_adm_offer_preview(int $id, array $draft = []): array {
    $h = mam_adm_get($id);
    if (!$h) throw new RuntimeException('not_found');
    $f = mam_adm_facts($h);
    $course = (int) ($draft['course_id'] ?? 0) ?: $f['course_id'];
    $level = (int) ($draft['level_id'] ?? 0) ?: $f['level_id'];
    $prog = (int) ($draft['programme_id'] ?? 0) ?: $f['programme_id'];
    $dd = ['outcome' => 'offer', 'course_id' => $course, 'level_id' => $level, 'programme_id' => $prog,
           'aid_kind' => $draft['aid_kind'] ?? null, 'aid_pct' => $draft['aid_pct'] ?? null, 'aid_amount' => $draft['aid_amount'] ?? null,
           'expires_at' => $draft['expires_at'] ?? (mam_adm_kind_takes_response((string) $h['kind']) ? mam_adm_offer_expiry_default(null, $h) : null)];
    return [
        'course_id' => $course, 'level_id' => $level, 'programme_id' => $prog,
        'source' => !empty($f['decision']['course_id']) ? 'the earlier decision' : ($f['course_id'] ? 'the application' : ''),
        'cohort' => $course && in_array((string) $h['kind'], ['student', 'summer'], true) ? mam_adm_target_cohort($h, $course, $level, $prog) : null,
        'quote' => mam_adm_fee_quote($h, $dd),
        'expires_at' => $dd['expires_at'],
        'takes_response' => mam_adm_kind_takes_response((string) $h['kind']),
        'alternatives' => $f['alternatives'],
        'letter' => mam_adm_letter_preview($h, 'offer', $dd),
    ];
}

/**
 * The tuition the placement would be billed and what aid takes off it. An
 * ESTIMATE in words: the invoice applies aid in mam_fee_recalc()'s order
 * (a sibling discount comes off the post-aid balance), so the composer says so.
 */
function mam_adm_fee_quote(array $h, array $d): array {
    $t = function_exists('mam_adm_tuition_figure') ? mam_adm_tuition_figure($h, $d) : ['amount' => 0.0, 'label' => ''];
    $gross = (int) round($t['amount'] * 100);
    $out = ['gross_cents' => $gross, 'aid_cents' => 0, 'net_cents' => $gross, 'label' => $t['label'], 'aid' => '', 'words' => ''];
    if ($gross <= 0) { $out['words'] = 'No tuition figure for this placement: finance invoices it.'; return $out; }
    if (!empty($d['aid_kind'])) {
        $pct = $d['aid_pct'] !== null && $d['aid_pct'] !== '' ? (float) $d['aid_pct'] : null;
        $amt = trim((string) ($d['aid_amount'] ?? '')) !== '' ? (int) round((float) str_replace(',', '', (string) $d['aid_amount']) * 100) : 0;
        $aid = $pct !== null ? (int) round($gross * max(0.0, min(100.0, $pct)) / 100) : $amt;
        $out['aid_cents'] = min($gross, max(0, $aid));
        $out['net_cents'] = $gross - $out['aid_cents'];
        $out['aid'] = mam_adm_aid_label($d + ['aid_pct' => $pct]);
    }
    $usd = static fn(int $c) => '$' . number_format($c / 100, 2);
    $out['words'] = $usd($out['net_cents']) . ($out['aid_cents'] > 0 ? ' after ' . strtolower($out['aid']) . ' (' . $usd($gross) . ' before aid)' : '')
        . '. An estimate until the invoice is issued at enrolment.';
    return $out;
}

/** The fee line a family reads on /status for its offer, or ''. */
function mam_adm_offer_fee_words(array $h, ?array $d): string {
    if (!$d || $d['outcome'] !== 'offer' || !in_array((string) $h['kind'], ['student', 'summer'], true)) return '';
    try {
        $q = mam_adm_fee_quote($h, $d);
        return $q['net_cents'] > 0 ? '$' . number_format($q['net_cents'] / 100, 2) . ($q['aid_cents'] > 0 ? ' after ' . strtolower($q['aid']) : '') . ' (an estimate until the invoice is issued)' : '';
    } catch (Throwable $e) { return ''; }
}

/** The offer's terms as a letter states them, for an old row (decisions.php's year-round letter). */
function mam_adm_offer_terms(string $table, int $sourceId): ?array {
    try {
        $h = mam_adm_for_source($table, $sourceId);
        $d = $h ? mam_adm_decision((int) $h['id']) : null;
        if (!$d || $d['outcome'] !== 'offer') return null;
        return ['placement' => mam_adm_placement_words((int) $d['course_id'] ?: null, (int) $d['level_id'] ?: null, (int) $d['programme_id'] ?: null),
                'aid' => mam_adm_aid_label($d), 'expires' => mam_adm_date_words($d['expires_at'] ?? null), 'link' => mam_adm_offer_link($h),
                'alternative' => (string) ($d['reason_code'] ?? '') === 'alternative'];
    } catch (Throwable $e) { return null; }
}

/**
 * The family's letter as plain lines, built by the SAME function that sends it
 * (the old year-round and summer letters for those kinds, the model's for the
 * rest) — so the preview cannot drift from what is sent. Reads only.
 */
function mam_adm_letter_preview(array $h, string $outcome, array $d): array {
    $kind = (string) $h['kind'];
    $c = mam_adm_contact($h);
    if (empty($c['email'])) $c['email'] = 'family@example.invalid';
    $reason = (string) ($d['reason'] ?? $d['reason_for_family'] ?? '');
    try {
        if ($kind === 'student') {
            $app = mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) $h['source_id']]) ?: [];
            $m = mam_admissions_decision_message(['id' => 0] + $app, ['offer' => 'accepted', 'waitlist' => 'waitlisted', 'decline' => 'cancelled'][$outcome], $reason, $c);
        } elseif ($kind === 'summer') {
            $s = mam_db_row('SELECT * FROM summer_applications WHERE id = ?', [(int) $h['source_id']]) ?: [];
            $m = mam_summer_decision_message($s, ['offer' => 'confirmed', 'waitlist' => 'waitlisted', 'decline' => 'rejected'][$outcome], $reason, $c);
        } else {
            $m = mam_adm_notice_message($h, 'decision_' . $outcome, $c, ['outcome' => $outcome, 'reason_for_family' => $reason] + $d + ['aid_kind' => null, 'expires_at' => null]);
        }
    } catch (Throwable $e) {
        return ['subject' => '', 'lines' => ['The letter could not be previewed: ' . $e->getMessage()], 'to' => (string) $c['email']];
    }
    $html = preg_replace('~<(style|script)\b[^>]*>.*?</\1>~is', '', (string) $m['html']);
    // Stop at the "where it stands" block: the preview is the letter's own words.
    $cut = stripos((string) $html, 'Where it stands');
    if ($cut !== false) $html = substr((string) $html, 0, $cut);
    $text = html_entity_decode(strip_tags((string) preg_replace('~</(p|h[1-6]|tr|div|li)>|<br\s*/?>~i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = array_values(array_filter(array_map(static fn($l) => trim((string) preg_replace('/\s+/u', ' ', $l)), explode("\n", $text)), static fn($l) => $l !== '' && $l !== 'MAM ACADEMY'));
    // The layout's preheader repeats the subject; drop a leading copy.
    if ($lines && $lines[0] === strip_tags((string) $m['subject'])) array_shift($lines);
    return ['subject' => strip_tags((string) $m['subject']), 'lines' => array_slice($lines, 0, 14), 'to' => (string) $c['email']];
}

/* ── Doing a move ────────────────────────────────────────────────────────── */

/**
 * Take one move from the card. Re-asks mam_adm_next_actions() first, so a move
 * the server refuses is refused here too, whatever the form posted.
 *
 * $in: course / level / programme (codes), aid_kind / aid_pct / aid_amount /
 *      aid_note, expires_at, reason (the family's sentence), reason_code,
 *      note, keep (the application a duplicate is kept in favour of),
 *      identity_confirmed, confirm_enrol, invoice (bool — the admin may issue),
 *      cohort_id (an alternative class with room, when the first choice is
 *      full), send (now | hold | quiet: release later, or file with no letter),
 *      message (what an "ask" says).
 * Returns ['ok', 'message', 'emailed']. Throws RuntimeException with a code
 * mam_adm_act_refusal() turns into a sentence: not_found, not_allowed,
 * blocked:<text>, plus the model's own (reason_required, aid_needs_amount …).
 */
function mam_adm_act(int $id, string $act, array $in = [], ?int $by = null): array {
    $h = mam_adm_get($id);
    if (!$h) throw new RuntimeException('not_found');
    $kind = (string) $h['kind'];
    // Two fixes that are not stage moves.
    if ($act === 'identity') return mam_adm_identity_release($h, $by);
    if ($act === 'waiver') {
        if ($kind !== 'student') throw new RuntimeException('not_allowed');
        mam_enrol_record_waiver((int) $h['source_id'], $by, (string) ($in['reason'] ?? ''));
        return ['ok' => true, 'message' => 'Waiver recorded on the application, with your reason.', 'emailed' => false];
    }
    $na = mam_adm_next_actions($id, $by);
    $a = null;
    foreach ($na['actions'] as $x) if ($x['key'] === $act) $a = $x;
    if (!$a) throw new RuntimeException('not_allowed');
    if (!$a['enabled']) throw new RuntimeException('blocked:' . $a['blockers'][0]['text']);
    $sent = static fn(?array $n) => (bool) ($n['sent'] ?? false);
    switch ($act) {
        case 'review':
            mam_adm_transition($id, 'under_review', ['actor' => $by, 'reason' => trim((string) ($in['note'] ?? '')) ?: null]);
            return ['ok' => true, 'message' => 'The review has started.', 'emailed' => false];
        case 'assess':
            $r = mam_adm_transition($id, 'assessment', ['actor' => $by, 'reason' => trim((string) ($in['note'] ?? '')) ?: null]);
            return ['ok' => true, 'message' => ($kind === 'student' ? 'Assessment booked.' : 'Interview invited.') . ($sent($r['notice']) ? ' The family has been emailed.' : ' The letter is queued and retried.'), 'emailed' => $sent($r['notice'])];
        case 'release':
            return mam_adm_release($id, $by);
        case 'ask':
            return mam_adm_ask($id, (string) ($in['message'] ?? ''), $by);
        case 'offer':
        case 'waitlist':
        case 'decline':
            $send = (string) ($in['send'] ?? 'now');
            $d = ['outcome' => $act, 'reason' => (string) ($in['reason'] ?? ''), 'reason_code' => (string) ($in['reason_code'] ?? ''),
                  // Every decision tells the family unless the office files it quietly
                  // (told another way) or holds it to release later (NGG / Slate).
                  'notify' => $send !== 'quiet', 'hold' => $send === 'hold' && $act !== 'decline'];
            if ($act !== 'decline') $d['reason_code'] = '';
            if ($act === 'decline') {
                $codes = mam_adm_decline_codes($kind);
                if (!isset($codes[$d['reason_code']])) throw new RuntimeException('reason_code_required');
            }
            if ($act === 'offer') {
                $d += ['course' => trim((string) ($in['course'] ?? '')) ?: null, 'level' => trim((string) ($in['level'] ?? '')) ?: null,
                       'programme' => trim((string) ($in['programme'] ?? '')) ?: null,
                       'aid_kind' => trim((string) ($in['aid_kind'] ?? '')), 'aid_pct' => trim((string) ($in['aid_pct'] ?? '')),
                       'aid_amount' => trim((string) ($in['aid_amount'] ?? '')), 'aid_note' => (string) ($in['aid_note'] ?? '')];
                if (mam_adm_kind_takes_response($kind)) {
                    $exp = mam_id_date((string) ($in['expires_at'] ?? '')) ?? mam_adm_offer_expiry_default(null, $h);
                    if ($exp <= mam_session_today()) throw new RuntimeException('expiry_past');
                    $d['expires_at'] = $exp;
                }
                // An alternative class with room: its course, level and programme ARE the placement.
                $alt = (int) ($in['cohort_id'] ?? 0);
                if ($alt > 0 && $kind === 'student') {
                    $f0 = mam_adm_facts($h);
                    if (!in_array($alt, array_column($f0['alternatives'], 'id'), true)) throw new RuntimeException('blocked:That class has no room any more');
                    $co = mam_db_row('SELECT course_id, level_id, program_id FROM cohorts WHERE id = ?', [$alt]);
                    $d['course'] = null; $d['level'] = null; $d['programme'] = null;
                    $d['course_id'] = (int) $co['course_id']; $d['level_id'] = $co['level_id'] !== null ? (int) $co['level_id'] : null;
                    $d['programme_id'] = $co['program_id'] !== null ? (int) $co['program_id'] : null; $d['cohort_id'] = $alt;
                    $d['reason_code'] = 'alternative';   // the family may answer "we would rather wait"
                    $r = mam_adm_decide($id, $d, $by);
                    return ['ok' => true, 'message' => 'Offer made in ' . mam_adm_placement_words($d['course_id'], $d['level_id'], $d['programme_id']) . '.'
                        . ($d['hold'] ? ' Held: release it when ready.' : ($r['emailed'] ? ' The family has been emailed.' : ($d['notify'] ? ' The letter is queued and retried.' : ' Filed quietly: no letter.'))), 'emailed' => (bool) $r['emailed']];
                }
                if (in_array($kind, ['student', 'summer'], true)) {
                    $cid = mam_adm_code_id('courses', $d['course']) ?? (mam_adm_facts($h)['course_id'] ?? null);
                    if (!$cid) throw new RuntimeException('course_required');
                    $co = mam_adm_target_cohort($h, (int) $cid, mam_adm_code_id('levels', $d['level']), mam_adm_code_id('programs', $d['programme']));
                    if ($co['full']) throw new RuntimeException('blocked:Cohort full — waitlist instead');
                    if ($co['id']) $d['cohort_id'] = $co['id'];
                    if ($d['course'] === null) $d['course_id'] = $cid;
                }
            }
            $r = mam_adm_decide($id, $d, $by);
            $label = ['offer' => 'Offer made.', 'waitlist' => 'On the waiting list.', 'decline' => 'Closed: not this time.'][$act];
            $told = $d['hold'] ? ' Held: the family is not told until you release it.'
                : (!$d['notify'] ? ' Filed quietly: no letter was sent.'
                : ($r['emailed'] ? ' The family has been emailed.'
                : (($r['notice']['skipped'] ?? '') === 'sent_within_24h' ? ' The same letter went in the last 24 hours, so it was not sent again.'
                : ' The letter did not send — it is queued and retried; check Mail on System health.')));
            return ['ok' => true, 'message' => !$r['changed'] ? 'No change: that decision is already in force.' : $label . $told, 'emailed' => (bool) $r['emailed']];
        case 'accept':
            $acc = mam_adm_record_response($id, 'accepted', 'office', (string) ($in['note'] ?? ''), $by);
            $dep = $acc['deposit'] ?? null;
            return ['ok' => true, 'emailed' => (bool) ($acc['notice']['sent'] ?? false), 'message' => 'Recorded: the family accepted the offer.'
                . (!empty($acc['enrolled']) ? ' They are enrolled.' : (!empty($dep['required']) ? ' ' . $dep['words'] . ' The family has been told how to pay.' : ''))];
        case 'duplicate':
            $keep = (int) ($in['keep'] ?? 0);
            if (!in_array($keep, array_map(static fn($x) => (int) $x['id'], mam_adm_possible_duplicates($h)), true)) throw new RuntimeException('keep_required');
            $r = mam_adm_close_duplicate($id, $keep, $by, (string) ($in['note'] ?? ''));
            return ['ok' => true, 'message' => 'Closed as a duplicate. The other application carries on' . ($sent($r['notice']) ? ' and the family was told.' : '.'), 'emailed' => $sent($r['notice'])];
        case 'withdraw':
            $note = trim((string) ($in['note'] ?? ''));
            if ($note === '') throw new RuntimeException('note_required');
            $dw = mam_adm_decision($id);
            mam_adm_transition($id, 'closed', ['closed_reason' => 'withdrawn', 'actor' => $by, 'reason' => $note, 'notify' => false]);
            // After a yes, the decision says so: "withdrew after accepting" is its own outcome.
            if ($dw && $dw['outcome'] === 'offer' && !empty($dw['accepted_at'])) {
                mam_db_update('admission_decisions', ['response' => 'withdrew', 'responded_at' => date('Y-m-d H:i:s'), 'response_via' => 'office',
                    'response_note' => $note], ['id' => (int) $dw['id']]);
            }
            return ['ok' => true, 'message' => 'Closed as withdrawn. No letter was sent.', 'emailed' => false];
        case 'approve':
            // The faculty screen's ONE implementation: an offer decision, then the conversion.
            $r = mam_faculty_set_status((int) $h['source_id'], 'approved', $by, (string) ($in['note'] ?? ''));
            return ['ok' => (bool) $r['ok'], 'message' => (string) $r['message'], 'emailed' => (bool) $r['emailed']];
        case 'enrol':
            if ($kind === 'student' && empty($in['confirm_enrol'])) throw new RuntimeException('confirm_required');
            // A second press finds nothing to do: the card has no Enrol once enrolled,
            // and the conversion itself returns the same learner (mam_enrol_complete).
            $c = mam_admission_convert($id, ['overrides' => !empty($in['identity_confirmed']) ? ['identity_confirmed' => true] : [],
                'actor' => $by, 'via' => 'console', 'invoice' => ($in['invoice'] ?? true) !== false]);
            $steps = implode(' · ', array_map(static fn($st) => ($st['ok'] ? '' : 'Not done: ') . $st['detail'], $c['steps']));
            if (!$c['ok']) return ['ok' => false, 'message' => trim(($c['error'] ?? 'Not enrolled.') . ' ' . $steps), 'emailed' => false];
            return ['ok' => true, 'message' => 'Enrolled. ' . $steps . ($c['emailed'] ? ' The family has been emailed.' : ''), 'emailed' => (bool) $c['emailed']];
    }
    throw new RuntimeException('not_allowed');
}

/**
 * Release a held decision: shown on /status from now, the family's letter
 * sent. An offer whose date has come too close is re-dated to the default from
 * today, so the family always gets the days they were promised. Audited.
 */
function mam_adm_release(int $id, ?int $by, array $o = []): array {
    $d = mam_adm_decision($id);
    if (!$d || empty($d['held_at']) || !empty($d['released_at'])) throw new RuntimeException('not_held');
    // Two-person release (admission-policy.php): never the person who decided.
    if (($why = mam_adm_release_check($d, $by)) !== null) throw new RuntimeException($why);
    $h = mam_adm_get($id);
    $upd = ['released_at' => date('Y-m-d H:i:s'), 'released_by' => mam_adm_actor($by)];
    $floor = mam_adm_offer_expiry_default(null, $h);
    if ($d['outcome'] === 'offer' && !empty($d['expires_at']) && (string) $d['expires_at'] < $floor) $upd['expires_at'] = $floor;
    $st = mam_db()->prepare('UPDATE admission_decisions SET released_at = ?, released_by = ?' . (isset($upd['expires_at']) ? ', expires_at = ?' : '') . ' WHERE id = ? AND released_at IS NULL');
    $st->execute(array_values(array_merge($upd, ['id' => (int) $d['id']])));
    if ($st->rowCount() !== 1) throw new RuntimeException('not_held');   // released by someone else a moment ago
    mam_audit('admission_decision_released', 'admission', $id, ['decision' => (int) $d['id'], 'by' => $by, 'batch' => $o['batch'] ?? null]);
    $n = mam_adm_notify($id, 'decision_' . $d['outcome']);
    return ['ok' => true, 'message' => 'Released.' . (!empty($n['sent']) ? ' The family has been emailed.' : ' The letter is queued and retried.'), 'emailed' => (bool) ($n['sent'] ?? false)];
}

/**
 * Ask the family for something (a photo, a date of birth, a time) without
 * deciding anything (NGG's "ask the applicant"). Emails them, keeps the
 * question on the application, and moves a new application to under review.
 * Refuses when there is no address — call them; says so when the mail did not go.
 */
function mam_adm_ask(int $id, string $message, ?int $by): array {
    $h = mam_adm_refresh($id);
    if (!$h) throw new RuntimeException('not_found');
    $message = trim($message);
    if (mb_strlen($message) < 5) throw new RuntimeException('message_required');
    $c = mam_adm_contact($h);
    if (empty($c['email'])) throw new RuntimeException('no_email');
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $subject = 'A question about your application (' . $h['reference'] . ')';
    $body = "<h2 style='font-family:Georgia,serif;margin:0 0 14px;font-size:22px;color:#1A120B'>Dear " . $e($c['greet'] ?? 'there') . ',</h2>'
        . "<p style='margin:0 0 12px;font-size:15px;line-height:1.7;color:#4A3624;white-space:pre-wrap'>" . $e($message) . '</p>'
        . "<p style='margin:0 0 12px;font-size:15px;line-height:1.7;color:#4A3624'>Reply to this email with what we asked for. Nothing has been decided yet.</p>"
        . mam_adm_email_status_block($h);
    $html = mam_email_layout(['header' => 'MAM ACADEMY', 'preheader' => $subject,
        'reason' => 'You received this because of your ' . mam_adm_kind_phrase((string) $h['kind']) . ' ' . $h['reference'] . '.', 'body' => $body]);
    $sent = mam_send((string) $c['email'], $subject, $html, 'admission_ask', true);
    if ((string) $h['stage'] === 'submitted') mam_adm_transition($id, 'under_review', ['actor' => $by, 'reason' => 'Asked the family for something', 'notify' => false]);
    mam_db_insert('admission_events', ['admission_id' => $id, 'from_stage' => $h['stage'], 'to_stage' => (string) mam_adm_get($id)['stage'],
        'what' => $sent ? 'asked' : 'asked_not_sent', 'reason' => mb_substr($message, 0, 2000), 'actor_id' => $by]);
    mam_audit('admission_ask', 'admission', $id, ['sent' => $sent, 'by' => $by]);
    return ['ok' => $sent, 'emailed' => $sent, 'message' => $sent ? 'Asked. The question is on the application and was emailed to ' . $c['email'] . '.'
        : 'The question is on the application, but the email did not go — call them, or check Mail on System health.'];
}

/** The sentence for a refused move. */
function mam_adm_act_refusal(string $code): string {
    if (strncmp($code, 'blocked:', 8) === 0) return 'Not done: ' . substr($code, 8) . '.';
    return [
        'not_allowed' => 'That move is not open from this stage. The card lists the moves that are.',
        'reason_code_required' => 'Choose why, then check the sentence the family will read.',
        'reason_required' => 'Write the sentence the family will read. It is emailed in those words.',
        'keep_required' => 'Choose the application that carries on.',
        'note_required' => 'Say why, for the record.',
        'course_required' => 'Choose the course the offer is for.',
        'expiry_past' => 'The offer has to be held until a date after today.',
        'confirm_required' => 'Tick the confirmation first: it says you have checked the payment and the class.',
        'no_hold' => 'There is no hold on this application.',
        'not_held' => 'That decision has already been released.',
        'message_required' => 'Write what you are asking for.',
        'no_email' => 'There is no address to write to. Call them instead.',
        'release_needs_person' => 'A second admissions person must release this decision, signed in under their own name.',
        'release_same_person' => 'You made this decision, so a second admissions person must release it.',
        'release_no_second' => 'You made this decision and nobody else holds admissions, so nobody can release it. Who else holds admissions is the owner’s decision; the decider never releases their own.',
        'schedule_none' => 'Select the decisions to schedule first.',
        'schedule_bad_time' => 'Give a date and a time for the release.',
        'schedule_past' => 'The release has to be scheduled for a time after now.',
        'schedule_too_far' => 'A release can be scheduled at most 90 days ahead.',
        'schedule_not_found' => 'That scheduled release no longer exists.',
        'schedule_not_cancellable' => 'That release has already run or been cancelled.',
    ][$code] ?? (strncmp($code, 'schedule_refused:', 17) === 0 ? 'Not scheduled: ' . substr($code, 17) : mam_adm_refusal($code));
}

/** Release an identity hold once a person has checked it is the same person. Audited. */
function mam_adm_identity_release(array $h, ?int $by): array {
    $kind = (string) $h['kind'];
    if ($kind === 'student') {
        if (!mam_application_identity_held((int) $h['source_id'])) throw new RuntimeException('no_hold');
        mam_application_identity_release((int) $h['source_id'], $by);
    } elseif ($kind === 'summer') {
        $row = mam_db_row('SELECT identity_hold FROM summer_applications WHERE id = ?', [(int) $h['source_id']]);
        if ((string) ($row['identity_hold'] ?? '') === '') throw new RuntimeException('no_hold');
        mam_db_update('summer_applications', ['identity_hold' => null, 'updated_at' => date('Y-m-d H:i:s')], ['id' => (int) $h['source_id']]);
        mam_audit('summer_identity_confirmed', 'summer_application', (int) $h['source_id'], ['by' => $by]);
    } else {
        throw new RuntimeException('no_hold');
    }
    // The header keys the person once the hold is gone.
    mam_adm_capture((string) $h['source_table'], (int) $h['source_id']);
    mam_db_insert('admission_events', ['admission_id' => (int) $h['id'], 'from_stage' => $h['stage'], 'to_stage' => $h['stage'],
        'what' => 'identity_confirmed', 'reason' => 'Checked: the same person who holds the email', 'actor_id' => $by]);
    return ['ok' => true, 'message' => 'Hold released: recorded that you checked it is the same person.', 'emailed' => false];
}

/* ── Bulk ────────────────────────────────────────────────────────────────── */

/**
 * The moves valid for EVERY selected application. Only when they are all at
 * one stage and one kind; only the bulk-safe moves (never a refusal, which
 * needs a reason per family). ['same' => bool, 'stage', 'kind', 'actions' =>
 * [key => label], 'why' => sentence when empty].
 */
function mam_adm_bulk_actions(array $ids, ?int $viewer = null): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $out = ['same' => false, 'stage' => null, 'kind' => null, 'actions' => [], 'ids' => $ids, 'why' => ''];
    if (!$ids) { $out['why'] = 'Select applications first.'; return $out; }
    $sets = []; $labels = [];
    foreach ($ids as $id) {
        $h = mam_adm_get($id);
        if (!$h) continue;
        if ($out['stage'] === null) { $out['stage'] = (string) $h['stage']; $out['kind'] = (string) $h['kind']; }
        if ((string) $h['stage'] !== $out['stage']) { $out['why'] = 'They are at different stages. Select applications at the same stage.'; return $out; }
        if ((string) $h['kind'] !== $out['kind']) { $out['why'] = 'They are different kinds. Select one kind at a time.'; return $out; }
        $ok = [];
        foreach (mam_adm_next_actions($id, $viewer)['actions'] as $a) if ($a['bulk'] && $a['enabled']) { $ok[] = $a['key']; $labels[$a['key']] = $a['label']; }
        $sets[] = $ok;
    }
    $out['same'] = true;
    $common = $sets ? array_values(array_intersect(...array_merge($sets, [MAM_ADM_BULK_ACTS]))) : [];
    foreach ($common as $k) $out['actions'][$k] = $labels[$k];
    if (!$common) $out['why'] = 'No move is open for all of them. Open each one to see why.';
    return $out;
}

/** Take one bulk-safe move on each application. Every one is re-checked; refusals are counted, never fatal. */
function mam_adm_bulk(array $ids, string $act, ?int $by): array {
    if (!in_array($act, MAM_ADM_BULK_ACTS, true)) throw new RuntimeException('not_allowed');
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 200);
    $done = 0; $skipped = [];
    foreach ($ids as $id) {
        try { mam_adm_act($id, $act, [], $by); $done++; }
        catch (Throwable $e) { $h = mam_adm_get($id); $skipped[] = ($h['reference'] ?? '#' . $id) . ': ' . mam_adm_act_refusal($e->getMessage()); }
    }
    mam_audit('admission_bulk', 'admission', null, ['act' => $act, 'done' => $done, 'skipped' => count($skipped), 'by' => $by]);
    return ['done' => $done, 'skipped' => $skipped];
}

/* ── The family answers ──────────────────────────────────────────────────── */

/** Whether the family may answer the offer now (an unanswered, unexpired offer of a kind that takes answers). */
function mam_adm_family_can_respond(array $h): bool {
    if ((string) $h['stage'] !== 'decision_made' || !mam_adm_kind_takes_response((string) $h['kind'])) return false;
    $d = mam_adm_decision((int) $h['id']);
    if (!$d || $d['outcome'] !== 'offer' || !empty($d['accepted_at']) || !empty($d['response'])) return false;
    if (!empty($d['held_at']) && empty($d['released_at'])) return false;
    return empty($d['expires_at']) || mam_session_today() <= (string) $d['expires_at'];
}

/**
 * The token that lets a family answer THIS offer. Bound to the decision, so a
 * new decision (a changed offer) invalidates the old token; handed out only by
 * mam_adm_status_lookup(), i.e. to someone who proved the reference AND an
 * email of the application, or to the linked guardian in the portal.
 */
function mam_adm_respond_token(array $h): string {
    $d = mam_adm_decision((int) $h['id']);
    return mam_b64url_encode(hash_hmac('sha256', 'adm-offer|' . (int) $h['id'] . '|' . (int) ($d['id'] ?? 0), mam_app_key(), true));
}

/**
 * The family accepts or declines. $via: status | portal. Refuses a stale or
 * forged token, an answered or lapsed offer. Accept → offer_accepted (the next
 * step is shown: pay the tuition or the invoice); decline → closed as
 * withdrawn, with the family's note, and a letter saying so.
 * Returns ['ok', 'status' => the refreshed status view].
 */
function mam_adm_family_respond(string $reference, string $token, string $response, string $note = '', string $via = 'status'): array {
    $h = mam_db_row('SELECT * FROM admission_applications WHERE UPPER(reference) = ?', [strtoupper(trim($reference))]);
    if (!$h) throw new RuntimeException('not_found');
    if (!hash_equals(mam_adm_respond_token($h), $token)) throw new RuntimeException('bad_token');
    if (!in_array($response, ['accepted', 'declined', 'wait'], true)) throw new RuntimeException('bad_response');
    if (!mam_adm_family_can_respond($h)) throw new RuntimeException('cannot_respond');
    // "We would rather wait for our first choice" is an answer only to an alternative offer.
    if ($response === 'wait' && (string) (mam_adm_decision((int) $h['id'])['reason_code'] ?? '') !== 'alternative') throw new RuntimeException('bad_response');
    mam_adm_record_response((int) $h['id'], $response, $via, $note, null);
    $view = mam_adm_status_view(mam_adm_get((int) $h['id']));
    // The token proved the family; their letters (and the new place-confirmed one) come back with the answer.
    if (function_exists('mam_letters_family')) $view['letters'] = mam_letters_family((int) $h['id']);
    return ['ok' => true, 'status' => $view];
}

/**
 * Record a family's answer, whoever relays it: stamp the decision, move the
 * stage through mam_adm_transition (accept → offer_accepted, no letter: the
 * page says what is next; decline → closed / withdrawn, with a letter), audit.
 */
function mam_adm_record_response(int $id, string $response, string $via, string $note, ?int $by): array {
    $h = mam_adm_refresh($id);
    $d = $h ? mam_adm_decision($id) : null;
    if (!$h || !$d || $d['outcome'] !== 'offer') throw new RuntimeException('no_offer');
    $note = mb_substr(trim($note), 0, 1000);
    $now = date('Y-m-d H:i:s');
    $db = mam_db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        // Claimed by compare-and-set: two taps, or two tabs, answer once (NGG).
        $st = $db->prepare('UPDATE admission_decisions SET response = ?, responded_at = ?, response_via = ?, response_note = ?, accepted_at = ?
                             WHERE id = ? AND response IS NULL' . ($response === 'accepted' && $via === 'office' ? '' : ' AND accepted_at IS NULL'));
        $st->execute([$response, $now, $via, $note !== '' ? $note : null, $response === 'accepted' ? ($d['accepted_at'] ?: $now) : null, (int) $d['id']]);
        if ($st->rowCount() !== 1) throw new RuntimeException('cannot_respond');
        if ($response === 'wait') {
            mam_adm_decide($id, ['outcome' => 'waitlist', 'reason' => 'You told us you would rather wait for your first choice.', 'notify' => false], $by);
        } elseif ($response === 'accepted') {
            if (mam_adm_can((string) $h['kind'], (string) $h['stage'], 'offer_accepted')) {
                mam_adm_transition($id, 'offer_accepted', ['actor' => $by, 'reason' => 'Offer accepted' . ($via === 'office' ? ' (recorded by the office)' : ' online'), 'notify' => false, 'what' => 'offer_accepted']);
            }
        } else {
            mam_adm_transition($id, 'closed', ['closed_reason' => 'withdrawn', 'actor' => $by, 'notify' => false, 'what' => 'offer_declined',
                'reason' => 'The family declined the offer' . ($note !== '' ? ': ' . $note : '.')]);
        }
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mam_audit('admission_offer_' . $response, 'admission', $id, ['via' => $via, 'decision' => (int) $d['id'], 'by' => $by]);
    if ($response === 'declined') mam_adm_notify($id, 'closed_withdrawn');
    if ($response === 'wait') mam_adm_notify($id, 'decision_waitlist');
    // The admission letters (admission-letters.php): the answer stamped on the
    // offer letter, and on a yes the place-confirmed letter sent. Never throws.
    if (function_exists('mam_letters_on_response')) mam_letters_on_response($id, $response);
    // The yes (admission-policy.php): the deposit frozen and the family told how
    // to pay — or, with no deposit, enrolled at once. Never throws.
    return $response === 'accepted' ? mam_adm_on_accepted($id, $by, $via) : [];
}

/**
 * The /offer page's throttle: ten answers per address per ten minutes, on the
 * same rate_limits table as the API's. A page, so it answers with a sentence,
 * not the API's JSON 429. True = go ahead.
 */
function mam_adm_answer_allowed(string $ip, int $limit = 10, int $window = 600): bool {
    $b = 'adm_offer_page:' . sha1($ip);
    $now = time();
    try {
        $row = mam_db_row('SELECT count, reset_at FROM rate_limits WHERE bucket = ?', [$b]);
        if (!$row || (int) $row['reset_at'] <= $now) {
            mam_db_upsert('rate_limits', ['bucket' => $b, 'count' => 1, 'reset_at' => $now + $window], ['bucket'], ['count' => 1, 'reset_at' => $now + $window]);
            return true;
        }
        if ((int) $row['count'] >= $limit) return false;
        mam_db()->prepare('UPDATE rate_limits SET count = count + 1 WHERE bucket = ?')->execute([$b]);
        return true;
    } catch (Throwable $e) { return true; }
}

/** The /offer page's read: the application and its offer for a reference + token, or a reason it cannot be shown. */
function mam_adm_offer_page(string $reference, string $token): array {
    $h = mam_db_row('SELECT * FROM admission_applications WHERE UPPER(reference) = ?', [strtoupper(trim($reference))]);
    if (!$h || $token === '' || !hash_equals(mam_adm_respond_token($h), $token)) return ['ok' => false, 'why' => 'bad_token'];
    $v = mam_adm_status_view($h);
    if (!isset($v['offer'])) return ['ok' => false, 'why' => 'cannot_respond', 'view' => $v];
    if (mam_adm_family_can_respond($h)) $v['offer']['respond'] = mam_adm_respond_block($h);
    return ['ok' => true, 'view' => $v];
}

/** The sentence a family reads when an answer was refused. */
function mam_adm_respond_refusal(string $code): string {
    return [
        'not_found' => 'We could not find that application.',
        'bad_token' => 'This offer has changed since the page was opened. Look it up again to see the current offer.',
        'bad_response' => 'Choose accept or decline.',
        'not_released' => 'This decision has not been released yet.',
        'cannot_respond' => 'This offer can no longer be answered here — it was already answered, or its date has passed. Contact us and we will help.',
        'no_offer' => 'There is no offer to answer.',
    ][$code] ?? 'Your answer was not saved. Please try again, or contact us.';
}

/* ── The nightly expiry ──────────────────────────────────────────────────── */

/**
 * Offers nobody answered by their date close as expired, with a letter. Only
 * a date a person wrote into the offer is acted on; an offer with no date
 * never lapses. Kinds that take no answer (summer) are not swept. Idempotent.
 */
function mam_adm_offer_expiry_sweep(?string $today = null): int {
    $today = $today ?? mam_session_today();
    $n = 0;
    $rows = mam_db_all("SELECT a.id FROM admission_applications a JOIN admission_decisions d ON d.admission_id = a.id AND d.superseded_at IS NULL
                         WHERE a.stage = 'decision_made' AND d.outcome = 'offer' AND d.accepted_at IS NULL AND d.response IS NULL
                           AND d.expires_at IS NOT NULL AND d.expires_at < ? AND (d.held_at IS NULL OR d.released_at IS NOT NULL)
                         ORDER BY a.id LIMIT 200", [$today]);
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        try {
            $h = mam_adm_get($id);
            if (!$h || !mam_adm_kind_takes_response((string) $h['kind'])) continue;
            $d = mam_adm_decision($id);
            mam_db_update('admission_decisions', ['response' => 'expired', 'responded_at' => date('Y-m-d H:i:s'), 'response_via' => 'job'], ['id' => (int) $d['id']]);
            mam_adm_transition($id, 'closed', ['closed_reason' => 'expired', 'what' => 'offer_expired',
                'reason' => 'The offer lapsed: not answered by ' . mam_adm_date_words((string) $d['expires_at'])]);
            $n++;
        } catch (Throwable $e) {
            mam_log('warn', 'admission_offer_expiry_failed', ['id' => $id, 'err' => $e->getMessage()]);
        }
    }
    return $n;
}

/* ── The guardian portal ─────────────────────────────────────────────────── */

/**
 * Open offers a signed-in guardian may answer: applications they submitted
 * (submitted_by_person_id) or for a learner they hold an active guardianship
 * of. Keyed on the PERSON, never on an email.
 */
function mam_adm_guardian_offers(int $userId): array {
    $pid = function_exists('mam_id_person_for_user') ? (int) (mam_id_person_for_user($userId) ?? 0) : 0;
    if ($pid <= 0) return [];
    $rows = mam_db_all("SELECT a.* FROM admission_applications a
                         WHERE a.stage IN ('decision_made','offer_accepted') AND (a.submitted_by_person_id = ? OR a.applicant_person_id IN
                               (SELECT learner_person_id FROM guardianships WHERE guardian_person_id = ? AND status = 'active'))
                         ORDER BY a.id DESC LIMIT 20", [$pid, $pid]);
    $out = [];
    foreach ($rows as $h) {
        $v = mam_adm_status_view($h);
        if (!isset($v['offer'])) continue;
        if (mam_adm_family_can_respond($h)) $v['offer']['respond'] = mam_adm_respond_block($h);
        $out[] = $v;
    }
    return $out;
}

/** True when this guardian may answer this application's offer. */
function mam_adm_guardian_may_answer(int $userId, string $reference): bool {
    foreach (mam_adm_guardian_offers($userId) as $v) if (strcasecmp((string) $v['reference'], $reference) === 0) return true;
    return false;
}

/* ── Advisory AI ─────────────────────────────────────────────────────────── */

/**
 * A placement suggestion for a year-round application, from the AI gateway
 * when ai_provider is configured; null when it is off (the default). It reads
 * the application and writes NOTHING to it: no decision, no stage, no choice.
 * The card labels it as a suggestion and a person decides.
 */
function mam_adm_ai_suggestion(array $h, ?int $by = null): ?array {
    if ((string) $h['kind'] !== 'student' || !function_exists('mam_ai_enabled') || !mam_ai_enabled('placement')) return null;
    $r = mam_ai_placement_recommendation((int) $h['source_id'], $by);
    if (!$r || !is_array($r['json'] ?? null)) return ['ok' => false, 'reasons' => '', 'pathway' => '', 'level' => '', 'confidence' => ''];
    $j = $r['json'];
    return ['ok' => true, 'pathway' => (string) ($j['recommended_pathway'] ?? ''), 'level' => (string) ($j['recommended_level'] ?? ''),
            'confidence' => (string) ($j['confidence'] ?? ''), 'reasons' => (string) ($j['rationale'] ?? '')];
}

/** Whether the AI suggestion can be asked for on this card (configured, and a kind it knows). */
function mam_adm_ai_available(array $h): bool {
    return (string) $h['kind'] === 'student' && function_exists('mam_ai_enabled') && mam_ai_enabled('placement');
}
