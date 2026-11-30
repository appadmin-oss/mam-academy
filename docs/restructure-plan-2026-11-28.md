# MAM restructure: what the research found, and the plan

| | |
|---|---|
| **Owner** | Academy technical lead (delivery); academy owner (the decisions marked ⚖️) |
| **Version** | 1.0 — 2026-11-28 |
| **Evidence** | Twelve audits and research tracks run 2026-11-27/28 on the latest branch: code structure, data, frontend, docs, v2 schema, identity (NGG and external), architecture, operations, security, smart features, finance, learner/instructor/guardian links, learning structure (pending), end-to-end journeys (pending) |
| **Related** | `api/modules/README.md`, `docs/data-model-audit-2026-11-27.md`, `docs/live-data-migration-plan.md` |

## 1. Where MAM stands

MAM is not bad at its rules: frozen FX, refund calendar, safeguarding gate,
NDPA register and mastery bands are all careful work. It is bad at
**structure**. Features were added beside what existed instead of into it, so
most concepts now exist two to seven times. The research measured:

| Area | What is duplicated or missing |
|---|---|
| Code | 1,555 global functions loaded on every request; a 3,234-line admin if-chain beside the API; a second admin write path that drifted from the first |
| Schema | Two hand-synced schemas (SQLite strings in PHP, a MySQL file); a migrator that hides its own errors and runs ~19 queries on **every** request on MySQL; a third, dormant v2 schema that is itself faulted |
| People | `users` + `customers` + five application tables joined by **email**, which has already merged parents with children in real data |
| Teaching | ~22 copies of "does this instructor teach this learner", with 6 different status sets; a former teacher keeps access to a cohort's videos forever |
| Guardians | Scope enforced on some screens and not others; removing a guardian leaves thread and billing access; adults get guardians by default; nothing happens at 18 |
| Money | 3 invoice concepts, 5 payment concepts, 7 ways of storing an amount; no double entry; refunds of online fee payments stay credited; settlement can stop halfway with nothing to finish it; Flutterwave cannot settle USD |
| Smart features | AI placement, triage, advisor, progress narrative and practice coach are **built but unreachable**; analytics duplicated three ways and some console figures are wrong |
| Operations | No monitoring, no off-site backup, no tested restore, no deploy process; a missing cron silently stops payment reconciliation, reminders and FX updates |
| Security | Nine verified holes, **fixed 2026-11-28** (see §5) |

## 2. The target

A **modular monolith** on the same hosting: one PHP application, split into
domain modules with measured boundaries, one schema source, one write path per
rule. No framework rewrite; each step keeps the site live and the suite green.

```
api/modules/<module>/
  module.php      manifest: libs, depends (measured by test_module_boundaries.php)
  lib/            today's functions → tomorrow's classes (Mam\<Module>\…)
  routes.php      the module's routes (step 2)
  migrations/     the module's schema changes, one file each (step 4)
```

### 2.1 People and identity (first module to move)

From NextGenGen's lessons, the v2 audit, and Nigerian and international
practice (NDPA 2023 s.31, GAID 2025, Google and Microsoft education accounts,
Clever and Khan Academy):

- **people**: one row per human, child or adult. Holds full name exactly as
  typed and date of birth. The identity is the person, never an address.
- **contact_points**: email, phone, WhatsApp. Not unique, so a family inbox
  can sit on several people. Verified flag.
- **accounts**: one per person who signs in. `username` is unique and
  system-issued (`MAM-26-0014`, never reused). `login_email` is optional, the
  person's own, verified, and may be shared (then a "Who's signing in?"
  picker appears). Managed flag for under-13s: no self-service recovery; the
  guardian or office resets.
- **credentials**: password, and a QR badge for young children if wanted.
- **memberships**: learner, guardian or staff. One person can be all three.
- **guardianships**: guardian person → learner person, with relationship,
  scope (billing / standard / full), consent record, start and end dates,
  bill-payer flag and review date. Under 18 only by default; at 18 the
  guardianship goes to review (the learner re-consents or it ends). An adult
  learner has none unless they nominate someone.
- **Matching** at admission is on email + date of birth (or name). Never
  merged automatically; a staff review queue decides.

### 2.2 Teaching

- **cohort_staff** (cohort, instructor, role lead / assistant / cover, start
  and end dates, single session for cover, vetting checked at). Ending an
  assignment closes the row, so history keeps its teacher.
- **One predicate**, `mam_teaches(instructor, learner, at, purpose)`, which
  every one of the ~22 copies calls. Vetting is folded in whenever the
  learner is a minor. A `historical` purpose gives read-only access to
  past marking.
- Vetting is re-checked when a minor joins a cohort and when cover is
  assigned.

### 2.3 Finance (from the finance audit)

- **accounts** (family, adult learner, sponsor, corporate) with a billing
  currency; members with roles and payment shares.
- **price_books** with effective dates.
- **invoices**: application, term or store, frozen at issue. Changes after
  issue are credit notes.
- **adjustments**: waiver, aid, sibling, code, credit note; each with a reason
  and an approver.
- **payments** and **allocations**. Unallocated money is account credit, and
  can move to a sibling's invoice.
- **refunds**, applied through allocations and the published refund schedule.
- **A double-entry ledger** (transactions whose entries sum to zero per
  currency): AR, cash per channel, gateway fees, deferred tuition recognised
  over the term, aid expense, instructor payables. Every console money
  figure reads from it.
- **Settlement as an outbox**: one transaction records the payment, its
  allocations and the ledger entries. Enrolment, email and stock are
  retryable jobs.
- **Money is always an integer in minor units plus currency**, with FX quotes
  stored (rate, source, time).

**Done on v1 now (2026-11-28), ahead of the module move** — the audit's live
faults, each pinned by `test_finance_fixes.php` and each reproduced on the
unfixed code first:
- **Settlement is recoverable.** The `pending → succeeded` claim and a
  `settle_effects` job are one transaction; the effects run at once and the
  job is marked done, or the job runner finishes them later
  (`mam_payment_settle_effects()`, idempotent per purpose). Console → Ledger
  lists "Settled, not yet finished" (the job backlog plus pre-job payments
  whose effect is visibly missing) with a **Finish** button
  (`payment_settle_finish`, `settings` cap). A held identity stays held.
- **Refunds reverse the fee credit.** An admin refund voids the linked
  `fee_payments` row, so the balance is owed again. A Paystack
  `refund.processed` sets `gateway_state = 'refunded'` (out of every console
  paid figure) and voids the fee credit; the payment row and what it paid for
  are left to a person, as the guard rules already required.
- **An adult learner (18+, known age, no guardian) is their own payer**:
  invoice, review and **Pay online** in the student portal
  (`POST /api/student/fee-pay`). Unknown age is never treated as adult.
- **Console money compares like with like**: Collected is fee money received
  per invoice at its frozen rate (desk cash included) against billed; aid is
  converted per invoice; store revenue is integer cents from settled payments.
- **Bank-confirmed payments settle through `mam_payment_settle()`**, so a
  confirmed fee transfer credits its invoice.
- **Only a unique-constraint violation reads as "already recorded"**
  (`mam_db_is_unique_violation()`); an outage now leaves the job pending.
- **Flutterwave**: non-200 on a processing error (the retry is processed, not
  acknowledged), a second charge is flagged `refund_due`, and any currency but
  NGN is refused **explicitly** (logged `flw_currency_refused`, recorded as a
  payment event). Test/live: every charge is re-read with this install's own
  key; `mam_flw_mode()` is logged beside refusals.
- **Money shown ~1000× too small (found by the UX research).** Fee recalc
  converted `mam_fee_from_minor()` — a display string, "162,000.00" — with
  `(float)`, which reads 162, so every invoice of 1,000.00 or more stored its
  USD figure ~1000× too small (₦162,000 showed as $0.11). Recalc now converts
  the integer total; a sweep of finance, admin, portals and routes found no
  other cast of formatted money (a test keeps it that way). The stored
  `fee_invoices.total_usd_cents` is repaired by `mam_fee_usd_cents_repair()`
  — that column only, idempotent, at each invoice's own rate — from a card on
  System health (dry run shown first, `settings` cap). Two more causes of the
  same symptom: the console's Outstanding summed whole totals of part-paid
  invoices, and the student portal counted USD invoices only ($0.00 for a
  naira debt); both now take each invoice's remaining balance at its frozen
  rate through one helper, `mam_fee_invoice_usd_sql()`.
- **Guardian Home "Pay for your children"** opens the child who owes, or
  lists each owing child with its balance (`mam_fee_owed_headline()`).
- **With online payment off** (no Paystack key, `mam_fee_online_available()`)
  the guardian invoice card shows the bank account and the slip upload
  instead of a Pay button and Card/Transfer/USSD; the student portal shows
  the account instead of "Pay online".
- Left for the owner (§6): billing currency per family, and which gateway
  takes USD.

### 2.4 Learning (from the learning-structure audit)

Today there are:
- **three syllabus hierarchies**: `modules`, cohort `lessons` (never linked
  to a module), and the PHP curriculum seed;
- **12 scoring systems** (letters A–F, rubric points,
  Pass/Merit/Distinction, exam bands, tiers, 0–5 teach-backs, mastery %,
  report levels and grades, GPA, an IRT ability estimate…);
- **pass/fail thresholds in 9 places**, so "Distinction" means ≥80, ≥85,
  ≥90 or 27/30 depending on the screen;
- exams and syllabus lessons that never reach the gradebook, mastery or
  reports.

The most serious faults:

1. **No termly report can be ratified.** Ratify, moderate and
   appeal-decide have no button or route, so families never see a report
   and a parent's appeal can never be answered.
2. **Performance marks from the new marking screen land in a field
   nothing reads.** A second marker would overwrite the first.
3. **Rubric edits orphan old marks.** Criteria are deleted and
   re-inserted.
4. **A "finalised" gradebook is rewritten on every recalculation.**
   Certificates issue from provisional totals.
5. **The old authoring paths skip lesson governance.** No version bump,
   and new lessons are published by default.
6. **Two assignment models, no late policy,** and students can mark
   their own assignment complete.
7. **Mastery bugs:**
   - attendance leaks into mastery via the gradebook;
   - one score across all courses feeds per-course reports;
   - two of these were fixed 2026-11-28 (see §5).

Target: one versioned catalogue (programme → course × level →
**syllabus version** → unit → activity) and **one scoring pipeline**:

> evidence (submission or sitting) → **mark** (per criterion, first or
> second marker, draft → moderated → released; null = not assessed) →
> **result** per enrolment per competency → **mastery** snapshot per
> enrolment and term (coverage floor, band) → **termly report**
> (moderation → appeals closed → board ratifies, through a real console
> action) → **certificate** only from a ratified report or exam.

Thresholds and pass rules live in one place:
- one `band_scheme` table and one `pass_rule` per programme and kind
  replace the nine thresholds;
- one `can_assess()` check, which includes cover teachers.

The academy's refusals stay:
- no automatic scoring of a child's playing;
- no rankings or percentiles;
- AI may suggest marks for written work only, and a person confirms
  them.

### 2.5 v2: corrected, not adopted as-is

Keep from v2:
- minor units and frozen FX
- `row_version`
- idempotency and webhook tables
- the hash-chained audit log
- `legacy_reference_map`
- one cohort/enrolment spine
- guardian scopes

Cut:
- tenants and every `tenant_id`
- translations
- custom fields
- outbox without a worker
- API clients
- ULIDs except on tables exposed in URLs

Change:
- RESTRICT (not CASCADE) on academic, money and safeguarding records
- the identity core above
- one applications table with a `kind` and course choices as references
- give v1's newer features a home in v2: safeguarding concerns, incidents,
  collectors, media, spaces, live classes, lessons and exams

## 3. Making MAM smarter: ranked by value and how much is already built

| # | Capability | Status | Notes |
|---|---|---|---|
| 1 | **At-risk learner watch-list** (attendance trend, practice gap, overdue lessons, unpaid fees, ages ~11 and 15–17 when dropout peaks) — **staff only** | 3 versions exist; merge and give it a screen | Never shown to a student; money is a reason, never a sanction |
| 2 | **Turn on what is built**: AI placement and triage on the admissions card, an AI provider setting, progress narrative and practice coach in the new portals | Built, unreachable | One settings field plus UI |
| 3 | **Make-up credit engine** with self-booking offers | Mostly built (`makeup.php`, slot finder) | The strongest retention lever in the market research |
| 4 | **Recurring payments**: Paystack card authorisation and Direct Debit, with smart retries | Not built | ~40% of churn comes from failed payments (Recurly) |
| 5 | **A dedicated bank account number per family** (Paystack virtual accounts) | Not built | Bank transfers reconcile themselves |
| 6 | **Guardian weekly digest** (attendance, teacher's note, practice, next class) | Partly built | Parental involvement predicts the motivation that keeps students |
| 7 | **WhatsApp utility messages** (reminders, receipts, make-up offers) | Transport built (Kapso) | Free inside the 24-hour window; needs Meta-approved templates |
| 8 | **Teacher copilot**: drafts termly report comments and lesson plans for a teacher to approve | Gateway built | ~31% planning time saved in a UK trial of 259 teachers; names pseudonymised before sending |
| 9 | **Smart waitlist auto-offer** with a time-limited hold | Partly built | |
| 10 | **Outage-resilient online classes**: automatic credit when a session fails, low-bandwidth mode | Not built | 281 major outages in two months (NCC) |

Not recommended, and against MAM's own refusals:
- audio AI that scores a child's playing;
- rankings of children. The studio leaderboard does this today; the
  owner decides ⚖️.

## 4. Order of work

Each step ships alone, keeps the suite green, and has a runbook with an owner
and a version date, per the organisation's operating standard.

| Step | What | Size |
|---|---|---|
| 0 | ✅ Libraries into 15 modules with measured boundaries · ✅ nine security holes closed | done |
| 1 | **Operations baseline**: cron heartbeat and health alerts, off-site backup with a restore drill, checkout never fetches FX live, no per-request migration on MySQL, isolated job sweeps, an HTML 500 page, opcache confirmed, roles memoised (removes 73 of the dashboard's 122 queries) | 1–2 weeks |
| 2 | **Money safety on v1**: recoverable settlement (outbox job), refunds that reverse fee credits, Flutterwave parity, correct console money figures | 1–2 weeks |
| 3 | **Tooling**: PHP ≥ 8.2, PHPStan baseline, Rector dry-run, a deploy pipeline with release folders and an explicit migrate step | 1–2 weeks |
| 4 | **One migration source**: one file per migration, baseline frozen at v108, MySQL schema generated and checked | 1 week |
| 5 | **Identity module onto the corrected model**, live data per `docs/live-data-migration-plan.md` (review queues for every ambiguous person) | 3–4 weeks |
| 6 | **Teaching and guardianship**: `cohort_staff`, `mam_teaches()`, dated guardianships with age review | 2–3 weeks |
| 7 | **Finance module** onto accounts, invoices, allocations and ledger | 4–6 weeks |
| 8 | **Learning module** onto one scoring pipeline: first wire ratification, moderation and appeals into the console, route marking-sheet marks into assessments, version rubrics | 4–6 weeks |
| 9 | **Routes and the 137 admin actions into their modules**: one write path, deny-by-default everywhere | 2–3 weeks |
| 10 | **Smart features**, top of §3 first, as their modules land | ongoing |

## 5. Fixed already (2026-11-28)

Each was verified against a local copy and is pinned by
`test_access_hardening.php`:

1. Any instructor could join any class's meeting.
2. Any instructor could open any student's ID card.
3. A manager-tier admin could mark an application paid without a payment;
   16 actions had no permission entry (now deny by default).
4. The break-glass login had no limit on guesses.
5. Any admin tier could export every user, payment and applicant.
6. Exported CSV cells could run as spreadsheet formulas.
7. Admin create-user reported a failed invite as sent.
8. A billing-only guardian received the child's marks and attendance.
9. Guardians could replay recordings of a child playing (`takes`), and any
   guardian could change consent.
10. **Learning:** a perfect teach-back counted as 5% in the mastery score
    (stored 0–5, divided by 100).
11. **Learning:** a cohort rank and percentile were sent to students, to
    guardians and to the printable report, against the academy's refusal
    to rank children.
12. **Identity (found by driving /apply in a browser):** a parent applying
    for a child with their own email **rewrote the parent's record into the
    child's**, and enrolment then put the child's course in the parent's
    account. Such an application is now **held** (schema v109,
    `applications.identity_hold`):
    - the existing person is left untouched;
    - the submitted identity is kept on the application;
    - settlement records the money but makes no account from it;
    - marking paid, Auditer placement and Complete enrolment all refuse until
      the office ticks "same person";
    - a different person must get their own email until the identity module
      lands.

    `test_identity_hold.php`.
13. An admin could link a student as their own guardian, which also gave the
    student's login the parent role.
14. The student ID-card email crashed with a TypeError on every send, so no
    card email was ever delivered.
15. **Finance (the finance audit, §2.3):** settlement recoverable with a
    console Finish; refunds give the invoice balance back; adult learners
    invoiced and paying online; console money like with like; bank
    confirmations through the one settlement; unique-only "already recorded";
    Flutterwave retries, duplicate and NGN-only refusals; invoice USD
    figures ~1000× too small (with a repair), the guardian Pay button opening
    the wrong child, and online-pay-off showing unusable methods.
    `test_finance_fixes.php`.
16. **Guardian threads never notified anybody**: the notice's link was an
    array, a TypeError the post swallowed. Each participant now gets a link to
    their own screen (an instructor has no thread screen yet, so theirs opens
    the portal).

17. **Identity module (step 5) built** — schema v114, the copy (report
    first), dual-write from every account-making path, sign-in by username
    or email with "Who's signing in?" after the password, managed (under-13)
    recovery through the guardian portal or the office, the console Identity
    review queue, guardianship review at 18, and a child's copy of
    admissions mail. Runbook in `docs/live-data-migration-plan.md`.
    `test_identity_module.php`.
18. **Password-reset single use is atomic** (from the security list below):
    the link is claimed by compare-and-set before the password is written.

19. **Admissions model** — schema v115: one header per application across
    every way in (year-round, summer, Scholars Initiative, faculty) beside the
    old tables, one stage machine keyed by kind in family words, decisions
    with history and aid, a family-letter outbox, the one conversion writer
    (`mam_admission_convert`: account, guardian, class with the vetting gate,
    the placement's fee invoice with the aid, card, enrolled) used by
    settlement, Complete enrolment, summer and the Auditer placement,
    person-keyed duplicate detection, the copy (report first) with a review
    queue, /status redesigned as one timeline for every kind, and one
    Admissions list in the console. Grand Musician is one instrument in all
    three expressions (owner's decision). `test_admissions_model.php`; runbook
    in `docs/live-data-migration-plan.md`. Remaining: the old /tuition charge
    is kept beside the invoice for applications not yet converted; bursary
    requests stay in the guardian portal. (The per-kind console screens now
    write through the model, and `intake_term_id` is filled: item 21.)

20. **Offline payments, two people** (schema v116,
    `api/modules/finance/lib/offline-payments.php`,
    `test_offline_payments.php`). Taking "Paid" off the Decision card left no
    way to say cash had arrived; and two single-person paths still credited
    money on one word (`fee_payment_record`, `payment_confirm_bank`). Now, as
    in NGG: one member of staff RECORDS cash, a transfer, a deposit or POS with
    evidence (the family gets a numbered acknowledgement, not a receipt); a
    DIFFERENT member of staff with `fees` — not the recorder, not the payer —
    retypes the reference and amount, and only then is it credited and a
    numbered receipt sent. Covers fee invoices, the $5 registration fee, the
    old /tuition charge and store-order transfers (through
    `mam_payment_settle()`). Both single-person paths are retired.
    ⚖️ **Owner decision:** `fees` is super-tier only, so if one person holds
    it, nothing recorded can be checked. The console says so rather than
    allowing a self-check; who is the second holder is the owner's call (§6).

21. **Loose ends (2026-11-29).** Each with tests; items 2, 3a and 6 checked
    in a browser.
    - **Midnight-flaky tests:** six instructor/student portal assertions
      failed near midnight Lagos time; the fixtures used a UTC day while the
      product uses the Lagos one. Fixed in the fixtures, and the product where
      it was wrong in the same hour: the practice room filed and counted
      practice on the UTC day, and a session QR expired an hour late.
    - **Admissions money line** says "waiting for a second check" for a
      registration fee with a pending office record (one helper).
    - **Per-kind console writes through the model:** the Faculty screen
      (`mam_faculty_set_status`: reopen, decline with a reason and a letter,
      approve through the one conversion writer) and the year-round cancel
      (`mam_admissions_cancel`); year-round and summer decisions already did.
    - **`intake_term_id`** from authored academic terms, NULL with the label
      otherwise.
    - **Fee receipts** say "your fees" to an adult learner, the child's name
      to a guardian.
    - **BI** no longer counts a Paystack-reported refund as revenue.
    - **Guardian class view** shows the child's marked class-space work under
      the `reports` grant.

Still open from the browser run:
- **Session times are an hour apart** between the admin timetable (Lagos
  time) and student check-in (read as UTC), so check-in opens at the wrong
  time.
- **Opening an application in the console creates an empty cohort.**
- **Work marked in a class space never reaches the Marking queue or the
  student's Learn screen.**
- **The instructor "Book your interview" link is a dead end:** it leads to
  the student $5 booking page.
- **The card-payment fallback message is wrong**, and the bank-transfer
  choice sends no bank details.

Still open from the security review (medium and low):
- child headshots are public and survive erasure;
- an open redirect after login;
- Apache may mark API responses as publicly cacheable;
- integration secrets are stored in plaintext in settings;
- debug tokens are passed in the query string;
- any instructor can read every material file.

### 5.x UX quick wins (2026-11-28, `api/tests/test_ux_quickwins.php`)

From the UX research; each was reproduced in a browser at 390×844 before the
fix and checked after it (screenshots in the working notes, not committed).

- **Apply, card refused (6).** `config-public` now says whether card can be
  taken (`payment_methods`, from `mam_paystack_configured()`), and the wizard
  hides Card when it cannot. If the card step still fails, the applicant sees
  the reference, the server's own sentence, and is switched to bank transfer.
  The idempotency key is saved with the draft, so a retry or a reload reuses
  the application instead of making a second one.
- **Marking sheet (7).** Every criterion can now be opened and marked (only
  the first could before). Save is refused, on the client and in
  `POST /api/instructor/feedback` (`mam_marking_rubric_refusal()`), until each
  criterion has a mark or an explicit "Not assessed"; the submission stays on
  the queue.
- **Termly report (8).** The comment is required (`comment_required`), shown
  beside the box; "Sent to the Examinations panel" appears only when the
  route answers `sent: true`.
- **Times (9).** Portal payloads send session times with `+01:00`
  (`mam_session_iso_payload()`); `P.timeLagos` / `P.dateTimeLagos` format in
  Africa/Lagos and label it "WAT" in all three portals.
- **Enrol this student (11).** A confirmation step shows the payment status
  ("No payment recorded" in a warning) and the class, and must be ticked (the
  handler refuses otherwise). The programme default follows the applicant's
  date of birth, and the select no longer falls back to its first option, which
  was putting adults into KTAMS. The follow-up names Teaching → Enrol & staffing.
- **Admissions labels (14).** One chip per status, labelled from
  `mam_console_status_vocabulary()` like the list and "Now:"; the chips add up
  to the total (an "Other" chip catches unknown values).
- **Settings (15).** Read-only with a sentence for an admin without the
  `settings` capability; Save is not offered.
- **Email typo (16).** "Did you mean…?" blocks Continue on /apply until the
  suggestion is taken or "No, keep what I typed" is pressed. The summer,
  scholarship and instructor forms have no typo helper, so nothing to block.
- **Date of birth (17).** `mam_dob_problem()` / `mam_dob_message()`: "Date of
  birth can't be in the future." on /apply and /summer, server and client.
  The summer form used to read a future date as an age.
- **Consents (19).** Schema **v112**: `student_consents.*_decided_at`. A consent
  is agreed, declined or **not answered yet**; the guardian screen says so, and
  pressing one consent no longer records the other two as "no". Rows nobody
  wrote (`updated_by` NULL) read as unanswered. The gate is still default-deny.
- **/tuition (21).** An `INV-` reference is recognised and sent to the family
  portal, with a link.
- **Guardian messages (22).** The two `window.prompt()` boxes (new message,
  report appeal) are an in-page form: child, subject, message, inline errors.
- **Weight (24).** Headers and footers use a 6 KB PNG (`assets/img/mam-academy-logo-96.png`,
  plus WebP) instead of the 149 KB SVG; the SVG stays for the favicon and
  structured data. The homepage film no longer autoplays at ≤768px.
- **Words (25).** Term codes read "First term (Jan–Apr) 2026" (`P.termName`);
  the student ID card says "Valid until Nov 2027"; a parent applying for a
  child is thanked by name; the legacy /thank-you no longer prints
  "Reference: pending"; the instructor home uses one 12-hour clock; the
  sign-in button has its fill back.

### 5.y The portals' classic dashboards are retired (2026-11-30)

- **Student** (`test_student_classic_retired.php`) and **instructor**
  (`test_instructor_classic_retired.php`) `classic.html` are now redirects
  that forward their `#tab` through ONE map in each portal's app. Every
  capability has a v2 screen with one read provider; inventories, deliberate
  drops and owner decisions in `docs/design/2026-08-portal-redesign/BUILD-NOTES-{student,instructor}-classic-retirement.md`.
- **Teaching (§2.2), finished on the instructor side:** the session-scoped
  routes (register, bulk register, check-in QR) ask `mam_teaches_session()`, so
  a cover takes the register they were booked for; the class timetable asks the
  new `mam_teaches_class()` (a session cover does not move or cancel the class's
  other sessions); gradebook writes ask the new `mam_teaches_enrolment()`; and
  the marking sheet and every write after it ask one rule,
  `mam_iportal_may_mark()`.
- The instructor's series preview and create both come from `mam_sched_slots()`;
  announcements are screened by `mam_space_screen()` (`mam_lms_announce()`).

## 6. Decisions waiting on the owner ⚖️

1. **Billing currency per family** (invoices default to USD while every card
   charge is in NGN), and **which gateway takes USD** from the diaspora.
2. **Child login for young children**: username and password only, or also a
   printable QR badge?
3. **Academy email addresses for students**: not needed for NGG parity, since
   NGG uses the student's own address. Build it only if wanted, as a
   separately consented feature.
4. **The studio leaderboard**, which ranks children by a microphone score.
5. **Who reviews the identity queue** during the move: the merged
   parent/child records found in real data.
6. **Name the safeguarding officer and switch the vetting gate to
   `enforce`** (outstanding from the handoff).
7. **File the Data Privacy Impact Assessment** required by GAID 2025
   Art. 28(3)(m) for student records.
8. **Who is the second holder of the Fees permission.** An offline payment
   (cash, transfer, deposit, POS) is checked by somebody other than whoever
   recorded it. `fees` is super-tier only; with one holder, recorded money
   waits for ever. Name a second super admin (or decide the `fees` tier).
9. **Letters from the Faculty screen.** Since it writes through the admissions
   model, declining a candidate sends the decline letter with the reason, and
   approving sends a welcome letter (beside the account invitation). Before,
   the screen sent neither. Keep, or turn the letters off for faculty?
10. **A lost card dispute (`dispute_lost`) still counts as paid** on the console
    and in BI: `MAM_CONSOLE_PAID` excludes only `refunded`. Should money a bank
    took back in a chargeback leave Collected too?
11. **The office's cancel sends no letter** (as before). Should a family be
    told when the office closes their application as withdrawn?
