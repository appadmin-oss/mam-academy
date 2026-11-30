<?php
/**
 * Admissions decisions reach the family (admissions fixes 3 and 7, 2026-11-28).
 * ─────────────────────────────────────────────────────────────
 * An offer, a waiting-list place and a refusal used to change a status column
 * and stop: nothing was sent, and /status told families to "watch your email"
 * for messages that never came. A refusal could be saved with no reason at all,
 * although the console's own card said one was required.
 *
 * This file is the one place a decision is TAKEN — the transition through the
 * state machine, the reason a refusal must carry, and the email that tells the
 * family — for both intakes:
 *
 *   mam_admissions_decide()  year-round applications (applications)
 *   mam_summer_set_status()  summer applications (summer_applications) — the ONE
 *                            implementation the console form and the JSON route
 *                            both call, so the two can no longer disagree about
 *                            the state machine or about what "enrolled" does.
 *
 * Mail goes through mam_send(), so every message is in mail_log.
 *
 * Who is written to: a CHILD's correspondence (under 18, NDPA s.31) goes to the
 * guardian the application named, greeting the guardian; an adult's to the
 * applicant. A learner with no email of their own is never written to directly.
 */
declare(strict_types=1);

/** The decisions a person may take on a year-round application from the console.
 *  'paid' is a payment fact (recorded by settlement or a bank confirmation) and
 *  'enrolled' an outcome (Complete the enrolment), so neither is a decision. */
const MAM_ADMISSIONS_DECISIONS = ['submitted', 'in_review', 'accepted', 'waitlisted', 'cancelled'];

/** The statuses that tell the family something, and so send a message. */
const MAM_ADMISSIONS_DECISIONS_MAILED = ['accepted', 'waitlisted', 'cancelled'];

/** Absolute URL on the academy site. */
function mam_admissions_url(string $path): string {
    return rtrim((string) mam_env('APP_URL', 'https://academy.mamcentre.org'), '/') . $path;
}

/** A programme's name, as a family reads it. */
function mam_admissions_programme_label(?string $pathway): string {
    return [
        'standard' => 'the Standard programme', 'certified-musician' => 'the Certified Musician programme',
        'grand-musician' => 'the Grand Musician programme', 'crash' => 'the Crash Programme',
        'meta-order' => 'The MetaMusic Order',
    ][strtolower(trim((string) $pathway))] ?? 'MAM Academy';
}

/** First word of a name, or $fallback. */
function mam_admissions_first_word(?string $name, string $fallback = 'there'): string {
    $w = trim(explode(' ', trim((string) $name))[0] ?? '');
    return $w !== '' ? $w : $fallback;
}

/**
 * Who an application's correspondence goes to, and whom it greets.
 *
 * @return array{email:?string, greet:string, guardian:bool, learner:string}
 *   email is null when there is nobody to write to (a child with no address of
 *   their own and no guardian address — which validation no longer admits).
 */
function mam_application_contact(array $app): array {
    $cust = !empty($app['customer_id'])
        ? (mam_db_row('SELECT first_name, last_name, email, dob FROM customers WHERE id = ?', [(int) $app['customer_id']]) ?: [])
        : [];
    // A held application's customer row is the OTHER person who holds the
    // address; the learner is the one the application was made for.
    $hold = function_exists('mam_application_identity_held') ? mam_application_identity_held($app) : null;
    $learnerFirst = (string) ($hold['submitted']['first_name'] ?? $cust['first_name'] ?? '');
    $dob = (string) ($hold['submitted']['dob'] ?? $cust['dob'] ?? '');
    $age = $dob !== '' ? mam_age_from_dob($dob) : null;
    $minor = $age !== null ? $age < MAM_ADULT_AGE : ((string) ($app['program_track'] ?? '') === 'KTAMS');
    $own = strtolower(trim((string) ($cust['email'] ?? '')));
    $placeholder = mam_email_is_placeholder($own);
    $pe = strtolower(trim((string) ($app['parent_email'] ?? '')));
    $learner = mam_admissions_first_word($learnerFirst, 'your child');
    if (($minor || $placeholder) && $pe !== '' && filter_var($pe, FILTER_VALIDATE_EMAIL)) {
        return ['email' => $pe, 'greet' => mam_admissions_first_word((string) ($app['parent_name'] ?? '')),
                'guardian' => true, 'learner' => $learner,
                'child_email' => mam_admissions_child_address($own, $pe)];
    }
    return ['email' => ($own !== '' && !$placeholder) ? $own : null,
            'greet' => mam_admissions_first_word($learnerFirst), 'guardian' => false,
            'learner' => mam_admissions_first_word($learnerFirst, 'you')];
}

/**
 * The child's own address, when they have a REAL one that is not the
 * guardian's — the owner's decision (2026-11-28): a child with their own email
 * also receives a copy of the admissions mail the guardian is sent. Never a
 * `@no-email.invalid` placeholder, never an erasure tombstone, never the
 * guardian's own inbox (a family that applied from one address gets one copy).
 */
function mam_admissions_child_address(?string $own, ?string $guardian): ?string {
    $o = strtolower(trim((string) $own));
    if ($o === '' || !filter_var($o, FILTER_VALIDATE_EMAIL) || str_ends_with($o, '.invalid')) return null;
    if ($o === strtolower(trim((string) $guardian))) return null;
    return $o;
}

/** Send the child their copy of a guardian's admissions mail. False when there is no copy to send. */
function mam_admissions_child_copy(array $contact, string $subject, string $html, string $context): bool {
    $to = $contact['guardian'] ? ($contact['child_email'] ?? null) : null;
    if ($to === null) return false;
    $ok = mam_send($to, $subject, $html, $context . '_child_copy', true);
    mam_audit('admissions_child_copy', 'email', 0, ['context' => $context, 'sent' => $ok]);
    return $ok;
}

/**
 * The message for a decision on a year-round application. Returns
 * ['subject','html'] — pure, so it can be tested without a mailer.
 */
function mam_admissions_decision_message(array $app, string $status, ?string $reason, array $contact, string $letterHtml = ''): array {
    $h = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $ref = (string) ($app['reference'] ?? '');
    $prog = mam_admissions_programme_label($app['pathway'] ?? null);
    $g = $contact['guardian'];
    $who = $g ? $contact['learner'] : 'you';
    $whose = $g ? $contact['learner'] . '’s' : 'your';
    $statusUrl = mam_admissions_url('/status?ref=' . rawurlencode($ref));
    $p = static fn($t) => "<p style='margin:0 0 12px;font-size:15px;line-height:1.7;color:#4A3624'>$t</p>";
    $body = "<h2 style='font-family:Georgia,serif;margin:0 0 14px;font-size:22px;color:#1A120B'>Dear " . $h($contact['greet']) . ',</h2>';
    switch ($status) {
        case 'accepted':
            $subject = 'An offer from MAM Academy (' . $ref . ')';
            // The offer's terms (placement, aid, the date it is held until) come
            // from the current decision (admission-decide.php), so the letter
            // says what the family will see on /status.
            $terms = !empty($app['id']) && function_exists('mam_adm_offer_terms') ? mam_adm_offer_terms('applications', (int) $app['id']) : null;
            $body .= $p('We are delighted to offer ' . $h($who) . ' a place on ' . $h($prog) . '.')
                . ($terms && $terms['placement'] !== '' ? $p('The place: <strong>' . $h($terms['placement']) . '</strong>' . ($terms['aid'] !== '' ? ', with ' . $h(lcfirst($terms['aid'])) : '') . '.') : '')
                . $p('Please accept or decline the offer on the status page' . ($terms && $terms['expires'] !== '' ? ' by <strong>' . $h($terms['expires']) . '</strong>' : '')
                    . '. Once it is accepted, paying the tuition holds the place, and ' . ($g ? 'their' : 'your') . ' timetable and first lesson date follow.')
                . ($terms && $terms['alternative'] ? $p('The class you first chose is full, so this is a different class with room. If you would rather wait for your first choice, say so on the same page and we will keep you on its waiting list.') : '')
                // One tap: the link opens a page with the answer buttons; following it answers nothing.
                . mam_email_button($terms && $terms['link'] !== '' ? $terms['link'] : $statusUrl, 'Accept or decline the offer');
            break;
        case 'waitlisted':
            $subject = 'You are on the MAM Academy waiting list (' . $ref . ')';
            $body .= $p(ucfirst($h($who)) . ($g ? ' is' : ' are') . ' on our waiting list for ' . $h($prog) . '.')
                . $p('There is nothing you need to do. We will write the moment a place frees, and the place is offered in the order the waiting list was joined.');
            break;
        case 'cancelled':
        default:
            $subject = 'Your MAM Academy application (' . $ref . ')';
            $body .= $p('Thank you for applying. We are sorry: we cannot offer ' . $h($who) . ' a place on ' . $h($prog) . ' this intake.');
            if ($reason !== null && trim($reason) !== '') {
                $body .= "<p style='margin:0 0 6px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#9A6B1E;font-weight:700'>Why</p>"
                    . "<p style='margin:0 0 14px;padding:14px 16px;border-left:3px solid #B8721B;background:#FBF4E8;font-size:15px;line-height:1.7;color:#1A120B;white-space:pre-wrap'>" . $h(trim($reason)) . '</p>';
            }
            $body .= $p('You are welcome to apply again for a later intake. If you have a question about this decision, reply to this email.');
    }
    // Where it stands, in the same steps as /status (the admissions model); the
    // plain link and reference when there is no header to draw it from.
    $body .= $letterHtml;   // the admission letter, when this email carries one (admission-letters.php)
    $block = !empty($app['id']) && function_exists('mam_adm_email_status_block_for') ? mam_adm_email_status_block_for('applications', (int) $app['id']) : '';
    $body .= $block !== '' ? $block
        : $p("<a href='" . $h($statusUrl) . "' style='color:#B8721B;font-weight:600'>See " . $h($whose) . ' application status</a> — reference <strong>' . $h($ref) . '</strong>.');
    $html = mam_email_layout(['header' => 'MAM ACADEMY',
        'preheader' => strip_tags($subject),
        'reason' => 'You received this because ' . ($g ? 'you applied to MAM Academy for ' . $contact['learner'] : 'you applied to MAM Academy') . '.',
        'body' => $body]);
    return ['subject' => $subject, 'html' => $html];
}

/** Email the family about a decision. True when the mailer accepted it. */
function mam_admissions_decision_email(int $appId, string $status, ?string $reason = null, array $letter = []): bool {
    if (!in_array($status, MAM_ADMISSIONS_DECISIONS_MAILED, true)) return false;
    $app = mam_db_row('SELECT * FROM applications WHERE id = ?', [$appId]);
    if (!$app) return false;
    $c = mam_application_contact($app);
    if ($c['email'] === null) { mam_log('warn', 'decision_no_recipient', ['app' => $appId, 'status' => $status]); return false; }
    $m = mam_admissions_decision_message($app, $status, $reason, $c, (string) ($letter['html'] ?? ''));
    $sent = mam_send($c['email'], $m['subject'], $m['html'], 'application_decision_' . $status, true, !empty($letter['attachments']) ? ['attachments' => $letter['attachments']] : []);
    $mailId = function_exists('mam_mail_last_log_id') ? mam_mail_last_log_id() : 0;
    mam_admissions_child_copy($c, $m['subject'], $m['html'], 'application_decision_' . $status);
    $GLOBALS['MAM_MAIL_LAST_LOG_ID'] = $mailId;   // the family's email, not the child's copy, is the one a letter records
    return $sent;
}

/**
 * Take a decision on a year-round application — the console's vocabulary
 * (accepted / waitlisted / cancelled / in_review), kept so every caller and
 * form works unchanged. Since the admissions model (schema v115) it is a thin
 * wrapper: the old machine is checked first (the same refusals as before), and
 * the decision itself is mam_adm_decide() — which writes admission_decisions,
 * moves the stage through mam_adm_transition() (keeping applications.status and
 * application_events in step) and sends the family's letter from the outbox.
 *
 * Throws RuntimeException: not_a_decision ('paid'/'enrolled'), illegal_transition,
 * reason_required (a refusal with no reason), application_not_found.
 * Returns ['ok','changed','from','to','emailed'] in the OLD statuses.
 */
function mam_admissions_decide(int $appId, string $to, ?int $by = null, ?string $reason = null): array {
    $reason = trim((string) $reason);
    if (in_array($to, ['paid', 'enrolled'], true)) throw new RuntimeException('not_a_decision');
    if (!in_array($to, MAM_ADMISSIONS_DECISIONS, true)) throw new RuntimeException('illegal_transition');
    // A refusal needs its own reason, in words the family will read.
    if ($to === 'cancelled' && $reason === '') throw new RuntimeException('reason_required');
    $row = mam_db_row('SELECT status FROM applications WHERE id = ?', [$appId]);
    if (!$row) throw new RuntimeException('application_not_found');
    $from = (string) $row['status'];
    if ($from === $to) return ['ok' => true, 'changed' => false, 'from' => $from, 'to' => $to, 'emailed' => false];
    if (!mam_admissions_can_transition($from, $to)) throw new RuntimeException('illegal_transition');
    $admId = mam_adm_ensure('applications', $appId);
    $outcome = ['accepted' => 'offer', 'waitlisted' => 'waitlist', 'cancelled' => 'decline'][$to] ?? null;
    // "bulk update" is the console's note to itself, not a sentence for a family.
    $forFamily = strtolower($reason) === 'bulk update' ? '' : $reason;
    if ($outcome !== null) {
        $r = mam_adm_decide($admId, ['outcome' => $outcome, 'reason' => $forFamily], $by);
    } else {
        $r = mam_adm_transition($admId, $to === 'in_review' ? 'under_review' : 'submitted', ['actor' => $by, 'reason' => $reason !== '' ? $reason : null]);
        $r['emailed'] = false;
    }
    if (in_array($to, MAM_ADMISSIONS_DECISIONS_MAILED, true)) {
        mam_audit('application_decision_emailed', 'application', $appId, ['status' => $to, 'sent' => (bool) ($r['emailed'] ?? false)]);
    }
    return ['ok' => true, 'changed' => true, 'from' => $from, 'to' => $to, 'emailed' => (bool) ($r['emailed'] ?? false)];
}

/** The sentence the office reads when a decision was refused. */
function mam_admissions_decide_refusal(string $code): string {
    return [
        'not_a_decision'        => 'Paid and Enrolled are not decisions: a payment is recorded when the money arrives (Invoices & payments), and a student is enrolled with “Complete the enrolment” below, which places them in a class.',
        'illegal_transition'    => 'That status change isn’t allowed from the current stage.',
        'reason_required'       => 'A refusal needs a reason the family can read. Write it in “Reason the family can read”, then save.',
        'application_not_found' => 'Application not found.',
    ][$code] ?? 'The decision was not saved.';
}

/* ── Summer ──────────────────────────────────────────────────────────────── */

/** The summer statuses that send a message to the family. */
const MAM_SUMMER_STATUSES_MAILED = ['confirmed', 'waitlisted', 'rejected', 'enrolled'];

/** Who a summer application's correspondence goes to (a child's: the guardian). */
function mam_summer_contact(array $s): array {
    $age = (string) ($s['dob'] ?? '') !== '' ? mam_age_from_dob((string) $s['dob']) : null;
    if ($age === null && isset($s['age_at_submission'])) $age = (int) $s['age_at_submission'];
    $learner = mam_admissions_first_word((string) ($s['first_name'] ?? ''), 'your child');
    $ge = strtolower(trim((string) ($s['guardian_email'] ?? '')));
    if ($age !== null && $age < MAM_ADULT_AGE && $ge !== '' && filter_var($ge, FILTER_VALIDATE_EMAIL)) {
        return ['email' => $ge, 'greet' => mam_admissions_first_word((string) ($s['guardian_name'] ?? '')), 'guardian' => true, 'learner' => $learner,
                'child_email' => mam_admissions_child_address((string) ($s['email'] ?? ''), $ge)];
    }
    $own = strtolower(trim((string) ($s['email'] ?? '')));
    return ['email' => $own !== '' ? $own : null, 'greet' => $learner === 'your child' ? 'there' : $learner, 'guardian' => false, 'learner' => 'you'];
}

/** The message for a summer decision. Pure: returns ['subject','html']. */
function mam_summer_decision_message(array $s, string $status, ?string $reason, array $c, string $letterHtml = ''): array {
    $h = static fn($x) => htmlspecialchars((string) $x, ENT_QUOTES);
    $ref = (string) ($s['reference'] ?? '');
    $prog = (string) mam_setting('summer_prog_name', 'MAM Summer Music Camp');
    $g = $c['guardian'];
    $who = $g ? $c['learner'] : 'you';
    $p = static fn($t) => "<p style='margin:0 0 12px;font-size:15px;line-height:1.7;color:#4A3624'>$t</p>";
    $body = "<h2 style='font-family:Georgia,serif;margin:0 0 14px;font-size:22px;color:#1A120B'>Dear " . $h($c['greet']) . ',</h2>';
    switch ($status) {
        case 'confirmed':
            $subject = 'A place at the ' . $prog . ' (' . $ref . ')';
            $body .= $p('We are delighted to confirm a place for ' . $h($who) . ' at the ' . $h($prog) . '.')
                . $p('The office completes the enrolment before the programme starts, and that email carries the schedule and how to sign in.');
            break;
        case 'waitlisted':
            $subject = 'The ' . $prog . ' waiting list (' . $ref . ')';
            $body .= $p(ucfirst($h($who)) . ($g ? ' is' : ' are') . ' on the waiting list for the ' . $h($prog) . '. There is nothing you need to do: we will write as soon as a place opens.');
            break;
        case 'enrolled':
            $subject = 'Enrolled: the ' . $prog . ' (' . $ref . ')';
            $body .= $p(ucfirst($h($who)) . ($g ? ' is' : ' are') . ' enrolled at the ' . $h($prog) . '.')
                . $p('If an account was made, a separate email carries the link to set its password. Links are never sent with a password in them.');
            break;
        case 'rejected':
        default:
            $subject = 'Your ' . $prog . ' application (' . $ref . ')';
            $body .= $p('Thank you for applying. We are sorry: we cannot offer ' . $h($who) . ' a place at the ' . $h($prog) . ' this season.');
            if ($reason !== null && trim($reason) !== '') {
                $body .= "<p style='margin:0 0 6px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#9A6B1E;font-weight:700'>Why</p>"
                    . "<p style='margin:0 0 14px;padding:14px 16px;border-left:3px solid #B8721B;background:#FBF4E8;font-size:15px;line-height:1.7;color:#1A120B;white-space:pre-wrap'>" . $h(trim($reason)) . '</p>';
            }
            $body .= $p('If you have a question about this decision, reply to this email.');
    }
    $body .= $letterHtml;   // the admission letter, when this email carries one (admission-letters.php)
    $block = !empty($s['id']) && function_exists('mam_adm_email_status_block_for') ? mam_adm_email_status_block_for('summer_applications', (int) $s['id']) : '';
    $body .= $block !== '' ? $block
        : $p("<a href='" . $h(mam_admissions_url('/status?ref=' . rawurlencode($ref))) . "' style='color:#B8721B;font-weight:600'>See the application status</a> — reference <strong>" . $h($ref) . '</strong>.');
    return ['subject' => $subject, 'html' => mam_email_layout(['header' => 'MAM ACADEMY', 'preheader' => $subject,
        'reason' => 'You received this because of an application to the ' . $prog . '.', 'body' => $body])];
}

/** Email a summer family about a decision. True when the mailer accepted it. */
function mam_summer_decision_email(int $id, string $status, ?string $reason = null, array $letter = []): bool {
    if (!in_array($status, MAM_SUMMER_STATUSES_MAILED, true)) return false;
    $s = mam_db_row('SELECT * FROM summer_applications WHERE id = ?', [$id]);
    if (!$s) return false;
    $c = mam_summer_contact($s);
    if ($c['email'] === null) return false;
    $m = mam_summer_decision_message($s, $status, $reason, $c, (string) ($letter['html'] ?? ''));
    $sent = mam_send($c['email'], $m['subject'], $m['html'], 'summer_decision_' . $status, true, !empty($letter['attachments']) ? ['attachments' => $letter['attachments']] : []);
    $mailId = function_exists('mam_mail_last_log_id') ? mam_mail_last_log_id() : 0;
    mam_admissions_child_copy($c, $m['subject'], $m['html'], 'summer_decision_' . $status);
    $GLOBALS['MAM_MAIL_LAST_LOG_ID'] = $mailId;
    return $sent;
}

/**
 * Move a summer application to $to — the ONE implementation (the console form
 * `summer_set_status` and POST /api/admin/summer/status both call it).
 *
 *   • the old state machine (mam_summer_can_transition) is still enforced first;
 *     re-asserting the current status is a no-op;
 *   • a refusal ('rejected') needs a reason, which is stored and emailed;
 *   • confirmed / waitlisted / rejected are DECISIONS (mam_adm_decide), cancelled
 *     a stage move (closed: withdrawn) — both through the admissions model, which
 *     keeps summer_applications.status in step and sends the family's letter;
 *   • 'enrolled' is a CONVERSION (mam_admission_convert): the real enrolment,
 *     the invitations, the ID card and the letter. An application held for
 *     identity (the address belongs to someone else — a sibling's place) is NOT
 *     enrolled and keeps its status: the admin is told.
 *
 * $opts: identity_confirmed (bool) — the office checked it is the same person.
 * Throws RuntimeException: not_found, illegal_transition, reason_required.
 * Returns ['ok','changed','from','to','held','message','enrolment','emailed'].
 */
function mam_summer_set_status(int $id, string $to, ?int $by = null, ?string $reason = null, array $opts = []): array {
    $row = mam_db_row('SELECT id, reference, status FROM summer_applications WHERE id = ?', [$id]);
    if (!$row) throw new RuntimeException('not_found');
    $from = (string) $row['status'];
    $reason = trim((string) $reason);
    $out = ['ok' => true, 'changed' => false, 'from' => $from, 'to' => $to, 'held' => false,
            'message' => '', 'enrolment' => null, 'emailed' => false];
    if ($from === $to) { $out['message'] = 'No change.'; return $out; }
    if (!mam_summer_can_transition($from, $to)) throw new RuntimeException('illegal_transition');
    if ($to === 'rejected' && $reason === '') throw new RuntimeException('reason_required');
    $admId = mam_adm_ensure('summer_applications', $id);

    if ($to === 'enrolled') {
        $c = mam_admission_convert($admId, ['actor' => $by, 'via' => 'summer',
            'overrides' => ['identity_confirmed' => !empty($opts['identity_confirmed'])]]);
        $out['enrolment'] = $c['enrolment'] ?? null;
        if (!empty($c['held'])) {
            $out['ok'] = false; $out['held'] = true; $out['message'] = (string) $c['error'];
            return $out;
        }
        if (!$c['ok']) throw new RuntimeException((string) ($c['error_code'] ?? 'illegal_transition'));
        $e = (array) $out['enrolment'];
        $out['changed'] = true;
        $out['emailed'] = (bool) $c['emailed'];
        $out['message'] = ($e['enrollment_id'] ?? null)
            ? 'Enrolled in the summer class.'
            : 'Marked enrolled, but no class was made: ' . (($e['reason'] ?? '') === 'course_not_found' ? 'their instrument is not one of the courses — place them from Teaching → Enrol & staffing.' : 'no instrument on the application.');
        return $out;
    }

    $outcome = ['confirmed' => 'offer', 'waitlisted' => 'waitlist', 'rejected' => 'decline'][$to] ?? null;
    if ($outcome !== null) {
        $r = mam_adm_decide($admId, ['outcome' => $outcome, 'reason' => $reason], $by);
        $out['emailed'] = (bool) $r['emailed'];
    } else {
        $r = mam_adm_transition($admId, 'closed', ['closed_reason' => 'withdrawn', 'actor' => $by, 'reason' => $reason !== '' ? $reason : null]);
        $out['emailed'] = (bool) ($r['notice']['sent'] ?? false);
    }
    $out['changed'] = true;
    $out['message'] = 'Status updated' . ($out['emailed'] ? ' and the family emailed.' : '.');
    return $out;
}

/** The sentence the office reads for a summer hold. */
function mam_summer_identity_hold_text(array $hold): string {
    $sub = trim(($hold['submitted']['first_name'] ?? '') . ' ' . ($hold['submitted']['last_name'] ?? ''));
    $ex = trim((string) ($hold['existing_name'] ?? ''));
    return sprintf('Not enrolled: this summer application is for %s, but its email already belongs to %s. '
        . 'Enrolling it would put this child into that account. If it really is the same person, tick the confirmation and enrol again; '
        . 'if it is a different person (a brother or sister on a parent\'s email), they need their own email first.',
        $sub !== '' ? $sub : 'someone', $ex !== '' ? $ex : 'another person');
}

/** The sentence for a refused summer move. */
function mam_summer_refusal(string $code): string {
    return [
        'not_found'          => 'That summer application no longer exists.',
        'illegal_transition' => 'That status change isn’t allowed from the current stage.',
        'reason_required'    => 'A refusal needs a reason the family can read.',
    ][$code] ?? 'Could not update the status.';
}

/* ── Faculty ─────────────────────────────────────────────────────────────── */

/**
 * The Faculty screen's status change — the ONE implementation, through the
 * admissions model (mam_adm_transition / mam_adm_decide / mam_admission_convert)
 * rather than a raw write that the header then followed.
 *
 *   • the old machine (mam_faculty_app_can_transition) is checked first and its
 *     refusal is the same; instructor_applications.status is kept in step by
 *     mam_adm_legacy_write, through that same machine;
 *   • reviewing  → stage under_review (a declined candidate is reopened);
 *   • declined   → a decline DECISION, which needs a reason the candidate can
 *     read (the same rule as a year-round refusal) and sends the letter;
 *   • approved   → an offer decision (no letter of its own) and then the
 *     conversion, which makes the instructor account, sends the invitation (a
 *     link, never a password) and the welcome letter once. approved → approved
 *     retries the account; it is idempotent.
 *
 * Throws RuntimeException: not_found, illegal_transition, reason_required.
 * Returns ['ok','changed','from','to','message','emailed'].
 */
function mam_faculty_set_status(int $fid, string $to, ?int $by = null, ?string $reason = null): array {
    $row = mam_db_row('SELECT id, status FROM instructor_applications WHERE id = ?', [$fid]);
    if (!$row) throw new RuntimeException('not_found');
    $from = (string) $row['status'];
    $reason = trim((string) $reason);
    if (!mam_faculty_app_can_transition($from, $to)) throw new RuntimeException('illegal_transition');
    if ($to === 'declined' && $reason === '') throw new RuntimeException('reason_required');
    $admId = mam_adm_ensure('instructor_applications', $fid);
    $label = mam_faculty_app_status_label($to);
    $out = ['ok' => true, 'changed' => $from !== $to, 'from' => $from, 'to' => $to, 'message' => 'Moved to “' . $label . '”.', 'emailed' => false];

    if ($to === 'reviewing') {
        mam_adm_transition($admId, 'under_review', ['actor' => $by, 'reason' => $reason !== '' ? $reason : 'Faculty screen: with the panel']);
        return $out;
    }
    if ($to === 'declined') {
        $r = mam_adm_decide($admId, ['outcome' => 'decline', 'reason' => $reason], $by);
        $out['emailed'] = (bool) $r['emailed'];
        $out['message'] = 'Declined' . ($out['emailed'] ? ' and the candidate emailed.' : ' — the email to the candidate did not send; check Mail on System health.');
        return $out;
    }
    // approved
    $d = mam_adm_decision($admId);
    if ($from !== 'approved' && (!$d || $d['outcome'] !== 'offer')) {
        mam_adm_decide($admId, ['outcome' => 'offer', 'notify' => false, 'reason' => $reason], $by);
    }
    $c = mam_admission_convert($admId, ['actor' => $by, 'via' => 'faculty']);
    if (!$c['ok']) {
        $out['ok'] = false;
        $out['message'] = 'Approved, but the instructor account could not be created: ' . (string) $c['error'];
        return $out;
    }
    $out['emailed'] = (bool) $c['emailed'];
    $acct = '';
    foreach ($c['steps'] as $s) if (($s['step'] ?? '') === 'account') $acct = (string) $s['detail'];
    $out['message'] = 'Approved. ' . $acct;
    return $out;
}

/** The sentence for a refused faculty move. */
function mam_faculty_refusal(string $code, string $from = '', string $to = ''): string {
    if ($code === 'illegal_transition' && $from !== '' && $to !== '') {
        return '“' . mam_faculty_app_status_label($from) . '” cannot move to “' . mam_faculty_app_status_label($to) . '”.';
    }
    return [
        'not_found'          => 'That application no longer exists.',
        'illegal_transition' => 'That status change isn’t allowed from the current stage.',
        'reason_required'    => 'Declining needs a reason the candidate can read. Write it in “Reason the candidate can read”, then save.',
    ][$code] ?? 'Could not update the status.';
}

/**
 * The console's "cancel this application" (app_delete) — a stage move through
 * the model, closed as withdrawn. No letter: the office's cancel has never
 * written to the family (the old path sent nothing either), and the family's
 * own withdrawal goes through /status. applications.status is kept in step by
 * mam_adm_legacy_write (cancelled, with its application_events row).
 * Throws application_not_found / illegal_transition.
 */
function mam_admissions_cancel(int $appId, ?int $by = null, ?string $reason = null): array {
    $reason = trim((string) $reason) ?: 'cancelled by an admin';
    $row = mam_db_row('SELECT status FROM applications WHERE id = ?', [$appId]);
    if (!$row) throw new RuntimeException('application_not_found');
    $from = (string) $row['status'];
    if ($from === 'cancelled') return ['ok' => true, 'changed' => false, 'from' => $from, 'to' => 'cancelled'];
    if (!mam_admissions_can_transition($from, 'cancelled')) throw new RuntimeException('illegal_transition');
    $admId = mam_adm_ensure('applications', $appId);
    mam_adm_refresh($admId);
    mam_adm_transition($admId, 'closed', ['closed_reason' => 'withdrawn', 'actor' => $by, 'reason' => $reason, 'notify' => false]);
    return ['ok' => true, 'changed' => true, 'from' => $from, 'to' => 'cancelled'];
}
