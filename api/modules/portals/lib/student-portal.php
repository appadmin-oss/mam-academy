<?php
/**
 * The student portal v2 — one read provider per screen.
 *
 * Built from the design's student mobile frame
 * (`docs/design/2026-08-portal-redesign/portals-mobile.dc.html`,
 * `data-phone="studentv2"`) and `HANDOFF-student-guardian.md` §2, whose IA is
 * the bottom bar **Home · Train · Learn · Attend · More**.
 *
 * ── WHY A PROVIDER LAYER AND NOT MORE ROUTES ──────────────────────────────
 * Same reason as `instructor-portal.php`, which this mirrors deliberately:
 * everything these screens need already exists somewhere — `checkin.php` has
 * the class clock, `mastery.php` the band, `preclass.php` the teach-back,
 * `practice.php` the streak, `makeup.php` the credits, `lms.php` the courses
 * and announcements. What did not exist is a single answer to "what should I
 * do now", and assembling that in the browser is six round trips on a phone
 * on Nigerian mobile data. One provider per screen, one request per screen.
 *
 * ⚠️ The handoff specifies an API surface that does NOT exist here
 * (`/api/practice/target`, `/api/practice/take`, `/api/practice/take/{id}/marker`).
 * The repo's equivalents — `POST /api/student/practice-log`, `/api/student/take`,
 * `/api/student/submit` — are already built, rate-limited, CSRF-gated and
 * tested, so the screens wire to those. Inventing a parallel surface to match
 * a document would have given the academy two ways to record one take.
 *
 * ── THE REFUSALS THIS FILE KEEPS ──────────────────────────────────────────
 * The handoff marks several refusals **⛔ by design**. Four of them are
 * enforced here rather than in the markup, because a refusal a template can
 * forget is not a refusal:
 *
 *  1. **No cohort effort board, ever.** §2.3. The leaderboard was removed from
 *     this codebase in 2026-09 and `test_engagement2.php` guards its absence;
 *     this file adds no way back in. The personal streak stays — it is a
 *     commitment device, not a ranking — and `streak_private` carries the
 *     sentence saying nobody else sees it, so the screen cannot omit it.
 *  2. **No automatic scoring of a child's playing.** §2.1. Takes are recorded
 *     and hosted for a human to mark. There is no score field on a take here.
 *  3. **Intervention flags are staff-side only.** §2.3. `mam_sportal_*` returns
 *     no risk score, no at-risk label and no flag — a student sees the booking
 *     with a named human, never the reason it was made.
 *  4. **The mastery band is the published shape, never the raw score.** §2.2
 *     and gotcha #12. Everything student-facing goes through
 *     `mam_mastery_publishable()`, which strips `raw_score` and strips
 *     `bounds` while the score is withheld. This file never reads
 *     `$m['raw_score']`, and a test asserts it never starts.
 */
declare(strict_types=1);

/** The five destinations in the bottom bar, in order. */
const MAM_SPORTAL_TABS = ['home', 'train', 'learn', 'attend', 'more'];

/** Every screen the portal can route to, bar included. */
const MAM_SPORTAL_SCREENS = ['home', 'train', 'learn', 'attend', 'more', 'money', 'repertoire', 'card',
    // Rebuilt from the retired classic dashboard (2026-11-30). Each sits inside
    // one of the five destinations — see MAM_SPORTAL_HOME_OF and
    // BUILD-NOTES-student-classic-retirement.md.
    'work', 'courses', 'syllabus', 'notices', 'reschedule',
    'recitals', 'orders', 'support', 'account', 'applications'];

/**
 * Which of the five destinations each screen lives in. The bar lights that
 * destination; More's screens light nothing (a bar that claims you are on Home
 * while you read an order is worse than one that claims nothing).
 */
const MAM_SPORTAL_HOME_OF = [
    'work' => 'learn', 'courses' => 'learn', 'syllabus' => 'learn', 'notices' => 'home',
    'reschedule' => 'attend',
    'recitals' => 'more', 'orders' => 'more', 'support' => 'more', 'account' => 'more',
    'applications' => 'more', 'money' => 'more', 'repertoire' => 'more', 'card' => 'more',
];

/* ─────────────────────────────────────────────────────────────────────────────
   Shared helpers
   ───────────────────────────────────────────────────────────────────────── */

/** Minutes until a timestamp. Negative = already started, which is a fact the
 *  client formats ("started 3 minutes ago"), not an error. */
function mam_sportal_starts_in(?string $at): ?int {
    if (!$at) return null;
    $ts = mam_session_ts($at); // a session time: Lagos wall-clock (was read as UTC — an hour out)
    return $ts === null ? null : (int) round(($ts - time()) / 60);
}

/**
 * The student's active enrolments, as the screens need them.
 *
 * One model: `course_enrollments`. The old class enrolments were carried into
 * it (mam_legacy_carry()), so there is no second table to ask. The cohort id is
 * what every other provider here keys off.
 */
function mam_sportal_enrolments(int $studentId): array {
    $out = [];
    foreach (mam_db_all(
        "SELECT ce.id, ce.cohort_id, ce.status, c.code AS course_code, c.name AS course_name,
                l.name AS level_name, co.title AS cohort_title
           FROM course_enrollments ce
           JOIN courses c   ON c.id  = ce.course_id
      LEFT JOIN levels  l   ON l.id  = ce.level_id
      LEFT JOIN cohorts co  ON co.id = ce.cohort_id
          WHERE ce.student_id = ? AND ce.status IN ('active','completed')
          ORDER BY ce.id DESC", [$studentId]) as $r) {
        $out[] = [
            'id'        => (int) $r['id'],
            'cohort_id' => $r['cohort_id'] === null ? null : (int) $r['cohort_id'],
            'status'    => (string) $r['status'],
            'course'    => (string) $r['course_name'],
            'code'      => (string) $r['course_code'],
            'level'     => $r['level_name'] ?: null,
            'cohort'    => $r['cohort_title'] ?: null,
            'model'     => 'course',
        ];
    }
    return $out;
}

/**
 * What the student owes, in USD cents, and whether anything is overdue.
 *
 * ⚠️ Reads the punctuality ledger through `MAM_ACCT_OWED` rather than
 * `status = 'outstanding'` — `disputed` is non-terminal and still owed
 * (schema v81 note), and a portal that showed a disputed charge as settled
 * would tell a student they owe nothing right up to the day it is enforced.
 */
function mam_sportal_owed(int $studentId): array {
    /* ⚠️ TWO ledgers, and they must not be mixed into one figure. This used to
       return the punctuality total as `cents` while taking `due_on` from
       `fee_invoices` — so the money screen printed a $0.00 headline with an
       invoice's due date under it, directly above a row chipped "Overdue" for
       $485. The biggest number on the screen was answering a different
       question from the date beside it.
       `cents` is now everything genuinely outstanding; the two halves travel
       separately so the screen can name each. */
    $charges = 0;
    try { $charges = mam_accountability_outstanding_cents('student', $studentId); } catch (Throwable $e) { /* no ledger yet */ }

    $fees = 0; $due = null;
    try {
        $row = mam_db_row(
            "SELECT MIN(i.due_on) AS d,
                    COALESCE(SUM(" . mam_fee_invoice_usd_sql('CASE WHEN i.total_minor > i.paid_minor THEN i.total_minor - i.paid_minor ELSE 0 END') . "), 0) AS owed
               FROM fee_invoices i
              WHERE i.student_id = ? AND i.status IN ('issued','part_paid')",
            [$studentId]
        );
        $due  = $row && $row['d'] ? (string) $row['d'] : null;
        /* Each invoice's balance in USD cents at ITS OWN frozen rate — never a
           raw naira sum. This used to count USD invoices only, so a family
           owing ₦162,000 saw "Outstanding $0.00". (The scalar MAX(a, b) it
           used is also SQLite-only.) */
        $fees = (int) ($row['owed'] ?? 0);
    } catch (Throwable $e) { /* fees layer not in use on this install */ }

    return [
        'cents'         => $charges + $fees,
        'charges_cents' => $charges,
        'fees_cents'    => $fees,
        'due_on'   => $due,
        /* ⛔ by design (handoff §3.4): nothing is withheld from a child over
           money, and the screen says so where the figure appears rather than
           leaving the student to wonder. */
        'notice'   => 'Nothing is withheld from a student over money. If this is hard right now, talk to us.',
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Home — one forward-looking action, and what needs the student today
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The Home payload.
 *
 * The design's Home is "Good morning, Ada" plus *one* next step. `next_step`
 * is therefore a single object, not a list — a screen that offers four equal
 * next steps has not chosen one.
 */
/**
 * What the student is working on, in their own words: the pieces they are
 * LEARNING (their repertoire) and their active goals with progress. Shown on
 * Home and offered as suggestions in the practice log, so what they chose and
 * built is in front of them rather than three taps away (the IKEA effect:
 * people value, and come back to, what they made). Their own, so nothing
 * here is compared with anybody's. Never throws.
 */
function mam_sportal_working_on(int $studentId): array {
    $pieces = [];
    try {
        foreach (mam_repertoire_list($studentId) as $r) {
            if (($r['status'] ?? '') !== 'learning') continue;
            $pieces[] = ['title' => (string) $r['title'], 'composer' => (string) ($r['composer'] ?? '')];
            if (count($pieces) >= 6) break;
        }
    } catch (Throwable $e) {}
    $goals = [];
    try {
        foreach (mam_goals_for($studentId) as $g) {
            if ($g['status'] !== 'active') continue;
            $p = $g['progress'] ?? [];
            $goals[] = ['title' => $g['title'], 'set_by' => $g['set_by'], 'due_on' => $g['due_on'],
                        'now' => $p['now'] ?? null, 'target' => $p['target'] ?? null, 'pct' => isset($p['pct']) ? (int) round((float) $p['pct']) : null];
            if (count($goals) >= 4) break;
        }
    } catch (Throwable $e) {}
    return ['pieces' => $pieces, 'goals' => $goals];
}

/** Below this age a child is still learning to read (research: ages 5–8 think in symbols). */
const MAM_SPORTAL_YOUNG_AGE = 9;

/**
 * Is this student a young child? From the birth date on the identity record
 * (people.dob), else the applicant's (customers.dob). Unknown is NOT young:
 * the defaults are a help, and an older student who meets them unasked would
 * read the portal as talking down to them — they can switch them on themselves.
 */
function mam_sportal_is_young(int $studentId): bool {
    $dob = null;
    try {
        $r = mam_db_row("SELECT p.dob FROM accounts a JOIN people p ON p.id = a.person_id WHERE a.user_id = ? AND p.dob IS NOT NULL", [$studentId]);
        $dob = $r['dob'] ?? null;
    } catch (Throwable $e) {}
    if (!$dob) {
        try {
            $r = mam_db_row("SELECT c.dob FROM users u JOIN customers c ON c.id = u.customer_id WHERE u.id = ?", [$studentId]);
            $dob = $r['dob'] ?? null;
        } catch (Throwable $e) {}
    }
    $age = $dob ? mam_age_from_dob((string) $dob) : null;
    return $age !== null && $age < MAM_SPORTAL_YOUNG_AGE;
}

function mam_sportal_home(int $studentId): array {
    $u = mam_db_row('SELECT name, avatar_url FROM users WHERE id = ?', [$studentId]) ?: [];

    $next = null;
    try { $next = mam_checkin_next_class($studentId); } catch (Throwable $e) { $next = null; }
    /* The check-in boundaries come from `mam_checkin_window()` and nowhere
       else — `mam_checkin_next_class()` already carries it. The old portal
       hardcoded READY = 15 in the browser, so an academy that changed the
       setting got a page that disagreed with the gate it was describing
       (schema v81 note). Don't recompute it here either: two callers of one
       predicate is still one source, two computations of it are two. */
    if ($next) $next['starts_in_min'] = mam_sportal_starts_in($next['scheduled_at'] ?? null);

    $practice = ['streak' => 0, 'weekMin' => 0, 'weekDays' => []];
    try { $practice = mam_practice_stats($studentId)['practiceStats'] ?? $practice; } catch (Throwable $e) {}

    $announce = [];
    try { $announce = array_slice(mam_student_announcements($studentId, 3), 0, 3); } catch (Throwable $e) {}

    return [
        'me' => [
            'name'     => (string) ($u['name'] ?? 'Student'),
            'first'    => trim(explode(' ', (string) ($u['name'] ?? ''))[0] ?? ''),
            'avatar'   => $u['avatar_url'] ?: null,
            // Under MAM_SPORTAL_YOUNG_AGE: the portal starts with read-aloud and
            // bigger buttons on (portal.js youngDefaults; the device's own choice wins).
            'young'    => mam_sportal_is_young($studentId),
        ],
        'next'      => $next,
        'next_step' => mam_sportal_next_step($studentId, $next),
        'practice'  => $practice,
        'working_on' => mam_sportal_working_on($studentId),
        /* Getting started — shown only while incomplete, BELOW the one next step
           (PRODUCT.md: one next step per screen; a checklist must not displace it). */
        'onboarding' => (function () use ($studentId) { try { return mam_onboarding_for($studentId, 'student'); } catch (Throwable $e) { return null; } })(),
        /* ⛔ by design (handoff §2.3): the streak is a commitment device, not a
           ranking. The sentence travels with the number so the screen cannot
           show one without the other. */
        /* The sentence must be TRUE. It said "not your instructor" while the
           growth screen shows your teachers your practice (growth.php, by design);
           families never see it (MAM_PARENT_NEVER). Fixed 2026-12. */
        'streak_private' => 'Your streak is never shown to your class or compared with anyone. Your teachers see your practice, to help you; your family sees how much you practise each week, never your notes.',
        'owed'      => mam_sportal_owed($studentId),
        'announcements' => $announce,
        /* What else needs the student today, carried over from the classic
           dashboard's banners: a temporary password to replace, work that is
           due, and a survey waiting. Counts only — each links to its screen. */
        'needs' => mam_sportal_home_needs($studentId),
    ];
}

/** The small "needs you" counts Home shows under the next step. */
function mam_sportal_home_needs(int $studentId): array {
    $out = ['temp_password' => false, 'work_due' => 0, 'surveys' => 0];
    try {
        $u = mam_db_row('SELECT must_change_password FROM users WHERE id = ?', [$studentId]);
        $out['temp_password'] = (int) ($u['must_change_password'] ?? 0) === 1;
    } catch (Throwable $e) {}
    try {
        $w = mam_sportal_work($studentId)['counts'];
        $out['work_due'] = (int) $w['due'] + (int) $w['overdue'] + (int) $w['redo'];
    } catch (Throwable $e) {}
    try {
        $out['surveys'] = count(array_filter(mam_surveys_for_student($studentId, mam_sportal_programme_track($studentId)),
            fn($s) => empty($s['responded'])));
    } catch (Throwable $e) {}
    return $out;
}

/**
 * ONE next step, chosen in priority order, each with a destination.
 *
 * ⛔ by design (handoff §2.3): where a step needs a person it names one. "An
 * assigned human is the most consistent feature across the retention
 * research; automation without one hurts." There is deliberately no branch
 * that computes a risk score, and none that shows the student why a step was
 * chosen for them beyond what they can already see.
 */
function mam_sportal_next_step(int $studentId, ?array $next): ?array {
    /* 1 · A class that can be checked into right now beats everything.
       ⚠️ `mam_checkin_window()` reports a five-way `state`, not a boolean —
       `open` is only the FIRST of the three states in which the door is
       actually open (`open` → `readiness_passed` → `in_progress`), so testing
       for a truthy `$w['open']` both misses the key entirely and would skip
       the two states a late student is most likely to be in. */
    $w = $next['window'] ?? null;
    $alreadyIn = !empty($next['attendance']['checked_in_at']);
    if ($w && !$alreadyIn && in_array((string) ($w['state'] ?? ''), ['open', 'readiness_passed', 'in_progress'], true)) {
        return ['kind' => 'checkin', 'screen' => 'attend',
                'title' => 'Check in to ' . (string) ($next['title'] ?? $next['cohort_title'] ?? 'your class'),
                'body'  => (string) ($w['message'] ?? ''), 'cta' => 'Check in'];
    }
    // 2 · Preparation the instructor has set for the next class.
    /* ⚠️ `mam_preclass_next()` returns `{session, module, prep, teachback}` —
       NOT a flat session row. Reading `$pre['title']`/`$pre['prepared_at']` off
       the top level is silently empty rather than an error, which is exactly
       how a next step reading "Prepare for " shipped once. */
    try {
        $pre = mam_preclass_next($studentId);
        $mod = $pre['module'] ?? null;
        if ($mod && (string) ($pre['prep'] ?? 'not_started') !== 'completed') {
            return ['kind' => 'prepare', 'screen' => 'train',
                    'title' => 'Prepare for ' . (string) ($mod['title'] ?? 'your next class'),
                    'body'  => 'Your instructor set this before the session.', 'cta' => 'Open'];
        }
    } catch (Throwable $e) {}
    // 3 · Practice not yet logged today.
    try {
        $today = mam_db_row('SELECT id FROM practice_logs WHERE student_id = ? AND logged_on = ?',
            [$studentId, mam_session_today()]); // a Lagos day, as practice-log files it
        if (!$today) {
            return ['kind' => 'practice', 'screen' => 'train',
                    'title' => 'Practise today',
                    'body'  => 'Even ten minutes keeps the thread.', 'cta' => 'Open the practice room'];
        }
    } catch (Throwable $e) {}
    // 4 · Nothing outstanding is a real answer, not an empty screen.
    return ['kind' => 'clear', 'screen' => 'learn',
            'title' => 'You are up to date',
            'body'  => 'Nothing needs you right now. Have a look at where you stand.', 'cta' => 'Where I stand'];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Train — the deliberate-practice loop (handoff §2.1)
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Practice room · teach it back · keep it warm, in that fixed order.
 *
 * ⛔ by design: no automatic pitch/rhythm scoring anywhere in this payload.
 * A take carries its artifact and its status; a human marks it.
 */
function mam_sportal_train(int $studentId): array {
    $target = null;
    $teachback = null;
    try {
        $pre = mam_preclass_next($studentId);
        $mod = $pre['module'] ?? null;
        if ($mod) {
            $target = [
                'lesson_id'   => (int) ($mod['lesson_id'] ?? 0),
                'title'       => (string) ($mod['title'] ?? ''),
                'week_no'     => $mod['week_no'] ?? null,
                'objectives'  => $mod['objectives'] ?? null,
                'body'        => (string) ($mod['prep_instructions'] ?? ''),
                'resources'   => $mod['resources'] ?? [],
                'required'    => !empty($mod['teachback_required']),
                'prep'        => (string) ($pre['prep'] ?? 'not_started'),
                'session'     => $pre['session'] ?? null,
                'session_at'  => $pre['session']['scheduled_at'] ?? null,
            ];
            /* The teach-back comes back on the SAME call, already keyed to this
               module. Re-fetching it means remembering that
               `mam_preclass_teachback_for()` takes (lesson, student) in that
               order — a swap PHP accepts silently and answers null to. */
            $teachback = $pre['teachback'] ?? null;
        }
    } catch (Throwable $e) {}

    $practice = ['streak' => 0, 'weekMin' => 0, 'total' => 0, 'weekDays' => []];
    $logs = [];
    try {
        $st = mam_practice_stats($studentId);
        $practice = $st['practiceStats'] ?? $practice;
        $logs = array_slice($st['practice'] ?? [], 0, 6);
    } catch (Throwable $e) {}

    // Recent takes, so a student can hear what they sent. No score field.
    $takes = [];
    try {
        $takes = mam_db_all(
            "SELECT s.id, s.artifact_url, s.artifact_kind, s.status, s.submitted_at, a.title
               FROM submissions s
          LEFT JOIN assignments a ON a.id = s.assignment_id
              WHERE s.student_id = ? AND s.artifact_kind = 'audio'
              ORDER BY s.id DESC LIMIT 5", [$studentId]);
    } catch (Throwable $e) {}

    return [
        'target'    => $target,
        'practice'  => $practice,
        'logs'      => $logs,
        'working_on' => mam_sportal_working_on($studentId)['pieces'],
        'takes'     => $takes,
        'teachback' => $teachback,
        /* ⛔ by design (handoff §2.1): exactly three self-checks, and the score
           is FORMATIVE — it never enters the mastery band. The original
           six-dimension rubric was overlapping constructs scored by one
           untrained rater. The three live here so a template cannot grow a
           fourth, and the sentence travels with them. */
        'teachback_checks' => [
            ['key' => 'why',     'label' => 'I explained WHY it works, not just what to do'],
            ['key' => 'example', 'label' => 'I gave an example of my own'],
            ['key' => 'stuck',   'label' => 'I said where I got stuck'],
        ],
        'teachback_notice' => 'This is for your own learning. It is never marked and never counts towards your band.',
        /* ⛔ by design (handoff §2.1): retrieval practice is opt-in, never
           scored, and skipping costs nothing. The moment it is graded it stops
           being retrieval practice and becomes surveillance. */
        /* Personal practice challenges the student sets themselves (classic
           "Practice"). Their OWN targets against their OWN logs — never a
           comparison with anyone else (§2.3). */
        'challenges' => (function () use ($studentId) {
            try { return mam_challenge_list($studentId, mam_session_today()); } catch (Throwable $e) { return null; }
        })(),
        'challenge_metrics' => (function () {
            try { return mam_challenge_metrics(); } catch (Throwable $e) { return []; }
        })(),
        'coach_on' => function_exists('mam_ai_enabled') && mam_ai_enabled(),
        'warm_notice' => 'Opt-in, never scored, and skipping costs you nothing.',
        'warm_intervals' => [
            ['key' => 'forgot',  'label' => "I'd forgotten it", 'days' => 1],
            ['key' => 'slow',    'label' => 'Got there, slowly', 'days' => 4],
            ['key' => 'instant', 'label' => 'Straight away',     'days' => 14],
        ],
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Learn — where I stand (handoff §2.2)
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The mastery band, its coverage, and the competency rows.
 *
 * Five rules from §2.2, all load-bearing and all enforced here rather than in
 * the template:
 *   1. a BAND, never a decimal — `mam_mastery_publishable()` owns that;
 *   2. coverage on the face, as a sentence this function composes;
 *   3. "not enough evidence yet" is a VISIBLE row, never a silent zero and
 *      never renormalised away — so an `insufficient` component is passed
 *      through rather than filtered out;
 *   4. horizontal bars per competency, no radar chart (the markup's job, but
 *      the payload gives per-competency pct so a radar is never the easy
 *      option);
 *   5. 80% is labelled a CONVENTION the academy chose and reviews.
 */
function mam_sportal_learn(int $studentId): array {
    $published = null;
    try {
        /* `mam_mastery_publishable()` is the one predicate for what a student
           may be shown: it strips `raw_score`, and strips `bounds` while the
           score is withheld. This file never touches the raw figure. */
        $published = mam_mastery_publishable(mam_mastery_score($studentId));
    } catch (Throwable $e) { $published = null; }

    $coverage = null;
    $unevidenced = [];
    if ($published) {
        $ev  = count($published['components'] ?? []);
        $tot = $ev + count($published['missing'] ?? []);
        $pct = (int) round((float) ($published['coverage_pct'] ?? 0));
        $coverage = [
            'evidenced'  => $ev,
            'total'      => $tot,
            'weight_pct' => $pct,
            /* §2.2 rule 2 — coverage ON THE FACE, in words, not a figure the
               student has to interpret against a threshold elsewhere. */
            'sentence'   => $tot > 0
                ? 'Based on ' . $ev . ' of ' . $tot . ' parts of your work — ' . $pct . '% of what counts.'
                : null,
        ];
        /* §2.2 rule 3 — "not enough evidence yet" is a VISIBLE ROW, never a
           silent zero and never renormalised away. `mam_mastery_score()`
           returns the unevidenced components as bare keys in `missing`; they
           are resolved to labelled rows here so the screen has something it
           must render rather than something it may skip. A zero here would
           report an unassessed beginner as failing. */
        foreach (($published['missing'] ?? []) as $key) {
            $meta = MAM_MASTERY_COMPONENTS[$key] ?? null;
            if (!$meta) continue;
            $unevidenced[] = [
                'code'       => (string) $key,
                'name'       => (string) $meta['label'],
                'weight_pct' => (int) $meta['weight'],
                'level'      => 'insufficient',
                'pct'        => null,
            ];
        }
    }

    $enrolments = mam_sportal_enrolments($studentId);

    $weeks = [];
    try {
        $cohortIds = array_values(array_filter(array_map(
            static fn(array $e): ?int => $e['cohort_id'], $enrolments)));
        if ($cohortIds) {
            $ph = implode(',', array_fill(0, count($cohortIds), '?'));
            $weeks = mam_db_all(
                "SELECT id, title, week_no, published FROM lessons
                  WHERE cohort_id IN ($ph) AND published = 1
                  ORDER BY week_no ASC, id ASC LIMIT 30", $cohortIds);
        }
    } catch (Throwable $e) {}

    return [
        'mastery'    => $published,
        'coverage'   => $coverage,
        'unevidenced'=> $unevidenced,
        /* §2.2 rule 5. The threshold is the academy's convention, reviewed —
           not a fact about music — and it says so where it is shown. */
        'convention' => 'The 80% mark is a standard the academy chose and reviews. It is not a fact about music.',
        'enrolments' => $enrolments,
        'weeks'      => $weeks,
        /* Work marked in a class space (spaces.php) — the student's own, and only
           theirs. A failure costs the card, never the screen. */
        'space_marks'=> (function () use ($studentId) {
            try { return mam_space_marked_work($studentId); } catch (Throwable $e) { return []; }
        })(),
        /* The syllabus as lessons, with where this student stands on each
           (api/modules/learning/lib/lessons.php). In the same payload so the screen is still one
           request; a failure here costs the card, never the screen. */
        'lessons'    => (function () use ($studentId) {
            try { return function_exists('mam_lesson_student_board') ? mam_lesson_student_board($studentId) : []; }
            catch (Throwable $e) { return []; }
        })(),
        /* Tier certificates, recent exams and an exam still open (lessons-learn.php,
           lesson-exams.php, v98). Same rule: a failure costs the card. */
        /* Task first: Learn opens on what is due (mam_sportal_work's own count,
           so the row cannot disagree with the screen it opens). */
        'work_counts' => (function () use ($studentId) {
            try { return mam_sportal_work($studentId)['counts']; } catch (Throwable $e) { return []; }
        })(),
        /* Notes your instructor wrote after a session (progress-reports.php),
           newest first. Carried over from the classic "My Progress" tab. */
        'session_reports' => (function () use ($studentId) {
            try { return array_slice(mam_student_session_reports($studentId), 0, 8); } catch (Throwable $e) { return []; }
        })(),
        'lesson_extra' => (function () use ($studentId) {
            try {
                if (!function_exists('mam_exam_history')) return null;
                $open = mam_exam_open_sitting($studentId);
                /* The REAL closing time, stored when the sitting began — a
                   student told only "the clock is running" cannot plan the
                   minutes they have left. UTC; the page shows it in Lagos time. */
                return ['certificates' => mam_lesson_certificates($studentId), 'exams' => mam_exam_history($studentId, 6),
                    'open_exam' => $open ? (int) $open['id'] : null,
                    'open_exam_closes' => $open && !empty($open['deadline']) ? gmdate('Y-m-d\TH:i:s\Z', strtotime($open['deadline'] . ' UTC')) : null];
            } catch (Throwable $e) { return null; }
        })(),
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Attend — the class clock and the record
   ───────────────────────────────────────────────────────────────────────── */

function mam_sportal_attend(int $studentId): array {
    $dash = [];
    try { $dash = mam_checkin_dashboard($studentId); } catch (Throwable $e) {}

    /* The actionable card is `mam_checkin_next_class()`, not the dashboard's
       `next_session` summary: only the former carries the §9 `window`, and a
       screen that offers a check-in button without the window would offer it
       at every hour of every day. */
    $next = null;
    try { $next = mam_checkin_next_class($studentId); } catch (Throwable $e) {}
    if ($next) $next['starts_in_min'] = mam_sportal_starts_in($next['scheduled_at'] ?? null);

    $cfg = [];
    try {
        $c = mam_checkin_config();
        $cfg = [
            'self_enabled'     => !empty($c['self_enabled']),
            'geofence_enabled' => !empty($c['geofence_enabled']),
            'open_before_min'  => (int) $c['open_before_min'],
            'ready_before_min' => (int) $c['ready_before_min'],
            'modes'            => defined('MAM_ATTENDANCE_MODES') ? MAM_ATTENDANCE_MODES : ['onsite', 'online'],
        ];
    } catch (Throwable $e) {}

    $recent = [];
    try {
        $recent = mam_db_all(
            "SELECT sa.status, sa.minutes_late, sa.mode, cs.title, cs.scheduled_at
               FROM session_attendance sa JOIN class_sessions cs ON cs.id = sa.session_id
              WHERE sa.student_id = ? ORDER BY cs.scheduled_at DESC LIMIT 12", [$studentId]);
    } catch (Throwable $e) {}

    $makeup = [];
    try { $makeup = mam_makeup_suggestions($studentId, 5); } catch (Throwable $e) {}

    return [
        'today'      => $dash['today'] ?? null,
        'next'       => $next,
        'week'       => $dash['week'] ?? null,
        'total_weeks'=> $dash['total_weeks'] ?? null,
        'cohort'     => $dash['cohort'] ?? null,
        'rate'       => $dash['attendance_rate'] ?? null,
        'config'     => $cfg,
        'recent'     => $recent,
        'makeup'     => $makeup,
        /* The timetable ahead (classic "Classes"), beyond the one class the card
           above is about. */
        'upcoming'   => (function () use ($studentId) {
            try { return mam_student_upcoming_sessions($studentId, 12); } catch (Throwable $e) { return []; }
        })(),
        'reschedule_on' => function_exists('mam_reschedule_enabled') && mam_reschedule_enabled(),
        /* Sessions attended in a row (the check-in clock's own count) and the
           milestones earned. Both are the student's own and compared with no
           one (§2.3). `mam_ach_evaluate()` awards idempotently and returns the
           list — the same call the guardian's child view makes on a read. */
        'streak'       => (int) ($dash['streak'] ?? 0),
        'achievements' => (function () use ($studentId) {
            try { return function_exists('mam_ach_evaluate') ? mam_ach_evaluate($studentId) : []; } catch (Throwable $e) { return []; }
        })(),
        /* Handoff §3.5, stated where the credit is spent rather than in a
           policy page nobody opens. */
        'makeup_rule' => "24 hours' notice earns a credit · five a year · they expire and cannot be transferred or refunded. A lesson your teacher cancels always credits and never counts against your five.",
    ];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Money, repertoire, and the More sheet
   ───────────────────────────────────────────────────────────────────────── */

function mam_sportal_money(int $studentId): array {
    $invoices = [];
    try {
        $invoices = mam_db_all(
            'SELECT id, public_ref, status, total_minor, paid_minor, currency, due_on, issued_on,
                    CASE WHEN guardian_id = student_id AND status IN (\'issued\',\'part_paid\') AND total_minor > paid_minor THEN 1 ELSE 0 END AS self_pay
               FROM fee_invoices WHERE student_id = ? ORDER BY id DESC LIMIT 12', [$studentId]);
    } catch (Throwable $e) {}
    /* ⚠️ `mam_accountability_list()` takes a STATUS, not a subject — passing
       'student' asks for charges whose status is 'student' and answers an
       empty list forever. `_ledger()` is the per-subject reader, and it also
       attaches each charge's open exception request, so the screen can say
       "waiver requested" rather than showing a debt with no way to act on it. */
    $ledger = ['charges' => [], 'outstanding_usd_cents' => 0, 'waived_usd_cents' => 0, 'pending_usd_cents' => 0];
    try { $ledger = mam_accountability_ledger('student', $studentId, 24); } catch (Throwable $e) {}
    return [
        'owed'     => mam_sportal_owed($studentId),
        'invoices' => $invoices,
        'online_pay' => function_exists('mam_fee_online_available') && mam_fee_online_available(),
        'bank' => function_exists('mam_bank_details') ? mam_bank_details() : null,
        'ledger'   => $ledger,
        /* §15: a student may raise an exception against their OWN charge. The
           reason codes are the server's, so the screen cannot offer a seventh. */
        'exception_reasons' => defined('MAM_ACCT_EXCEPTION_REASONS') ? MAM_ACCT_EXCEPTION_REASONS : [],
    ] + mam_sportal_money_history($studentId);
}

/**
 * Payments on record and application tuition still to pay (the classic
 * "Payments" tab). A tuition charge runs through the existing payment-init
 * route, which redirects to the gateway; an application whose placement was
 * INVOICED is not listed here — it is paid by its invoice above (the dual path
 * in admission-convert.php), and listing both would invite paying twice.
 */
function mam_sportal_money_history(int $studentId): array {
    [$u, $c] = mam_sportal_identity($studentId);
    $pays = [];
    try {
        foreach (mam_student_payments($c) as $p) {
            $paid = in_array((string) $p['status'], ['succeeded', 'paid'], true);
            $pays[] = [
                'reference' => (string) $p['reference'], 'purpose' => (string) $p['purpose'],
                'provider'  => (string) ($p['provider'] ?? ''), 'status' => (string) $p['status'],
                'amount'    => $p['amount'], 'currency' => (string) ($p['currency'] ?? 'USD'),
                'verified_at' => $p['verified_at'] ?? null, 'created_at' => $p['created_at'] ?? null,
                'receipt'   => ($paid && !empty($p['application_ref'])) ? '/api/invoice/' . rawurlencode((string) $p['application_ref']) : null,
            ];
        }
    } catch (Throwable $e) {}
    $due = [];
    try {
        foreach (mam_student_applications(isset($u['customer_id']) ? (int) $u['customer_id'] : null) as $a) {
            $st = (string) $a['status'];
            if ((float) ($a['total_usd'] ?? 0) <= 0) continue;
            if (in_array($st, ['paid', 'enrolled'], true) || in_array($st, MAM_PAY_CLOSED_APP_STATES, true)) continue;
            if (function_exists('mam_adm_tuition_invoice') && mam_adm_tuition_invoice((int) $a['id'])) continue;
            $due[] = ['reference' => (string) $a['reference'], 'pathway' => (string) ($a['pathway'] ?? ''),
                      'mode' => (string) ($a['mode'] ?? ''), 'total_usd' => (float) $a['total_usd']];
        }
    } catch (Throwable $e) {}
    return ['payments' => $pays, 'tuition_due' => $due];
}

function mam_sportal_repertoire(int $studentId): array {
    $list = [];
    try { $list = mam_repertoire_list($studentId); } catch (Throwable $e) {}
    return ['repertoire' => $list];
}

/**
 * The More sheet's badges come from the SCREENS themselves, never a count
 * endpoint of their own, so the sheet cannot disagree with what it links to.
 */
/** The student's own ID card (identity/lib/cards.php). Read-only: claiming one is a POST. */
function mam_sportal_card(int $studentId): array {
    $out = function_exists('mam_card_portal_view') ? mam_card_portal_view($studentId) : ['card' => null, 'eligible' => false];
    // The username sits with the card: both are how the academy knows you.
    $out['username'] = function_exists('mam_id_username') ? mam_id_username($studentId) : null;
    return $out;
}

function mam_sportal_more(int $studentId): array {
    $owed = mam_sportal_owed($studentId);
    $takes = 0;
    try {
        $r = mam_db_row("SELECT COUNT(*) c FROM submissions WHERE student_id = ? AND status = 'submitted'", [$studentId]);
        $takes = (int) ($r['c'] ?? 0);
    } catch (Throwable $e) {}
    return ['owed_cents' => (int) $owed['cents'], 'awaiting_marks' => $takes];
}

/* ─────────────────────────────────────────────────────────────────────────────
   Screens rebuilt from the retired classic dashboard (2026-11-30)

   `portal/student/classic.html` served twenty-three tabs beside the five
   destinations above; each capability it still carried now has a screen here,
   inside one of the five (MAM_SPORTAL_HOME_OF), and the classic page only
   redirects. The inventory — what moved where, and what was dropped on
   purpose — is docs/design/2026-08-portal-redesign/BUILD-NOTES-student-classic-retirement.md,
   and test_student_classic_retired.php holds it to the code.

   Every provider below READS through an existing lib function (lms.php,
   recital.php, support.php, fees.php …); none re-derives a rule a lib owns.
   Writes stay on the routes they always used.
   ───────────────────────────────────────────────────────────────────────── */

/** The signed-in student's users row and linked customer, or nulls. */
function mam_sportal_identity(int $studentId): array {
    $u = mam_db_row('SELECT id, name, email, phone, avatar_url, customer_id, must_change_password FROM users WHERE id = ?', [$studentId]) ?: [];
    $c = null;
    if (!empty($u['customer_id'])) {
        try { $c = mam_db_row('SELECT * FROM customers WHERE id = ?', [(int) $u['customer_id']]); } catch (Throwable $e) { $c = null; }
    }
    return [$u, $c ?: null];
}

/** A stored artifact link is rendered into an href: an absolute http(s) URL or
 *  our own first-party take, nothing else (the same two shapes mam_lms_submit()
 *  admits on the way in). Anything else travels as null. */
function mam_sportal_safe_link(?string $url): ?string {
    $url = trim((string) $url);
    if ($url === '') return null;
    if (preg_match('#^https?://#i', $url)) return $url;
    if (preg_match('#^/api/media/(take|object)\?#', $url)) return $url;
    return null;
}

/* ── Learn · Your work — what is due, hand it in, see the mark ─────────── */

/** What a submission's status means to the student who sent it. */
const MAM_SPORTAL_SUBMISSION_WORDS = [
    'submitted'          => 'Handed in — waiting for your teacher',
    'accepted'           => 'Accepted',
    'needs_resubmission' => 'Your teacher asked for another go',
    'remedial'           => 'Extra practice set',
    'rejected'           => 'Not accepted',
];

/**
 * The "Your work" screen: assignments, task-first.
 *
 * Each assignment carries ONE `state`, decided here so the screen sorts and
 * words it without re-deriving anything:
 *   due      — nothing handed in yet (or `overdue` once its Lagos day passes);
 *   redo     — the teacher asked for another go / set remedial work;
 *   waiting  — handed in, not yet looked at;
 *   marked   — the teacher answered (accepted / not accepted);
 *   done     — the student marked it done.
 *
 * ⛔ What a submission carries back is the teacher's OUTCOME, their words and
 * their timestamped notes on a recording. The per-criterion marks in
 * `feedback.rubric_json` are deliberately NOT sent: the marking sheet's own
 * rule (MAM_MARKING_PUBLISH_NOTICE) is that marks on a performance stay
 * unpublished until the Examinations panel ratifies them, and a student who
 * saw a provisional 21/30 that the panel later moved would be told two things.
 * They reach the student on the ratified termly report. The sentence travels
 * with the payload (`marks_rule`) so the screen cannot omit it.
 */
/** The Lagos day a submission was handed in (stored as UTC by the schema default). Null if unreadable. */
function mam_sportal_handed_day($at): ?string {
    $t = trim((string) $at);
    if ($t === '') return null;
    $ts = strtotime(str_replace('T', ' ', $t) . (preg_match('/(Z|[+-]\d\d:?\d\d)$/', $t) ? '' : ' UTC'));
    return $ts === false ? null : mam_session_today($ts);
}

function mam_sportal_work(int $studentId): array {
    $today = mam_session_today();
    $asg = [];
    try { $asg = mam_student_assignments($studentId); } catch (Throwable $e) {}

    $latest = [];
    $subsOk = true;
    try {
        foreach (mam_lms_student_submissions($studentId) as $s) {   // newest first
            $aid = (int) $s['assignment_id'];
            if (isset($latest[$aid])) { $latest[$aid]['earlier']++; continue; }
            $markers = [];
            // A teacher's timed notes reach the student on a VIDEO hand-in too:
            // they were loaded for audio only, so notes left on a video were
            // written for nobody. (The student watches their own video; only
            // the MARKER hears it without picture.)
            if (in_array(($s['artifact_kind'] ?? ''), ['audio', 'video'], true)) {
                try {
                    foreach (mam_lms_markers((int) $s['id']) as $m) {
                        $markers[] = ['at' => (int) round((float) ($m['at_seconds'] ?? 0)), 'note' => (string) ($m['comment'] ?? '')];
                    }
                } catch (Throwable $e) {}
            }
            $status = (string) ($s['status'] ?? 'submitted');
            $latest[$aid] = [
                'id'           => (int) $s['id'],
                'status'       => $status,
                'status_words' => MAM_SPORTAL_SUBMISSION_WORDS[$status] ?? ucfirst(str_replace('_', ' ', $status)),
                'kind'         => (string) ($s['artifact_kind'] ?? 'link'),
                'link'         => mam_sportal_safe_link($s['artifact_url'] ?? null),
                'submitted_at' => $s['submitted_at'] ?? ($s['created_at'] ?? null),
                'note'         => $s['note'] ?? null,
                'feedback'     => ($s['feedback_comments'] ?? '') !== '' ? (string) $s['feedback_comments'] : null,
                'feedback_by'  => $s['feedback_by'] ?? null,
                'markers'      => $markers,
                'handed_day'   => mam_sportal_handed_day($s['submitted_at'] ?? ($s['created_at'] ?? null)),
                'earlier'      => 0,
            ];
        }
    } catch (Throwable $e) { $subsOk = false; }

    $rows = [];
    $counts = ['due' => 0, 'overdue' => 0, 'redo' => 0, 'waiting' => 0, 'marked' => 0, 'done' => 0, 'unconfirmed' => 0];
    foreach ($asg as $a) {
        $id  = (int) $a['id'];
        $sub = $latest[$id] ?? null;
        $due = $a['due_on'] ? substr((string) $a['due_on'], 0, 10) : null;
        /* If what was handed in could not be read, no row may claim "nothing
           handed in" — that is a different statement from "we could not check". */
        if (!$subsOk && ($a['status'] ?? '') !== 'done')                            $state = 'unconfirmed';
        elseif (($a['status'] ?? '') === 'done')                                    $state = 'done';
        elseif ($sub && in_array($sub['status'], ['needs_resubmission', 'remedial'], true)) $state = 'redo';
        elseif ($sub && $sub['status'] === 'submitted')                             $state = 'waiting';
        elseif ($sub)                                                               $state = 'marked';
        elseif ($due !== null && $due < $today)                                     $state = 'overdue';
        else                                                                        $state = 'due';
        $counts[$state]++;
        // Late = handed in on a LAGOS day after the due day. A fact beside the
        // work, never a mark and never a charge (lesson fines are lessons').
        if ($sub !== null) $sub['late'] = $due !== null && $sub['handed_day'] !== null && $sub['handed_day'] > $due;
        $rows[] = [
            'id'           => $id,
            'title'        => (string) $a['title'],
            'instructions' => $a['instructions'] ?? null,
            'due_on'       => $due,
            'state'        => $state,
            'class'        => $a['class_title'] ?? null,
            'set_by'       => $a['author'] ?? null,
            'reference'    => mam_sportal_safe_link($a['reference_url'] ?? null),
            'reference_kind' => $a['reference_kind'] ?? null,
            'submission'   => $sub,
            // A submission can always be replaced until the teacher accepts it.
            'can_hand_in'  => $state !== 'done' && !($sub && $sub['status'] === 'accepted'),
        ];
    }
    // Task-first: what needs the student comes before what is waiting on
    // somebody else, which comes before what is finished.
    $order = ['overdue' => 0, 'redo' => 1, 'due' => 2, 'unconfirmed' => 2, 'waiting' => 3, 'marked' => 4, 'done' => 5];
    usort($rows, function ($x, $y) use ($order) {
        $c = $order[$x['state']] <=> $order[$y['state']];
        return $c !== 0 ? $c : strcmp((string) ($x['due_on'] ?? '9999'), (string) ($y['due_on'] ?? '9999'));
    });

    return [
        'assignments' => $rows,
        'counts'      => $counts,
        'submissions_unavailable' => !$subsOk,
        'kinds'       => ['link' => 'A link (Drive, YouTube …)', 'audio' => 'Audio', 'video' => 'Video', 'pdf' => 'PDF', 'image' => 'Picture'],
        'marks_rule'  => 'Marks on your playing are published on your termly report once the examinations panel has ratified them. What you see here is your teacher’s answer and their notes.',
    ];
}

/* ── Learn · Courses — what I am enrolled in, add one, leave a waitlist ──── */

/**
 * ⛔ No score, no grade letter and no GPA travels from here. The classic
 * dashboard showed a 4.0 GPA, a mean score and each course's weighted total
 * to one decimal — exactly the "thin composite" `mam_mastery_publishable()`
 * exists to withhold (handoff §2.2: a band, never a decimal). What a student
 * is told about standing is Learn's band; what they are told here is whether a
 * course is under way, finished, and whether it was passed.
 */
function mam_sportal_courses(int $studentId): array {
    $courses = [];
    try {
        foreach (mam_lms_student_courses($studentId) as $c) {
            $courses[] = [
                'id'          => (int) $c['id'],
                'status'      => (string) $c['status'],
                'course'      => (string) $c['course_name'],
                'course_code' => (string) $c['course_code'],
                'core'        => ($c['course_kind'] ?? '') === 'core',
                'level'       => $c['level_name'] ?? null,
                'level_code'  => $c['level_code'] ?? null,
                'programme'   => $c['program_name'] ?? null,
                'program_code'=> $c['program_code'] ?? null,
                'instructor'  => $c['instructor_name'] ?? null,
                // The finalised OUTCOME only (pass / fail), never total_score or grade.
                'outcome'     => $c['outcome'] ?? null,
            ];
        }
    } catch (Throwable $e) {}
    $waitlists = [];
    try { $waitlists = mam_lms_student_waitlists($studentId); } catch (Throwable $e) {}
    $certs = [];
    try { $certs = mam_lms_student_certificates($studentId); } catch (Throwable $e) {}
    $catalog = ['programs' => [], 'levels' => [], 'courses' => []];
    try { $catalog = mam_lms_catalog(); } catch (Throwable $e) {}
    return [
        'courses'      => $courses,
        'waitlists'    => $waitlists,
        'certificates' => $certs,
        'catalog'      => $catalog,
        'standing_rule'=> 'How you stand is on Where I stand, as a band. A course here says whether it is under way, finished and passed.',
    ];
}

/* ── Learn · Syllabus — the programme plan, week by week ───────────────── */

function mam_sportal_syllabus(int $studentId, string $programCode = ''): array {
    $progs = [];
    try {
        foreach (mam_lms_student_courses($studentId) as $c) {
            $code = (string) ($c['program_code'] ?? '');
            if ($code !== '' && !isset($progs[$code]) && in_array((string) $c['status'], ['pending', 'active', 'completed'], true)) {
                $progs[$code] = ['code' => $code, 'name' => (string) ($c['program_name'] ?: $code)];
            }
        }
    } catch (Throwable $e) {}
    $progs = array_values($progs);
    $pick = '';
    foreach ($progs as $p) { if ($p['code'] === $programCode) $pick = $programCode; }
    if ($pick === '' && $progs) $pick = $progs[0]['code'];
    $cur = null;
    // Only a programme the student is enrolled in — the route asks no more.
    if ($pick !== '') { try { $cur = mam_lms_full_program_curriculum($pick); } catch (Throwable $e) { $cur = null; } }
    return ['programmes' => $progs, 'programme' => $pick, 'curriculum' => $cur];
}

/* ── Home · Notices — announcements and resources from my classes ──────── */

function mam_sportal_notices(int $studentId): array {
    $ann = []; $res = [];
    try { $ann = mam_student_announcements($studentId, 50); } catch (Throwable $e) {}
    try { $res = mam_student_resources($studentId, 50); } catch (Throwable $e) {}
    foreach ($res as &$r) { $r['url'] = mam_sportal_safe_link($r['url'] ?? null) ?? (preg_match('#^/api/drive/file\?#', (string) ($r['url'] ?? '')) ? (string) $r['url'] : null); }
    unset($r);
    return ['announcements' => $ann, 'resources' => $res];
}

/* ── Attend · Reschedule — ask to move a class ─────────────────────────── */

/**
 * ⛔ Paying a reschedule fee FROM THE WALLET is not offered: students have no
 * wallet (it became instructor earnings, "portal brief" #12). A request that
 * is waiting on payment says the office will settle it, which is what happens.
 */
function mam_sportal_reschedule(int $studentId): array {
    $enabled = function_exists('mam_reschedule_enabled') && mam_reschedule_enabled();
    $view = ['enabled' => false, 'config' => [], 'requests' => []];
    if ($enabled) { try { $view = mam_reschedule_student_view($studentId); } catch (Throwable $e) {} }
    $sessions = [];
    if ($enabled) { try { $sessions = mam_student_upcoming_sessions($studentId, 20); } catch (Throwable $e) {} }
    return $view + ['sessions' => $sessions, 'enabled' => $enabled,
        'pay_rule' => 'If a fee is due, the academy office will tell you how to pay it. Nothing is taken automatically.'];
}

/* ── More · Recitals — put a polished piece forward ────────────────────── */

function mam_sportal_recitals(int $studentId): array {
    $v = ['open_calls' => [], 'submissions' => [], 'eligible' => []];
    try { $v = mam_recital_student_view($studentId); } catch (Throwable $e) {}
    return $v + ['offer_rule' => 'Only a piece you have marked polished (or performed) in Repertoire can be put forward.'];
}

/* ── More · Orders — what I bought from the library ────────────────────── */

function mam_sportal_orders(int $studentId): array {
    [$u, $c] = mam_sportal_identity($studentId);
    $orders = [];
    try {
        foreach (mam_store_orders_for_student($u, $c) as $o) {
            $items = json_decode((string) ($o['items_json'] ?? '[]'), true);
            $o['items'] = array_map(fn($i) => ['name' => (string) ($i['name'] ?? ''), 'qty' => (int) ($i['qty'] ?? 0)], is_array($items) ? $items : []);
            unset($o['items_json']);
            $orders[] = $o;
        }
    } catch (Throwable $e) {}
    return ['orders' => $orders, 'email' => (string) ($c['email'] ?? $u['email'] ?? '')];
}

/* ── More · Support — feedback, surveys, help tickets ──────────────────── */

/** The option sets the forms offer are the SERVER's, so a screen cannot grow its own. */
const MAM_SPORTAL_FEEDBACK_CATEGORIES = ['general' => 'General', 'teaching' => 'Teaching', 'content' => 'Course content', 'facilities' => 'Facilities', 'admin' => 'Administration'];
const MAM_SPORTAL_TICKET_CATEGORIES   = ['general' => 'General', 'technical' => 'Something is not working', 'billing' => 'Fees and payments', 'scheduling' => 'Classes and times', 'complaint' => 'A complaint', 'other' => 'Something else'];
const MAM_SPORTAL_TICKET_PRIORITIES   = ['low' => 'Whenever you can', 'normal' => 'Normal', 'high' => 'Urgent'];

function mam_sportal_programme_track(int $studentId): string {
    [$u] = mam_sportal_identity($studentId);
    try {
        foreach (mam_student_applications(isset($u['customer_id']) ? (int) $u['customer_id'] : null) as $a) {
            if (($a['program_track'] ?? 'MAM') === 'KTAMS') return 'KTAMS';
        }
    } catch (Throwable $e) {}
    return 'MAM';
}

function mam_sportal_support(int $studentId): array {
    $fb = []; $sv = []; $tk = [];
    try { $fb = mam_feedback_by_student($studentId); } catch (Throwable $e) {}
    try { $sv = mam_surveys_for_student($studentId, mam_sportal_programme_track($studentId)); } catch (Throwable $e) {}
    try { $tk = mam_tickets_by_student($studentId); } catch (Throwable $e) {}
    return [
        'feedback' => $fb, 'surveys' => $sv, 'tickets' => $tk,
        'feedback_categories' => MAM_SPORTAL_FEEDBACK_CATEGORIES,
        'ticket_categories'   => MAM_SPORTAL_TICKET_CATEGORIES,
        'ticket_priorities'   => MAM_SPORTAL_TICKET_PRIORITIES,
        // A worry about someone's safety is not a help ticket. Say where it goes.
        'concern_rule' => 'Worried about your safety or someone else’s? Use “Worried about something?” instead — it goes straight to the safeguarding officer.',
    ];
}

/* ── More · Account — my details, password, sign-ins, sharing, referrals ── */

function mam_sportal_account(int $studentId): array {
    [$u, $c] = mam_sportal_identity($studentId);
    $tokens = [];
    try {
        foreach (mam_progress_tokens_for_student($studentId) as $t) {
            // The secret itself is shown ONCE, when the link is made. A list of
            // live links that re-printed every secret would hand any shoulder-
            // surfer a standing view of a child's record.
            unset($t['token']);
            $tokens[] = $t;
        }
    } catch (Throwable $e) {}
    $ref = null; $refOk = true;
    try { $ref = mam_referral_view($studentId); } catch (Throwable $e) { $ref = null; $refOk = false; }
    return [
        'me' => [
            'name'   => (string) ($u['name'] ?? ''),
            'email'  => (string) ($u['email'] ?? ''),
            'phone'  => (string) ($u['phone'] ?? ''),
            'avatar' => $u['avatar_url'] ?? null,
            'country'=> $c['country'] ?? null,
            'temp_password' => (int) ($u['must_change_password'] ?? 0) === 1,
        ],
        'share_links' => $tokens,
        'referral'    => $ref,
        // A blank card would say "you have no link"; this says we could not fetch it.
        'referral_unavailable' => !$refOk,
        'referral_rule' => 'When a friend you referred joins, the academy office applies a tuition credit to your account.',
    ];
}

/* ── More · Applications — what I applied for, and my placement ─────────── */

function mam_sportal_applications(int $studentId): array {
    [$u, $c] = mam_sportal_identity($studentId);
    $apps = [];
    try { $apps = mam_student_applications(isset($u['customer_id']) ? (int) $u['customer_id'] : null); } catch (Throwable $e) {}
    $aud = null; $status = null;
    try { $aud = mam_db_row('SELECT audited_at, dimensions, recommended_pathway, notes FROM auditer_results WHERE student_id = ? ORDER BY audited_at DESC LIMIT 1', [$studentId]); } catch (Throwable $e) {}
    if ($aud) {
        $dims = [];
        foreach ((array) (json_decode((string) ($aud['dimensions'] ?? '{}'), true) ?: []) as $k => $v) {
            $dims[] = ['name' => (string) $k, 'pct' => max(0, min(100, (int) $v))];
        }
        $aud['dimensions'] = $dims;
    }
    try { $status = !empty($u['customer_id']) ? mam_auditer_status((int) $u['customer_id']) : null; } catch (Throwable $e) {}
    return ['applications' => $apps, 'auditer' => $aud ?: null, 'auditer_status' => $status];
}
