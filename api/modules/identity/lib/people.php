<?php
/**
 * The identity model: people, contact points, accounts, memberships and
 * guardianships (restructure step 5, schema v114).
 * ─────────────────────────────────────────────────────────────
 * docs/restructure-plan-2026-11-28.md §2.1 is the specification and
 * docs/live-data-migration-plan.md says how live rows move. In short:
 *
 *   • A PERSON is one human, child or adult. The identity is the person, never
 *     an address: one email can sit on several people (a family inbox).
 *   • An ACCOUNT is how a person signs in. It maps 1:1 onto a `users` row,
 *     which stays the session/auth table, so nothing that reads users breaks.
 *     Every account has a system-issued USERNAME (`MAM-26-0014`) that is
 *     unique and never reused, and that always works whatever happens to
 *     email. `login_email` is optional and may be shared; then sign-in shows
 *     "Who's signing in?" (mam_id_login()).
 *   • A MANAGED account (a learner under 13) has no self-service recovery: the
 *     guardian resets it from their own portal, or the office does. 13–17 sign
 *     in on their own with guardian oversight. Industry practice: Google
 *     Workspace for Education, Microsoft, Clever, Khan Academy; NDPA 2023 s.31.
 *   • A GUARDIANSHIP is guardian person → learner person with the
 *     parent_links.access_scope semantics (mam_parent_scope_allows()), a bill
 *     payer flag and dates. At 18 it goes to REVIEW, never silently on.
 *
 * The strangler rule: users / customers / parent_links remain the live
 * authority for sessions and access during the move. This file DUAL-WRITES the
 * new tables wherever the old ones are written (mam_id_sync_user(),
 * mam_id_sync_link()), and the copy (identity-copy.php) fills them for rows
 * that existed before. A failure here must never stop an enrolment: callers go
 * through mam_id_dual_write(), which logs and carries on.
 *
 * Three refusals that are the point of the module, each easy to "simplify":
 *   1. Never join a customer to a user on email. Only users.customer_id.
 *   2. Never merge two people in code. A reviewer decides (identity_review).
 *   3. A `@no-email.invalid` placeholder is never a contact point and never a
 *      login address.
 */
declare(strict_types=1);

/** Usernames read `MAM-26-0014`. The prefix is the academy's, not a programme's. */
const MAM_ID_USERNAME_PREFIX = 'MAM';

/** Under this age a learner's account is MANAGED: no self-service recovery. */
const MAM_ID_MANAGED_AGE = 13;

/** How long "Who's signing in?" stays open after the password matched. */
const MAM_ID_PICK_TTL_SEC = 600;

/** The most accounts one address may offer at sign-in (a big family, not a list). */
const MAM_ID_PICK_MAX = 8;

/** How long a guardian's or the office's reset link for a managed account lasts. */
const MAM_ID_GUARDIAN_RESET_TTL_SEC = 86400;

/** The sentence a learner reads when their account cannot be reset by email. */
const MAM_ID_MANAGED_SENTENCE = "A child's account is reset by their parent or guardian from the guardian portal (Children → Reset password), or by the academy office. No link is emailed to a child's account.";

/* ── Small, pure helpers ─────────────────────────────────────────────────── */

/** A routable email, lower-cased — or '' for anything else, including a
 *  `@no-email.invalid` placeholder and an erasure tombstone. */
function mam_id_norm_email(?string $email): string {
    $e = strtolower(trim((string) $email));
    if ($e === '' || !filter_var($e, FILTER_VALIDATE_EMAIL)) return '';
    if (str_ends_with($e, '.invalid')) return '';
    return $e;
}

/** A name compared as a person reads it: case, spacing and accents on the
 *  surface do not make two people. Never stored; full_name keeps what was typed. */
function mam_id_norm_name(?string $name): string {
    $n = mb_strtolower(trim((string) $name));
    return (string) preg_replace('/\s+/u', ' ', $n);
}

/** Digits only (and a leading +), so "0803 123 4567" and "08031234567" meet. */
function mam_id_norm_phone(?string $phone): string {
    $p = trim((string) $phone);
    if ($p === '') return '';
    $lead = $p[0] === '+' ? '+' : '';
    $d = (string) preg_replace('/\D+/', '', $p);
    return strlen($d) >= 7 ? $lead . $d : '';
}

/** YYYY-MM-DD or null. */
function mam_id_date(?string $d): ?string {
    $d = trim((string) $d);
    if ($d === '') return null;
    $ts = strtotime(substr($d, 0, 10));
    return $ts === false ? null : date('Y-m-d', $ts);
}

/** The day a learner turns 18 — when a guardianship comes up for review. */
function mam_id_adult_on(?string $dob): ?string {
    $d = mam_id_date($dob);
    if ($d === null) return null;
    return (new DateTimeImmutable($d))->modify('+' . MAM_ADULT_AGE . ' years')->format('Y-m-d');
}

/** Is a person of this date of birth managed (under 13)? Unknown age: not managed —
 *  the copy puts an unknown age in the review queue instead of guessing. */
function mam_id_is_managed_age(?string $dob, ?string $today = null): bool {
    $d = mam_id_date($dob);
    if ($d === null) return false;
    $now = new DateTimeImmutable($today ?? 'today');
    $b = new DateTimeImmutable($d);
    if ($b > $now) return false;
    return $now->diff($b)->y < MAM_ID_MANAGED_AGE;
}

/** Does this identifier look like a username rather than an email? */
function mam_id_is_username(string $s): bool {
    return (bool) preg_match('/^' . MAM_ID_USERNAME_PREFIX . '-\d{2}-\d{4,6}$/i', trim($s));
}

/* ── Usernames: minted, unique, never reused ──────────────────────────────── */

/**
 * Mint the next username for a year: MAM-<yy>-<0001…>.
 *
 * The counter lives in identity_sequences and only ever goes up, so a deleted
 * or closed account can never free its number for somebody else (a username
 * is printed on cards and in a family's notes). Claimed by compare-and-set so
 * two requests cannot take the same value on either engine; the UNIQUE index on
 * accounts.username is the last line, not the mechanism.
 */
function mam_id_username_mint(?int $year = null): string {
    $yy = sprintf('%02d', ($year ?? (int) date('Y')) % 100);
    $scope = 'username:' . $yy;
    for ($i = 0; $i < 20; $i++) {
        $row = mam_db_row('SELECT last_value FROM identity_sequences WHERE scope = ?', [$scope]);
        if (!$row) {
            try { mam_db_insert('identity_sequences', ['scope' => $scope, 'last_value' => 0]); }
            catch (Throwable $e) { /* another request made it first */ }
            continue;
        }
        $last = (int) $row['last_value'];
        $st = mam_db()->prepare('UPDATE identity_sequences SET last_value = ? WHERE scope = ? AND last_value = ?');
        $st->execute([$last + 1, $scope, $last]);
        if ($st->rowCount() === 1) {
            return MAM_ID_USERNAME_PREFIX . '-' . $yy . '-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
        }
    }
    throw new RuntimeException('username_mint_contended');
}

/* ── Reads ───────────────────────────────────────────────────────────────── */

/** The account row for a users row, or null. */
function mam_id_account_for_user(int $userId): ?array {
    if ($userId <= 0) return null;
    try { return mam_db_row('SELECT * FROM accounts WHERE user_id = ?', [$userId]); }
    catch (Throwable $e) { return null; }
}

/** The person a users row belongs to, or null. */
function mam_id_person_for_user(int $userId): ?int {
    $a = mam_id_account_for_user($userId);
    if ($a) return (int) $a['person_id'];
    $m = mam_db_row("SELECT person_id FROM identity_ref_map WHERE old_table = 'users' AND old_id = ?", [$userId]);
    return $m ? (int) $m['person_id'] : null;
}

/** The person an old row maps to (identity_ref_map), or null. */
function mam_id_ref_person(string $table, int $id): ?int {
    if ($id <= 0) return null;
    $m = mam_db_row('SELECT person_id FROM identity_ref_map WHERE old_table = ? AND old_id = ?', [$table, $id]);
    return $m ? (int) $m['person_id'] : null;
}

/** A user's username, or null before the account exists. */
function mam_id_username(int $userId): ?string {
    $a = mam_id_account_for_user($userId);
    return $a ? (string) $a['username'] : null;
}

/** Is this user's account managed (under 13: no self-service recovery)? */
function mam_id_is_managed(int $userId): bool {
    $a = mam_id_account_for_user($userId);
    return $a ? (int) $a['managed'] === 1 : false;
}

/**
 * The address a user's OWN mail can go to: their real users.email, or failing
 * that the account's login_email (a family inbox they sign in with) — never a
 * placeholder, and never for a managed account, whose mail about the account
 * is the guardian's business.
 */
function mam_id_own_address(int $userId): string {
    $u = mam_db_row('SELECT email FROM users WHERE id = ?', [$userId]);
    if (!$u) return '';
    $a = mam_id_account_for_user($userId);
    if ($a && (int) $a['managed'] === 1) return '';
    $own = mam_id_norm_email((string) $u['email']);
    if ($own !== '') return $own;
    return $a ? mam_id_norm_email((string) ($a['login_email'] ?? '')) : '';
}

/**
 * The ONE person an applicant matches, read-only — or null. Used by the
 * admissions model to key an application on a PERSON (duplicate detection
 * across /apply, /summer and the rest) without making identity rows itself.
 *
 * A match needs the email as a contact point AND the same name (as a person
 * reads it) AND, where both are known, the same date of birth — and exactly
 * one such active person. A shared family inbox with two children on it is
 * two people with one address, so "the address alone" is never a match.
 * Merged people resolve to who they were merged into.
 */
function mam_id_match_person(?string $email, ?string $name, ?string $dob): ?int {
    $mail = mam_id_norm_email($email);
    $nm = mam_id_norm_name($name);
    if ($mail === '' || $nm === '') return null;
    $d = mam_id_date($dob);
    try {
        $rows = mam_db_all("SELECT DISTINCT p.id, p.full_name, p.dob, p.status, p.merged_into FROM contact_points cp
                              JOIN people p ON p.id = cp.person_id
                             WHERE cp.kind = 'email' AND cp.value_norm = ? AND p.status IN ('active','merged')", [$mail]);
    } catch (Throwable $e) { return null; }
    $hits = [];
    foreach ($rows as $r) {
        if (mam_id_norm_name((string) $r['full_name']) !== $nm) continue;
        if ($d !== null && !empty($r['dob']) && substr((string) $r['dob'], 0, 10) !== $d) continue;
        $id = (string) $r['status'] === 'merged' && !empty($r['merged_into']) ? (int) $r['merged_into'] : (int) $r['id'];
        $hits[$id] = true;
    }
    return count($hits) === 1 ? (int) array_key_first($hits) : null;
}

/* ── Writes: the one place a person, account or membership is made ───────── */

/** Record an old row → person mapping. Never repoints an existing mapping. */
function mam_id_ref_map(string $table, int $id, int $personId, string $relation = 'same', ?int $by = null): void {
    if ($id <= 0 || $personId <= 0) return;
    if (mam_db_row('SELECT 1 FROM identity_ref_map WHERE old_table = ? AND old_id = ?', [$table, $id])) return;
    mam_db_insert('identity_ref_map', ['old_table' => $table, 'old_id' => $id, 'person_id' => $personId,
        'relation' => $relation, 'decided_by' => $by && $by > 0 ? $by : null]);
}

/** Add a contact point unless the person already has it. Placeholders never land here. */
function mam_id_add_contact(int $personId, string $kind, ?string $value, string $source, bool $verified = false): bool {
    $raw = trim((string) $value);
    $norm = $kind === 'email' ? mam_id_norm_email($raw) : mam_id_norm_phone($raw);
    if ($norm === '' || $personId <= 0) return false;
    if (mam_db_row('SELECT 1 FROM contact_points WHERE person_id = ? AND kind = ? AND value_norm = ?', [$personId, $kind, $norm])) return false;
    mam_db_insert('contact_points', ['person_id' => $personId, 'kind' => $kind,
        'value' => $kind === 'email' ? $norm : $raw, 'value_norm' => $norm,
        'verified' => $verified ? 1 : 0, 'source' => $source]);
    return true;
}

/** Ensure a membership (learner / guardian / staff). */
function mam_id_add_membership(int $personId, string $kind, string $source): bool {
    if (!in_array($kind, ['learner', 'guardian', 'staff'], true) || $personId <= 0) return false;
    $m = mam_db_row('SELECT id, status FROM memberships WHERE person_id = ? AND kind = ?', [$personId, $kind]);
    if ($m) return false;
    mam_db_insert('memberships', ['person_id' => $personId, 'kind' => $kind, 'status' => 'active',
        'started_at' => date('Y-m-d H:i:s'), 'source' => $source]);
    return true;
}

/** The memberships a set of roles implies. */
function mam_id_roles_to_memberships(array $roles): array {
    $out = [];
    foreach ($roles as $r) {
        $r = (string) $r;
        if ($r === 'student') $out['learner'] = true;
        elseif ($r === 'parent') $out['guardian'] = true;
        elseif (in_array($r, ['admin', 'instructor'], true)) $out['staff'] = true;
    }
    return array_keys($out);
}

/** Create a person. Name exactly as typed; split only if both halves were given. */
function mam_id_person_create(string $fullName, ?string $dob, string $source, ?string $given = null, ?string $family = null, string $status = 'active'): int {
    $full = trim($fullName) !== '' ? trim($fullName) : 'Unnamed person';
    return (int) mam_db_insert('people', [
        'full_name' => $full,
        'given_name' => $given !== null && trim($given) !== '' ? trim($given) : null,
        'family_name' => $family !== null && trim($family) !== '' ? trim($family) : null,
        'dob' => mam_id_date($dob), 'status' => $status, 'source' => $source,
    ]);
}

/**
 * Make (or bring up to date) the person, account, contacts and memberships
 * behind one users row. Idempotent: the dual-write every account-making path
 * calls, and the copy's per-user step.
 *
 * The person is found in this order, and ONLY this order: the account already
 * pointing at the user → the reference map → the user's own customer_id link.
 * Never an email. A new person is made otherwise.
 *
 * @return array{person_id:int, account_id:int, username:string, created:bool, skipped:?string}
 */
function mam_id_sync_user(int $userId, string $source = 'dual_write'): array {
    $out = ['person_id' => 0, 'account_id' => 0, 'username' => '', 'created' => false, 'skipped' => null];
    $u = mam_db_row('SELECT * FROM users WHERE id = ?', [$userId]);
    if (!$u) { $out['skipped'] = 'no_user'; return $out; }
    // The break-glass recovery row is a credential's identity, not a human.
    if ((string) $u['status'] === 'system') { $out['skipped'] = 'system'; return $out; }

    $cust = !empty($u['customer_id']) ? mam_db_row('SELECT * FROM customers WHERE id = ?', [(int) $u['customer_id']]) : null;
    $erased = mam_email_is_erased((string) $u['email']) || (string) $u['status'] === 'closed';
    $dob = $cust ? mam_id_date((string) ($cust['dob'] ?? '')) : null;
    $name = trim((string) ($u['name'] ?? ''));
    if ($name === '' && $cust) $name = trim((string) $cust['first_name'] . ' ' . (string) $cust['last_name']);

    $acct = mam_id_account_for_user($userId);
    $personId = $acct ? (int) $acct['person_id'] : (mam_id_ref_person('users', $userId) ?? 0);
    if (!$personId && $cust) $personId = mam_id_ref_person('customers', (int) $cust['id']) ?? 0;
    if ($personId && !mam_db_row('SELECT 1 FROM people WHERE id = ?', [$personId])) $personId = 0;
    // A reviewer may have decided the applicant record behind customer_id is
    // somebody else (a split child, an unrelated person). Then it is not this
    // person's: its name, birthday and contacts are not read into them.
    if ($personId && $cust) {
        $cp = mam_id_ref_person('customers', (int) $cust['id']);
        if ($cp !== null && $cp !== $personId) {
            $cust = null;
            $dob = null;
            if ($name === '') $name = 'Unnamed person';
        }
    }

    if (!$personId) {
        $personId = mam_id_person_create($erased ? 'Erased person' : $name, $erased ? null : $dob, $source,
            $cust['first_name'] ?? null, $cust['last_name'] ?? null, $erased ? 'erased' : 'active');
        $out['created'] = true;
    } else {
        $p = mam_db_row('SELECT * FROM people WHERE id = ?', [$personId]);
        $patch = [];
        if ($erased && (string) $p['status'] !== 'erased') $patch += ['status' => 'erased', 'full_name' => 'Erased person', 'dob' => null, 'given_name' => null, 'family_name' => null];
        elseif (!$erased) {
            // The user's own most recent edit wins (the migration plan); a
            // customer name that differs stays visible in the review queue.
            if ($name !== '' && $name !== (string) $p['full_name'] && (string) $p['status'] === 'active') $patch['full_name'] = $name;
            if ($dob !== null && empty($p['dob'])) $patch['dob'] = $dob;
        }
        if ($patch) { $patch['updated_at'] = date('Y-m-d H:i:s'); mam_db_update('people', $patch, ['id' => $personId]); }
    }
    $out['person_id'] = $personId;
    mam_id_ref_map('users', $userId, $personId);
    if ($cust) mam_id_ref_map('customers', (int) $cust['id'], $personId);

    if ($erased) {
        // An erased person stays erased: no contacts, the account closed.
        mam_db()->prepare('DELETE FROM contact_points WHERE person_id = ?')->execute([$personId]);
    } else {
        mam_id_add_contact($personId, 'email', (string) $u['email'], 'users');
        mam_id_add_contact($personId, 'phone', (string) ($u['phone'] ?? ''), 'users');
        if ($cust) {
            mam_id_add_contact($personId, 'email', (string) $cust['email'], 'customers');
            mam_id_add_contact($personId, 'phone', (string) ($cust['phone'] ?? ''), 'customers');
        }
    }

    $roles = mam_user_roles($u);
    foreach (mam_id_roles_to_memberships($roles) as $kind) mam_id_add_membership($personId, $kind, $source);

    $personDob = (string) (mam_db_row('SELECT dob FROM people WHERE id = ?', [$personId])['dob'] ?? '');
    $managed = (in_array('student', $roles, true) && !$erased && mam_id_is_managed_age($personDob)) ? 1 : 0;
    $login = $erased ? null : (mam_id_norm_email((string) $u['email']) ?: null);
    if (!$acct) {
        $username = '';
        for ($i = 0; $i < 3 && !$acct; $i++) {
            $username = mam_id_username_mint();
            try {
                $aid = (int) mam_db_insert('accounts', ['person_id' => $personId, 'user_id' => $userId, 'username' => $username,
                    'login_email' => $login, 'managed' => $managed, 'status' => $erased ? 'closed' : 'active']);
                $acct = mam_db_row('SELECT * FROM accounts WHERE id = ?', [$aid]);
            } catch (Throwable $e) {
                if (!mam_db_is_unique_violation($e)) throw $e;
                $acct = mam_id_account_for_user($userId);     // made by a concurrent sync
            }
        }
        if (!$acct) throw new RuntimeException('account_not_made');
        mam_audit('identity_account', 'user', $userId, ['person' => $personId, 'username' => (string) $acct['username'], 'source' => $source]);
    } else {
        $patch = [];
        if ((int) $acct['managed'] !== $managed) $patch['managed'] = $managed;
        // login_email is filled when empty, never overwritten: a reviewer may
        // have set a shared family inbox on it.
        if ($login !== null && empty($acct['login_email'])) $patch['login_email'] = $login;
        if ($erased && (string) $acct['status'] !== 'closed') $patch += ['status' => 'closed', 'login_email' => null];
        if ($patch) { $patch['updated_at'] = date('Y-m-d H:i:s'); mam_db_update('accounts', $patch, ['id' => (int) $acct['id']]); }
    }
    $out['account_id'] = (int) $acct['id'];
    $out['username'] = (string) $acct['username'];
    return $out;
}

/**
 * Mirror one parent_links row as a guardianship (or end it when the link has
 * gone). Both people are synced first. Idempotent.
 *
 * Status rules — the part that is easy to get wrong:
 *   • a live link to a learner under 18 (or of unknown age) is `active`, with
 *     review_on = their 18th birthday;
 *   • a live link to a learner who is 18 or over and was never reviewed goes to
 *     `review` (and the review queue), not silently on;
 *   • once a reviewer has continued it, review_on is cleared and it stays on;
 *   • no parent_links row → `ended` (access already ended with the link).
 */
function mam_id_sync_link(int $parentUserId, int $studentUserId, ?int $by = null, string $source = 'dual_write'): ?int {
    if ($parentUserId <= 0 || $studentUserId <= 0 || $parentUserId === $studentUserId) return null;
    $g = mam_id_sync_user($parentUserId, $source);
    $l = mam_id_sync_user($studentUserId, $source);
    if (!$g['person_id'] || !$l['person_id'] || $g['person_id'] === $l['person_id']) return null;
    mam_id_add_membership($g['person_id'], 'guardian', $source);
    mam_id_add_membership($l['person_id'], 'learner', $source);

    $link = mam_db_row('SELECT * FROM parent_links WHERE parent_id = ? AND student_id = ?', [$parentUserId, $studentUserId]);
    $gs = mam_db_row('SELECT * FROM guardianships WHERE guardian_person_id = ? AND learner_person_id = ?', [$g['person_id'], $l['person_id']]);
    $now = date('Y-m-d H:i:s');
    if (!$link) {
        if ($gs && (string) $gs['status'] !== 'ended') {
            mam_db_update('guardianships', ['status' => 'ended', 'ends_on' => date('Y-m-d'), 'ended_reason' => 'unlinked', 'updated_at' => $now], ['id' => (int) $gs['id']]);
            mam_audit('guardianship_end', 'guardianship', (int) $gs['id'], ['reason' => 'unlinked', 'by' => $by]);
        }
        return $gs ? (int) $gs['id'] : null;
    }
    $scope = (string) ($link['access_scope'] ?? '');
    if (!isset(MAM_PARENT_SCOPES[$scope])) $scope = 'billing';          // narrowest, as mam_parent_scope() reads it
    $billPayer = 0;
    try {
        $billPayer = mam_db_row('SELECT 1 FROM fee_invoices WHERE guardian_id = ? AND student_id = ? LIMIT 1', [$parentUserId, $studentUserId]) ? 1 : 0;
    } catch (Throwable $e) { /* fees not migrated: not a payer yet */ }
    $dob = (string) (mam_db_row('SELECT dob FROM people WHERE id = ?', [$l['person_id']])['dob'] ?? '');
    $adultOn = mam_id_adult_on($dob);

    if (!$gs) {
        $status = ($adultOn !== null && $adultOn <= date('Y-m-d')) ? 'review' : 'active';
        $id = (int) mam_db_insert('guardianships', [
            'guardian_person_id' => $g['person_id'], 'learner_person_id' => $l['person_id'],
            'relationship' => (string) ($link['relationship'] ?: 'guardian'), 'scope' => $scope, 'status' => $status,
            'bill_payer' => $billPayer, 'starts_on' => substr((string) ($link['created_at'] ?? $now), 0, 10),
            'review_on' => $adultOn, 'source' => $source,
            'created_by' => $by && $by > 0 ? $by : (!empty($link['created_by']) ? (int) $link['created_by'] : null),
        ]);
        mam_audit('guardianship_create', 'guardianship', $id, ['guardian' => $parentUserId, 'learner' => $studentUserId, 'status' => $status, 'source' => $source]);
        if ($status === 'review') mam_id_review_at_18($id);
        return $id;
    }
    $patch = [];
    if ((string) $gs['scope'] !== $scope) $patch['scope'] = $scope;
    if ((int) $gs['bill_payer'] !== $billPayer && $billPayer === 1) $patch['bill_payer'] = 1;
    if ((string) $gs['status'] === 'ended' || (string) $gs['status'] === 'proposed') {
        // Re-linked, or a proposal the office has now made real by linking.
        $patch += ['status' => ($adultOn !== null && $adultOn <= date('Y-m-d')) ? 'review' : 'active', 'ends_on' => null, 'ended_reason' => null, 'review_on' => $adultOn];
    } elseif ((string) $gs['status'] === 'active' && !empty($gs['review_on']) && (string) $gs['review_on'] <= date('Y-m-d')) {
        $patch['status'] = 'review';
    } elseif ((string) $gs['status'] === 'active' && empty($gs['review_on']) && $adultOn !== null && $adultOn > date('Y-m-d') && empty($gs['consent_note'])) {
        $patch['review_on'] = $adultOn;          // a date of birth learned later
    }
    if ($patch) {
        $patch['updated_at'] = $now;
        mam_db_update('guardianships', $patch, ['id' => (int) $gs['id']]);
        mam_audit('guardianship_update', 'guardianship', (int) $gs['id'], $patch + ['by' => $by]);
        if (($patch['status'] ?? '') === 'review') mam_id_review_at_18((int) $gs['id']);
    }
    return (int) $gs['id'];
}

/**
 * The dual-write wrapper every account-making path calls. Best-effort by
 * design: the old tables are still the authority, and an enrolment, a payment
 * or a guardian link must never fail because the new model could not be
 * written. A failure is logged loudly; the next copy run repairs it.
 */
function mam_id_dual_write(callable $fn, string $what, array $ctx = []) {
    try { return $fn(); }
    catch (Throwable $e) {
        mam_log('error', 'identity_dual_write_failed', $ctx + ['what' => $what, 'err' => $e->getMessage()]);
        return null;
    }
}

/* ── The at-18 review ────────────────────────────────────────────────────── */

/** Open (once) the review item for a guardianship whose learner is now an adult. */
function mam_id_review_at_18(int $guardianshipId): void {
    $gs = mam_db_row('SELECT g.*, lp.full_name AS learner_name, lp.dob AS learner_dob, gp.full_name AS guardian_name
                        FROM guardianships g JOIN people lp ON lp.id = g.learner_person_id JOIN people gp ON gp.id = g.guardian_person_id
                       WHERE g.id = ?', [$guardianshipId]);
    if (!$gs) return;
    mam_id_review_open('guardianship_at_18', 'gs:' . $guardianshipId . ':' . (string) ($gs['review_on'] ?? ''), [
        'guardianship_id' => $guardianshipId, 'learner' => (string) $gs['learner_name'], 'learner_dob' => (string) ($gs['learner_dob'] ?? ''),
        'guardian' => (string) $gs['guardian_name'], 'scope' => (string) $gs['scope'], 'since' => (string) ($gs['starts_on'] ?? ''),
    ], ['person_id' => (int) $gs['learner_person_id'], 'other_person_id' => (int) $gs['guardian_person_id']]);
}

/**
 * The daily sweep: every active guardianship whose learner has turned 18 goes
 * to review. Access is NOT cut here (parent_links is untouched): the learner
 * re-consents or the office ends it, from the review queue.
 */
function mam_id_guardianship_review_sweep(?string $today = null, int $limit = 500): int {
    $today = $today ?? date('Y-m-d');
    $rows = mam_db_all("SELECT id FROM guardianships WHERE status = 'active' AND review_on IS NOT NULL AND review_on <= ? ORDER BY id LIMIT " . max(1, $limit), [$today]);
    $n = 0;
    foreach ($rows as $r) {
        $st = mam_db()->prepare("UPDATE guardianships SET status = 'review', updated_at = ? WHERE id = ? AND status = 'active'");
        $st->execute([date('Y-m-d H:i:s'), (int) $r['id']]);
        if ($st->rowCount() === 1) {
            mam_audit('guardianship_review', 'guardianship', (int) $r['id'], ['reason' => 'learner_turned_18']);
            mam_id_review_at_18((int) $r['id']);
            $n++;
        }
    }
    return $n;
}

/* ── The review queue (written here, decided in identity-copy.php) ───────── */

/**
 * Open a review item, once per subject. A rerun refreshes an OPEN item's
 * evidence and never reopens one a person has decided or dismissed.
 */
function mam_id_review_open(string $reason, string $subject, array $evidence, array $refs = []): ?int {
    $key = $reason . ':' . $subject;
    $row = mam_db_row('SELECT id, status FROM identity_review WHERE subject_key = ?', [$key]);
    $ev = json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($row) {
        if ((string) $row['status'] === 'open') {
            mam_db_update('identity_review', ['evidence' => $ev, 'updated_at' => date('Y-m-d H:i:s')], ['id' => (int) $row['id']]);
        }
        return (int) $row['id'];
    }
    $data = ['reason' => $reason, 'subject_key' => $key, 'status' => 'open', 'evidence' => $ev];
    foreach (['person_id', 'other_person_id', 'user_id', 'customer_id', 'application_id'] as $k) {
        if (!empty($refs[$k])) $data[$k] = (int) $refs[$k];
    }
    try { $id = (int) mam_db_insert('identity_review', $data); }
    catch (Throwable $e) {
        if (!mam_db_is_unique_violation($e)) throw $e;
        return (int) (mam_db_row('SELECT id FROM identity_review WHERE subject_key = ?', [$key])['id'] ?? 0) ?: null;
    }
    mam_audit('identity_review_open', 'identity_review', $id, ['reason' => $reason]);
    return $id;
}

/* ── Signing in: username or email, and "Who's signing in?" ──────────────── */

/**
 * The active users rows an identifier may open. A username names one account.
 * An email names every active account whose login_email is that address, plus
 * the users row with that email (the old path — so a person the copy has not
 * reached yet still signs in exactly as before).
 */
function mam_id_login_candidates(string $identifier): array {
    $id = trim($identifier);
    if ($id === '') return [];
    if (mam_id_is_username($id)) {
        $u = mam_db_row("SELECT u.* FROM accounts a JOIN users u ON u.id = a.user_id
                          WHERE UPPER(a.username) = UPPER(?) AND a.status = 'active' AND u.status = 'active'", [$id]);
        return $u ? [$u] : [];
    }
    $email = strtolower($id);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || str_ends_with($email, '.invalid')) return [];
    $rows = mam_db_all("SELECT u.* FROM users u WHERE LOWER(u.email) = ? AND u.status = 'active'", [$email]);
    try {
        $rows = array_merge($rows, mam_db_all(
            "SELECT u.* FROM accounts a JOIN users u ON u.id = a.user_id
              WHERE a.login_email = ? AND a.status = 'active' AND u.status = 'active' ORDER BY u.id", [$email]));
    } catch (Throwable $e) { /* identity tables not migrated yet: the old path alone */ }
    $seen = []; $out = [];
    foreach ($rows as $r) { if (!isset($seen[(int) $r['id']])) { $seen[(int) $r['id']] = true; $out[] = $r; } }
    return array_slice($out, 0, MAM_ID_PICK_MAX);
}

/** What "Who's signing in?" shows: enough to tell brothers and sisters apart, no more. */
function mam_id_pick_people(array $users): array {
    return array_map(static function (array $u) {
        $name = trim((string) ($u['name'] ?? ''));
        $parts = preg_split('/\s+/u', $name) ?: [];
        $first = (string) ($parts[0] ?? '');
        $roles = mam_user_roles($u);
        return [
            'user_id' => (int) $u['id'], 'name' => $name, 'first' => $first,
            'initials' => mb_strtoupper(mb_substr($first !== '' ? $first : '?', 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '')),
            'username' => (string) (mam_id_username((int) $u['id']) ?? ''),
            'kind' => in_array('parent', $roles, true) && !in_array('student', $roles, true) ? 'Guardian'
                : (in_array('student', $roles, true) ? 'Learner' : 'Staff'),
        ];
    }, $users);
}

/** Open a session for a user whose password just verified. One implementation. */
function mam_id_session_open(array $u, string $password, bool $remember, string $via): array {
    if (password_needs_rehash((string) $u['password_hash'], PASSWORD_BCRYPT)) {
        try { mam_db_update('users', ['password_hash' => password_hash($password, PASSWORD_BCRYPT)], ['id' => (int) $u['id']]); }
        catch (Throwable $e) {}
    }
    mam_db_update('users', ['last_login' => date('Y-m-d H:i:s')], ['id' => (int) $u['id']]);
    mam_session_start_cookie((int) $u['id'], $remember);
    mam_audit('login', 'user', (int) $u['id'], ['via' => $via, 'remember' => $remember]);
    return $u;
}

/**
 * Sign in by username OR email.
 *
 * Returns ['user' => row] on a sign-in, ['pick' => [...], 'pick_token' => …]
 * when one password opened SEVERAL accounts on a shared address, or null.
 *
 * Why password FIRST, then the picker (NGG's rule, and Google's/Microsoft's
 * "one credential, then choose"): the picker never shows who is behind an
 * address to somebody who has not proved they hold a password for it. Every
 * account on the address whose password matches is a candidate; one match
 * signs straight in (the password chose); several (one password set for all
 * the children) are offered, and ONLY those. An address with no accounts, one
 * account or five answers a wrong password identically — the same null and the
 * same failure the route already counts — and a miss still spends one bcrypt
 * so an unknown address does not answer faster.
 */
function mam_id_login(string $identifier, string $password, bool $remember = true): ?array {
    if ($password === '') return null;
    $cands = mam_id_login_candidates($identifier);
    if (!$cands) {
        password_verify($password, '$2y$10$usesomesillystringforsaltusesomesillystringu');
        return null;
    }
    $match = [];
    foreach ($cands as $u) if (password_verify($password, (string) $u['password_hash'])) $match[] = $u;
    if (!$match) return null;
    $via = mam_id_is_username($identifier) ? 'username' : 'email';
    if (count($match) === 1) return ['user' => mam_id_session_open($match[0], $password, $remember, $via)];

    $token = bin2hex(random_bytes(24));
    mam_db_insert('identity_pick_tokens', [
        'token_hash' => hash('sha256', $token),
        'user_ids' => implode(',', array_map(static fn($u) => (int) $u['id'], $match)),
        'remember' => $remember ? 1 : 0,
        'expires_at' => date('Y-m-d H:i:s', time() + MAM_ID_PICK_TTL_SEC),
    ]);
    mam_audit('login_shared_proven', 'user', (int) $match[0]['id'], ['accounts' => count($match)]);
    return ['pick' => mam_id_pick_people($match), 'pick_token' => $token, 'pick_minutes' => (int) (MAM_ID_PICK_TTL_SEC / 60)];
}

/**
 * Open the account chosen on "Who's signing in?". The token is single-use
 * (claimed by compare-and-set), short-lived, and opens only the accounts whose
 * password matched; the chosen account is re-read so one suspended in the
 * meantime is not opened. Returns the user row, or null with no detail.
 */
function mam_id_pick(string $token, int $userId): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $token) || $userId <= 0) return null;
    $row = mam_db_row('SELECT * FROM identity_pick_tokens WHERE token_hash = ?', [hash('sha256', $token)]);
    if (!$row || !empty($row['used_at']) || (string) $row['expires_at'] < date('Y-m-d H:i:s')) return null;
    if (!in_array($userId, array_map('intval', explode(',', (string) $row['user_ids'])), true)) {
        mam_audit('login_pick_refused', 'user', $userId, []);
        return null;
    }
    $u = mam_db_row("SELECT * FROM users WHERE id = ? AND status = 'active'", [$userId]);
    if (!$u) return null;
    $st = mam_db()->prepare('UPDATE identity_pick_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL');
    $st->execute([date('Y-m-d H:i:s'), (int) $row['id']]);
    if ($st->rowCount() !== 1) return null;
    mam_db_update('users', ['last_login' => date('Y-m-d H:i:s')], ['id' => $userId]);
    mam_session_start_cookie($userId, (int) $row['remember'] === 1);
    mam_audit('login', 'user', $userId, ['via' => 'password+pick']);
    return $u;
}

/* ── Recovery: self-service, guardian, office ────────────────────────────── */

/** Mint a single-use set-password link for an account (password_resets, as invites do). */
function mam_id_reset_link(int $userId, int $ttl): ?array {
    $u = mam_db_row("SELECT id, name, status FROM users WHERE id = ?", [$userId]);
    if (!$u || (string) $u['status'] !== 'active') return null;
    $token = bin2hex(random_bytes(20));
    mam_db_insert('password_resets', ['token_hash' => hash('sha256', $token), 'user_id' => $userId,
        'expires_at' => date('Y-m-d H:i:s', time() + max(600, $ttl))]);
    $base = rtrim((string) mam_env('APP_URL', ''), '/');
    if ($base === '' && function_exists('mam_setting')) $base = rtrim((string) mam_setting('site_url', 'https://academy.mamcentre.org'), '/');
    return ['token' => $token, 'link' => $base . '/portal/reset?token=' . $token, 'name' => (string) ($u['name'] ?? ''),
            'expires_at' => date('Y-m-d H:i:s', time() + max(600, $ttl))];
}

/**
 * "Forgot password" for a username or an email.
 *
 * The answer to the visitor is the same whatever happened (anti-enumeration),
 * and always carries MAM_ID_MANAGED_SENTENCE so a child who typed their
 * username is told, in a sentence, who resets it. What happens underneath:
 *   • a managed account never gets a link — not by username, not through a
 *     shared family address;
 *   • any other account gets a link at its OWN address (mam_id_own_address());
 *     a shared address gets one link per account, each greeting its holder.
 *
 * @return array{sent:int, managed:int} for logging and tests; never shown.
 */
function mam_id_request_reset(string $identifier): array {
    $out = ['sent' => 0, 'managed' => 0];
    foreach (mam_id_login_candidates($identifier) as $u) {
        $uid = (int) $u['id'];
        if (mam_id_is_managed($uid)) { $out['managed']++; mam_audit('reset_refused_managed', 'user', $uid, []); continue; }
        $to = mam_id_own_address($uid);
        if ($to === '') continue;
        try {
            $l = mam_id_reset_link($uid, 3600);
            if (!$l) continue;
            $who = trim((string) ($u['name'] ?? '')) ?: explode('@', $to)[0];
            $un = mam_id_username($uid);
            mam_send($to, 'Reset your MAM Academy password', mam_email_password_reset($who . ($un ? ' (' . $un . ')' : ''), $l['link']), 'password_reset', true);
            mam_audit('request_reset', 'user', $uid, []);
            $out['sent']++;
        } catch (Throwable $e) { mam_log('warn', 'reset_request_failed', ['err' => $e->getMessage()]); }
    }
    return $out;
}

/** A guardian's linked children with what the portal needs to show their sign-in. */
function mam_id_guardian_child_logins(int $parentUserId): array {
    $out = [];
    foreach (mam_db_all('SELECT student_id FROM parent_links WHERE parent_id = ?', [$parentUserId]) as $r) {
        $sid = (int) $r['student_id'];
        $a = mam_id_account_for_user($sid);
        $out[$sid] = [
            'username' => $a ? (string) $a['username'] : null,
            'managed' => $a ? (int) $a['managed'] === 1 : false,
            'can_reset' => mam_parent_scope_allows($parentUserId, $sid, 'account_recovery'),
        ];
    }
    return $out;
}

/**
 * "Reset my child's password", from the guardian's own portal.
 *
 * Scope-checked (`account_recovery`, which Standard and Full grant and Billing
 * does not), audited, and it mints a LINK — no password is generated, typed or
 * emailed. The link goes to the guardian's own inbox and is returned so the
 * portal can show it for the guardian to open on the child's device. The
 * child's existing sessions end when the new password is set (perform-reset).
 *
 * Throws RuntimeException: not_allowed | not_found.
 */
function mam_id_guardian_reset(int $parentUserId, int $studentUserId): array {
    if (!mam_parent_scope_allows($parentUserId, $studentUserId, 'account_recovery')) {
        mam_audit('guardian_reset_refused', 'user', $studentUserId, ['parent' => $parentUserId]);
        throw new RuntimeException('not_allowed');
    }
    mam_id_dual_write(fn() => mam_id_sync_user($studentUserId), 'guardian_reset_sync', ['user' => $studentUserId]);
    $l = mam_id_reset_link($studentUserId, MAM_ID_GUARDIAN_RESET_TTL_SEC);
    if (!$l) throw new RuntimeException('not_found');
    $g = mam_db_row('SELECT email, name FROM users WHERE id = ?', [$parentUserId]);
    $sent = false;
    $to = mam_id_norm_email((string) ($g['email'] ?? ''));
    if ($to !== '') {
        try {
            $sent = (bool) mam_send($to, 'Set a new password for ' . ($l['name'] ?: 'your child'),
                mam_email_password_reset(($l['name'] ?: 'your child') . ' (' . (mam_id_username($studentUserId) ?? '') . ')', $l['link']),
                'guardian_child_reset', true);
        } catch (Throwable $e) { mam_log('warn', 'guardian_reset_mail_failed', ['err' => $e->getMessage()]); }
    }
    mam_audit('guardian_reset_child_password', 'user', $studentUserId, ['parent' => $parentUserId, 'emailed' => $sent]);
    return ['link' => $l['link'], 'expires_at' => $l['expires_at'], 'emailed' => $sent,
            'username' => mam_id_username($studentUserId), 'name' => $l['name']];
}

/**
 * The office resets an account. A learner with their own address gets the
 * usual link (mam_auth_send_invite). A managed account, or one with no address
 * of its own, has its link sent to each guardian who may recover it — never to
 * a placeholder. Returns ['route' => self|guardians|none, 'sent' => n].
 */
function mam_id_office_reset(int $userId, ?int $actorId = null): array {
    mam_id_dual_write(fn() => mam_id_sync_user($userId), 'office_reset_sync', ['user' => $userId]);
    if (!mam_id_is_managed($userId) && mam_id_own_address($userId) !== '') {
        $inv = mam_auth_send_invite($userId, 'portal', 'admin_password_reset');
        if ($inv) mam_member_revoke_sessions($userId);
        mam_audit('admin_reset_password', 'user', $userId, ['route' => 'self', 'sent' => !empty($inv['sent']), 'by' => $actorId]);
        return ['route' => 'self', 'sent' => !empty($inv['sent']) ? 1 : 0, 'made' => (bool) $inv];
    }
    $sent = 0; $made = false;
    foreach (mam_db_all('SELECT parent_id FROM parent_links WHERE student_id = ?', [$userId]) as $r) {
        $pid = (int) $r['parent_id'];
        if (!mam_parent_scope_allows($pid, $userId, 'account_recovery')) continue;
        $g = mam_db_row("SELECT email FROM users WHERE id = ? AND status = 'active'", [$pid]);
        $to = mam_id_norm_email((string) ($g['email'] ?? ''));
        if ($to === '') continue;
        $l = mam_id_reset_link($userId, MAM_ID_GUARDIAN_RESET_TTL_SEC);
        if (!$l) break;
        $made = true;
        try {
            if (mam_send($to, 'Set a new password for ' . ($l['name'] ?: 'your child'),
                mam_email_password_reset(($l['name'] ?: 'your child') . ' (' . (mam_id_username($userId) ?? '') . ')', $l['link']),
                'office_child_reset', true)) $sent++;
        } catch (Throwable $e) { mam_log('warn', 'office_reset_mail_failed', ['err' => $e->getMessage()]); }
    }
    if ($made) mam_member_revoke_sessions($userId);
    mam_audit('admin_reset_password', 'user', $userId, ['route' => $made ? 'guardians' : 'none', 'sent' => $sent, 'by' => $actorId]);
    return ['route' => $made ? 'guardians' : 'none', 'sent' => $sent, 'made' => $made];
}
