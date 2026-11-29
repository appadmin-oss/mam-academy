<?php
/**
 * Money that arrived offline is RECORDED by one member of staff and CHECKED by
 * another (offline-payments.php, schema v116) — NGG's offline-payment rule
 * (admin_membership_offline_record / _verify / _reject), on MAM's v93 claim.
 *
 * Pinned here: what a record must carry (and cash needing no bank), the
 * evidence and the reference usable once ever, a rejected reference only on
 * purpose with a reason, the second person (never the recorder, never the
 * payer, never the recovery login), the retyped figures, the revert when
 * crediting throws, reject, the acknowledgement that is not a receipt and the
 * numbered receipt that follows, the application charges ($5 registration fee,
 * the old /tuition charge, a store order's transfer) settling through the one
 * path, and an office of one shown honestly.
 */
declare(strict_types=1);

$OP_png = static function (int $seed): string {
    $im = imagecreatetruecolor(300, 300);
    imagefilledrectangle($im, 0, 0, 299, 299, imagecolorallocate($im, 40 + $seed % 200, 90, 160));
    imagestring($im, 5, 12, 12, 'offline ' . $seed, imagecolorallocate($im, 255, 255, 255));
    ob_start(); imagepng($im); $b = (string) ob_get_clean(); imagedestroy($im);
    return 'data:image/png;base64,' . base64_encode($b);
};
$OP_err = static function (callable $fn): string { try { $fn(); return 'none'; } catch (\Throwable $e) { return $e->getMessage(); } };
$OP_sfx = bin2hex(random_bytes(3));
$OP_mail = static fn(string $ctx, string $to) => mam_db_all('SELECT subject, body FROM mail_log WHERE context = ? AND to_email = ? ORDER BY id', [$ctx, $to]);

$OP_rec  = mam_db_insert('users', ['name' => 'Rita Recorder', 'email' => "op-rec-$OP_sfx@test.local", 'role' => 'admin', 'password_hash' => 'x', 'status' => 'active']);
$OP_chk  = mam_db_insert('users', ['name' => 'Chidi Checker', 'email' => "op-chk-$OP_sfx@test.local", 'role' => 'admin', 'password_hash' => 'x', 'status' => 'active']);
$OP_mgr  = mam_db_insert('users', ['name' => 'Manny Manager', 'email' => "op-mgr-$OP_sfx@test.local", 'role' => 'admin', 'admin_tier' => 'manager', 'password_hash' => 'x', 'status' => 'active']);
$OP_stu  = mam_db_insert('users', ['name' => 'Desk Kid', 'email' => "op-kid-$OP_sfx@test.local", 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$OP_gEmail = "op-guardian-$OP_sfx@test.local";
$OP_par  = (int) mam_parent_link($OP_gEmail, $OP_stu)['parent_id'];

$OP_inv = mam_fee_invoice_open($OP_stu, $OP_par, $OP_rec, ['term_label' => 'Desk term', 'currency' => 'NGN']);
mam_fee_line_add($OP_inv, 'tuition', 'Piano, Grade 2', '90000', 1);
mam_fee_invoice_issue($OP_inv, $OP_rec, '2027-02-01');
$OP_issued = (string) mam_db_row('SELECT issued_on FROM fee_invoices WHERE id = ?', [$OP_inv])['issued_on'];
$OP_cash = ['invoice_id' => $OP_inv, 'method' => 'cash', 'payer_name' => 'Mrs Desk', 'reference' => 'CR-0042',
            'paid_on' => $OP_issued, 'amount' => '30000', 'note' => ''];
$OP_claim = static fn(int $id) => mam_db_row('SELECT * FROM fee_transfer_claims WHERE id = ?', [$id]);
$OP_paid = static fn(int $inv) => (int) mam_db_row('SELECT paid_minor FROM fee_invoices WHERE id = ?', [$inv])['paid_minor'];

t_group('offline payments — what a record must carry');

t_eq($OP_err(fn() => mam_fee_offline_record(['method' => 'cheque'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'bad_method', 'only transfer, deposit, POS or cash');
t_eq($OP_err(fn() => mam_fee_offline_record(['payer_name' => 'Al'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'payer_required', 'the payer is named');
t_eq($OP_err(fn() => mam_fee_offline_record(['method' => 'transfer', 'reference' => 'GTB-778899'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'bank_required',
    'a transfer names the bank the money went through');
t_eq($OP_err(fn() => mam_fee_offline_record(['reference' => '42'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'cash_receipt_required',
    'cash carries the number of the academy\'s paper cash receipt');
t_eq($OP_err(fn() => mam_fee_offline_record(['method' => 'pos', 'bank_name' => 'Zenith', 'reference' => 'POS1'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'reference_required',
    'a bank-side reference is longer than a cash-book number');
t_eq($OP_err(fn() => mam_fee_offline_record(['paid_on' => '2099-01-01'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'date_in_future', 'not dated in the future');
t_eq($OP_err(fn() => mam_fee_offline_record(['paid_on' => date('Y-m-d', strtotime($OP_issued . ' -20 days'))] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)),
    'date_before_invoice', 'nor before the invoice existed');
t_eq($OP_err(fn() => mam_fee_offline_record(['amount' => '90000.01'] + $OP_cash + ['evidence' => $OP_png(1)], $OP_rec)), 'more_than_due', 'never more than is owed');
t_eq($OP_err(fn() => mam_fee_offline_record($OP_cash + ['evidence' => ''], $OP_rec)), 'evidence_required', 'evidence is required — the slip or a photo of the receipt');
t_eq($OP_err(fn() => mam_fee_offline_record($OP_cash + ['evidence' => 'data:image/png;base64,' . base64_encode('<?php echo 1;')], $OP_rec)), 'evidence_type',
    'and its BYTES decide its type');
t_eq($OP_err(fn() => mam_fee_offline_record($OP_cash + ['evidence' => $OP_png(1)], $OP_par)), 'own_account', 'nobody records money for their own family');
$OP_bg = mam_db_row('SELECT id FROM users WHERE email = ?', [MAM_RECOVERY_EMAIL]);
$OP_bgId = $OP_bg ? (int) $OP_bg['id'] : (int) mam_db_insert('users', ['name' => 'Break glass', 'email' => MAM_RECOVERY_EMAIL, 'role' => 'admin', 'password_hash' => 'x', 'status' => 'system']);
t_eq($OP_err(fn() => mam_fee_offline_record($OP_cash + ['evidence' => $OP_png(1)], $OP_bgId)), 'needs_named_person', 'the recovery login names no person, so it records nothing');
t_eq($OP_paid($OP_inv), 0, 'and every refusal wrote nothing');

t_group('offline payments — recorded is a claim, and the family gets an acknowledgement');

$OP_slip = $OP_png(2);
$OP_r1 = mam_fee_offline_record($OP_cash + ['evidence' => $OP_slip], $OP_rec);
$OP_c1 = $OP_claim($OP_r1['claim_id']);
t_ok($OP_c1['status'] === 'pending' && $OP_c1['recorded_via'] === 'office' && (int) $OP_c1['recorded_by'] === $OP_rec && $OP_c1['method'] === 'cash',
    'cash at the desk is a PENDING claim, recorded by the office, by whom');
t_eq((string) $OP_c1['bank_name'], '', 'cash carries no bank');
t_eq($OP_paid($OP_inv), 0, 'nothing is credited on one person\'s word');
t_ok((bool) preg_match('/^MAM-ACK-\d{4}-\d{5}$/', (string) $OP_r1['ack_no']), 'it has a numbered acknowledgement (' . $OP_r1['ack_no'] . ')');
t_eq($OP_c1['receipt_no'], null, 'and no receipt number');
$OP_ack = $OP_mail('fee_acknowledgement', $OP_gEmail);
t_eq(count($OP_ack), 1, 'the billing guardian is sent the acknowledgement');
t_ok(str_contains($OP_ack[0]['subject'], $OP_r1['ack_no']) && str_contains($OP_ack[0]['body'], 'not a receipt') && !preg_match('/MAM-RCP-/', $OP_ack[0]['body']),
    'which says it is NOT a receipt and carries no receipt number');
t_eq(count($OP_mail('fee_receipt', $OP_gEmail)), 0, 'no receipt has gone out');
t_eq($OP_err(fn() => mam_fee_offline_record(['reference' => 'CR-0043'] + $OP_cash + ['evidence' => $OP_png(3)], $OP_chk)), 'claim_pending', 'one claim at a time per invoice');
$OP_st = mam_fee_statement($OP_par, $OP_stu);
$OP_fc = $OP_st['invoices'][0]['claims'][0] ?? [];
t_ok(!empty($OP_fc['office']) && ($OP_fc['method'] ?? '') === 'cash' && ($OP_fc['ack_no'] ?? '') === $OP_r1['ack_no'] && ($OP_fc['status'] ?? '') === 'pending',
    'the family portal shows it as cash recorded at the office, waiting, with the acknowledgement number');

t_group('offline payments — a SECOND person checks it, retyping the figures');

t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', '30000', true, $OP_rec)), 'needs_second_person', 'the recorder cannot check their own entry');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', '30000', true, $OP_par)), 'own_account', 'nor can the family whose money it is');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', '30000', true, $OP_bgId)), 'needs_named_person', 'nor the recovery login');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', '30000', false, $OP_chk)), 'not_checked', 'the checker ticks that the money arrived');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0024', '30000', true, $OP_chk)), 'reference_mismatch', 'a retyped number that differs is refused');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', '3000', true, $OP_chk)), 'amount_mismatch', 'so is an amount that differs');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', 'thirty', true, $OP_chk)), 'amount_mismatch', 'and an amount that is not a number');
t_eq($OP_claim($OP_r1['claim_id'])['status'], 'pending', 'every refusal leaves it waiting');
$OP_fp = mam_fee_transfer_verify($OP_r1['claim_id'], 'cr 0042', '30,000.00', true, $OP_chk);
$OP_c1 = $OP_claim($OP_r1['claim_id']);
t_ok($OP_c1['status'] === 'verified' && (int) $OP_c1['decided_by'] === $OP_chk && (int) $OP_c1['fee_payment_id'] === $OP_fp, 'checked by the second person, and credited');
t_eq($OP_paid($OP_inv), 3000000, 'the invoice now shows ₦30,000 paid');
t_eq(mam_db_row('SELECT method FROM fee_payments WHERE id = ?', [$OP_fp])['method'], 'cash', 'as cash');
t_ok((bool) preg_match('/^MAM-RCP-\d{4}-\d{5}$/', (string) $OP_c1['receipt_no']), 'a numbered RECEIPT is issued only now (' . $OP_c1['receipt_no'] . ')');
$OP_rcp = $OP_mail('fee_receipt', $OP_gEmail);
t_ok(count($OP_rcp) === 1 && str_contains($OP_rcp[0]['subject'], (string) $OP_c1['receipt_no']) && str_contains($OP_rcp[0]['body'], (string) $OP_r1['ack_no']),
    'and sent to the family, naming the acknowledgement it replaces');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r1['claim_id'], 'CR-0042', '30000', true, $OP_mgr)), 'not_pending', 'it cannot be checked twice');

t_group('offline payments — the evidence and the reference, once ever');

t_eq($OP_err(fn() => mam_fee_offline_record(['reference' => 'CR-0099'] + $OP_cash + ['evidence' => $OP_slip], $OP_rec)), 'evidence_reused', 'the same photo is never evidence twice');
t_eq($OP_err(fn() => mam_fee_offline_record(['reference' => 'CR 0042'] + $OP_cash + ['evidence' => $OP_png(4)], $OP_rec)), 'reference_reused', 'nor the same receipt number');
t_eq($OP_err(fn() => mam_fee_payment_record($OP_inv, '1000', 'cash', $OP_rec, ['reference' => 'CR-0042'])), 'reference_reused', 'and the ledger refuses it too');

t_group('offline payments — reject needs a reason; a rejected reference comes back only on purpose');

$OP_r2 = mam_fee_offline_record(['method' => 'transfer', 'bank_name' => 'GTBank', 'reference' => 'GTB-555111', 'amount' => '20000'] + $OP_cash + ['evidence' => $OP_png(5)], $OP_rec);
t_eq($OP_err(fn() => mam_fee_transfer_reject($OP_r2['claim_id'], 'no', $OP_chk)), 'reason_required', 'a reject says why');
mam_fee_transfer_reject($OP_r2['claim_id'], 'Not on the statement for that day', $OP_chk);
t_eq($OP_claim($OP_r2['claim_id'])['status'], 'rejected', 'rejected, with the reason kept');
t_eq($OP_paid($OP_inv), 3000000, 'and the invoice stays owed');
t_ok(count($OP_mail('fee_claim_family', $OP_gEmail)) === 1, 'the family is told why');
t_eq($OP_err(fn() => mam_fee_offline_record(['method' => 'transfer', 'bank_name' => 'GTBank', 'reference' => 'gtb 555111', 'amount' => '20000'] + $OP_cash + ['evidence' => $OP_png(6)], $OP_rec)),
    'reference_rejected', 'the rejected reference cannot simply be recorded again');
t_eq($OP_err(fn() => mam_fee_offline_record(['method' => 'transfer', 'bank_name' => 'GTBank', 'reference' => 'GTB-555111', 'amount' => '20000', 'resubmit' => true, 'note' => 'late'] + $OP_cash + ['evidence' => $OP_png(6)], $OP_rec)),
    'note_required', 'on purpose it needs a reason in the note');
$OP_r3 = mam_fee_offline_record(['method' => 'transfer', 'bank_name' => 'GTBank', 'reference' => 'GTB-555111', 'amount' => '20000', 'resubmit' => true,
    'note' => 'Bank confirms it cleared a day late'] + $OP_cash + ['evidence' => $OP_png(6)], $OP_rec);
t_eq((int) $OP_claim($OP_r3['claim_id'])['resubmit_of'], $OP_r2['claim_id'], 'recorded again on purpose, pointing at the rejected claim');
$OP_q = array_values(array_filter(mam_fee_offline_queue(), fn($q) => $q['id'] === $OP_r3['claim_id']))[0] ?? [];
t_ok(($OP_q['prior_reason'] ?? '') === 'Not on the statement for that day', 'and the checker is shown why it was refused before');
t_ok(!array_key_exists('reference', $OP_q) && !array_key_exists('amount_minor', $OP_q) && !array_key_exists('amount', $OP_q),
    'the queue the checker reads carries neither the reference nor the amount');
t_ok(mam_fee_offline_check_refusal($OP_q, $OP_rec) !== null && mam_fee_offline_check_refusal($OP_q, $OP_chk) === null,
    'the screen offers the check to the second person and a sentence to the recorder');

t_group('offline payments — a check that cannot be credited is undone');

mam_fee_payment_record($OP_inv, '60000', 'transfer', $OP_rec, ['reference' => 'ONLINE-SETTLED-1']);   // meanwhile paid in full another way
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r3['claim_id'], 'GTB555111', '20000', true, $OP_chk)), 'nothing_owing', 'crediting an invoice already paid throws');
$OP_c3 = $OP_claim($OP_r3['claim_id']);
t_ok($OP_c3['status'] === 'pending' && $OP_c3['decided_by'] === null && $OP_c3['receipt_no'] === null,
    'and the claim goes BACK to waiting — never "verified" without the money, never a receipt');
mam_fee_transfer_reject($OP_r3['claim_id'], 'Paid another way meanwhile; refund this transfer', $OP_chk);

t_group('offline payments — the $5 registration fee paid in cash, through the one settlement');

$OP_cust = mam_db_insert('customers', ['first_name' => 'Ada', 'last_name' => 'Desk', 'email' => "op-app-$OP_sfx@test.local", 'phone' => '+2348000000099']);
$OP_app = mam_db_insert('applications', ['customer_id' => $OP_cust, 'reference' => strtoupper("OPA-$OP_sfx"), 'status' => 'submitted',
    'discipline' => 'piano', 'pathway' => 'standard', 'total_usd' => 100]);
$OP_appIssued = substr((string) mam_db_row('SELECT created_at FROM applications WHERE id = ?', [$OP_app])['created_at'], 0, 10);
$OP_ch = mam_fee_offline_app_charge($OP_app, 'booking_fee');
t_eq([$OP_ch['expected_minor'], $OP_ch['currency']], [750000, 'NGN'], 'with no charge open yet, the desk takes the Nigerian registration fee, ₦7,500');
$OP_appIn = ['application_id' => $OP_app, 'purpose' => 'booking_fee', 'method' => 'cash', 'payer_name' => 'Ada Desk', 'reference' => 'CR-0101', 'paid_on' => $OP_appIssued];
t_eq($OP_err(fn() => mam_fee_offline_record(['amount' => '5000'] + $OP_appIn + ['evidence' => $OP_png(7)], $OP_rec)), 'amount_not_expected',
    'an application charge is recorded only when paid in full');
$OP_r4 = mam_fee_offline_record(['amount' => '7500'] + $OP_appIn + ['evidence' => $OP_png(7)], $OP_rec);
$OP_c4 = $OP_claim($OP_r4['claim_id']);
$OP_pay = mam_db_row('SELECT * FROM payments WHERE id = ?', [(int) $OP_c4['payment_id']]);
t_ok($OP_c4['invoice_id'] === null && $OP_pay && $OP_pay['reference'] === strtoupper("OPA-$OP_sfx") . '-BK' && $OP_pay['status'] === 'pending' && $OP_pay['provider'] === 'office',
    'the claim points at the application\'s registration charge, opened as an office payment and NOT succeeded');
t_eq(mam_db_row('SELECT booking_fee_paid_at FROM applications WHERE id = ?', [$OP_app])['booking_fee_paid_at'], null, 'the fee is not paid yet');
t_eq(count($OP_mail('fee_acknowledgement', "op-app-$OP_sfx@test.local")), 1, 'the applicant has an acknowledgement');
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r4['claim_id'], 'CR-0101', '7500', true, $OP_rec)), 'needs_second_person', 'two people here too');
/* The detail's Money row read "Registration fee started, not paid" here, while
   the money card above it said the cash was waiting for a second check. One
   helper, the money card's words (loose ends, 2026-11-29). */
$OP_det = mam_console_application($OP_app);
t_eq(mam_console_payment_row_label($OP_det['payments'][0]), 'Registration fee: ' . lcfirst(MAM_CONSOLE_SECOND_CHECK),
    'with a claim pending, the Money row says it is waiting for a second check — not "started, not paid"');
t_eq(mam_console_payment_status_label('pending', 'booking_fee'), 'Registration fee started, not paid', 'with no claim, a started charge still says so');
t_eq(mam_console_payment_status_label('succeeded', 'booking_fee', true), 'Registration fee paid', 'a settled charge is never relabelled');
$OP_detHtml = (string) file_get_contents(dirname(MAM_API_ROOT) . '/partials/admin-console/admissions.php');
t_ok(!str_contains($OP_detHtml, "ac_pill('Waiting for a second check'") && substr_count($OP_detHtml, 'mam_console_payment_row_label(') === 2,
    'the money card, the Money row and the enrol banner all take the words from console.php');
$OP_pid = mam_fee_transfer_verify($OP_r4['claim_id'], 'CR-0101', '7500.00', true, $OP_chk);
t_eq($OP_pid, (int) $OP_pay['id'], 'checked, it settles the application\'s own payment');
t_eq(mam_db_row('SELECT status FROM payments WHERE id = ?', [$OP_pid])['status'], 'succeeded', 'through mam_payment_settle(), the path the gateways use');
t_eq(mam_console_payment_row_label(mam_console_application($OP_app)['payments'][0]), 'Registration fee paid', 'checked, the Money row says paid');
t_ok(!empty(mam_db_row('SELECT booking_fee_paid_at FROM applications WHERE id = ?', [$OP_app])['booking_fee_paid_at']), 'so the registration fee is stamped paid');
t_ok(count($OP_mail('fee_receipt', "op-app-$OP_sfx@test.local")) === 1 && !empty($OP_claim($OP_r4['claim_id'])['receipt_no']), 'and the applicant gets the numbered receipt');
t_eq($OP_err(fn() => mam_fee_offline_app_charge($OP_app, 'booking_fee')), 'already_paid', 'it cannot be recorded again');

t_group('offline payments — tuition on the old path, a revert when settling fails, and the invoice wins');

$OP_ch2 = mam_fee_offline_app_charge($OP_app, 'tuition');
$OP_tIn = ['application_id' => $OP_app, 'purpose' => 'tuition', 'method' => 'transfer', 'bank_name' => 'Access', 'payer_name' => 'Ada Desk',
           'reference' => 'ACC-990011', 'paid_on' => $OP_appIssued, 'amount' => mam_fee_from_minor((int) $OP_ch2['expected_minor'])];
$OP_r5 = mam_fee_offline_record($OP_tIn + ['evidence' => $OP_png(8)], $OP_rec);
$OP_c5 = $OP_claim($OP_r5['claim_id']);
t_eq(mam_db_row('SELECT status FROM payments WHERE id = ?', [(int) $OP_c5['payment_id']])['status'], 'pending_bank_transfer', 'a recorded tuition transfer waits as a bank transfer');
t_ok(str_contains((string) mam_adm_tuition_on_application($OP_app), 'in progress') || str_contains((string) mam_adm_tuition_on_application($OP_app), 'second check'),
    'and while it waits, conversion issues no second bill for the same place');
if (mam_db_driver() === 'sqlite') {
    mam_db()->exec("CREATE TEMP TRIGGER op_settle_down BEFORE UPDATE OF status ON payments WHEN NEW.status = 'succeeded' BEGIN SELECT RAISE(ABORT, 'simulated outage'); END");
    t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r5['claim_id'], 'ACC990011', $OP_tIn['amount'], true, $OP_chk)), 'settle_failed', 'when settling fails the check fails');
    mam_db()->exec('DROP TRIGGER op_settle_down');
    t_ok($OP_claim($OP_r5['claim_id'])['status'] === 'pending' && $OP_claim($OP_r5['claim_id'])['receipt_no'] === null, 'and the claim is back to waiting, with no receipt');
}
mam_fee_transfer_reject($OP_r5['claim_id'], 'Test of the revert; not a real transfer', $OP_chk);
if (function_exists('mam_adm_tuition_invoice')) {
    $OP_tinv = mam_fee_invoice_open($OP_stu, $OP_par, $OP_rec, ['term_label' => 'Placement', 'currency' => 'NGN']);
    $OP_hdr = mam_db_row("SELECT id FROM admission_applications WHERE source_table = 'applications' AND source_id = ?", [$OP_app]);
    if (!$OP_hdr) {
        mam_db_insert('admission_applications', ['kind' => 'student', 'reference' => strtoupper("OPA-$OP_sfx"), 'source_table' => 'applications', 'source_id' => $OP_app, 'stage' => 'submitted']);
        $OP_hdr = mam_db_row("SELECT id FROM admission_applications WHERE source_table = 'applications' AND source_id = ?", [$OP_app]);
    }
    t_ok((bool) $OP_hdr, 'the application has its admissions header');
    if ($OP_hdr) {
        mam_db_update('admission_applications', ['fee_invoice_id' => $OP_tinv], ['id' => (int) $OP_hdr['id']]);
        t_eq($OP_err(fn() => mam_fee_offline_app_charge($OP_app, 'tuition')), 'use_invoice', 'once the placement is invoiced, tuition money goes on the invoice (the dual path)');
        mam_db_update('admission_applications', ['fee_invoice_id' => null], ['id' => (int) $OP_hdr['id']]);
    }
}

t_group('offline payments — a store order\'s bank transfer is recorded and checked the same way');

$OP_oref = strtoupper("OPS-$OP_sfx");
mam_db_insert('store_orders', ['reference' => $OP_oref, 'customer_email' => "op-shop-$OP_sfx@test.local", 'customer_name' => 'Shopper Desk',
    'items_json' => '[]', 'total_usd' => 10, 'status' => 'pending']);
$OP_spay = mam_db_insert('payments', ['application_id' => null, 'reference' => $OP_oref, 'provider' => 'bank', 'purpose' => 'store', 'status' => 'pending_bank_transfer',
    'amount' => 15000, 'currency' => 'NGN', 'amount_minor' => 1500000, 'amount_usd_cents' => 1000]);
$OP_r6 = mam_fee_offline_record(['payment_id' => $OP_spay, 'method' => 'deposit', 'bank_name' => 'UBA', 'payer_name' => 'Shopper Desk',
    'reference' => 'UBA-DEP-4411', 'paid_on' => date('Y-m-d'), 'amount' => '15000', 'evidence' => $OP_png(9)], $OP_rec);
mam_fee_transfer_verify($OP_r6['claim_id'], 'UBADEP4411', '15000', true, $OP_chk);
t_eq(mam_db_row('SELECT status FROM payments WHERE id = ?', [$OP_spay])['status'], 'succeeded', 'checked by a second person, the store payment settles');

t_group('offline payments — the console: record, the queue, and an office of one');

$OP_adm = (string) file_get_contents(dirname(__DIR__, 2) . '/admin/index.php');
foreach (['fee_offline_record', 'fee_transfer_verify', 'fee_transfer_reject'] as $OP_a) {
    t_ok(str_contains($OP_adm, "'$OP_a' => 'fees'"), "$OP_a is named in the deny-by-default map under fees");
}
t_ok(!str_contains($OP_adm, "case 'fee_payment_record':") && !str_contains($OP_adm, "\$action === 'payment_confirm_bank'"),
    'the two single-person paths (credit on one word, settle on one tick) have no handler');
$OP_ui = (string) file_get_contents(dirname(__DIR__, 2) . '/partials/admin-console/_offline.php');
t_ok(str_contains($OP_ui, "ac_form('fee_offline_record'") && str_contains($OP_ui, 'enctype="multipart/form-data"'), 'the record form posts the evidence file');
t_ok(str_contains($OP_ui, 'mam_fee_offline_check_refusal(') && str_contains($OP_ui, 'ac_offline_second_banner'), 'the screen refuses the recorder in words and says when nobody can check');
foreach (['invoices', 'ledger', 'admissions'] as $OP_s) {
    t_ok(str_contains((string) file_get_contents(dirname(__DIR__, 2) . "/partials/admin-console/$OP_s.php"), "ac_offline_record_form('$OP_s'"), "the $OP_s screen offers Record an offline payment");
}
$OP_two = mam_fee_second_check_state($OP_rec);
t_ok($OP_two['possible'] && !in_array('Rita Recorder', $OP_two['others'], true) && in_array('Chidi Checker', $OP_two['others'], true), 'with two holders of fees, somebody else can check');
t_ok(!in_array('Manny Manager', mam_fee_second_check_state()['names'], true), 'a manager-tier admin does not hold fees, so does not count');
// An office of one: every other holder away. In a transaction, put back after.
mam_db()->beginTransaction();
mam_db()->prepare("UPDATE users SET status = 'suspended' WHERE id <> ? AND (role = 'admin' OR id IN (SELECT user_id FROM user_roles WHERE role = 'admin'))")->execute([$OP_rec]);
$OP_one = mam_fee_second_check_state($OP_rec);
t_ok(!$OP_one['possible'] && $OP_one['holders'] === 1, 'with one holder of fees, a check is impossible — and the state says so');
$OP_solo = mam_fee_invoice_open($OP_stu, $OP_par, $OP_chk, ['term_label' => 'Solo', 'currency' => 'NGN']);
mam_fee_line_add($OP_solo, 'tuition', 'Theory', '30000', 1);
mam_fee_invoice_issue($OP_solo, $OP_chk, '2027-03-01');
$OP_r7 = mam_fee_offline_record(['reference' => 'CR-0777', 'invoice_id' => $OP_solo, 'paid_on' => date('Y-m-d')] + $OP_cash + ['evidence' => $OP_png(10)], $OP_rec);
t_eq($OP_err(fn() => mam_fee_transfer_verify($OP_r7['claim_id'], 'CR-0777', '30000', true, $OP_rec)), 'needs_second_person', 'and the only holder is still never allowed to check their own entry');
mam_db()->rollBack();
$OP_cons = mam_console_invoices([]);
t_ok(isset($OP_cons['second_check']['possible']) && is_array($OP_cons['claims_waiting']), 'the Invoices screen reads the queue and who can check it');
t_ok((bool) array_filter(mam_console_decisions(), fn($d) => str_contains($d['title'], 'recorded at the office')) || !array_filter($OP_cons['claims_waiting'], fn($q) => $q['via'] === 'office'),
    'the decision queue counts office-recorded payments waiting for a second check');
t_eq(mam_console_failures(), [], 'no console read failed');
