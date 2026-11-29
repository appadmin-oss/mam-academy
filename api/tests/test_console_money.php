<?php
/**
 * Refunds and bank-transfer confirmation in the console (HANDOFF §4y — these
 * buttons went with the retired dashboard). The handlers in admin/index.php
 * already existed; what is pinned here is the ONE decision both use
 * (mam_payment_admin_refusal) and that the Ledger screen reaches them.
 */
declare(strict_types=1);

t_group('money — what an admin may refund or confirm');

$CM = static fn(string $st) => ['status' => $st];
t_eq(mam_payment_admin_refusal($CM('succeeded'), 'payment_refund', 'Returned by transfer, ref 123'), null, 'money that was taken can be marked refunded');
t_ok(mam_payment_admin_refusal($CM('pending'), 'payment_refund', 'x refund') !== null, 'a charge that never went through cannot be "refunded"');
t_ok(mam_payment_admin_refusal($CM('refunded'), 'payment_refund', 'again please') !== null, 'nor refunded twice');
t_ok(mam_payment_admin_refusal($CM('succeeded'), 'payment_refund', '') !== null, 'a refund needs a reason — the audit row is the only record of why');

/* Confirming a transfer on one person's tick is retired (v116): money that
   arrived offline is recorded, and a SECOND person checks it
   (test_offline_payments.php). Asked about it, the decision refuses. */
t_ok(mam_payment_admin_refusal($CM('pending_bank_transfer'), 'payment_confirm_bank', 'GTB 0042', true) !== null,
    'one person can no longer confirm a waiting transfer alone, with or without the tick');

t_group('money — the console reaches the existing handlers');

$CM_adm = (string) file_get_contents(dirname(__DIR__, 2) . '/admin/index.php');
t_eq(substr_count($CM_adm, 'mam_payment_admin_refusal('), 1, 'the refund handler asks the one decision (the single-person confirm handler is gone)');
t_ok(!str_contains($CM_adm, "\$action === 'payment_confirm_bank'") && !str_contains($CM_adm, "'payment_confirm_bank' =>"),
    'payment_confirm_bank has no handler and no capability entry, so a stale form is refused by deny-by-default');
$CM_led = (string) file_get_contents(dirname(__DIR__, 2) . '/partials/admin-console/ledger.php');
t_ok(!str_contains($CM_led, "ac_form('payment_confirm_bank'") && str_contains($CM_led, "ac_offline_record_form('ledger'") && str_contains($CM_led, "ac_form('payment_refund', 'ledger'"),
    'the Ledger records a waiting transfer as an offline payment (a second person checks it), and still refunds through the existing action');
t_ok(str_contains($CM_led, "mam_admin_can(\$adminUser, 'settings')") && str_contains($CM_led, "mam_admin_can(\$adminUser, 'fees')")
    && str_contains($CM_adm, "'payment_refund' => 'settings'") && str_contains($CM_adm, "'fee_offline_record' => 'fees'"),
    'the forms are offered under the same capability the handlers demand');
t_ok(!str_contains($CM_led, "=== 'success'"), 'the ledger reads the status the gateway writes (`succeeded`), never `success`');
$CM_d = mam_console_ledger();
t_ok(array_key_exists('awaiting', $CM_d), 'the read model lists every waiting transfer, not only the latest sixty rows');
