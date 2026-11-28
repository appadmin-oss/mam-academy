# Live data: how the existing records move to the corrected model

| | |
|---|---|
| **Owner** | Academy technical lead runs it; the academy owner (or a named office lead) signs off each review queue. |
| **Version** | 1.1 — 2026-11-28 (identity built; runbook below) |
| **Applies to** | Production MySQL/MariaDB, every module as it moves (identity first) |
| **Read with** | `docs/data-model-audit-2026-11-27.md` (what is wrong), `api/modules/README.md` (module map) |

## The short answer

**No record is deleted, overwritten or merged by a script.** Every change
follows the same five-step pattern:

1. **Back up**, off the server, and prove the backup restores.
2. **Expand.** Add the new tables beside the old ones. The live site keeps
   running on the old tables and notices nothing.
3. **Copy.** A rerunnable script fills the new tables from the old. Where the
   right answer is unclear, it **does not guess**: the record goes into a
   review queue for a person.
4. **Switch.** One module at a time, the code reads and writes the new tables.
   The old tables stay, untouched, as the fallback. Rollback means switching
   the module back.
5. **Contract.** The old tables are removed only after a grace period (one
   full term), and only after their final contents are archived.

## How much data there is

The last real export (August 2026) held about **21 people** (16 customer
records + 10 user accounts, 5 of which were the same person), **26
applications** and **15 payments** (₦515,998.00, all NGN). Production has
grown since, but it is still on the order of tens to low hundreds of people.

So **every ambiguous record can be checked by a person**, and that is what
this plan does. Re-measure on the day: the counts above are from the August
snapshot, not today.

## Step 0: before anything (once)

- A native `mysqldump` and the app snapshot
  (`php api/tools/export.php --with-uploads --verify-roundtrip`), both
  **copied off the server**.
- A **restore drill**: load the dump into a scratch database and run the
  suite against it. A backup that has never been restored is not a backup.
- Freeze schema v108 as the baseline. From here on, migrations are one file
  each, run deliberately at deploy, never on a visitor's request.
- Fix the two live risks first, because the move should not start on a
  faulted base:
  - **Recoverable settlement.** Record the work to do in the same step that
    marks a payment paid.
  - **No new parent/child merges at application time.**

## Identity (the first module)

| Today | Becomes | How existing rows are handled |
|---|---|---|
| `customers` row + `users` row joined by `users.customer_id` | one **person** | Joined on the explicit `customer_id` link **only**. Never on email. |
| a `customers` row and a `users` row that share an email but are **not** linked | two people, or one after review | **Review queue.** The screen shows both names, both dates of birth, the applications and payments on each, and asks "same person? / parent and child? / two unrelated people?". |
| a record where the name, date of birth or application says it is really a parent and child merged into one | two people + a guardianship | **Review queue**, flagged automatically by: application age under 18 while the account email is also the `parent_email`; the user name differing from the customer name; one email on two different names across applications. The reviewer splits: the child gets their own person, username and enrolments, and the parent becomes their guardian. Payments stay with whoever paid. |
| `users.name` + `customers.first_name/last_name` | `full_name` kept **exactly as typed**, with optional given and family names | Nothing is re-split. Where the two differ, the user's own most recent edit wins and the other is kept in history. |
| email on `users`/`customers` | a **contact point** (not unique), plus an optional login email on the account | Copied as-is. A shared address becomes a contact on each person, never an identity. |
| `applications.parent_name/phone/email`, `summer_applications.guardian_*` (text) | guardian **contact points**, and a **proposed guardianship** | If an account already exists for that guardian, the link is **proposed, not made**. The office confirms it. Linking a guardian to a child is never automatic (NGG learned this the hard way). |
| no username today | every learner gets one, issued by the system (e.g. `MAM-26-0014`, never reused) | Minted during the copy. Existing email sign-in keeps working: someone who signs in with their own email today keeps doing so. |
| `users.role` + `user_roles` | **memberships** (learner / guardian / staff) and roles | Union of both sources. Any disagreement goes to the log and the console. |
| adult learners | self-managed accounts, **no guardian** | A learner aged 18+ (or with no date of birth and no guardian on any application) is treated as an adult. Nothing is attached to them. |

Every old id is recorded in a **reference map** (old table + old id →
new id). Invoice links, certificates, ID-card serials, emailed links and the
audit log keep resolving after the switch.

## Identity: runbook (built 2026-11-28, schema v114)

| | |
|---|---|
| **Owner** | Academy technical lead runs it; the office lead named by the owner decides the review queue; the owner signs off. |
| **Version** | 1.0 — 2026-11-28 |
| **Code** | `api/modules/identity/lib/people.php` (model, dual-write, sign-in, recovery), `api/modules/identity/lib/identity-copy.php` (copy, queue decisions), `api/tools/identity-backfill.php`, console → Students & families → **Identity review**. Tests: `api/tests/test_identity_module.php`. |

**What was built.** Expand: v114 adds `people`, `contact_points`, `accounts`
(username, optional shared `login_email`, `managed`, 1:1 with `users`),
`memberships`, `guardianships`, `identity_ref_map`, `identity_review`,
`identity_sequences` (the never-reused username counter),
`identity_pick_tokens` and `identity_runs`. `users`, `customers` and
`parent_links` are untouched and stay the authority for sessions and access.
Copy: `mam_id_copy()`. Dual-write: every account-making path (payment,
Complete enrolment, Auditer, summer enrolment, guardian provision/link/unlink/
scope, instructor promotion, admin create) writes the new rows too. Switch
(reads): sign-in by username or email with "Who's signing in?", managed
(under-13) recovery through the guardian or office, usernames shown to
guardians and learners.

**How to run it.**

1. Step 0 above (backup off the server, restore drill).
2. Deploy; run migrations (console → System health → Run migrations) so the
   schema reaches v114.
3. `php api/tools/identity-backfill.php` — **report**: runs the copy inside a
   transaction and rolls it back. Read the before/after/change table and the
   notes (held applications, erased, role mismatches). Nothing is written but
   the `identity_runs` row.
4. `php api/tools/identity-backfill.php --apply` (or console → Identity review
   → Copy now). Rerunnable: a second apply must show **every change as 0**.
   The nightly job runs the same copy behind the `identity_copy` automation
   and `identity_copy_mode` (ships `report`; set `apply` only after step 4
   has been signed off).
5. Work the queue in the console. Each reason, and what the decisions do:
   - *name differs / minor on the guardian's email* — **same person** (no
     change) or **parent and child** (split: the existing login stays with
     the parent, who becomes guardian; the child gets a new login on a
     `@no-email.invalid` placeholder, a username, managed if under 13, the
     enrolments if ticked, and the applicant record; payments are never moved);
   - *shared email not linked / one email two names* — same person (the
     duplicate person is marked `merged`, never deleted), parent and child
     (a people-level guardianship), or two unrelated people;
   - *guardian has an account / guardian text only* — **link** (the office's
     act: `mam_parent_link`, invitation sent) or dismiss;
   - *no date of birth* — record it (sets `managed`, review dates);
   - *turned 18* — **continue** (with how the learner agreed) or **end**
     (removes the `parent_links` access too).
   Every decision needs the reviewer's session, is recorded on the item
   (`decided_by`, note) and audited. Dismiss/unrelated/continue/end need a note.
6. Checks before calling the copy done: the console's "logins not copied
   yet" is 0; `SELECT COUNT(*) FROM users u WHERE status<>'system' AND NOT
   EXISTS (SELECT 1 FROM accounts a WHERE a.user_id=u.id)` is 0; every
   existing user still signs in by email (scripted check on staging); the
   suite passes against the copy on MySQL.

**Rollback.** Nothing reads the new tables for access except sign-in by
username and the picker; email sign-in falls back to `users.email`. To back
out, stop the copy (`identity_copy_mode=off`) and leave the tables — the old
path is unchanged. Decisions that wrote old tables (split: a new `users` row,
`parent_links`, moved `course_enrollments`; link; end-at-18 unlink) are
listed in `audit_log` by `identity_*` / `guardianship_*` action.

**Sign-off.** Technical lead: report and apply counts recorded (paste the
`identity_runs` row). Office lead: queue empty or each remaining item
explained. Owner: signs the two above before `identity_copy_mode` is set to
`apply`.

## Admissions: runbook (built 2026-11-28, schema v115)

| | |
|---|---|
| **Owner** | Academy technical lead runs it; the admissions lead decides the review queue; the owner signs off. |
| **Version** | 1.0 — 2026-11-28 |
| **Code** | `api/modules/admissions/lib/admission-model.php`, `admission-convert.php`, `admission-copy.php`, `api/tools/admissions-backfill.php`, console → Admissions → Applications → **All applications**. Tests: `api/tests/test_admissions_model.php`. |

**What was built.** Expand: v115 adds `admission_applications` (one header
per application, keyed on its old row and its person), `application_choices`,
`admission_events`, `admission_decisions`, `admission_notices`,
`admission_review`, `admission_runs`. `applications`, `summer_applications`,
`scholarship_applications` and `instructor_applications` are untouched as
tables and keep their status columns in step. Switch (writes): decisions,
stage moves and conversion go through the model from the new console list
and from the old forms' wrappers (`mam_admissions_decide`,
`mam_summer_set_status`); settlement, refunds, the expiry sweep and the
faculty screen still write the old column and the model follows. Switch
(reads): /status answers from the model for every kind.

**How to run it.**

1. Step 0 (backup off the server, restore drill). Run the identity copy
   first: applications are keyed on people.
2. Deploy; run migrations to v115.
3. `php api/tools/admissions-backfill.php` — **report**: runs inside a
   transaction and rolls back. Read the counts (applications per kind and
   stage, decisions carried from old statuses) and the notes.
4. `php api/tools/admissions-backfill.php --apply` (or console → All
   applications → Copy now). A second apply must show every change as 0.
   The nightly job runs it behind `admission_copy` and `admission_copy_mode`
   (ships `report`; set `apply` after sign-off). It never writes the old
   tables, merges, closes or emails.
5. Work the queue (All applications → "Needs a person"): *old status nobody
   mapped* (fix it on the old screen, rerun; or dismiss with a note),
   *application with no applicant record* (dismiss with a note), *possible
   duplicate* (close the later one as a duplicate — the family is told — or
   record that they are different).
6. Checks: every application with a known status has a header (the
   `test_admissions_model.php` queries, run against the copy); /status
   answers for one reference of each kind on staging; a decision → enrol
   run on staging ends with the class, the invoice and "Enrolled".

**The remaining dual path.** A family offered a place before conversion may
still pay at /tuition (`applications.total_usd`); that path is kept because
families may be part-way through it. Conversion issues the placement's fee
invoice only when nothing was paid or is in flight there, and once an
application has its invoice, /tuition and payment-init refuse and point to
it. Retire /tuition when no open offer predates the switch.

**Rollback.** Nothing reads the new tables for access. Set
`admission_copy_mode=off`, and point /status back at the old lookups (they are
the route's fallback). The old status columns were kept in step throughout,
so the per-kind screens are correct. Invoices issued by conversion are
ordinary fee invoices (void them from Invoices if needed); they are listed in
`audit_log` under `admission_convert`.

**Sign-off.** Technical lead: report and apply counts (`admission_runs`).
Admissions lead: queue empty or each item explained. Owner: signs both
before `admission_copy_mode` is set to `apply`.

## The other faults, and what happens to their data

| Fault | What happens to existing rows |
|---|---|
| Course chosen as free text (`discipline` = "violin") | A small mapping table (text → course) that the office confirms once per distinct value. Unmapped rows keep their text and stay in the "needs placement" backlog they are in today. |
| Money in three forms | The integer columns added in v61 are already backfilled. Rows whose FX rate was **estimated** (`fx_backfilled`) are listed for the office to confirm against the bank statement. The float columns are kept read-only until contract; nothing is recomputed silently. |
| Settlement left half-done by a crash | One-off **reconciliation report**: payments marked `succeeded` whose application is not `paid`, whose invoice was not credited, or whose order was not fulfilled. Each is finished by the same code the webhook runs, or refunded. A person ticks each one. |
| Legacy `classes`/`enrollments`/`attendance` (already carried into cohorts in v108) | Archived to a file, then dropped at contract. Nothing reads them today. |
| Two schema sources | No data change: the baseline is frozen at v108 and the MySQL file is generated from it. |

## Checks that must pass before each switch

- Counts: every old row is either in the new table, in the reference map as
  merged (with the reviewer's name), or in a queue. **Zero unaccounted.**
- Money: totals per currency **to the kobo** before and after (the existing
  `v2-verify` checks do this today; 16 of 16 passed on the August snapshot).
- Every login that worked before still works: each existing user signs in
  in a scripted check against a staging copy.
- The suite passes against a copy of production, on MySQL.

## Rollback

- **Before contract:** switch the module back to the old tables. They were
  never changed, so nothing is lost. Writes made in the meantime are replayed
  from the new tables by the same copy script, run in reverse for that module
  only.
- **After contract:** restore from the pre-contract dump, which is why the
  grace period is a full term.

## People's rights while this happens

- **Erasure.** An erased person stays erased. The copy carries the
  tombstone, and the review queue never shows erased data.
- **Children and adults.** The copy decides minor or adult from date of
  birth; with no date of birth, it does not guess, and the person goes to
  the review queue.
- **NDPA.** GAID 2025 Art. 28(3)(m) requires a Data Privacy Impact
  Assessment for student records. Write it before the identity switch and
  file it with the data-protection register (Console → Data protection).
