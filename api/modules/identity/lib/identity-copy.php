<?php
/**
 * The identity COPY and the review queue's decisions (restructure step 5).
 * ─────────────────────────────────────────────────────────────
 * docs/live-data-migration-plan.md, "Identity (the first module)": expand,
 * copy, switch. This file is the copy and the human half of it.
 *
 *   mam_id_copy(['mode' => 'report'|'apply'])
 *     Fills people / contact_points / accounts / memberships / guardianships /
 *     identity_ref_map from users, customers, parent_links, applications
 *     (parent_*) and summer_applications (guardian_*). Rerunnable and
 *     idempotent: a second run changes nothing. `report` runs the very same
 *     code inside a transaction and ROLLS IT BACK, so its counts are exactly
 *     what `apply` would do and nothing is written (only the run row).
 *
 *   What it refuses to decide, it QUEUES (identity_review) with the evidence:
 *     user_customer_name_differs  a user whose name differs from its own customer
 *     shared_email_unlinked       a customer and a user on one address, not linked
 *     shared_email_names          one address on two different names / birthdays
 *     minor_on_guardian_email     an under-18 applicant whose address IS the guardian's
 *     guardian_account_unlinked   the application names a guardian who has an
 *                                 account, but no link — the link is PROPOSED
 *     guardian_text_unlinked      guardian text with no account behind it
 *     no_dob                      a learner with no date of birth (minor or adult
 *                                 is not guessed)
 *     guardianship_at_18          a guardianship whose learner is now an adult
 *
 *   mam_id_review_decide() applies a person's decision — same person / parent and
 *   child (split) / two unrelated people / dismiss, and for the at-18 review
 *   continue / end — and audits it. Nothing is applied without one.
 *
 * Not decided by code, on purpose: no join on email between customers and
 * users (users.customer_id only), no merge, no deletion. Payments are never
 * moved: they stay with whoever paid.
 */
declare(strict_types=1);

/** The reasons, what a reviewer is asked, and the decisions each admits. */
const MAM_ID_REVIEW_REASONS = [
    'user_customer_name_differs' => ['label' => 'Account name differs from its applicant record',
        'ask' => 'Is the account holder the person on the applicant record?', 'decisions' => ['same', 'parent_child', 'unrelated', 'dismiss']],
    'shared_email_unlinked' => ['label' => 'Applicant and account share an email, not linked',
        'ask' => 'Same person? Parent and child? Two unrelated people?', 'decisions' => ['same', 'parent_child', 'unrelated', 'dismiss']],
    'shared_email_names' => ['label' => 'One email, two different people',
        'ask' => 'Same person? Parent and child? Two unrelated people?', 'decisions' => ['same', 'parent_child', 'unrelated', 'dismiss']],
    'minor_on_guardian_email' => ['label' => 'A child applied on the guardian’s email',
        'ask' => 'Is this one login holding a parent and a child? Split it, or confirm it is one person.', 'decisions' => ['parent_child', 'same', 'dismiss']],
    'guardian_account_unlinked' => ['label' => 'Guardian has an account but no link',
        'ask' => 'Link this guardian to the learner? Linking is never automatic.', 'decisions' => ['parent_child', 'dismiss']],
    'guardian_text_unlinked' => ['label' => 'Guardian named, no account',
        'ask' => 'Give this guardian an account and link them to the learner?', 'decisions' => ['parent_child', 'dismiss']],
    'no_dob' => ['label' => 'Learner with no date of birth',
        'ask' => 'Record the date of birth: it decides child or adult, and a managed (under-13) account.', 'decisions' => ['set_dob', 'dismiss']],
    'guardianship_at_18' => ['label' => 'Learner has turned 18',
        'ask' => 'Has the learner agreed to keep this guardian? Continue, or end the guardianship.', 'decisions' => ['continue', 'end']],
];

/** The words a decision is shown as. */
const MAM_ID_DECISION_LABELS = [
    'same' => 'Same person', 'parent_child' => 'Parent and child', 'unrelated' => 'Two unrelated people',
    'dismiss' => 'Dismiss', 'set_dob' => 'Record date of birth', 'continue' => 'Continue (learner agreed)', 'end' => 'End the guardianship',
];

/** Settings mode for the job runner's copy step: off | report | apply. Ships `report`. */
function mam_id_copy_mode(): string {
    $m = strtolower(trim((string) mam_setting_or_default('identity_copy_mode', 'report')));
    return in_array($m, ['off', 'report', 'apply'], true) ? $m : 'report';
}

/** Row counts the copy reports on, before and after. */
function mam_id_copy_tallies(): array {
    $n = static fn(string $sql, array $p = []) => (int) (mam_db_row($sql, $p)['n'] ?? 0);
    $t = [
        'people' => $n('SELECT COUNT(*) AS n FROM people'),
        'accounts' => $n('SELECT COUNT(*) AS n FROM accounts'),
        'contact_points' => $n('SELECT COUNT(*) AS n FROM contact_points'),
        'memberships' => $n('SELECT COUNT(*) AS n FROM memberships'),
        'guardianships' => $n('SELECT COUNT(*) AS n FROM guardianships'),
        'ref_map' => $n('SELECT COUNT(*) AS n FROM identity_ref_map'),
        'review_open' => $n("SELECT COUNT(*) AS n FROM identity_review WHERE status = 'open'"),
    ];
    foreach (mam_db_all('SELECT status, COUNT(*) AS n FROM guardianships GROUP BY status') as $r) $t['guardianships_' . $r['status']] = (int) $r['n'];
    foreach (mam_db_all("SELECT reason, COUNT(*) AS n FROM identity_review WHERE status = 'open' GROUP BY reason") as $r) $t['review_' . $r['reason']] = (int) $r['n'];
    foreach (mam_db_all('SELECT kind, COUNT(*) AS n FROM memberships GROUP BY kind') as $r) $t['members_' . $r['kind']] = (int) $r['n'];
    return $t;
}

/* ── Evidence: what a reviewer sees, side by side ────────────────────────── */

/** One person, as a reviewer needs them: who, how reached, sign-in, applications, money. */
function mam_id_evidence_person(?int $personId): array {
    if (!$personId) return [];
    $p = mam_db_row('SELECT * FROM people WHERE id = ?', [$personId]);
    if (!$p) return [];
    if ((string) $p['status'] === 'erased') return ['person_id' => $personId, 'erased' => true];
    $out = ['person_id' => $personId, 'name' => (string) $p['full_name'], 'dob' => (string) ($p['dob'] ?? ''),
            'status' => (string) $p['status'], 'emails' => [], 'phones' => [], 'accounts' => [], 'applications' => [], 'payments' => []];
    foreach (mam_db_all('SELECT kind, value FROM contact_points WHERE person_id = ? ORDER BY id', [$personId]) as $c) {
        $out[$c['kind'] === 'email' ? 'emails' : 'phones'][] = (string) $c['value'];
    }
    foreach (mam_db_all('SELECT a.username, a.user_id, a.managed, a.login_email, u.role, u.status, u.email FROM accounts a LEFT JOIN users u ON u.id = a.user_id WHERE a.person_id = ?', [$personId]) as $a) {
        $out['accounts'][] = ['username' => (string) $a['username'], 'user_id' => (int) $a['user_id'], 'role' => (string) ($a['role'] ?? ''),
            'status' => (string) ($a['status'] ?? ''), 'managed' => (int) $a['managed'] === 1, 'login_email' => (string) ($a['login_email'] ?? '')];
    }
    $custIds = array_map(static fn($r) => (int) $r['old_id'], mam_db_all("SELECT old_id FROM identity_ref_map WHERE person_id = ? AND old_table = 'customers'", [$personId]));
    if ($custIds) {
        $in = implode(',', array_fill(0, count($custIds), '?'));
        foreach (mam_db_all("SELECT id, reference, status, parent_name, parent_email, created_at FROM applications WHERE customer_id IN ($in) ORDER BY id", $custIds) as $a) {
            $out['applications'][] = ['ref' => (string) $a['reference'], 'status' => (string) $a['status'], 'guardian' => trim((string) $a['parent_name'] . ' ' . (string) $a['parent_email']), 'at' => substr((string) $a['created_at'], 0, 10)];
        }
        foreach (mam_db_all("SELECT p.currency, COUNT(*) AS n, SUM(p.amount) AS total FROM payments p JOIN applications a ON a.id = p.application_id
                              WHERE a.customer_id IN ($in) AND p.status = 'succeeded' GROUP BY p.currency", $custIds) as $pay) {
            $out['payments'][] = ['currency' => (string) $pay['currency'], 'count' => (int) $pay['n'], 'total' => (float) $pay['total']];
        }
    }
    foreach (mam_db_all("SELECT s.reference, s.status, s.first_name, s.last_name, s.dob FROM identity_ref_map m JOIN summer_applications s ON s.id = m.old_id
                          WHERE m.person_id = ? AND m.old_table = 'summer_applications' ORDER BY s.id", [$personId]) as $s) {
        $out['applications'][] = ['ref' => (string) $s['reference'], 'status' => 'summer: ' . (string) $s['status'], 'guardian' => '', 'at' => ''];
    }
    return $out;
}

/** A customer row as evidence (an applicant record), when it has no person of its own yet. */
function mam_id_evidence_customer(int $customerId): array {
    $c = mam_db_row('SELECT id, email, first_name, last_name, dob, phone FROM customers WHERE id = ?', [$customerId]);
    if (!$c) return [];
    $apps = mam_db_all('SELECT reference, status FROM applications WHERE customer_id = ? ORDER BY id', [$customerId]);
    return ['customer_id' => (int) $c['id'], 'name' => trim((string) $c['first_name'] . ' ' . (string) $c['last_name']),
            'dob' => (string) ($c['dob'] ?? ''), 'emails' => array_values(array_filter([mam_id_norm_email((string) $c['email'])])),
            'phones' => array_values(array_filter([(string) ($c['phone'] ?? '')])),
            'applications' => array_map(static fn($a) => ['ref' => (string) $a['reference'], 'status' => (string) $a['status']], $apps)];
}

/* ── The copy ────────────────────────────────────────────────────────────── */

/** Propose (never make) a guardianship between two people. Returns the id. */
function mam_id_propose_guardianship(int $guardianPersonId, int $learnerPersonId, string $relationship, string $source): ?int {
    if ($guardianPersonId <= 0 || $learnerPersonId <= 0 || $guardianPersonId === $learnerPersonId) return null;
    $gs = mam_db_row('SELECT id FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ?', [$guardianPersonId, $learnerPersonId]);
    if ($gs) return (int) $gs['id'];
    $id = (int) mam_db_insert('guardianships', ['guardian_person_id' => $guardianPersonId, 'learner_person_id' => $learnerPersonId,
        'relationship' => $relationship ?: 'guardian', 'scope' => 'standard', 'status' => 'proposed', 'source' => $source]);
    mam_audit('guardianship_propose', 'guardianship', $id, ['source' => $source]);
    return $id;
}

/** The learner's users row behind a customer (explicit link only), or null. */
function mam_id_customer_user(int $customerId): ?array {
    return $customerId > 0 ? mam_db_row('SELECT * FROM users WHERE customer_id = ? ORDER BY id LIMIT 1', [$customerId]) : null;
}

/** The active login (users row) behind a person, or null. */
function mam_id_person_user(int $personId): ?array {
    return mam_db_row("SELECT u.* FROM accounts a JOIN users u ON u.id = a.user_id WHERE a.person_id = ? ORDER BY a.id LIMIT 1", [$personId]);
}

/**
 * The guardian named in an application's text, against what exists.
 * Covered by a parent_links row → nothing to do but keep the phone. An account
 * on that address with no link → the guardianship is PROPOSED and queued.
 * Nobody on that address → queued, with the text as evidence.
 */
function mam_id_copy_guardian_text(string $kind, int $appId, int $learnerPersonId, ?array $learnerUser, string $gName, string $gEmail, string $gPhone, string $appStatus, string $appRef): void {
    $gNorm = mam_id_norm_email($gEmail);
    if ($gNorm === '') {
        if (trim($gName) !== '' || trim($gPhone) !== '') {
            mam_id_review_open('guardian_text_unlinked', $kind . ':' . $appId, ['application' => $appRef, 'kind' => $kind, 'status' => $appStatus,
                'guardian_name' => $gName, 'guardian_email' => $gEmail, 'guardian_phone' => $gPhone, 'learner' => mam_id_evidence_person($learnerPersonId)],
                ['person_id' => $learnerPersonId, 'user_id' => $learnerUser['id'] ?? null, 'application_id' => $kind === 'app' ? $appId : null]);
        }
        return;
    }
    $gUser = mam_db_row('SELECT * FROM users WHERE LOWER(email) = ?', [$gNorm]);
    if ($gUser && $learnerUser && (int) $gUser['id'] === (int) $learnerUser['id']) return;     // same login: minor_on_guardian_email covers it
    if ($gUser && $learnerUser && mam_db_row('SELECT 1 FROM parent_links WHERE parent_id = ? AND student_id = ?', [(int) $gUser['id'], (int) $learnerUser['id']])) {
        $gp = mam_id_sync_user((int) $gUser['id'], 'backfill');
        if ($gp['person_id']) mam_id_add_contact($gp['person_id'], 'phone', $gPhone, $kind === 'app' ? 'applications' : 'summer_applications');
        return;
    }
    $ev = ['application' => $appRef, 'kind' => $kind, 'status' => $appStatus, 'guardian_name' => $gName, 'guardian_email' => $gNorm,
           'guardian_phone' => $gPhone, 'learner' => mam_id_evidence_person($learnerPersonId), 'learner_has_login' => (bool) $learnerUser];
    if ($gUser) {
        $gp = mam_id_sync_user((int) $gUser['id'], 'backfill');
        if ($gp['person_id'] && $gp['person_id'] !== $learnerPersonId) {
            mam_id_add_contact($gp['person_id'], 'phone', $gPhone, $kind === 'app' ? 'applications' : 'summer_applications');
            $gsId = mam_id_propose_guardianship($gp['person_id'], $learnerPersonId, 'guardian', 'backfill');
            $ev['guardian'] = mam_id_evidence_person($gp['person_id']);
            $ev['proposed_guardianship'] = $gsId;
            mam_id_review_open('guardian_account_unlinked', $kind . ':' . $appId, $ev,
                ['person_id' => $learnerPersonId, 'other_person_id' => $gp['person_id'], 'user_id' => $learnerUser['id'] ?? null, 'application_id' => $kind === 'app' ? $appId : null]);
        }
        return;
    }
    mam_id_review_open('guardian_text_unlinked', $kind . ':' . $appId, $ev,
        ['person_id' => $learnerPersonId, 'user_id' => $learnerUser['id'] ?? null, 'application_id' => $kind === 'app' ? $appId : null]);
}

/**
 * The copy itself. See the file header.
 *
 * @param array{mode?:string, actor?:?int} $opts
 * @return array{mode:string, before:array, after:array, delta:array, notes:array, run_id:int}
 */
function mam_id_copy(array $opts = []): array {
    $mode = ($opts['mode'] ?? 'report') === 'apply' ? 'apply' : 'report';
    $actor = isset($opts['actor']) && (int) $opts['actor'] > 0 ? (int) $opts['actor'] : null;
    $started = date('Y-m-d H:i:s');
    $notes = ['skipped_system' => 0, 'erased' => 0, 'role_mismatch' => 0, 'held_application' => 0, 'closed_application' => 0, 'placeholder_not_contact' => 0];
    $db = mam_db();
    $before = mam_id_copy_tallies();
    $db->beginTransaction();
    try {
        // 1 · Every users row: a person, an account with a username, contacts, memberships.
        foreach (mam_db_all('SELECT id, email, name, role, status, customer_id FROM users ORDER BY id') as $u) {
            $uid = (int) $u['id'];
            $r = mam_id_sync_user($uid, 'backfill');
            if ($r['skipped'] === 'system') { $notes['skipped_system']++; continue; }
            if (!$r['person_id']) continue;
            if (mam_email_is_placeholder((string) $u['email'])) $notes['placeholder_not_contact']++;
            $erased = mam_email_is_erased((string) $u['email']) || (string) $u['status'] === 'closed';
            if ($erased) { $notes['erased']++; continue; }      // the queue never shows erased data
            $roles = mam_user_roles($u);
            $inJoin = array_map(static fn($x) => (string) $x['role'], mam_db_all('SELECT role FROM user_roles WHERE user_id = ?', [$uid]));
            if ((string) $u['role'] !== '' && !in_array((string) $u['role'], $inJoin, true)) {
                $notes['role_mismatch']++;
                mam_log('info', 'identity_role_mismatch', ['user' => $uid, 'role' => (string) $u['role'], 'user_roles' => $inJoin]);
            }
            // A user whose name differs from its own customer: joined (the link is
            // explicit), and queued, because that is how a merged parent and child
            // looks in real data.
            if (!empty($u['customer_id'])) {
                $c = mam_db_row('SELECT first_name, last_name FROM customers WHERE id = ?', [(int) $u['customer_id']]);
                $cn = $c ? trim((string) $c['first_name'] . ' ' . (string) $c['last_name']) : '';
                if ($cn !== '' && trim((string) $u['name']) !== '' && mam_id_norm_name($cn) !== mam_id_norm_name((string) $u['name'])) {
                    mam_id_review_open('user_customer_name_differs', 'user:' . $uid, [
                        'account' => ['name' => (string) $u['name'], 'email' => (string) $u['email'], 'roles' => $roles],
                        'applicant' => mam_id_evidence_customer((int) $u['customer_id']),
                        'person' => mam_id_evidence_person($r['person_id']),
                    ], ['person_id' => $r['person_id'], 'user_id' => $uid, 'customer_id' => (int) $u['customer_id']]);
                }
            }
            if (in_array('student', $roles, true)) {
                $p = mam_db_row('SELECT dob FROM people WHERE id = ?', [$r['person_id']]);
                if ($p && empty($p['dob'])) {
                    mam_id_review_open('no_dob', 'person:' . $r['person_id'], ['person' => mam_id_evidence_person($r['person_id'])],
                        ['person_id' => $r['person_id'], 'user_id' => $uid]);
                }
            }
        }

        // 2 · Customers no account points at: an applicant is a person too. An
        //     account on the same address is NOT joined to it — it is queued.
        foreach (mam_db_all('SELECT c.* FROM customers c WHERE NOT EXISTS (SELECT 1 FROM users u WHERE u.customer_id = c.id) ORDER BY c.id') as $c) {
            $cid = (int) $c['id'];
            if (mam_email_is_erased((string) $c['email'])) { $notes['erased']++; continue; }
            $pid = mam_id_ref_person('customers', $cid);
            if (!$pid) {
                $pid = mam_id_person_create(trim((string) $c['first_name'] . ' ' . (string) $c['last_name']), (string) ($c['dob'] ?? ''), 'backfill',
                    (string) $c['first_name'], (string) $c['last_name']);
                mam_id_ref_map('customers', $cid, $pid);
            }
            mam_id_add_contact($pid, 'email', (string) $c['email'], 'customers');
            mam_id_add_contact($pid, 'phone', (string) ($c['phone'] ?? ''), 'customers');
            $mail = mam_id_norm_email((string) $c['email']);
            if ($mail === '') continue;
            $other = mam_db_row('SELECT id FROM users WHERE LOWER(email) = ? AND (customer_id IS NULL OR customer_id <> ?)', [$mail, $cid]);
            if ($other) {
                $op = mam_id_person_for_user((int) $other['id']);
                if ($op && $op !== $pid) {
                    mam_id_review_open('shared_email_unlinked', 'cust:' . $cid . ':user:' . (int) $other['id'], [
                        'applicant' => mam_id_evidence_person($pid), 'account' => mam_id_evidence_person($op)],
                        ['person_id' => $op, 'other_person_id' => $pid, 'user_id' => (int) $other['id'], 'customer_id' => $cid]);
                }
            }
        }

        // 3 · Applications: the learner is the application's customer. The
        //     guardian text is reconciled against accounts — proposed, never linked.
        foreach (mam_db_all('SELECT a.*, c.email AS c_email, c.dob AS c_dob FROM applications a LEFT JOIN customers c ON c.id = a.customer_id ORDER BY a.id') as $a) {
            $aid = (int) $a['id'];
            if (empty($a['customer_id'])) continue;
            if (!empty($a['identity_hold'])) { $notes['held_application']++; continue; }      // already with the office (Admissions)
            $lp = mam_id_ref_person('customers', (int) $a['customer_id']);
            if (!$lp) continue;
            mam_id_ref_map('applications', $aid, $lp, 'applicant');
            $lu = mam_id_customer_user((int) $a['customer_id']);
            $own = mam_id_norm_email((string) ($a['c_email'] ?? ''));
            $pe = mam_id_norm_email((string) ($a['parent_email'] ?? ''));
            $age = mam_age_from_dob((string) ($a['c_dob'] ?? '') ?: null);
            if ($pe !== '' && $own !== '' && $pe === $own) {
                if ($age === null || $age < MAM_ADULT_AGE) {
                    mam_id_review_open('minor_on_guardian_email', 'app:' . $aid, ['application' => (string) $a['reference'], 'status' => (string) $a['status'],
                        'guardian_name' => (string) ($a['parent_name'] ?? ''), 'guardian_email' => $pe, 'age' => $age, 'login' => mam_id_evidence_person($lp)],
                        ['person_id' => $lp, 'user_id' => $lu['id'] ?? null, 'customer_id' => (int) $a['customer_id'], 'application_id' => $aid]);
                }
                continue;
            }
            if (!$lu && in_array((string) $a['status'], ['cancelled', 'withdrawn', 'rejected'], true)) { $notes['closed_application']++; continue; }
            if ($pe !== '' || trim((string) ($a['parent_name'] ?? '')) !== '') {
                mam_id_copy_guardian_text('app', $aid, $lp, $lu, (string) ($a['parent_name'] ?? ''), (string) ($a['parent_email'] ?? ''),
                    (string) ($a['parent_phone'] ?? ''), (string) $a['status'], (string) $a['reference']);
            }
        }

        // 4 · Summer applications carry their own copy of the person. Matched to
        //     an existing person only on address AND name (date of birth agreeing
        //     where both are known); anything else is queued, not guessed.
        foreach (mam_db_all('SELECT * FROM summer_applications ORDER BY id') as $s) {
            $sid = (int) $s['id'];
            if (!empty($s['identity_hold'])) { $notes['held_application']++; continue; }
            $mail = mam_id_norm_email((string) $s['email']);
            $name = trim((string) $s['first_name'] . ' ' . (string) $s['last_name']);
            $dob = mam_id_date((string) ($s['dob'] ?? ''));
            $pid = mam_id_ref_person('summer_applications', $sid);
            if (!$pid && $mail !== '') {
                $holders = mam_db_all("SELECT DISTINCT p.id, p.full_name, p.dob FROM contact_points cp JOIN people p ON p.id = cp.person_id
                                        WHERE cp.kind = 'email' AND cp.value_norm = ? AND p.status = 'active'", [$mail]);
                $match = array_values(array_filter($holders, static fn($h) => mam_id_norm_name((string) $h['full_name']) === mam_id_norm_name($name)
                    && ($dob === null || empty($h['dob']) || substr((string) $h['dob'], 0, 10) === $dob)));
                if (count($match) === 1) {
                    $pid = (int) $match[0]['id'];
                    mam_id_ref_map('summer_applications', $sid, $pid, 'matched');
                } elseif ($holders) {
                    mam_id_review_open('shared_email_names', 'summer:' . $sid, [
                        'application' => (string) $s['reference'], 'status' => (string) $s['status'],
                        'submitted' => ['name' => $name, 'dob' => (string) ($dob ?? ''), 'email' => $mail, 'guardian' => trim((string) $s['guardian_name'] . ' ' . (string) $s['guardian_email'])],
                        'holders' => array_map(static fn($h) => mam_id_evidence_person((int) $h['id']), $holders)],
                        ['person_id' => (int) $holders[0]['id'], 'application_id' => null]);
                    continue;
                }
            }
            if (!$pid) {
                $pid = mam_id_person_create($name, $dob, 'backfill', (string) $s['first_name'], (string) $s['last_name']);
                mam_id_ref_map('summer_applications', $sid, $pid);
                mam_id_add_contact($pid, 'email', $mail, 'summer_applications');
                mam_id_add_contact($pid, 'phone', (string) ($s['phone'] ?? ''), 'summer_applications');
            }
            $ge = mam_id_norm_email((string) ($s['guardian_email'] ?? ''));
            $age = $dob !== null ? mam_age_from_dob($dob) : (isset($s['age_at_submission']) && $s['age_at_submission'] !== null ? (int) $s['age_at_submission'] : null);
            if ($ge !== '' && $ge === $mail) {
                if ($age === null || $age < MAM_ADULT_AGE) {
                    mam_id_review_open('minor_on_guardian_email', 'summer:' . $sid, ['application' => (string) $s['reference'], 'status' => (string) $s['status'],
                        'guardian_name' => (string) ($s['guardian_name'] ?? ''), 'guardian_email' => $ge, 'age' => $age, 'login' => mam_id_evidence_person($pid)],
                        ['person_id' => $pid, 'user_id' => mam_id_person_user($pid)['id'] ?? null]);
                }
                continue;
            }
            $lu = mam_id_person_user($pid);
            if (!$lu && in_array((string) $s['status'], ['rejected', 'withdrawn', 'cancelled'], true)) { $notes['closed_application']++; continue; }
            if ($ge !== '' || trim((string) ($s['guardian_name'] ?? '')) !== '') {
                mam_id_copy_guardian_text('summer', $sid, $pid, $lu, (string) ($s['guardian_name'] ?? ''), (string) ($s['guardian_email'] ?? ''),
                    (string) ($s['guardian_phone'] ?? ''), (string) $s['status'], (string) $s['reference']);
            }
        }

        // 5 · Every live guardian link becomes a guardianship (scope, payer, dates).
        foreach (mam_db_all('SELECT parent_id, student_id FROM parent_links ORDER BY id') as $l) {
            mam_id_sync_link((int) $l['parent_id'], (int) $l['student_id'], null, 'backfill');
        }
        // 6 · At 18 a guardianship goes to review.
        $notes['at_18'] = mam_id_guardianship_review_sweep();

        $after = mam_id_copy_tallies();
        if ($mode === 'apply') $db->commit(); else $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $delta = [];
    foreach ($after as $k => $v) $delta[$k] = $v - (int) ($before[$k] ?? 0);
    $runId = (int) mam_db_insert('identity_runs', ['mode' => $mode, 'counts' => json_encode(['before' => $before, 'after' => $after, 'delta' => $delta, 'notes' => $notes]),
        'run_by' => $actor, 'started_at' => $started, 'finished_at' => date('Y-m-d H:i:s')]);
    mam_audit('identity_copy', 'identity_run', $runId, ['mode' => $mode, 'delta' => array_filter($delta)]);
    return ['mode' => $mode, 'before' => $before, 'after' => $after, 'delta' => $delta, 'notes' => $notes, 'run_id' => $runId];
}

/** The job runner's step: honours the automation flag and the mode setting. */
function mam_id_copy_sweep(): ?array {
    if (function_exists('mam_automation_on') && !mam_automation_on('identity_copy')) return null;
    $mode = mam_id_copy_mode();
    if ($mode === 'off') return null;
    $r = mam_id_copy(['mode' => $mode]);
    mam_id_guardianship_review_sweep();
    return $r;
}

/* ── The queue, read ─────────────────────────────────────────────────────── */

/** Review items for the console, newest first, with their evidence decoded. */
function mam_id_review_list(string $status = 'open', ?string $reason = null, int $limit = 200): array {
    $status = in_array($status, ['open', 'decided', 'dismissed'], true) ? $status : 'open';
    $sql = 'SELECT r.*, u.name AS decided_by_name FROM identity_review r LEFT JOIN users u ON u.id = r.decided_by WHERE r.status = ?';
    $p = [$status];
    if ($reason !== null && isset(MAM_ID_REVIEW_REASONS[$reason])) { $sql .= ' AND r.reason = ?'; $p[] = $reason; }
    $rows = mam_db_all($sql . ' ORDER BY r.id DESC LIMIT ' . max(1, min(500, $limit)), $p);
    foreach ($rows as &$r) {
        $r['evidence'] = json_decode((string) ($r['evidence'] ?? ''), true) ?: [];
        $r['meta'] = MAM_ID_REVIEW_REASONS[(string) $r['reason']] ?? ['label' => (string) $r['reason'], 'ask' => '', 'decisions' => ['dismiss']];
    }
    unset($r);
    return $rows;
}

/* ── The queue, decided ──────────────────────────────────────────────────── */

/** Mark a person merged into another, by a reviewer. Moves the mappings and contacts; deletes nothing. */
function mam_id_merge_people(int $fromPerson, int $intoPerson, int $actorId): void {
    if ($fromPerson === $intoPerson || $fromPerson <= 0 || $intoPerson <= 0) return;
    if (mam_db_row('SELECT 1 FROM accounts WHERE person_id = ?', [$fromPerson])) throw new RuntimeException('both_have_logins');
    foreach (mam_db_all('SELECT kind, value FROM contact_points WHERE person_id = ?', [$fromPerson]) as $c) {
        mam_id_add_contact($intoPerson, (string) $c['kind'], (string) $c['value'], 'review_merge');
    }
    mam_db()->prepare('UPDATE identity_ref_map SET person_id = ?, relation = ?, decided_by = ? WHERE person_id = ?')->execute([$intoPerson, 'merged', $actorId ?: null, $fromPerson]);
    mam_db_update('people', ['status' => 'merged', 'merged_into' => $intoPerson, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $fromPerson]);
    mam_audit('identity_merge', 'person', $fromPerson, ['into' => $intoPerson, 'by' => $actorId]);
}

/**
 * Split one login holding a parent and a child (the reviewer's "parent and
 * child"). The existing login stays with the PARENT, who becomes the child's
 * guardian (parent_links + guardianship, so their portal shows the child). The
 * CHILD gets their own users row (a `@no-email.invalid` placeholder, a password
 * nobody knows), person, account and username — managed if under 13. Their
 * course enrolments move with them when the reviewer says so. Payments are
 * never moved: they stay with whoever paid.
 */
function mam_id_split_child(int $parentUserId, array $in, int $actorId): array {
    $parent = mam_db_row("SELECT * FROM users WHERE id = ? AND status = 'active'", [$parentUserId]);
    if (!$parent) throw new RuntimeException('account_not_found');
    $childName = trim((string) ($in['child_name'] ?? ''));
    $childDob = mam_id_date((string) ($in['child_dob'] ?? ''));
    if ($childName === '' || mb_strlen($childName) > 120) throw new RuntimeException('child_name_required');
    if ($childDob === null || $childDob > date('Y-m-d')) throw new RuntimeException('child_dob_required');
    $parentEmail = mam_id_norm_email((string) $parent['email']);
    if ($parentEmail === '') throw new RuntimeException('parent_has_no_email');
    $parts = preg_split('/\s+/u', $childName) ?: [$childName];
    $first = (string) array_shift($parts); $last = implode(' ', $parts);
    $placeholder = mam_learner_placeholder_email($parentEmail, $first, $last, $childDob);
    $existing = mam_db_row('SELECT id FROM users WHERE email = ?', [$placeholder]);
    $childId = $existing ? (int) $existing['id'] : (int) mam_db_insert('users', [
        'email' => $placeholder, 'password_hash' => mam_auth_unusable_password(), 'role' => 'student',
        'name' => $childName, 'status' => 'active', 'must_change_password' => 0,
    ]);
    mam_user_ensure_role($childId, 'student');
    if (!$existing) mam_audit('identity_split_child', 'user', $childId, ['from' => $parentUserId, 'by' => $actorId]);
    $sync = mam_id_sync_user($childId, 'review_split');
    mam_db_update('people', ['dob' => $childDob, 'given_name' => $first ?: null, 'family_name' => $last ?: null, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $sync['person_id']]);
    $sync = mam_id_sync_user($childId, 'review_split');      // managed recomputed from the date of birth
    if (!empty($in['share_email'])) {
        mam_db_update('accounts', ['login_email' => $parentEmail, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $sync['account_id']]);
    }
    $moved = [];
    if (!empty($in['move_enrolments'])) {
        foreach (mam_db_all('SELECT id FROM course_enrollments WHERE student_id = ?', [$parentUserId]) as $e) $moved[] = (int) $e['id'];
        if ($moved) {
            mam_db()->prepare('UPDATE course_enrollments SET student_id = ? WHERE student_id = ?')->execute([$childId, $parentUserId]);
            mam_audit('identity_split_enrolments', 'user', $childId, ['enrolments' => $moved, 'from' => $parentUserId, 'by' => $actorId]);
        }
    }
    mam_parent_link($parentEmail, $childId, 'parent', $actorId);    // dual-writes the guardianship
    return ['child_user_id' => $childId, 'username' => $sync['username'], 'managed' => mam_id_is_managed($childId), 'moved' => $moved];
}

/**
 * Apply a reviewer's decision to one queue item. Throws RuntimeException with a
 * code mam_id_review_refusal() turns into a sentence. Every outcome is audited.
 */
function mam_id_review_decide(int $id, string $decision, array $in, int $actorId): array {
    $r = mam_db_row('SELECT * FROM identity_review WHERE id = ?', [$id]);
    if (!$r) throw new RuntimeException('not_found');
    if ((string) $r['status'] !== 'open') throw new RuntimeException('already_decided');
    $meta = MAM_ID_REVIEW_REASONS[(string) $r['reason']] ?? null;
    if (!$meta || !in_array($decision, $meta['decisions'], true)) throw new RuntimeException('bad_decision');
    $note = trim((string) ($in['note'] ?? ''));
    if (in_array($decision, ['dismiss', 'unrelated', 'continue', 'end'], true) && mb_strlen($note) < 3) throw new RuntimeException('note_required');
    $ev = json_decode((string) ($r['evidence'] ?? ''), true) ?: [];
    $person = (int) ($r['person_id'] ?? 0); $other = (int) ($r['other_person_id'] ?? 0);
    $userId = (int) ($r['user_id'] ?? 0);
    $result = [];
    $db = mam_db();
    $db->beginTransaction();
    try {
        switch ($decision) {
            case 'dismiss':
                break;
            case 'same':
                if ($r['reason'] === 'shared_email_unlinked' && $person && $other) mam_id_merge_people($other, $person, $actorId);
                if ($r['reason'] === 'shared_email_names' && $person && preg_match('/^summer:(\d+)$/', substr((string) $r['subject_key'], strlen('shared_email_names:')), $m)) {
                    mam_id_ref_map('summer_applications', (int) $m[1], $person, 'decided', $actorId);
                }
                break;
            case 'unrelated':
                if ($r['reason'] === 'user_customer_name_differs' && !empty($r['customer_id'])) {
                    // The applicant record is somebody else: give it its own person.
                    $c = mam_db_row('SELECT * FROM customers WHERE id = ?', [(int) $r['customer_id']]);
                    if ($c) {
                        $np = mam_id_person_create(trim((string) $c['first_name'] . ' ' . (string) $c['last_name']), (string) ($c['dob'] ?? ''), 'review_unrelated', (string) $c['first_name'], (string) $c['last_name']);
                        $db->prepare("UPDATE identity_ref_map SET person_id = ?, relation = 'decided', decided_by = ? WHERE old_table = 'customers' AND old_id = ?")->execute([$np, $actorId ?: null, (int) $c['id']]);
                        mam_id_add_contact($np, 'phone', (string) ($c['phone'] ?? ''), 'customers');
                        $result['person_id'] = $np;
                    }
                }
                if ($r['reason'] === 'shared_email_names' && preg_match('/^summer:(\d+)$/', substr((string) $r['subject_key'], strlen('shared_email_names:')), $m)) {
                    $s = mam_db_row('SELECT * FROM summer_applications WHERE id = ?', [(int) $m[1]]);
                    if ($s && !mam_id_ref_person('summer_applications', (int) $s['id'])) {
                        $np = mam_id_person_create(trim((string) $s['first_name'] . ' ' . (string) $s['last_name']), (string) ($s['dob'] ?? ''), 'review_unrelated', (string) $s['first_name'], (string) $s['last_name']);
                        mam_id_ref_map('summer_applications', (int) $s['id'], $np, 'decided', $actorId);
                        mam_id_add_contact($np, 'email', (string) $s['email'], 'summer_applications');
                        $result['person_id'] = $np;
                    }
                }
                break;
            case 'parent_child':
                if (in_array($r['reason'], ['guardian_account_unlinked', 'guardian_text_unlinked'], true)) {
                    $learnerUser = $userId ?: (int) (mam_id_person_user($person)['id'] ?? 0);
                    if (!$learnerUser) throw new RuntimeException('learner_has_no_login');
                    $gEmail = mam_id_norm_email((string) ($ev['guardian_email'] ?? ($in['guardian_email'] ?? '')));
                    if ($gEmail === '') throw new RuntimeException('guardian_email_required');
                    $link = mam_parent_link($gEmail, $learnerUser, 'guardian', $actorId);
                    $gName = trim((string) ($ev['guardian_name'] ?? ''));
                    if (!empty($link['account_created']) && $gName !== '') mam_db_update('users', ['name' => $gName], ['id' => (int) $link['parent_id']]);
                    $result = ['parent_id' => (int) $link['parent_id'], 'account_created' => !empty($link['account_created'])];
                } elseif ($r['reason'] === 'shared_email_unlinked') {
                    // The account holder is the parent of the applicant on the same
                    // address: a guardianship between the two people. The applicant
                    // has no login of their own yet; enrolment makes it (and the
                    // admissions identity hold stops it landing in the parent's).
                    if (!$person || !$other) throw new RuntimeException('not_found');
                    mam_id_add_membership($person, 'guardian', 'review_split');
                    mam_id_add_membership($other, 'learner', 'review_split');
                    $gs = mam_id_propose_guardianship($person, $other, 'parent', 'review_split');
                    $odob = (string) (mam_db_row('SELECT dob FROM people WHERE id = ?', [$other])['dob'] ?? '');
                    if ($gs) mam_db_update('guardianships', ['status' => 'active', 'review_on' => mam_id_adult_on($odob), 'created_by' => $actorId ?: null, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $gs]);
                    $result = ['person_id' => $other, 'guardianship_id' => $gs];
                } elseif ($r['reason'] === 'shared_email_names') {
                    // The summer applicant is the child of the person holding the address.
                    if (!preg_match('/^summer:(\d+)$/', substr((string) $r['subject_key'], strlen('shared_email_names:')), $m)) throw new RuntimeException('bad_decision');
                    $s = mam_db_row('SELECT * FROM summer_applications WHERE id = ?', [(int) $m[1]]);
                    if (!$s || !$person) throw new RuntimeException('not_found');
                    $cp = mam_id_ref_person('summer_applications', (int) $s['id']);
                    if (!$cp) {
                        $cp = mam_id_person_create(trim((string) $s['first_name'] . ' ' . (string) $s['last_name']), (string) ($s['dob'] ?? ''), 'review_split', (string) $s['first_name'], (string) $s['last_name']);
                        mam_id_ref_map('summer_applications', (int) $s['id'], $cp, 'decided', $actorId);
                    }
                    mam_id_add_membership($person, 'guardian', 'review_split');
                    mam_id_add_membership($cp, 'learner', 'review_split');
                    $gs = mam_id_propose_guardianship($person, $cp, 'parent', 'review_split');
                    if ($gs) mam_db_update('guardianships', ['status' => 'active', 'review_on' => mam_id_adult_on((string) ($s['dob'] ?? '')), 'created_by' => $actorId ?: null, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $gs]);
                    $result = ['person_id' => $cp, 'guardianship_id' => $gs];
                } else {
                    // One login holding a parent and a child: split it.
                    if (!$userId) throw new RuntimeException('no_login_to_split');
                    $result = mam_id_split_child($userId, $in, $actorId);
                    // The applicant record (and its applications) is the child's:
                    // it moves to the child's person. Payments are not touched.
                    $custId = (int) ($r['customer_id'] ?? 0);
                    $childPerson = mam_id_person_for_user((int) $result['child_user_id']);
                    if ($custId && $childPerson) {
                        $db->prepare("UPDATE identity_ref_map SET person_id = ?, relation = 'decided', decided_by = ? WHERE old_table = 'customers' AND old_id = ?")->execute([$childPerson, $actorId ?: null, $custId]);
                        $db->prepare("UPDATE identity_ref_map SET person_id = ?, relation = 'decided', decided_by = ? WHERE old_table = 'applications' AND old_id IN (SELECT id FROM applications WHERE customer_id = ?)")->execute([$childPerson, $actorId ?: null, $custId]);
                    }
                }
                break;
            case 'set_dob':
                $dob = mam_id_date((string) ($in['dob'] ?? ''));
                if ($dob === null || $dob > date('Y-m-d')) throw new RuntimeException('dob_required');
                if (!$person) throw new RuntimeException('not_found');
                mam_db_update('people', ['dob' => $dob, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $person]);
                $acc = mam_db_row('SELECT user_id FROM accounts WHERE person_id = ? AND user_id IS NOT NULL', [$person]);
                if ($acc) {
                    mam_id_sync_user((int) $acc['user_id'], 'review');
                    foreach (mam_db_all('SELECT parent_id FROM parent_links WHERE student_id = ?', [(int) $acc['user_id']]) as $pl) {
                        mam_id_sync_link((int) $pl['parent_id'], (int) $acc['user_id'], $actorId, 'review');
                    }
                }
                $result = ['dob' => $dob, 'managed' => $acc ? mam_id_is_managed((int) $acc['user_id']) : false];
                break;
            case 'continue':
            case 'end':
                $gsId = (int) ($ev['guardianship_id'] ?? 0);
                $gs = $gsId ? mam_db_row('SELECT * FROM guardianships WHERE id = ?', [$gsId]) : null;
                if (!$gs) throw new RuntimeException('not_found');
                if ($decision === 'continue') {
                    mam_db_update('guardianships', ['status' => 'active', 'review_on' => null, 'consent_note' => date('Y-m-d') . ': ' . $note, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $gsId]);
                } else {
                    mam_db_update('guardianships', ['status' => 'ended', 'ends_on' => date('Y-m-d'), 'ended_reason' => 'adult_review', 'updated_at' => date('Y-m-d H:i:s')], ['id' => $gsId]);
                    // Ending it ends the access it gave: the parent_links row goes.
                    $gu = mam_id_person_user((int) $gs['guardian_person_id']);
                    $lu = mam_id_person_user((int) $gs['learner_person_id']);
                    if ($gu && $lu) mam_parent_unlink((int) $gu['id'], (int) $lu['id']);
                }
                mam_audit('guardianship_' . $decision, 'guardianship', $gsId, ['by' => $actorId, 'note' => $note]);
                break;
        }
        $st = $db->prepare("UPDATE identity_review SET status = ?, decision = ?, decision_note = ?, decided_by = ?, decided_at = ?, updated_at = ? WHERE id = ? AND status = 'open'");
        $now = date('Y-m-d H:i:s');
        $st->execute([$decision === 'dismiss' ? 'dismissed' : 'decided', $decision,
            trim($note . ($result ? ' ' . json_encode($result, JSON_UNESCAPED_SLASHES) : '')) ?: null, $actorId ?: null, $now, $now, $id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('already_decided');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    mam_audit('identity_review_decide', 'identity_review', $id, ['reason' => (string) $r['reason'], 'decision' => $decision, 'result' => $result, 'by' => $actorId]);
    return $result + ['decision' => $decision];
}

/** The sentence a reviewer reads when a decision was refused. */
function mam_id_review_refusal(string $code): string {
    return [
        'not_found' => 'That review item no longer exists.',
        'already_decided' => 'Somebody has already decided this one. Nothing was changed.',
        'bad_decision' => 'That decision does not apply to this kind of item.',
        'note_required' => 'Write a short note saying why (it is kept with the decision).',
        'child_name_required' => 'Give the child’s full name.',
        'child_dob_required' => 'Give the child’s date of birth (not in the future).',
        'parent_has_no_email' => 'The account to split has no real email, so the parent could not keep it.',
        'account_not_found' => 'That account is not active.',
        'no_login_to_split' => 'There is no login to split on this item.',
        'learner_has_no_login' => 'The learner has no account yet. The guardian is linked when they are enrolled.',
        'guardian_email_required' => 'A guardian email is needed to make the link.',
        'dob_required' => 'Give a date of birth that is not in the future.',
        'both_have_logins' => 'Both records sign in. Two logins are not merged here; ask the technical lead.',
        'same_as_student' => 'A learner cannot be their own guardian.',
    ][$code] ?? 'The decision was not saved.';
}
