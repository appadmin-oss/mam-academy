<?php
/**
 * MAM Academy — fee invoices, the four kinds of aid, and payment plans
 * (guardian redesign §3.4, schema v87).
 * ─────────────────────────────────────────────────────────────
 * Owns `fee_invoices`, `fee_invoice_lines`, `fee_aid_awards`,
 * `fee_invoice_credits`, `fee_payment_plans`, `fee_plan_instalments`,
 * `bursary_applications`.
 *
 * ── What this is NOT ────────────────────────────────────────────────────────
 * `invoicing.php` is the APPLICATION processing-fee lifecycle: one charge against
 * one applicant, with a reminder schedule and an expiry. It answers "has this
 * applicant paid to be considered". This answers "what does this family owe for
 * this child this term, and how was it worked out". Do not merge them.
 *
 * ── Money ───────────────────────────────────────────────────────────────────
 * Integer minor units + an explicit ISO currency + a rate frozen at issue. Never
 * a float in a column, and never a bare number whose meaning depends on a sibling
 * column — that ambiguity is what `payments.amount_usd_cents` was added in v61 to
 * end, after somebody summed naira into dollars and printed the total with a
 * naira sign.
 *
 * The invoice states what is OWED in its own currency. The naira figure a parent
 * is asked to authorise is a CONVERSION, computed from the frozen rate, and the
 * screen says it is an estimate until the payment clears — because the rate the
 * payment settles at is the payment row's own. The frozen rate is what lets a May
 * invoice reconcile in next year's audit.
 *
 * ⚠️ Totals are computed ONCE, in the invoice's own currency, from the lines —
 * never summed from per-line currency conversions. Rounding eleven lines
 * individually and adding them differs from converting the sum, and a one-naira
 * gap reads to a parent as a pricing error rather than as arithmetic.
 *
 * ── The four kinds of aid are four MECHANISMS ───────────────────────────────
 * Collapsing them into "discounts" changes what the academy's books say happened:
 *
 *   waiver      reduces the invoice LINE. Non-revenue — the academy never billed
 *               it, so it must never appear as a cash entry anywhere.
 *   bursary     needs-based GIFT AID: a credit against the invoice from the aid
 *               pool. The line stands at full value because the money is real.
 *   scholarship merit gift aid. Same mechanism, different criteria.
 *   sibling     a DISCOUNT, applied AFTER aid and capped at the published
 *               maximum.
 *
 * The order is fixed, and `mam_fee_recalc()` is the only implementation of it:
 *
 *     gross → less waivers → less aid credits → less sibling discount → total
 *
 * Sibling comes last because a percentage of a post-aid balance is smaller than a
 * percentage of the gross, and applying it first would hand the household a
 * discount on money the aid pool paid. Every stage is stored, so a family can be
 * shown the arithmetic and an auditor can take it apart — rather than one net
 * figure nobody can explain.
 *
 * ── Dunning, not disconnection ──────────────────────────────────────────────
 * Reminders at day 0, 3 and 7, then a 14-day grace window, then a conversation.
 * There is no function here that suspends anything, and there is no column for
 * it: the design's refusal is that an access hold never touches a child's
 * academic record, a safeguarding-relevant file, or a minor's report. The way to
 * keep a refusal is to leave the mechanism unbuilt.
 */
declare(strict_types=1);

/**
 * Split a balance (minor units) into n instalments: equal whole parts, the
 * remainder on the FIRST. The one rule both the plan and its preview use.
 */
function mam_fee_plan_split(int $balance, int $n): array {
    $n = max(1, $n);
    $each = intdiv($balance, $n);
    $out = array_fill(0, $n, $each);
    $out[0] += $balance - $each * $n;
    return $out;
}

/** Settings this file reads, with the shipped defaults the academy can change. */
const MAM_FEE_SIBLING_PCT_DEFAULT   = 10.0;   // per cent off the post-aid balance
const MAM_FEE_SIBLING_CAP_DEFAULT   = 60.0;   // in MAJOR units of the invoice currency
const MAM_FEE_DUE_DAYS_DEFAULT      = 14;
const MAM_FEE_GRACE_DAYS_DEFAULT    = 14;
/** The reminder ladder, in days after the due date. Design §3.4: "day 0, 3, 7". */
const MAM_FEE_DUNNING_DAYS = [0, 3, 7];

/**
 * The income bands a bursary is assessed on.
 *
 * A BAND, never a written case for hardship. The design is explicit and the
 * reasons are worth keeping: a written case rewards the family best able to write
 * one, asks a parent to describe their circumstances to their child's school, and
 * leaves an assessor free to be inconsistent between two households in the same
 * position. A band is a fact, and the table below is published, so two families
 * that declare the same thing get the same answer.
 *
 * The figures are monthly household income in NGN. `pct` is the indicative award,
 * which a committee may reduce but not silently exceed.
 */
const MAM_BURSARY_BANDS = [
    'under_150k'  => ['label' => 'Under ₦150,000 a month',        'pct' => 75.0],
    '150k_300k'   => ['label' => '₦150,000 – ₦300,000 a month',   'pct' => 50.0],
    '300k_600k'   => ['label' => '₦300,000 – ₦600,000 a month',   'pct' => 30.0],
    '600k_1m'     => ['label' => '₦600,000 – ₦1,000,000 a month', 'pct' => 15.0],
    'over_1m'     => ['label' => 'Over ₦1,000,000 a month',       'pct' => null],
    'prefer_not'  => ['label' => 'I would rather not say',        'pct' => null],
];

/* ─────────────────────────────────────────────────────────────────────────────
   Money conversion
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * A decimal amount, as a STRING, into integer minor units.
 *
 * String arithmetic, not `(int) round($x * 100)`. The design says so and the
 * reason is arithmetic rather than taste. MEASURED on PHP 8.4: `8.29 * 100` is
 * 828.99999999999989 and `0.29 * 100` is 28.999999999999996, so a truncating
 * conversion loses a kobo on both; and rounding is only correct until a value
 * lands near a half — `2.675` rounds to 267 by the float route where the true
 * answer is 268. Here the decimal point is MOVED, which cannot be wrong.
 * (An earlier version of this note cited `8.07`, which is exact on this build:
 * the reasoning held but the example did not, and an example that does not
 * reproduce is worse than none.)
 *
 * `mam_money_to_minor()` in money.php takes a float and rounds, which is right
 * for its callers (they hold floats already, from a form or a legacy column).
 * This one exists for the path where the value arrives as text — a price list, a
 * JSON body, an admin form — and should be preferred there, because the float
 * never has to exist.
 *
 * Accepts '1,234.56', '1234.5', '.5', '-3.20', 1234 (int), 12.5 (float).
 */
function mam_fee_to_minor($amount, int $decimals = 2): int {
    $s = is_string($amount) ? trim($amount) : (string) $amount;
    $s = str_replace([',', ' ', "\u{00A0}"], '', $s);
    if ($s === '' || $s === '-' || $s === '+') return 0;
    if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $s, $m)) {
        throw new InvalidArgumentException('bad_amount');
    }
    $sign  = $m[1] === '-' ? -1 : 1;
    $whole = $m[2] === '' ? '0' : $m[2];
    $frac  = $m[3] ?? '';
    // Round HALF UP on the first discarded digit, then move the point. Done on
    // the digits themselves so no float is ever constructed.
    if (strlen($frac) > $decimals) {
        $keep = substr($frac, 0, $decimals);
        $next = (int) $frac[$decimals];
        $minor = $whole . $keep;
        $minor = (string) (int) $minor;          // strip leading zeros
        if ($next >= 5) $minor = (string) ((int) $minor + 1);
    } else {
        $minor = $whole . str_pad($frac, $decimals, '0');
        $minor = (string) (int) $minor;
    }
    return $sign * (int) $minor;
}

/** Minor units back to a display string. Never used for arithmetic. */
function mam_fee_from_minor(int $minor, int $decimals = 2): string {
    $neg = $minor < 0;
    $s = str_pad((string) abs($minor), $decimals + 1, '0', STR_PAD_LEFT);
    $whole = substr($s, 0, -$decimals);
    $frac  = substr($s, -$decimals);
    return ($neg ? '-' : '') . number_format((float) ($whole . '.' . $frac), $decimals, '.', ',');
}

/**
 * An invoice total (minor units of its own currency) in USD cents, at its
 * rate. Works on the integer: minor ÷ 100 is the major amount, exact for any
 * realistic invoice, and the one conversion is still mam_money_usd_cents().
 */
function mam_fee_usd_cents_of(int $minor, string $currency, ?float $rate): int {
    if (strtoupper($currency) === 'USD') return $minor;
    return mam_money_usd_cents($minor / 100, $currency, $rate);
}

/**
 * One-off repair for `fee_invoices.total_usd_cents` written while recalc
 * converted a formatted string (every total of 1,000.00 or more was stored
 * about 1000× too small). Recomputes ONLY that column, from the stored integer
 * total and the invoice's own frozen rate, and only where it differs; the
 * minor amounts were always right and are never touched. Void invoices are
 * left alone. Idempotent: a second run changes nothing.
 *
 * @return array{changed:int, rows:array<int,array{id:int,ref:string,was:?int,now:int}>}
 */
function mam_fee_usd_cents_repair(bool $dryRun = true): array {
    $rows = [];
    foreach (mam_db_all("SELECT id, public_ref, currency, total_minor, total_usd_cents, fx_rate_usd_ngn
                           FROM fee_invoices WHERE status <> 'void' AND currency <> 'USD'") as $r) {
        $rate = $r['fx_rate_usd_ngn'] !== null ? (float) $r['fx_rate_usd_ngn'] : null;
        $now = mam_fee_usd_cents_of((int) $r['total_minor'], (string) $r['currency'], $rate);
        $was = $r['total_usd_cents'] !== null ? (int) $r['total_usd_cents'] : null;
        if ($was === $now) continue;
        $rows[] = ['id' => (int) $r['id'], 'ref' => (string) $r['public_ref'], 'was' => $was, 'now' => $now];
        if (!$dryRun) mam_db_update('fee_invoices', ['total_usd_cents' => $now], ['id' => (int) $r['id']]);
    }
    if (!$dryRun && $rows) {
        mam_audit('fee_usd_repair', 'fee_invoice', null, ['changed' => count($rows), 'ids' => array_column($rows, 'id')]);
    }
    return ['changed' => $dryRun ? 0 : count($rows), 'rows' => $rows];
}

/**
 * SQL for an amount in an INVOICE's own minor units, in USD cents at that
 * invoice's frozen rate (alias `i` = fee_invoices). USD is already cents; NGN
 * divides by the frozen rate; anything else uses the invoice's own stored
 * total_usd_cents / total_minor ratio. The one definition, shared by the
 * console and the portals so they cannot disagree.
 */
function mam_fee_invoice_usd_sql(string $minorExpr): string {
    return "CASE WHEN i.currency = 'USD' THEN ($minorExpr)
                 WHEN i.currency = 'NGN' AND i.fx_rate_usd_ngn > 0 THEN CAST(ROUND(($minorExpr) / i.fx_rate_usd_ngn) AS INTEGER)
                 WHEN i.total_minor > 0 THEN CAST(ROUND(($minorExpr) * 1.0 * i.total_usd_cents / i.total_minor) AS INTEGER)
                 ELSE 0 END";
}

/** Can a family pay online right now? One predicate for both fee-pay routes and both portals. */
function mam_fee_online_available(): bool {
    return trim((string) mam_env('PAYSTACK_SECRET_KEY', '')) !== '';
}

/**
 * The guardian Home "owed" headline, per currency (never summed across them),
 * with WHO owes: `pay_child` when exactly one child owes in that currency (the
 * button goes straight to them), else `children` lists each with its balance.
 * `$kids` rows carry student_id, name, owed_minor, currency.
 */
function mam_fee_owed_headline(array $kids): array {
    $by = [];
    foreach ($kids as $k) {
        $m = (int) ($k['owed_minor'] ?? 0);
        if ($m <= 0) continue;
        $cur = (string) ($k['currency'] ?? 'NGN');
        $by[$cur]['minor'] = ($by[$cur]['minor'] ?? 0) + $m;
        $by[$cur]['children'][] = ['student_id' => (int) $k['student_id'],
            'name' => (string) ($k['name'] ?? $k['student_name'] ?? ''), 'minor' => $m, 'display' => mam_fee_display($m, $cur)];
    }
    $out = [];
    foreach ($by as $cur => $b) {
        $out[] = ['currency' => $cur, 'minor' => $b['minor'], 'display' => mam_fee_display($b['minor'], $cur),
                  'children' => $b['children'],
                  'pay_child' => count($b['children']) === 1 ? $b['children'][0]['student_id'] : null];
    }
    return $out;
}

/** The symbol a currency prints with. Falls back to the ISO code. */
function mam_fee_symbol(string $currency): string {
    return ['USD' => '$', 'NGN' => '₦', 'GBP' => '£', 'EUR' => '€'][strtoupper($currency)] ?? (strtoupper($currency) . ' ');
}

/** A minor-unit amount formatted for a screen, with its symbol. */
function mam_fee_display(int $minor, string $currency): string {
    return mam_fee_symbol($currency) . mam_fee_from_minor($minor);
}

/**
 * A percentage OF a minor amount, in minor units, rounded half up.
 *
 * Integer arithmetic throughout: `(int) round($minor * $pct / 100)` in floats is
 * wrong at scale (a ₦4,748,000 line at 12.5% lands a kobo out), and a fee a
 * family can recompute on paper has to match to the coin.
 */
function mam_fee_pct_of(int $minor, float $pct): int {
    if ($pct <= 0 || $minor <= 0) return 0;
    // pct is expressed to three decimals at most (the column is DECIMAL(6,3)),
    // so scale by 1000 and do it in integers.
    $scaled = (int) round($pct * 1000);
    return intdiv($minor * $scaled + 50000, 100000);
}

/* ─────────────────────────────────────────────────────────────────────────────
   Invoices
   ───────────────────────────────────────────────────────────────────────────── */

/** The academy's invoicing currency. USD, matching the published price list. */
function mam_fee_currency(): string {
    $c = strtoupper(trim((string) mam_setting_or_default('fee_currency', 'USD')));
    return preg_match('/^[A-Z]{3}$/', $c) ? $c : 'USD';
}

/** A stable, human-quotable reference. Derived, so two runs give one answer. */
function mam_fee_ref(int $studentId, string $termLabel, int $seq): string {
    $t = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $termLabel) ?: 'TERM');
    return 'INV-' . substr($t, 0, 8) . '-' . str_pad((string) $studentId, 5, '0', STR_PAD_LEFT)
         . '-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
}

/** NULL, never 0 — `created_by` and friends carry a users(id) FK (gotcha #3). */
function mam_fee_actor(?int $id): ?int { return $id !== null && $id > 0 ? $id : null; }

/**
 * Open a DRAFT invoice for a child. The billing guardian is resolved when not
 * given: the linked guardian with the widest scope, because `billing` exists
 * precisely to name a payer.
 */
function mam_fee_invoice_open(int $studentId, ?int $guardianId = null, ?int $actorId = null, array $opts = []): int {
    if ($studentId <= 0) throw new InvalidArgumentException('bad_student');
    if (!mam_db_row('SELECT id FROM users WHERE id = ?', [$studentId])) throw new RuntimeException('student_not_found');

    $termId = null; $termLabel = '';
    if (function_exists('mam_calendar_current_term')) {
        try {
            $t = mam_calendar_current_term();
            if (!empty($t['term']) && ($t['source'] ?? '') === 'calendar') $termId = (int) $t['term']['id'];
            $termLabel = (string) ($t['term']['label'] ?? $t['label'] ?? '');
        } catch (\Throwable $e) { mam_log('warn', 'fee_term_lookup_failed', ['err' => $e->getMessage()]); }
    }
    if (isset($opts['term_label']) && $opts['term_label'] !== '') $termLabel = (string) $opts['term_label'];
    if ($termLabel === '') $termLabel = date('Y');

    if ($guardianId === null && function_exists('mam_parent_guardians_of')) {
        $rank = ['full' => 3, 'standard' => 2, 'billing' => 1];
        $best = 0;
        foreach (mam_parent_guardians_of($studentId) as $g) {
            $sc = mam_parent_scope((int) $g['id'], $studentId) ?? 'billing';
            if (($rank[$sc] ?? 0) > $best) { $best = $rank[$sc] ?? 0; $guardianId = (int) $g['id']; }
        }
    }
    // An adult learner with no guardian pays their own invoice. `guardian_id`
    // is the invoice's PAYER; for a self-paying adult it is the student. An
    // invoice for an adult used to have no payer and could never be issued.
    if ($guardianId === null && mam_fee_student_self_pays($studentId)) $guardianId = $studentId;

    $seq = 1 + (int) (mam_db_row('SELECT COUNT(*) AS n FROM fee_invoices WHERE student_id = ?', [$studentId])['n'] ?? 0);
    $ref = mam_fee_ref($studentId, $termLabel, $seq);
    // Derived refs can collide if an invoice was voided and reopened; walk on.
    while (mam_db_row('SELECT id FROM fee_invoices WHERE public_ref = ?', [$ref])) {
        $ref = mam_fee_ref($studentId, $termLabel, ++$seq);
    }

    $id = mam_db_insert('fee_invoices', [
        'public_ref'  => $ref,
        'student_id'  => $studentId,
        'guardian_id' => mam_fee_actor($guardianId),
        'term_id'     => $termId,
        'term_label'  => $termLabel,
        'currency'    => strtoupper((string) ($opts['currency'] ?? mam_fee_currency())),
        'status'      => 'draft',
        'note'        => $opts['note'] ?? null,
        'created_by'  => mam_fee_actor($actorId),
        'created_at'  => date('Y-m-d H:i:s'),
        // The CHECK insists the stages add up, so a zero invoice must be consistent.
        'gross_minor' => 0, 'waiver_minor' => 0, 'aid_minor' => 0,
        'sibling_minor' => 0, 'total_minor' => 0, 'paid_minor' => 0,
    ]);
    mam_audit('fee_invoice_open', 'fee_invoice', $id, ['student' => $studentId, 'ref' => $ref, 'term' => $termLabel]);
    return $id;
}

/** True while an invoice may still be edited. Paid and void are closed. */
function mam_fee_editable(array $inv): bool {
    return in_array($inv['status'], ['draft', 'issued', 'part_paid'], true);
}

/**
 * Add a line. `unit` is a DECIMAL STRING in the invoice currency ('300.00'), not
 * a float and not minor units — the caller usually has it as text from a price
 * list or a form, and converting through a float is where the kobo goes.
 */
function mam_fee_line_add(int $invoiceId, string $kind, string $label, $unit, int $qty = 1, array $opts = []): int {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    if (!mam_fee_editable($inv)) throw new RuntimeException('invoice_closed');
    if ($qty < 1) throw new InvalidArgumentException('bad_qty');
    $label = trim($label);
    if ($label === '') throw new InvalidArgumentException('label_required');

    $unitMinor = mam_fee_to_minor($unit);
    if ($unitMinor < 0) throw new InvalidArgumentException('negative_line');

    $id = mam_db_insert('fee_invoice_lines', [
        'invoice_id'    => $invoiceId,
        'kind'          => $kind,
        'label'         => $label,
        'enrollment_id' => mam_fee_actor($opts['enrollment_id'] ?? null),
        'cohort_id'     => mam_fee_actor($opts['cohort_id'] ?? null),
        'qty'           => $qty,
        'unit_minor'    => $unitMinor,
        'amount_minor'  => $unitMinor * $qty,
        'sort_order'    => (int) ($opts['sort_order'] ?? 0),
    ]);
    mam_fee_recalc($invoiceId);
    return $id;
}

/**
 * WAIVE part or all of a line.
 *
 * A waiver is not a payment and not a discount: it reduces what was billed. It
 * lives on the line beside the amount rather than netted into it, so the invoice
 * can show both what was charged and what was waived — which is what a family
 * needs to understand the bill and what an auditor needs to see that no cash
 * moved. Nothing here writes to `payments`, and nothing should.
 */
function mam_fee_line_waive(int $lineId, $amount, string $reason, ?int $actorId = null): void {
    $reason = trim($reason);
    if ($reason === '') throw new InvalidArgumentException('reason_required');
    $line = mam_db_row('SELECT * FROM fee_invoice_lines WHERE id = ?', [$lineId]);
    if (!$line) throw new RuntimeException('line_not_found');
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [(int) $line['invoice_id']]);
    if (!$inv || !mam_fee_editable($inv)) throw new RuntimeException('invoice_closed');

    $minor = $amount === true ? (int) $line['amount_minor'] : mam_fee_to_minor($amount);
    if ($minor < 0) throw new InvalidArgumentException('negative_waiver');
    if ($minor > (int) $line['amount_minor']) throw new RuntimeException('waiver_exceeds_line');

    mam_db_update('fee_invoice_lines', ['waiver_minor' => $minor, 'waiver_reason' => $minor > 0 ? $reason : null], ['id' => $lineId]);
    mam_fee_recalc((int) $line['invoice_id']);
    mam_audit('fee_waive', 'fee_invoice', (int) $line['invoice_id'], [
        'line' => $lineId, 'minor' => $minor, 'reason' => $reason, 'by' => mam_fee_actor($actorId),
    ]);
}

/**
 * Award aid. One award, one decision, recorded once — its application to any
 * particular invoice is separate, because an award spans a term.
 */
function mam_fee_aid_award(int $studentId, string $kind, array $in, ?int $actorId = null): int {
    if (!in_array($kind, ['bursary', 'scholarship', 'waiver', 'sibling'], true)) throw new InvalidArgumentException('bad_kind');
    if (!mam_db_row('SELECT id FROM users WHERE id = ?', [$studentId])) throw new RuntimeException('student_not_found');

    $pct = isset($in['pct']) && $in['pct'] !== null && $in['pct'] !== '' ? (float) $in['pct'] : null;
    $amt = isset($in['amount']) && $in['amount'] !== null && $in['amount'] !== '' ? mam_fee_to_minor($in['amount']) : null;
    if (($pct === null) === ($amt === null)) throw new InvalidArgumentException('pct_or_amount');
    if ($pct !== null && ($pct <= 0 || $pct > 100)) throw new InvalidArgumentException('bad_pct');
    if ($amt !== null && $amt <= 0) throw new InvalidArgumentException('bad_amount');

    $id = mam_db_insert('fee_aid_awards', [
        'student_id'   => $studentId,
        'kind'         => $kind,
        'pct'          => $pct,
        'amount_minor' => $amt,
        'currency'     => $amt !== null ? strtoupper((string) ($in['currency'] ?? mam_fee_currency())) : null,
        'term_id'      => mam_fee_actor($in['term_id'] ?? null),
        'term_label'   => $in['term_label'] ?? null,
        'basis'        => $in['basis'] ?? null,
        'status'       => 'active',
        'starts_on'    => $in['starts_on'] ?? null,
        'expires_on'   => $in['expires_on'] ?? null,
        'awarded_by'   => mam_fee_actor($actorId),
        'awarded_at'   => date('Y-m-d H:i:s'),
        'note'         => $in['note'] ?? null,
    ]);
    mam_audit('fee_aid_award', 'fee_aid_award', $id, ['student' => $studentId, 'kind' => $kind, 'pct' => $pct, 'minor' => $amt]);
    return $id;
}

/** Revoke an award. Keeps the row and the reason — an award given and taken back
 *  is an event a family may ask about. */
function mam_fee_aid_revoke(int $awardId, string $reason, ?int $actorId = null): void {
    $reason = trim($reason);
    if ($reason === '') throw new InvalidArgumentException('reason_required');
    $a = mam_db_row('SELECT * FROM fee_aid_awards WHERE id = ?', [$awardId]);
    if (!$a) throw new RuntimeException('award_not_found');
    if ($a['status'] === 'revoked') throw new RuntimeException('already_revoked');
    mam_db_update('fee_aid_awards', [
        'status' => 'revoked', 'revoked_at' => date('Y-m-d H:i:s'), 'revoked_reason' => $reason,
    ], ['id' => $awardId]);
    mam_audit('fee_aid_revoke', 'fee_aid_award', $awardId, ['reason' => $reason, 'by' => mam_fee_actor($actorId)]);
}

/** The student's live aid awards of a kind, newest first. */
function mam_fee_aid_for(int $studentId, ?string $kind = null): array {
    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    $sql = "SELECT * FROM fee_aid_awards
             WHERE student_id = ? AND status = 'active'
               AND (starts_on  IS NULL OR starts_on  <= ?)
               AND (expires_on IS NULL OR expires_on >= ?)";
    $args = [$studentId, $today, $today];
    if ($kind !== null) { $sql .= ' AND kind = ?'; $args[] = $kind; }
    return mam_db_all($sql . ' ORDER BY id DESC', $args);
}

/**
 * Apply a bursary or scholarship award to an invoice as a GIFT AID credit.
 *
 * Only these two. A waiver is on the line and is not money; a sibling discount is
 * computed on the post-aid balance by `mam_fee_recalc()`. Keeping the three
 * mechanisms apart is what makes "how much aid did the academy actually pay out
 * this term" a question with an answer.
 */
function mam_fee_credit_apply(int $invoiceId, int $awardId, ?int $actorId = null, $overrideAmount = null): int {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    if (!mam_fee_editable($inv)) throw new RuntimeException('invoice_closed');
    $a = mam_db_row('SELECT * FROM fee_aid_awards WHERE id = ?', [$awardId]);
    if (!$a) throw new RuntimeException('award_not_found');
    if ($a['status'] !== 'active') throw new RuntimeException('award_not_active');
    if (!in_array($a['kind'], ['bursary', 'scholarship'], true)) throw new RuntimeException('not_gift_aid');
    if ((int) $a['student_id'] !== (int) $inv['student_id']) throw new RuntimeException('award_other_student');
    if (mam_db_row('SELECT id FROM fee_invoice_credits WHERE invoice_id = ? AND award_id = ?', [$invoiceId, $awardId])) {
        throw new RuntimeException('already_applied');
    }

    // Aid applies to the CHARGEABLE amount — gross less waivers — because a
    // waived line was never billed and the pool must not pay for it.
    $chargeable = (int) $inv['gross_minor'] - (int) $inv['waiver_minor'];
    $minor = $overrideAmount !== null
        ? mam_fee_to_minor($overrideAmount)
        : ($a['pct'] !== null ? mam_fee_pct_of($chargeable, (float) $a['pct']) : (int) $a['amount_minor']);
    if ($minor <= 0) throw new RuntimeException('nothing_to_credit');

    // Never more than is chargeable, less what other aid already covers.
    $already = (int) (mam_db_row('SELECT COALESCE(SUM(amount_minor),0) AS s FROM fee_invoice_credits WHERE invoice_id = ?', [$invoiceId])['s'] ?? 0);
    $room = $chargeable - $already;
    if ($room <= 0) throw new RuntimeException('nothing_to_credit');
    if ($minor > $room) $minor = $room;

    $id = mam_db_insert('fee_invoice_credits', [
        'invoice_id'   => $invoiceId,
        'award_id'     => $awardId,
        'kind'         => $a['kind'],
        'amount_minor' => $minor,
        'currency'     => (string) $inv['currency'],
        'applied_by'   => mam_fee_actor($actorId),
        'applied_at'   => date('Y-m-d H:i:s'),
    ]);
    mam_fee_recalc($invoiceId);
    mam_audit('fee_credit', 'fee_invoice', $invoiceId, ['award' => $awardId, 'kind' => $a['kind'], 'minor' => $minor]);
    return $id;
}

/**
 * Recompute and store the invoice's stages. **The one implementation of the
 * order**, so the four mechanisms cannot drift apart:
 *
 *     gross → less waivers → less aid credits → less sibling discount → total
 *
 * The sibling discount is a percentage of what is left AFTER aid, capped at the
 * published maximum. Both the percentage and the cap are settings, and the cap is
 * applied to the computed amount rather than to the percentage — a cap on the
 * percentage would let a large invoice exceed the published maximum, which is the
 * thing the maximum exists to prevent.
 *
 * All of it in the invoice's own currency, in minor units. `total_usd_cents` is
 * derived once for cross-invoice reporting; BI reads that column and never sums
 * `total_minor` across currencies.
 */
function mam_fee_recalc(int $invoiceId): array {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    $cur = (string) $inv['currency'];

    // 1 · gross, and the waivers that reduce it.
    $agg = mam_db_row(
        'SELECT COALESCE(SUM(amount_minor),0) AS gross, COALESCE(SUM(waiver_minor),0) AS waived
           FROM fee_invoice_lines WHERE invoice_id = ?', [$invoiceId]
    );
    $gross  = (int) ($agg['gross'] ?? 0);
    $waiver = (int) ($agg['waived'] ?? 0);

    // 2 · gift aid actually applied to this invoice.
    $aid = (int) (mam_db_row('SELECT COALESCE(SUM(amount_minor),0) AS s FROM fee_invoice_credits WHERE invoice_id = ?', [$invoiceId])['s'] ?? 0);
    if ($aid > $gross - $waiver) $aid = max(0, $gross - $waiver);

    // 3 · the sibling discount, on the POST-AID balance, then capped.
    $sibling = 0;
    $postAid = $gross - $waiver - $aid;
    if ($postAid > 0) {
        $awards = mam_fee_aid_for((int) $inv['student_id'], 'sibling');
        if ($awards) {
            $a = $awards[0];
            $pct = $a['pct'] !== null ? (float) $a['pct'] : mam_setting_num('sibling_discount_pct', MAM_FEE_SIBLING_PCT_DEFAULT);
            $sibling = $a['amount_minor'] !== null ? (int) $a['amount_minor'] : mam_fee_pct_of($postAid, $pct);
            // The cap is a published MAXIMUM AMOUNT. Capping the percentage
            // instead would let a large invoice quietly exceed it.
            $capMinor = mam_fee_to_minor((string) mam_setting_num('sibling_discount_max', MAM_FEE_SIBLING_CAP_DEFAULT));
            if ($capMinor > 0 && $sibling > $capMinor) $sibling = $capMinor;
            if ($sibling > $postAid) $sibling = $postAid;
        }
    }

    $total = $gross - $waiver - $aid - $sibling;

    // 4 · the frozen rate, and the one cross-invoice summable figure.
    $rate = $inv['fx_rate_usd_ngn'] !== null ? (float) $inv['fx_rate_usd_ngn'] : null;
    $usdCents = null;
    if ($cur === 'USD') {
        $usdCents = $total;
    } elseif (function_exists('mam_money_usd_cents')) {
        // Through money.php so there is ONE conversion definition in the repo.
        // From the INTEGER total, never from mam_fee_from_minor(): that is a
        // display string with a thousands comma, and (float) "162,000.00" is
        // 162 — every invoice of ₦1,000 or more was stored ~1000× too small.
        $usdCents = mam_fee_usd_cents_of($total, $cur, $rate);
    }

    $paid = (int) (mam_db_row("SELECT COALESCE(SUM(amount_minor),0) AS s FROM fee_plan_instalments i
        JOIN fee_payment_plans p ON p.id = i.plan_id
        WHERE p.invoice_id = ? AND i.status = 'paid'", [$invoiceId])['s'] ?? 0);
    /* Payments the office recorded (v91, mam_fee_payment_record) are the
     * authority once an invoice has any: they can go DOWN as well as up, because
     * a payment recorded in error is voided and the balance must come back.
     * Without any, the older rule stands — paid never falls below what was stored. */
    $hasPayments = (bool) mam_db_row('SELECT 1 FROM fee_payments WHERE invoice_id = ? LIMIT 1', [$invoiceId]);
    if ($hasPayments) {
        $received = (int) (mam_db_row("SELECT COALESCE(SUM(amount_minor),0) AS s FROM fee_payments WHERE invoice_id = ? AND status = 'recorded'", [$invoiceId])['s'] ?? 0);
        if ($received > $paid) $paid = $received;
    } elseif ($paid < (int) $inv['paid_minor']) {
        $paid = (int) $inv['paid_minor'];
    }
    if ($paid > $total) $paid = $total;

    $status = (string) $inv['status'];
    if ($status !== 'draft' && $status !== 'void') {
        $status = $paid >= $total && $total > 0 ? 'paid' : ($paid > 0 ? 'part_paid' : 'issued');
    }

    mam_db_update('fee_invoices', [
        'gross_minor'   => $gross,
        'waiver_minor'  => $waiver,
        'aid_minor'     => $aid,
        'sibling_minor' => $sibling,
        'total_minor'   => $total,
        'paid_minor'    => $paid,
        'total_usd_cents' => $usdCents,
        'status'        => $status,
        'updated_at'    => date('Y-m-d H:i:s'),
    ], ['id' => $invoiceId]);

    return ['gross_minor' => $gross, 'waiver_minor' => $waiver, 'aid_minor' => $aid,
            'sibling_minor' => $sibling, 'total_minor' => $total, 'paid_minor' => $paid,
            'total_usd_cents' => $usdCents, 'status' => $status];
}

/**
 * Issue the invoice: freeze the rate, set the dates, make it visible to a family.
 *
 * The rate is frozen HERE and nowhere else. A conversion computed on every read
 * would make a family's May statement disagree with itself next year, and the
 * design asks for the rate on the face of the invoice precisely so it does not.
 */
function mam_fee_invoice_issue(int $invoiceId, ?int $actorId = null, ?string $dueOn = null): array {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    if ($inv['status'] === 'void') throw new RuntimeException('invoice_void');
    if ($inv['status'] !== 'draft') throw new RuntimeException('already_issued');
    if ((int) (mam_db_row('SELECT COUNT(*) AS n FROM fee_invoice_lines WHERE invoice_id = ?', [$invoiceId])['n'] ?? 0) === 0) {
        throw new RuntimeException('no_lines');
    }

    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    $dueDays   = (int) mam_setting_num('fee_due_days', MAM_FEE_DUE_DAYS_DEFAULT);
    $graceDays = (int) mam_setting_num('fee_grace_days', MAM_FEE_GRACE_DAYS_DEFAULT);
    $due   = $dueOn ?: date('Y-m-d', strtotime($today . ' +' . $dueDays . ' days'));
    $grace = date('Y-m-d', strtotime($due . ' +' . $graceDays . ' days'));

    $rate = null;
    if (function_exists('mam_usd_to_ngn_rate')) {
        try { $rate = mam_usd_to_ngn_rate(false); } catch (\Throwable $e) { $rate = null; }
    }

    mam_db_update('fee_invoices', [
        'status' => 'issued', 'issued_on' => $today, 'due_on' => $due, 'grace_until' => $grace,
        'fx_rate_usd_ngn' => $rate, 'updated_at' => date('Y-m-d H:i:s'),
    ], ['id' => $invoiceId]);
    $t = mam_fee_recalc($invoiceId);
    mam_audit('fee_invoice_issue', 'fee_invoice', $invoiceId, [
        'ref' => $inv['public_ref'], 'total_minor' => $t['total_minor'], 'currency' => $inv['currency'],
        'due_on' => $due, 'rate' => $rate, 'by' => mam_fee_actor($actorId),
    ]);
    return $t;
}

/** Void an invoice. Keeps the row and the reason — a bill withdrawn is an event. */
function mam_fee_invoice_void(int $invoiceId, string $reason, ?int $actorId = null): void {
    $reason = trim($reason);
    if ($reason === '') throw new InvalidArgumentException('reason_required');
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    if ($inv['status'] === 'void') throw new RuntimeException('already_void');
    if ((int) $inv['paid_minor'] > 0) throw new RuntimeException('has_payments');
    mam_db_update('fee_invoices', [
        'status' => 'void', 'void_reason' => $reason, 'updated_at' => date('Y-m-d H:i:s'),
    ], ['id' => $invoiceId]);
    mam_audit('fee_invoice_void', 'fee_invoice', $invoiceId, ['reason' => $reason, 'by' => mam_fee_actor($actorId)]);
}

/**
 * One invoice, assembled the way the Fees screen reads it: the lines, the four
 * stages named separately, the frozen rate, the live estimate, and the refund
 * rule that applies today.
 */
function mam_fee_invoice_get(int $invoiceId): ?array {
    $inv = mam_db_row(
        'SELECT fi.*, u.name AS student_name, g.name AS guardian_name
           FROM fee_invoices fi
           JOIN users u ON u.id = fi.student_id
      LEFT JOIN users g ON g.id = fi.guardian_id
          WHERE fi.id = ?', [$invoiceId]
    );
    if (!$inv) return null;
    $cur = (string) $inv['currency'];

    $lines = [];
    foreach (mam_db_all('SELECT * FROM fee_invoice_lines WHERE invoice_id = ? ORDER BY sort_order, id', [$invoiceId]) as $l) {
        $lines[] = [
            'id' => (int) $l['id'], 'kind' => $l['kind'], 'label' => $l['label'],
            'qty' => (int) $l['qty'],
            'amount_minor' => (int) $l['amount_minor'],
            'amount' => mam_fee_display((int) $l['amount_minor'], $cur),
            'waiver_minor' => (int) $l['waiver_minor'],
            'waiver' => (int) $l['waiver_minor'] > 0 ? mam_fee_display((int) $l['waiver_minor'], $cur) : null,
            'waiver_reason' => $l['waiver_reason'],
            'net_minor' => (int) $l['amount_minor'] - (int) $l['waiver_minor'],
        ];
    }

    $credits = [];
    foreach (mam_db_all('SELECT * FROM fee_invoice_credits WHERE invoice_id = ? ORDER BY id', [$invoiceId]) as $c) {
        $credits[] = ['id' => (int) $c['id'], 'kind' => $c['kind'],
            'amount_minor' => (int) $c['amount_minor'],
            'amount' => mam_fee_display((int) $c['amount_minor'], $cur), 'note' => $c['note']];
    }

    $total = (int) $inv['total_minor'];
    $due   = $total - (int) $inv['paid_minor'];

    /* The charge estimate. The FROZEN rate is what reconciles; the LIVE rate is
     * what a parent is about to be charged, and the two are stated separately so
     * neither is mistaken for the other. */
    $frozen = $inv['fx_rate_usd_ngn'] !== null ? (float) $inv['fx_rate_usd_ngn'] : null;
    $live   = function_exists('mam_usd_to_ngn_rate') ? mam_usd_to_ngn_rate(false) : null;
    $charge = null;
    if ($cur === 'USD' && $live) {
        $ngn = mam_money_ngn_from_usd_cents($due, $live);
        $charge = [
            'currency' => 'NGN',
            'amount'   => '₦' . number_format($ngn),
            'rate'     => $live,
            'rate_label' => '₦' . number_format((int) round($live)) . ' to $1',
            'estimate' => true,
        ];
    }

    return [
        'id'          => (int) $inv['id'],
        'ref'         => $inv['public_ref'],
        'student_id'  => (int) $inv['student_id'],
        'student_name'=> $inv['student_name'],
        'guardian'    => $inv['guardian_name'],
        'term_label'  => $inv['term_label'],
        'status'      => $inv['status'],
        'currency'    => $cur,
        'issued_on'   => $inv['issued_on'],
        'due_on'      => $inv['due_on'],
        'grace_until' => $inv['grace_until'],
        'overdue_days'=> mam_fee_overdue_days($inv),
        'lines'       => $lines,
        'credits'     => $credits,
        // Each stage named, so the arithmetic on the screen can be followed.
        'gross'       => mam_fee_display((int) $inv['gross_minor'], $cur),
        'waiver'      => (int) $inv['waiver_minor'] > 0 ? mam_fee_display((int) $inv['waiver_minor'], $cur) : null,
        'aid'         => (int) $inv['aid_minor'] > 0 ? mam_fee_display((int) $inv['aid_minor'], $cur) : null,
        'sibling'     => (int) $inv['sibling_minor'] > 0 ? mam_fee_display((int) $inv['sibling_minor'], $cur) : null,
        'total'        => mam_fee_display($total, $cur),
        'paid'         => mam_fee_display((int) $inv['paid_minor'], $cur),
        'due'          => mam_fee_display($due, $cur),
        'due_minor'    => $due,
        'total_minor'  => $total,
        'frozen_rate'  => $frozen,
        'frozen_rate_label' => $frozen ? '₦' . number_format((int) round($frozen)) . ' to $1' : null,
        'charge'       => $charge,
        'plan'         => mam_fee_plan_for($invoiceId),
        /* The honest contrast: what the aid and discounts took off the gross, in
           the invoice's own currency (never a converted sum), and what has been
           paid already. Null when there is nothing to say. */
        'reduced_by'   => (int) $inv['gross_minor'] > $total ? mam_fee_display((int) $inv['gross_minor'] - $total, $cur) : null,
        'paid_so_far'  => (int) $inv['paid_minor'] > 0 ? mam_fee_display((int) $inv['paid_minor'], $cur) : null,
        /* What "pay in 3" would be, worked out by the SAME split the plan uses
           (mam_fee_plan_split), so the button promises exactly what is created. */
        'plan_preview' => $due > 0 && !mam_fee_plan_for($invoiceId) ? (function () use ($due, $cur) {
            $sp = mam_fee_plan_split($due, 3);
            return ['instalments' => 3, 'first' => mam_fee_display($sp[0], $cur), 'each' => mam_fee_display($sp[1], $cur),
                    'same' => $sp[0] === $sp[1], 'total' => mam_fee_display($due, $cur)];
        })() : null,
        'claims'       => mam_fee_claims_for($invoiceId),
        /* What this family asked about the invoice and what the office said (fee-review.php, v100). */
        'queries'      => function_exists('mam_fee_queries_for') ? array_map(static function ($q) use ($cur) {
            return ['id' => (int) $q['id'], 'kind' => (string) $q['kind'], 'message' => (string) $q['message'], 'status' => (string) $q['status'],
                'reply' => $q['office_reply'], 'proposed' => $q['proposed_minor'] !== null ? mam_fee_display((int) $q['proposed_minor'], $cur) : null,
                'instalments' => $q['proposed_instalments'] !== null ? (int) $q['proposed_instalments'] : null,
                'counter' => $q['counter_minor'] !== null ? mam_fee_display((int) $q['counter_minor'], $cur) : null,
                'counter_instalments' => $q['counter_instalments'] !== null ? (int) $q['counter_instalments'] : null,
                'created_at' => (string) $q['created_at']];
        }, mam_fee_queries_for($invoiceId)) : [],
        'note'         => $inv['note'],
        'void_reason'  => $inv['void_reason'],
    ];
}

/** Days past due, or null when it is not overdue. Lagos time decides the date. */
function mam_fee_overdue_days(array $inv): ?int {
    if (empty($inv['due_on']) || in_array($inv['status'], ['paid', 'void', 'draft'], true)) return null;
    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    $d = (int) floor((strtotime($today) - strtotime((string) $inv['due_on'])) / 86400);
    return $d > 0 ? $d : null;
}

/* ─────────────────────────────────────────────────────────────────────────────
   Payment plans
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * "Pay in 3 instalments instead."
 *
 * The plan does not change the total; it changes when each part falls due. So the
 * instalments must SUM to the balance exactly, and the rounding remainder goes on
 * the FIRST one — front-loaded rather than trailing, so a family never discovers a
 * larger final payment than the plan showed them, and never has a rounding
 * shortfall left owing after paying every instalment.
 */
function mam_fee_plan_create(int $invoiceId, int $instalments, ?int $requestedBy = null, ?int $approvedBy = null): array {
    if ($instalments < 2 || $instalments > 12) throw new InvalidArgumentException('bad_instalments');
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    if ($inv['status'] === 'draft') throw new RuntimeException('not_issued');
    if (!mam_fee_editable($inv)) throw new RuntimeException('invoice_closed');
    if (mam_fee_plan_for($invoiceId)) throw new RuntimeException('plan_exists');

    $balance = (int) $inv['total_minor'] - (int) $inv['paid_minor'];
    if ($balance <= 0) throw new RuntimeException('nothing_owing');
    if ($balance < $instalments) throw new RuntimeException('too_small_to_split');

    $planId = mam_db_insert('fee_payment_plans', [
        'invoice_id'   => $invoiceId,
        'instalments'  => $instalments,
        'status'       => 'active',
        'requested_by' => mam_fee_actor($requestedBy),
        'approved_by'  => mam_fee_actor($approvedBy),
        'created_at'   => date('Y-m-d H:i:s'),
    ]);

    $split = mam_fee_plan_split($balance, $instalments);
    $from = (string) ($inv['due_on'] ?: (function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d')));
    for ($i = 1; $i <= $instalments; $i++) {
        mam_db_insert('fee_plan_instalments', [
            'plan_id'      => $planId,
            'seq'          => $i,
            'due_on'       => date('Y-m-d', strtotime($from . ' +' . (($i - 1) * 30) . ' days')),
            'amount_minor' => $split[$i - 1],
            'status'       => 'pending',
        ]);
    }
    mam_audit('fee_plan_create', 'fee_invoice', $invoiceId, ['plan' => $planId, 'instalments' => $instalments, 'balance_minor' => $balance]);
    return mam_fee_plan_for($invoiceId) ?? [];
}

/** The live plan for an invoice, with its instalments. */
function mam_fee_plan_for(int $invoiceId): ?array {
    $p = mam_db_row("SELECT * FROM fee_payment_plans WHERE invoice_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [$invoiceId]);
    if (!$p) return null;
    $inv = mam_db_row('SELECT currency FROM fee_invoices WHERE id = ?', [$invoiceId]);
    $cur = (string) ($inv['currency'] ?? 'USD');
    $rows = [];
    foreach (mam_db_all('SELECT * FROM fee_plan_instalments WHERE plan_id = ? ORDER BY seq', [(int) $p['id']]) as $i) {
        $rows[] = ['seq' => (int) $i['seq'], 'due_on' => $i['due_on'], 'status' => $i['status'],
            'amount_minor' => (int) $i['amount_minor'], 'amount' => mam_fee_display((int) $i['amount_minor'], $cur)];
    }
    // A plan a guardian asked for and the office has not yet agreed is shown as
    // such: the schedule is a proposal until somebody approves it.
    return ['id' => (int) $p['id'], 'instalments' => (int) $p['instalments'],
            'status' => $p['status'], 'approved' => $p['approved_by'] !== null && (int) $p['approved_by'] > 0,
            'schedule' => $rows];
}

/** Cancel a plan. The debt does not go away; the schedule does. */
function mam_fee_plan_cancel(int $planId, string $reason, ?int $actorId = null): void {
    $reason = trim($reason);
    if ($reason === '') throw new InvalidArgumentException('reason_required');
    $p = mam_db_row('SELECT * FROM fee_payment_plans WHERE id = ?', [$planId]);
    if (!$p) throw new RuntimeException('plan_not_found');
    if ($p['status'] !== 'active') throw new RuntimeException('not_active');
    mam_db_update('fee_payment_plans', [
        'status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s'), 'cancel_reason' => $reason,
    ], ['id' => $planId]);
    mam_audit('fee_plan_cancel', 'fee_invoice', (int) $p['invoice_id'], ['plan' => $planId, 'reason' => $reason, 'by' => mam_fee_actor($actorId)]);
}

/* ─────────────────────────────────────────────────────────────────────────────
   The guardian's statement
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * The Fees screen, for one guardian and one child.
 *
 * Scope-gated server-side (`invoices`), which every scope including `billing`
 * grants — a billing-only contact exists to see exactly this.
 *
 * Carries the refund rule that applies TODAY, from the academic calendar, because
 * the design puts "If you withdraw a child" on this screen and the calendar is
 * the only authority on a refund in this repo.
 */
function mam_fee_statement(int $parentId, int $studentId): array {
    if (!mam_parent_can_view($parentId, $studentId)) throw new RuntimeException('forbidden');
    if (!mam_parent_scope_allows($parentId, $studentId, 'invoices')) {
        return ['scope_denied' => true, 'invoices' => [], 'receipts' => []];
    }

    $out = [];
    foreach (mam_db_all(
        "SELECT id FROM fee_invoices WHERE student_id = ? AND status <> 'draft' AND status <> 'void'
          ORDER BY COALESCE(issued_on, created_at) DESC, id DESC", [$studentId]) as $r) {
        $inv = mam_fee_invoice_get((int) $r['id']);
        if ($inv) $out[] = $inv;
    }

    // With nothing owed the figure is still printed ("Due now ₦0.00"), so it takes
    // the family's own currency from their newest invoice, not the academy's
    // default — a naira family was told they owed "$0.00".
    $owedMinor = 0; $cur = $out[0]['currency'] ?? mam_fee_currency();
    foreach ($out as $i) {
        if (in_array($i['status'], ['issued', 'part_paid'], true)) { $owedMinor += $i['due_minor']; $cur = $i['currency']; }
    }

    /* "Nothing is withheld from a child over money." Stated as data so the screen
     * cannot forget it, and so the sentence lives beside the balance rather than
     * in a footer nobody reads. */
    $refund = null;
    if (function_exists('mam_calendar_refund_for')) {
        try { $refund = mam_calendar_refund_for(); } catch (\Throwable $e) { $refund = null; }
    }

    return [
        'scope_denied' => false,
        'currency'   => $cur,
        'owed_minor' => $owedMinor,
        'owed'       => mam_fee_display($owedMinor, $cur),
        'invoices'   => $out,
        'receipts'   => mam_fee_receipts($studentId),
        // Where to send a transfer, so the "I paid by transfer" form can say it.
        'bank'       => function_exists('mam_bank_details') ? mam_bank_details() : null,
        // Off → the portal shows the bank details and the slip upload as THE
        // way to pay, instead of Card/Transfer/USSD that cannot be used.
        'online_pay' => mam_fee_online_available(),
        'refund_rule'=> $refund,
        'assurance'  => 'Nothing is withheld from a child over money — not their lessons, '
                      . 'not their report, and not their safeguarding record.',
        'dunning'    => ['reminder_days' => MAM_FEE_DUNNING_DAYS,
                         'grace_days' => (int) mam_setting_num('fee_grace_days', MAM_FEE_GRACE_DAYS_DEFAULT),
                         'next_step' => 'a conversation with the academy office'],
    ];
}

/**
 * Receipts for a child — the settled payments, newest first.
 *
 * Reads `amount_usd_cents` and NEVER `amount`: that column is the CHARGE
 * currency, and summing NGN into a USD total is the bug the v61 column exists to
 * prevent. A row with no usd_cents is shown with its own charged figure and
 * counted nowhere.
 */
function mam_fee_receipts(int $studentId, int $limit = 25): array {
    $limit = max(1, min(200, $limit));
    /* `applications` carries no email of its own — the address is on `customers`
     * via `applications.customer_id`, which is the join datarights.php uses too.
     * Matching on the address is deliberate and is the same compromise
     * academic-record.php makes for `mail_log`: a payment belongs to an
     * application, an application to a customer, and a customer to a person only
     * by the address they used. A student provisioned under a different address
     * from the one that paid will not see that receipt here, which is a real
     * limitation and better than guessing. */
    $rows = mam_db_all(
        "SELECT p.id, p.reference, p.amount, p.currency, p.amount_usd_cents, p.purpose,
                COALESCE(p.verified_at, p.created_at) AS at
           FROM payments p
           JOIN applications a ON a.id = p.application_id
           JOIN customers  c ON c.id = a.customer_id
           JOIN users      u ON LOWER(u.email) = LOWER(c.email)
          WHERE u.id = ? AND p.status = 'succeeded'
          ORDER BY at DESC LIMIT " . $limit, [$studentId]
    );
    $out = [];
    /* Payments the office recorded against a fee invoice (v91). In the invoice's
     * own currency, never converted — the receipt says what the family paid. */
    foreach (mam_db_all(
        "SELECT fp.id, fp.amount_minor, fp.currency, fp.method, fp.reference, fp.received_on, fi.public_ref
           FROM fee_payments fp JOIN fee_invoices fi ON fi.id = fp.invoice_id
          WHERE fi.student_id = ? AND fp.status = 'recorded'
          ORDER BY fp.received_on DESC, fp.id DESC LIMIT " . $limit, [$studentId]) as $f) {
        $out[] = [
            'id'        => 'fee-' . (int) $f['id'],
            'reference' => $f['reference'] ?: $f['public_ref'],
            'purpose'   => 'Fees · ' . $f['public_ref'],
            'at'        => $f['received_on'],
            'amount'    => mam_fee_display((int) $f['amount_minor'], (string) $f['currency']),
            'charged'   => null,
            'unpriced'  => false,
            'method'    => $f['method'],
        ];
    }
    foreach ($rows as $p) {
        $usd = $p['amount_usd_cents'] !== null ? (int) $p['amount_usd_cents'] : null;
        $out[] = [
            'id'        => (int) $p['id'],
            'reference' => $p['reference'],
            'purpose'   => $p['purpose'] ?: 'tuition',
            'at'        => $p['at'],
            // The honest figure first; the charged one beside it when they differ.
            'amount'    => $usd !== null ? '$' . number_format($usd / 100, 2)
                                         : mam_fee_symbol((string) $p['currency']) . number_format((float) $p['amount'], 2),
            'charged'   => strtoupper((string) $p['currency']) !== 'USD'
                             ? mam_fee_symbol((string) $p['currency']) . number_format((float) $p['amount'])
                             : null,
            'unpriced'  => $usd === null,
        ];
    }
    usort($out, static fn($x, $y) => strcmp((string) $y['at'], (string) $x['at']));
    return array_slice($out, 0, $limit);
}

/* ─────────────────────────────────────────────────────────────────────────────
   Bursary applications
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * Apply for a bursary, on a declared income band.
 *
 * There is no hardship-statement parameter, and adding one would be a decision to
 * reverse the design's reasoning rather than an enhancement. `dependants_in_academy`
 * is collected because it changes the band's meaning, not to be scored.
 *
 * Nothing here touches an application or an admission record. Applying must never
 * affect an admission decision, and the way that stays true is that admissions
 * cannot see this table.
 */
function mam_bursary_apply(int $studentId, int $guardianId, string $incomeBand, array $in = []): int {
    if (!isset(MAM_BURSARY_BANDS[$incomeBand])) throw new InvalidArgumentException('bad_band');
    if (!mam_parent_can_view($guardianId, $studentId)) throw new RuntimeException('forbidden');
    if (mam_db_row("SELECT id FROM bursary_applications WHERE student_id = ? AND status IN ('submitted','assessing')", [$studentId])) {
        throw new RuntimeException('already_open');
    }

    $termId = null; $termLabel = null;
    if (function_exists('mam_calendar_current_term')) {
        try {
            $t = mam_calendar_current_term();
            if (!empty($t['term']) && ($t['source'] ?? '') === 'calendar') $termId = (int) $t['term']['id'];
            $termLabel = (string) ($t['term']['label'] ?? $t['label'] ?? '');
        } catch (\Throwable $e) { /* an unauthored calendar must not stop an application */ }
    }

    $id = mam_db_insert('bursary_applications', [
        'student_id'  => $studentId,
        'guardian_id' => mam_fee_actor($guardianId),
        'term_id'     => $termId,
        'term_label'  => $termLabel,
        'income_band' => $incomeBand,
        'household_size' => isset($in['household_size']) && (int) $in['household_size'] > 0 ? (int) $in['household_size'] : null,
        'dependants_in_academy' => max(1, (int) ($in['dependants_in_academy'] ?? 1)),
        'status'      => 'submitted',
        'created_at'  => date('Y-m-d H:i:s'),
    ]);
    mam_audit('bursary_apply', 'bursary_application', $id, ['student' => $studentId, 'band' => $incomeBand]);
    return $id;
}

/**
 * Decide a bursary application. `awarded` mints the aid award and links it, so
 * the decision and the entitlement cannot drift apart.
 *
 * `awarded_pct` may be BELOW the band's indicative figure — a committee weighing a
 * finite pool — but never above it, because the table is published and a family
 * that reads it is entitled to the answer it gives.
 */
function mam_bursary_decide(int $appId, string $status, ?int $actorId, string $outcomeNote, ?float $pct = null): array {
    if (!in_array($status, ['awarded', 'declined', 'withdrawn', 'assessing'], true)) throw new InvalidArgumentException('bad_status');
    $a = mam_db_row('SELECT * FROM bursary_applications WHERE id = ?', [$appId]);
    if (!$a) throw new RuntimeException('application_not_found');
    if (!in_array($a['status'], ['submitted', 'assessing'], true)) throw new RuntimeException('already_decided');

    if ($status === 'assessing') {
        mam_db_update('bursary_applications', ['status' => 'assessing'], ['id' => $appId]);
        return ['id' => $appId, 'status' => 'assessing'];
    }

    $outcomeNote = trim($outcomeNote);
    if ($outcomeNote === '') throw new InvalidArgumentException('outcome_note_required');

    $awardId = null;
    if ($status === 'awarded') {
        $band = MAM_BURSARY_BANDS[$a['income_band']] ?? null;
        $ceiling = $band['pct'] ?? null;
        if ($pct === null) $pct = $ceiling;
        if ($pct === null || $pct <= 0) throw new InvalidArgumentException('bad_pct');
        if ($ceiling !== null && $pct > $ceiling) throw new RuntimeException('above_published_band');
        $awardId = mam_fee_aid_award((int) $a['student_id'], 'bursary', [
            'pct' => $pct, 'term_id' => $a['term_id'], 'term_label' => $a['term_label'],
            'basis' => 'Income band: ' . ($band['label'] ?? $a['income_band']),
        ], $actorId);
    }

    mam_db_update('bursary_applications', [
        'status' => $status, 'awarded_pct' => $status === 'awarded' ? $pct : null,
        'award_id' => $awardId, 'decided_by' => mam_fee_actor($actorId),
        'decided_at' => date('Y-m-d H:i:s'), 'outcome_note' => $outcomeNote,
    ], ['id' => $appId]);
    mam_audit('bursary_decide', 'bursary_application', $appId, ['status' => $status, 'pct' => $pct, 'award' => $awardId]);
    return ['id' => $appId, 'status' => $status, 'award_id' => $awardId, 'awarded_pct' => $pct];
}

/** The bands, for the apply form. Labels and indicative percentages, published. */
function mam_bursary_bands(): array {
    $out = [];
    foreach (MAM_BURSARY_BANDS as $k => $b) {
        $out[] = ['code' => $k, 'label' => $b['label'], 'indicative_pct' => $b['pct']];
    }
    return $out;
}

/** A guardian's view of their own bursary applications for one child. */
function mam_bursary_for_guardian(int $parentId, int $studentId): array {
    if (!mam_parent_can_view($parentId, $studentId)) throw new RuntimeException('forbidden');
    $rows = mam_db_all(
        'SELECT id, income_band, status, awarded_pct, outcome_note, created_at, decided_at
           FROM bursary_applications WHERE student_id = ? ORDER BY id DESC', [$studentId]
    );
    foreach ($rows as &$r) {
        $r['band_label'] = MAM_BURSARY_BANDS[$r['income_band']]['label'] ?? $r['income_band'];
        // The assessor's private `note` is deliberately not selected above.
    }
    unset($r);
    return $rows;
}


/* ─────────────────────────────────────────────────────────────────────────────
   The office's side: payments received, plans agreed, reminders sent
   (schema v91; HANDOFF §4t). v87 built invoices, aid and plans and gave the
   office no way to act on any of them — no invoice could be raised, no bursary
   decided, nothing marked paid. These are what the console's actions call.
   ───────────────────────────────────────────────────────────────────────────── */

const MAM_FEE_PAY_METHODS = ['transfer' => 'Bank transfer', 'cash' => 'Cash', 'pos' => 'POS terminal', 'card' => 'Card', 'other' => 'Other'];

/**
 * Record money received against an issued invoice: one row per payment, in the
 * invoice's own currency. Refused on a draft (nothing is owed yet), a void
 * invoice, and for more than is still due — an overpayment is a conversation
 * and a refund, not a negative balance.
 */
function mam_fee_payment_record(int $invoiceId, $amount, string $method, ?int $actorId = null, array $opts = []): int {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    if ($inv['status'] === 'draft') throw new RuntimeException('not_issued');
    if ($inv['status'] === 'void') throw new RuntimeException('invoice_void');
    if (!isset(MAM_FEE_PAY_METHODS[$method])) throw new InvalidArgumentException('bad_method');
    $minor = mam_fee_to_minor($amount);
    if ($minor <= 0) throw new InvalidArgumentException('bad_amount');
    $due = (int) $inv['total_minor'] - (int) $inv['paid_minor'];
    if ($due <= 0) throw new RuntimeException('nothing_owing');
    if ($minor > $due) throw new RuntimeException('more_than_due');
    $on = trim((string) ($opts['received_on'] ?? ''));
    if ($on === '') $on = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $on)) throw new InvalidArgumentException('bad_date');
    $ref = trim((string) ($opts['reference'] ?? ''));
    /* One bank reference is one payment. Two people recording the same transfer
     * (or a guardian's reported transfer verified after the office already typed
     * it in) both succeeded before, and the invoice was credited twice. Compared
     * on the normalised key, so "GTB 1182" and "gtb-1182" are one reference. */
    // The claim being verified holds this reference itself (pending, then
    // verified): `claim_id` keeps the guard from refusing the payment it becomes.
    if ($ref !== '' && mam_fee_reference_used($ref, isset($opts['claim_id']) ? (int) $opts['claim_id'] : null)) throw new RuntimeException('reference_reused');

    $id = mam_db_insert('fee_payments', [
        'invoice_id'   => $invoiceId,
        'amount_minor' => $minor,
        'currency'     => (string) $inv['currency'],
        'method'       => $method,
        'reference'    => $ref !== '' ? mb_substr($ref, 0, 120) : null,
        'received_on'  => $on,
        'note'         => trim((string) ($opts['note'] ?? '')) !== '' ? mb_substr(trim((string) $opts['note']), 0, 500) : null,
        'status'       => 'recorded',
        'recorded_by'  => mam_fee_actor($actorId),
        'created_at'   => date('Y-m-d H:i:s'),
    ]);
    $t = mam_fee_recalc($invoiceId);
    mam_fee_plan_allocate($invoiceId);
    mam_audit('fee_payment_record', 'fee_invoice', $invoiceId, [
        'payment' => $id, 'minor' => $minor, 'method' => $method, 'ref' => $ref, 'by' => mam_fee_actor($actorId),
    ]);
    return $id;
}

/** Void a payment recorded in error. The row stays, with the reason; the balance comes back. */
function mam_fee_payment_void(int $paymentId, string $reason, ?int $actorId = null): void {
    $reason = trim($reason);
    if ($reason === '') throw new InvalidArgumentException('reason_required');
    $p = mam_db_row('SELECT * FROM fee_payments WHERE id = ?', [$paymentId]);
    if (!$p) throw new RuntimeException('payment_not_found');
    if ($p['status'] === 'void') throw new RuntimeException('already_void');
    mam_db_update('fee_payments', ['status' => 'void', 'void_reason' => mb_substr($reason, 0, 500), 'voided_at' => date('Y-m-d H:i:s')], ['id' => $paymentId]);
    mam_fee_recalc((int) $p['invoice_id']);
    mam_fee_plan_allocate((int) $p['invoice_id']);
    mam_audit('fee_payment_void', 'fee_invoice', (int) $p['invoice_id'], ['payment' => $paymentId, 'reason' => $reason, 'by' => mam_fee_actor($actorId)]);
}

/** Every payment on an invoice, recorded and void, oldest first. */
function mam_fee_payments_for(int $invoiceId): array {
    return mam_db_all('SELECT fp.*, u.name AS recorded_by_name FROM fee_payments fp
        LEFT JOIN users u ON u.id = fp.recorded_by WHERE fp.invoice_id = ? ORDER BY fp.received_on, fp.id', [$invoiceId]);
}

/**
 * Mark a plan's instalments paid, in order, as far as the money received
 * covers them — and back to pending when a void takes it away. The plan never
 * holds money of its own; it is a schedule laid over `paid_minor`.
 */
function mam_fee_plan_allocate(int $invoiceId): void {
    $p = mam_db_row("SELECT id FROM fee_payment_plans WHERE invoice_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [$invoiceId]);
    if (!$p) return;
    if (!mam_db_row('SELECT 1 FROM fee_payments WHERE invoice_id = ? LIMIT 1', [$invoiceId])) return;
    $received = (int) (mam_db_row("SELECT COALESCE(SUM(amount_minor),0) AS s FROM fee_payments WHERE invoice_id = ? AND status = 'recorded'", [$invoiceId])['s'] ?? 0);
    // The plan was laid over the balance at the time, so money paid before it
    // existed is not this plan's: count only what came in on top of that.
    $planned = (int) (mam_db_row('SELECT COALESCE(SUM(amount_minor),0) AS s FROM fee_plan_instalments WHERE plan_id = ?', [(int) $p['id']])['s'] ?? 0);
    $inv = mam_db_row('SELECT total_minor FROM fee_invoices WHERE id = ?', [$invoiceId]);
    $before = max(0, (int) $inv['total_minor'] - $planned);
    $left = max(0, $received - $before);
    $allPaid = true; $newlyPaid = false;
    foreach (mam_db_all('SELECT id, amount_minor, status FROM fee_plan_instalments WHERE plan_id = ? ORDER BY seq', [(int) $p['id']]) as $i) {
        $covered = $left >= (int) $i['amount_minor'];
        if ($covered) $left -= (int) $i['amount_minor'];
        else $allPaid = false;
        $want = $covered ? 'paid' : 'pending';
        if ($i['status'] !== $want) {
            mam_db_update('fee_plan_instalments', ['status' => $want, 'paid_at' => $want === 'paid' ? date('Y-m-d H:i:s') : null], ['id' => (int) $i['id']]);
            if ($want === 'paid') $newlyPaid = true;
        }
    }
    // A cleared instalment starts the reminder ladder afresh for the next one.
    if ($newlyPaid) mam_db_update('fee_invoices', ['dunning_stage' => 0], ['id' => $invoiceId]);
    if ($allPaid) mam_db_update('fee_payment_plans', ['status' => 'completed'], ['id' => (int) $p['id']]);
}

/**
 * The office agrees a plan a guardian asked for. Until then the guardian sees it
 * as a request, and reminders keep to the invoice's own due date.
 */
function mam_fee_plan_approve(int $planId, ?int $actorId): void {
    $p = mam_db_row('SELECT * FROM fee_payment_plans WHERE id = ?', [$planId]);
    if (!$p) throw new RuntimeException('plan_not_found');
    if ($p['status'] !== 'active') throw new RuntimeException('not_active');
    if ($p['approved_by'] !== null && (int) $p['approved_by'] > 0) throw new RuntimeException('already_approved');
    $by = mam_fee_actor($actorId);
    if ($by === null) throw new InvalidArgumentException('approver_required');
    mam_db_update('fee_payment_plans', ['approved_by' => $by], ['id' => $planId]);
    // The dates that count are the instalments' now, so the reminders start again.
    mam_db_update('fee_invoices', ['dunning_stage' => 0], ['id' => (int) $p['invoice_id']]);
    mam_audit('fee_plan_approve', 'fee_invoice', (int) $p['invoice_id'], ['plan' => $planId, 'by' => $by]);
}

/**
 * Overdue reminders to the billing guardian, on the published ladder
 * (MAM_FEE_DUNNING_DAYS: the due date, then three and seven days after it).
 *
 * One email per invoice per run at most, and only ever FORWARD: an invoice
 * found already a week late gets the seven-day note once, not three notes at
 * once. After the last step the next step is a person — nothing here, or
 * anywhere, suspends a child's lessons, report or record over money. A plan the
 * office approved moves the date that counts to the next unpaid instalment.
 */
function mam_fee_dunning_sweep(int $limit = 100): int {
    if (function_exists('mam_automation_on') && !mam_automation_on('fee_reminders')) return 0;
    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    $appUrl = rtrim((string) mam_env('APP_URL', ''), '/');
    $sent = 0;
    $rows = mam_db_all(
        "SELECT fi.*, g.email AS guardian_email, g.name AS guardian_name, s.name AS student_name
           FROM fee_invoices fi
           JOIN users g ON g.id = fi.guardian_id
           JOIN users s ON s.id = fi.student_id
          WHERE fi.status IN ('issued','part_paid') AND fi.due_on IS NOT NULL AND fi.due_on <= ?
            AND fi.dunning_stage < ?
          ORDER BY fi.due_on, fi.id LIMIT " . max(1, $limit),
        [$today, count(MAM_FEE_DUNNING_DAYS)]
    );
    foreach ($rows as $inv) {
        if ((string) $inv['guardian_email'] === '') continue;
        // A family asking about this invoice is not chased about it until the office has answered (fee-review.php).
        if (function_exists('mam_fee_query_open') && mam_fee_query_open((int) $inv['id'])) continue;
        $dueOn = (string) $inv['due_on'];
        $plan = mam_db_row("SELECT id FROM fee_payment_plans WHERE invoice_id = ? AND status = 'active' AND approved_by IS NOT NULL ORDER BY id DESC LIMIT 1", [(int) $inv['id']]);
        if ($plan) {
            $next = mam_db_row("SELECT due_on FROM fee_plan_instalments WHERE plan_id = ? AND status = 'pending' ORDER BY seq LIMIT 1", [(int) $plan['id']]);
            if (!$next) continue;
            $dueOn = (string) $next['due_on'];
        }
        $late = (int) floor((strtotime($today) - strtotime($dueOn)) / 86400);
        if ($late < 0) continue;
        $stage = 0;
        foreach (MAM_FEE_DUNNING_DAYS as $i => $d) if ($late >= $d) $stage = $i + 1;
        if ($stage <= (int) $inv['dunning_stage']) continue;
        // Claim the step first, so two overlapping runs cannot both send it.
        $won = mam_db()->prepare('UPDATE fee_invoices SET dunning_stage = ?, dunning_last = ? WHERE id = ? AND dunning_stage = ?');
        $won->execute([$stage, date('Y-m-d H:i:s'), (int) $inv['id'], (int) $inv['dunning_stage']]);
        if ($won->rowCount() < 1) continue;
        $due = mam_fee_display((int) $inv['total_minor'] - (int) $inv['paid_minor'], (string) $inv['currency']);
        $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
        $first = trim(explode(' ', (string) $inv['guardian_name'])[0] ?? '') ?: 'there';
        $lead = $late === 0
            ? 'The fees for ' . $h($inv['student_name']) . ' (' . $h($inv['public_ref']) . ') fall due today.'
            : 'The fees for ' . $h($inv['student_name']) . ' (' . $h($inv['public_ref']) . ') were due on ' . $h($dueOn) . ' and ' . $h($due) . ' is still outstanding.';
        $last = $stage >= count(MAM_FEE_DUNNING_DAYS);
        $inner = "<h2 style='font-family:Georgia,serif;margin:0 0 12px;font-size:22px;color:#1A120B'>"
            . ($late === 0 ? 'A reminder: fees due today' : 'Fees outstanding') . "</h2>"
            . "<p style='color:#4A3624;font-size:15px'>Hi " . $h($first) . " — {$lead}</p>"
            . "<p style='color:#4A3624;font-size:15px'>Amount due: <strong>" . $h($due) . "</strong>.</p>"
            . ($last ? "<p style='color:#4A3624;font-size:15px'>This is our last automatic reminder. If paying is difficult right now, reply to this email or call the academy office — a payment plan or a bursary may help, and nothing about " . $h($inv['student_name']) . "'s lessons, report or record is held back over fees.</p>"
                     : "<p style='color:#4A3624;font-size:15px'>If you have already paid, thank you — please ignore this. Nothing about " . $h($inv['student_name']) . "'s lessons, report or record is held back over fees.</p>")
            . ($appUrl !== '' ? mam_email_button($appUrl . '/portal/parent/', 'See the invoice') : '');
        $html = mam_email_layout([
            'header' => 'MAM ACADEMY',
            'preheader' => ($late === 0 ? 'Fees due today for ' : 'Fees outstanding for ') . (string) $inv['student_name'],
            'reason' => 'You received this because you are the billing contact for ' . (string) $inv['student_name'] . ' at MAM Academy.',
            'body' => $inner,
        ]);
        $ok = mam_send((string) $inv['guardian_email'], ($late === 0 ? 'Fees due today: ' : 'Fees outstanding: ') . (string) $inv['public_ref'], $html, 'fee_reminder', true);
        mam_audit('fee_reminder', 'fee_invoice', (int) $inv['id'], ['stage' => $stage, 'late_days' => $late, 'sent' => $ok]);
        if ($ok) $sent++;
    }
    return $sent;
}

/* ─────────────────────────────────────────────────────────────────────────────
   Paying a fee invoice online (schema v92)

   The guardian's Pay button. The charge is an ordinary `payments` row
   (purpose 'fee'), so the interactive verify and both webhooks settle it
   through mam_payment_settle() — the one race-safe claim every other charge
   uses — and settlement then records an ordinary `fee_payments` row, so the
   office sees an online payment exactly where it sees a bank transfer it
   typed in. Nothing here holds money of its own.

   Three things are easy to get wrong:
   - What is CREDITED is `fee_minor`, in the invoice's own currency, fixed when
     Pay was pressed. The naira charge is a conversion at today's rate; a
     dollar invoice must never be credited with whatever the naira came to.
   - The balance can shrink between Pay and settlement (the office records a
     cash payment in the meantime). The gateway has the money either way, so
     settlement credits what is still owed and records the rest as an
     overpayment for the office to refund — it never throws the money away
     and never drives a balance negative (`more_than_due` would refuse it).
   - The charge is compared against `amount_minor` (kobo, an integer), never
     `amount * 100`, which is a float and can land a hair above the kobo the
     gateway reports and fail a payment that was exact.
   ───────────────────────────────────────────────────────────────────────────── */

/**
 * What a fee charge costs at the gateway, which charges in naira.
 * NGN invoice: the balance itself, to the kobo. USD invoice: today's rate —
 * the same rate the statement's "You will be charged" sentence used.
 * @return array{kobo:int, usd_cents:?int, rate:?float}
 */
function mam_fee_online_quote(string $currency, int $feeMinor): array {
    $rate = function_exists('mam_usd_to_ngn_rate') ? (float) mam_usd_to_ngn_rate(false) : 0.0;
    if ($currency === 'NGN') {
        return ['kobo' => $feeMinor, 'usd_cents' => $rate > 0 ? (int) round($feeMinor / $rate) : null, 'rate' => $rate > 0 ? $rate : null];
    }
    if ($currency === 'USD') {
        if ($rate <= 0) throw new RuntimeException('no_exchange_rate');
        return ['kobo' => mam_money_ngn_from_usd_cents($feeMinor, $rate) * 100, 'usd_cents' => $feeMinor, 'rate' => $rate];
    }
    throw new RuntimeException('currency_not_payable_online');
}

/**
 * Does this student pay their own fees? Only an ADULT (date of birth says 18 or
 * over — unknown age is never treated as adult) with no linked guardian.
 */
function mam_fee_student_self_pays(int $studentId): bool {
    if (function_exists('mam_parent_guardians_of') && mam_parent_guardians_of($studentId)) return false;
    return function_exists('mam_vetting_student_is_minor') && mam_vetting_student_is_minor($studentId) === false;
}

/**
 * Open a gateway charge for (part of) an invoice. Does NOT talk to the gateway —
 * the route does — so this is testable and the refusals are the library's.
 *
 * @param ?int $feeMinor  how much of the balance, in the invoice currency; null = all of it
 * @return array the payments row, plus 'quote'
 */
function mam_fee_online_start(int $parentId, int $invoiceId, ?int $feeMinor, string $provider = 'paystack'): array {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    $sid = (int) $inv['student_id'];
    // The payer: a guardian with the payments grant, or the adult student
    // paying their own invoice (named as its payer, mam_fee_student_self_pays).
    $selfPayer = $parentId === $sid && (int) $inv['guardian_id'] === $sid;
    if (!$selfPayer && (!mam_parent_can_view($parentId, $sid) || !mam_parent_scope_allows($parentId, $sid, 'payments'))) {
        throw new RuntimeException('forbidden');
    }
    if (!in_array($inv['status'], ['issued', 'part_paid'], true)) throw new RuntimeException('not_payable');
    $due = (int) $inv['total_minor'] - (int) $inv['paid_minor'];
    if ($due <= 0) throw new RuntimeException('nothing_owing');
    $amt = $feeMinor ?? $due;
    if ($amt <= 0) throw new InvalidArgumentException('bad_amount');
    if ($amt > $due) throw new RuntimeException('more_than_due');

    $q = mam_fee_online_quote((string) $inv['currency'], $amt);
    if ($q['kobo'] < 100) throw new InvalidArgumentException('bad_amount'); // gateways refuse under ₦1

    // A fresh reference per press: a gateway refuses a reference it has seen,
    // and an abandoned attempt is a harmless pending row.
    $ref = 'FEE' . $invoiceId . '-' . strtoupper(bin2hex(random_bytes(5)));
    $now = date('Y-m-d H:i:s');
    $id = mam_db_insert('payments', [
        'application_id'   => null,
        'reference'        => $ref,
        'provider'         => $provider,
        'purpose'          => 'fee',
        'status'           => 'pending',
        'amount'           => number_format($q['kobo'] / 100, 2, '.', ''),
        'currency'         => 'NGN',
        'amount_minor'     => $q['kobo'],
        'amount_usd_cents' => $q['usd_cents'],
        'fx_rate_usd_ngn'  => $q['rate'],
        'fx_backfilled'    => 0,
        'fee_invoice_id'   => $invoiceId,
        'fee_minor'        => $amt,
        'fee_payer_id'     => $parentId,
        'created_at'       => $now,
        'updated_at'       => $now,
    ]);
    mam_audit('fee_online_start', 'fee_invoice', $invoiceId, ['payment' => $id, 'ref' => $ref, 'minor' => $amt, 'kobo' => $q['kobo'], 'by' => $parentId]);
    $row = mam_db_row('SELECT * FROM payments WHERE id = ?', [$id]);
    $row['quote'] = $q;
    return $row;
}

/** The fee_payments method an online charge is recorded under, from the gateway's channel. */
function mam_fee_online_method(?array $providerData): string {
    $ch = strtolower((string) ($providerData['channel'] ?? $providerData['payment_type'] ?? ''));
    if ($ch === 'card') return 'card';
    if (in_array($ch, ['bank', 'bank_transfer', 'banktransfer', 'account'], true)) return 'transfer';
    return 'other';
}

/**
 * Settlement for purpose 'fee'. Called by mam_payment_settle() AFTER its atomic
 * claim, so it runs once per charge; the reference check below makes it safe to
 * call again anyway. Never throws — the money has arrived whatever happens here.
 */
function mam_payment_settle_fee(array $payment, ?array $providerData = null): void {
    $ref = (string) $payment['reference'];
    try {
        $invId = (int) ($payment['fee_invoice_id'] ?? 0);
        $want  = (int) ($payment['fee_minor'] ?? 0);
        $inv   = $invId ? mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invId]) : null;
        if (!$inv || $want <= 0) {
            mam_log('error', 'fee_online_unmatched', ['ref' => $ref, 'invoice' => $invId]);
            mam_audit('fee_online_unmatched', 'payment', (int) ($payment['id'] ?? 0), ['ref' => $ref]);
            return;
        }
        if (mam_db_row('SELECT 1 FROM fee_payments WHERE invoice_id = ? AND reference = ?', [$invId, $ref])) return;
        // Idempotent for a fully-unapplied payment too (nothing credited, the
        // whole sum recorded as owed back): a re-run must not record it twice.
        if (mam_db_row('SELECT 1 FROM fee_online_unapplied WHERE reference = ?', [$ref])) return;

        $cur  = (string) $inv['currency'];
        $due  = in_array($inv['status'], ['issued', 'part_paid'], true) ? (int) $inv['total_minor'] - (int) $inv['paid_minor'] : 0;
        $take = max(0, min($want, $due));
        $over = $want - $take;
        $prov = ucfirst((string) ($payment['provider'] ?? 'online'));
        if ($take > 0) {
            mam_fee_payment_record($invId, mam_fee_from_minor($take), mam_fee_online_method($providerData), null, [
                'reference' => $ref,
                'note' => 'Paid online through ' . $prov
                    . ($over > 0 ? '. ' . mam_fee_display($over, $cur) . ' more than the balance was taken — refund it.' : '.'),
            ]);
        }
        if ($over > 0) {
            // The balance shrank between Pay and settlement (or the invoice was
            // voided). The family paid it; the office owes it back — and owes a
            // record of having dealt with it, so it is a row somebody resolves.
            try {
                mam_db_insert('fee_online_unapplied', ['reference' => $ref, 'invoice_id' => $invId, 'over_minor' => $over,
                    'currency' => $cur, 'status' => 'open', 'created_at' => date('Y-m-d H:i:s')]);
            } catch (\Throwable $e) {
                // Only a UNIQUE(reference) clash means "already recorded". Anything
                // else is money the family is owed with no record of it — this used
                // to swallow every error as if it were a duplicate.
                if (!mam_db_is_unique_violation($e)) {
                    mam_log('error', 'fee_online_unapplied_failed', ['ref' => $ref, 'err' => $e->getMessage()]);
                    throw $e;
                }
            }
            mam_log('warn', 'fee_online_overpaid', ['ref' => $ref, 'invoice' => $invId, 'over_minor' => $over]);
            mam_audit('fee_online_overpaid', 'fee_invoice', $invId, ['ref' => $ref, 'over_minor' => $over, 'currency' => $cur]);
        }
        mam_fee_online_receipt($payment, $inv, $take, $over);
    } catch (\Throwable $e) {
        // Logged AND rethrown: settlement runs this as a retryable job
        // (mam_payment_settle_effects), and a swallowed failure read as "done" —
        // money taken, invoice never credited, nothing to retry it.
        mam_log('error', 'fee_online_settle_failed', ['ref' => $ref, 'err' => $e->getMessage()]);
        throw $e;
    }
}

/**
 * Who the payer is to the learner whose fees these are: 'self' (an adult paying
 * their own fees), 'guardian', or 'other' (somebody the records do not link).
 * Reads the identity module first — the same PERSON behind two logins is
 * still "self", and an active guardianship (or one under review at 18) is a
 * guardian — then the account-level parent_links. Never inferred from an
 * email address.
 */
function mam_fee_payer_relationship(int $payerId, int $studentId): string {
    if ($payerId <= 0 || $studentId <= 0) return 'other';
    if ($payerId === $studentId) return 'self';
    try {
        if (function_exists('mam_id_person_for_user')) {
            $pp = mam_id_person_for_user($payerId);
            $sp = mam_id_person_for_user($studentId);
            if ($pp && $sp) {
                if ($pp === $sp) return 'self';
                if (mam_db_row("SELECT 1 FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ? AND status IN ('active','review')", [$pp, $sp])) return 'guardian';
            }
        }
        if (mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [$payerId, $studentId])) return 'guardian';
    } catch (\Throwable $e) {
        mam_log('warn', 'fee_payer_relationship_failed', ['payer' => $payerId, 'student' => $studentId, 'err' => $e->getMessage()]);
    }
    return 'other';
}

/** "your fees" / "Ada's fees" / "your child's fees" — whose fees, in the reader's words. */
function mam_fee_whose_fees(string $relationship, ?string $studentName): string {
    $first = trim(explode(' ', trim((string) $studentName))[0] ?? '');
    if ($relationship === 'self') return 'your fees';
    if ($first !== '') return $first . "'s fees";
    return $relationship === 'guardian' ? "your child's fees" : "the learner's fees";
}

/** A receipt to whoever pressed Pay. Best-effort; a mail outage does not undo a payment. */
function mam_fee_online_receipt(array $payment, array $inv, int $taken, int $over): void {
    $payer = mam_db_row('SELECT name, email FROM users WHERE id = ?', [(int) ($payment['fee_payer_id'] ?? 0)]);
    if (!$payer || !filter_var((string) $payer['email'], FILTER_VALIDATE_EMAIL)) return;
    $stu = mam_db_row('SELECT name FROM users WHERE id = ?', [(int) $inv['student_id']]);
    // An adult paying their own fees was told "towards your child's fees" (or
    // their own name in the third person). Worded by who the payer is to them.
    $rel = mam_fee_payer_relationship((int) ($payment['fee_payer_id'] ?? 0), (int) $inv['student_id']);
    $whose = mam_fee_whose_fees($rel, $stu['name'] ?? null);
    $cur = (string) $inv['currency'];
    $now = mam_db_row('SELECT total_minor, paid_minor FROM fee_invoices WHERE id = ?', [(int) $inv['id']]);
    $left = $now ? max(0, (int) $now['total_minor'] - (int) $now['paid_minor']) : 0;
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $first = trim(explode(' ', (string) $payer['name'])[0] ?? '') ?: 'there';
    $appUrl = rtrim((string) mam_env('APP_URL', ''), '/');
    $inner = "<h2 style='font-family:Georgia,serif;margin:0 0 12px;font-size:22px;color:#1A120B'>Payment received</h2>"
        . "<p style='color:#4A3624;font-size:15px'>Hi " . $h($first) . " — thank you. We have received <strong>"
        . $h(mam_fee_display($taken + $over, $cur)) . "</strong> towards " . $h($whose) . " ("
        . $h($inv['public_ref']) . ", " . $h($inv['term_label']) . ").</p>"
        . "<p style='color:#4A3624;font-size:15px'>Reference: <strong>" . $h($payment['reference']) . "</strong>. "
        . ($left > 0 ? 'Still to pay on this invoice: <strong>' . $h(mam_fee_display($left, $cur)) . '</strong>.' : 'This invoice is now paid in full.') . "</p>"
        . ($over > 0 ? "<p style='color:#4A3624;font-size:15px'>" . $h(mam_fee_display($over, $cur))
            . " of this was more than the balance by the time it cleared. The academy office will refund it to you.</p>" : '')
        . ($appUrl !== '' ? mam_email_button($appUrl . '/portal/parent/', 'See your statement') : '');
    $html = mam_email_layout([
        'header' => 'MAM ACADEMY',
        'preheader' => 'Payment received towards ' . $whose,
        'reason' => 'You received this because you paid a fee invoice at MAM Academy.',
        'body' => $inner,
    ]);
    mam_send((string) $payer['email'], 'Payment received: ' . (string) $inv['public_ref'], $html, 'fee_receipt', true);
}

/* ─────────────────────────────────────────────────────────────────────────────
   A guardian reports a bank transfer (schema v93)

   Most families pay by transfer. The bank instructions told them to EMAIL the
   slip and promised confirmation in 24 hours, and nothing recorded either half:
   the slip sat in an inbox, the office matched it by eye, and a family had no
   way to see that it had arrived. Now the guardian reports it on the invoice
   and the office confirms it against the bank statement.

   The rules are NGG's offline-payment rules, which were each learnt the hard
   way there:
   - The file's BYTES decide its type, never the label the browser sent.
   - A slip is evidence for one payment, ever (UNIQUE evidence hash), and a bank
     reference is one payment, ever — already credited or already claimed.
   - A reference the office REJECTED cannot come back next week with a new
     photo; the family is sent to the office instead.
   - Confirming means RETYPING the reference and the amount from the statement,
     not ticking a box beside the figures the claim already shows.
   - The verify is CLAIMED (pending → verified, compare-and-set) so two people
     cannot both credit it, and REVERTED if recording the payment fails, so a
     claim never reads verified on an invoice that was not credited.
   ───────────────────────────────────────────────────────────────────────────── */

const MAM_FEE_EVIDENCE_MAX   = 5 * 1024 * 1024;
const MAM_FEE_EVIDENCE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
const MAM_FEE_REF_MIN        = 6;
const MAM_FEE_REASON_MIN     = 8;

/** A reference as it is compared: upper case, letters and digits only. */
function mam_fee_ref_key(string $ref): string { return strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $ref)); }

/**
 * Is this bank reference already money on an invoice, or already claimed? A
 * VERIFIED claim counts too (v116): one for an application charge settles a
 * `payments` row and leaves no fee_payments row behind to find.
 */
function mam_fee_reference_used(string $ref, ?int $ignoreClaim = null): bool {
    $k = mam_fee_ref_key($ref);
    if ($k === '') return false;
    foreach (mam_db_all("SELECT reference FROM fee_payments WHERE status = 'recorded' AND reference IS NOT NULL AND reference <> ''") as $r) {
        if (mam_fee_ref_key((string) $r['reference']) === $k) return true;
    }
    $c = mam_db_row("SELECT id FROM fee_transfer_claims WHERE reference_key = ? AND status IN ('pending','verified')" . ($ignoreClaim ? ' AND id <> ' . (int) $ignoreClaim : '') . ' LIMIT 1', [$k]);
    return (bool) $c;
}

function mam_fee_evidence_dir(): string {
    $d = MAM_STORAGE . '/uploads/fee-evidence';   // under uploads/, so the backup carries it
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}

/** Decode and check a slip: a real image or PDF, within the size bound. */
function mam_fee_evidence_decode(string $dataUrl): array {
    if (!preg_match('#^data:([a-z]+/[a-z.+-]+);base64,(.+)$#s', $dataUrl, $mm)) return ['ok' => false, 'error' => 'evidence_required'];
    if (strlen($mm[2]) > (int) (MAM_FEE_EVIDENCE_MAX * 1.4)) return ['ok' => false, 'error' => 'evidence_too_large'];
    $bytes = base64_decode($mm[2], true);
    if ($bytes === false || $bytes === '') return ['ok' => false, 'error' => 'evidence_unreadable'];
    if (strlen($bytes) > MAM_FEE_EVIDENCE_MAX) return ['ok' => false, 'error' => 'evidence_too_large'];
    $type = '';
    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) $type = 'image/jpeg';
    elseif (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) $type = 'image/png';
    elseif (strncmp($bytes, 'RIFF', 4) === 0 && substr($bytes, 8, 4) === 'WEBP') $type = 'image/webp';
    elseif (strncmp($bytes, '%PDF-', 5) === 0) $type = 'application/pdf';
    if ($type === '') return ['ok' => false, 'error' => 'evidence_type'];
    if ($type !== 'application/pdf') {
        $info = @getimagesizefromstring($bytes);
        if (!$info || $info[0] < 200 || $info[1] < 200) return ['ok' => false, 'error' => 'evidence_too_small'];
    }
    return ['ok' => true, 'bytes' => $bytes, 'type' => $type, 'sha' => hash('sha256', $bytes)];
}

/**
 * A guardian reports a transfer. Validates the whole claim before writing
 * anything. Throws RuntimeException(code) / InvalidArgumentException(code).
 */
function mam_fee_transfer_claim(int $parentId, int $invoiceId, array $in): int {
    $inv = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) throw new RuntimeException('invoice_not_found');
    $sid = (int) $inv['student_id'];
    if (!mam_parent_can_view($parentId, $sid) || !mam_parent_scope_allows($parentId, $sid, 'payments')) throw new RuntimeException('forbidden');
    if (!in_array($inv['status'], ['issued', 'part_paid'], true)) throw new RuntimeException('not_payable');
    $due = (int) $inv['total_minor'] - (int) $inv['paid_minor'];
    if ($due <= 0) throw new RuntimeException('nothing_owing');
    if (mam_db_row("SELECT id FROM fee_transfer_claims WHERE invoice_id = ? AND status = 'pending' LIMIT 1", [$invoiceId])) {
        throw new RuntimeException('claim_pending');
    }

    $amt = mam_fee_to_minor(trim((string) ($in['amount'] ?? '')));
    if ($amt <= 0) throw new InvalidArgumentException('bad_amount');
    if ($amt > $due) throw new RuntimeException('more_than_due');
    $payer = trim((string) ($in['payer_name'] ?? ''));
    if (mb_strlen($payer) < 3 || mb_strlen($payer) > 160) throw new InvalidArgumentException('payer_required');
    $bank = trim((string) ($in['bank_name'] ?? ''));
    if (mb_strlen($bank) < 2 || mb_strlen($bank) > 120) throw new InvalidArgumentException('bank_required');
    $ref = mb_substr(trim((string) ($in['reference'] ?? '')), 0, 120);
    $key = mam_fee_ref_key($ref);
    if (strlen($key) < MAM_FEE_REF_MIN) throw new InvalidArgumentException('reference_required');
    $on = trim((string) ($in['paid_on'] ?? ''));
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $on, $dm) || !checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])) throw new InvalidArgumentException('bad_date');
    $today = function_exists('mam_calendar_today') ? mam_calendar_today() : date('Y-m-d');
    if ($on > date('Y-m-d', strtotime($today . ' +1 day'))) throw new InvalidArgumentException('date_in_future');
    $from = (string) ($inv['issued_on'] ?: substr((string) $inv['created_at'], 0, 10));
    if ($from !== '' && $on < date('Y-m-d', strtotime($from . ' -1 day'))) throw new InvalidArgumentException('date_before_invoice');
    $ev = mam_fee_evidence_decode((string) ($in['evidence'] ?? ''));
    if (empty($ev['ok'])) throw new InvalidArgumentException((string) $ev['error']);

    if (mam_db_row('SELECT id FROM fee_transfer_claims WHERE evidence_sha256 = ? LIMIT 1', [$ev['sha']])) {
        mam_audit('fee_claim_reused_evidence', 'fee_invoice', $invoiceId, ['by' => $parentId]);
        throw new RuntimeException('evidence_reused');
    }
    if (mam_db_row("SELECT id FROM fee_transfer_claims WHERE reference_key = ? AND status = 'rejected' LIMIT 1", [$key])) {
        mam_audit('fee_claim_rejected_reference', 'fee_invoice', $invoiceId, ['by' => $parentId, 'ref' => $ref]);
        throw new RuntimeException('reference_rejected');
    }
    if (mam_fee_reference_used($ref)) {
        mam_audit('fee_claim_reused_reference', 'fee_invoice', $invoiceId, ['by' => $parentId, 'ref' => $ref]);
        throw new RuntimeException('reference_reused');
    }

    $file = $ev['sha'] . '.' . MAM_FEE_EVIDENCE_TYPES[$ev['type']];
    if (@file_put_contents(mam_fee_evidence_dir() . '/' . $file, $ev['bytes']) === false) throw new RuntimeException('evidence_not_saved');
    $id = mam_db_insert('fee_transfer_claims', [
        'invoice_id' => $invoiceId, 'parent_id' => $parentId, 'amount_minor' => $amt, 'currency' => (string) $inv['currency'],
        'payer_name' => $payer, 'bank_name' => $bank, 'reference' => $ref, 'reference_key' => $key, 'paid_on' => $on,
        'evidence_sha256' => $ev['sha'], 'evidence_file' => $file, 'evidence_type' => $ev['type'], 'evidence_bytes' => strlen($ev['bytes']),
        'note' => trim((string) ($in['note'] ?? '')) !== '' ? mb_substr(trim((string) $in['note']), 0, 500) : null,
        'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'),
    ]);
    mam_audit('fee_claim', 'fee_invoice', $invoiceId, ['claim' => $id, 'minor' => $amt, 'ref' => $ref, 'by' => $parentId, 'evidence' => $ev['sha']]);
    mam_fee_claim_notify_office($id);
    return $id;
}

/** Tell the office a transfer is waiting. Best-effort; the console queue is the record. */
function mam_fee_claim_notify_office(int $claimId): void {
    $to = (string) mam_env('NOTIFY_EMAIL', '');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return;
    $c = mam_db_row('SELECT c.*, i.public_ref, u.name AS student_name FROM fee_transfer_claims c
        JOIN fee_invoices i ON i.id = c.invoice_id JOIN users u ON u.id = i.student_id WHERE c.id = ?', [$claimId]);
    if (!$c) return;
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $app = rtrim((string) mam_env('APP_URL', ''), '/');
    $body = "<p>A family reports a bank transfer of <strong>" . $h(mam_fee_display((int) $c['amount_minor'], (string) $c['currency']))
        . "</strong> for " . $h($c['student_name']) . " (" . $h($c['public_ref']) . "), paid " . $h($c['paid_on']) . " from " . $h($c['bank_name'])
        . ", reference " . $h($c['reference']) . ".</p><p>Check it against the bank statement before confirming.</p>"
        . ($app !== '' ? '<p><a href="' . $h($app . '/admin/console.php?v=invoices&id=' . (int) $c['invoice_id']) . '">Open the invoice</a></p>' : '');
    mam_send($to, 'Transfer reported: ' . (string) $c['public_ref'], $body, 'fee_claim_office', true);
}

/**
 * A second person checks a claim — reported by a family, or recorded by the
 * office (offline-payments.php) — against the bank statement, the alert or the
 * cash book. $typedRef / $typedAmount are RETYPED, not copied.
 *
 * The checker is never the person who recorded it, never the payer (the child,
 * a guardian of the child, the applicant), and never the recovery login. Only
 * then is it credited: on the invoice through mam_fee_payment_record(), or for
 * an application charge through mam_payment_settle(). A receipt number is
 * issued only once the money is on the account.
 *
 * @return int the fee_payments id (invoice) or the payments id (application)
 */
function mam_fee_transfer_verify(int $claimId, string $typedRef, string $typedAmount, bool $checked, ?int $actorId): int {
    $c = mam_db_row('SELECT * FROM fee_transfer_claims WHERE id = ?', [$claimId]);
    if (!$c) throw new RuntimeException('claim_not_found');
    if ($c['status'] !== 'pending') throw new RuntimeException('not_pending');
    $by = mam_fee_actor($actorId);
    $on = !empty($c['invoice_id']) ? ['fee_invoice', (int) $c['invoice_id']] : ['payment', (int) $c['payment_id']];
    if ($by === null || (function_exists('mam_fee_offline_is_recovery') && mam_fee_offline_is_recovery($by))) throw new RuntimeException('needs_named_person');
    // NGG: "the recorder cannot verify their own entry". Two people, always —
    // with an office of one this refuses, and the screen says why.
    if ($c['recorded_by'] !== null && (int) $c['recorded_by'] === $by) {
        mam_audit('fee_claim_verify_self', $on[0], $on[1], ['claim' => $claimId, 'by' => $by]);
        throw new RuntimeException('needs_second_person');
    }
    if (function_exists('mam_fee_offline_payer_ids') && in_array($by, mam_fee_offline_payer_ids($c), true)) {
        mam_audit('fee_claim_verify_own', $on[0], $on[1], ['claim' => $claimId, 'by' => $by]);
        throw new RuntimeException('own_account');
    }
    if (!$checked) throw new InvalidArgumentException('not_checked');
    if (mam_fee_ref_key($typedRef) !== (string) $c['reference_key']) {
        mam_audit('fee_claim_verify_mismatch', $on[0], $on[1], ['claim' => $claimId, 'field' => 'reference', 'by' => $by]);
        throw new InvalidArgumentException('reference_mismatch');
    }
    $typedMinor = -1;
    try { $typedMinor = mam_fee_to_minor(trim($typedAmount)); } catch (\InvalidArgumentException $e) { $typedMinor = -1; }
    if ($typedMinor !== (int) $c['amount_minor']) {
        mam_audit('fee_claim_verify_mismatch', $on[0], $on[1], ['claim' => $claimId, 'field' => 'amount', 'by' => $by]);
        throw new InvalidArgumentException('amount_mismatch');
    }
    // Claimed, not just set: two staff confirming the same transfer at once both
    // passed the pending check above.
    $st = mam_db()->prepare("UPDATE fee_transfer_claims SET status = 'verified', decided_by = ?, decided_at = ? WHERE id = ? AND status = 'pending'");
    $st->execute([$by, date('Y-m-d H:i:s'), $claimId]);
    if ($st->rowCount() === 0) throw new RuntimeException('not_pending');
    $method = (string) ($c['method'] ?? 'transfer');
    try {
        if (!empty($c['invoice_id'])) {
            $office = (string) ($c['recorded_via'] ?? 'family') === 'office';
            $pid = mam_fee_payment_record((int) $c['invoice_id'], mam_fee_from_minor((int) $c['amount_minor']),
                MAM_OFFLINE_FEE_METHOD[$method] ?? 'transfer', $by, [
                'reference' => (string) $c['reference'], 'received_on' => (string) $c['paid_on'], 'claim_id' => $claimId,
                'note' => ($office ? (MAM_OFFLINE_METHODS[$method] ?? 'Payment') . ' recorded at the office (' . $c['payer_name'] . ')'
                                   : 'Reported by the family from ' . $c['bank_name'] . ' (' . $c['payer_name'] . ')')
                          . '; checked by a second person against ' . ($method === 'cash' ? 'the cash book.' : 'the statement.'),
            ]);
        } else {
            $pid = mam_fee_offline_settle_charge($c, $by);
        }
    } catch (\Throwable $e) {
        // Back to waiting: a claim never reads "verified" on money that was not credited.
        mam_db_update('fee_transfer_claims', ['status' => 'pending', 'decided_by' => null, 'decided_at' => null], ['id' => $claimId]);
        mam_audit('fee_claim_verify_reverted', $on[0], $on[1], ['claim' => $claimId, 'by' => $by, 'err' => $e->getMessage()]);
        throw $e;
    }
    // The receipt: numbered only now the money is on the account. A failure to
    // mint is logged, never undone — the money arrived.
    $receipt = null;
    try { $receipt = mam_fee_doc_mint('RCP'); }
    catch (\Throwable $e) { mam_log('error', 'fee_receipt_number_failed', ['claim' => $claimId, 'err' => $e->getMessage()]); }
    mam_db_update('fee_transfer_claims', array_filter(['fee_payment_id' => !empty($c['invoice_id']) ? $pid : null, 'receipt_no' => $receipt],
        static fn($v) => $v !== null), ['id' => $claimId]);
    mam_audit('fee_claim_verify', $on[0], $on[1], ['claim' => $claimId, 'payment' => $pid, 'receipt' => $receipt,
        'recorded_by' => $c['recorded_by'] !== null ? (int) $c['recorded_by'] : null, 'by' => $by]);
    mam_fee_claim_tell_family($claimId);
    return $pid;
}

/** The claim does not hold up. Say why; the invoice (or the application charge) stays owed. */
function mam_fee_transfer_reject(int $claimId, string $reason, ?int $actorId): void {
    $reason = trim($reason);
    if (mb_strlen($reason) < MAM_FEE_REASON_MIN) throw new InvalidArgumentException('reason_required');
    $c = mam_db_row('SELECT * FROM fee_transfer_claims WHERE id = ?', [$claimId]);
    if (!$c) throw new RuntimeException('claim_not_found');
    $st = mam_db()->prepare("UPDATE fee_transfer_claims SET status = 'rejected', reject_reason = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status = 'pending'");
    $st->execute([mb_substr($reason, 0, 500), mam_fee_actor($actorId), date('Y-m-d H:i:s'), $claimId]);
    if ($st->rowCount() === 0) throw new RuntimeException('not_pending');
    mam_audit('fee_claim_reject', !empty($c['invoice_id']) ? 'fee_invoice' : 'payment', (int) ($c['invoice_id'] ?: $c['payment_id']),
        ['claim' => $claimId, 'reason' => $reason, 'by' => mam_fee_actor($actorId)]);
    mam_fee_claim_tell_family($claimId);
}

/**
 * Tell the family what happened, in words. Verified: a RECEIPT, with its number
 * (the acknowledgement it supersedes is named). Rejected: why, and that nothing
 * about the child is held back. Best-effort; the claim is the record.
 */
function mam_fee_claim_tell_family(int $claimId): void {
    $c = mam_db_row('SELECT * FROM fee_transfer_claims WHERE id = ?', [$claimId]);
    if (!$c || !in_array($c['status'], ['verified', 'rejected'], true)) return;
    $to = mam_fee_offline_family_to($c);
    if (!$to || !filter_var($to['email'], FILTER_VALIDATE_EMAIL)) return;
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $cur = (string) $c['currency'];
    $amt = mam_fee_display((int) $c['amount_minor'], $cur);
    $office = (string) ($c['recorded_via'] ?? 'family') === 'office';
    $cash = (string) ($c['method'] ?? '') === 'cash';
    $what = mam_fee_offline_label($c);
    $app = rtrim((string) mam_env('APP_URL', ''), '/');
    $ok = $c['status'] === 'verified';
    $left = null;
    if (!empty($c['invoice_id'])) {
        $i = mam_db_row('SELECT total_minor, paid_minor FROM fee_invoices WHERE id = ?', [(int) $c['invoice_id']]);
        if ($i) $left = max(0, (int) $i['total_minor'] - (int) $i['paid_minor']);
    }
    $p = static fn(string $x) => "<p style='color:#4A3624;font-size:15px'>" . $x . '</p>';
    if ($ok) {
        $no = (string) ($c['receipt_no'] ?? '');
        $inner = "<h2 style='font-family:Georgia,serif;margin:0 0 6px;font-size:22px;color:#1A120B'>Receipt" . ($no !== '' ? ' ' . $h($no) : '') . '</h2>'
            . "<p style='color:#7A6450;font-size:13px;margin:0 0 12px'>" . ($c['ack_no'] ? 'Replaces acknowledgement ' . $h($c['ack_no']) . '. ' : '')
            . 'Checked by a second member of staff against ' . ($cash ? 'the cash book' : 'the bank statement') . '.</p>'
            . $p('Hi ' . $h($to['greet']) . ' — thank you. This payment is now on the account:')
            . mam_fee_offline_facts_html(mam_fee_offline_facts($c))
            . ($left !== null ? $p($left > 0 ? 'Still to pay on this invoice: <strong>' . $h(mam_fee_display($left, $cur)) . '</strong>.' : 'This invoice is now paid in full.') : '');
    } else {
        $inner = "<h2 style='font-family:Georgia,serif;margin:0 0 12px;font-size:22px;color:#1A120B'>"
            . ($office ? 'We could not confirm a payment' : 'We could not match your transfer') . '</h2>'
            . $p('Hi ' . $h($to['greet']) . ' — '
                . ($office ? 'the ' . $h($amt) . ' recorded at the office' . ($c['ack_no'] ? ' (acknowledgement ' . $h($c['ack_no']) . ')' : '')
                           : 'we checked the ' . $h($amt) . ' transfer you reported')
                . ' for ' . $h($what) . ', reference ' . $h($c['reference']) . ', could not be confirmed. The office says: <em>' . $h($c['reject_reason']) . '</em>')
            . $p('If the money has left your account, reply to this email with your bank\'s confirmation (or bring the cash receipt) and we will sort it out. Nothing about '
                . (($to['self'] ?? false) ? 'your' : 'the child\'s') . ' lessons, report or record is held back over fees.');
    }
    $inner .= $app !== '' ? mam_email_button($app . (!empty($c['invoice_id']) ? '/portal/parent/' : '/status'), !empty($c['invoice_id']) ? 'See your statement' : 'See your application') : '';
    $html = mam_email_layout(['header' => 'MAM ACADEMY',
        'preheader' => $ok ? 'Your receipt' . (!empty($c['receipt_no']) ? ' ' . (string) $c['receipt_no'] : '') : 'About a payment we could not confirm',
        'reason' => 'You received this because a payment was ' . ($office ? 'recorded for you at' : 'reported to') . ' MAM Academy.', 'body' => $inner]);
    $subject = $ok ? 'Receipt ' . ((string) ($c['receipt_no'] ?? '') ?: (string) $c['reference']) . ': ' . $what
                   : ($office ? 'About a payment we could not confirm: ' : 'About your transfer: ') . $what;
    mam_send((string) $to['email'], $subject, $html, $ok ? 'fee_receipt' : 'fee_claim_family', true);
}

/**
 * The payments waiting on, or decided against, one invoice — reported by the
 * family or recorded at the office — newest first, as the portal shows them.
 * `office` and `method` let the family read "cash paid at the office" rather
 * than "a transfer you reported"; the acknowledgement and receipt numbers are
 * the ones in their letters.
 */
function mam_fee_claims_for(int $invoiceId): array {
    $out = [];
    foreach (mam_db_all('SELECT * FROM fee_transfer_claims WHERE invoice_id = ? ORDER BY id DESC', [$invoiceId]) as $c) {
        $out[] = ['id' => (int) $c['id'], 'status' => $c['status'], 'amount' => mam_fee_display((int) $c['amount_minor'], (string) $c['currency']),
            'amount_minor' => (int) $c['amount_minor'], 'reference' => $c['reference'], 'bank_name' => $c['bank_name'], 'payer_name' => $c['payer_name'],
            'paid_on' => $c['paid_on'], 'reported_at' => $c['created_at'], 'reject_reason' => $c['reject_reason'], 'decided_at' => $c['decided_at'],
            'evidence_type' => $c['evidence_type'], 'note' => $c['note'],
            'method' => (string) ($c['method'] ?? 'transfer'), 'office' => (string) ($c['recorded_via'] ?? 'family') === 'office',
            'ack_no' => $c['ack_no'] ?? null, 'receipt_no' => $c['receipt_no'] ?? null];
    }
    return $out;
}

/** The slip for a claim, for the admin route to stream — refused if the file on disk changed. */
function mam_fee_claim_evidence(int $claimId): array {
    $c = mam_db_row('SELECT * FROM fee_transfer_claims WHERE id = ?', [$claimId]);
    if (!$c) return ['ok' => false, 'error' => 'not_found'];
    $path = mam_fee_evidence_dir() . '/' . basename((string) $c['evidence_file']);
    if (!is_file($path)) return ['ok' => false, 'error' => 'evidence_missing'];
    if (hash_file('sha256', $path) !== (string) $c['evidence_sha256']) return ['ok' => false, 'error' => 'evidence_altered'];
    return ['ok' => true, 'path' => $path, 'type' => (string) $c['evidence_type'], 'invoice_id' => (int) $c['invoice_id']];
}

/**
 * Money an online charge took beyond the balance: refunded at the gateway,
 * applied to another of the SAME child's open invoices, or dismissed with a
 * reason. Once.
 */
function mam_fee_unapplied_resolve(int $id, string $decision, string $note, ?int $actorId, ?int $applyTo = null): void {
    $u = mam_db_row('SELECT * FROM fee_online_unapplied WHERE id = ?', [$id]);
    if (!$u) throw new RuntimeException('not_found');
    if ($u['status'] !== 'open') throw new RuntimeException('already_resolved');
    if (!in_array($decision, ['refunded', 'applied', 'dismissed'], true)) throw new InvalidArgumentException('bad_decision');
    $note = trim($note);
    if ($decision !== 'applied' && mb_strlen($note) < 3) throw new InvalidArgumentException('reason_required');
    $target = null;
    if ($decision === 'applied') {
        $src = mam_db_row('SELECT student_id FROM fee_invoices WHERE id = ?', [(int) $u['invoice_id']]);
        $to  = $applyTo ? mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$applyTo]) : null;
        if (!$src || !$to || (int) $to['student_id'] !== (int) $src['student_id']) throw new InvalidArgumentException('apply_target');
        if ((string) $to['currency'] !== (string) $u['currency']) throw new InvalidArgumentException('apply_currency');
        $target = (int) $to['id'];
    }
    $st = mam_db()->prepare("UPDATE fee_online_unapplied SET status = ?, note = ?, applied_invoice_id = ?, resolved_by = ?, resolved_at = ? WHERE id = ? AND status = 'open'");
    $st->execute([$decision, $note !== '' ? mb_substr($note, 0, 500) : null, $target, mam_fee_actor($actorId), date('Y-m-d H:i:s'), $id]);
    if ($st->rowCount() === 0) throw new RuntimeException('already_resolved');
    if ($target) {
        try {
            mam_fee_payment_record($target, mam_fee_from_minor((int) $u['over_minor']), 'other', $actorId, [
                'reference' => $u['reference'] . '-MOVED', 'note' => 'Online overpayment moved from another invoice' . ($note !== '' ? ' — ' . $note : '') . '.']);
        } catch (\Throwable $e) {
            mam_db_update('fee_online_unapplied', ['status' => 'open', 'note' => null, 'applied_invoice_id' => null, 'resolved_by' => null, 'resolved_at' => null], ['id' => $id]);
            throw $e;
        }
    }
    mam_audit('fee_unapplied_' . $decision, 'fee_invoice', (int) $u['invoice_id'], ['id' => $id, 'minor' => (int) $u['over_minor'], 'to' => $target, 'note' => $note, 'by' => mam_fee_actor($actorId)]);
}

