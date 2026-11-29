<?php
/**
 * Money that arrived offline (offline-payments.php, schema v116): the
 * "Record an offline payment" form and the "Waiting for a second check" card,
 * shared by Invoices, Ledger and Admissions. Every write posts to
 * admin/index.php (fee_offline_record, fee_transfer_verify,
 * fee_transfer_reject), all under the `fees` capability.
 *
 * Two rules are kept HERE, in the markup, as well as in the library:
 *  - the check form never prints the recorded amount or reference — the
 *    checker types both from the statement or the cash book;
 *  - the person who recorded a payment (or whose family's money it is) is
 *    shown a sentence instead of the check form. The library refuses them too.
 */
declare(strict_types=1);

if (!function_exists('ac_offline_record_form')) {

/**
 * The record form. $hidden names the target (invoice_id | payment_id |
 * application_id + purpose) and where to come back to (`_return`).
 * $o: currency, expected (string, an application charge's exact amount) or
 * max (string, an invoice's balance), placeholder, second (mam_fee_second_check_state).
 */
function ac_offline_record_form(string $screen, array $hidden, array $o): void {
    $cur = (string) ($o['currency'] ?? 'NGN');
    $second = $o['second'] ?? ['possible' => true];
    ac_form('fee_offline_record', $screen, $hidden, 'enctype="multipart/form-data" class="ac-offline-form"'); ?>
      <div class="ac-grid ac-grid--2">
        <label class="ac-field"><span class="ac-label">How it was paid</span>
          <select class="ac-select" name="method" required>
            <?php foreach (MAM_OFFLINE_METHODS as $k => $lbl): ?><option value="<?= ac_h($k) ?>"><?= ac_h($lbl) ?></option><?php endforeach; ?>
          </select></label>
        <label class="ac-field"><span class="ac-label">Amount received (<?= ac_h($cur) ?>)</span>
          <input class="ac-input" name="amount" inputmode="decimal" required autocomplete="off" placeholder="<?= ac_h((string) ($o['placeholder'] ?? '0.00')) ?>"></label>
        <label class="ac-field"><span class="ac-label">Paid in by (the name on the slip or the receipt)</span>
          <input class="ac-input" name="payer_name" required minlength="3" maxlength="160" autocomplete="off"></label>
        <label class="ac-field"><span class="ac-label">Bank (leave empty for cash)</span>
          <input class="ac-input" name="bank_name" maxlength="120" autocomplete="off"></label>
        <label class="ac-field"><span class="ac-label">Reference — for cash, the number on the academy's paper cash receipt</span>
          <input class="ac-input" name="reference" required minlength="<?= (int) MAM_OFFLINE_CASH_REF_MIN ?>" maxlength="120" autocomplete="off"></label>
        <label class="ac-field"><span class="ac-label">Paid on</span>
          <input class="ac-input" type="date" name="paid_on" required max="<?= ac_h(date('Y-m-d', strtotime('+1 day'))) ?>"></label>
        <label class="ac-field"><span class="ac-label">Evidence — the slip, the bank alert, or a photo of the cash receipt (JPG, PNG, WebP or PDF)</span>
          <input class="ac-input" type="file" name="evidence" required accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <label class="ac-field"><span class="ac-label">Note (optional)</span>
          <input class="ac-input" name="note" maxlength="500" autocomplete="off"></label>
      </div>
      <details class="ac-mt"><summary>This reference was rejected before</summary>
        <label class="ac-tick ac-mt"><input type="checkbox" name="resubmit" value="1"><span>Record it again on purpose. Say why in the note — the person who checks it sees that it was refused before.</span></label>
      </details>
      <div class="ac-row ac-mt">
        <button type="submit" class="ac-btn ac-btn--primary">Record the payment</button>
        <span class="ac-hint"><?php if (isset($o['expected'])): ?>Exactly <?= ac_h((string) $o['expected']) ?>, paid in full.<?php elseif (isset($o['max'])): ?>At most <?= ac_h((string) $o['max']) ?>, what is still owed.<?php endif; ?>
          Nothing is credited yet: the family is sent an acknowledgement, not a receipt, and somebody else with the Fees permission checks it.</span>
      </div>
      <?php if (empty($second['possible'])): ?>
        <p class="ac-note ac-mt"><?= ac_pill('Nobody can check it', 'bad') ?> Only one person holds the Fees permission, so a payment recorded now waits until a second person is given it. That is the owner's decision; nobody checks their own entry.</p>
      <?php endif; ?>
    <?php ac_form_end();
}

/**
 * One claim waiting for a second check: what it is and who recorded it — never
 * the figures — then the check and reject forms, or why this admin may not.
 */
function ac_offline_check(array $q, string $screen, array $hidden, ?int $me): void {
    $why = mam_fee_offline_check_refusal($q, $me);
    $hidden += ['claim_id' => (int) $q['id']]; ?>
    <div class="ac-cardbody ac-offline-claim">
      <div class="ac-strong"><?= ac_h((string) $q['label']) ?></div>
      <div class="ac-defs ac-mt">
        <?php
          ac_def('How', ac_h((string) $q['method_label']) . ((string) $q['bank_name'] !== '' ? ' · ' . ac_h((string) $q['bank_name']) : ''));
          ac_def('Paid in by', ac_h((string) $q['payer_name']) . ' · on ' . ac_h((string) $q['paid_on']));
          ac_def('Recorded', $q['via'] === 'office'
              ? 'at the office by ' . ac_h((string) ($q['recorded_by_name'] ?? 'a former member of staff')) . ($q['ack_no'] ? ' · acknowledgement <span class="ac-mono">' . ac_h((string) $q['ack_no']) . '</span>' : '')
              : 'reported by the family');
          ac_def('Waiting', ac_h(mam_console_age((string) $q['created_at'])));
          ac_def('Evidence', '<a href="/api/admin/fee-evidence?id=' . (int) $q['id'] . '">Download the ' . ((string) $q['evidence_type'] === 'application/pdf' ? 'PDF' : 'photo') . '</a>');
          if (!empty($q['note'])) ac_def('Note', ac_h((string) $q['note']));
          if (!empty($q['resubmit_of'])) ac_def('Refused before', ac_pill('Recorded again', 'warn') . ' ' . ac_h((string) ($q['prior_reason'] ?? '')));
        ?>
      </div>
      <?php if ($why !== null): ?>
        <p class="ac-note ac-mt"><?= ac_pill('Not yours to check', 'warn') ?> <?= ac_h($why) ?></p>
      <?php else: ?>
        <?php ac_form('fee_transfer_verify', $screen, $hidden, 'class="ac-mt"'); ?>
          <div class="ac-grid ac-grid--2">
            <label class="ac-field"><span class="ac-label"><?= $q['method'] === 'cash' ? 'Cash receipt number, as in the cash book' : 'Reference, as it appears on the statement or alert' ?></span><input class="ac-input" name="confirm_reference" required autocomplete="off"></label>
            <label class="ac-field"><span class="ac-label">Amount received (<?= ac_h((string) $q['currency']) ?>)</span><input class="ac-input" name="confirm_amount" inputmode="decimal" required autocomplete="off"></label>
          </div>
          <label class="ac-tick ac-mt"><input type="checkbox" name="checked" value="1" required><span>I checked the money arrived — on the bank statement or alert, or in the cash book.</span></label>
          <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--primary">Verify and issue the receipt</button></div>
        <?php ac_form_end(); ?>
        <?php ac_form('fee_transfer_reject', $screen, $hidden, 'class="ac-row ac-mt"'); ?>
          <input class="ac-input" name="reason" required minlength="<?= (int) MAM_FEE_REASON_MIN ?>" placeholder="Why it cannot be confirmed — the family reads this" aria-label="Why the payment cannot be confirmed">
          <button type="submit" class="ac-btn ac-btn--danger">Reject</button>
        <?php ac_form_end(); ?>
      <?php endif; ?>
    </div>
<?php }

/** The honest line about who can check, for the top of a queue. */
function ac_offline_second_banner(array $second): void {
    if (!empty($second['possible'])) return;
    $n = (int) ($second['holders'] ?? 0);
    ac_banner('bad', 'fa-user-lock',
        '<strong>' . ($n === 0 ? 'Nobody holds' : 'Only ' . ac_h(implode(', ', (array) ($second['names'] ?? [])) ?: 'one person') . ' holds')
        . ' the Fees permission, so nobody can check a payment recorded at the office.</strong> '
        . 'A payment is checked by somebody other than whoever recorded it, and that is never waived on this screen. '
        . 'Who else should hold the Fees permission is the owner\'s decision.');
}

}
