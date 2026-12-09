<?php
/**
 * MAM Academy — admin console read model (api/modules/admin/lib/console.php)
 *
 * One provider per console screen. Each returns a plain array the partial in
 * `partials/admin-console/` renders; nothing here emits markup and nothing here
 * writes. Writes stay where they already are: every action form in the console
 * posts to `admin/index.php`, which owns the capability table, the audit call
 * and the redirect. Duplicating those handlers here is how two admins come to
 * disagree about what "approve" means.
 *
 * ── Why the reads live in a lib rather than in the page ─────────────────────
 * `admin/index.php` learned the hard way (CLAUDE.md gotcha #9) that a PDO
 * exception inside a view is caught, logged, and renders as *nothing* — a bad
 * column silently empties a table and the screen still looks fine. So:
 *
 *   • every read goes through mam_console_rows()/_scalar(), which record the
 *     failure in a per-request register instead of swallowing it, and
 *   • mam_console_failures() lets the page render the design's explicit
 *     "Could not load" state with the request id on it.
 *
 * A screen that cannot read its data says so. That is the whole point.
 *
 * ── Which enrolment model ──────────────────────────────────────────────────
 * Both (gotcha #2). The design is written against the v2 schema, where there is
 * one `enrolments` table; v1 has two and they are not reconciled, so anywhere
 * the design says "one roster" this file dual-reads and says so in the note the
 * screen prints. Nothing here migrates data.
 */
declare(strict_types=1);

/* ─────────────────────────────────────────────────────────────────────────────
   Never-throw reads, with a register
   ───────────────────────────────────────────────────────────────────────── */

/** @var array<int,array{where:string,error:string}> */
$GLOBALS['__mam_console_fail'] = [];

function mam_console_fail(string $where, \Throwable $e): void {
    $GLOBALS['__mam_console_fail'][] = ['where' => $where, 'error' => $e->getMessage()];
    if (function_exists('mam_log')) mam_log('error', 'console_read_failed', ['where' => $where, 'error' => $e->getMessage()]);
}

/** Failures recorded so far this request. The page renders these, visibly. */
function mam_console_failures(): array { return $GLOBALS['__mam_console_fail'] ?? []; }

function mam_console_rows(string $where, string $sql, array $args = []): array {
    try { return mam_db_all($sql, $args); }
    catch (\Throwable $e) { mam_console_fail($where, $e); return []; }
}

function mam_console_row(string $where, string $sql, array $args = []): ?array {
    try { $r = mam_db_row($sql, $args); return $r ?: null; }
    catch (\Throwable $e) { mam_console_fail($where, $e); return null; }
}

/** @return int|float|string|null */
function mam_console_scalar(string $where, string $sql, array $args = [], $fallback = 0) {
    try {
        $st = mam_db()->prepare($sql);
        $st->execute($args);
        $v = $st->fetchColumn();
        return $v === false ? $fallback : $v;
    } catch (\Throwable $e) { mam_console_fail($where, $e); return $fallback; }
}

function mam_console_int(string $where, string $sql, array $args = []): int {
    return (int) mam_console_scalar($where, $sql, $args, 0);
}

/** A never-throw call into another lib. Same contract as the read helpers. */
function mam_console_try(string $where, callable $fn, $fallback = null) {
    try { return $fn(); }
    catch (\Throwable $e) { mam_console_fail($where, $e); return $fallback; }
}

/* ─────────────────────────────────────────────────────────────────────────────
   Formatting. USD is the accounting unit everywhere (see CLAUDE.md "Money");
   naira is a display conversion at the current warmed rate and is labelled as
   an estimate wherever a rate was not frozen on the row itself.
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_usd(int $cents): string {
    // The sign goes BEFORE the currency symbol: "$-20.00" reads as a typo on the
    // one screen (instructor earnings) where a negative is a deliberate correction.
    return ($cents < 0 ? '−' : '') . '$' . number_format(abs($cents) / 100, 2);
}

/** Compact money for a KPI tile: $14.6k / $1.2m. Never rounds a total to zero. */
function mam_console_usd_short(int $cents): string {
    $usd = $cents / 100;
    if ($usd >= 1000000) return '$' . rtrim(rtrim(number_format($usd / 1000000, 1), '0'), '.') . 'm';
    if ($usd >= 1000)    return '$' . rtrim(rtrim(number_format($usd / 1000, 1), '0'), '.') . 'k';
    // A whole number of dollars prints without cents. Compared loosely on
    // purpose: `$cents / 100` is a FLOAT even when it divides exactly, so a
    // strict comparison against floor() is false for every value and every
    // KPI tile grows two decimal places it does not want.
    return '$' . number_format($usd, $usd == floor($usd) ? 0 : 2);
}

/**
 * The same figure in naira, at a rate.
 *
 * The two arguments mean two different things and must not be conflated:
 *
 *   null  — this figure has no rate of its own (a catalogue price, a total the
 *           academy has not charged yet), so today's warmed rate is used and
 *           the caller labels the result an estimate.
 *   a rate — this ROW's frozen rate. A May payment must still reconcile next
 *           year, which is the reason `payments.fx_rate_usd_ngn` exists.
 *
 * A row whose stored rate is zero or negative is CORRUPT, not rate-less, so it
 * returns a dash rather than quietly substituting today's rate. Substituting
 * would print a plausible naira figure against a payment that was never taken
 * at that rate — the exact reconciliation bug the frozen column prevents.
 */
function mam_console_ngn(int $usdCents, ?float $rate = null): string {
    if ($rate !== null) {
        if ($rate <= 0 || !is_finite($rate)) return '—';
        return '₦' . number_format((int) round($usdCents / 100 * $rate));
    }
    $r = (float) mam_console_try('fx', fn() => mam_usd_to_ngn_rate(false), 0.0);
    if ($r <= 0) return '—';
    return '₦' . number_format((int) round($usdCents / 100 * $r));
}

/** "7d", "3h", "just now" — the age column the design puts on every queue. */
function mam_console_age(?string $ts): string {
    if (!$ts) return '—';
    $t = strtotime($ts);
    if ($t === false) return '—';
    $s = max(0, time() - $t);
    if ($s < 3600)  return max(1, (int) floor($s / 60)) . 'm';
    if ($s < 86400) return (int) floor($s / 3600) . 'h';
    return (int) floor($s / 86400) . 'd';
}

function mam_console_days_since(?string $ts): int {
    if (!$ts) return 0;
    $t = strtotime($ts);
    return $t === false ? 0 : (int) floor(max(0, time() - $t) / 86400);
}

function mam_console_date(?string $ts, string $fmt = 'j M'): string {
    if (!$ts) return '—';
    $t = strtotime($ts);
    return $t === false ? '—' : date($fmt, $t);
}

/** Initials for an avatar. Two letters, never more. */
function mam_console_initials(?string $name): string {
    $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
    $parts = array_values(array_filter($parts, fn($p) => $p !== ''));
    if (!$parts) return '—';
    $a = mb_strtoupper(mb_substr($parts[0], 0, 1));
    $b = count($parts) > 1 ? mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)) : '';
    return $a . $b;
}

/** Percentage as an integer 0–100, safe against a zero denominator. */
function mam_console_pct(int $part, int $whole): int {
    return $whole > 0 ? (int) round($part * 100 / $whole) : 0;
}

/* ─────────────────────────────────────────────────────────────────────────────
   The rail
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The console's information architecture: NINE areas, each holding its
 * sections. Thirty-one destinations, but never thirty-one on screen at once.
 *
 * ⚠️ THIS REPLACED A FLAT RAIL OF ALL 31, GROUPED FOUR WAYS. That was not a
 * style preference — the design handoff
 * (docs/design/2026-08-portal-redesign/README-admin-console.md §IA) names it
 * as the first redesign pass and says why it was abandoned: "the legacy 40-view
 * flat sidebar was unscannable; the first redesign pass made it 31 items
 * grouped four ways, which was still too long to scan on every navigation."
 * The rail is re-scanned on EVERY navigation, so its length is paid
 * repeatedly. Nine is the stated ceiling.
 *
 * Breadth moved to a section strip under the page title, where you only ever
 * see the siblings of where you already are. ⌘K is what makes demoting 22
 * destinations to a second level safe — layered navigation costs
 * discoverability and the palette is the compensation. It already existed.
 *
 * Four decisions the handoff asks to be preserved, all load-bearing:
 *  1. Reports is its OWN area, not a Governance section. Governance is
 *     quarterly work; Reports is daily, and mixing cadences buries the
 *     frequent thing.
 *  2. No area overview pages. A rail click lands on the area's first section
 *     the caller can actually see — an index page listing the tabs already
 *     visible below it is a click tax.
 *  3. The rail highlight follows the AREA, not the screen (see
 *     mam_console_area_of): opening Attendance keeps Teaching lit. A child
 *     screen must never orphan the rail.
 *  4. Six is the widest strip. Past about eight a strip needs its own
 *     overflow, and at that point the area should split instead.
 *     (2026-11-20: Finance and Governance had drifted to seven each, which
 *     the test — checking eight — let through. Staff pay moved to People and
 *     the family-facing desks to Students & families; the test holds six.)
 *  5. A section's label IS its page's title. Six screens were titled
 *     differently from the entry that opened them ("Applications" opened
 *     "Admissions", "Lessons" opened "Curriculum"), so an admin clicked one
 *     name and landed on another. test_console.php compares them.
 *
 * `cap` is the admin capability a section needs; a manager lacking it never
 * sees the entry. The capability table in admin/index.php is still the
 * enforcement — this only stops us advertising a dead end.
 */
function mam_console_nav(): array {
    return [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'fa-gauge', 'sections' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'cap' => null],
        ]],
        ['key' => 'admissions', 'label' => 'Admissions', 'icon' => 'fa-file-lines', 'sections' => [
            ['key' => 'admissions', 'label' => 'Applications',         'cap' => 'admissions'],
            ['key' => 'auditions',  'label' => 'Auditions',            'cap' => 'admissions'],
            ['key' => 'funnel',     'label' => 'Intake funnel',        'cap' => null],
            ['key' => 'bursaries',  'label' => 'Bursaries & awards',   'cap' => null],
            /* The register of admission letters (admission-letters.php, v118):
               every letter issued, its state, and the signatory. */
            ['key' => 'letters',    'label' => 'Letters',              'cap' => 'admissions'],
            /* Who wants to teach: teaching requests and instructor applications.
               The handlers always existed; their only screen was the retired
               legacy dashboard, so a candidate's application went nowhere a
               person could see it (admissions fix 4). `users`, like the handlers. */
            ['key' => 'faculty',    'label' => 'Faculty applications', 'cap' => 'users'],
        ]],
        /* Students & families: the people the academy serves, and the two
           desks that talk to them — what goes out (Communications) and what
           comes in (Support). Those two sat in Governance, which is quarterly
           oversight, and made it seven sections wide. */
        ['key' => 'students', 'label' => 'Students & families', 'icon' => 'fa-user-group', 'sections' => [
            ['key' => 'students',  'label' => 'Students',            'cap' => null],
            ['key' => 'guardians', 'label' => 'Guardians & consent',  'cap' => 'enrollments'],
            ['key' => 'files',     'label' => 'Files & ID cards',     'cap' => 'media'],
            ['key' => 'comms',     'label' => 'Communications',       'cap' => null],
            ['key' => 'support',   'label' => 'Support',              'cap' => 'support'],
            /* The identity module's review queue (identity-copy.php): every
               person the copy could not decide, with the evidence side by side.
               `users`, like the handlers that act on people. */
            ['key' => 'identity',  'label' => 'Identity review',      'cap' => 'users'],
        ]],
        ['key' => 'teaching', 'label' => 'Teaching', 'icon' => 'fa-chalkboard-user', 'sections' => [
            ['key' => 'cohorts',    'label' => 'Cohorts',            'cap' => null],
            ['key' => 'roster',     'label' => 'Enrol & staffing',   'cap' => 'enrollments'],
            ['key' => 'timetable',  'label' => 'Timetable & rooms',  'cap' => null],
            ['key' => 'attendance', 'label' => 'Attendance',         'cap' => null],
            ['key' => 'calendar',   'label' => 'Academic calendar',  'cap' => null],
            // 'curriculum', the cap every recital_* handler needs: programming a
            // recital is an academic judgement, and a screen whose every button
            // refuses its reader is worse than no screen.
            ['key' => 'events',     'label' => 'Recitals & events',  'cap' => 'curriculum'],
        ]],
        ['key' => 'curriculum', 'label' => 'Curriculum', 'icon' => 'fa-book-open', 'sections' => [
            ['key' => 'curriculum', 'label' => 'Lessons',             'cap' => 'curriculum'],
            ['key' => 'assessment', 'label' => 'Assessment & boards', 'cap' => null],
        ]],
        ['key' => 'finance', 'label' => 'Finance', 'icon' => 'fa-naira-sign', 'sections' => [
            ['key' => 'invoices',   'label' => 'Invoices & payments',  'cap' => null],
            ['key' => 'ledger',     'label' => 'Ledger & FX',          'cap' => null],
            ['key' => 'pricebooks', 'label' => 'Price books',          'cap' => null],
            ['key' => 'charges',    'label' => 'Charges & exceptions', 'cap' => 'enrollments'],
            ['key' => 'store',      'label' => 'Store & orders',       'cap' => null],
        ]],
        ['key' => 'people', 'label' => 'People', 'icon' => 'fa-user-gear', 'sections' => [
            ['key' => 'access',  'label' => 'People & access', 'cap' => 'users'],
            ['key' => 'vetting', 'label' => 'Staff & vetting',  'cap' => 'users'],
            /* Staff pay sits with staff: what an instructor is owed, and the
               flags raised against them. They were Finance's sixth and seventh
               sections — family money and staff money in one strip. */
            ['key' => 'earnings',   'label' => 'Instructor earnings',   'cap' => 'users'],
            ['key' => 'deductions', 'label' => 'Instructor deductions', 'cap' => null],
            /* Everybody's own: name, phone, password, signed-in devices. It
               used to be the legacy dashboard's ?v=account, retired with it —
               and the console's temporary-password gate sends people here, so
               it must exist and must need no capability. */
            ['key' => 'account', 'label' => 'My account',       'cap' => null],
        ]],
        ['key' => 'reports', 'label' => 'Reports', 'icon' => 'fa-chart-line', 'sections' => [
            ['key' => 'reports', 'label' => 'Reports', 'cap' => null],
        ]],
        ['key' => 'governance', 'label' => 'Governance', 'icon' => 'fa-scale-balanced', 'sections' => [
            ['key' => 'governance',     'label' => 'Audit trail',            'cap' => null],
            ['key' => 'safeguarding',   'label' => 'Safeguarding',           'cap' => 'safeguarding'],
            /* The community's moderation desk: held posts, reports, the academy-wide spaces.
               Beside Safeguarding because both decide what children are shown and said to;
               Students & families is at the six-section limit. */
            ['key' => 'community',      'label' => 'Community',              'cap' => 'media'],
            ['key' => 'dataprotection', 'label' => 'Data protection',        'cap' => 'users'],
            ['key' => 'system',         'label' => 'System health',          'cap' => 'settings'],
            ['key' => 'settings',       'label' => 'Settings & vocabulary',  'cap' => 'settings'],
        ]],
    ];
}

/**
 * The area a screen belongs to — decision 3. Opening Attendance must keep
 * Teaching lit; a child screen that orphans the rail leaves an admin unable to
 * tell where they are.
 */
function mam_console_area_of(string $screen): ?array {
    foreach (mam_console_nav() as $area) {
        foreach ($area['sections'] as $s) if ($s['key'] === $screen) return $area;
    }
    return null;
}

/**
 * Where a rail click lands — decision 2, no area overview pages.
 *
 * The FIRST section this caller may actually see, not simply the first: a
 * manager without the `users` capability clicking People would otherwise land
 * on a screen that refuses them. Returns null when they may see none, and the
 * rail then omits the area entirely rather than offering a dead end.
 */
function mam_console_area_home(array $area, ?callable $canSee = null): ?string {
    foreach ($area['sections'] as $s) {
        if ($canSee === null || $canSee($s['cap'] ?? null)) return $s['key'];
    }
    return null;
}

/**
 * True when an area is a single destination and needs no section strip —
 * Dashboard and Reports. A strip holding one tab that is the page you are on
 * is furniture with no function.
 */
function mam_console_area_is_flat(array $area): bool {
    return count($area['sections']) < 2;
}

function mam_console_screens(): array {
    $out = [];
    foreach (mam_console_nav() as $area) foreach ($area['sections'] as $s) $out[] = $s['key'];
    return $out;
}

/**
 * The rail's badge counts. Each is a count of things a person must decide, not
 * a count of rows — a badge that never reaches zero is a badge people stop
 * seeing. Read in one pass so the rail costs one round of queries, not thirty.
 */
function mam_console_badges(): array {
    $b = [];
    $b['admissions'] = mam_console_int('badge.admissions',
        "SELECT COUNT(*) FROM applications WHERE status IN ('pending','under_review','submitted')");
    $b['attendance'] = mam_console_int('badge.attendance',
        "SELECT COUNT(*) FROM class_sessions cs
          WHERE cs.status = 'scheduled' AND cs.scheduled_at < ?
            AND NOT EXISTS (SELECT 1 FROM session_attendance sa WHERE sa.session_id = cs.id)",
        [mam_session_now()]);
    $b['charges'] = mam_console_int('badge.charges',
        "SELECT COUNT(*) FROM accountability_charges WHERE status IN ('waiver_requested','disputed')");
    $b['community'] = mam_console_int('badge.community',
        "SELECT (SELECT COUNT(*) FROM space_posts p JOIN class_spaces s ON s.id = p.space_id WHERE p.status = 'held' AND s.visibility = 'academy')
              + (SELECT COUNT(*) FROM space_reports r WHERE r.status = 'open')");
    $b['support'] = mam_console_int('badge.support',
        "SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','pending','in_progress')");
    $b['deductions'] = mam_console_int('badge.deductions',
        "SELECT COUNT(*) FROM instructor_fines WHERE status = 'pending'");
    $b['dataprotection'] = mam_console_int('badge.dp',
        "SELECT COUNT(*) FROM dp_requests WHERE closed_at IS NULL");
    $b['store'] = mam_console_int('badge.store',
        "SELECT COUNT(*) FROM store_orders WHERE status = 'pending'");
    $b['events'] = mam_console_int('badge.events',
        "SELECT COUNT(*) FROM recital_items i JOIN recitals r ON r.id = i.recital_id WHERE i.status = 'proposed' AND r.status IN ('draft','open')");
    $b['identity'] = mam_console_int('badge.identity', "SELECT COUNT(*) FROM identity_review WHERE status = 'open'");
    $b['guardians'] = mam_console_int('badge.guardians',
        "SELECT COUNT(*) FROM users u WHERE u.role = 'student' AND u.status = 'active'
           AND NOT EXISTS (SELECT 1 FROM parent_links pl WHERE pl.student_id = u.id)");
    $v = mam_console_try('badge.vetting', fn() => mam_vetting_summary(), []);
    /* The summary's own keys. This read `gaps`/`expiring`, which it has never
       returned, so the rail never flagged an instructor missing every check. */
    $b['vetting'] = (int) (($v['needs_action'] ?? 0) + ($v['expiring_soon'] ?? 0));
    // The library's own count, not a second copy of its query: one answer to
    // "how many need somebody now", which is what mam_sg_open_count() says it is.
    $b['safeguarding'] = (int) mam_console_try('badge.safeguarding', fn() => mam_sg_open_count(), 0);
    $b['faculty'] = mam_console_int('badge.faculty',
        "SELECT (SELECT COUNT(*) FROM faculty_invites WHERE status = 'requested')
              + (SELECT COUNT(*) FROM instructor_applications WHERE status IN ('submitted','reviewing'))");
    $b['bursaries'] = mam_console_int('badge.bursaries',
        "SELECT COUNT(*) FROM bursary_applications WHERE status IN ('submitted','assessing')");
    return array_filter($b, fn($n) => $n > 0);
}

/* ─────────────────────────────────────────────────────────────────────────────
   Shared context: the term, the money position, the academy's own name for now
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The session line the topbar prints. Comes from the academic calendar, which
 * CLAUDE.md is explicit is the ONE authority on term dates — with its computed
 * fallback, so an install with an empty calendar still reads correctly.
 */
function mam_console_term(): array {
    $t = mam_console_try('term', fn() => mam_calendar_current_term(), []);
    if (!is_array($t)) $t = [];
    $label = trim((string) (($t['label'] ?? '') ?: ($t['code'] ?? '')));
    $year  = (string) ($t['year_label'] ?? '');
    $week  = $t['week'] ?? null;
    $weeks = $t['teaching_weeks'] ?? null;
    $line  = $label !== '' ? trim($label . ' ' . $year) : 'No term set';
    if ($week && $weeks) $line .= ' · week ' . (int) $week . ' of ' . (int) $weeks;
    elseif ($week)       $line .= ' · week ' . (int) $week;
    return [
        'term'   => $t,
        'label'  => $label,
        'year'   => $year,
        'week'   => $week ? (int) $week : null,
        'weeks'  => $weeks ? (int) $weeks : null,
        'line'   => $line,
        'source' => (string) ($t['source'] ?? 'computed'),
        'id'     => isset($t['id']) ? (int) $t['id'] : null,
    ];
}

/** Money owed, in USD cents, from the fee-invoice ledger. */
/**
 * Money owed, in USD cents. There is deliberately no 'overdue' STATUS —
 * overdue is derived from `due_on` on read, the same rule as ID-card and
 * clearance expiry, so an invoice that lapses at midnight reads as overdue on
 * the next page load rather than the next cron run.
 */
function mam_console_outstanding_cents(): int {
    return (int) mam_console_scalar('money.outstanding',
        "SELECT COALESCE(SUM(" . mam_console_invoice_usd_sql('CASE WHEN i.total_minor > i.paid_minor THEN i.total_minor - i.paid_minor ELSE 0 END') . "), 0)
           FROM fee_invoices i WHERE i.status IN ('issued','part_paid')", [], 0);
}

/**
 * SQL turning an amount in an INVOICE's own minor units into USD cents at that
 * invoice's frozen rate (alias `i` = fee_invoices). USD is already cents; NGN
 * kobo ÷ the frozen naira-per-dollar rate is cents. Anything else uses the
 * invoice's own total ratio. Never sums minor units across currencies.
 */
function mam_console_invoice_usd_sql(string $minorExpr): string {
    return mam_fee_invoice_usd_sql($minorExpr);
}

/**
 * Money RECEIVED against fee invoices, in USD cents at each invoice's frozen
 * rate — the like-for-like partner of "billed" (fee_invoices.total_usd_cents).
 * `paid_minor` is kept from fee_payments (recorded, never void), so a voided or
 * refunded payment leaves it. "Collected / billed" used to divide EVERY
 * succeeded payment (booking fees, store sales, wallet reschedules) by fee
 * invoices only, and to miss cash and transfers recorded at the desk.
 */
function mam_console_fee_collected_cents(): int {
    return (int) mam_console_scalar('money.fee_collected',
        "SELECT COALESCE(SUM(" . mam_console_invoice_usd_sql('i.paid_minor') . "), 0) FROM fee_invoices i WHERE i.status <> 'void'", [], 0);
}

function mam_console_collected_cents(): int {
    return (int) mam_console_scalar('money.collected',
        "SELECT COALESCE(SUM(amount_usd_cents), 0) FROM payments WHERE " . MAM_CONSOLE_PAID, [], 0);
}

/**
 * A charge the gateway confirmed. `'succeeded'` is the one word
 * mam_payment_settle() writes, and the word the BI screen
 * (mam_bi_revenue_where) and the legacy admin's revenue tiles read. Every money
 * figure on this console used to ask for `'success'`, which nothing writes — so
 * Collected, the ledger's accounts and the currency breakdown all read zero
 * whatever had come in, beside a legacy screen showing the real revenue.
 */
const MAM_CONSOLE_PAID = "status = 'succeeded' AND (gateway_state IS NULL OR gateway_state <> 'refunded')";

/** MAM_CONSOLE_PAID for a query that joins payments under an alias (`p`) — the
 *  same rule, its columns qualified so a join with another `status` column is
 *  not ambiguous. BI reads this too (bi.php), so a refund Paystack reports
 *  leaves every paid figure in the console at once. */
function mam_console_paid_sql(string $alias = ''): string {
    if ($alias === '') return MAM_CONSOLE_PAID;
    if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $alias)) throw new InvalidArgumentException('bad_alias');
    return "$alias.status = 'succeeded' AND ($alias.gateway_state IS NULL OR $alias.gateway_state <> 'refunded')";
}

/**
 * A charge with nothing to apply it to: an APPLICATION charge (tuition or a
 * booking fee) whose application is gone. Store orders and fee invoices carry
 * no application by design, so "application_id IS NULL" alone would put every
 * one of them in suspense the moment the spelling above was corrected.
 */
const MAM_CONSOLE_SUSPENSE = "status = 'succeeded' AND application_id IS NULL AND COALESCE(purpose, 'tuition') NOT IN ('store', 'fee')";

/* ─────────────────────────────────────────────────────────────────────────────
   1. Dashboard
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The decision queue. Deduped to one row per obligation and ordered by what
 * blocks something soonest — the design's first claim about this screen. Each
 * item names the screen that resolves it, because a queue that only reports is
 * a second inbox.
 */
function mam_console_decisions(): array {
    $q = [];

    $stale = mam_console_int('dec.firstlook',
        "SELECT COUNT(*) FROM applications
          WHERE status IN ('pending','submitted') AND created_at < ?",
        [gmdate('Y-m-d H:i:s', time() - 5 * 86400)]);
    if ($stale > 0) $q[] = ['screen' => 'admissions', 'blocking' => true, 'age' => '5d+',
        'title' => $stale . ' application' . ($stale === 1 ? '' : 's') . ' past the five-day promise',
        'why' => 'Waiting for a first look. That is a staffing figure, not an applicant-quality figure.'];

    $suspense = mam_console_int('dec.suspense',
        "SELECT COUNT(*) FROM payments WHERE " . MAM_CONSOLE_SUSPENSE);
    if ($suspense > 0) $q[] = ['screen' => 'invoices', 'blocking' => true, 'age' => 'now',
        'title' => $suspense . ' payment' . ($suspense === 1 ? '' : 's') . ' with no matching application',
        'why' => 'Signature verified, nothing to apply it to. Sitting in suspense, not applied.'];

    $claims = mam_console_int('dec.feeclaims', "SELECT COUNT(*) FROM fee_transfer_claims WHERE status = 'pending' AND recorded_via = 'family'");
    if ($claims > 0) $q[] = ['screen' => 'invoices', 'blocking' => true, 'age' => '24h',
        'title' => $claims . ' bank transfer' . ($claims === 1 ? '' : 's') . ' reported by families, waiting to be checked',
        'why' => 'The bank instructions promise confirmation within 24 hours. Check each against the statement.'];
    /* Money the office recorded (cash, a transfer, a deposit, POS) that a second
       person has yet to check (offline-payments.php). The family holds an
       acknowledgement, not a receipt, until somebody does. */
    $office = mam_console_int('dec.feeoffice', "SELECT COUNT(*) FROM fee_transfer_claims WHERE status = 'pending' AND recorded_via = 'office'");
    if ($office > 0) $q[] = ['screen' => 'invoices', 'blocking' => true, 'age' => '24h',
        'title' => $office . ' payment' . ($office === 1 ? '' : 's') . ' recorded at the office, waiting for a second check',
        'why' => 'Nothing is credited until somebody other than whoever recorded it checks it against the statement or the cash book.'];
    /* Card payments the gateway layer flagged (payment-guards.php): money that
       arrived for something already closed, a family that paid twice, a refund
       that failed, a dispute. Each is a person's decision, not the software's. */
    $gw = mam_console_int('dec.paygw', "SELECT COUNT(*) FROM payments WHERE gateway_state IN ('refund_due','refund_failed','disputed')");
    if ($gw > 0) $q[] = ['screen' => 'invoices', 'blocking' => true, 'age' => 'now',
        'title' => $gw . ' card payment' . ($gw === 1 ? '' : 's') . ' to refund or answer',
        'why' => 'Paid after it closed, paid twice, a refund that failed, or a disputed charge. Nothing was undone automatically.'];
    $unap = mam_console_int('dec.feeunap', "SELECT COUNT(*) FROM fee_online_unapplied WHERE status = 'open'");
    if ($unap > 0) $q[] = ['screen' => 'invoices', 'blocking' => false, 'age' => 'now',
        'title' => $unap . ' online overpayment' . ($unap === 1 ? '' : 's') . ' to refund or move',
        'why' => 'Money a family paid after the balance was already settled. It is theirs until somebody deals with it.'];

    $vet = mam_console_try('dec.vetting', fn() => mam_vetting_attention(50), []) ?: [];
    foreach (array_slice($vet, 0, 3) as $v) {
        /* mam_vetting_attention() returns ok / missing / expired / expiring. This
           read `state`, `days` and `detail`, which it has never returned, so an
           instructor with NOTHING on file was called "clearance lapsing", was
           never blocking, and every row carried the same generic sentence. */
        $notCleared = empty($v['ok']);
        $what = !$notCleared ? 'clearance lapsing'
              : (!empty($v['expired']) ? 'clearance expired'
              : (count((array) ($v['missing'] ?? [])) >= count(defined('MAM_VETTING_REQUIRED') ? MAM_VETTING_REQUIRED : [1]) ? 'no checks on file' : 'clearance incomplete'));
        $q[] = ['screen' => 'vetting', 'blocking' => $notCleared, 'age' => '',
            'title' => trim((string) ($v['name'] ?? 'An instructor')) . ' — ' . $what,
            'why' => $notCleared
                ? 'Not cleared to teach a child. ' . count((array) ($v['missing'] ?? [])) . ' of ' . count(defined('MAM_VETTING_REQUIRED') ? MAM_VETTING_REQUIRED : []) . ' required checks are not on file; assignments are refused once the gate is enforced.'
                : 'A check expires soon. Renew it before it lapses, or assignments are refused once the gate is enforced.'];
    }

    $waivers = mam_console_int('dec.waivers',
        "SELECT COUNT(*) FROM accountability_charges WHERE status = 'waiver_requested'");
    if ($waivers > 0) $q[] = ['screen' => 'charges', 'blocking' => false, 'age' => '',
        'title' => $waivers . ' waiver request' . ($waivers === 1 ? '' : 's') . ' awaiting a decision',
        'why' => 'A charge nobody explains is worse than no charge. Both outcomes need a note.'];

    $noGuardian = mam_console_int('dec.guardian',
        "SELECT COUNT(*) FROM users u WHERE u.role = 'student' AND u.status = 'active'
           AND NOT EXISTS (SELECT 1 FROM parent_links pl WHERE pl.student_id = u.id)");
    if ($noGuardian > 0) $q[] = ['screen' => 'guardians', 'blocking' => false, 'age' => '',
        'title' => $noGuardian . ' learner' . ($noGuardian === 1 ? '' : 's') . ' with no guardian on file',
        'why' => 'They can attend — a data gap must not remove a child from class — but no report can be released.'];

    $unmarked = mam_console_int('dec.registers',
        "SELECT COUNT(*) FROM class_sessions cs
          WHERE cs.status = 'scheduled' AND cs.scheduled_at < ?
            AND NOT EXISTS (SELECT 1 FROM session_attendance sa WHERE sa.session_id = cs.id)",
        [mam_session_wall(time() - 3600)]);
    if ($unmarked > 0) $q[] = ['screen' => 'attendance', 'blocking' => false, 'age' => '—',
        'title' => $unmarked . ' register' . ($unmarked === 1 ? '' : 's') . ' unmarked',
        'why' => 'A session that happened with no register cannot be reconciled against anything.'];

    $dp = mam_console_try('dec.dp', fn() => mam_dp_requests(true, 20), []) ?: [];
    foreach ($dp as $r) {
        $clock = mam_console_try('dec.dpclock', fn() => mam_dp_request_clock($r), []) ?: [];
        if (($clock['overdue'] ?? false) || (int) ($clock['days_left'] ?? 99) <= 7) {
            $q[] = ['screen' => 'dataprotection', 'blocking' => (bool) ($clock['overdue'] ?? false),
                'age' => isset($clock['days_left']) ? (int) $clock['days_left'] . 'd left' : '—',
                'title' => ucfirst((string) ($r['kind'] ?? 'subject')) . ' request · ' . (string) ($r['subject_email'] ?? 'unknown'),
                'why' => 'Thirty days is the academy\'s own commitment, not a statutory deadline.'];
        }
    }

    usort($q, fn($a, $b) => ($b['blocking'] ? 1 : 0) <=> ($a['blocking'] ? 1 : 0));
    return array_slice($q, 0, 8);
}

/**
 * The admissions board's chips, one per status, as the dashboard and the board
 * both show them. Keyed and labelled from `mam_console_status_vocabulary()` —
 * the ONE map the list's pills and the detail's "Now:" also read — so a status
 * has one name everywhere (UX quick win 14). The old stages named values the
 * state machine never writes (under_review, offered, interview_scheduled) and
 * left in_review, cancelled and expired out, so the chips did not add up to the
 * applications there are. A legacy 'pending' row counts as Received; anything
 * the vocabulary does not know is counted under "Other" rather than dropped.
 */
function mam_console_admission_stage_statuses(): array {
    $map = [];
    foreach (mam_console_status_vocabulary() as $v) $map[$v['stored']] = [$v['stored']];
    $map['submitted'][] = 'pending';
    return $map;
}

function mam_console_funnel_stages(): array {
    $counts = [];
    foreach (mam_console_rows('funnel.stages',
        "SELECT status, COUNT(*) n FROM applications GROUP BY status") as $r) {
        $counts[(string) $r['status']] = (int) $r['n'];
    }
    $out = []; $max = 1; $seen = [];
    foreach (mam_console_admission_stage_statuses() as $key => $from) {
        $n = 0; foreach ($from as $k) { $n += $counts[$k] ?? 0; $seen[$k] = true; }
        $out[] = ['key' => $key, 'label' => mam_console_status_label($key), 'n' => $n];
        $max = max($max, $n);
    }
    $other = 0;
    foreach ($counts as $k => $n) if (!isset($seen[$k])) $other += $n;
    if ($other > 0) { $out[] = ['key' => 'other', 'label' => 'Other', 'n' => $other]; $max = max($max, $other); }
    foreach ($out as &$o) $o['pct'] = mam_console_pct($o['n'], $max);
    return $out;
}

function mam_console_dashboard(): array {
    $term = mam_console_term();
    $termId = $term['id'];

    $census = $termId ? mam_console_try('dash.census', fn() => mam_calendar_census($termId), null) : null;
    $activeNow = mam_console_int('dash.active',
        "SELECT COUNT(DISTINCT student_id) FROM course_enrollments WHERE status = 'active'");

    $present = mam_console_int('dash.present',
        "SELECT COUNT(*) FROM session_attendance WHERE status IN ('present','late')");
    $marked = mam_console_int('dash.marked', "SELECT COUNT(*) FROM session_attendance");
    $unmarked = mam_console_int('dash.unmarked',
        "SELECT COUNT(*) FROM class_sessions cs
          WHERE cs.status = 'scheduled' AND cs.scheduled_at < ?
            AND NOT EXISTS (SELECT 1 FROM session_attendance sa WHERE sa.session_id = cs.id)",
        [mam_session_now()]);

    $overdue = mam_console_int('dash.overdue',
        "SELECT COUNT(*) FROM fee_invoices WHERE status IN ('issued','part_paid') AND due_on < ?",
        [date('Y-m-d')]);
    $openInv = mam_console_int('dash.openinv',
        "SELECT COUNT(*) FROM fee_invoices WHERE status IN ('issued','part_paid')");

    $today = mam_session_today(); // a Lagos day — scheduled_at is Lagos wall-clock
    $todaySessions = mam_console_rows('dash.today',
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.mode, cs.room, cs.status, c.title cohort
           FROM class_sessions cs LEFT JOIN cohorts c ON c.id = cs.cohort_id
          WHERE cs.scheduled_at >= ? AND cs.scheduled_at < ?
          ORDER BY cs.scheduled_at", [$today . ' 00:00:00', $today . ' 23:59:59']);

    $full = mam_console_rows('dash.full',
        "SELECT c.id, c.title, c.capacity,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                  WHERE ce.cohort_id = c.id AND ce.status IN ('active','pending')) fill,
                (SELECT COUNT(*) FROM class_waitlist w WHERE w.cohort_id = c.id AND w.status = 'waiting') waiting
           FROM cohorts c WHERE c.capacity IS NOT NULL AND c.status = 'active'");
    $atCapacity = array_values(array_filter($full, fn($r) => (int) $r['fill'] >= (int) $r['capacity']));

    return [
        'term' => $term,
        'kpis' => [
            ['label' => 'Enrolled', 'value' => (string) $activeNow, 'note' => $census
                ? 'Census locked ' . mam_console_date((string) ($census['taken_at'] ?? null)) . ' · ' . (int) ($census['headcount'] ?? 0) . ' at census'
                : 'No census taken for this term yet', 'screen' => 'students'],
            ['label' => 'Outstanding', 'value' => mam_console_usd_short(mam_console_outstanding_cents()),
                'tone' => $overdue > 0 ? 'bad' : '',
                'note' => $openInv . ' open invoice' . ($openInv === 1 ? '' : 's') . ' · ' . $overdue . ' overdue', 'screen' => 'invoices'],
            ['label' => 'Collected', 'value' => mam_console_usd_short(mam_console_collected_cents()),
                'note' => 'At the rate frozen on each payment', 'screen' => 'ledger'],
            ['label' => 'Attendance', 'value' => $marked > 0 ? mam_console_pct($present, $marked) . '%' : '—',
                'tone' => $unmarked > 0 ? 'warn' : '',
                'note' => $marked > 0 ? $unmarked . ' register' . ($unmarked === 1 ? '' : 's') . ' unmarked' : 'Nothing marked yet', 'screen' => 'attendance'],
        ],
        'decisions' => mam_console_decisions(),
        'funnel'    => mam_console_funnel_stages(),
        'today'     => $todaySessions,
        'at_capacity' => $atCapacity,
        'makeups'   => mam_console_int('dash.makeups',
            "SELECT COUNT(*) FROM makeup_credits WHERE status = 'spent' AND spent_at >= ?",
            [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]),
        'health'    => mam_console_health(),
    ];
}

/** The health strip, shared by the dashboard and System health. */
function mam_console_health(): array {
    $stuck = mam_console_int('health.stuck', "SELECT COUNT(*) FROM mail_log WHERE status = 'failed'");
    $sent  = mam_console_int('health.sent',  "SELECT COUNT(*) FROM mail_log WHERE status = 'sent' AND created_at >= ?",
        [gmdate('Y-m-d H:i:s', time() - 86400)]);
    $badSig = mam_console_int('health.sig', "SELECT COUNT(*) FROM webhook_events WHERE signature_valid = 0");
    $rate  = mam_console_try('health.fx', fn() => mam_usd_to_ngn_rate(false), 0.0);
    $auditHead = mam_console_int('health.audit', "SELECT COALESCE(MAX(id), 0) FROM audit_log");
    /* ⚠️ The signing key's STABILITY, not its length. When APP_KEY is unset
       and storage/.app_key cannot be written, every process signs with a
       different key: every form on the site fails with csrf_invalid and every
       attendance QR and invitation link is rejected. It is silent and total,
       and it presents as "the forms are broken" — so it belongs on the health
       card, above the mail queue, rather than in a log nobody reads. */
    $keyOk = !function_exists('mam_app_key_persisted') || mam_app_key_persisted();

    return [
        'outbox'   => ['stuck' => $stuck, 'sent_24h' => $sent],
        'webhooks' => ['unverified' => $badSig],
        'fx'       => ['rate' => $rate ? (float) $rate : null],
        'audit'    => ['head' => $auditHead],
        'signing'  => ['stable' => $keyOk,
                       'detail' => $keyOk ? null
                           : 'APP_KEY is unset and api/storage/.app_key could not be written, so each request signs with a different key. Every form will fail and every signed link will be rejected. Set APP_KEY (32+ characters) in api/.env, or make api/storage writable.'],
        'nominal'  => ($stuck === 0 && $badSig === 0 && $keyOk),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   2. Admissions
   ───────────────────────────────────────────────────────────────────────── */

/** SQL: the applications flagged for the assessment (admissions fix 10) — an
 *  instrument that is not a course of its own, or "not sure" of the level. The
 *  same rule as mam_enrol_needs_assessment(), for a filter. */
function mam_console_assessment_sql(): string {
    return "((COALESCE(a.discipline, '') NOT IN (SELECT code FROM courses WHERE active = 1)
              AND COALESCE(a.discipline, '') NOT IN ('" . implode("','", array_keys(MAM_DISCIPLINE_ALIASES)) . "'))
          OR (a.pathway IN ('standard','certified-musician','grand-musician') AND COALESCE(a.level, '') = ''))";
}

/** The words for money recorded (or reported) and not yet checked by a second
 *  person — the Admissions money card, the Money row and the enrol banner all
 *  say exactly this, from here. */
const MAM_CONSOLE_SECOND_CHECK = 'Waiting for a second check';

/**
 * A payment's status as a person reads it — never the stored code.
 *
 * `$awaitingCheck`: a PENDING claim (offline-payments.php) sits on this charge.
 * The charge itself still reads `pending`, but "started, not paid" told the
 * office nothing had happened when somebody had recorded the money and it was
 * waiting for a second person. A settled or refunded charge is never relabelled.
 */
function mam_console_payment_status_label(string $status, ?string $purpose = null, bool $awaitingCheck = false): string {
    $what = ['booking_fee' => 'Registration fee', 'tuition' => 'Tuition', 'fee' => 'Fee', 'store' => 'Store order'][(string) $purpose] ?? 'Payment';
    if ($awaitingCheck && !in_array($status, ['succeeded', 'refunded'], true)) {
        return $what . ': ' . lcfirst(MAM_CONSOLE_SECOND_CHECK);
    }
    $state = [
        'succeeded' => 'paid', 'pending_bank_transfer' => 'awaiting the bank transfer', 'pending' => 'started, not paid',
        'failed' => 'failed', 'refunded' => 'refunded', 'abandoned' => 'not completed', 'cancelled' => 'cancelled',
    ][$status] ?? str_replace('_', ' ', $status);
    return $what . ' ' . $state;
}

/** The same, for a payment row from mam_console_admission_detail() (`claim_pending` from its query). */
function mam_console_payment_row_label(array $p): string {
    return mam_console_payment_status_label((string) ($p['status'] ?? ''), (string) ($p['purpose'] ?? ''), (int) ($p['claim_pending'] ?? 0) > 0);
}

/**
 * The intake board. Year-round applications, with the two other intakes v1
 * keeps in their own tables — summer and the MAM Scholars Initiative — listed
 * from THOSE tables (they used to be counted and never shown: the scholarship
 * filter read the applications table's pathway for a value nothing writes).
 */
/**
 * The Applications screen's ONE kind filter (2026-11-30). The board used to
 * draw two rows that both filtered by kind — the old intake row (All
 * applications · Year-round · Needs assessment · Summer · Scholars) over the
 * admissions model's own (Every kind · Year-round · Summer · Scholars ·
 * Faculty). The list is the model's now; an old LIST address maps onto it so
 * bookmarks and links keep working: type=summer|scholarship → that kind,
 * type=assess → Year-round + the "Needs assessment" flag on the stage row,
 * no type → every kind, and an old year-round stage key to the model's.
 * An address that names a record (`app`) still opens that record's own
 * screen (the card's "Old screen" link, ⌘K, the Scholars email).
 */
function mam_console_admissions_query(array $q): array {
    $type = (string) ($q['type'] ?? '');
    if ($type === 'all' || !empty($q['app'])) return $q;
    // Before the copy has filled the model, the old lists are the only ones with rows.
    if (mam_console_int('adm.model.n', 'SELECT COUNT(*) FROM admission_applications') === 0) return $q;
    $kind = ['summer' => 'summer', 'scholarship' => 'scholarship', 'assess' => 'student'][$type] ?? (string) ($q['kind'] ?? '');
    $st = (string) ($q['stage'] ?? '');
    $stage = $type === 'assess' ? 'assess'
        : (['' => 'open', 'review' => 'under_review', 'in_review' => 'under_review', 'waitlisted' => 'waitlist', 'accepted' => 'decision_made',
            'offered' => 'decision_made', 'paid' => 'unfinished', 'cancelled' => 'closed', 'expired' => 'closed', 'other' => 'all'][$st]
           ?? (in_array($st, array_merge(MAM_ADM_STAGES, MAM_CONSOLE_ADM_VIEWS), true) ? $st : 'open'));
    return ['type' => 'all', 'kind' => $kind, 'stage' => $stage] + array_diff_key($q, ['type' => 1, 'kind' => 1, 'stage' => 1]);
}

/** Which kind chip a screen lights: the model's kind, or the old record screen's. */
function mam_console_admissions_kind_now(array $d): string {
    $type = (string) ($d['type'] ?? '');
    if ($type === 'all') return (string) ($d['all']['kind'] ?? '');
    return ['summer' => 'summer', 'scholarship' => 'scholarship'][$type] ?? 'student';
}

/** The Applications list's stage views beside the model's own stages (mam_adm_list). */
const MAM_CONSOLE_ADM_VIEWS = ['open', 'all', 'waitlist', 'unfinished', 'unreleased', 'offer', 'assess'];

/** How many open applications are past the promise for their stage (the "N overdue" chip), for one kind or all. */
function mam_console_adm_overdue(string $kind = ''): int {
    $w = "stage IN ('submitted','under_review','assessment','offer_accepted')";
    $a = [];
    if ($kind !== '') { $w .= ' AND kind = ?'; $a[] = $kind; }
    $n = 0;
    foreach (mam_db_all("SELECT id, stage, stage_at, submitted_at, created_at FROM admission_applications WHERE $w", $a) as $r) {
        if (mam_adm_sla($r)['overdue']) $n++;
    }
    return $n;
}

function mam_console_admissions(array $q = []): array {
    $stage = (string) ($q['stage'] ?? '');
    $type  = (string) ($q['type'] ?? '');
    $search = trim((string) ($q['q'] ?? ''));
    if (!in_array($type, ['', 'assess', 'summer', 'scholarship', 'all'], true)) $type = '';

    $types = [
        'programme'   => mam_console_int('adm.t.prog', "SELECT COUNT(*) FROM applications"),
        'assess'      => mam_console_int('adm.t.assess', "SELECT COUNT(*) FROM applications a WHERE a.status NOT IN ('cancelled','expired','enrolled') AND " . mam_console_assessment_sql()),
        'summer'      => mam_console_int('adm.t.sum', "SELECT COUNT(*) FROM summer_applications"),
        'scholarship' => mam_console_int('adm.t.sch', "SELECT COUNT(*) FROM scholarship_applications"),
        // The admissions model (schema v115): every kind in one list.
        'all'         => mam_console_int('adm.t.all', "SELECT COUNT(*) FROM admission_applications"),
    ];
    $base = ['types' => $types, 'stage' => $stage, 'type' => $type, 'q' => $search,
             // The one kind row counts the admissions model on every screen.
             'adm_counts' => mam_console_try('adm.kind.counts', fn() => mam_adm_counts(), ['kind' => [], 'stage' => [], 'total' => 0]),
             'stages' => mam_console_funnel_stages(), 'rows' => [], 'detail' => null,
             'summer_rows' => [], 'summer_detail' => null, 'scholar_rows' => [], 'scholar_detail' => null,
             'stale' => mam_console_int('adm.stale',
                 "SELECT COUNT(*) FROM applications WHERE status IN ('pending','submitted') AND created_at < ?",
                 [gmdate('Y-m-d H:i:s', time() - 5 * 86400)])];
    $like = '%' . $search . '%';

    if ($type === 'summer') {
        $w = $search !== '' ? 'WHERE (reference LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)' : '';
        $base['summer_rows'] = mam_console_rows('adm.sum.rows',
            "SELECT id, reference, first_name, last_name, email, guardian_name, discipline, status, session_year,
                    age_at_submission, identity_hold, created_at
               FROM summer_applications $w ORDER BY id DESC LIMIT 200", $search !== '' ? [$like, $like, $like, $like] : []);
        $sid = (int) ($q['app'] ?? 0) ?: (int) ($base['summer_rows'][0]['id'] ?? 0);
        if ($sid > 0) {
            $d = mam_console_row('adm.sum.detail', "SELECT * FROM summer_applications WHERE id = ?", [$sid]);
            if ($d) {
                $d['legal'] = mam_summer_transitions()[(string) $d['status']] ?? [];
                $h = (string) ($d['identity_hold'] ?? '') !== '' ? json_decode((string) $d['identity_hold'], true) : null;
                $d['hold_text'] = is_array($h) ? mam_summer_identity_hold_text($h) : null;
                $d['enrolment'] = mam_console_row('adm.sum.enr',
                    "SELECT ce.status, co.title FROM course_enrollments ce JOIN cohorts co ON co.id = ce.cohort_id
                       JOIN users u ON u.id = ce.student_id
                      WHERE LOWER(u.email) = LOWER(?) AND co.term = ? ORDER BY ce.id DESC LIMIT 1",
                    [(string) $d['email'], 'SUMMER-' . (int) ($d['session_year'] ?? date('Y'))]);
                $base['summer_detail'] = $d;
            }
        }
        return $base;
    }

    if ($type === 'all') {
        // One list across every way in, from the admissions model. Every write
        // posts to the adm_* handlers in admin/index.php (admission-model.php).
        $kind = (string) ($q['kind'] ?? '');
        $kind = in_array($kind, MAM_ADM_KINDS, true) ? $kind : '';
        $astage = (string) ($q['stage'] ?? 'open');
        $astage = in_array($astage, array_merge(MAM_ADM_STAGES, MAM_CONSOLE_ADM_VIEWS), true) ? $astage : 'open';
        // The triage inbox (2026-11-30): sorted Overdue · New · Waiting by default,
        // each row's waiting time toned against its stage's promise (mam_adm_sla),
        // and "N overdue" a filter of its own (?due=overdue, over the open list).
        $sort = in_array((string) ($q['sort'] ?? ''), ['newest', 'oldest'], true) ? (string) $q['sort'] : 'triage';
        $due = (string) ($q['due'] ?? '') === 'overdue';
        $rows = mam_console_try('adm.all.rows', fn() => mam_adm_list(['kind' => $kind, 'stage' => $due ? 'open' : $astage, 'q' => $search]), []);
        foreach ($rows as &$r) $r['sla'] = mam_adm_sla($r);
        unset($r);
        if ($due) $rows = array_values(array_filter($rows, static fn($r) => $r['sla']['overdue']));
        $base['all'] = [
            'kind' => $kind,
            'stage' => $astage,
            'sort' => $sort,
            'due' => $due ? 'overdue' : '',
            'overdue' => mam_console_try('adm.all.overdue', fn() => mam_console_adm_overdue($kind), 0),
            'counts' => $base['adm_counts'],
            'rows' => $rows,
            'groups' => mam_adm_triage($rows, $sort),
            'detail' => null,
            'review' => mam_console_try('adm.all.review', fn() => mam_adm_review_list('open', 50), []),
            // Ticked rows (?sel[]=): the moves valid for EVERY one of them (admission-decide.php).
            'bulk' => !empty($q['sel']) && is_array($q['sel'])
                ? mam_console_try('adm.all.bulk', fn() => mam_adm_bulk_actions(array_slice(array_map('intval', $q['sel']), 0, 200), ((int) ($GLOBALS['adminUser']['id'] ?? 0)) ?: null), null) : null,
            // Scheduled releases (admission-policy.php), shown in "Decided, not released".
            'releases' => $astage === 'unreleased' ? mam_console_try('adm.all.releases', fn() => mam_adm_release_batches(), ['upcoming' => [], 'recent' => []]) : null,
        ];
        // With no record named, the card opens on the first row of the list as the
        // office reads it — the top of the triage order, not the newest id.
        $aid = (int) ($q['app'] ?? 0) ?: (int) ($base['all']['groups'][0]['rows'][0]['id'] ?? 0);
        if ($aid > 0) $base['all']['detail'] = mam_console_try('adm.all.card', fn() => mam_adm_card($aid), null);
        return $base;
    }

    if ($type === 'scholarship') {
        $w = $search !== '' ? 'WHERE (reference LIKE ? OR full_name LIKE ? OR email LIKE ?)' : '';
        $base['scholar_rows'] = mam_console_rows('adm.sch.rows',
            "SELECT id, reference, application_reference, full_name, email, age_band, experience, readiness_signal, status, created_at
               FROM scholarship_applications $w ORDER BY id DESC LIMIT 200", $search !== '' ? [$like, $like, $like] : []);
        $cid = (int) ($q['app'] ?? 0) ?: (int) ($base['scholar_rows'][0]['id'] ?? 0);
        if ($cid > 0) $base['scholar_detail'] = mam_console_row('adm.sch.detail', "SELECT * FROM scholarship_applications WHERE id = ?", [$cid]);
        return $base;
    }

    $where = []; $args = [];
    $stageMap = mam_console_admission_stage_statuses();
    // Links written before the chips were one-per-status still land somewhere sensible.
    $alias = ['review' => 'in_review', 'offered' => 'accepted'];
    if (isset($alias[$stage])) $stage = $alias[$stage];
    if ($stage === 'other') {
        $known = array_merge(...array_values($stageMap));
        $where[] = 'a.status NOT IN (' . implode(',', array_fill(0, count($known), '?')) . ')';
        foreach ($known as $k) $args[] = $k;
    } elseif (isset($stageMap[$stage])) {
        $in = implode(',', array_fill(0, count($stageMap[$stage]), '?'));
        $where[] = "a.status IN ($in)";
        foreach ($stageMap[$stage] as $s) $args[] = $s;
    }
    if ($type === 'assess') {
        $where[] = "a.status NOT IN ('cancelled','expired','enrolled')";
        $where[] = mam_console_assessment_sql();
    }
    if ($search !== '') {
        $where[] = "(a.reference LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR a.parent_email LIKE ?)";
        array_push($args, $like, $like, $like, $like, $like);
    }
    $sql = "SELECT a.id, a.reference, a.status, a.pathway, a.program, a.level, a.discipline,
                   a.created_at, a.total_usd, a.readiness_signal, a.assignee_id, a.session, a.identity_hold,
                   c.first_name, c.last_name, c.email, c.phone,
                   u.name AS assignee,
                   CASE WHEN " . mam_console_assessment_sql() . " THEN 1 ELSE 0 END AS needs_assessment
              FROM applications a
              LEFT JOIN customers c ON c.id = a.customer_id
              LEFT JOIN users u ON u.id = a.assignee_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . " ORDER BY a.created_at ASC LIMIT 200";

    $base['rows'] = mam_console_rows('adm.rows', $sql, $args);
    $base['stage'] = $stage;

    $appId = (int) ($q['app'] ?? 0);
    if ($appId <= 0 && $base['rows']) $appId = (int) $base['rows'][0]['id'];
    if ($appId > 0) $base['detail'] = mam_console_application($appId);
    return $base;
}

/**
 * Faculty applications: teaching requests waiting for a yes (faculty_invites
 * 'requested'), invitations out, and instructor applications with the panel's
 * detail. Every action posts to the existing handlers in admin/index.php
 * (faculty_request_review, faculty_invite, faculty_app_status,
 * faculty_assign_subjects) — nothing here writes.
 */
function mam_console_faculty(array $q = []): array {
    $requests = mam_console_rows('fac.req',
        "SELECT id, email, name, source, created_at FROM faculty_invites WHERE status = 'requested' ORDER BY id DESC LIMIT 100");
    $invited = mam_console_rows('fac.inv',
        "SELECT id, email, name, invited_at, expires_at FROM faculty_invites WHERE status = 'invited' ORDER BY id DESC LIMIT 50");
    $apps = mam_console_rows('fac.apps',
        "SELECT id, email, full_name, disciplines, experience_years, location, readiness_signal, status, created_at
           FROM instructor_applications ORDER BY id DESC LIMIT 200");
    $detail = null;
    $id = (int) ($q['app'] ?? 0) ?: (int) ($apps[0]['id'] ?? 0);
    if ($id > 0) {
        $detail = mam_console_try('fac.detail', fn() => mam_faculty_application_detail($id), null);
        if ($detail) {
            $detail['legal'] = mam_faculty_app_transitions()[(string) $detail['status']] ?? [];
            $detail['account'] = mam_console_row('fac.acct', "SELECT id, status FROM users WHERE LOWER(email) = LOWER(?)", [(string) $detail['email']]);
        }
    }
    $counts = [];
    foreach (mam_console_rows('fac.counts', "SELECT status, COUNT(*) n FROM instructor_applications GROUP BY status") as $r) $counts[(string) $r['status']] = (int) $r['n'];
    return ['requests' => $requests, 'invited' => $invited, 'apps' => $apps, 'detail' => $detail, 'counts' => $counts];
}

/** The applicant card: everything a first look needs, plus its own history. */
function mam_console_application(int $id): ?array {
    $a = mam_console_row('adm.detail',
        "SELECT a.*, c.first_name, c.last_name, c.email, c.phone, c.country, c.dob,
                u.name AS assignee
           FROM applications a
           LEFT JOIN customers c ON c.id = a.customer_id
           LEFT JOIN users u ON u.id = a.assignee_id
          WHERE a.id = ?", [$id]);
    if (!$a) return null;

    $a['events'] = mam_console_rows('adm.events',
        "SELECT e.from_status, e.to_status, e.reason, e.created_at, u.name actor
           FROM application_events e LEFT JOIN users u ON u.id = e.actor_id
          WHERE e.application_id = ? ORDER BY e.created_at DESC, e.id DESC LIMIT 20", [$id]);
    $a['notes'] = mam_console_rows('adm.notes',
        "SELECT n.*, u.name author FROM application_notes n
           LEFT JOIN users u ON u.id = n.author_id
          WHERE n.application_id = ? ORDER BY n.created_at DESC LIMIT 10", [$id]);
    $a['payments'] = mam_console_rows('adm.pay',
        "SELECT p.id, p.reference, p.provider, p.purpose, p.status, p.amount, p.currency, p.amount_usd_cents, p.created_at,
                (SELECT COUNT(*) FROM fee_transfer_claims c WHERE c.payment_id = p.id AND c.status = 'pending') AS claim_pending
           FROM payments p WHERE p.application_id = ? ORDER BY p.created_at DESC, p.id DESC", [$id]);
    // What the office must settle at the assessment, if anything (fix 10), and
    // whether the registration fee is paid or already waived (fix 5).
    $a['assessment'] = mam_console_try('adm.assess', fn() => mam_enrol_needs_assessment($a), null);
    $a['fee_settled'] = (bool) mam_console_try('adm.fee', fn() => mam_enrol_fee_settled($a), false);
    $a['contact'] = mam_console_try('adm.contact', fn() => mam_application_contact($a), null);
    $a['readiness'] = mam_console_try('adm.readiness',
        fn() => mam_application_readiness($a), null);
    /* ── Student management: what the assign / placement forms offer ──
       Staff an application can be assigned to (admins and instructors who can
       sign in), and the course × level catalogue an Auditer placement is
       recorded against — both handlers (app_assign, record_placement) check
       again; these are only the choices. */
    $a['staff'] = mam_console_rows('adm.staff',
        "SELECT id, name, role FROM users WHERE role IN ('admin','instructor') AND status = 'active' ORDER BY name LIMIT 200");
    $a['courses'] = mam_console_rows('adm.courses', "SELECT code, name FROM courses WHERE active = 1 ORDER BY sort_order, name");
    $a['levels'] = mam_console_rows('adm.levels', "SELECT code, name FROM levels ORDER BY sort_order, name");
    // What "Complete the enrolment" would do with no overrides: the form opens
    // pre-filled with it, so a registrar confirms rather than retypes codes.
    $a['programmes'] = mam_console_rows('adm.progs', "SELECT code, name FROM programs ORDER BY sort_order, name");
    $a['resolved'] = mam_console_try('adm.resolve', fn() => mam_enrol_resolve((int) $a['id']), null);
    // The latest placement already on file for this applicant's student account, if any.
    $a['auditer'] = mam_console_row('adm.auditer',
        "SELECT r.recommended_pathway, r.audited_at FROM auditer_results r
           JOIN users su ON su.id = r.student_id
          WHERE su.customer_id = ? ORDER BY r.id DESC LIMIT 1", [(int) ($a['customer_id'] ?? 0)]);
    /* ── end student management ── */
    /* Money that arrived offline (offline-payments.php): what the registration
       fee and the old /tuition charge would each accept, or why not, and what is
       already waiting for a second check. The refusal codes are expected answers,
       not read failures, so they are caught here rather than registered. */
    $a['offline'] = [];
    foreach (MAM_OFFLINE_APP_PURPOSES as $pp => $lbl) {
        try {
            $ch = mam_fee_offline_app_charge($id, $pp);
            $a['offline'][$pp] = ['ok' => true, 'label' => $lbl, 'expected_minor' => (int) $ch['expected_minor'], 'currency' => (string) $ch['currency'],
                'expected' => mam_fee_display((int) $ch['expected_minor'], (string) $ch['currency'])];
        } catch (\Throwable $e) {
            $a['offline'][$pp] = ['ok' => false, 'label' => $lbl, 'why' => $e->getMessage()];
        }
    }
    $a['offline_pending'] = array_values(array_filter(mam_console_try('adm.offline', fn() => mam_fee_offline_queue(500), []) ?: [],
        static fn($q) => $q['payment_id'] !== null && in_array($q['payment_id'], array_map('intval', array_column(
            mam_db_all('SELECT id FROM payments WHERE application_id = ?', [$id]), 'id')), true)));
    return $a;
}

/* ─────────────────────────────────────────────────────────────────────────────
   3–4. Money: invoices, ledger
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_invoices(array $q = []): array {
    $aging = ['current' => 0, 'd30' => 0, 'd60' => 0, 'd60p' => 0];
    foreach (mam_console_rows('inv.aging',
        "SELECT due_on, total_usd_cents, paid_minor, total_minor, status FROM fee_invoices
          WHERE status IN ('issued','part_paid')") as $r) {
        $cents = (int) $r['total_usd_cents'];
        $days = $r['due_on'] ? (int) floor((time() - (int) strtotime((string) $r['due_on'])) / 86400) : 0;
        if ($days <= 0)      $aging['current'] += $cents;
        elseif ($days <= 30) $aging['d30'] += $cents;
        elseif ($days <= 60) $aging['d60'] += $cents;
        else                 $aging['d60p'] += $cents;
    }

    $rows = mam_console_rows('inv.rows',
        "SELECT i.id, i.public_ref, i.status, i.currency, i.due_on, i.issued_on,
                i.total_minor, i.paid_minor, i.total_usd_cents, i.fx_rate_usd_ngn,
                i.aid_minor, i.waiver_minor, i.sibling_minor, i.dunning_stage,
                s.name student, g.name guardian
           FROM fee_invoices i
           LEFT JOIN users s ON s.id = i.student_id
           LEFT JOIN users g ON g.id = i.guardian_id
          ORDER BY (i.status IN ('issued','part_paid')) DESC, i.due_on ASC LIMIT 120");

    return [
        'aging' => $aging,
        'rows'  => $rows,
        'suspense' => mam_console_rows('inv.suspense',
            "SELECT reference, provider, provider_reference, amount, currency, amount_usd_cents, created_at
               FROM payments WHERE " . MAM_CONSOLE_SUSPENSE . "
              ORDER BY created_at DESC LIMIT 10"),
        'outstanding' => mam_console_outstanding_cents(),
        'collected'   => mam_console_collected_cents(),
        'grace_days'  => (int) mam_console_try('inv.grace', fn() => (int) mam_setting_num('fee_grace_days', 14), 14),
        // The office's side (HANDOFF §4t): who can be invoiced, the plans a
        // guardian asked for that nobody has agreed, and the invoice that is open.
        'students' => mam_console_rows('inv.students',
            "SELECT DISTINCT u.id, u.name, u.email FROM users u
               LEFT JOIN user_roles r ON r.user_id = u.id
              WHERE (u.role = 'student' OR r.role = 'student') AND COALESCE(u.status, 'active') <> 'deleted'
              ORDER BY u.name LIMIT 3000"),
        'plans_waiting' => mam_console_rows('inv.plans',
            "SELECT p.id, p.invoice_id, p.instalments, p.created_at, i.public_ref, s.name student
               FROM fee_payment_plans p JOIN fee_invoices i ON i.id = p.invoice_id
               LEFT JOIN users s ON s.id = i.student_id
              WHERE p.status = 'active' AND p.approved_by IS NULL ORDER BY p.created_at LIMIT 50"),
        // Waiting for a second check, oldest first: transfers families reported
        // and payments the office recorded (offline-payments.php), for invoices
        // and for application charges alike. The rows carry no amount or
        // reference: the checker types those from the statement or cash book.
        'claims_waiting' => mam_console_try('inv.claims', fn() => mam_fee_offline_queue(100), []) ?: [],
        // Who can check: with one holder of `fees`, nobody can, and the screen says so.
        'second_check' => mam_console_try('inv.second', fn() => mam_fee_second_check_state(), ['holders' => 0, 'names' => [], 'others' => [], 'possible' => false]),
        'offline_methods' => MAM_OFFLINE_METHODS,
        'unapplied_open' => mam_console_rows('inv.unapplied',
            "SELECT u.id, u.invoice_id, u.over_minor, u.currency, u.reference, u.created_at, i.public_ref, s.name student
               FROM fee_online_unapplied u LEFT JOIN fee_invoices i ON i.id = u.invoice_id
               LEFT JOIN users s ON s.id = i.student_id
              WHERE u.status = 'open' ORDER BY u.created_at LIMIT 50"),
        'detail' => isset($q['id']) && (int) $q['id'] > 0 ? mam_console_try('inv.detail', fn() => mam_console_invoice_detail((int) $q['id']), null) : null,
        'methods' => MAM_FEE_PAY_METHODS,
        /* fee-review.php (v100): drafts waiting for a second pair of eyes, what
           families have asked, and the discount codes. */
        'drafts_waiting' => mam_console_rows('inv.drafts',
            "SELECT i.id, i.public_ref, i.total_minor, i.currency, i.created_at, i.reviewed_at, s.name student, c.name drafted_by
               FROM fee_invoices i LEFT JOIN users s ON s.id = i.student_id LEFT JOIN users c ON c.id = i.created_by
              WHERE i.status = 'draft' ORDER BY i.created_at LIMIT 50"),
        'queries_open' => mam_console_rows('inv.queries',
            "SELECT q.id, q.invoice_id, q.kind, q.message, q.status, q.created_at, i.public_ref, s.name student, g.name guardian
               FROM fee_invoice_queries q JOIN fee_invoices i ON i.id = q.invoice_id
               LEFT JOIN users s ON s.id = i.student_id LEFT JOIN users g ON g.id = q.raised_by
              WHERE q.status IN ('open','countered') ORDER BY q.status, q.created_at LIMIT 50"),
        'codes' => mam_console_try('inv.codes', fn() => mam_fee_codes(), []) ?: [],
        'review_required' => (bool) mam_console_try('inv.revreq', fn() => mam_fee_review_required(), true),
        'review_two_person' => (int) mam_console_try('inv.rev2', fn() => mam_setting_num('fee_review_two_person', 1), 1) === 1,
    ];
}

/** One invoice, for the console: the family's own view plus what only the office sees. */
function mam_console_invoice_detail(int $id): ?array {
    $inv = mam_fee_invoice_get($id);
    if (!$inv) return null;
    $row = mam_db_row('SELECT student_id, guardian_id, status, total_minor, paid_minor FROM fee_invoices WHERE id = ?', [$id]);
    $inv['payments'] = mam_fee_payments_for($id);
    $inv['awards'] = mam_db_all("SELECT * FROM fee_aid_awards WHERE student_id = ? ORDER BY status = 'active' DESC, id DESC", [(int) $row['student_id']]);
    $inv['plan_row'] = mam_db_row("SELECT * FROM fee_payment_plans WHERE invoice_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [$id]);
    $inv['editable'] = mam_fee_editable(['status' => $row['status']]);
    $inv['has_guardian'] = $row['guardian_id'] !== null;
    $inv['student_id'] = (int) $row['student_id'];
    $full = mam_db_row('SELECT * FROM fee_invoices WHERE id = ?', [$id]);
    $inv['review'] = ['checks' => mam_fee_review_checks($id), 'reviewed' => mam_fee_is_reviewed($full),
        'reviewed_at' => $full['reviewed_at'] ?? null,
        'reviewer' => !empty($full['reviewed_by']) ? (mam_db_row('SELECT name FROM users WHERE id = ?', [(int) $full['reviewed_by']])['name'] ?? '') : '',
        'stale' => !empty($full['reviewed_at']) && !mam_fee_is_reviewed($full)];
    $inv['queries'] = mam_fee_queries_for($id);
    // This invoice's claims waiting for a second check, with who recorded each.
    $inv['pending_checks'] = array_values(array_filter(mam_console_try('inv.pending', fn() => mam_fee_offline_queue(500), []) ?: [],
        static fn($q) => (int) $q['invoice_id'] === $id));
    $inv['codes_used'] = mam_db_all('SELECT r.amount_minor, r.created_at, c.code, c.label FROM fee_discount_redemptions r
                                      JOIN fee_discount_codes c ON c.id = r.code_id WHERE r.invoice_id = ?', [$id]);
    /* Online charges against this invoice that have CLEARED, beside what each
     * one was credited. A charge can clear after the office has recorded the
     * same money by hand, or after a void; the family has paid either way, so
     * the difference is a refund the office owes and must be able to see here,
     * not only in the audit log. */
    $inv['online'] = [];
    foreach (mam_console_rows('inv.online',
        "SELECT p.reference, p.provider, p.fee_minor, p.amount_minor, p.verified_at,
                COALESCE((SELECT SUM(fp.amount_minor) FROM fee_payments fp
                           WHERE fp.invoice_id = p.fee_invoice_id AND fp.reference = p.reference
                             AND fp.status = 'recorded'), 0) AS credited
           FROM payments p
          WHERE p.fee_invoice_id = ? AND p.purpose = 'fee' AND " . MAM_CONSOLE_PAID . "
          ORDER BY p.id", [$id]) as $o) {
        $o['refund_minor'] = max(0, (int) $o['fee_minor'] - (int) $o['credited']);
        $o['unapplied'] = mam_console_try('inv.unap1', fn() => mam_db_row('SELECT * FROM fee_online_unapplied WHERE reference = ?', [$o['reference']]), null);
        $inv['online'][] = $o;
    }
    // Where an overpayment can be moved: the same child's other open invoices, same currency.
    $inv['open_siblings'] = mam_console_rows('inv.siblings',
        "SELECT id, public_ref, term_label, currency, total_minor - paid_minor AS due_minor FROM fee_invoices
          WHERE student_id = ? AND id <> ? AND status IN ('issued','part_paid') ORDER BY id", [(int) $row['student_id'], $id]);
    return $inv;
}

function mam_console_ledger(): array {
    $rows = mam_console_rows('led.rows',
        "SELECT p.id, p.reference, p.provider, p.provider_reference, p.status, p.purpose,
                p.amount, p.currency, p.amount_usd_cents, p.fx_rate_usd_ngn, p.created_at,
                p.verified_at, a.reference app_ref, c.first_name, c.last_name
           FROM payments p
           LEFT JOIN applications a ON a.id = p.application_id
           LEFT JOIN customers c ON c.id = a.customer_id
          ORDER BY p.created_at DESC LIMIT 60");

    $byCur = mam_console_rows('led.bycur',
        "SELECT currency, COUNT(*) n, COALESCE(SUM(amount_usd_cents),0) usd
           FROM payments WHERE " . MAM_CONSOLE_PAID . " GROUP BY currency ORDER BY usd DESC");

    $unpriced = mam_console_int('led.unpriced',
        "SELECT COUNT(*) FROM payments WHERE " . MAM_CONSOLE_PAID . " AND amount_usd_cents IS NULL");

    // Bank transfers still waiting — ALL of them, oldest first, because the 60
    // most recent rows above hide exactly the transfer that has waited longest.
    $awaiting = mam_console_rows('led.await',
        "SELECT p.id, p.application_id, p.reference, p.purpose, p.amount, p.currency, p.amount_usd_cents, p.created_at,
                a.reference app_ref, c.first_name, c.last_name
           FROM payments p
           LEFT JOIN applications a ON a.id = p.application_id
           LEFT JOIN customers c ON c.id = a.customer_id
          WHERE p.status = 'pending_bank_transfer'
          ORDER BY p.created_at ASC, p.id ASC LIMIT 200");
    // A transfer already RECORDED is waiting for its second check, not for a recorder.
    $pendingByPay = [];
    foreach (mam_console_try('led.claims', fn() => mam_fee_offline_queue(500), []) ?: [] as $qc) {
        if ($qc['payment_id'] !== null) $pendingByPay[$qc['payment_id']] = $qc;
    }
    foreach ($awaiting as &$aw) {
        $aw['claim'] = $pendingByPay[(int) $aw['id']] ?? null;
    }
    unset($aw);

    // Settlement reconciliation: money taken whose effects (credit, enrolment,
    // order release) have not run yet — the job the claim queued, plus the
    // pre-job payments whose effect is visibly missing. Each has a Finish.
    $unfinished = [];
    foreach (mam_console_try('led.settle', fn() => mam_payment_settle_backlog(100), []) ?: [] as $b) {
        $unfinished[] = ['reference' => $b['reference'], 'purpose' => (string) ($b['payment']['purpose'] ?? ''),
                         'why' => $b['job_status'] === 'failed' ? 'effects failed: ' . (string) $b['last_error'] : 'effects queued, not yet run',
                         'attempts' => $b['attempts'], 'since' => $b['queued_at']];
    }
    $queued = array_column($unfinished, 'reference');
    foreach (mam_console_try('led.legacy', fn() => mam_payment_effects_missing_legacy(100), []) ?: [] as $m) {
        if (in_array($m['reference'], $queued, true)) continue;
        $unfinished[] = ['reference' => $m['reference'], 'purpose' => (string) ($m['purpose'] ?? ''),
                         'why' => (string) $m['missing'], 'attempts' => 0, 'since' => null];
    }

    return [
        'rows' => $rows,
        'awaiting' => $awaiting,
        'unfinished' => $unfinished,
        'accounts' => [
            ['label' => 'Tuition & fees received', 'cents' => mam_console_int('led.tuition',
                "SELECT COALESCE(SUM(amount_usd_cents),0) FROM payments WHERE " . MAM_CONSOLE_PAID . " AND (purpose IS NULL OR purpose <> 'store')")],
            ['label' => 'Store & materials',  'cents' => mam_console_int('led.store',
                "SELECT COALESCE(SUM(amount_usd_cents),0) FROM payments WHERE " . MAM_CONSOLE_PAID . " AND purpose = 'store'")],
            ['label' => 'Student receivable', 'cents' => mam_console_outstanding_cents()],
            ['label' => 'Suspense · unmatched', 'cents' => mam_console_int('led.susp',
                "SELECT COALESCE(SUM(amount_usd_cents),0) FROM payments WHERE " . MAM_CONSOLE_SUSPENSE)],
            // Per invoice, at its frozen rate — credits used to be summed in raw
            // minor units across currencies and shown as dollars.
            ['label' => 'Gift aid credited',  'cents' => -mam_console_int('led.aid',
                "SELECT COALESCE(SUM(" . mam_console_invoice_usd_sql('c.amount_minor') . "),0)
                   FROM fee_invoice_credits c JOIN fee_invoices i ON i.id = c.invoice_id WHERE i.status <> 'void'")],
        ],
        'by_currency' => $byCur,
        'unpriced'    => $unpriced,
        'rate'        => mam_console_try('led.rate', fn() => mam_usd_to_ngn_rate(false), null),
        'terms'       => mam_console_try('led.terms', fn() => mam_calendar_terms(6), []) ?: [],
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   5. Students
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The members roster (HANDOFF §4w — NGG's list rules, ported).
 *
 * Every filter and the sort are ALLOW-LISTED by name; the caller never
 * contributes SQL text, and an unknown value falls back to the default rather
 * than erroring, so a stale bookmark still shows the roster. The total is the
 * true total for the filter, counted before paging, and "select all N
 * matching" asks mam_console_students_ids() for the same WHERE — a filter is
 * never applied to the drawn page.
 *
 * The band is shown and is NOT a sort key: sorting children by a composite
 * makes the table a ranking whatever the heading says (CLAUDE.md #12/#13).
 */
const MAM_ROSTER_PAGE = 50;
const MAM_ROSTER_SORTS = [
    'name'   => 'LOWER(u.name) ASC, u.id ASC',
    'newest' => 'u.created_at DESC, u.id DESC',
    'number' => "CASE WHEN COALESCE(u.enrollment_ref,'') = '' THEN 1 ELSE 0 END, u.enrollment_ref ASC, u.id ASC",
    'login'  => 'CASE WHEN u.last_login IS NULL THEN 1 ELSE 0 END, u.last_login DESC, u.id ASC',
];

function mam_console_students_where(array $q): array {
    $where = ["u.role = 'student'"]; $args = [];
    $stage = (string) ($q['stage'] ?? '');
    if (in_array($stage, ['active', 'roster', 'suspended'], true)) { $where[] = 'u.status = ?'; $args[] = $stage; }
    $type = (string) ($q['type'] ?? '');
    if ($type === 'scholarship') $where[] = "u.student_type = 'scholarship'";
    elseif ($type === 'paying') $where[] = "COALESCE(u.student_type, '') <> 'scholarship'";
    switch ((string) ($q['missing'] ?? '')) {
        case 'number':   $where[] = "COALESCE(u.enrollment_ref, '') = ''"; break;
        case 'photo':    $where[] = "COALESCE(u.avatar_url, '') = ''"; break;
        case 'guardian': $where[] = 'NOT EXISTS (SELECT 1 FROM parent_links pl WHERE pl.student_id = u.id)'; break;
        case 'learning': $where[] = "NOT EXISTS (SELECT 1 FROM course_enrollments ce WHERE ce.student_id = u.id AND ce.status = 'active')"; break;
        case 'login':    $where[] = 'u.last_login IS NULL'; break;
    }
    if (($s = trim((string) ($q['q'] ?? ''))) !== '') {
        $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.enrollment_ref LIKE ? OR u.phone LIKE ?)';
        $like = '%' . $s . '%'; array_push($args, $like, $like, $like, $like);
    }
    return [implode(' AND ', $where), $args];
}

/** Every id matching the filter, up to the bulk cap — "select all N matching". */
function mam_console_students_ids(array $q, int $cap = 500): array {
    [$w, $args] = mam_console_students_where($q);
    $sort = MAM_ROSTER_SORTS[(string) ($q['sort'] ?? '')] ?? MAM_ROSTER_SORTS['name'];
    return array_map('intval', array_column(mam_console_rows('stu.ids', "SELECT u.id FROM users u WHERE $w ORDER BY $sort LIMIT " . (int) $cap, $args), 'id'));
}

function mam_console_students(array $q = []): array {
    [$w, $args] = mam_console_students_where($q);
    $sortKey = isset(MAM_ROSTER_SORTS[(string) ($q['sort'] ?? '')]) ? (string) $q['sort'] : 'name';
    $total = mam_console_int('stu.total', "SELECT COUNT(*) FROM users u WHERE $w", $args);
    $pages = max(1, (int) ceil($total / MAM_ROSTER_PAGE));
    $page  = min($pages, max(1, (int) ($q['page'] ?? 1)));

    $rows = mam_console_rows('stu.rows',
        "SELECT u.id, u.name, u.email, u.status, u.enrollment_ref, u.student_type, u.avatar_url, u.last_login, u.created_at,
                (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.student_id = u.id AND ce.status = 'active') courses,
                (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.student_id = u.id AND ce.status = 'pending') courses_pending,
                (SELECT COUNT(*) FROM parent_links pl WHERE pl.student_id = u.id) guardians,
                (SELECT COALESCE(SUM(i.total_usd_cents - CAST(i.paid_minor AS INTEGER)), 0) FROM fee_invoices i
                   WHERE i.student_id = u.id AND i.status IN ('issued','part_paid')) owed
           FROM users u WHERE $w
          ORDER BY " . MAM_ROSTER_SORTS[$sortKey] . ' LIMIT ' . MAM_ROSTER_PAGE . ' OFFSET ' . (($page - 1) * MAM_ROSTER_PAGE), $args);

    // Attendance for the whole page in ONE grouped query — it used to be two
    // queries per student, up to 400 for one screen.
    $ids = array_map('intval', array_column($rows, 'id'));
    $att = [];
    if ($ids) {
        $in = implode(',', $ids);   // integers, cast above
        foreach (mam_console_rows('stu.att', "SELECT student_id, COUNT(*) tot,
                SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) pres
                FROM session_attendance WHERE student_id IN ($in) GROUP BY student_id") as $a) {
            $att[(int) $a['student_id']] = $a;
        }
    }
    $onb = function_exists('mam_onboarding_batch') ? mam_console_try('stu.onb', fn() => mam_onboarding_batch($ids), []) : [];
    foreach ($rows as &$r) {
        $sid = (int) $r['id'];
        $r['onboarding'] = $onb[$sid] ?? null;
        $r['attendance'] = isset($att[$sid]) && (int) $att[$sid]['tot'] > 0 ? mam_console_pct((int) $att[$sid]['pres'], (int) $att[$sid]['tot']) : null;
        $m = mam_console_try('stu.mastery', fn() => mam_mastery_publishable(mam_mastery_score_cached($sid)), null);
        $r['band'] = ($m && ($m['band'] ?? null)) ? $m['band'] : null;
        $r['band_withheld'] = $m ? (bool) ($m['withheld'] ?? false) : true;
    }
    unset($r);

    $keep = array_intersect_key($q, array_flip(['stage', 'type', 'missing', 'q', 'sort']));
    return [
        'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'page_size' => MAM_ROSTER_PAGE,
        'filters' => $keep, 'sort' => $sortKey,
        'stage' => (string) ($q['stage'] ?? ''), 'q' => (string) ($q['q'] ?? ''),
        'stages' => [
            'active'    => mam_console_int('stu.s.a', "SELECT COUNT(*) FROM users WHERE role='student' AND status='active'"),
            'roster'    => mam_console_int('stu.s.r', "SELECT COUNT(*) FROM users WHERE role='student' AND status='roster'"),
            'suspended' => mam_console_int('stu.s.s', "SELECT COUNT(*) FROM users WHERE role='student' AND status='suspended'"),
        ],
        'bulk_actions' => function_exists('mam_member_bulk_actions') ? mam_member_bulk_actions() : [],
        'bulk_max' => defined('MAM_MEMBERS_BULK_MAX') ? MAM_MEMBERS_BULK_MAX : 500,
        'run' => isset($q['run']) ? mam_console_try('stu.run', fn() => mam_member_bulk_run_get((int) $q['run']), null) : null,
        'member' => isset($q['id']) && (int) $q['id'] > 0 ? mam_console_try('stu.member', fn() => mam_console_member((int) $q['id']), null) : null,
        'duplicates' => !empty($q['dupes']) ? mam_console_try('stu.dupes', fn() => mam_member_duplicates(), []) : null,
        'onboarding' => !empty($q['onboarding']) ? mam_console_try('stu.onbl', fn() => mam_onboarding_incomplete(100), []) : null,
    ];
}

/** One member's record panel: who, status and its history, notes, guardians, sessions. */
function mam_console_member(int $id): ?array {
    $u = mam_db_row('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$u) return null;
    unset($u['password_hash']);
    return [
        'user' => $u,
        'history' => mam_member_status_history($id),
        'notes' => mam_member_notes($id),
        'sessions' => mam_console_int('mem.sess', 'SELECT COUNT(*) FROM sessions WHERE user_id = ?', [$id]),
        'guardians' => mam_console_rows('mem.guard', 'SELECT g.id, g.name, g.email, pl.access_scope FROM parent_links pl
            JOIN users g ON g.id = pl.parent_id WHERE pl.student_id = ? ORDER BY g.name', [$id]),
        'is_staff' => mam_member_is_staff($u),
        'onboarding' => function_exists('mam_onboarding_checklist') ? mam_console_try('mem.onb', fn() => mam_onboarding_checklist($id), null) : null,
    ] + mam_console_member_profile($id);
}

/* ── Student management: one student's whole picture ─────────────────────────
   The rest of what Students → a student shows, read in one place so the page is
   a single record rather than eight screens. Four rules, each a promise made
   elsewhere in this codebase and kept here by construction:
   • ONE enrolment model: the course/cohort rows. The old class model is retired
     and carried into cohorts (legacy-carry.php), so nothing is missing here.
   • The mastery BAND only, via mam_mastery_publishable() — `raw_score` is
     stripped there and is never put in this payload.
   • The week's timetable is READ from class_sessions; nothing here schedules.
   • Safeguarding: only a COUNT of open concerns, and only for a viewer holding
     the safeguarding capability. No category, no body, no reporter — the
     concern itself lives on the safeguarding screen, behind its own guard.
   ───────────────────────────────────────────────────────────────────────── */
function mam_console_member_profile(int $id, ?array $viewer = null): array {
    $courses = mam_console_rows('mem.courses',
        "SELECT ce.id, ce.status, ce.cohort_id, c.code AS course_code, c.name AS course,
                l.code AS level_code, l.name AS level, co.title AS cohort, co.term,
                co.schedule_days, co.schedule_time, iu.name AS instructor
           FROM course_enrollments ce
           JOIN courses c ON c.id = ce.course_id
           LEFT JOIN levels l ON l.id = ce.level_id
           LEFT JOIN cohorts co ON co.id = ce.cohort_id
           LEFT JOIN users iu ON iu.id = COALESCE(ce.instructor_id, co.instructor_id)
          WHERE ce.student_id = ?
          ORDER BY CASE ce.status WHEN 'active' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, c.name", [$id]);

    // This week, Monday to Sunday in the academy's own zone (never the server clock).
    $today = function_exists('mam_calendar_today') ? (string) mam_console_try('mem.today', fn() => mam_calendar_today(), gmdate('Y-m-d')) : gmdate('Y-m-d');
    $mon = date('Y-m-d', strtotime($today . ' -' . ((int) date('N', strtotime($today)) - 1) . ' days'));
    $sun = date('Y-m-d', strtotime($mon . ' +7 days'));
    $week = mam_console_rows('mem.week',
        "SELECT s.id, s.title, s.scheduled_at, s.duration_min, s.status, s.room, s.mode, co.title AS cohort,
                sa.status AS attended
           FROM class_sessions s
           JOIN cohorts co ON co.id = s.cohort_id
           LEFT JOIN session_attendance sa ON sa.session_id = s.id AND sa.student_id = ?
          WHERE s.cohort_id IN (SELECT cohort_id FROM course_enrollments
                                 WHERE student_id = ? AND cohort_id IS NOT NULL AND status IN ('active','pending'))
            AND s.scheduled_at >= ? AND s.scheduled_at < ?
          ORDER BY s.scheduled_at", [$id, $id, $mon, $sun]);

    $att = mam_console_row('mem.att',
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN status IN ('absent','left_early') THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN status IN ('excused','technical_failure','rescheduled') THEN 1 ELSE 0 END) AS excused
           FROM session_attendance WHERE student_id = ?", [$id]) ?: [];
    $tot = (int) ($att['total'] ?? 0);
    $came = (int) ($att['present'] ?? 0) + (int) ($att['late'] ?? 0);
    $attendance = [
        'total' => $tot, 'present' => (int) ($att['present'] ?? 0), 'late' => (int) ($att['late'] ?? 0),
        'absent' => (int) ($att['absent'] ?? 0), 'excused' => (int) ($att['excused'] ?? 0),
        'pct' => $tot > 0 ? mam_console_pct($came, $tot) : null,
    ];

    // Band only: publishable() strips raw_score; we then keep just what a band needs.
    $pub = mam_console_try('mem.mastery', fn() => mam_mastery_publishable(mam_mastery_score_cached($id)), null);
    $mastery = is_array($pub) ? [
        'band' => !empty($pub['band']) ? $pub['band'] : null,
        'withheld_reason' => $pub['withheld_reason'] ?? null,
        'coverage_pct' => isset($pub['coverage_pct']) ? (int) round((float) $pub['coverage_pct']) : null,
    ] : null;

    $invoices = mam_console_rows('mem.inv',
        "SELECT id, public_ref, term_label, currency, status, due_on, total_minor, paid_minor, total_usd_cents
           FROM fee_invoices WHERE student_id = ? AND status <> 'void'
          ORDER BY COALESCE(issued_on, created_at) DESC LIMIT 12", [$id]);
    $owedMinor = [];
    foreach ($invoices as $iv) {
        if (!in_array($iv['status'], ['issued', 'part_paid'], true)) continue;
        $cur = (string) $iv['currency'];
        $owedMinor[$cur] = ($owedMinor[$cur] ?? 0) + max(0, (int) $iv['total_minor'] - (int) $iv['paid_minor']);
    }

    $viewer = $viewer ?? (function_exists('mam_current_user') ? mam_current_user() : null);
    // A Basic-Auth break-glass operator has no session user and is treated as super.
    $mayConcerns = $viewer === null || mam_admin_can($viewer, 'safeguarding');
    $concerns = $mayConcerns ? mam_console_int('mem.sg',
        "SELECT COUNT(*) FROM safeguarding_concerns WHERE about_id = ? AND status NOT IN ('closed')", [$id]) : null;

    return [
        'courses' => $courses,
        'week' => $week, 'week_from' => $mon,
        'attendance' => $attendance, 'mastery' => $mastery,
        'invoices' => $invoices, 'owed_minor' => $owedMinor,
        'concerns' => $concerns,
        'scopes' => defined('MAM_PARENT_SCOPES') ? array_keys(MAM_PARENT_SCOPES) : ['billing', 'standard', 'full'],
    ];
}
/* ── end student management ── */

/* ─────────────────────────────────────────────────────────────────────────────
   6. Cohorts & enrolments
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Seats count DISTINCT students, never rows — the invariant the enrolment audit
 * pinned (CLAUDE.md #3). Capacity null means uncapped; zero would mean
 * permanently full, and the schema keeps that distinction deliberately.
 */
function mam_console_cohorts(): array {
    $rows = mam_console_rows('coh.rows',
        "SELECT c.id, c.title, c.term, c.status, c.capacity, c.mode, c.schedule_days, c.schedule_time,
                c.legacy_class_id, co.code course_code, co.name course_name, l.code level_code,
                p.code program_code, p.name program_name, u.name instructor, c.instructor_id,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                  WHERE ce.cohort_id = c.id AND ce.status IN ('active','pending')) fill,
                (SELECT COUNT(*) FROM class_waitlist w WHERE w.cohort_id = c.id AND w.status = 'waiting') waiting
           FROM cohorts c
           LEFT JOIN courses co ON co.id = c.course_id
           LEFT JOIN levels l ON l.id = c.level_id
           LEFT JOIN programs p ON p.id = c.program_id
           LEFT JOIN users u ON u.id = c.instructor_id
          ORDER BY (c.status = 'active') DESC, c.title LIMIT 120");
    foreach ($rows as &$r) {
        $cap = $r['capacity'] === null ? null : (int) $r['capacity'];
        $r['uncapped'] = $cap === null;
        $r['pct'] = $cap ? min(100, mam_console_pct((int) $r['fill'], $cap)) : 0;
        $r['is_full'] = $cap !== null && (int) $r['fill'] >= $cap;
        $r['no_instructor'] = ((int) $r['instructor_id']) <= 0;
        // Two classes of one course and level differ by programme and term, so
        // both are said on the card (classes audit §3.4): the programme unless it
        // is the standard one, and the term — a summer intake, or year-round.
        $r['programme_label'] = ($r['program_code'] ?? null) !== null && (string) $r['program_code'] !== MAM_LMS_DEFAULT_PROGRAMME
            ? (string) ($r['program_name'] ?: $r['program_code']) : '';
        $term = trim((string) ($r['term'] ?? ''));
        $r['term_label'] = preg_match('/^SUMMER-(\d{4})$/', $term, $tm) ? 'Summer ' . $tm[1] : ($term !== '' ? $term : 'Year-round');
    }
    unset($r);
    return [
        'rows' => $rows,
        // The old class model is retired (legacy-carry.php): what has not been carried
        // into a cohort yet, and the courses an admin can put a class's students in.
        'old_classes' => mam_console_try('coh.old', fn() => mam_legacy_pending(), []),
        'courses' => mam_console_rows('coh.courses', 'SELECT id, code, name FROM courses WHERE active = 1 ORDER BY sort_order, name'),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   7. Enrol & staffing
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_roster(array $q = []): array {
    $data = mam_console_cohorts();
    $sel = (int) ($q['cohort'] ?? 0);
    if ($sel <= 0 && $data['rows']) $sel = (int) $data['rows'][0]['id'];

    $cohort = null; $roster = []; $staff = []; $sessions = [];
    if ($sel > 0) {
        foreach ($data['rows'] as $r) if ((int) $r['id'] === $sel) { $cohort = $r; break; }
        $roster = mam_console_rows('ros.roster',
            "SELECT ce.id, ce.status, u.id student_id, u.name, u.email, u.avatar_url,
                    u.enrollment_ref, ce.instructor_id, l.code level_code, 'course' model
               FROM course_enrollments ce JOIN users u ON u.id = ce.student_id
               LEFT JOIN levels l ON l.id = ce.level_id
              WHERE ce.cohort_id = ?
              ORDER BY (ce.status IN ('active','pending')) DESC, u.name", [$sel]);
        $staff = mam_console_rows('ros.staff',
            "SELECT DISTINCT u.id, u.name, u.email FROM users u
              WHERE u.id = (SELECT instructor_id FROM cohorts WHERE id = ?)
                 OR u.id IN (SELECT instructor_id FROM cohort_staff WHERE cohort_id = ? AND (ends_on IS NULL OR ends_on >= ?))
                 OR u.id IN (SELECT instructor_id FROM course_enrollments WHERE cohort_id = ? AND instructor_id IS NOT NULL
                              AND status IN ('active','pending'))",
            [$sel, $sel, mam_session_today(), $sel]);
        foreach ($staff as &$s) {
            $s['gate'] = mam_console_try('ros.gate', fn() => mam_vetting_may_teach_minors((int) $s['id']), null);
        }
        unset($s);
        $sessions = mam_console_rows('ros.sessions',
            "SELECT id, title, scheduled_at, status, room, mode FROM class_sessions
              WHERE cohort_id = ? ORDER BY scheduled_at DESC LIMIT 20", [$sel]);
    }

    /* ── Classes & enrolment (api/modules/academics/lib/cohort-admin.php) ───────────────────────
       What the office needs beside the roster to act on it: each student's
       attendance and mastery BAND (never raw_score — mam_mastery_publishable()
       strips it, CLAUDE.md #12), the waitlist in order, the sessions still to
       come, the search behind "Enrol a student" with each hit's predicted
       outcome, the safeguarding gate's verdict on a proposed instructor BEFORE
       it is saved, and today's withdrawal outcome. */
    $extra = mam_console_roster_extra($q, $sel, $cohort, $roster, $data['rows']);
    $roster = $extra['roster'];
    unset($extra['roster']);

    return $extra + [
        'cohorts' => $data['rows'],
        'selected' => $sel,
        'cohort' => $cohort,
        'roster' => $roster,
        'staff' => $staff,
        'sessions' => $sessions,
        'vetting_mode' => mam_console_try('ros.mode', fn() => mam_vetting_mode(), 'warn'),
        'term' => mam_console_term(),
        'candidates' => mam_console_rows('ros.cand',
            "SELECT id, name, email FROM users WHERE role = 'student' AND status IN ('active','roster') ORDER BY name LIMIT 400"),
        'instructors' => mam_console_rows('ros.instr',
            "SELECT id, name, email FROM users WHERE role = 'instructor' AND status = 'active' ORDER BY name"),
    ];
}

/** Classes & enrolment: the parts of the Enrol & staffing screen beyond the
 *  roster itself. Its own function so the block above stays readable. */
function mam_console_roster_extra(array $q, int $sel, ?array $cohort, array $roster, array $cohorts): array {
    $out = ['waitlist' => [], 'upcoming' => [], 'find' => '', 'found' => [], 'instr_preview' => null,
            'transfer_to' => [], 'outcome' => null, 'outcome_line' => ''];

    if ($sel > 0 && $cohort) {
        // Attendance over this cohort's sessions. Excused and rescheduled marks
        // are not absences, so they leave the denominator rather than lower the
        // figure. One grouped query for the whole roster.
        $att = [];
        foreach (mam_console_rows('ros.att',
            "SELECT sa.student_id,
                    SUM(CASE WHEN sa.status IN ('present','late','left_early') THEN 1 ELSE 0 END) came,
                    COUNT(*) n
               FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id
              WHERE cs.cohort_id = ? AND sa.status NOT IN ('excused','rescheduled')
              GROUP BY sa.student_id", [$sel]) as $a) {
            $att[(int) $a['student_id']] = $a;
        }
        foreach ($roster as &$r) {
            $a = $att[(int) $r['student_id']] ?? null;
            $r['att_pct'] = ($a && (int) $a['n'] > 0) ? mam_console_pct((int) $a['came'], (int) $a['n']) : null;
            $r['att_n'] = $a ? (int) $a['n'] : 0;
            $m = mam_console_try('ros.mastery', fn() => mam_mastery_publishable(mam_mastery_score((int) $r['student_id'])), null);
            $r['band'] = is_array($m) && !empty($m['band']['label']) ? (string) $m['band']['label'] : null;
            $r['band_why'] = is_array($m) && empty($m['band'])
                ? (($m['withheld_reason'] ?? '') === 'below_coverage_floor' ? 'Too little evidence yet' : 'Not assessed')
                : '';
            $r['changes'] = ($r['model'] ?? '') === 'course' ? mam_cohort_status_changes((string) $r['status']) : [];
            $r['live'] = in_array((string) $r['status'], MAM_COHORT_LIVE, true);
        }
        unset($r);

        $out['waitlist'] = mam_console_rows('ros.wait',
            "SELECT w.position, w.created_at, u.id student_id, u.name, u.email
               FROM class_waitlist w JOIN users u ON u.id = w.student_id
              WHERE w.cohort_id = ? AND w.status = 'waiting' ORDER BY w.position", [$sel]);
        $out['upcoming'] = mam_console_rows('ros.upcoming',
            "SELECT id, title, scheduled_at, duration_min, status, room, mode FROM class_sessions
              WHERE cohort_id = ? AND scheduled_at >= ? AND status <> 'cancelled'
              ORDER BY scheduled_at LIMIT 8", [$sel, mam_session_now()]);

        $find = trim((string) ($q['find'] ?? ''));
        $out['find'] = mb_substr($find, 0, 80);
        if (mb_strlen($find) >= 2) {
            $hits = mam_console_try('ros.find', fn() => mam_cohort_find_students($find, 12), []);
            foreach ($hits as &$h) $h['preview'] = mam_cohort_enrol_preview($sel, (int) $h['id']);
            unset($h);
            $out['found'] = $hits;
        }

        $iid = (int) ($q['instr'] ?? 0);
        if ($iid > 0) {
            $who = mam_console_rows('ros.instr1', "SELECT id, name FROM users WHERE id = ?", [$iid]);
            if ($who) {
                $chk = mam_console_try('ros.instrchk', fn() => mam_cohort_instructor_check($sel, $iid), null);
                if (is_array($chk)) $out['instr_preview'] = $chk + ['id' => $iid, 'name' => (string) $who[0]['name']];
            }
        }

        foreach ($cohorts as $c) {
            if ((int) $c['id'] === $sel || ($c['status'] ?? '') !== 'active') continue;
            $out['transfer_to'][] = ['id' => (int) $c['id'], 'title' => (string) $c['title'],
                'full' => !empty($c['is_full']), 'same_course' => ($c['course_code'] ?? '') === ($cohort['course_code'] ?? '')];
        }
        // Same course first — the commonest move is another time slot of one class.
        usort($out['transfer_to'], fn($a, $b) => [(int) !$a['same_course'], $a['title']] <=> [(int) !$b['same_course'], $b['title']]);

        // Who teaches the class (teaching.php): lead, assistants and covers, ended rows too.
        $out['staff'] = mam_console_try('ros.staff', fn() => mam_cohort_staff($sel, true), []);
        $out['staff_today'] = mam_session_today();

        $out['outcome'] = mam_cohort_outcome_now();
        $out['outcome_line'] = mam_cohort_outcome_line($out['outcome']);
    }

    $out['roster'] = $roster;
    return $out;
}

/* ─────────────────────────────────────────────────────────────────────────────
   8. Timetable & rooms
   ───────────────────────────────────────────────────────────────────────── */

/**
 * A week of sessions, plus the clashes in it. A clash is two sessions in one
 * room, or with one teacher, whose intervals overlap — computed here rather
 * than trusted from a flag, because nothing in v1 writes such a flag.
 */
/* ── Scheduling (Teaching → Timetable & rooms) ─────────────────────────────
   2026-11-23: the timetable became the office's scheduling desk. The writes
   are api/modules/academics/lib/scheduling.php, posted through admin/index.php; this reads.
   Clashes are computed over the WHOLE week before any filter is applied — a
   filter that hid a clash's other half would make the clash invisible. */
function mam_console_timetable(array $q = []): array {
    $offset = max(-104, min(104, (int) ($q['w'] ?? 0)));
    // The week is a Lagos week: scheduled_at is Lagos wall-clock.
    $monday = strtotime('monday this week', strtotime(mam_session_today() . ' 12:00:00') + $offset * 7 * 86400);
    $from = date('Y-m-d', $monday);
    $to   = date('Y-m-d', $monday + 7 * 86400);
    $by   = in_array((string) ($q['by'] ?? ''), ['time', 'room', 'instructor'], true) ? (string) $q['by'] : 'time';
    $fCohort = (int) ($q['cohort'] ?? 0);
    $fInstr  = (int) ($q['instructor'] ?? 0);
    $fRoom   = (int) ($q['room'] ?? 0);

    $all = mam_console_rows('tt.rows',
        "SELECT cs.id, cs.cohort_id, cs.title, cs.scheduled_at, cs.duration_min, cs.status, cs.mode, cs.kind,
                cs.room, cs.room_id, cs.substitute_id, cs.cancellation_reason, r.name room_name, r.capacity room_cap,
                c.title cohort, c.instructor_id, u.name instructor, su.name substitute,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                  WHERE ce.cohort_id = cs.cohort_id AND ce.status = 'active') enrolled
           FROM class_sessions cs
           LEFT JOIN cohorts c ON c.id = cs.cohort_id
           LEFT JOIN rooms r ON r.id = cs.room_id
           LEFT JOIN users u ON u.id = c.instructor_id
           LEFT JOIN users su ON su.id = cs.substitute_id
          WHERE cs.scheduled_at >= ? AND cs.scheduled_at < ?
          ORDER BY cs.scheduled_at, cs.id", [$from . ' 00:00:00', $to . ' 00:00:00']);

    // Clash detection: the same physical room, or the same teacher (the
    // cohort's own or a substitute standing in), at overlapping times. A
    // cancelled session occupies nothing; an online one shares no walls.
    $clashes = [];
    $live = array_values(array_filter($all, fn($r) => ($r['status'] ?? '') !== 'cancelled'));
    $end = fn($r) => (mam_session_ts((string) $r['scheduled_at']) ?? false) + max(15, (int) ($r['duration_min'] ?: 60)) * 60;
    $teacher = fn($r) => (int) ($r['substitute_id'] ?: $r['instructor_id'] ?: 0);
    for ($i = 0; $i < count($live); $i++) {
        for ($j = $i + 1; $j < count($live); $j++) {
            $a = $live[$i]; $b = $live[$j];
            if ((mam_session_ts((string) $b['scheduled_at']) ?? false) >= $end($a)) break;  // sorted by start
            $overlap = (int) round((min($end($a), $end($b)) - (mam_session_ts((string) $b['scheduled_at']) ?? false)) / 60);
            $roomA = ($a['mode'] ?? '') === 'online' ? '' : trim((string) ($a['room_name'] ?: $a['room'] ?: ''));
            $roomB = ($b['mode'] ?? '') === 'online' ? '' : trim((string) ($b['room_name'] ?: $b['room'] ?: ''));
            if ($roomA !== '' && strcasecmp($roomA, $roomB) === 0) {
                $clashes[] = ['kind' => 'room', 'room' => $roomA, 'who' => $roomA, 'a' => $a, 'b' => $b, 'overlap_min' => $overlap];
            }
            if ($teacher($a) > 0 && $teacher($a) === $teacher($b)) {
                $clashes[] = ['kind' => 'instructor', 'room' => '', 'who' => (string) ($a['substitute'] ?: $a['instructor'] ?: 'A teacher'), 'a' => $a, 'b' => $b, 'overlap_min' => $overlap];
            }
        }
    }
    // Learners: two classes of DIFFERENT cohorts that share an active learner.
    $cohortIds = array_values(array_unique(array_map(fn($r) => (int) $r['cohort_id'], $live)));
    $members = [];
    if ($cohortIds) {
        $in = implode(',', array_fill(0, count($cohortIds), '?'));
        foreach (mam_console_rows('tt.members', "SELECT cohort_id, student_id FROM course_enrollments WHERE status = 'active' AND cohort_id IN ($in)", $cohortIds) as $m) {
            $members[(int) $m['cohort_id']][(int) $m['student_id']] = true;
        }
    }
    for ($i = 0; $i < count($live); $i++) {
        for ($j = $i + 1; $j < count($live); $j++) {
            $a = $live[$i]; $b = $live[$j];
            if ((mam_session_ts((string) $b['scheduled_at']) ?? false) >= $end($a)) break;
            if ((int) $a['cohort_id'] === (int) $b['cohort_id']) continue;
            $shared = count(array_intersect_key($members[(int) $a['cohort_id']] ?? [], $members[(int) $b['cohort_id']] ?? []));
            if ($shared) $clashes[] = ['kind' => 'learner', 'room' => '', 'who' => $shared . ' learner' . ($shared === 1 ? '' : 's'), 'a' => $a, 'b' => $b,
                'overlap_min' => (int) round((min($end($a), $end($b)) - (mam_session_ts((string) $b['scheduled_at']) ?? false)) / 60)];
        }
    }
    // Teacher load this week, beside the rooms' utilisation.
    $load = [];
    foreach ($live as $r) {
        $t = $teacher($r); if (!$t) continue;
        $load[$t] = $load[$t] ?? ['name' => (string) ($r['substitute'] ?: $r['instructor']), 'min' => 0, 'sessions' => 0];
        $load[$t]['min'] += max(15, (int) ($r['duration_min'] ?: 60)); $load[$t]['sessions']++;
    }
    uasort($load, fn($x, $y) => [$y['min'], $x['name']] <=> [$x['min'], $y['name']]);
    $clashIds = [];
    foreach ($clashes as $c) { $clashIds[(int) $c['a']['id']] = $c['kind']; $clashIds[(int) $c['b']['id']] = $c['kind']; }
    foreach ($all as &$r) { $r['clash'] = isset($clashIds[(int) $r['id']]); $r['clash_kind'] = $clashIds[(int) $r['id']] ?? ''; }
    unset($r);

    // The filters narrow what is SHOWN, after the clashes are known.
    $rows = array_values(array_filter($all, function ($r) use ($fCohort, $fInstr, $fRoom) {
        if ($fCohort && (int) $r['cohort_id'] !== $fCohort) return false;
        if ($fInstr && (int) ($r['instructor_id'] ?? 0) !== $fInstr && (int) ($r['substitute_id'] ?? 0) !== $fInstr) return false;
        if ($fRoom && (int) ($r['room_id'] ?? 0) !== $fRoom) return false;
        return true;
    }));

    $rooms = mam_console_rows('tt.rooms', "SELECT id, name, capacity, location, active FROM rooms ORDER BY name");
    foreach ($rooms as &$rm) {
        $used = 0;
        foreach ($live as $r) if ((int) ($r['room_id'] ?? 0) === (int) $rm['id']) $used += max(30, (int) ($r['duration_min'] ?: 60));
        // Against a nominal 8-hour teaching day, six days a week.
        $rm['used_min'] = $used;
        $rm['util'] = mam_console_pct($used, 8 * 60 * 6);
    }
    unset($rm);

    $cohorts = mam_console_rows('tt.cohorts',
        "SELECT c.id, c.title, c.instructor_id, c.starts_on, c.ends_on, c.schedule_days, c.schedule_time, c.session_duration, u.name instructor
           FROM cohorts c LEFT JOIN users u ON u.id = c.instructor_id
          WHERE c.status = 'active' ORDER BY c.title");
    $instructors = mam_console_rows('tt.instructors',
        "SELECT DISTINCT u.id, u.name FROM users u
          WHERE u.id IN (SELECT instructor_id FROM cohorts WHERE instructor_id IS NOT NULL)
             OR u.role = 'instructor' OR u.id IN (SELECT user_id FROM user_roles WHERE role = 'instructor')
          ORDER BY u.name");

    // The session the operator opened, with what is needed to move or cancel it.
    $sel = null;
    $sid = (int) ($q['s'] ?? 0);
    if ($sid > 0) {
        $sel = mam_console_row('tt.session',
            "SELECT cs.*, c.title cohort, c.instructor_id, u.name instructor, r.name room_name, su.name substitute
               FROM class_sessions cs
               LEFT JOIN cohorts c ON c.id = cs.cohort_id
               LEFT JOIN users u ON u.id = c.instructor_id
               LEFT JOIN rooms r ON r.id = cs.room_id
               LEFT JOIN users su ON su.id = cs.substitute_id
              WHERE cs.id = ?", [$sid]);
        if ($sel) {
            $sel['history'] = mam_console_rows('tt.history',
                "SELECT h.field_changed, h.old_value, h.new_value, h.reason, h.changed_at, u.name who
                   FROM session_history h LEFT JOIN users u ON u.id = h.changed_by
                  WHERE h.session_id = ? ORDER BY h.id DESC LIMIT 10", [$sid]);
            $aud = mam_console_try('tt.audience', fn() => mam_sched_audience($sid), ['students' => [], 'guardians' => [], 'staff' => []]);
            $sel['audience'] = ['students' => count($aud['students']), 'guardians' => count($aud['guardians']), 'staff' => count($aud['staff'])];
            $sel['credits'] = (int) mam_console_scalar('tt.credits', 'SELECT COUNT(*) FROM makeup_credits WHERE source_session_id = ?', [$sid]);
            $sel['clashes_now'] = $sel['status'] === 'scheduled'
                ? mam_console_try('tt.clashnow', fn() => mam_sched_conflicts((int) ($sel['instructor_id'] ?? 0), (string) $sel['scheduled_at'],
                    (int) ($sel['duration_min'] ?: 60), ($sel['mode'] ?? '') === 'online' ? '' : trim((string) ($sel['room'] ?: $sel['room_name'] ?: '')), $sid, (int) $sel['cohort_id']), [])
                : [];
            $sel['cohort_title'] = $sel['cohort'];
            $sel['links'] = mam_cal_event_links($sel);
            // Where it could go instead: the slot finder, for a move or a make-up.
            $sel['suggest'] = in_array($sel['status'], ['scheduled', 'cancelled'], true)
                ? mam_console_try('tt.makeup', fn() => mam_slot_suggest_makeup($sid, 3), []) : [];
        }
    }

    // A series being planned: a pure read, shown before anything is written.
    $plan = null; $planErr = null; $planIn = [];
    if (!empty($q['plan']) && (int) ($q['pc'] ?? 0) > 0) {
        $planIn = [
            'cohort_id' => (int) $q['pc'], 'days' => array_map('intval', (array) ($q['days'] ?? [])),
            'time' => (string) ($q['time'] ?? ''), 'duration' => (int) ($q['dur'] ?? 0) ?: null,
            'room_id' => (int) ($q['room_id'] ?? 0), 'mode' => (string) ($q['mode'] ?? 'onsite'),
            'from' => (string) ($q['from'] ?? ''), 'to' => (string) ($q['to'] ?? ''),
        ];
        $in = $planIn; if ($in['duration'] === null) unset($in['duration']);
        if ($in['time'] === '') unset($in['time']);
        try { $plan = mam_sched_plan_series((int) $q['pc'], $in); }
        catch (InvalidArgumentException $e) { $planErr = $e->getMessage(); }
        catch (\Throwable $e) { mam_console_fail('tt.plan', $e); }
    }

    // The slot finder, when asked: the best weekly slots for the class being planned.
    $suggest = null;
    if (!empty($q['suggest']) && (int) ($q['pc'] ?? 0) > 0) {
        $so = ['mode' => (string) ($q['mode'] ?? 'onsite'), 'limit' => 5];
        if ((int) ($q['dur'] ?? 0) > 0) $so['duration'] = (int) $q['dur'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($q['from'] ?? ''))) $so['from'] = (string) $q['from'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($q['to'] ?? ''))) $so['to'] = (string) $q['to'];
        $suggest = mam_console_try('tt.suggest', fn() => mam_slot_suggest_series((int) $q['pc'], $so), []);
    }
    // A room's or a class's calendar feed, when one is filtered and one has been issued.
    $feeds = [];
    foreach (['room' => $fRoom, 'cohort' => $fCohort] as $k => $id) {
        if ($id) { $row = mam_console_try('tt.feed', fn() => mam_cal_feed_row($k, $id)); $feeds[$k] = ['id' => $id, 'links' => $row ? mam_cal_subscribe_links(mam_cal_feed_url($row)) : null]; }
    }

    return ['from' => $from, 'to' => $to, 'offset' => $offset, 'by' => $by,
        'load' => array_values($load), 'suggest' => $suggest, 'feeds' => $feeds,
        'integrations' => mam_console_try('tt.integrations', fn() => mam_sched_integrations(), null),
        'filters' => ['cohort' => $fCohort, 'instructor' => $fInstr, 'room' => $fRoom],
        'rows' => $rows, 'total' => count($all), 'clashes' => $clashes, 'rooms' => $rooms,
        'cohorts' => $cohorts, 'instructors' => $instructors, 'session' => $sel,
        'plan' => $plan, 'plan_error' => $planErr, 'plan_in' => $planIn,
        'term' => mam_console_term()];
}
/* ── end scheduling ── */

/* ─────────────────────────────────────────────────────────────────────────────
   9. Curriculum
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_curriculum(array $q = []): array {
    $programs = mam_console_rows('cur.prog',
        "SELECT p.id, p.code, p.name, p.weeks, p.active, p.revision_week, p.exam_week,
                p.requires_core, p.certification, p.sort_order,
                (SELECT COUNT(*) FROM program_courses pc WHERE pc.program_id = p.id) courses
           FROM programs p ORDER BY p.sort_order, p.name");
    $prog = (int) ($q['program'] ?? 0);
    if ($prog <= 0 && $programs) $prog = (int) $programs[0]['id'];

    $courses = mam_console_rows('cur.courses',
        "SELECT c.id, c.code, c.name, c.kind, c.active, pc.level_code,
                (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.id) modules
           FROM program_courses pc JOIN courses c ON c.id = pc.course_id
          WHERE pc.program_id = ? ORDER BY pc.sort_order, c.code", [$prog]);

    $course = (int) ($q['course'] ?? 0);
    if ($course <= 0 && $courses) $course = (int) $courses[0]['id'];

    // Resources attach to a class or a cohort, never to a module, so a per-module
    // resource count is not a thing v1 can answer — don't invent a column for it.
    // A module is a LESSON since v97 (api/modules/learning/lib/lessons.php): its state, how many
    // questions it has and how many students have started it, in one query.
    $modules = $course > 0 ? mam_console_rows('cur.modules',
        "SELECT m.id, m.week, m.title, m.kind, m.status, m.version, l.code level_code,
                (SELECT COUNT(*) FROM module_checks mc WHERE mc.module_id = m.id) questions,
                (SELECT COUNT(*) FROM module_progress mp WHERE mp.module_id = m.id) started,
                (SELECT COUNT(*) FROM module_progress mp WHERE mp.module_id = m.id AND mp.status = 'completed') done
           FROM modules m LEFT JOIN levels l ON l.id = m.level_id
          WHERE m.course_id = ? ORDER BY l.sort_order, m.week, m.id", [$course]) : [];

    $weeks = (int) (mam_console_scalar('cur.weeks', "SELECT weeks FROM programs WHERE id = ?", [$prog], 0) ?: 0);
    $have = array_map(fn($m) => (int) $m['week'], $modules);
    $gaps = [];
    for ($w = 1; $w <= max(0, $weeks); $w++) if (!in_array($w, $have, true)) $gaps[] = $w;

    // Coverage: which of the mastery components does anything in this course
    // actually evidence? A competency carrying weight that nothing evidences is
    // a curriculum gap, and every student's band will read "not enough evidence".
    $components = mam_console_try('cur.components', fn() => MAM_MASTERY_COMPONENTS, []) ?: [];
    $criteria = mam_console_rows('cur.criteria',
        "SELECT DISTINCT rc.label FROM rubric_criteria rc
           JOIN rubrics r ON r.id = rc.rubric_id
           JOIN cohorts c ON c.id = r.cohort_id
          WHERE c.course_id = ?", [$course]);
    $evidenced = [];
    foreach ($criteria as $c) {
        $comp = mam_console_try('cur.map', fn() => mam_mastery_component_for_criterion((string) $c['label']), null);
        if ($comp) $evidenced[$comp] = true;
    }
    $coverage = [];
    foreach ($components as $key => $meta) {
        $coverage[] = ['key' => $key, 'label' => (string) ($meta['label'] ?? $key),
            'weight' => (float) ($meta['weight'] ?? 0), 'evidenced' => isset($evidenced[$key])];
    }

    // The lesson open in the editor: ?lesson=N, or ?lesson=new for a blank one
    // on the course in view, at the first week that has no lesson yet.
    $editing = null;
    $lq = (string) ($q['lesson'] ?? '');
    if ($lq === 'new') {
        $next = 1;
        while (in_array($next, $have, true)) $next++;
        $editing = ['id' => null, 'course_id' => $course, 'level_id' => null, 'week' => $next, 'kind' => 'module',
            'title' => '', 'summary' => '', 'body' => '', 'objectives' => [], 'duration_mins' => null, 'pass_mark' => 60,
            'status' => 'draft', 'version' => 1, 'checks' => [], 'materials' => [], 'started' => 0];
    } elseif ((int) $lq > 0) {
        $editing = mam_console_try('cur.lesson', fn() => mam_lesson_get((int) $lq, true, false), null);
        if ($editing) $editing['started'] = (int) mam_console_scalar('cur.lstarted', 'SELECT COUNT(*) FROM module_progress WHERE module_id = ?', [(int) $lq], 0);
    }

    // Lesson plans and logs waiting for the office (lesson-plans.php, v130).
    $lessonPlans = mam_console_try('cur.lesson_plans', static fn () => mam_lp_queue(), []);
    return ['programs' => $programs, 'program' => $prog, 'courses' => $courses,
        'course' => $course, 'modules' => $modules, 'gaps' => $gaps, 'weeks' => $weeks, 'lesson_plans' => $lessonPlans,
        'coverage' => $coverage, 'editing' => $editing,
        'all_courses' => mam_console_rows('cur.allcourses',
            "SELECT c.id, c.code, c.name, c.kind, c.active, c.description, c.sort_order,
                    (SELECT COUNT(*) FROM program_courses pc WHERE pc.course_id = c.id AND pc.program_id = ?) linked
               FROM courses c ORDER BY c.sort_order, c.name", [$prog]),
        'report' => mam_console_try('cur.report', fn() => mam_lesson_course_report(), []),
        'waiting' => (int) mam_console_scalar('cur.waiting', 'SELECT COUNT(*) FROM module_progress WHERE pending = 1', [], 0),
        'levels' => mam_console_rows('cur.levels', "SELECT id, code, name FROM levels ORDER BY sort_order"),
        /* Phase 2 (lessons-learn.php, lesson-exams.php): material teachers sent,
           how lessons are landing, and the deadline / AI settings. */
        'materials_pending' => mam_console_try('cur.matpending', fn() => mam_lesson_materials_pending(), []),
        'feedback' => mam_console_try('cur.feedback', fn() => mam_lesson_feedback_board(20), []),
        'schedule' => mam_console_try('cur.schedule', fn() => mam_lesson_schedule() + [
            'term_start_setting' => (string) mam_setting('lesson_term_start', ''),
            'ai_marking' => (int) mam_setting_num('lesson_ai_marking', 0) === 1,
            'helper' => (int) mam_setting_num('lesson_helper_enabled', 0) === 1,
            'ai_configured' => function_exists('mam_ai_enabled') && mam_ai_enabled(),
        ], null)];
}

/* ─────────────────────────────────────────────────────────────────────────────
   10. Assessment & boards
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_assessment(array $q = []): array {
    $rubrics = mam_console_rows('asm.rubrics',
        "SELECT r.id, r.title, r.active, r.created_at, c.title cohort,
                (SELECT COUNT(*) FROM rubric_criteria rc WHERE rc.rubric_id = r.id) criteria,
                (SELECT COUNT(*) FROM submission_reviews sr WHERE sr.rubric_id = r.id) marks
           FROM rubrics r LEFT JOIN cohorts c ON c.id = r.cohort_id
          ORDER BY r.active DESC, r.created_at DESC LIMIT 40");

    /* The status set is the schema's, not a guess: MAM_REPORT_STATUSES is the
       termly_reports CHECK, so a filter here can never offer a state the table
       refuses or miss one it holds. */
    $statuses = defined('MAM_REPORT_STATUSES') ? MAM_REPORT_STATUSES : ['draft', 'moderating', 'ratified', 'withdrawn'];
    $byStatus = array_fill_keys($statuses, 0);
    foreach (mam_console_rows('asm.reports', "SELECT status, COUNT(*) n FROM termly_reports GROUP BY status") as $r) {
        $byStatus[(string) $r['status']] = (int) $r['n'];
    }
    $status = in_array((string) ($q['status'] ?? ''), $statuses, true) ? (string) $q['status'] : '';

    // The queue: open first, so the appeal blocking a board is the one on top.
    $appeals = mam_console_rows('asm.appeals',
        "SELECT a.id, a.competency_code, a.reason, a.status, a.outcome_note, a.raised_role,
                a.opened_at, a.closed_at, u.name student, a.report_id, tr.term_label
           FROM mark_appeals a LEFT JOIN users u ON u.id = a.student_id
           LEFT JOIN termly_reports tr ON tr.id = a.report_id
          ORDER BY (a.status = 'open') DESC, a.opened_at DESC LIMIT 40");

    // A moderation records whether the second marker AGREED, not a second
    // percentage — so the figure to show is the disagreement rate, not a mean
    // absolute gap. Averaging two disagreeing markers is exactly what
    // reports.php refuses to do, and a "gap" column here would imply it does.
    $mod = mam_console_row('asm.mod',
        "SELECT COUNT(*) n, SUM(CASE WHEN agreed = 0 THEN 1 ELSE 0 END) disagreed
           FROM report_moderations");

    $list = mam_console_rows('asm.list',
        "SELECT r.id, r.term_label, r.status, r.band_low, r.band_high, r.coverage_evidenced,
                r.coverage_total, r.ratified_at, r.updated_at, r.created_at, u.name student, c.title cohort,
                (SELECT COUNT(*) FROM mark_appeals a WHERE a.report_id = r.id AND a.status = 'open') open_appeals
           FROM termly_reports r LEFT JOIN users u ON u.id = r.student_id
           LEFT JOIN cohorts c ON c.id = r.cohort_id"
        . ($status !== '' ? ' WHERE r.status = ?' : '')
        . " ORDER BY CASE r.status WHEN 'moderating' THEN 0 WHEN 'draft' THEN 1 WHEN 'ratified' THEN 2 ELSE 3 END,
                    COALESCE(r.updated_at, r.created_at) DESC, r.id DESC LIMIT 60",
        $status !== '' ? [$status] : []);

    /* One report, opened. Whether it may be ratified is asked of the LIB —
       mam_report_ratify_refusal() is the same check mam_report_ratify() throws
       from, so the disabled button and its reason cannot drift from the rule. */
    $detail = null;
    $id = (int) ($q['id'] ?? 0);
    if ($id > 0 && function_exists('mam_report_get')) {
        $detail = mam_console_try('asm.detail', function () use ($id) {
            $rep = mam_report_get($id);
            if (!$rep) return null;
            $me = mam_current_user();
            $actor = $me ? (int) $me['id'] : null;
            $mod = mam_report_moderation_state($id);
            $why = mam_report_ratify_refusal($id, $actor);
            return [
                'report'     => $rep,
                'moderation' => $mod,
                'refusal'    => $why,
                'refusal_text' => $why !== null ? mam_report_refusal_text($why, $mod) : null,
                'levels'     => MAM_REPORT_LEVELS,
            ];
        }, null);
    }

    return [
        'rubrics' => $rubrics,
        'statuses' => $statuses,
        'reports' => $byStatus,
        'status' => $status,
        'list' => $list,
        'detail' => $detail,
        'appeals' => $appeals,
        'open_appeals' => mam_console_int('asm.open', "SELECT COUNT(*) FROM mark_appeals WHERE status = 'open'"),
        'moderation' => ['n' => (int) ($mod['n'] ?? 0), 'disagreed' => (int) ($mod['disagreed'] ?? 0)],
        'min_share' => defined('MAM_REPORT_MODERATION_SHARE') ? MAM_REPORT_MODERATION_SHARE : null,
        'min_sample' => defined('MAM_REPORT_MODERATION_MIN') ? MAM_REPORT_MODERATION_MIN : null,
        // Who may second-mark: staff, the same set the handler accepts.
        'staff' => $id > 0 ? mam_console_rows('asm.staff',
            "SELECT DISTINCT u.id, u.name FROM users u LEFT JOIN user_roles ur ON ur.user_id = u.id
              WHERE (u.role IN ('admin','instructor') OR ur.role IN ('admin','instructor'))
                AND COALESCE(u.status, 'active') = 'active'
              ORDER BY u.name LIMIT 200") : [],
        'me' => (function () { $u = mam_current_user(); return $u ? (int) $u['id'] : null; })(),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   11. Bursaries & awards
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_bursaries(): array {
    $rows = mam_console_rows('bur.rows',
        "SELECT b.id, b.income_band, b.status, b.awarded_pct, b.household_size,
                b.dependants_in_academy, b.term_label, b.created_at, b.decided_at, b.outcome_note,
                s.name student, s.id student_id, g.name guardian
           FROM bursary_applications b
           LEFT JOIN users s ON s.id = b.student_id
           LEFT JOIN users g ON g.id = b.guardian_id
          ORDER BY (b.status IN ('submitted','assessing')) DESC, b.created_at DESC LIMIT 80");

    $awards = mam_console_rows('bur.awards',
        "SELECT kind, COUNT(*) n, COALESCE(SUM(amount_minor), 0) minor, currency
           FROM fee_aid_awards GROUP BY kind, currency");

    $bands = mam_console_try('bur.bands', fn() => mam_bursary_bands(), null);
    if (!is_array($bands)) $bands = [];

    return [
        'rows' => $rows,
        'awards' => $awards,
        'bands' => $bands,
        'pending' => mam_console_int('bur.pending', "SELECT COUNT(*) FROM bursary_applications WHERE status IN ('submitted','assessing')"),
        'scholars' => mam_console_int('bur.schol', "SELECT COUNT(*) FROM users WHERE student_type = 'scholarship'"),
        'sibling_pct' => mam_console_try('bur.sib', fn() => mam_setting_num('sibling_discount_pct', 0), 0.0),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   12. Intake funnel
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_funnel(): array {
    /* The APPLICATION funnel only. funnel_events also carries the Studio's
       engagement beacons (tool_open, demo_start…), and counting every sid made
       "Started" a count of Studio visitors. The form reports apply_start, one
       apply_step_view per screen (step = the screen's fixed number, see
       FUNNEL in apply-flow.js), apply_submit and apply_pay (admissions fix 9). */
    $steps = mam_console_rows('fun.steps',
        "SELECT step, COUNT(DISTINCT sid) reached FROM funnel_events
          WHERE event IN ('apply_start','apply_step_view') AND step IS NOT NULL GROUP BY step ORDER BY step");
    $starts = mam_console_int('fun.starts',
        "SELECT COUNT(DISTINCT sid) FROM funnel_events WHERE event IN ('apply_start','apply_step_view')");
    $submitted = mam_console_int('fun.sub', "SELECT COUNT(*) FROM applications");

    // Screens only some applicants see (Grand's other disciplines, the level, the
    // style) are not a drop when fewer reach them: they are measured against the
    // screens everybody sees.
    $conditional = [7, 8, 9];
    $prev = null; $rows = [];
    foreach ($steps as $s) {
        $n = (int) $s['reached'];
        $cond = in_array((int) $s['step'], $conditional, true);
        $rows[] = ['step' => (int) $s['step'], 'reached' => $n,
            'dropped' => $cond || $prev === null ? 0 : max(0, $prev - $n),
            'pct' => $starts > 0 ? mam_console_pct($n, $starts) : 0];
        if (!$cond) $prev = $n;
    }

    $byPathway = mam_console_rows('fun.path',
        "SELECT pathway, COUNT(DISTINCT sid) n FROM funnel_events
          WHERE event LIKE 'apply%' AND pathway IS NOT NULL AND pathway <> '' GROUP BY pathway ORDER BY n DESC");

    return ['starts' => $starts, 'submitted' => $submitted, 'steps' => $rows, 'by_pathway' => $byPathway,
        'conversion' => $starts > 0 ? mam_console_pct($submitted, $starts) : null];
}

/* ─────────────────────────────────────────────────────────────────────────────
   13. Attendance
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_attendance(array $q = []): array {
    $day = (string) ($q['d'] ?? mam_session_today());
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = mam_session_today();

    $sessions = mam_console_rows('att.sessions',
        "SELECT cs.id, cs.title, cs.scheduled_at, cs.duration_min, cs.status, cs.mode, cs.room,
                c.title cohort, u.name instructor,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce
                  WHERE ce.cohort_id = cs.cohort_id AND ce.status = 'active') enrolled,
                (SELECT COUNT(*) FROM session_attendance sa WHERE sa.session_id = cs.id) marks,
                (SELECT COUNT(*) FROM session_attendance sa WHERE sa.session_id = cs.id AND sa.status IN ('present','late')) present,
                (SELECT MIN(sa.created_at) FROM session_attendance sa WHERE sa.session_id = cs.id) marked_at
           FROM class_sessions cs
           LEFT JOIN cohorts c ON c.id = cs.cohort_id
           LEFT JOIN users u ON u.id = c.instructor_id
          WHERE cs.scheduled_at >= ? AND cs.scheduled_at < ?
          ORDER BY cs.scheduled_at", [$day . ' 00:00:00', $day . ' 23:59:59']);

    // Escalation: a first absence sends nothing (people get ill); the second
    // opens a conversation. The level is never shown to the learner.
    $absent = mam_console_rows('att.absent',
        "SELECT sa.student_id, u.name, COUNT(*) n,
                GROUP_CONCAT(cs.title) titles
           FROM session_attendance sa
           JOIN class_sessions cs ON cs.id = sa.session_id
           JOIN users u ON u.id = sa.student_id
          WHERE sa.status = 'absent' AND cs.scheduled_at >= ?
          GROUP BY sa.student_id, u.name HAVING COUNT(*) >= 2
          ORDER BY n DESC LIMIT 20", [gmdate('Y-m-d', time() - 90 * 86400)]);
    foreach ($absent as &$a) {
        $n = (int) $a['n'];
        $a['level'] = $n >= 6 ? 'L3 · review' : ($n >= 4 ? 'L2 · + staff' : 'L1 · parent');
    }
    unset($a);

    $enrolled = 0; $present = 0; $marked = 0;
    foreach ($sessions as $s) { $enrolled += (int) $s['enrolled']; $present += (int) $s['present']; if ((int) $s['marks'] > 0) $marked++; }

    $late = 0;
    foreach ($sessions as $s) {
        if ((int) $s['marks'] === 0 && (mam_session_ts((string) $s['scheduled_at']) ?? false) < time() - 3600) $late++;
    }

    // Online classes (live-record.php): the last 30 days' classes with an exception, filterable by one.
    $liveOnly = (string) ($q['live'] ?? '');
    if (!array_key_exists($liveOnly, MAM_LIVE_FLAG_WORDS)) $liveOnly = '';
    $live = mam_console_try('att.live', fn() => mam_live_exceptions($liveOnly, 30), ['rows' => [], 'counts' => [], 'days' => 30]);
    $live['only'] = $liveOnly;

    return ['day' => $day, 'sessions' => $sessions, 'absent' => $absent, 'live' => $live,
        'marked' => $marked, 'total' => count($sessions), 'present' => $present,
        'enrolled' => $enrolled, 'late' => $late,
        // The check-in boundaries for the next session today. mam_checkin_window()
        // is the ONE source for §9's 30-minute opening and 15-minute readiness
        // threshold — never restate either as a literal here or in the browser.
        'window' => (function () use ($sessions) {
            foreach ($sessions as $s) {
                if ((mam_session_ts((string) $s['scheduled_at']) ?? false) >= time() - 3600) {
                    return mam_console_try('att.window', fn() => mam_checkin_window(
                        (string) $s['scheduled_at'], (int) ($s['duration_min'] ?: 60)), null);
                }
            }
            return null;
        })(),
        // The platform log, per participant. The register is what the instructor
        // saw and the Meet log is what the platform recorded; where they
        // disagree the REGISTER wins and the difference is kept, because it is
        // evidence rather than an error to overwrite (§11).
        'reconciliation' => mam_console_rows('att.recon',
            "SELECT r.id, r.session_id, r.provider, r.display_name, r.join_at, r.leave_at,
                    r.minutes, r.source, cs.title
               FROM meeting_reconciliation r LEFT JOIN class_sessions cs ON cs.id = r.session_id
              ORDER BY r.id DESC LIMIT 12")];
}

/* ─────────────────────────────────────────────────────────────────────────────
   14. Guardians & consent
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Identity review — the queue the identity copy fills (identity-copy.php).
 * Each item carries its evidence and the decisions it admits; the counts say
 * how far the move to the identity model has got.
 */
function mam_console_identity(array $q = []): array {
    $status = in_array((string) ($q['status'] ?? ''), ['open', 'decided', 'dismissed'], true) ? (string) $q['status'] : 'open';
    $reason = isset(MAM_ID_REVIEW_REASONS[(string) ($q['reason'] ?? '')]) ? (string) $q['reason'] : null;
    $counts = [];
    foreach (mam_console_rows('id.counts', "SELECT reason, COUNT(*) n FROM identity_review WHERE status = 'open' GROUP BY reason") as $r) {
        $counts[(string) $r['reason']] = (int) $r['n'];
    }
    $last = mam_console_row('id.run', 'SELECT * FROM identity_runs ORDER BY id DESC LIMIT 1');
    return [
        'status' => $status, 'reason' => $reason,
        'items' => mam_console_try('id.list', fn() => mam_id_review_list($status, $reason, 100), []),
        'open_by_reason' => $counts,
        'open' => array_sum($counts),
        'decided' => mam_console_int('id.decided', "SELECT COUNT(*) FROM identity_review WHERE status IN ('decided','dismissed')"),
        'people' => mam_console_int('id.people', "SELECT COUNT(*) FROM people WHERE status = 'active'"),
        'accounts' => mam_console_int('id.accounts', "SELECT COUNT(*) FROM accounts WHERE status = 'active'"),
        'unsynced' => mam_console_int('id.unsynced', "SELECT COUNT(*) FROM users u WHERE u.status <> 'system' AND NOT EXISTS (SELECT 1 FROM accounts a WHERE a.user_id = u.id)"),
        'guardianships' => mam_console_int('id.gs', "SELECT COUNT(*) FROM guardianships WHERE status IN ('active','review')"),
        'mode' => mam_console_try('id.mode', fn() => mam_id_copy_mode(), 'report'),
        'last_run' => $last ? ['mode' => (string) $last['mode'], 'at' => (string) ($last['finished_at'] ?? ''),
            'counts' => json_decode((string) ($last['counts'] ?? ''), true) ?: []] : null,
        'reasons' => MAM_ID_REVIEW_REASONS,
    ];
}

function mam_console_guardians(): array {
    $links = mam_console_rows('gd.links',
        "SELECT pl.id, pl.relationship, pl.access_scope, pl.created_at,
                p.id parent_id, p.name parent, p.email parent_email,
                s.id student_id, s.name student
           FROM parent_links pl
           JOIN users p ON p.id = pl.parent_id
           JOIN users s ON s.id = pl.student_id
          ORDER BY s.name, p.name LIMIT 300");

    $consents = mam_console_row('gd.consents',
        "SELECT COUNT(*) total,
                SUM(CASE WHEN photo_consent = 1 THEN 1 ELSE 0 END) photo,
                SUM(CASE WHEN media_consent = 1 THEN 1 ELSE 0 END) media,
                SUM(CASE WHEN data_consent = 1 THEN 1 ELSE 0 END) data
           FROM student_consents");

    $students = mam_console_int('gd.students', "SELECT COUNT(*) FROM users WHERE role='student' AND status='active'");
    $noGuardian = mam_console_rows('gd.none',
        "SELECT u.id, u.name, u.email, u.created_at FROM users u
          WHERE u.role = 'student' AND u.status = 'active'
            AND NOT EXISTS (SELECT 1 FROM parent_links pl WHERE pl.student_id = u.id)
          ORDER BY u.name LIMIT 50");

    $scopes = [];
    foreach (mam_console_rows('gd.scopes',
        "SELECT COALESCE(access_scope,'standard') s, COUNT(*) n FROM parent_links GROUP BY 1") as $r) {
        $scopes[(string) $r['s']] = (int) $r['n'];
    }

    return ['links' => $links, 'consents' => $consents ?: [], 'students' => $students,
        'no_guardian' => $noGuardian, 'scopes' => $scopes,
        'never' => defined('MAM_PARENT_NEVER') ? MAM_PARENT_NEVER : []];
}

/* ─────────────────────────────────────────────────────────────────────────────
   15. Academic calendar
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_calendar(array $q = []): array {
    $terms = mam_console_try('cal.terms', fn() => mam_calendar_terms(24), []) ?: [];
    foreach ($terms as &$t) {
        $t = mam_console_try('cal.dec', fn() => mam_calendar_decorate($t), $t) ?: $t;
        $t['closures'] = mam_console_rows('cal.clos',
            "SELECT id, kind, label, from_on, to_on FROM term_closures WHERE term_id = ? ORDER BY from_on",
            [(int) $t['id']]);
        $t['refunds'] = mam_console_try('cal.ref', fn() => mam_calendar_refund_schedule((int) $t['id']), []) ?: [];
        $t['census'] = mam_console_try('cal.cen', fn() => mam_calendar_census((int) $t['id']), null);
    }
    unset($t);
    /* The term being edited: the one named in the URL (a handler returns with
       `t=` after saving it), else none — a blank form authors a new term. */
    $sel = (int) ($q['t'] ?? 0);
    $selected = null;
    foreach ($terms as $t) if ((int) $t['id'] === $sel) { $selected = $t; break; }
    return ['terms' => $terms, 'selected' => $selected, 'current' => mam_console_term(),
        'statuses' => defined('MAM_CALENDAR_TERM_STATUSES') ? MAM_CALENDAR_TERM_STATUSES : ['planned', 'active', 'closed'],
        'tz' => defined('MAM_CALENDAR_TZ') ? MAM_CALENDAR_TZ : 'Africa/Lagos',
        'today' => mam_console_try('cal.today', fn() => mam_calendar_today(), date('Y-m-d'))];
}

/* ─────────────────────────────────────────────────────────────────────────────
   16. Recitals & events
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_events(array $q = []): array {
    // Every list read goes through the recital lib, so the console cannot
    // disagree with the programme a family is sent. The old screen read an item
    // status ('submitted') no CHECK admits, so its queue and badge were always
    // empty, and its Accept button posted a decision the lib refuses.
    $recitals = mam_console_rows('ev.recitals',
        "SELECT r.id, r.slug, r.title, r.venue, r.starts_at, r.status, r.published_at,
                (SELECT COUNT(*) FROM recital_items i WHERE i.recital_id = r.id AND i.status = 'proposed') proposed,
                (SELECT COUNT(*) FROM recital_items i WHERE i.recital_id = r.id AND i.status IN ('accepted','performed')) programmed
           FROM recitals r ORDER BY CASE WHEN r.status IN ('completed','cancelled') THEN 1 ELSE 0 END, COALESCE(r.starts_at, r.created_at) DESC LIMIT 30");
    $sel = (int) ($q['r'] ?? $q['recital'] ?? 0);
    if ($sel <= 0 && $recitals) $sel = (int) $recitals[0]['id'];
    $out = ['recitals' => $recitals, 'selected' => $sel, 'recital' => null, 'items' => [], 'running' => [],
            'proposed' => [], 'off' => [], 'transitions' => [], 'total_min' => 0, 'ends_at' => null,
            'no_photo' => [], 'recordings' => [], 'students' => [], 'teachers' => [], 'guide_min' => MAM_RECITAL_GUIDE_MIN,
            'new' => !empty($q['new'])];
    $r = $sel > 0 ? mam_console_try('ev.recital', fn() => mam_recital($sel), null) : null;
    if (!$r) return $out;
    $out['recital'] = $r;
    $out['transitions'] = mam_recital_transitions()[(string) $r['status']] ?? [];
    $items = mam_console_try('ev.items', fn() => mam_recital_items($sel), []);
    $out['items'] = $items;
    $prog = mam_console_try('ev.programme', fn() => mam_recital_programme_full($sel), ['items' => [], 'total_min' => 0, 'ends_at' => null]);
    $out['running'] = $prog['items'];
    $out['total_min'] = (int) $prog['total_min'];
    $out['ends_at'] = $prog['ends_at'];
    foreach ($items as $it) {
        $st = (string) $it['status'];
        if ($st === 'proposed') $out['proposed'][] = $it;
        if (in_array($st, ['declined', 'withdrawn'], true)) $out['off'][] = $it;
    }
    // Who may be photographed, and who is named in full — the consent GATE, never
    // a column read (default-deny: no record is a no).
    $sids = array_values(array_unique(array_map(fn($i) => (int) $i['student_id'], $items)));
    $consent = [];
    foreach ($sids as $sid) {
        $consent[$sid] = ['photo' => mam_consent_allows($sid, 'photo'), 'media' => mam_consent_allows($sid, 'media')];
    }
    $out['consent'] = $consent;
    // One line per CHILD (a child playing twice is one person to brief on), with every slot they play.
    foreach ($prog['items'] as $row) {
        if (empty($row['student_id']) || !empty($consent[(int) $row['student_id']]['photo'])) continue;
        $k = (int) $row['student_id'];
        $out['no_photo'][$k] ??= ['student_name' => (string) $row['student_name'], 'slots' => []];
        $out['no_photo'][$k]['slots'][] = '#' . (int) $row['position'] . ($row['at'] ? ' at ' . $row['at'] : '');
    }
    $out['no_photo'] = array_values($out['no_photo']);
    // Readiness is the teacher's call (research brief): show who teaches each
    // performer beside their proposal, so the office can ask them.
    if ($sids) {
        $ph = implode(',', array_fill(0, count($sids), '?'));
        foreach (mam_console_rows('ev.teachers',
            "SELECT ce.student_id, MIN(u.name) teacher FROM course_enrollments ce
               JOIN cohorts c ON c.id = ce.cohort_id JOIN users u ON u.id = c.instructor_id
              WHERE ce.student_id IN ($ph) AND ce.status IN ('active','pending') GROUP BY ce.student_id", $sids) as $t) {
            $out['teachers'][(int) $t['student_id']] = (string) $t['teacher'];
        }
    }
    // The judgement layer (recital-hall.php): the date, the teacher's word, the pacing.
    $out['checks'] = mam_console_try('ev.checks', fn() => mam_recital_date_checks($r, (int) $prog['total_min']), []);
    $tids = array_values(array_unique(array_filter(array_map(fn($i) => (int) ($i['teacher_id'] ?? 0), $items))));
    $out['verdict_by'] = [];
    if ($tids) foreach (mam_console_rows('ev.vby', 'SELECT id, name FROM users WHERE id IN (' . implode(',', array_fill(0, count($tids), '?')) . ')', $tids) as $u) $out['verdict_by'][(int) $u['id']] = (string) $u['name'];
    $pieces = array_values(array_filter($prog['items'], fn($x) => empty($x['interval'])));
    $out['suggest'] = null;
    if (in_array((string) $r['status'], ['draft', 'open'], true) && count($pieces) >= 3) {
        $sg = mam_console_try('ev.suggest', fn() => mam_recital_suggest_order($pieces), null);
        $now = array_map(fn($x) => [(int) $x['id'], (string) $x['section']], $pieces);
        if ($sg && ($sg['order'] !== $now || ($sg['interval_after'] !== null && (int) ($r['interval_after'] ?? 0) !== $sg['interval_after']))) {
            $titles = []; foreach ($pieces as $x) $titles[(int) $x['id']] = (string) $x['title'] . ' — ' . mam_recital_public_name((int) $x['student_id'], (string) $x['student_name']);
            $sg['lines'] = array_map(fn($o) => $titles[$o[0]] ?? '', $sg['order']);
            $sg['changed'] = $sg['order'] !== $now;
            $out['suggest'] = $sg;
        }
    }
    if ((string) $r['status'] === 'completed') {
        foreach ($items as $it) {
            if ((string) $it['status'] !== 'performed') continue;
            $out['recordings'][(int) $it['id']] = mam_console_try('ev.rec', fn() => mam_recital_available_recordings((int) $it['student_id'], 10), []);
        }
    }
    // The day (recital-day.php): the crew, the door register, the hall, the run sheet.
    if (function_exists('mam_recital_crew')) {
        $out['crew'] = mam_console_try('ev.crew', fn() => mam_recital_crew($sel), []);
        $out['supervision'] = mam_console_try('ev.sup', fn() => mam_recital_supervision($sel), null);
        $out['seats'] = mam_console_try('ev.seats', fn() => mam_recital_seats($sel), null);
        $out['register'] = in_array((string) $r['status'], ['programmed', 'completed'], true) ? mam_console_try('ev.reg', fn() => mam_recital_register($sel), []) : [];
        $out['run_sheet'] = in_array((string) $r['status'], ['open', 'programmed'], true) ? mam_console_try('ev.run', fn() => mam_recital_run_sheet($sel), null) : null;
        $out['guardians'] = [];
        if ($sids) foreach (mam_console_rows('ev.guard', 'SELECT pl.student_id, u.id, u.name FROM parent_links pl JOIN users u ON u.id = pl.parent_id
                WHERE pl.student_id IN (' . implode(',', array_fill(0, count($sids), '?')) . ') ORDER BY u.name', $sids) as $g) {
            $out['guardians'][(int) $g['student_id']][] = ['id' => (int) $g['id'], 'name' => (string) $g['name']];
        }
        $out['staff'] = in_array((string) $r['status'], ['completed', 'cancelled'], true) ? [] : mam_console_rows('ev.staff',
            "SELECT DISTINCT u.id, u.name FROM users u JOIN user_roles ur ON ur.user_id = u.id AND ur.role IN ('instructor','admin')
              WHERE u.status = 'active' ORDER BY u.name LIMIT 400");
        $out['rights_words'] = MAM_RECITAL_RIGHTS;
        $out['roles'] = MAM_RECITAL_ROLES;
    }
    if (in_array((string) $r['status'], ['draft', 'open'], true)) {
        $out['students'] = mam_console_rows('ev.students',
            "SELECT DISTINCT u.id, u.name FROM users u JOIN user_roles ur ON ur.user_id = u.id AND ur.role = 'student'
              WHERE u.status = 'active' ORDER BY u.name LIMIT 600");
    }
    return $out;
}

/* ─────────────────────────────────────────────────────────────────────────────
   17. Files & ID cards
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_files(): array {
    $resources = mam_console_rows('fl.res',
        "SELECT r.id, r.title, r.type, r.url, r.created_at, c.title cohort
           FROM class_resources r
           LEFT JOIN cohorts c ON c.id = r.cohort_id
          ORDER BY r.created_at DESC LIMIT 60");

    $cards = mam_console_rows('fl.cards',
        "SELECT c.id, c.serial, c.status, c.role, c.session_code, c.issued_at, c.printed_at,
                c.expires_at, c.photo_url, u.name
           FROM id_cards c LEFT JOIN users u ON u.id = c.user_id
          ORDER BY c.issued_at DESC LIMIT 60");
    // Derived state, never the status column — between two cron runs a lapsed
    // card still reads 'active' (CLAUDE.md, card expiry).
    $now = gmdate('Y-m-d H:i:s');
    $ready = 0; $lapsed = 0;
    foreach ($cards as &$c) {
        $c['lapsed'] = !empty($c['expires_at']) && (string) $c['expires_at'] < $now;
        if ($c['lapsed']) $lapsed++;
        elseif ((string) $c['status'] === 'active' && empty($c['printed_at'])) $ready++;
    }
    unset($c);

    $avatars = mam_console_int('fl.avatars', "SELECT COUNT(*) FROM users WHERE avatar_url IS NOT NULL AND avatar_url <> ''");

    return ['resources' => $resources, 'cards' => $cards, 'ready' => $ready,
        'lapsed' => $lapsed, 'avatars' => $avatars,
        'retention' => mam_console_try('fl.ret', fn() => mam_dp_retention(), []) ?: []];
}

/* ─────────────────────────────────────────────────────────────────────────────
   18. Store & orders
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_store(): array {
    $orders = mam_console_rows('st.orders',
        "SELECT id, reference, customer_name, customer_email, total_usd, status,
                items_json, delivered_at, created_at
           FROM store_orders ORDER BY created_at DESC LIMIT 80");
    $items = mam_console_rows('st.items',
        "SELECT id, sku, name, price_usd, currency, stock, availability, goods_type, active
           FROM store_items ORDER BY name LIMIT 120");
    $oos = array_values(array_filter($items, fn($i) => (int) ($i['active'] ?? 0) === 1 && $i['stock'] !== null && (int) $i['stock'] <= 0));

    // Revenue from what the gateway actually took, in integer cents
    // (payments.amount_usd_cents, refunded excluded by status) — not from the
    // float store_orders.total_usd.
    $sum = mam_console_row('st.sum',
        "SELECT (SELECT COUNT(*) FROM store_orders WHERE status IN ('paid','delivered')) n,
                (SELECT COALESCE(SUM(amount_usd_cents),0) FROM payments WHERE purpose = 'store' AND " . MAM_CONSOLE_PAID . ") cents");

    return ['orders' => $orders, 'items' => $items, 'out_of_stock' => $oos,
        'pending' => mam_console_int('st.pend', "SELECT COUNT(*) FROM store_orders WHERE status = 'pending'"),
        'awaiting' => mam_console_int('st.await', "SELECT COUNT(*) FROM store_orders WHERE status = 'paid'"),
        'revenue_usd' => (int) ($sum['cents'] ?? 0) / 100, 'orders_n' => (int) ($sum['n'] ?? 0)];
}

/* ─────────────────────────────────────────────────────────────────────────────
   19. Charges & exceptions  ·  20. Instructor deductions
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_charges(): array {
    $rows = mam_console_rows('ch.rows',
        "SELECT c.id, c.subject_type, c.subject_id, c.reason, c.minutes, c.amount_usd_cents,
                c.currency, c.status, c.note, c.created_at, c.resolution_note,
                u.name subject_name, cs.title session_title
           FROM accountability_charges c
           LEFT JOIN users u ON u.id = c.subject_id
           LEFT JOIN class_sessions cs ON cs.id = c.session_id
          ORDER BY (c.status IN ('waiver_requested','disputed')) DESC, c.created_at DESC LIMIT 80");
    return [
        'rows' => $rows,
        'student_gate' => (int) mam_console_try('ch.g1', fn() => (int) mam_setting_num('late_charge_enabled', 0), 0),
        'instructor_gate' => (int) mam_console_try('ch.g2', fn() => (int) mam_setting_num('late_charge_instructor_enabled', 0), 0),
        'pending' => mam_console_int('ch.pend', "SELECT COUNT(*) FROM accountability_charges WHERE status IN ('waiver_requested','disputed')"),
        'owed_cents' => mam_console_int('ch.owed',
            "SELECT COALESCE(SUM(amount_usd_cents),0) FROM accountability_charges WHERE status IN ('outstanding','disputed')"),
        'exceptions' => mam_console_rows('ch.exc',
            "SELECT e.id, e.charge_id, e.reason_code, e.detail, e.status, e.decision_note, e.created_at
               FROM accountability_exceptions e ORDER BY e.created_at DESC LIMIT 20"),
    ];
}

function mam_console_deductions(): array {
    $rows = mam_console_rows('de.rows',
        "SELECT f.id, f.reason, f.status, f.amount_kobo, f.amount_usd_cents, f.currency,
                f.created_at, f.resolved_at, f.resolution_note,
                u.name instructor, u.email, cs.title session_title, cs.scheduled_at
           FROM instructor_fines f
           LEFT JOIN users u ON u.id = f.instructor_id
           LEFT JOIN class_sessions cs ON cs.id = f.session_id
          ORDER BY (f.status = 'pending') DESC, f.created_at DESC LIMIT 80");
    $by = [];
    foreach (mam_console_rows('de.by', "SELECT status, COUNT(*) n FROM instructor_fines GROUP BY status") as $r) {
        $by[(string) $r['status']] = (int) $r['n'];
    }
    return ['rows' => $rows, 'by_status' => $by,
        'gate' => (int) mam_console_try('de.gate', fn() => (int) mam_setting_num('late_charge_instructor_enabled', 0), 0),
        'flagged_cents' => mam_console_int('de.val',
            "SELECT COALESCE(SUM(amount_usd_cents),0) FROM instructor_fines WHERE status = 'pending'")];
}

/**
 * Instructor earnings — the statement each instructor reads on their portal's
 * Earnings tab (wallet.php: the wallet now tracks INSTRUCTOR EARNINGS). Recorded
 * here, paid off the platform. The balance is the ledger's own running total
 * (`balance_after_cents` of the latest row), never re-summed: the ledger is the
 * authority and a second sum is a second answer.
 */
function mam_console_earnings(): array {
    $people = mam_console_rows('ea.people',
        "SELECT u.id, u.name, u.email,
                (SELECT w.balance_after_cents FROM wallet_ledger w WHERE w.user_id = u.id ORDER BY w.id DESC LIMIT 1) balance,
                (SELECT MAX(w.created_at) FROM wallet_ledger w WHERE w.user_id = u.id) last_at
           FROM users u
          WHERE (u.role = 'instructor' OR EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role = 'instructor'))
            AND u.status = 'active'
          ORDER BY LOWER(u.name), u.id");
    $recent = mam_console_rows('ea.recent',
        "SELECT w.id, w.amount_cents, w.reason, w.note, w.balance_after_cents, w.created_at,
                u.name instructor, b.name recorded_by
           FROM wallet_ledger w
           JOIN users u ON u.id = w.user_id
           LEFT JOIN users b ON b.id = w.created_by
          WHERE w.reason IN ('earnings','earnings_adjust')
          ORDER BY w.id DESC LIMIT 40");
    $owed = 0;
    foreach ($people as $pp) $owed += max(0, (int) ($pp['balance'] ?? 0));
    return ['people' => $people, 'recent' => $recent, 'owed_cents' => $owed];
}

/* ─────────────────────────────────────────────────────────────────────────────
   21. Price books
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_pricebooks(): array {
    $keys = ['tuition_usd', 'registration_fee_usd', 'certification_fee_usd', 'booking_fee_usd',
        'summer_fee_usd', 'materials_fee_usd', 'certificate_reissue_usd'];
    $items = [];
    foreach ($keys as $k) {
        $v = mam_console_try('pb.' . $k, fn() => mam_setting_or_default($k, ''), '');
        if ($v === '' || $v === null) continue;
        $items[] = ['key' => $k, 'usd' => (float) $v];
    }
    $prog = mam_console_rows('pb.prog',
        "SELECT p.code, p.name, p.weeks, p.certification FROM programs p WHERE p.active = 1 ORDER BY p.sort_order");
    $rate = mam_console_try('pb.rate', fn() => mam_usd_to_ngn_rate(false), null);
    $charged = mam_console_int('pb.charged',
        "SELECT COUNT(*) FROM fee_invoices WHERE status IN ('issued','part_paid')");
    return ['items' => $items, 'programs' => $prog, 'rate' => $rate, 'live_invoices' => $charged,
        'currencies' => mam_console_try('pb.cur', fn() => mam_fx_currencies(), []) ?: []];
}

/* ─────────────────────────────────────────────────────────────────────────────
   22. People & access
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_access(): array {
    $rows = mam_console_rows('ac.rows',
        "SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.admin_tier, u.last_login, u.created_at,
                (SELECT COUNT(*) FROM sessions s WHERE s.user_id = u.id AND s.expires_at > ?) sessions
           FROM users u WHERE u.role IN ('admin','instructor') OR u.status = 'system'
          ORDER BY (u.role = 'admin') DESC, u.name LIMIT 200", [gmdate('Y-m-d H:i:s')]);
    foreach ($rows as &$r) {
        $r['extra_roles'] = array_column(mam_console_rows('ac.roles',
            "SELECT role FROM user_roles WHERE user_id = ?", [(int) $r['id']]), 'role');
        if ((string) $r['role'] === 'instructor') {
            $r['gate'] = mam_console_try('ac.gate', fn() => mam_vetting_may_teach_minors((int) $r['id']), null);
        }
    }
    unset($r);
    return ['rows' => $rows,
        'scopes' => ['billing' => 'Invoices and receipts. No marks, no attendance.',
            'standard' => 'Adds ratified reports, attendance, timetable.',
            'full' => 'Adds consents and the ability to act for the child.'],
        'never' => defined('MAM_PARENT_NEVER') ? MAM_PARENT_NEVER : [],
        'break_glass' => mam_console_row('ac.bg',
            "SELECT id, email, status, created_at FROM users WHERE email = 'break-glass@mam.invalid'")]
        + mam_console_access_viewer();
}

/* ── Student management: who is looking at People & access ──
   Admin tiers are the `rbac` capability; the console shows the tier control
   only to a viewer who holds it, and the handler (set_admin_tier) re-checks.
   `me` lets the screen say "this is you" rather than offering a lockout the
   handler would refuse (own_account / last_super_admin). Break-glass has no
   session user and is treated as super, as everywhere else. */
function mam_console_access_viewer(): array {
    $me = function_exists('mam_current_user') ? mam_current_user() : null;
    return [
        'me' => $me ? (int) $me['id'] : 0,
        'can_tier' => $me === null || mam_admin_can($me, 'rbac'),
        'can_users' => $me === null || mam_admin_can($me, 'users'),
    ];
}
/* ── end student management ── */

/* ─────────────────────────────────────────────────────────────────────────────
   23. Governance & audit
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_governance(): array {
    return [
        'recent' => mam_console_rows('gv.recent',
            "SELECT id, actor, action, entity, entity_id, meta, ip, created_at
               FROM audit_log ORDER BY id DESC LIMIT 40"),
        'total' => mam_console_int('gv.total', "SELECT COUNT(*) FROM audit_log"),
        'head' => mam_console_int('gv.head', "SELECT COALESCE(MAX(id),0) FROM audit_log"),
        'dp_open' => mam_console_try('gv.dp', fn() => mam_dp_requests(true, 20), []) ?: [],
        'vetting' => mam_console_try('gv.vet', fn() => mam_vetting_summary(), []) ?: [],
        'retention_mode' => mam_console_try('gv.ret', fn() => mam_dp_retention_mode(), 'report'),
        'tier' => mam_console_try('gv.tier', fn() => mam_dp_tier(6), []) ?: [],
        'break_glass' => mam_console_int('gv.bg',
            "SELECT COUNT(*) FROM audit_log WHERE actor LIKE '%break-glass%' OR actor = ?",
            [(string) mam_env('ADMIN_USER', '__none__')]),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   24. Reports
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_reports(): array {
    $terms = mam_console_try('rp.terms', fn() => mam_calendar_terms(8), []) ?: [];
    $enrolByTerm = [];
    foreach ($terms as $t) {
        $c = mam_console_try('rp.cen', fn() => mam_calendar_census((int) $t['id']), null);
        $enrolByTerm[] = ['label' => trim((string) ($t['label'] ?? $t['code'] ?? '')) . ' ' . (string) ($t['year_label'] ?? ''),
            'n' => $c ? (int) ($c['headcount'] ?? 0) : null];
    }

    $offers = mam_console_int('rp.offers', "SELECT COUNT(*) FROM applications WHERE status IN ('offered','offer_made','accepted','enrolled','paid')");
    $taken  = mam_console_int('rp.taken', "SELECT COUNT(*) FROM applications WHERE status IN ('accepted','enrolled','paid')");

    // "First look" is the first status transition off the submitted state. The
    // table records from_status/to_status, so that is what identifies it — there
    // is no event-name column to match on.
    $firstLook = mam_console_rows('rp.first',
        "SELECT a.created_at, MIN(e.created_at) looked
           FROM applications a JOIN application_events e ON e.application_id = a.id
          WHERE e.from_status IN ('pending','submitted') AND e.to_status <> e.from_status
          GROUP BY a.id, a.created_at LIMIT 400");
    $days = [];
    foreach ($firstLook as $r) {
        $a = strtotime((string) $r['created_at']); $b = strtotime((string) $r['looked']);
        if ($a && $b && $b >= $a) $days[] = ($b - $a) / 86400;
    }
    sort($days);
    $median = $days ? $days[(int) floor((count($days) - 1) / 2)] : null;

    $billed = mam_console_int('rp.billed', "SELECT COALESCE(SUM(total_usd_cents),0) FROM fee_invoices WHERE status <> 'void'");
    $collected = mam_console_fee_collected_cents(); // like with like: received against those same invoices

    $byCohort = mam_console_rows('rp.coh',
        "SELECT c.id, c.title,
                (SELECT COUNT(DISTINCT ce.student_id) FROM course_enrollments ce WHERE ce.cohort_id = c.id AND ce.status='active') students,
                (SELECT COUNT(*) FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id WHERE cs.cohort_id = c.id) marks,
                (SELECT COUNT(*) FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id
                  WHERE cs.cohort_id = c.id AND sa.status IN ('present','late')) present
           FROM cohorts c WHERE c.status = 'active' ORDER BY c.title LIMIT 30");
    foreach ($byCohort as &$c) $c['rate'] = (int) $c['marks'] > 0 ? mam_console_pct((int) $c['present'], (int) $c['marks']) : null;
    unset($c);

    // Aid actually credited to invoices, per kind, in USD cents at each
    // invoice's rate. It used to add award amounts in mixed currencies (and
    // percentage awards as nothing) and print the sum as dollars.
    $aid = mam_console_rows('rp.aid',
        "SELECT c.kind, COALESCE(SUM(" . mam_console_invoice_usd_sql('c.amount_minor') . "),0) usd_cents, COUNT(*) n
           FROM fee_invoice_credits c JOIN fee_invoices i ON i.id = c.invoice_id
          WHERE i.status <> 'void' GROUP BY c.kind");

    return [
        'kpis' => [
            ['label' => 'Offer → confirmed', 'value' => $offers > 0 ? mam_console_pct($taken, $offers) . '%' : '—',
                'note' => $taken . ' of ' . $offers . ' offers taken up'],
            ['label' => 'Median first look', 'value' => $median !== null ? round($median, 1) . 'd' : '—',
                'note' => 'The academy\'s promise is five days'],
            ['label' => 'Collected / billed', 'value' => $billed > 0 ? mam_console_pct($collected, $billed) . '%' : '—',
                'note' => mam_console_usd_short($collected) . ' of ' . mam_console_usd_short($billed)],
            ['label' => 'Active learners', 'value' => (string) mam_console_int('rp.act',
                "SELECT COUNT(DISTINCT student_id) FROM course_enrollments WHERE status = 'active'"),
                'note' => 'Course enrolments, active today'],
        ],
        'enrol_by_term' => $enrolByTerm,
        'funnel' => mam_console_funnel_stages(),
        'by_cohort' => $byCohort,
        'aid' => $aid,
        'billed' => $billed,
        'collected' => $collected,
        'instructor_notice' => defined('MAM_ANALYTICS_INSTRUCTOR_NOTICE') ? MAM_ANALYTICS_INSTRUCTOR_NOTICE : '',
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   25. Communications
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_comms(): array {
    $by = [];
    foreach (mam_console_rows('cm.by', "SELECT status, COUNT(*) n FROM mail_log GROUP BY status") as $r) {
        $by[(string) $r['status']] = (int) $r['n'];
    }
    $contexts = mam_console_rows('cm.ctx',
        "SELECT context, COUNT(*) n,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) failed
           FROM mail_log WHERE created_at >= ? GROUP BY context ORDER BY n DESC LIMIT 30",
        [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    return [
        'by_status' => $by,
        'contexts' => $contexts,
        'recent' => mam_console_rows('cm.recent',
            "SELECT id, to_email, subject, context, status, error, attempts, created_at, sent_at
               FROM mail_log ORDER BY id DESC LIMIT 30"),
        'announcements' => mam_console_rows('cm.ann',
            "SELECT a.id, a.title, a.body, a.created_at, c.title cohort
               FROM announcements a
               LEFT JOIN cohorts c ON c.id = a.cohort_id
              ORDER BY a.created_at DESC LIMIT 20"),
        'threads' => mam_console_int('cm.threads', "SELECT COUNT(*) FROM guardian_threads"),
        'sent_24h' => mam_console_int('cm.24', "SELECT COUNT(*) FROM mail_log WHERE status='sent' AND created_at >= ?",
            [gmdate('Y-m-d H:i:s', time() - 86400)]),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   26. Settings & vocabulary
   ───────────────────────────────────────────────────────────────────────── */

/**
 * My account — the signed-in admin's own row and their live sessions. A
 * break-glass operator (HTTP Basic Auth, no user row) gets `me = null`: there
 * is no account to edit, and the screen says so rather than drawing a form
 * whose save would be refused.
 */
function mam_console_account(): array {
    $me = mam_current_user();
    if (!$me) return ['me' => null, 'sessions' => []];
    return [
        'me'       => ['name' => (string) ($me['name'] ?? ''), 'email' => (string) ($me['email'] ?? ''),
                       'phone' => (string) ($me['phone'] ?? ''), 'role' => (string) ($me['role'] ?? ''),
                       'tier' => (string) ($me['admin_tier'] ?? ''),
                       'must_change' => (int) ($me['must_change_password'] ?? 0) === 1],
        'sessions' => mam_console_try('account.sessions', fn() => mam_sessions_list((int) $me['id']), []),
    ];
}

function mam_console_settings(array $q = []): array {
    $terms = mam_console_try('se.terms', fn() => mam_calendar_terms(8), []) ?: [];
    $autos = mam_console_try('se.autos', fn() => mam_automations_registry(), []) ?: [];
    $state = [];
    foreach (mam_console_rows('se.astate', "SELECT akey, enabled, last_run_at, run_count FROM automations") as $r) {
        $state[(string) $r['akey']] = $r;
    }
    return [
        'terms' => $terms,
        'automations' => $autos,
        'automation_state' => $state,
        'vetting_mode' => mam_console_try('se.vet', fn() => mam_vetting_mode(), 'warn'),
        'retention_mode' => mam_console_try('se.ret', fn() => mam_dp_retention_mode(), 'report'),
        'statuses' => mam_console_status_vocabulary(),
        'config' => mam_console_settings_fields(),
        // One section of the configuration at a time (?section=<slug>); empty = the Settings home.
        'section' => (static function () use ($q) {
            $want = (string) ($q['section'] ?? '');
            foreach (mam_settings_schema_generic() as $r) if (mam_settings_group_slug((string) $r[0]) === $want) return $want;
            return '';
        })(),
        // The admissions policy block (admission-policy.php): its own form, validated and audited per change.
        'adm_policy' => mam_console_try('se.admpolicy', fn() => mam_adm_policy_view(), null),
        // Video analysis (video-analysis.php): its own block; the secret is never sent, only whether it is set.
        'video_analysis' => mam_console_try('se.va', fn() => mam_va_settings_view(), null),
        'tenant' => [
            'base_currency' => 'USD',
            'reporting_currency' => (string) mam_console_try('se.cur', fn() => mam_setting_or_default('display_currency', 'NGN'), 'NGN'),
            'timezone' => defined('MAM_CALENDAR_TZ') ? MAM_CALENDAR_TZ : 'Africa/Lagos',
            'rate' => mam_console_try('se.rate', fn() => mam_usd_to_ngn_rate(false), null),
        ],
    ];
}

/**
 * Every setting in mam_settings_schema(), grouped, with its current value and the kind of field
 * that edits it — for the console's one settings form (action `save_settings`).
 *
 * ── THE FORM MUST CARRY EVERY KEY ────────────────────────────────────────────
 * The `save_settings` handler writes EVERY key in the schema, and a key absent from the POST
 * falls back to its shipped default. A form showing a subset would silently reset the rest —
 * prices included — so the console renders all of them, each filled with what is stored now.
 *
 * The kind is read from the schema itself, so a setting added there gets a field here:
 *   bool — a label that says "1=on, 0=off", or a 0/1 default on an *_enabled / *_auto key:
 *          a Yes/No choice that always posts a value (an unticked checkbox posts nothing,
 *          which the handler would read as "use the default" — a switch that cannot turn off);
 *   enum — a label naming its values ("off | warn | enforce", "(per_session or per_request)");
 *   number, or text (the handler keeps at most 300 characters, which the field says).
 */
function mam_console_settings_fields(): array {
    $groups = [];
    foreach (mam_settings_schema_generic() as $row) {
        [$group, $key, $label, $default, $suffix] = $row;
        $current = mam_console_try('se.cfg.' . $key, fn() => mam_setting($key, $default), $default);
        $kind = 'text';
        $options = [];
        if (preg_match('/1\s*=\s*on/i', (string) $label)
            || (in_array($default, [0, 1], true) && preg_match('/(_enabled|_auto|_is_minor|open_applications)$/', (string) $key))) {
            $kind = 'bool';
        } elseif (preg_match('/:\s*([a-z_]+(?:\s*\|\s*[a-z_]+)+)/', (string) $label, $m)) {
            $kind = 'enum';
            $options = array_map('trim', explode('|', $m[1]));
        } elseif (preg_match('/\(([a-z_]+)\s+or\s+([a-z_]+)\)/', (string) $label, $m)) {
            $kind = 'enum';
            $options = [$m[1], $m[2]];
        } elseif (mam_setting_is_quantity($default)) {
            $kind = 'number';
        }
        // The schema's label carries machine notes; the screen shows a title, a plain hint, and
        // the choices in words ("1=open, 0=invite-only" becomes Open / Invite only).
        $raw = (string) $label;
        $choices = ['1' => 'Yes', '0' => 'No'];
        if (preg_match('/\(\s*1\s*=\s*([^,)]+?)\s*(?:,\s*0\s*=\s*([^)]+?))?\s*\)/i', $raw, $cm)) {
            $on = trim($cm[1]);
            $choices = ['1' => ucfirst($on === 'on' ? 'yes' : $on), '0' => ucfirst(isset($cm[2]) && trim($cm[2]) !== 'off' ? trim($cm[2]) : 'no')];
            $raw = trim(str_replace($cm[0], '', $raw));
        }
        $hint = '';
        if ($kind === 'enum' && preg_match('/^(.*?):\s*[a-z_]+(?:\s*\|\s*[a-z_]+)+\.?\s*(.*)$/s', $raw, $em)) {
            $raw = $em[1];
            $hint = str_replace('`', '', $em[2]);
        } elseif ($kind === 'enum') {
            $raw = trim((string) preg_replace('/\([a-z_]+\s+or\s+[a-z_]+\)/', '', $raw));
        }
        $raw = trim((string) preg_replace(['/\s*\(YYYY-MM-DD\)/', '/\s+\./'], ['', '.'], $raw));
        // Title, then the rest as the hint: split at the first sentence end or dash ("e.g. x" is
        // not a sentence end: the next word must start with a capital).
        if ($hint === '' && preg_match('/^(.{8,}?)(?:\.\s+(?=[A-Z])| — )(.*)$/su', $raw, $sm)) {
            $raw = $sm[1];
            $hint = $sm[2];
        }
        // Shouted words read as alarm, not emphasis: STUDENTS is students.
        $raw = (string) preg_replace_callback('/\b[A-Z]{4,}\b/', fn($w) => strtolower($w[0]), $raw);
        $hint = ucfirst(trim($hint));
        $groups[$group][] = [
            'key' => (string) $key,
            'label' => (string) $label,
            'title' => rtrim($raw, '. '),
            'hint' => trim($hint),
            'choices' => $choices,
            // How wide the field is: by what it holds (Faithful's form rule; Baymard).
            'size' => $kind === 'number' ? 'num'
                : ($kind === 'text' && preg_match('/(_number|_tel|_id|_lat|_lng|_registration)$/', (string) $key) ? 'short'
                : ($kind === 'text' && preg_match('/one per line|paragraph|description/i', (string) $label) ? 'long' : 'text')),
            'default' => (string) $default,
            'suffix' => (string) $suffix,
            'value' => (string) ($current ?? $default),
            'kind' => $kind,
            'options' => $options,
        ];
    }
    return $groups;
}

/**
 * The status vocabulary: the stored value, what a family is shown, and what
 * happens next. The design's rule is that a status with no sentence cannot
 * exist, so this is a registry rather than a table — the sentences ship with
 * the code that produces the statuses.
 */
function mam_console_status_vocabulary(): array {
    // The STORED values are applications.status as mam_admissions_transitions()
    // knows them. An earlier list named design-only values (under_review,
    // offered, rejected) the state machine never accepts, so every decision
    // saved from the console silently did nothing.
    return [
        ['stored' => 'submitted', 'shown' => 'Received',
         'next' => 'We have your application. You will hear from us within ten working days.', 'action' => false],
        ['stored' => 'in_review', 'shown' => 'Under review',
         'next' => 'We are reading your application. You will hear within ten working days.', 'action' => false],
        ['stored' => 'waitlisted', 'shown' => 'Waitlist',
         'next' => 'You are in line for a seat. We will call the moment one frees.', 'action' => false],
        ['stored' => 'accepted', 'shown' => 'Offer made',
         'next' => 'Your place is offered. Pay the fee to hold it; your timetable follows.', 'action' => true],
        ['stored' => 'paid', 'shown' => 'Paid',
         'next' => 'Payment received. We are placing you in a class and will confirm your timetable.', 'action' => false],
        ['stored' => 'enrolled', 'shown' => 'Enrolled',
         'next' => 'You are enrolled. Your timetable appears in the portal before the session starts.', 'action' => false],
        ['stored' => 'cancelled', 'shown' => 'Not this intake',
         'next' => 'This application is closed. The reason we gave is on your status page.', 'action' => false],
        ['stored' => 'expired', 'shown' => 'Expired',
         'next' => 'This application lapsed without payment. You are welcome to apply again.', 'action' => false],
    ];
}

/** The phrase a person reads for a stored application status (unknown → the value, tidied). */
function mam_console_status_label(string $stored): string {
    foreach (mam_console_status_vocabulary() as $v) if ($v['stored'] === $stored) return $v['shown'];
    return ucfirst(str_replace('_', ' ', $stored));
}

/* ─────────────────────────────────────────────────────────────────────────────
   27. Staff & vetting
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_vetting(): array {
    $instructors = mam_console_rows('vt.instr',
        "SELECT id, name, email, status FROM users WHERE role = 'instructor' ORDER BY name LIMIT 200");
    foreach ($instructors as &$i) {
        $i['records'] = mam_console_try('vt.for', fn() => mam_vetting_for((int) $i['id']), []) ?: [];
        $i['gate'] = mam_console_try('vt.gate', fn() => mam_vetting_may_teach_minors((int) $i['id']), null);
    }
    unset($i);
    return [
        'instructors' => $instructors,
        'required' => defined('MAM_VETTING_REQUIRED') ? MAM_VETTING_REQUIRED : [],
        'alternatives' => defined('MAM_VETTING_ALTERNATIVES') ? MAM_VETTING_ALTERNATIVES : [],
        'mode' => mam_console_try('vt.mode', fn() => mam_vetting_mode(), 'warn'),
        'summary' => mam_console_try('vt.sum', fn() => mam_vetting_summary(), []) ?: [],
        'dso' => mam_console_try('vt.dso', fn() => mam_vetting_dso(), null),
        'types' => defined('MAM_VETTING_TYPES') ? MAM_VETTING_TYPES : [],
        'staff' => mam_console_rows('vt.staff', "SELECT id, name, email, role FROM users WHERE role IN ('admin','instructor') AND status = 'active' ORDER BY name LIMIT 300"),
        'attention' => mam_console_try('vt.att', fn() => mam_vetting_attention(50), []) ?: [],
        // The teacher's desk (instructor-desk.php, v128).
        'time_off' => mam_console_try('vt.timeoff', fn() => mam_desk_time_off_queue(), []) ?: [],
        'training' => mam_console_try('vt.training', fn() => mam_desk_training_office(), ['courses' => [], 'bookings' => []]) ?: ['courses' => [], 'bookings' => []],
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   28. Data protection
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_dataprotection(): array {
    $requests = mam_console_try('dp.req', fn() => mam_dp_requests(false, 60), []) ?: [];
    foreach ($requests as &$r) $r['clock'] = mam_console_try('dp.clock', fn() => mam_dp_request_clock($r), []) ?: [];
    unset($r);
    $breaches = mam_console_rows('dp.breach',
        "SELECT * FROM dp_breaches ORDER BY discovered_at DESC LIMIT 20");
    foreach ($breaches as &$b) $b['clock'] = mam_console_try('dp.bclock', fn() => mam_dp_breach_clock($b), []) ?: [];
    unset($b);
    return [
        'requests' => $requests,
        'open' => count(array_filter($requests, fn($r) => empty($r['closed_at']))),
        'breaches' => $breaches,
        'purposes' => mam_console_try('dp.purp', fn() => mam_dp_purposes(), []) ?: [],
        'retention' => mam_console_try('dp.ret', fn() => mam_dp_retention(), []) ?: [],
        'mode' => mam_console_try('dp.mode', fn() => mam_dp_retention_mode(), 'report'),
        /* The application log FILES. Always the dry-run form: a read provider
           that could delete would make opening a screen a destructive act. */
        'logs' => mam_console_try('dp.logs', fn() => mam_dp_prune_app_logs(true), []) ?: [],
        'log_keep_days' => mam_console_try('dp.logdays', fn() => mam_dp_log_retention_days(), 90),
        'processors' => mam_console_try('dp.proc', fn() => mam_dp_processor_registry(), []) ?: [],
        'tier' => mam_console_try('dp.tier', fn() => mam_dp_tier(6), []) ?: [],
        'deadlines' => defined('MAM_DP_DEADLINES') ? MAM_DP_DEADLINES : [],
        'notes' => mam_console_rows('dp.notes', "SELECT * FROM dp_register_notes ORDER BY kind, ref_key"),
        'assessments' => mam_console_rows('dp.dpia', "SELECT * FROM dp_assessments ORDER BY created_at DESC LIMIT 20"),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   29. Support
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_support(): array {
    $rows = mam_console_rows('sp.rows',
        "SELECT t.id, t.reference, t.subject, t.category, t.status, t.priority,
                t.created_at, t.updated_at, t.resolved_at,
                u.name student, u.email, a.name assignee,
                (SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id = t.id) replies
           FROM support_tickets t
           LEFT JOIN users u ON u.id = t.student_id
           LEFT JOIN users a ON a.id = t.assigned_to
          ORDER BY (t.status IN ('open','pending','in_progress')) DESC, t.created_at DESC LIMIT 80");
    // The first reply is the first message from somebody other than the person
    // who raised the ticket. author_id is what the table carries; there is no
    // role column on the message.
    $first = mam_console_rows('sp.first',
        "SELECT t.created_at, MIN(m.created_at) replied FROM support_tickets t
           JOIN ticket_messages m ON m.ticket_id = t.id
          WHERE m.author_id IS NULL OR m.author_id <> t.student_id
          GROUP BY t.id, t.created_at LIMIT 400");
    $mins = [];
    foreach ($first as $r) {
        $a = strtotime((string) $r['created_at']); $b = strtotime((string) $r['replied']);
        if ($a && $b && $b >= $a) $mins[] = ($b - $a) / 60;
    }
    sort($mins);
    return ['rows' => $rows,
        'open' => mam_console_int('sp.open', "SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','pending','in_progress')"),
        'closed_week' => mam_console_int('sp.week', "SELECT COUNT(*) FROM support_tickets WHERE resolved_at >= ?",
            [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]),
        'median_first_reply_min' => $mins ? (int) round($mins[(int) floor((count($mins) - 1) / 2)]) : null,
        'messages' => mam_console_rows('sp.msgs',
            "SELECT id, name, email, topic, status, created_at FROM messages ORDER BY created_at DESC LIMIT 20")];
}

/* ─────────────────────────────────────────────────────────────────────────────
   30. System health
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Safeguarding — the officer's queue (safeguarding.php, v99). Open first,
 * urgent first. One concern opens with its notes and what it was about.
 */
function mam_console_safeguarding(array $q = []): array {
    $filter = in_array($q['f'] ?? '', ['open', 'closed', 'all'], true) ? (string) $q['f'] : 'open';
    $id = (int) ($q['concern'] ?? 0);
    return [
        'filter' => $filter,
        'list' => mam_console_try('sg.list', fn() => mam_sg_list($filter), []) ?: [],
        'concern' => $id > 0 ? mam_console_try('sg.get', fn() => mam_sg_get($id, (int) (mam_current_user()['id'] ?? 0) ?: null), null) : null,
        'incidents' => mam_console_try('sg.inc', fn() => mam_incident_list(mam_current_user() ?: ['id' => 0, 'role' => 'admin'], null, 'open'), []) ?: [],
        'incident_kinds' => MAM_INCIDENT_KINDS,
        'escalate_hours' => mam_console_try('sg.esc', fn() => mam_sg_escalate_hours(), 4),
        'counts' => [
            'open' => mam_console_int('sg.open', "SELECT COUNT(*) FROM safeguarding_concerns WHERE status = 'open'"),
            'urgent' => mam_console_int('sg.urgent', "SELECT COUNT(*) FROM safeguarding_concerns WHERE status <> 'closed' AND urgency = 'urgent'"),
            'working' => mam_console_int('sg.work', "SELECT COUNT(*) FROM safeguarding_concerns WHERE status IN ('assessing','referred')"),
            'held' => mam_console_int('sg.held', "SELECT (SELECT COUNT(*) FROM space_posts WHERE status = 'held') + (SELECT COUNT(*) FROM space_comments WHERE status = 'held')"),
        ],
        'officer' => mam_console_try('sg.dso', fn() => mam_vetting_dso(), null),
        'categories' => MAM_SG_CATEGORIES,
    ];
}

/**
 * The community moderation desk (spaces.php, v109). The queue is read AS this
 * admin through the same function a teacher's "Waiting for you" uses, so the
 * console cannot show an item the library would not let an admin decide.
 */
function mam_console_community(): array {
    $me = mam_current_user() ?: (function_exists('mam_admin_actor') ? mam_admin_actor() : null);
    $queue = $me ? mam_console_try('cm.queue', fn() => mam_space_queue($me), ['held' => [], 'reports' => [], 'to_mark' => []])
                 : ['held' => [], 'reports' => [], 'to_mark' => []];
    $academy = mam_console_rows('cm.academy', "SELECT s.id, s.title, s.about, s.who_posts, s.status, s.seed_key, s.created_at,
            (SELECT COUNT(*) FROM space_posts p WHERE p.space_id = s.id AND p.status = 'visible') AS posts,
            (SELECT MAX(p.created_at) FROM space_posts p WHERE p.space_id = s.id) AS last_post
        FROM class_spaces s WHERE s.visibility = 'academy' ORDER BY s.status, s.title");
    $seeded = array_filter(array_column($academy, 'seed_key'));
    return [
        'held' => $queue['held'] ?? [], 'reports' => $queue['reports'] ?? [], 'academy' => $academy,
        'starters_missing' => count(array_diff(array_keys(MAM_SPACE_STARTERS), $seeded)),
        'counts' => [
            'held' => count($queue['held'] ?? []),
            'reports' => count($queue['reports'] ?? []),
            'spaces' => mam_console_int('cm.spaces', "SELECT COUNT(*) FROM class_spaces WHERE status = 'open'"),
            'posts_7d' => mam_console_int('cm.posts', "SELECT COUNT(*) FROM space_posts WHERE created_at >= ?", [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]),
        ],
    ];
}

function mam_console_system(): array {
    $registry = mam_console_try('sy.reg', fn() => mam_automations_registry(), []) ?: [];
    $state = [];
    foreach (mam_console_rows('sy.state', "SELECT akey, enabled, last_run_at, run_count FROM automations") as $r) {
        $state[(string) $r['akey']] = $r;
    }
    $on = 0;
    foreach ($registry as $k => $_) if ((int) ($state[$k]['enabled'] ?? 0) === 1) $on++;

    return [
        'registry' => $registry,
        'state' => $state,
        // The admissions copy (an operator tool; it lived under the Applications list until 2026-11-30).
        'adm_copy' => ['last_run' => mam_console_row('sy.adm.run', 'SELECT * FROM admission_runs ORDER BY id DESC LIMIT 1'),
                       'mode' => mam_console_try('sy.adm.mode', fn() => mam_adm_copy_mode(), 'report')],
        'on' => $on,
        'total' => count($registry),
        /* Whether a backup is still happening. This screen already carries the
           signing-key banner, and the two belong together: a restore needs the
           archive AND the key that signed what is in it. */
        'backup' => mam_console_try('sy.backup', fn() => mam_backup_status(), []) ?: [],
        /* Fee invoices whose stored USD figure was written ~1000× too small
           (recalc converted a formatted "162,000.00"). A dry run: nothing is
           changed until somebody presses Repair. */
        'fee_usd' => mam_console_try('sy.feeusd', fn() => mam_fee_usd_cents_repair(true)['rows'], []) ?: [],
        /* Online classes (live-classes.php). The private key and webhook secret
           are never sent back — only whether they are set. */
        'live' => [
            'ready' => (bool) mam_console_try('sy.lv', fn() => mam_live_jaas_ready(), false),
            'app_id' => (string) mam_console_try('sy.lva', fn() => mam_live_cfg()['app_id'], ''),
            'kid' => (string) mam_console_try('sy.lvk', fn() => mam_live_cfg()['kid'], ''),
            'has_secret' => (bool) mam_console_try('sy.lvs', fn() => mam_live_cfg()['webhook_secret'] !== '', false),
            'provider' => (string) mam_console_try('sy.lvp', fn() => mam_setting_or_default('meeting_default_provider', 'none'), 'none'),
            'webhook' => rtrim((string) mam_env('APP_URL', 'https://academy.mamcentre.org'), '/') . '/api/hooks/jaas',
        ],
        /* Where uploaded files live. Secrets are never sent back to the page —
           only whether each is set. */
        'storage' => [
            'configured' => mam_console_try('sy.st', fn() => mam_bucket_configured(), false),
            'cfg' => array_intersect_key(mam_console_try('sy.stc', fn() => mam_bucket_cfg(), []) ?: [], array_flip(['endpoint', 'region', 'bucket', 'folder'])),
            'has_keys' => (bool) mam_console_try('sy.stk', fn() => mam_bucket_cfg()['access_key'] !== '' && mam_bucket_cfg()['secret_key'] !== '', false),
            'cors' => mam_console_try('sy.cors', fn() => mam_bucket_cors_rule(), ''),
            'used' => mam_console_rows('sy.stu', "SELECT provider, kind, COUNT(*) AS n, SUM(bytes) AS bytes FROM media_objects WHERE status = 'uploaded' GROUP BY provider, kind"),
        ],
        // The video analysis worker: heard from lately, and the queue (video-analysis.php).
        'video_analysis' => mam_console_try('sy.va', fn() => mam_va_health(), null),
        'backups' => mam_console_try('sy.backups', fn() => mam_backup_list(6), []) ?: [],
        'events' => mam_console_rows('sy.events',
            "SELECT id, provider, event_type, status, signature_valid, error, received_at
               FROM webhook_events ORDER BY id DESC LIMIT 30"),
        'failed_mail' => mam_console_rows('sy.mail',
            "SELECT id, to_email, subject, context, error, attempts, created_at
               FROM mail_log WHERE status = 'failed' ORDER BY id DESC LIMIT 20"),
        'jobs' => mam_console_rows('sy.jobs',
            "SELECT id, kind, status, attempts, last_error, run_after, created_at
               FROM jobs ORDER BY id DESC LIMIT 20"),
        'schema' => ['version' => mam_console_int('sy.schema', "SELECT COALESCE(MAX(version),0) FROM schema_version"),
            'target' => defined('MAM_SCHEMA_TARGET') ? MAM_SCHEMA_TARGET : null],
        'api' => ['version' => defined('MAM_API_VERSION') ? MAM_API_VERSION : null],
        'driver' => mam_console_try('sy.driver', fn() => mam_db()->getAttribute(PDO::ATTR_DRIVER_NAME), 'unknown'),
        'health' => mam_console_health(),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   31. Auditions
   ───────────────────────────────────────────────────────────────────────── */

function mam_console_auditions(): array {
    $results = mam_console_rows('au.results',
        "SELECT r.id, r.dimensions, r.recommended_pathway, r.notes, r.audited_at,
                u.name student, u.id student_id, a.name auditor
           FROM auditer_results r
           LEFT JOIN users u ON u.id = r.student_id
           LEFT JOIN users a ON a.id = r.audited_by
          ORDER BY r.audited_at DESC LIMIT 40");
    $booked = mam_console_rows('au.booked',
        "SELECT a.id, a.reference, a.discipline, a.level, a.status, a.created_at,
                c.first_name, c.last_name, c.email
           FROM applications a LEFT JOIN customers c ON c.id = a.customer_id
          -- Booked = the registration (booking) fee is paid and the application is
          -- still open. It filtered on the Auditer opt-in (every application: /apply sends
          -- it for everybody) and statuses the state machine never writes, so the
          -- list was always empty.
          WHERE a.booking_fee_paid_at IS NOT NULL AND a.status IN ('submitted','in_review','waitlisted','accepted','paid')
          ORDER BY a.created_at LIMIT 40");
    return ['results' => $results, 'booked' => $booked,
        'placement_on' => (bool) mam_console_try('au.auto', fn() => mam_automation_on('auditer_placement'), false)];
}
