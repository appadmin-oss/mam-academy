<?php
/**
 * MAM Academy — the office records an offline payment; a SECOND person checks it
 * (schema v116). NGG's offline-payment rule (membership-pay.php,
 * admin_membership_offline_record / _verify / _reject), ported onto MAM's v93
 * transfer claim rather than beside it.
 * ─────────────────────────────────────────────────────────────
 *
 * ── Why ─────────────────────────────────────────────────────────────────────
 * The owner took "Paid" off the admissions Decision card, because it provisioned
 * an account and an ID card on one person's word with no money on record. That
 * also took away the only way to say cash tuition had arrived. Before this file
 * the office had two other single-person paths, both still saying "money
 * arrived" on one person's word: `fee_payment_record` credited an invoice the
 * moment it was typed in, and `payment_confirm_bank` settled an application's
 * transfer on one tick. Both are retired from the console; this is the door.
 *
 * ── The shape ───────────────────────────────────────────────────────────────
 * RECORD (mam_fee_offline_record): a member of staff with `fees` types what
 * arrived — method (transfer, deposit, POS, cash), payer, bank (not for cash),
 * the reference (for cash: the number on the academy's paper cash receipt),
 * the date, the amount, the slip or a photo of the receipt, a note. It is a
 * PENDING claim in `fee_transfer_claims` (recorded_via 'office') and credits
 * nothing. The family is sent an ACKNOWLEDGEMENT — numbered MAM-ACK-…, and
 * saying in words that it is not a receipt.
 *
 * VERIFY (mam_fee_transfer_verify, fees.php — the one verify for every claim):
 * a DIFFERENT member of staff with `fees` — not the recorder, not the payer —
 * ticks that they saw the money arrive (statement, alert, the cash book) and
 * RETYPES the reference and the amount; the form never prints the recorded
 * figures beside the boxes. Claimed by compare-and-set, reverted if crediting
 * throws. Only then is it money, and a RECEIPT is issued (MAM-RCP-…).
 *
 * REJECT: a reason the family reads; the invoice (or the application charge)
 * stays owed.
 *
 * ── What a claim can be for ─────────────────────────────────────────────────
 *   a fee invoice      credited through mam_fee_payment_record(), up to what is
 *                      still owed (MAM invoices take part payments and plans).
 *   an application     the $5 registration fee (`booking_fee`) or the old
 *   charge             /tuition charge: a `payments` row, settled through
 *                      mam_payment_settle() — the one path the gateways use —
 *                      for exactly the amount the row expects. A /tuition charge
 *                      on an application already invoiced is refused: that money
 *                      goes on the invoice (the dual path, admission-convert.php).
 *
 * ── Once, ever ──────────────────────────────────────────────────────────────
 * The evidence file's hash and the reference are usable once. A reference that
 * was REJECTED may be recorded again only on purpose (`resubmit`) and with a
 * reason, and the verifier is shown that it was refused before.
 *
 * ── An office of one ────────────────────────────────────────────────────────
 * If only one person holds `fees`, nobody can verify what they record. That is
 * shown on the screen (mam_fee_second_check_state) and never resolved by letting
 * them check their own entry: who else holds `fees` is the owner's decision.
 */
declare(strict_types=1);

const MAM_OFFLINE_METHODS = ['transfer' => 'Bank transfer', 'deposit' => 'Bank deposit', 'pos' => 'POS / card terminal', 'cash' => 'Cash'];
/** What a verified offline method is credited as on an invoice (fee_payments.method). A deposit is money in the bank account. */
const MAM_OFFLINE_FEE_METHOD = ['transfer' => 'transfer', 'deposit' => 'transfer', 'pos' => 'pos', 'cash' => 'cash'];
/** A paper cash-receipt number can be four digits; a bank reference is longer (MAM_FEE_REF_MIN). */
const MAM_OFFLINE_CASH_REF_MIN = 4;
/** The application charges a claim may be for, and what the family calls them. */
const MAM_OFFLINE_APP_PURPOSES = ['booking_fee' => 'Registration fee', 'tuition' => 'Tuition (application)'];

/* ─────────────────────────────────────────────────────────────────────────────
   Who may check
   ───────────────────────────────────────────────────────────────────────────── */

/** Is this account the break-glass recovery identity? It names no person, so it can neither record nor check money. */
function mam_fee_offline_is_recovery(?int $userId): bool {
    if (!$userId) return false;
    $u = mam_db_row('SELECT email FROM users WHERE id = ?', [$userId]);
    return $u && strtolower((string) $u['email']) === strtolower(MAM_RECOVERY_EMAIL);
}

/** Every named, active admin who holds the `fees` capability. */
function mam_fee_fees_holders(): array {
    $out = [];
    $rows = mam_db_all("SELECT DISTINCT u.id, u.name, u.email, u.role, u.admin_tier, u.status FROM users u
                          LEFT JOIN user_roles r ON r.user_id = u.id
                         WHERE (u.role = 'admin' OR r.role = 'admin') AND COALESCE(u.status, 'active') = 'active'
                         ORDER BY u.name, u.id");
    foreach ($rows as $u) {
        if (strtolower((string) $u['email']) === strtolower(MAM_RECOVERY_EMAIL)) continue;
        if (!mam_admin_can($u, 'fees')) continue;
        $out[(int) $u['id']] = ['id' => (int) $u['id'], 'name' => (string) $u['name']];
    }
    return array_values($out);
}

/**
 * Can anybody check what $recorderId records? `possible` is false when nobody
 * other than the recorder holds `fees` — the screen says so in words, and the
 * verify still refuses the recorder.
 */
function mam_fee_second_check_state(?int $recorderId = null): array {
    $holders = mam_fee_fees_holders();
    $others = array_values(array_filter($holders, static fn($h) => $recorderId === null || $h['id'] !== $recorderId));
    return [
        'holders'  => count($holders),
        'names'    => array_column($holders, 'name'),
        'others'   => array_column($others, 'name'),
        // With no recorder named, a check needs two holders; with one, anybody else.
        'possible' => $recorderId === null ? count($holders) >= 2 : count($others) >= 1,
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Numbers: the acknowledgement and the receipt
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * Mint the next number in a series (MAM-ACK-2026-00001, MAM-RCP-2026-00001) by
 * compare-and-set on `fee_doc_series`. Never a count of rows, never reused.
 */
function mam_fee_doc_mint(string $kind): string {
    if (!in_array($kind, ['ACK', 'RCP'], true)) throw new InvalidArgumentException('bad_series');
    $year = substr(function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d'), 0, 4);
    $series = $kind . '-' . $year;
    for ($i = 0; $i < 12; $i++) {
        $r = mam_db_row('SELECT last_no FROM fee_doc_series WHERE series = ?', [$series]);
        if (!$r) {
            try { mam_db()->prepare('INSERT INTO fee_doc_series (series, last_no) VALUES (?, 0)')->execute([$series]); }
            catch (\Throwable $e) { if (!mam_db_is_unique_violation($e)) throw $e; }
            continue;
        }
        $n = (int) $r['last_no'];
        $st = mam_db()->prepare('UPDATE fee_doc_series SET last_no = ? WHERE series = ? AND last_no = ?');
        $st->execute([$n + 1, $series, $n]);
        if ($st->rowCount() === 1) return sprintf('MAM-%s-%s-%05d', $kind, $year, $n + 1);
    }
    throw new RuntimeException('number_busy');
}

/* ─────────────────────────────────────────────────────────────────────────────
   What a claim is for
   ───────────────────────────────────────────────────────────────────────────── */

/** The accounts that PAY an invoice: the child, every linked guardian, and the billing guardian. */
function mam_fee_offline_invoice_payers(array $inv): array {
    $ids = [(int) $inv['student_id']];
    if (!empty($inv['guardian_id'])) $ids[] = (int) $inv['guardian_id'];
    foreach (mam_db_all('SELECT parent_id FROM parent_links WHERE student_id = ?', [(int) $inv['student_id']]) as $p) $ids[] = (int) $p['parent_id'];
    return array_values(array_unique(array_filter($ids)));
}

/** The accounts that pay an application: any account made for the applicant (users.customer_id — never an email match). */
function mam_fee_offline_application_payers(array $app): array {
    if (empty($app['customer_id'])) return [];
    return array_map('intval', array_column(mam_db_all('SELECT id FROM users WHERE customer_id = ?', [(int) $app['customer_id']]), 'id'));
}

/** The accounts that pay a store order: any account made for its customer. */
function mam_fee_offline_order_payers(array $order): array {
    if (empty($order['customer_id'])) return [];
    return array_map('intval', array_column(mam_db_all('SELECT id FROM users WHERE customer_id = ?', [(int) $order['customer_id']]), 'id'));
}

/** Everybody who may not check a claim because it is their own money. */
function mam_fee_offline_payer_ids(array $c): array {
    $ids = [];
    if (!empty($c['parent_id'])) $ids[] = (int) $c['parent_id'];
    if (!empty($c['invoice_id'])) {
        $inv = mam_db_row('SELECT student_id, guardian_id FROM fee_invoices WHERE id = ?', [(int) $c['invoice_id']]);
        if ($inv) $ids = array_merge($ids, mam_fee_offline_invoice_payers($inv));
    } elseif (!empty($c['payment_id'])) {
        $p = mam_db_row('SELECT purpose, application_id, reference FROM payments WHERE id = ?', [(int) $c['payment_id']]);
        if ($p && (string) $p['purpose'] === 'store') {
            $o = mam_db_row('SELECT customer_id FROM store_orders WHERE reference = ?', [(string) $p['reference']]);
            if ($o) $ids = array_merge($ids, mam_fee_offline_order_payers($o));
        } elseif ($p) {
            $app = mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) $p['application_id']]);
            if ($app) $ids = array_merge($ids, mam_fee_offline_application_payers($app));
        }
    }
    return array_values(array_unique($ids));
}

/** The `payments` reference an application charge lives under (payment-init.php's rule). */
function mam_fee_offline_app_ref(array $app, string $purpose): string {
    return (string) $app['reference'] . ($purpose === 'booking_fee' ? '-BK' : '');
}

/**
 * An application charge the office may record money against, and exactly what
 * it expects: the waiting `payments` row's own amount when there is one, else
 * the price payment-init would charge (the Nigerian registration fee at the
 * desk; the application's tuition at today's rate). Throws a code otherwise.
 */
function mam_fee_offline_app_charge(int $appId, string $purpose): array {
    if (!isset(MAM_OFFLINE_APP_PURPOSES[$purpose])) throw new InvalidArgumentException('bad_purpose');
    $app = mam_db_row('SELECT * FROM applications WHERE id = ?', [$appId]);
    if (!$app) throw new RuntimeException('application_not_found');
    if (function_exists('mam_payment_target_closed')) {
        $why = mam_payment_target_closed(['purpose' => $purpose, 'application_id' => $appId]);
        if ($why !== null && !str_ends_with($why, '_not_found')) throw new RuntimeException('application_closed');
    }
    if ((string) ($app['status'] ?? '') === 'expired') throw new RuntimeException('application_closed');
    if ($purpose === 'booking_fee') {
        if (!empty($app['booking_fee_paid_at'])) throw new RuntimeException('already_paid');
        if (!empty($app['fee_waiver'])) throw new RuntimeException('fee_waived');
    } else {
        if (in_array((string) ($app['status'] ?? ''), ['paid', 'enrolled'], true)
            || mam_db_row("SELECT 1 AS x FROM payments WHERE application_id = ? AND purpose = 'tuition' AND status = 'succeeded' LIMIT 1", [$appId])) {
            throw new RuntimeException('already_paid');
        }
        // Converted with its own fee invoice: the invoice bills the tuition now.
        if (function_exists('mam_adm_tuition_invoice') && mam_adm_tuition_invoice($appId)) throw new RuntimeException('use_invoice');
    }
    $ref = mam_fee_offline_app_ref($app, $purpose);
    $pay = mam_db_row('SELECT * FROM payments WHERE reference = ?', [$ref]);
    if ($pay && (string) $pay['status'] === 'succeeded') throw new RuntimeException('already_paid');
    if ($pay && (string) $pay['status'] === 'refunded') throw new RuntimeException('application_closed');
    if ($pay) {
        $minor = (int) ($pay['amount_minor'] ?? 0) > 0 ? (int) $pay['amount_minor'] : mam_fee_to_minor((string) $pay['amount']);
        $cur = strtoupper((string) $pay['currency']);
        $usd = $pay['amount_usd_cents'] !== null ? (int) $pay['amount_usd_cents'] : null;
        $rate = $pay['fx_rate_usd_ngn'] !== null ? (float) $pay['fx_rate_usd_ngn'] : null;
    } else {
        $rate = function_exists('mam_usd_to_ngn_rate') ? mam_usd_to_ngn_rate(false) : 0.0;
        if ($purpose === 'booking_fee') {
            $tier = mam_booking_tier('NG');   // money handed over at the desk is naira at the Nigerian price
            $ngn = (int) $tier['amount_ngn'];
            $usd = mam_money_to_minor((float) $tier['amount_usd']);
        } else {
            // The acceptance deposit while one is owed (admission-policy.php), else the application's total.
            $totalUsd = function_exists('mam_adm_application_charge') ? (float) mam_adm_application_charge($app)['usd'] : (float) ($app['total_usd'] ?? 0);
            if ($totalUsd <= 0 || $rate <= 0) throw new RuntimeException('no_price');
            $ngn = (int) round($totalUsd * $rate);
            $usd = mam_money_to_minor($totalUsd);
        }
        if ($ngn <= 0) throw new RuntimeException('no_price');
        $minor = $ngn * 100;
        $cur = 'NGN';
    }
    return ['app' => $app, 'order' => null, 'purpose' => $purpose, 'reference' => $ref, 'payment' => $pay ?: null,
            'expected_minor' => $minor, 'currency' => $cur, 'usd_cents' => $usd, 'rate' => $rate,
            'from' => substr((string) $app['created_at'], 0, 10), 'payers' => mam_fee_offline_application_payers($app)];
}

/**
 * The same for a `payments` row the Ledger lists as waiting: an application's
 * (resolved as above, so the same refusals apply) or a store order's. A fee
 * invoice's online charge is never recorded here — that money goes on the invoice.
 */
function mam_fee_offline_payment_charge(int $paymentId): array {
    $p = mam_db_row('SELECT * FROM payments WHERE id = ?', [$paymentId]);
    if (!$p) throw new RuntimeException('payment_not_found');
    $purpose = (string) ($p['purpose'] ?? 'tuition');
    if ($purpose === 'fee') throw new RuntimeException('use_invoice');
    if ((string) $p['status'] === 'succeeded') throw new RuntimeException('already_paid');
    if ((string) $p['status'] === 'refunded') throw new RuntimeException('application_closed');
    if ($purpose !== 'store') {
        $ch = mam_fee_offline_app_charge((int) $p['application_id'], $purpose === 'booking_fee' ? 'booking_fee' : 'tuition');
        if (!$ch['payment'] || (int) $ch['payment']['id'] !== $paymentId) throw new RuntimeException('payment_not_found');
        return $ch;
    }
    $o = mam_db_row('SELECT * FROM store_orders WHERE reference = ?', [(string) $p['reference']]);
    if (!$o) throw new RuntimeException('payment_not_found');
    if (function_exists('mam_payment_target_closed') && mam_payment_target_closed($p) !== null) throw new RuntimeException('order_closed');
    $minor = (int) ($p['amount_minor'] ?? 0) > 0 ? (int) $p['amount_minor'] : mam_fee_to_minor((string) $p['amount']);
    return ['app' => null, 'order' => $o, 'purpose' => 'store', 'reference' => (string) $p['reference'], 'payment' => $p,
            'expected_minor' => $minor, 'currency' => strtoupper((string) $p['currency']),
            'usd_cents' => $p['amount_usd_cents'] !== null ? (int) $p['amount_usd_cents'] : null,
            'rate' => $p['fx_rate_usd_ngn'] !== null ? (float) $p['fx_rate_usd_ngn'] : null,
            'from' => substr((string) $o['created_at'], 0, 10), 'payers' => mam_fee_offline_order_payers($o)];
}

/** One line naming what a claim is for — the console's queue and the family's letters use it. */
function mam_fee_offline_label(array $c): string {
    if (!empty($c['invoice_id'])) {
        $i = mam_db_row('SELECT i.public_ref, i.term_label, u.name FROM fee_invoices i JOIN users u ON u.id = i.student_id WHERE i.id = ?', [(int) $c['invoice_id']]);
        return $i ? trim((string) $i['name'] . ' · ' . $i['public_ref'] . ' · ' . $i['term_label'], ' ·') : 'Invoice #' . (int) $c['invoice_id'];
    }
    $p = mam_db_row('SELECT p.purpose, p.reference AS pay_ref, a.reference, c.first_name, c.last_name FROM payments p
                       LEFT JOIN applications a ON a.id = p.application_id LEFT JOIN customers c ON c.id = a.customer_id WHERE p.id = ?', [(int) ($c['payment_id'] ?? 0)]);
    if (!$p) return 'Application payment #' . (int) ($c['payment_id'] ?? 0);
    if ((string) $p['purpose'] === 'store') {
        $o = mam_db_row('SELECT customer_name FROM store_orders WHERE reference = ?', [(string) $p['pay_ref']]);
        return trim((string) ($o['customer_name'] ?? '') . ' · Store order ' . (string) $p['pay_ref'], ' ·');
    }
    return trim(trim((string) $p['first_name'] . ' ' . (string) $p['last_name']) . ' · ' . (string) $p['reference'] . ' · '
        . (MAM_OFFLINE_APP_PURPOSES[(string) $p['purpose']] ?? (string) $p['purpose']), ' ·');
}

/* ─────────────────────────────────────────────────────────────────────────────
   Record
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * The office records money that arrived offline, as a claim a second person
 * checks. $in: invoice_id | payment_id (a waiting application or store charge)
 * | (application_id + purpose), method, payer_name,
 * bank_name, reference, paid_on, amount, evidence (a data: URL), note, resubmit.
 * Validates the whole claim before anything is written. Throws a code.
 *
 * @return array{claim_id:int, ack_no:string}
 */
function mam_fee_offline_record(array $in, ?int $actorId): array {
    $by = mam_fee_actor($actorId);
    if ($by === null || mam_fee_offline_is_recovery($by)) throw new RuntimeException('needs_named_person');

    // What it is for, and what that target will accept: an invoice, a waiting
    // `payments` row (the Ledger), or an application's charge by purpose.
    $invoiceId = (int) ($in['invoice_id'] ?? 0);
    $appId = (int) ($in['application_id'] ?? 0);
    $payId = (int) ($in['payment_id'] ?? 0);
    if ((int) ($invoiceId > 0) + (int) ($appId > 0 || $payId > 0) !== 1) throw new InvalidArgumentException('bad_target');
    if ($invoiceId > 0) {
        $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
        if (!$inv) throw new RuntimeException('invoice_not_found');
        if (!in_array($inv['status'], ['issued', 'part_paid'], true)) throw new RuntimeException($inv['status'] === 'draft' ? 'not_issued' : 'not_payable');
        $due = (int) $inv['total_minor'] - (int) $inv['paid_minor'];
        if ($due <= 0) throw new RuntimeException('nothing_owing');
        if (in_array($by, mam_fee_offline_invoice_payers($inv), true)) throw new RuntimeException('own_account');
        if (mam_db_row("SELECT id FROM fee_transfer_claims WHERE invoice_id = ? AND status = 'pending' LIMIT 1", [$invoiceId])) throw new RuntimeException('claim_pending');
        $currency = (string) $inv['currency'];
        $from = (string) ($inv['issued_on'] ?: substr((string) $inv['created_at'], 0, 10));
        $charge = null;
    } else {
        $charge = $payId > 0 ? mam_fee_offline_payment_charge($payId) : mam_fee_offline_app_charge($appId, (string) ($in['purpose'] ?? ''));
        if (in_array($by, $charge['payers'], true)) throw new RuntimeException('own_account');
        if ($charge['payment'] && mam_db_row("SELECT id FROM fee_transfer_claims WHERE payment_id = ? AND status = 'pending' LIMIT 1", [(int) $charge['payment']['id']])) {
            throw new RuntimeException('claim_pending');
        }
        $currency = (string) $charge['currency'];
        $from = (string) $charge['from'];
    }

    $method = (string) ($in['method'] ?? '');
    if (!isset(MAM_OFFLINE_METHODS[$method])) throw new InvalidArgumentException('bad_method');
    $amt = mam_fee_to_minor(trim((string) ($in['amount'] ?? '')));
    if ($amt <= 0) throw new InvalidArgumentException('bad_amount');
    if ($charge === null && $amt > $due) throw new RuntimeException('more_than_due');
    // An application charge is paid in one piece, the amount it expects — no part
    // payments to unpick (NGG's rule for its joining invoice).
    if ($charge !== null && $amt !== (int) $charge['expected_minor']) throw new InvalidArgumentException('amount_not_expected');
    $payer = trim((string) ($in['payer_name'] ?? ''));
    if (mb_strlen($payer) < 3 || mb_strlen($payer) > 160) throw new InvalidArgumentException('payer_required');
    $bank = mb_substr(trim((string) ($in['bank_name'] ?? '')), 0, 120);
    if ($method !== 'cash' && mb_strlen($bank) < 2) throw new InvalidArgumentException('bank_required');
    if ($method === 'cash') $bank = '';
    $ref = mb_substr(trim((string) ($in['reference'] ?? '')), 0, 120);
    $key = mam_fee_ref_key($ref);
    if (strlen($key) < ($method === 'cash' ? MAM_OFFLINE_CASH_REF_MIN : MAM_FEE_REF_MIN)) {
        throw new InvalidArgumentException($method === 'cash' ? 'cash_receipt_required' : 'reference_required');
    }
    $on = trim((string) ($in['paid_on'] ?? ''));
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $on, $dm) || !checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) throw new InvalidArgumentException('bad_date');
    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    if ($on > date('Y-m-d', strtotime($today . ' +1 day'))) throw new InvalidArgumentException('date_in_future');
    if ($from !== '' && $on < date('Y-m-d', strtotime($from . ' -1 day'))) throw new InvalidArgumentException($charge === null ? 'date_before_invoice' : 'date_before_application');
    $ev = mam_fee_evidence_decode((string) ($in['evidence'] ?? ''));
    if (empty($ev['ok'])) throw new InvalidArgumentException((string) $ev['error']);
    $note = trim((string) ($in['note'] ?? ''));

    // Once, ever: the evidence file and the reference.
    $auditOn = $charge === null ? ['fee_invoice', $invoiceId]
        : ($charge['app'] ? ['application', (int) $charge['app']['id']] : ['payment', (int) $charge['payment']['id']]);
    if (mam_db_row('SELECT id FROM fee_transfer_claims WHERE evidence_sha256 = ? LIMIT 1', [$ev['sha']])) {
        mam_audit('fee_offline_reused_evidence', $auditOn[0], $auditOn[1], ['by' => $by]);
        throw new RuntimeException('evidence_reused');
    }
    $rej = mam_db_row("SELECT id, reject_reason FROM fee_transfer_claims WHERE reference_key = ? AND status = 'rejected' ORDER BY id DESC LIMIT 1", [$key]);
    if ($rej && empty($in['resubmit'])) {
        mam_audit('fee_offline_rejected_reference', $auditOn[0], $auditOn[1], ['by' => $by, 'ref' => $ref, 'rejected' => (int) $rej['id']]);
        throw new RuntimeException('reference_rejected');
    }
    if ($rej && mb_strlen($note) < MAM_FEE_REASON_MIN) throw new InvalidArgumentException('note_required');
    if (mam_fee_reference_used($ref)) {
        mam_audit('fee_offline_reused_reference', $auditOn[0], $auditOn[1], ['by' => $by, 'ref' => $ref]);
        throw new RuntimeException('reference_reused');
    }

    // Written: the file, the application's charge row (made, or switched to
    // offline so the card sweep leaves it), the claim, its acknowledgement.
    $file = $ev['sha'] . '.' . MAM_FEE_EVIDENCE_TYPES[$ev['type']];
    if (@file_put_contents(mam_fee_evidence_dir() . '/' . $file, $ev['bytes']) === false) throw new RuntimeException('evidence_not_saved');
    $paymentId = null;
    if ($charge !== null) $paymentId = mam_fee_offline_open_charge($charge, $method);

    $id = mam_db_insert('fee_transfer_claims', [
        'invoice_id' => $charge === null ? $invoiceId : null, 'payment_id' => $paymentId,
        'parent_id' => null, 'method' => $method, 'recorded_via' => 'office', 'recorded_by' => $by,
        'amount_minor' => $amt, 'currency' => $currency,
        'payer_name' => $payer, 'bank_name' => $bank, 'reference' => $ref, 'reference_key' => $key, 'paid_on' => $on,
        'evidence_sha256' => $ev['sha'], 'evidence_file' => $file, 'evidence_type' => $ev['type'], 'evidence_bytes' => strlen($ev['bytes']),
        'note' => $note !== '' ? mb_substr($note, 0, 500) : null, 'resubmit_of' => $rej ? (int) $rej['id'] : null,
        'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $ack = mam_fee_doc_mint('ACK');
    mam_db_update('fee_transfer_claims', ['ack_no' => $ack], ['id' => $id]);
    mam_audit('fee_offline_record', $auditOn[0], $auditOn[1], ['claim' => $id, 'ack' => $ack, 'minor' => $amt, 'currency' => $currency,
        'method' => $method, 'ref' => $ref, 'by' => $by, 'evidence' => $ev['sha'], 'resubmit_of' => $rej ? (int) $rej['id'] : null]);
    mam_fee_offline_ack_send($id);
    return ['claim_id' => $id, 'ack_no' => $ack];
}

/**
 * The `payments` row an application claim settles: the waiting one, switched to
 * the offline method (as payment-init does when a family switches to bank), or a
 * new one at the price mam_fee_offline_app_charge() worked out.
 */
function mam_fee_offline_open_charge(array $charge, string $method): int {
    $bank = in_array($method, ['transfer', 'deposit'], true);
    $provider = $bank ? 'bank' : 'office';
    $status = $bank ? 'pending_bank_transfer' : 'pending';
    if ($charge['payment']) {
        mam_db_update('payments', ['provider' => $provider, 'status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => (int) $charge['payment']['id']]);
        return (int) $charge['payment']['id'];
    }
    if (!$charge['app']) throw new RuntimeException('payment_not_found');
    $minor = (int) $charge['expected_minor'];
    return (int) mam_db_insert('payments', [
        'application_id' => (int) $charge['app']['id'], 'reference' => (string) $charge['reference'],
        'provider' => $provider, 'purpose' => (string) $charge['purpose'], 'status' => $status,
        'amount' => $minor / 100, 'currency' => (string) $charge['currency'], 'amount_minor' => $minor,
        'amount_usd_cents' => $charge['usd_cents'], 'fx_rate_usd_ngn' => $charge['rate'] ?: null, 'fx_backfilled' => 0,
    ]);
}

/**
 * Verify's crediting step for an application claim: the ONE settlement path the
 * gateways and the old bank confirmation use. Throws when nothing was credited,
 * so the caller reverts the claim to pending.
 */
function mam_fee_offline_settle_charge(array $c, int $by): int {
    $p = mam_db_row('SELECT * FROM payments WHERE id = ?', [(int) $c['payment_id']]);
    if (!$p) throw new RuntimeException('payment_not_found');
    if ((string) $p['status'] === 'succeeded') throw new RuntimeException('already_paid');
    if ((string) $p['status'] === 'refunded') throw new RuntimeException('application_closed');
    $minor = (int) ($p['amount_minor'] ?? 0) > 0 ? (int) $p['amount_minor'] : mam_fee_to_minor((string) $p['amount']);
    if ($minor !== (int) $c['amount_minor']) throw new RuntimeException('amount_changed');
    $raw = mam_payment_response_merge($p['provider_response'] ?? null, ['offline' => [
        'claim' => (int) $c['id'], 'method' => (string) $c['method'], 'reference' => (string) $c['reference'],
        'paid_on' => (string) $c['paid_on'], 'recorded_by' => $c['recorded_by'] !== null ? (int) $c['recorded_by'] : null,
        'verified_by' => $by, 'at' => date('c'),
    ]]);
    $s = mam_payment_settle($p, null, $raw, (string) $c['reference']);
    if (empty($s['ok'])) throw new RuntimeException('settle_failed');
    if (!empty($s['already'])) throw new RuntimeException('already_paid');
    return (int) $p['id'];
}

/* ─────────────────────────────────────────────────────────────────────────────
   What the family is sent: an acknowledgement, then a receipt
   ───────────────────────────────────────────────────────────────────────────── */

/** Who a claim's letters go to: the guardian who reported it, the billing guardian, an adult self-payer, or the application's contact. */
function mam_fee_offline_family_to(array $c): ?array {
    if (!empty($c['parent_id'])) {
        $g = mam_db_row('SELECT name, email FROM users WHERE id = ?', [(int) $c['parent_id']]);
        $sid = !empty($c['invoice_id']) ? (int) (mam_db_row('SELECT student_id FROM fee_invoices WHERE id = ?', [(int) $c['invoice_id']])['student_id'] ?? 0) : 0;
        if ($g) return ['email' => (string) $g['email'], 'greet' => trim(explode(' ', (string) $g['name'])[0] ?? '') ?: 'there',
                        'self' => $sid > 0 && mam_fee_payer_relationship((int) $c['parent_id'], $sid) === 'self'];
    }
    if (!empty($c['invoice_id'])) {
        $inv = mam_db_row('SELECT student_id, guardian_id FROM fee_invoices WHERE id = ?', [(int) $c['invoice_id']]);
        if (!$inv) return null;
        $uid = !empty($inv['guardian_id']) ? (int) $inv['guardian_id']
            : (function_exists('mam_fee_student_self_pays') && mam_fee_student_self_pays((int) $inv['student_id']) ? (int) $inv['student_id'] : 0);
        $u = $uid ? mam_db_row('SELECT name, email FROM users WHERE id = ?', [$uid]) : null;
        // 'self': an adult learner is their own payer (the invoice names them), so
        // a letter must not talk about "the child".
        return $u ? ['email' => (string) $u['email'], 'greet' => trim(explode(' ', (string) $u['name'])[0] ?? '') ?: 'there',
                     'self' => mam_fee_payer_relationship($uid, (int) $inv['student_id']) === 'self'] : null;
    }
    $p = mam_db_row('SELECT purpose, reference FROM payments WHERE id = ?', [(int) ($c['payment_id'] ?? 0)]);
    if ($p && (string) $p['purpose'] === 'store') {
        $o = mam_db_row('SELECT customer_name, customer_email FROM store_orders WHERE reference = ?', [(string) $p['reference']]);
        return $o ? ['email' => (string) $o['customer_email'], 'greet' => trim(explode(' ', (string) $o['customer_name'])[0] ?? '') ?: 'there', 'self' => true] : null;
    }
    $app = mam_db_row('SELECT a.* FROM payments p JOIN applications a ON a.id = p.application_id WHERE p.id = ?', [(int) ($c['payment_id'] ?? 0)]);
    if (!$app || !function_exists('mam_application_contact')) return null;
    $to = mam_application_contact($app);
    return !empty($to['email']) ? ['email' => (string) $to['email'], 'greet' => (string) ($to['greet'] ?: 'there'), 'self' => empty($to['guardian'])] : null;
}

/** The facts a letter about a claim states, escaped by the caller. */
function mam_fee_offline_facts(array $c): array {
    return [
        'Amount'      => mam_fee_display((int) $c['amount_minor'], (string) $c['currency']),
        'Paid by'     => (MAM_OFFLINE_METHODS[(string) ($c['method'] ?? 'transfer')] ?? 'Bank transfer') . ((string) $c['bank_name'] !== '' ? ' · ' . $c['bank_name'] : ''),
        'Paid on'     => (string) $c['paid_on'],
        ((string) ($c['method'] ?? '') === 'cash' ? 'Cash receipt no.' : 'Reference') => (string) $c['reference'],
        'Towards'     => mam_fee_offline_label($c),
        'Paid in by'  => (string) $c['payer_name'],
    ];
}

/** A letter's facts as a small table — every value escaped. */
function mam_fee_offline_facts_html(array $facts): string {
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $rows = '';
    foreach ($facts as $k => $v) {
        $rows .= "<tr><td style='padding:4px 12px 4px 0;color:#7A6450;font-size:13px'>" . $h($k) . "</td><td style='padding:4px 0;color:#1A120B;font-size:14px'><strong>" . $h($v) . '</strong></td></tr>';
    }
    return "<table role='presentation' style='border-collapse:collapse;margin:8px 0 14px'>" . $rows . '</table>';
}

/**
 * The ACKNOWLEDGEMENT: the office has recorded money the family handed over or
 * sent, and a second person has yet to check it. Numbered, and NOT a receipt —
 * it says so twice. Best-effort; the claim is the record.
 */
function mam_fee_offline_ack_send(int $claimId): void {
    $c = mam_db_row('SELECT * FROM fee_transfer_claims WHERE id = ?', [$claimId]);
    if (!$c || (string) $c['recorded_via'] !== 'office') return;
    $to = mam_fee_offline_family_to($c);
    if (!$to || !filter_var($to['email'], FILTER_VALIDATE_EMAIL)) return;
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $cash = (string) $c['method'] === 'cash';
    $inner = "<h2 style='font-family:Georgia,serif;margin:0 0 6px;font-size:22px;color:#1A120B'>Payment recorded — this is not a receipt</h2>"
        . "<p style='color:#7A6450;font-size:13px;margin:0 0 12px'>Acknowledgement " . $h($c['ack_no']) . '</p>'
        . "<p style='color:#4A3624;font-size:15px'>Hi " . $h($to['greet']) . ' — the academy office has recorded this payment:</p>'
        . mam_fee_offline_facts_html(mam_fee_offline_facts($c))
        . "<p style='color:#4A3624;font-size:15px'><strong>It is not on the account yet.</strong> A second member of staff checks it against "
        . ($cash ? 'the cash book' : 'the bank statement') . ', and then we send your receipt with its own number. Keep this acknowledgement until then.</p>';
    $html = mam_email_layout(['header' => 'MAM ACADEMY', 'preheader' => 'Payment recorded: we will send the receipt once it is checked.',
        'reason' => 'You received this because a payment was recorded for you at the MAM Academy office.', 'body' => $inner]);
    mam_send($to['email'], 'Acknowledgement ' . (string) $c['ack_no'] . ': payment recorded, receipt to follow', $html, 'fee_acknowledgement', true);
}

/* ─────────────────────────────────────────────────────────────────────────────
   The console's queue
   ───────────────────────────────────────────────────────────────────────────── */

/** Every claim waiting for a check, oldest first, with what the console prints beside it — never the figures the verifier must retype. */
function mam_fee_offline_queue(int $limit = 100): array {
    $out = [];
    foreach (mam_db_all("SELECT c.*, r.name AS recorded_by_name FROM fee_transfer_claims c
                           LEFT JOIN users r ON r.id = c.recorded_by
                          WHERE c.status = 'pending' ORDER BY c.created_at, c.id LIMIT " . max(1, min(500, $limit))) as $c) {
        $prior = $c['resubmit_of'] ? mam_db_row('SELECT reject_reason FROM fee_transfer_claims WHERE id = ?', [(int) $c['resubmit_of']]) : null;
        $out[] = [
            'id' => (int) $c['id'], 'invoice_id' => $c['invoice_id'] !== null ? (int) $c['invoice_id'] : null,
            'payment_id' => $c['payment_id'] !== null ? (int) $c['payment_id'] : null,
            'method' => (string) $c['method'], 'method_label' => MAM_OFFLINE_METHODS[(string) $c['method']] ?? (string) $c['method'],
            'via' => (string) $c['recorded_via'], 'recorded_by' => $c['recorded_by'] !== null ? (int) $c['recorded_by'] : null,
            'recorded_by_name' => $c['recorded_by_name'], 'label' => mam_fee_offline_label($c), 'currency' => (string) $c['currency'],
            'payer_name' => (string) $c['payer_name'], 'bank_name' => (string) $c['bank_name'], 'paid_on' => (string) $c['paid_on'],
            'ack_no' => $c['ack_no'], 'note' => $c['note'], 'evidence_type' => (string) $c['evidence_type'],
            'resubmit_of' => $c['resubmit_of'] !== null ? (int) $c['resubmit_of'] : null, 'prior_reason' => $prior['reject_reason'] ?? null,
            'created_at' => (string) $c['created_at'], 'payer_ids' => mam_fee_offline_payer_ids($c),
        ];
    }
    return $out;
}

/** May $actorId check this queued claim? null when yes, else the sentence the screen shows instead of the form. */
function mam_fee_offline_check_refusal(array $q, ?int $actorId): ?string {
    if ($actorId !== null && $q['recorded_by'] !== null && $q['recorded_by'] === $actorId) {
        return 'You recorded this payment, so somebody else with the Fees permission checks it.';
    }
    if ($actorId !== null && in_array($actorId, $q['payer_ids'] ?? [], true)) return 'This is your own family\'s money, so somebody else checks it.';
    if ($actorId !== null && mam_fee_offline_is_recovery($actorId)) return 'The recovery login names no person, so it cannot check money.';
    return null;
}
