<?php
/**
 * Converting an application into a learner (or a teacher) — the ONE writer.
 * ─────────────────────────────────────────────────────────────
 * mam_admission_convert($admissionId) is the one place an application becomes
 * somebody the academy teaches or employs. Payment settlement, the console's
 * Complete enrolment, a summer place marked enrolled and the Auditer placement
 * all call it, so they cannot drift apart again:
 *
 *   year-round  mam_enrol_complete() — person/account, guardian (own account),
 *               intake consent, course enrolment, cohort, instructor with the
 *               safeguarding gate, active — then the identity sync, the fee
 *               invoice for the placement, the ID card, and → enrolled.
 *   summer      mam_summer_enrol() — the same, into the SUMMER-<year> crash
 *               intake, with the identity hold — then invitations (links, never
 *               passwords), the card, the fee invoice, and → enrolled.
 *   instructor  mam_faculty_promote_to_instructor() — the instructor account
 *               (unusable password + an invitation), and → enrolled ("joined
 *               the faculty").
 *
 * Scholarship and bursary applications are aid, not a way in, and are not
 * converted (not_convertible).
 *
 * The fee invoice and the old /tuition charge. A family offered a place used
 * to pay `applications.total_usd` at /tuition; families may be part-way
 * through that today, so it is NOT retired. Conversion issues the placement's
 * invoice (fees.php: open → line → aid → issue, so mam_fee_recalc() applies the
 * aid in its fixed order) ONLY when nothing was paid or is being paid on the
 * application path; once an application has its invoice, /tuition refuses and
 * points the family to the invoice. The remaining dual path is documented in
 * docs/live-data-migration-plan.md.
 */
declare(strict_types=1);

/**
 * Convert an application. $o: actor, overrides (course, level, programme,
 * instructor, identity_confirmed — the console's confirming form), invoice
 * (default true; false leaves the invoice to finance), via (console | payment
 * | auditer | summer — for the audit).
 *
 * Returns ['ok','steps','error','held','student_id','invoice_id','emailed',
 * 'plan' (year-round), 'enrolment' (summer)]. Never throws for a placement it
 * cannot work out: that is ok=false with the reason, exactly as before.
 * Throws not_found / not_convertible.
 */
function mam_admission_convert(int $id, array $o = []): array {
    $h = mam_adm_refresh($id);
    if (!$h) throw new RuntimeException('not_found');
    $kind = (string) $h['kind'];
    if (!in_array($kind, ['student', 'summer', 'instructor'], true)) throw new RuntimeException('not_convertible');
    $out = ['ok' => false, 'steps' => [], 'error' => null, 'held' => false, 'student_id' => null,
            'invoice_id' => null, 'emailed' => false, 'admission_id' => $id];
    if ((string) $h['stage'] === 'closed') {
        $out['error'] = 'This application is closed: ' . mam_adm_closed_label($kind, $h['closed_reason'] ?? null) . '.';
        return $out;
    }
    $by = mam_adm_actor($o['actor'] ?? null);
    $d = mam_adm_decision($id);
    switch ($kind) {
        case 'student':    $out = mam_adm_convert_student($h, $d, $o, $by, $out); break;
        case 'summer':     $out = mam_adm_convert_summer($h, $d, $o, $by, $out); break;
        case 'instructor': $out = mam_adm_convert_instructor($h, $o, $by, $out); break;
    }
    if ($out['ok']) {
        $out['emailed'] = mam_adm_convert_finish($id, $d, $by, $kind);
        mam_audit('admission_convert', 'admission', $id, ['kind' => $kind, 'via' => $o['via'] ?? 'console', 'student' => $out['student_id'],
            'invoice' => $out['invoice_id'], 'by' => $by]);
    }
    return $out;
}

/** The placement a decision names, as the codes mam_enrol_complete() takes. */
function mam_adm_decision_overrides(?array $d): array {
    if (!$d || $d['outcome'] !== 'offer') return [];
    $ov = [];
    foreach ([['courses', 'course_id', 'course'], ['levels', 'level_id', 'level'], ['programs', 'programme_id', 'programme']] as [$t, $col, $key]) {
        if (!empty($d[$col])) { $r = mam_db_row("SELECT code FROM $t WHERE id = ?", [(int) $d[$col]]); if ($r) $ov[$key] = (string) $r['code']; }
    }
    return $ov;
}

function mam_adm_convert_student(array $h, ?array $d, array $o, ?int $by, array $out): array {
    $appId = (int) $h['source_id'];
    // The confirming form wins; then the decision's placement; then the application.
    $ov = ($o['overrides'] ?? []) + mam_adm_decision_overrides($d);
    $res = mam_enrol_complete($appId, $ov, $by);
    $out['steps'] = $res['steps'];
    $out['plan'] = $res['plan'] ?? null;
    $out['error'] = $res['error'] ?? null;
    if (!$res['ok']) return $out;
    $out['ok'] = true;
    $studentId = (int) ($res['student_id'] ?? 0);
    $out['student_id'] = $studentId ?: null;
    if ($studentId > 0) {
        mam_adm_convert_identity((int) $h['id'], $studentId, 'applications', $appId);
        $cohortId = 0;
        foreach ($res['steps'] as $st) if (($st['step'] ?? '') === 'class') $cohortId = (int) ($st['cohort_id'] ?? 0);
        $out['steps'][] = $inv = mam_adm_convert_invoice($h, $d, $studentId, $cohortId ?: null, $o, $by);
        $out['invoice_id'] = $inv['invoice_id'] ?? null;
        $out['steps'][] = mam_adm_convert_card($studentId);
    }
    return $out;
}

function mam_adm_convert_summer(array $h, ?array $d, array $o, ?int $by, array $out): array {
    $sid = (int) $h['source_id'];
    $row = mam_db_row('SELECT status FROM summer_applications WHERE id = ?', [$sid]);
    $cur = (string) ($row['status'] ?? '');
    // The old machine stays in force: a place is enrolled only once it is confirmed.
    if ($cur !== 'enrolled' && !mam_summer_can_transition($cur, 'enrolled')) {
        $out['error'] = 'Confirm the place first: a summer application is enrolled only from a confirmed place.';
        $out['error_code'] = 'illegal_transition';
        return $out;
    }
    $enr = mam_summer_enrol($sid, $by, ['identity_confirmed' => !empty($o['overrides']['identity_confirmed'])]);
    $out['enrolment'] = $enr;
    if (($enr['reason'] ?? '') === 'identity_held') {
        $out['held'] = true;
        $out['error'] = mam_summer_identity_hold_text((array) ($enr['hold'] ?? []));
        mam_audit('summer_enrol_held', 'summer_application', $sid, ['reason' => $enr['hold']['reason'] ?? null]);
        return $out;
    }
    $out['ok'] = true;
    $uid = (int) ($enr['user_id'] ?? 0);
    $out['student_id'] = $uid ?: null;
    $out['steps'][] = ['step' => 'account', 'ok' => $uid > 0, 'detail' => !empty($enr['account_created']) ? 'Student account created.' : 'Already had an account.'];
    // Links to choose a password, never a password; the guardian's own.
    if (!empty($enr['invite'])) mam_auth_send_invite($uid, 'student', 'summer_student_invite');
    if (!empty($enr['guardian_invite']) && !empty($enr['guardian_id'])) mam_auth_send_invite((int) $enr['guardian_id'], 'parent', 'summer_guardian_invite');
    $out['steps'][] = ['step' => 'course', 'ok' => !empty($enr['enrollment_id']),
        'detail' => !empty($enr['enrollment_id']) ? 'Enrolled in the summer class.'
            : 'No class was made: ' . (($enr['reason'] ?? '') === 'course_not_found' ? 'their instrument is not one of the courses — place them from Teaching → Enrol & staffing.' : 'no instrument on the application.')];
    // The old status moves before the card and the invoice, so a failure after
    // it never leaves a placed child reading "confirmed".
    mam_adm_transition((int) $h['id'], 'enrolled', ['actor' => $by, 'reason' => 'Enrolled', 'notify' => false, 'force' => true]);
    if (!function_exists('mam_automation_on') || mam_automation_on('id_card_issue')) {
        try { mam_card_mint_for_summer_app($sid); $out['steps'][] = ['step' => 'card', 'ok' => true, 'detail' => 'ID card issued.']; }
        catch (Throwable $e) { mam_log('warn', 'summer_card_failed', ['id' => $sid, 'err' => $e->getMessage()]); }
    }
    if ($uid > 0) {
        mam_adm_convert_identity((int) $h['id'], $uid, 'summer_applications', $sid);
        $out['steps'][] = $inv = mam_adm_convert_invoice($h, $d, $uid, isset($enr['cohort_id']) ? (int) $enr['cohort_id'] : null, $o, $by);
        $out['invoice_id'] = $inv['invoice_id'] ?? null;
    }
    return $out;
}

function mam_adm_convert_instructor(array $h, array $o, ?int $by, array $out): array {
    $fid = (int) $h['source_id'];
    $row = mam_db_row('SELECT status FROM instructor_applications WHERE id = ?', [$fid]);
    $cur = (string) ($row['status'] ?? '');
    if ($cur !== 'approved' && !mam_faculty_app_can_transition($cur, 'approved')) {
        $out['error'] = 'Reopen the application first: a declined candidate is not taken on.';
        return $out;
    }
    $pr = mam_faculty_promote_to_instructor($fid, $by);
    if (!$pr) { $out['error'] = 'The application has no email address to make an account from.'; return $out; }
    $out['ok'] = true;
    $out['student_id'] = (int) $pr['user_id'];
    $detail = $pr['created'] ? 'Instructor account created.' : ($pr['active'] ? 'Their existing account can now teach.' : 'Instructor role added, but their account is not active.');
    if (!empty($pr['invite'])) {
        $inv = mam_auth_send_invite((int) $pr['user_id'], 'instructor', 'faculty_invite');
        $detail .= ($inv && !empty($inv['sent'])) ? ' An invitation to set a password was sent.' : ' The invitation email did not send.';
    }
    $out['steps'][] = ['step' => 'account', 'ok' => true, 'detail' => $detail];
    mam_adm_transition((int) $h['id'], 'enrolled', ['actor' => $by, 'reason' => 'Joined the faculty', 'notify' => false, 'force' => true]);
    return $out;
}

/** The identity module's half: the account's person, and this application mapped to them. */
function mam_adm_convert_identity(int $admId, int $userId, string $table, int $sourceId): void {
    mam_id_dual_write(static function () use ($admId, $userId, $table, $sourceId) {
        $r = mam_id_sync_user($userId, 'admission_convert');
        if (!empty($r['person_id'])) {
            mam_id_ref_map($table, $sourceId, (int) $r['person_id'], 'enrolled');
            $h = mam_adm_get($admId);
            if ($h && empty($h['applicant_person_id'])) mam_db_update('admission_applications', ['applicant_person_id' => (int) $r['person_id']], ['id' => $admId]);
        }
        return $r;
    }, 'admission_convert', ['admission' => $admId, 'user' => $userId]);
}

/** The ID card, through the card module; idempotent and gated by id_card_issue. */
function mam_adm_convert_card(int $userId): array {
    if (function_exists('mam_automation_on') && !mam_automation_on('id_card_issue')) return ['step' => 'card', 'ok' => true, 'detail' => 'ID card not issued: the automation is paused.'];
    try {
        if (mam_card_for_user($userId)) return ['step' => 'card', 'ok' => true, 'detail' => 'Already has an ID card.'];
        $session = mam_card_student_eligible($userId);
        if ($session === null) return ['step' => 'card', 'ok' => true, 'detail' => 'ID card follows when the enrolment is active.'];
        $c = mam_card_issue_for_user($userId, 'student', $session);
        return ['step' => 'card', 'ok' => (bool) $c, 'detail' => $c ? 'ID card issued.' : 'The ID card could not be issued — issue it from Files & ID cards.'];
    } catch (Throwable $e) {
        return ['step' => 'card', 'ok' => false, 'detail' => 'The ID card could not be issued: ' . $e->getMessage()];
    }
}

/**
 * Why the application path already covers the tuition (paid, or a payment is
 * in flight), or null when an invoice is the way to bill it.
 */
function mam_adm_tuition_on_application(int $appId): ?string {
    $paid = mam_db_row("SELECT reference FROM payments WHERE application_id = ? AND purpose = 'tuition' AND status = 'succeeded' ORDER BY id DESC LIMIT 1", [$appId]);
    if ($paid) return 'Tuition was paid on the application (payment ' . $paid['reference'] . '), so no invoice is issued.';
    $live = mam_db_row("SELECT reference FROM payments WHERE application_id = ? AND purpose = 'tuition' AND status IN ('pending','initiated','processing','pending_bank_transfer')
                         AND created_at >= ? ORDER BY id DESC LIMIT 1", [$appId, date('Y-m-d H:i:s', time() - 14 * 86400)]);
    if ($live) return 'A tuition payment is in progress on the application (' . $live['reference'] . '), so no invoice is issued. If it fails, issue the invoice from Invoices.';
    // Money the office recorded offline and a second person has yet to check
    // (offline-payments.php) is in flight however old the charge row is.
    $held = mam_db_row("SELECT p.reference FROM fee_transfer_claims c JOIN payments p ON p.id = c.payment_id
                         WHERE p.application_id = ? AND p.purpose = 'tuition' AND c.status = 'pending' LIMIT 1", [$appId]);
    if ($held) return 'A tuition payment recorded at the office is waiting for a second check (' . $held['reference'] . '), so no invoice is issued.';
    return null;
}

/** The invoice that now bills an application's tuition, or null (the /tuition guard). */
function mam_adm_tuition_invoice(int $appId): ?array {
    try {
        $h = mam_adm_for_source('applications', $appId);
        if (!$h || empty($h['fee_invoice_id'])) return null;
        return mam_db_row("SELECT id, public_ref, status FROM fee_invoices WHERE id = ? AND status <> 'void'", [(int) $h['fee_invoice_id']]) ?: null;
    } catch (Throwable $e) { return null; }
}

/** The programme slug the price list uses, from a programme code (or the application's own pathway). */
function mam_adm_price_programme(?string $code, string $pathway): string {
    $map = ['standard' => 'standard', 'certified' => 'certified-musician', 'grand' => 'grand-musician', 'crash' => 'crash'];
    return $map[(string) $code] ?? $pathway;
}

/**
 * Issue the placement's fee invoice: open → tuition line → aid from the
 * decision → issue. The order the aid is applied in is mam_fee_recalc()'s
 * (gross → waivers → gift aid → sibling). A failure here is a reported step,
 * never a failed conversion: the learner is placed either way.
 */
function mam_adm_convert_invoice(array $h, ?array $d, int $studentId, ?int $cohortId, array $o, ?int $by): array {
    $step = ['step' => 'invoice', 'ok' => true, 'invoice_id' => null, 'detail' => ''];
    if (($o['invoice'] ?? true) === false) return ['detail' => 'No invoice issued here: it is left to finance.'] + $step;
    if (function_exists('mam_automation_on') && !mam_automation_on('admission_invoice')) return ['detail' => 'No invoice issued: the automation is paused.'] + $step;
    $fresh = mam_adm_get((int) $h['id']);
    if (!empty($fresh['fee_invoice_id'])) {
        $r = mam_db_row('SELECT public_ref FROM fee_invoices WHERE id = ?', [(int) $fresh['fee_invoice_id']]);
        return ['invoice_id' => (int) $fresh['fee_invoice_id'], 'detail' => 'Already invoiced (' . ($r['public_ref'] ?? '#' . $fresh['fee_invoice_id']) . ').'] + $step;
    }
    // An acceptance deposit paid on the application (admission-policy.php) is
    // PART of the fee: the invoice bills the whole placement and the deposit is
    // credited on it. A deposit that covered the whole fee is the old case —
    // tuition paid on the application, no invoice.
    $dep = (string) $h['kind'] === 'student' && function_exists('mam_adm_deposit_state') ? mam_adm_deposit_state($h, $d) : ['paid' => false];
    $depositOnly = false;
    if (!empty($dep['paid']) && !empty($dep['ref'])) {
        try { $depositOnly = (int) $dep['cents'] < (int) mam_adm_fee_quote($h, $d)['net_cents']; } catch (Throwable $e) { $depositOnly = false; }
    }
    if ((string) $h['kind'] === 'student' && !$depositOnly) {
        $why = mam_adm_tuition_on_application((int) $h['source_id']);
        if ($why !== null) return ['detail' => $why] + $step;
    }
    ['amount' => $amount, 'label' => $label] = mam_adm_tuition_figure($h, $d);
    if ($amount <= 0) return ['detail' => 'No invoice issued: there is no tuition figure for this placement.'] + $step;
    try {
        $inv = mam_fee_invoice_open($studentId, null, $by, ['currency' => 'USD', 'note' => 'Placement for ' . $h['reference']]);
        $line = mam_fee_line_add($inv, 'tuition', $label, number_format($amount, 2, '.', ''), 1, ['cohort_id' => $cohortId]);
        $aidNote = mam_adm_apply_aid($inv, $line, $d, $studentId, $by, (string) $h['reference']);
        $t = mam_fee_invoice_issue($inv, $by);
        mam_db_update('admission_applications', ['fee_invoice_id' => $inv, 'updated_at' => date('Y-m-d H:i:s')], ['id' => (int) $h['id']]);
        $ref = (string) (mam_db_row('SELECT public_ref FROM fee_invoices WHERE id = ?', [$inv])['public_ref'] ?? '#' . $inv);
        $depNote = '';
        if ($depositOnly) {
            $pay = mam_db_row('SELECT provider FROM payments WHERE reference = ?', [(string) $dep['ref']]) ?: [];
            $take = min((int) $dep['cents'], (int) $t['total_minor']);
            if ($take > 0) {
                mam_fee_payment_record($inv, mam_fee_from_minor($take), in_array((string) ($pay['provider'] ?? ''), ['paystack', 'flutterwave'], true) ? 'card' : 'transfer', null,
                    ['reference' => (string) $dep['ref'], 'note' => 'Acceptance deposit paid on the application ' . $h['reference'] . '.']);
                $depNote = ' The acceptance deposit (' . mam_fee_display($take, 'USD') . ') is credited on it.';
            }
        }
        return ['invoice_id' => $inv, 'detail' => 'Invoice ' . $ref . ' issued: ' . mam_fee_display((int) $t['total_minor'], 'USD') . ($aidNote !== '' ? ' after ' . $aidNote : '') . '.' . $depNote] + $step;
    } catch (Throwable $e) {
        mam_log('warn', 'admission_invoice_failed', ['admission' => (int) $h['id'], 'err' => $e->getMessage()]);
        return ['ok' => false, 'detail' => 'The invoice could not be issued (' . $e->getMessage() . ') — issue it from Invoices.'] + $step;
    }
}

/**
 * The tuition a placement is billed (USD) and the invoice line's label: the
 * ONE figure, read by the conversion's invoice and by the offer composer's
 * quote (admission-decide.php), so the office previews what the family is
 * billed. $d is the decision (or a draft of one); its placement overrides the
 * application's. ['amount' => float, 'label' => string]; 0 when there is none.
 */
function mam_adm_tuition_figure(array $h, ?array $d): array {
    $kind = (string) $h['kind'];
    $row = mam_adm_source_row((string) $h['source_table'], (int) $h['source_id']) ?? [];
    $amount = 0.0; $label = '';
    if ($kind === 'student') {
        $ov = mam_adm_decision_overrides($d);
        $lv = (string) ($ov['level'] ?? $row['level'] ?? '');
        $pathway = mam_adm_price_programme($ov['programme'] ?? null, (string) ($row['pathway'] ?? ''));
        try {
            $price = mam_compute_application_price(['programme' => $pathway, 'level' => $lv !== '' ? $lv : 'precert',
                'mode' => (string) ($row['mode'] ?? 'onsite'), 'extraCourses' => (int) ($row['extra_courses'] ?? 0)]);
            $amount = (float) ($price['total'] ?? 0);
        } catch (Throwable $e) { $amount = 0.0; }
        $label = 'Tuition — ' . trim(mam_admissions_programme_label($pathway) . ($lv !== '' ? ', ' . $lv : ''));
    } elseif ($kind === 'summer') {
        $amount = (float) ($row['fee_snapshot_usd'] ?? 0);
        $label = 'Tuition — ' . mam_adm_programme_label($h) . ' ' . ((int) ($row['session_year'] ?? 0) ?: date('Y'));
    }
    return ['amount' => $amount, 'label' => $label];
}

/** Apply the decision's aid to a fresh invoice, by its own mechanism. Returns a phrase, or ''. */
function mam_adm_apply_aid(int $invoiceId, int $lineId, ?array $d, int $studentId, ?int $by, string $ref): string {
    if (!$d || empty($d['aid_kind'])) return '';
    $kind = (string) $d['aid_kind'];
    $pct = $d['aid_pct'] !== null && $d['aid_pct'] !== '' ? (float) $d['aid_pct'] : null;
    $amt = trim((string) ($d['aid_amount'] ?? '')) !== '' ? trim((string) $d['aid_amount']) : null;
    $why = 'Admission decision for ' . $ref . (trim((string) ($d['aid_note'] ?? '')) !== '' ? ': ' . trim((string) $d['aid_note']) : '');
    if ($kind === 'waiver') {
        // A waiver reduces the line: billed less, never a cash entry.
        $line = mam_db_row('SELECT amount_minor FROM fee_invoice_lines WHERE id = ?', [$lineId]);
        $w = $pct !== null ? mam_fee_from_minor(mam_fee_pct_of((int) $line['amount_minor'], $pct)) : $amt;
        mam_fee_line_waive($lineId, str_replace(',', '', (string) $w), $why, $by);
        return 'a fee waiver';
    }
    // Bursary and scholarship are gift aid (a credit); sibling is a discount
    // mam_fee_recalc() takes off the post-aid balance.
    $award = mam_fee_aid_award($studentId, $kind, ['pct' => $pct, 'amount' => $amt, 'currency' => 'USD', 'basis' => 'admission', 'note' => $why], $by);
    if (in_array($kind, ['bursary', 'scholarship'], true)) mam_fee_credit_apply($invoiceId, $award, $by);
    else mam_fee_recalc($invoiceId);
    return ['bursary' => 'the bursary', 'scholarship' => 'the scholarship', 'sibling' => 'the sibling discount'][$kind] ?? 'aid';
}

/**
 * After a conversion: the offer is stamped accepted, the header is enrolled
 * (an old writer may already have moved it — then it only follows), and the
 * family's "enrolled" letter goes once. Returns whether it was sent.
 */
function mam_adm_convert_finish(int $id, ?array $d, ?int $by, string $kind): bool {
    if ($d && $d['outcome'] === 'offer' && empty($d['accepted_at'])) {
        mam_db_update('admission_decisions', ['accepted_at' => date('Y-m-d H:i:s')], ['id' => (int) $d['id']]);
    }
    $h = mam_adm_refresh($id);
    if ($h && (string) $h['stage'] !== 'enrolled') {
        try { mam_adm_transition($id, 'enrolled', ['actor' => $by, 'reason' => 'Enrolled', 'notify' => false, 'force' => true, 'legacy' => false]); }
        catch (Throwable $e) { mam_log('warn', 'admission_enrolled_stage_failed', ['id' => $id, 'err' => $e->getMessage()]); }
    }
    // Once: a letter already sent, queued or failing (the sweep retries it) is not sent twice.
    if (mam_db_row("SELECT 1 FROM admission_notices WHERE admission_id = ? AND template = 'enrolled' AND status IN ('sent','queued','failed')", [$id])) return false;
    $n = mam_adm_notify($id, 'enrolled');
    return (bool) ($n['sent'] ?? false);
}
