<?php
/**
 * The admissions policy (2026-11-30 — schema v119, the owner's answers).
 * ─────────────────────────────────────────────────────────────
 * The owner answered the open admissions decisions "industry standard,
 * configurable". Each answer is a setting with a shipped default; the defaults
 * live in ONE place, mam_settings_schema() (group "Admissions policy"), and are
 * edited in their own block on the Settings screen (adm_policy_save), validated
 * here and audited per change. The generic settings form does not carry them
 * (MAM_SETTINGS_OWN_BLOCK).
 *
 *   admissions_offer_days          14       days an offer is held; an intake may
 *                                           set its own reply-by date instead
 *                                           (academic_terms.offer_reply_by)
 *   admissions_accept_deposit      first_instalment
 *                                  none | first_instalment | percent | fixed
 *   admissions_deposit_instalments 1        the placement fee in N parts (1 =
 *                                           paid in full, so the first instalment
 *                                           is the whole fee)
 *   admissions_deposit_percent     25       for `percent`
 *   admissions_deposit_fixed       100 ($)  for `fixed` (never more than the fee)
 *   admissions_deposit_grace_days  7        days after the reply-by date to pay
 *   admissions_release_two_person  0        a second admissions person releases
 *
 * The deposit (Banner / Slate "confirmation deposit"). At the family's yes the
 * amount and the date it is due are FROZEN on the decision (deposit_cents,
 * deposit_due), so a later policy change never moves a family's figure. The
 * family pays it through the paths that already exist — /tuition online, or the
 * office records it and a second person checks it (offline-payments.php) —
 * because the application charge reads mam_adm_application_charge_usd(). When
 * it settles, mam_adm_deposit_record_payment() stamps it, the conversion runs
 * (mam_admission_convert, as for any tuition settlement), the placement's
 * invoice is issued for the whole fee with the deposit credited on it, and the
 * place-confirmed letter goes (letters_confirm_on = payment). Unpaid by its date,
 * the nightly mam_adm_deposit_sweep() closes the application as "no deposit"
 * with a letter; the seat was never taken (a seat is taken at enrolment), and
 * the waiting list's release path is the card's recommendation, as before.
 * With `none`, a yes enrols at once when the card's Enrol move is open.
 *
 * Two-person release (Slate's check bin; offline payments' second check). With
 * the setting on, the person who RELEASES a held decision must not be the one
 * who MADE it. With one admissions holder only, nobody can release: the screen
 * says so, and the decider is never let through (mam_adm_release_check).
 *
 * Scheduled release (Slate). A batch of decided-not-released decisions is
 * scheduled for a Lagos date and time; the job runner releases each one at
 * that time as the person who scheduled it, through mam_adm_release() (so the
 * two-person rule and the letter apply), once — a batch is claimed by
 * compare-and-set, and an item whose decision changed since is skipped. It can
 * be cancelled until it runs. Every step is audited.
 */
declare(strict_types=1);

/** The deposit modes, in the words the policy block uses. */
const MAM_ADM_DEPOSIT_MODES = [
    'none' => 'Nothing — a yes enrols at once',
    'first_instalment' => 'The first instalment of the fee',
    'percent' => 'A percentage of the fee',
    'fixed' => 'A fixed amount',
];

/** The policy keys this block owns, each with the one-line note the screen shows. */
const MAM_ADM_POLICY_NOTES = [
    'admissions_offer_days' => 'Two weeks is the common reply window for a rolling-admissions offer (Slate and Banner default to a fixed reply-by date; UK conservatoires ask for a reply within two to four weeks).',
    'admissions_accept_deposit' => 'A confirmation deposit is how universities and conservatoires turn a yes into a held place; the place is confirmed, and the learner enrolled, when it is paid.',
    'admissions_deposit_instalments' => 'With 1, the first instalment is the whole fee, as when no payment plan is offered.',
    'admissions_deposit_percent' => 'Used when the deposit is a percentage. A quarter of the fee is a common confirmation deposit.',
    'admissions_deposit_fixed' => 'Used when the deposit is a fixed amount. Never more than the fee itself.',
    'admissions_deposit_grace_days' => 'A family who accepts on the last day still has this long to pay before the place is released.',
    'admissions_release_two_person' => 'Off by default. On: the person who releases a decision must not be the one who made it, as offline payments need a second check.',
];

/* ── Reading the policy ──────────────────────────────────────────────────── */

/** One integer setting, clamped, falling back to its shipped default. */
function mam_adm_policy_int(string $key, int $min, int $max): int {
    $v = mam_setting_or_default($key, null);
    $n = is_numeric($v) ? (int) round((float) $v) : (int) mam_setting_default($key, $min);
    return max($min, min($max, $n));
}

/** The policy as it stands, typed and clamped (an out-of-range stored value never leaks into a family's figure). */
function mam_adm_policy(): array {
    $mode = (string) mam_setting_or_default('admissions_accept_deposit', '');
    if (!isset(MAM_ADM_DEPOSIT_MODES[$mode])) $mode = (string) mam_setting_default('admissions_accept_deposit', 'first_instalment');
    $fixed = mam_setting_or_default('admissions_deposit_fixed', null);
    return [
        'offer_days' => mam_adm_policy_int('admissions_offer_days', 1, 120),
        'deposit' => $mode,
        'instalments' => mam_adm_policy_int('admissions_deposit_instalments', 1, 12),
        'percent' => mam_adm_policy_int('admissions_deposit_percent', 1, 100),
        'fixed_cents' => max(0, (int) round((is_numeric($fixed) ? (float) $fixed : (float) mam_setting_default('admissions_deposit_fixed', 0)) * 100)),
        'grace_days' => mam_adm_policy_int('admissions_deposit_grace_days', 0, 60),
        'two_person' => (string) mam_setting_or_default('admissions_release_two_person', '0') === '1',
    ];
}

/**
 * Validate a posted policy. Returns [values (key => string to store), errors
 * (sentences)]. Every key is checked; nothing is half-saved.
 */
function mam_adm_policy_validate(array $in): array {
    $vals = []; $err = [];
    $int = static function (string $k, int $min, int $max, string $what) use ($in, &$vals, &$err) {
        $v = trim((string) ($in[$k] ?? ''));
        if ($v === '' || !preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) { $err[] = $what . ' must be a whole number from ' . $min . ' to ' . $max . '.'; return; }
        $vals[$k] = (string) (int) $v;
    };
    $int('admissions_offer_days', 1, 120, 'The days an offer is held');
    $mode = (string) ($in['admissions_accept_deposit'] ?? '');
    if (!isset(MAM_ADM_DEPOSIT_MODES[$mode])) $err[] = 'Choose what accepting an offer needs paid.';
    else $vals['admissions_accept_deposit'] = $mode;
    $int('admissions_deposit_instalments', 1, 12, 'The instalments');
    $int('admissions_deposit_percent', 1, 100, 'The deposit percentage');
    $f = str_replace(',', '', trim((string) ($in['admissions_deposit_fixed'] ?? '')));
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $f) || (float) $f <= 0 || (float) $f > 100000) $err[] = 'The fixed deposit must be an amount above 0 and at most 100,000, in dollars and cents.';
    else $vals['admissions_deposit_fixed'] = rtrim(rtrim(number_format((float) $f, 2, '.', ''), '0'), '.');
    $int('admissions_deposit_grace_days', 0, 60, 'The days to pay after the reply-by date');
    $two = (string) ($in['admissions_release_two_person'] ?? '0');
    if (!in_array($two, ['0', '1'], true)) $err[] = 'Say whether a second person releases decisions.';
    else $vals['admissions_release_two_person'] = $two;
    return [$vals, $err];
}

/**
 * Save the policy block: the settings and each intake's own reply-by date.
 * Validated first (throws policy_invalid:<sentences>), then each CHANGED value
 * written and audited on its own (admissions_policy_changed, from → to).
 * $in['reply_by'] = [term_id => 'Y-m-d' | ''].
 */
function mam_adm_policy_save(array $in, ?int $by, ?string $today = null): array {
    $today = $today ?? mam_session_today();
    [$vals, $err] = mam_adm_policy_validate($in);
    $terms = [];
    foreach ((array) ($in['reply_by'] ?? []) as $tid => $date) {
        $tid = (int) $tid;
        $date = trim((string) $date);
        $t = $tid > 0 ? mam_db_row('SELECT id, label, code, starts_on, offer_reply_by FROM academic_terms WHERE id = ?', [$tid]) : null;
        if (!$t) { $err[] = 'An intake in the form no longer exists.'; continue; }
        if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false)) { $err[] = 'The reply-by date for ' . ($t['label'] ?: $t['code']) . ' is not a date.'; continue; }
        if ($date !== '' && $date <= $today && $date !== (string) ($t['offer_reply_by'] ?? '')) { $err[] = 'The reply-by date for ' . ($t['label'] ?: $t['code']) . ' must be after today.'; continue; }
        $terms[$tid] = ['row' => $t, 'date' => $date];
    }
    if ($err) throw new RuntimeException('policy_invalid:' . implode(' ', array_unique($err)));
    $changed = [];
    foreach ($vals as $k => $v) {
        $was = (string) mam_setting_or_default($k, '');
        if ($was === $v) continue;
        mam_setting_set($k, $v);
        $changed[$k] = ['from' => $was, 'to' => $v];
        mam_audit('admissions_policy_changed', 'setting', null, ['key' => $k, 'from' => $was, 'to' => $v, 'by' => $by]);
    }
    foreach ($terms as $tid => $x) {
        $was = (string) ($x['row']['offer_reply_by'] ?? '');
        if ($was === $x['date']) continue;
        mam_db_update('academic_terms', ['offer_reply_by' => $x['date'] !== '' ? $x['date'] : null], ['id' => $tid]);
        $changed['reply_by.' . $tid] = ['from' => $was, 'to' => $x['date']];
        mam_audit('admissions_policy_changed', 'academic_term', $tid, ['key' => 'offer_reply_by', 'from' => $was, 'to' => $x['date'], 'by' => $by]);
    }
    return ['changed' => $changed];
}

/** The intakes an offer may carry a reply-by date for: authored terms not yet ended. Read-only. */
function mam_adm_policy_intakes(?string $today = null): array {
    $today = $today ?? mam_session_today();
    try {
        return mam_db_all('SELECT id, code, label, year_label, starts_on, ends_on, offer_reply_by FROM academic_terms WHERE ends_on >= ? ORDER BY starts_on LIMIT 8', [$today]);
    } catch (Throwable $e) {
        return [];
    }
}

/** The policy block's read model: the values, the notes, the defaults, the intakes, who holds admissions. */
function mam_adm_policy_view(): array {
    $rows = [];
    foreach (mam_settings_schema() as $r) {
        if ($r[0] !== 'Admissions policy') continue;
        $rows[$r[1]] = ['key' => $r[1], 'label' => (string) $r[2], 'default' => (string) $r[3], 'suffix' => (string) $r[4],
                        'value' => (string) mam_setting_or_default($r[1], ''), 'note' => MAM_ADM_POLICY_NOTES[$r[1]] ?? ''];
    }
    return ['fields' => $rows, 'policy' => mam_adm_policy(), 'modes' => MAM_ADM_DEPOSIT_MODES, 'intakes' => mam_adm_policy_intakes(),
            'holders' => mam_adm_admissions_holders()];
}

/** The sentence for a refused policy save. */
function mam_adm_policy_refusal(string $code): string {
    if (strncmp($code, 'policy_invalid:', 15) === 0) return 'Not saved: ' . substr($code, 15);
    return 'The policy was not changed.';
}

/* ── The reply-by date ───────────────────────────────────────────────────── */

/** An intake's own reply-by date for this application's offers (still ahead of $today), or null. */
function mam_adm_intake_reply_by(?array $h, ?string $today = null): ?string {
    if (!$h || empty($h['intake_term_id'])) return null;
    try {
        $r = mam_db_row('SELECT offer_reply_by FROM academic_terms WHERE id = ?', [(int) $h['intake_term_id']]);
    } catch (Throwable $e) { return null; }
    $d = (string) ($r['offer_reply_by'] ?? '');
    return $d !== '' && $d > ($today ?? mam_session_today()) ? substr($d, 0, 10) : null;
}

/* ── The acceptance deposit ──────────────────────────────────────────────── */

/**
 * What accepting this offer needs paid, worked out now from the policy and the
 * fee quote (the same figure the offer composer shows): ['mode', 'cents',
 * 'net_cents', 'due' (Y-m-d|null), 'required' (bool)]. Only a year-round place
 * takes a deposit (summer takes no answer; a scholarship is aid, not a place).
 * A placement with no tuition figure needs none: finance invoices it.
 */
function mam_adm_deposit_quote(array $h, ?array $d, ?string $today = null): array {
    $today = $today ?? mam_session_today();
    $p = mam_adm_policy();
    $out = ['mode' => $p['deposit'], 'cents' => 0, 'net_cents' => 0, 'due' => null, 'required' => false];
    if ((string) $h['kind'] !== 'student' || !$d || (string) $d['outcome'] !== 'offer') return $out;
    try { $net = (int) mam_adm_fee_quote($h, $d)['net_cents']; } catch (Throwable $e) { $net = 0; }
    $out['net_cents'] = $net;
    if ($p['deposit'] === 'none' || $net <= 0) return $out;
    $cents = match ($p['deposit']) {
        'first_instalment' => intdiv($net, $p['instalments']) + ($net % $p['instalments']),   // fees.php: the remainder goes on the FIRST
        'percent' => (int) round($net * $p['percent'] / 100),
        'fixed' => min($net, $p['fixed_cents']),
        default => 0,
    };
    if ($cents <= 0) return $out;
    $reply = (string) ($d['expires_at'] ?? '') ?: mam_adm_offer_expiry_default($today, $h);
    $from = max(substr($reply, 0, 10), $today);
    $out['cents'] = $cents;
    $out['due'] = (new DateTimeImmutable($from))->modify('+' . $p['grace_days'] . ' days')->format('Y-m-d');
    $out['required'] = true;
    return $out;
}

/** "$150.00" from USD cents. */
function mam_adm_usd(int $cents): string { return '$' . number_format($cents / 100, 2); }

/**
 * Where the deposit stands for an application, from what was FROZEN on the
 * decision at the yes (never the policy now): required, cents, due, paid,
 * paid_at, ref, words. Before a yes, `required` is false.
 */
function mam_adm_deposit_state(array $h, ?array $d = null): array {
    $d = $d ?? mam_adm_decision((int) $h['id']);
    $cents = $d ? (int) ($d['deposit_cents'] ?? 0) : 0;
    $out = ['required' => $cents > 0, 'cents' => $cents, 'due' => $d['deposit_due'] ?? null, 'paid' => false, 'paid_at' => null, 'ref' => null,
            'words' => '', 'overdue' => false];
    if ($cents <= 0) return $out;
    $out['paid'] = !empty($d['deposit_paid_at']);
    $out['paid_at'] = $d['deposit_paid_at'] ?? null;
    $out['ref'] = $d['deposit_ref'] ?? null;
    $out['overdue'] = !$out['paid'] && !empty($out['due']) && mam_session_today() > (string) $out['due'];
    $out['words'] = $out['paid'] ? 'Deposit of ' . mam_adm_usd($cents) . ' paid' . ($out['ref'] ? ' (' . $out['ref'] . ')' : '') . '.'
        : 'Deposit of ' . mam_adm_usd($cents) . ' due' . (!empty($out['due']) ? ' by ' . mam_adm_date_words((string) $out['due']) : '') . '.';
    return $out;
}

/**
 * Freeze the deposit on the decision at the family's yes. Idempotent: a deposit
 * already frozen is kept. Returns the state.
 */
function mam_adm_deposit_freeze(int $id, ?string $today = null): array {
    $h = mam_adm_get($id);
    $d = $h ? mam_adm_decision($id) : null;
    if (!$h || !$d) return ['required' => false, 'cents' => 0];
    if ((int) ($d['deposit_cents'] ?? 0) <= 0) {
        $q = mam_adm_deposit_quote($h, $d, $today);
        if ($q['required']) {
            mam_db()->prepare('UPDATE admission_decisions SET deposit_cents = ?, deposit_due = ? WHERE id = ? AND deposit_cents IS NULL')
                ->execute([$q['cents'], $q['due'], (int) $d['id']]);
            mam_audit('admission_deposit_due', 'admission', $id, ['decision' => (int) $d['id'], 'cents' => $q['cents'], 'due' => $q['due'], 'mode' => $q['mode']]);
        }
    }
    return mam_adm_deposit_state($h, mam_adm_decision($id));
}

/** The deposit still owed on a year-round application (USD cents), or 0 — what /tuition and the office charge read. */
function mam_adm_deposit_owed_for_app(int $appId): int {
    try {
        $h = mam_adm_for_source('applications', $appId);
        if (!$h || (string) $h['stage'] !== 'offer_accepted') return 0;
        $s = mam_adm_deposit_state($h);
        return $s['required'] && !$s['paid'] ? (int) $s['cents'] : 0;
    } catch (Throwable $e) { return 0; }
}

/**
 * What the application's own charge (/tuition, and the office's "Tuition
 * (application)") asks for, in USD: the acceptance deposit while one is owed,
 * else the application's computed total, as before. ['usd', 'deposit' => bool].
 */
function mam_adm_application_charge(array $app): array {
    $owed = mam_adm_deposit_owed_for_app((int) $app['id']);
    if ($owed > 0) return ['usd' => $owed / 100, 'deposit' => true];
    return ['usd' => (float) ($app['total_usd'] ?? 0), 'deposit' => false];
}

/**
 * A tuition payment on the application settled (payments.php, before the
 * conversion runs): if it is the acceptance deposit, stamp it on the decision.
 * Never throws — a settled payment never fails over admissions.
 */
function mam_adm_deposit_record_payment(int $appId, string $payRef): void {
    try {
        $h = mam_adm_for_source('applications', $appId);
        $d = $h ? mam_adm_decision((int) $h['id']) : null;
        if (!$h || !$d || (int) ($d['deposit_cents'] ?? 0) <= 0 || !empty($d['deposit_paid_at'])) return;
        $st = mam_db()->prepare('UPDATE admission_decisions SET deposit_paid_at = ?, deposit_ref = ? WHERE id = ? AND deposit_paid_at IS NULL');
        $st->execute([date('Y-m-d H:i:s'), mb_substr($payRef, 0, 64), (int) $d['id']]);
        if ($st->rowCount() !== 1) return;
        mam_db_insert('admission_events', ['admission_id' => (int) $h['id'], 'from_stage' => $h['stage'], 'to_stage' => $h['stage'],
            'what' => 'deposit_paid', 'reason' => 'Acceptance deposit ' . mam_adm_usd((int) $d['deposit_cents']) . ' paid (' . $payRef . ')']);
        mam_audit('admission_deposit_paid', 'admission', (int) $h['id'], ['decision' => (int) $d['id'], 'ref' => $payRef, 'cents' => (int) $d['deposit_cents']]);
    } catch (Throwable $e) {
        mam_log('warn', 'admission_deposit_record_failed', ['app' => $appId, 'err' => $e->getMessage()]);
    }
}

/**
 * After a tuition payment on the application settled and the conversion ran:
 * the place-confirmed letter, when the policy issues it on payment and the
 * enrolment email did not already carry it. Its own notice, so it is queued
 * and retried. Never throws.
 */
function mam_adm_after_tuition_paid(int $appId): void {
    try {
        $h = mam_adm_for_source('applications', $appId);
        if (!$h || in_array((string) $h['stage'], ['closed', 'draft'], true) || !function_exists('mam_letter_confirm_on')) return;
        if (mam_letter_confirm_on() !== 'payment') return;
        $d = mam_adm_decision((int) $h['id']);
        if (!$d || (string) $d['outcome'] !== 'offer') return;
        if (mam_letter_for_decision((int) $h['id'], 'place_confirmed', (int) $d['id'])) return;
        mam_adm_notify((int) $h['id'], 'place_confirmed');
    } catch (Throwable $e) {
        mam_log('warn', 'admission_after_payment_failed', ['app' => $appId, 'err' => $e->getMessage()]);
    }
}

/**
 * The family said yes (mam_adm_record_response, after the answer is saved).
 * Year-round places only: freeze the deposit; with no deposit, enrol at once
 * when the card's Enrol is open (its blockers — an identity hold, an unpaid
 * registration fee — still stop it, and it waits for the office); otherwise send
 * the short acknowledgement with how to pay (no letter, unless the
 * place-confirmed letter is issued on acceptance). Never throws: the yes is saved.
 */
function mam_adm_on_accepted(int $id, ?int $by, string $via): array {
    $out = ['deposit' => null, 'enrolled' => false, 'notice' => null];
    try {
        $h = mam_adm_get($id);
        if (!$h || (string) $h['kind'] !== 'student') return $out;
        $out['deposit'] = $s = mam_adm_deposit_freeze($id);
        if (!$s['required'] && mam_adm_policy()['deposit'] === 'none') {
            $enrol = null;
            foreach (mam_adm_next_actions($id, $by)['actions'] as $a) if ($a['key'] === 'enrol') $enrol = $a;
            if ($enrol && $enrol['enabled']) {
                $c = mam_admission_convert($id, ['actor' => $by, 'via' => 'acceptance', 'invoice' => true]);
                $out['enrolled'] = (bool) $c['ok'];
                if ($c['ok']) return $out;   // the enrolment email says it, with the place-confirmed letter
            } else {
                mam_db_insert('admission_events', ['admission_id' => $id, 'from_stage' => $h['stage'], 'to_stage' => (string) mam_adm_get($id)['stage'],
                    'what' => 'enrol_waiting', 'reason' => 'Accepted; enrolment waits for: ' . ($enrol['blockers'][0]['text'] ?? 'the office')]);
            }
        }
        $out['notice'] = mam_adm_notify($id, 'offer_accepted');
    } catch (Throwable $e) {
        mam_log('warn', 'admission_on_accepted_failed', ['id' => $id, 'via' => $via, 'err' => $e->getMessage()]);
    }
    return $out;
}

/** A payment on the application that is still being made or checked (so a sweep must not close it), or null. */
function mam_adm_payment_in_flight(int $appId): ?string {
    $live = mam_db_row("SELECT reference FROM payments WHERE application_id = ? AND purpose = 'tuition' AND status IN ('pending','initiated','processing','pending_bank_transfer')
                         AND created_at >= ? ORDER BY id DESC LIMIT 1", [$appId, date('Y-m-d H:i:s', time() - 14 * 86400)]);
    if ($live) return (string) $live['reference'];
    $held = mam_db_row("SELECT p.reference FROM fee_transfer_claims c JOIN payments p ON p.id = c.payment_id
                         WHERE p.application_id = ? AND p.purpose = 'tuition' AND c.status = 'pending' LIMIT 1", [$appId]);
    return $held ? (string) $held['reference'] : null;
}

/**
 * The nightly sweep: an accepted offer whose deposit was not paid by its date
 * closes as "no deposit" (closed_reason expired, the decision's response
 * no_deposit) with a letter saying so. A payment still being made or checked
 * holds it open. Only a date frozen on the decision is acted on. Idempotent.
 */
function mam_adm_deposit_sweep(?string $today = null): int {
    $today = $today ?? mam_session_today();
    $n = 0;
    $rows = mam_db_all("SELECT a.id, a.source_id FROM admission_applications a JOIN admission_decisions d ON d.admission_id = a.id AND d.superseded_at IS NULL
                         WHERE a.kind = 'student' AND a.stage = 'offer_accepted' AND d.outcome = 'offer' AND d.deposit_cents > 0
                           AND d.deposit_paid_at IS NULL AND d.deposit_due IS NOT NULL AND d.deposit_due < ? ORDER BY a.id LIMIT 200", [$today]);
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        try {
            if (mam_adm_payment_in_flight((int) $r['source_id']) !== null) continue;
            $d = mam_adm_decision($id);
            mam_db_update('admission_decisions', ['response' => 'no_deposit', 'responded_at' => date('Y-m-d H:i:s'), 'response_via' => 'job'], ['id' => (int) $d['id']]);
            mam_adm_transition($id, 'closed', ['closed_reason' => 'expired', 'what' => 'deposit_lapsed', 'notify' => false,
                'reason' => 'The acceptance deposit was not paid by ' . mam_adm_date_words((string) $d['deposit_due'])]);
            mam_adm_notify($id, 'closed_no_deposit');
            mam_audit('admission_deposit_lapsed', 'admission', $id, ['decision' => (int) $d['id'], 'due' => $d['deposit_due']]);
            $n++;
        } catch (Throwable $e) {
            mam_log('warn', 'admission_deposit_sweep_failed', ['id' => $id, 'err' => $e->getMessage()]);
        }
    }
    return $n;
}

/* ── Two-person release ──────────────────────────────────────────────────── */

/** Every named, active admin who holds the `admissions` capability (the recovery identity names nobody). */
function mam_adm_admissions_holders(): array {
    $out = [];
    try {
        $rows = mam_db_all("SELECT DISTINCT u.id, u.name, u.email, u.role, u.admin_tier, u.status FROM users u LEFT JOIN user_roles r ON r.user_id = u.id
                             WHERE (u.role = 'admin' OR r.role = 'admin') AND COALESCE(u.status, 'active') = 'active' ORDER BY u.name, u.id");
    } catch (Throwable $e) { return []; }
    foreach ($rows as $u) {
        if (defined('MAM_RECOVERY_EMAIL') && strtolower((string) $u['email']) === strtolower(MAM_RECOVERY_EMAIL)) continue;
        if (!mam_admin_can($u, 'admissions')) continue;
        $out[(int) $u['id']] = ['id' => (int) $u['id'], 'name' => (string) $u['name']];
    }
    return array_values($out);
}

/**
 * May $by release decision $d? null = yes, else a refusal code:
 *   release_needs_person  the rule is on and no named person is releasing
 *   release_same_person   the releaser made the decision; someone else must
 *   release_no_second     ...and nobody else holds admissions, so nobody can
 * Never lets the decider through, whatever the office size.
 */
function mam_adm_release_check(array $d, ?int $by): ?string {
    if (!mam_adm_policy()['two_person']) return null;
    if (!$by) return 'release_needs_person';
    $decider = (int) ($d['decided_by'] ?? 0);
    if ($decider > 0 && $decider === $by) {
        $others = array_filter(mam_adm_admissions_holders(), static fn($x) => $x['id'] !== $by);
        return $others ? 'release_same_person' : 'release_no_second';
    }
    return null;
}

/* ── Scheduled release ───────────────────────────────────────────────────── */

/** "2026-12-03T09:00" (Lagos) → [UTC 'Y-m-d H:i:s', local 'Y-m-d H:i'], or null. */
function mam_adm_lagos_to_utc(string $local): ?array {
    $local = str_replace('T', ' ', trim($local));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $local)) return null;
    $tz = new DateTimeZone(defined('MAM_CALENDAR_TZ') ? MAM_CALENDAR_TZ : 'Africa/Lagos');
    $t = DateTimeImmutable::createFromFormat('Y-m-d H:i', $local, $tz);
    if (!$t || $t->format('Y-m-d H:i') !== $local) return null;
    return [$t->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $local];
}

/** "9:00, Thursday 3 December 2026 (Lagos)" from a local 'Y-m-d H:i'. */
function mam_adm_release_when_words(string $local): string {
    $ts = strtotime($local);
    return $ts === false ? $local : date('G:i, l j F Y', $ts) . ' (Lagos)';
}

/** The scheduled batch an application is waiting in, or null. */
function mam_adm_release_scheduled_for(int $admId): ?array {
    try {
        return mam_db_row("SELECT b.* FROM admission_release_items i JOIN admission_release_batches b ON b.id = i.batch_id
                            WHERE i.admission_id = ? AND i.outcome = 'pending' AND b.status IN ('scheduled','running') ORDER BY b.id DESC LIMIT 1", [$admId]) ?: null;
    } catch (Throwable $e) { return null; }
}

/**
 * Schedule a batch of held decisions to be released at a Lagos date and time.
 * All or nothing: every application must have a held, unreleased decision not
 * already scheduled, and the scheduler must be allowed to release each one (the
 * two-person rule is checked now, and again when it runs). Throws a code, or
 * schedule_refused:<sentences>. Audited; each application's history says so.
 */
function mam_adm_release_schedule(array $ids, string $localWhen, ?int $by, ?string $nowUtc = null): array {
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 200);
    if (!$ids) throw new RuntimeException('schedule_none');
    if (!$by) throw new RuntimeException('release_needs_person');
    $when = mam_adm_lagos_to_utc($localWhen);
    if (!$when) throw new RuntimeException('schedule_bad_time');
    $now = $nowUtc ?? gmdate('Y-m-d H:i:s');
    if ($when[0] <= $now) throw new RuntimeException('schedule_past');
    if ($when[0] > gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + 90 * 86400)) throw new RuntimeException('schedule_too_far');
    $items = []; $bad = [];
    foreach ($ids as $id) {
        $h = mam_adm_get($id);
        $d = $h ? mam_adm_decision($id) : null;
        $ref = $h['reference'] ?? '#' . $id;
        if (!$h || !$d || empty($d['held_at']) || !empty($d['released_at'])) { $bad[] = $ref . ': nothing held to release.'; continue; }
        if (mam_adm_release_scheduled_for($id)) { $bad[] = $ref . ': already scheduled.'; continue; }
        if (($why = mam_adm_release_check($d, $by)) !== null) { $bad[] = $ref . ': ' . mam_adm_act_refusal($why); continue; }
        $items[] = ['h' => $h, 'd' => $d];
    }
    if ($bad) throw new RuntimeException('schedule_refused:' . implode(' ', $bad));
    $db = mam_db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $bid = (int) mam_db_insert('admission_release_batches', ['run_at' => $when[0], 'run_at_local' => $when[1], 'status' => 'scheduled', 'created_by' => $by,
            'created_at' => date('Y-m-d H:i:s')]);
        foreach ($items as $x) {
            mam_db_insert('admission_release_items', ['batch_id' => $bid, 'admission_id' => (int) $x['h']['id'], 'decision_id' => (int) $x['d']['id'], 'outcome' => 'pending']);
            mam_db_insert('admission_events', ['admission_id' => (int) $x['h']['id'], 'from_stage' => $x['h']['stage'], 'to_stage' => $x['h']['stage'],
                'what' => 'release_scheduled', 'reason' => 'Release scheduled for ' . mam_adm_release_when_words($when[1]), 'actor_id' => $by]);
        }
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mam_audit('admission_release_scheduled', 'admission_release_batch', $bid, ['at' => $when[1], 'count' => count($items), 'by' => $by]);
    return ['batch_id' => $bid, 'count' => count($items), 'at' => $when[1], 'words' => mam_adm_release_when_words($when[1])];
}

/** Cancel a scheduled batch before it runs (compare-and-set: a batch already running or done is not touched). Audited. */
function mam_adm_release_cancel(int $batchId, ?int $by): array {
    $b = mam_db_row('SELECT * FROM admission_release_batches WHERE id = ?', [$batchId]);
    if (!$b) throw new RuntimeException('schedule_not_found');
    $st = mam_db()->prepare("UPDATE admission_release_batches SET status = 'cancelled', cancelled_by = ?, cancelled_at = ? WHERE id = ? AND status = 'scheduled'");
    $st->execute([$by, date('Y-m-d H:i:s'), $batchId]);
    if ($st->rowCount() !== 1) throw new RuntimeException('schedule_not_cancellable');
    mam_db()->prepare("UPDATE admission_release_items SET outcome = 'cancelled' WHERE batch_id = ? AND outcome = 'pending'")->execute([$batchId]);
    foreach (mam_db_all('SELECT admission_id FROM admission_release_items WHERE batch_id = ?', [$batchId]) as $i) {
        $h = mam_adm_get((int) $i['admission_id']);
        if ($h) mam_db_insert('admission_events', ['admission_id' => (int) $h['id'], 'from_stage' => $h['stage'], 'to_stage' => $h['stage'],
            'what' => 'release_unscheduled', 'reason' => 'The scheduled release was cancelled', 'actor_id' => $by]);
    }
    mam_audit('admission_release_cancelled', 'admission_release_batch', $batchId, ['by' => $by]);
    return ['ok' => true, 'count' => (int) (mam_db_row('SELECT COUNT(*) AS n FROM admission_release_items WHERE batch_id = ?', [$batchId])['n'] ?? 0)];
}

/**
 * The job runner's step: release every batch whose time has come. A batch is
 * claimed by compare-and-set (scheduled → running), so two runners never both
 * release it; each item is released through mam_adm_release() as the person who
 * scheduled it, and skipped — with the reason kept — when its decision has
 * changed or been released since. A batch left running by a crash is picked up
 * again after an hour; an item already released then counts as released.
 * Idempotent: a second run finds nothing to do.
 */
function mam_adm_release_due_run(?string $nowUtc = null): array {
    $now = $nowUtc ?? gmdate('Y-m-d H:i:s');
    $out = ['batches' => 0, 'released' => 0, 'skipped' => 0];
    $stale = gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') - 3600);
    foreach (mam_db_all("SELECT * FROM admission_release_batches WHERE (status = 'scheduled' AND run_at <= ?) OR (status = 'running' AND run_at <= ?) ORDER BY run_at, id LIMIT 20", [$now, $stale]) as $b) {
        if ((string) $b['status'] === 'scheduled') {
            $st = mam_db()->prepare("UPDATE admission_release_batches SET status = 'running' WHERE id = ? AND status = 'scheduled'");
            $st->execute([(int) $b['id']]);
            if ($st->rowCount() !== 1) continue;
        }
        $out['batches']++;
        $by = !empty($b['created_by']) ? (int) $b['created_by'] : null;
        $rel = 0; $skip = 0;
        foreach (mam_db_all("SELECT * FROM admission_release_items WHERE batch_id = ? AND outcome = 'pending' ORDER BY id", [(int) $b['id']]) as $it) {
            $msg = null; $ok = false;
            try {
                $d = mam_adm_decision((int) $it['admission_id']);
                if (!$d || (int) $d['id'] !== (int) $it['decision_id']) $msg = 'The decision changed after the release was scheduled.';
                elseif (!empty($d['released_at'])) { $ok = true; $msg = 'Already released.'; }
                elseif (empty($d['held_at'])) $msg = 'Nothing held to release.';
                else { $r = mam_adm_release((int) $it['admission_id'], $by, ['batch' => (int) $b['id']]); $ok = true; $msg = $r['message']; }
            } catch (Throwable $e) {
                $msg = mam_adm_act_refusal($e->getMessage());
            }
            mam_db_update('admission_release_items', ['outcome' => $ok ? 'released' : 'skipped', 'message' => mb_substr((string) $msg, 0, 400)], ['id' => (int) $it['id']]);
            $ok ? $rel++ : $skip++;
        }
        mam_db_update('admission_release_batches', ['status' => 'done', 'ran_at' => date('Y-m-d H:i:s'),
            'released' => (int) $b['released'] + $rel, 'skipped' => (int) $b['skipped'] + $skip], ['id' => (int) $b['id']]);
        mam_audit('admission_release_ran', 'admission_release_batch', (int) $b['id'], ['released' => $rel, 'skipped' => $skip, 'by' => $by]);
        $out['released'] += $rel; $out['skipped'] += $skip;
    }
    return $out;
}

/** Scheduled batches still to run (with their applications), and the last few that ran or were cancelled. Read-only. */
function mam_adm_release_batches(int $recent = 5): array {
    $load = static function (array $b): array {
        $b['items'] = mam_db_all('SELECT i.*, a.reference, a.applicant_name FROM admission_release_items i JOIN admission_applications a ON a.id = i.admission_id
                                   WHERE i.batch_id = ? ORDER BY i.id', [(int) $b['id']]);
        $b['by_name'] = !empty($b['created_by']) ? (string) (mam_db_row('SELECT name FROM users WHERE id = ?', [(int) $b['created_by']])['name'] ?? '') : '';
        $b['words'] = mam_adm_release_when_words((string) $b['run_at_local']);
        return $b;
    };
    try {
        return [
            'upcoming' => array_map($load, mam_db_all("SELECT * FROM admission_release_batches WHERE status IN ('scheduled','running') ORDER BY run_at, id LIMIT 50")),
            'recent' => array_map($load, mam_db_all("SELECT * FROM admission_release_batches WHERE status IN ('done','cancelled') ORDER BY id DESC LIMIT " . max(1, $recent))),
        ];
    } catch (Throwable $e) {
        return ['upcoming' => [], 'recent' => []];
    }
}
