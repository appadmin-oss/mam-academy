# Admissions decisions — the guided decision flow (2026-11-30)

The owner's request: "Make acceptance smarter. Status should not just be
dropdowns." The console card decided an application with a "Move to: Choose
the next step…" select and a reason box. It now draws what the server says
is open: a stage stepper, a readiness checklist, and the moves allowed from
here, each with its consequence, one of them recommended, the refused ones
listed with their reason and where to fix it.

Code: `api/modules/admissions/lib/admission-decide.php` (schema v117), the
panel `partials/admin-console/_admissions-decide.php`, the handlers `adm_act`
and `adm_bulk` in `admin/index.php`, the family's answer on `/status`
(`POST /api/application/offer`), in the guardian portal (`/api/parent/offers`)
and on the one-tap page `/offer`. Tests: `api/tests/test_admissions_decisions.php`.

## What was looked at

- **Slate (Technolutions)** — decision release overview
  (knowledge.technolutions.net/docs/decision-release-overview) and university
  Slate manuals: Vanderbilt "Slate Decision Management", Brandeis "Decision
  codes and tracking admission offers", Wisconsin "Admitted Applicant Decision
  Reply Form", Colorado graduate school bin guides, UGA GradSlate operations.
- **Ellucian Banner / Recruit** — decision codes, confirmation deposits, offer
  expiry, as described in the same institutional manuals.
- **NGG** (`api/_lib/domain/admin2.php` on `claude/eager-maxwell-o370th`, lines
  ~815–1600): `admin_applications_set_status`, `application_default_line`,
  `application_tell`, `admin_applications_message`, `app_convert`,
  `admin_application_offer_centre`, `app_offer_by_token`,
  `public_centre_offer_answer`, `public_centre_offer_page`.

## What was adopted, and where

| # | Practice | Source | Here |
|---|---|---|---|
| 1 | A reader works a queue; the decision is a separate, deliberate act with a code | Slate reader bins, decision codes | `mam_adm_next_actions()`: moves named by verb ("Make an offer", "Put on the waiting list", "Not this intake", "Book the assessment", "Close as duplicate", "Enrol"), never a status select |
| 2 | A refusal carries a reason code AND the words the applicant reads | Slate decision codes + letters tied to codes | `mam_adm_decline_codes()` per kind; `admission_decisions.reason_code` beside `reason_for_family`; the code fills an editable sentence |
| 3 | The letter is tied to the decision and previewed | Slate decision letters | the offer / waiting-list composers preview the letter built by the same function that sends it (`mam_adm_letter_preview`) |
| 4 | Decide ≠ release: a decision is entered, then released to the status page and email, singly or in a batch; "decided, not released" is its own bin | Slate decision release | `held_at` / `released_at` (v117); "Hold it — release later"; `release` is a move and a bulk move; the "Decided, not released" tab. A held decision is invisible on /status (it reads "under review") and never lapses |
| 5 | Decision history is never overwritten | Slate decisions | kept: a new decision supersedes (`superseded_at`) |
| 6 | The applicant replies to an offer with accept / decline by a date | Slate reply forms; Banner confirmation | `/status`, the guardian portal and `/offer`; `expires_at` default `admissions_offer_days` (14); the answer recorded on the decision (`response`, `responded_at`, `response_via`) |
| 7 | Outcomes after the offer: accepted, declined, no response by the deadline, withdrew after accepting | Brandeis decision codes (Admit/Decline, Admit/Drop, Admit/Deposit/Withdraw) | `response` = accepted / declined / expired / withdrew / wait |
| 8 | An unanswered offer lapses at its deadline | Slate "Admit/Drop" | `mam_adm_offer_expiry_sweep()` in the nightly job: closed as expired, with a letter saying the OFFER lapsed and when |
| 9 | Waitlisted applicants leave the reviewers' queue; the list has a position and a release path | Slate bins | the Open tab excludes the waiting list (its own tab); the waiting-list composer shows the position; an offer is recommended for the first on the list when a seat is free in their class |
| 10 | One decision email per applicant per day | Slate refuses a second decision email within 24h | `mam_adm_notify()`: the same decision letter sent (or still being retried) in the last 24 hours is recorded as skipped (`sent_within_24h`); a different outcome is a correction and goes |
| 11 | "Accept" is never a bare status; accepting is making the student | NGG `admin_applications_set_status` → `use_convert` | the console has no "accepted" status to set: the family's yes is recorded (offer accepted) and **Enrol** is the conversion (`mam_admission_convert`). An enrolled application has no moves left |
| 12 | Every decision tells the family, in the desk's words or a standard line; `notify:false` files quietly; "reviewing" says nothing | NGG `application_default_line`, `application_tell` | each composer: "Now" (letter), "Hold it", "File quietly" (decided and shown, no letter). Start the review sends nothing. Letters and questions are kept on the application (`admission_notices`, `admission_events` `asked`), shown in its History |
| 13 | Ask the applicant for something without deciding; refuse with no address ("call them"); report a mail that did not go | NGG `admin_applications_message` | **Ask the family for something**: emails, moves a new application to under review, records the question; blocked with "No email address — call them instead"; says when the mail did not go |
| 14 | When the chosen place is full, offer an alternative with room; the family answers with one tap; claimed by compare-and-set; "wait" → waiting list; the answer page is a plain no-JS form with POST buttons so a link scanner answers nothing | NGG `admin_application_offer_centre`, `public_centre_offer_answer`, `public_centre_offer_page` | `mam_adm_alternatives()` lists the course's other classes with seats; the offer composer offers one (`reason_code = alternative`); the letter carries a one-tap link to `/offer` (GET shows, only POST answers; CSRF, throttled); `mam_adm_record_response()` claims the answer with `UPDATE … WHERE response IS NULL`; "We would rather wait for our first choice" → waiting list |
| 15 | Re-check eligibility at conversion time | NGG `app_convert` (age) | the offer and Enrol carry a caution when the applicant has turned 18 since a guardian applied, or is 16+ on KTAMS |
| 16 | Conversion is idempotent | NGG `app_convert` | once enrolled the card offers nothing; `mam_admission_convert` / `mam_enrol_complete` find the existing learner |
| 17 | The list shows "already ours" and earlier applications; an "unfinished" filter | NGG `admin_applications_list` | pills "Already ours" and "N earlier"; the "Accepted, not enrolled" tab |

## What was deliberately not adopted

- **Yes converts at once, as the offering staff member** (NGG). Here an
  accepted offer still waits for payment — the year-round placement is billed
  by the invoice or the old /tuition charge, and settlement converts. The
  family's yes moves the stage to *offer accepted* and shows the next step
  (pay). The office's Enrol button remains the conversion.
- **A confirmation deposit with the acceptance** (Banner, Slate). Not built:
  the $5 registration already exists and tuition holds the place. Owner's
  decision (below).
- **Second-person confirmation before release** (Slate's check bin). Not
  built: any admissions admin may release. Owner's decision.
- **Scheduled batch release at a set time** (Slate). A batch can be released
  now (bulk *Release the decision*); scheduling it is not built.
- **Notifying the offering staff member when the family answers** (NGG push
  notification). The answer is audited and shown on the card and the list;
  there is no per-staff push.
- **Automatic waitlist promotion** of admissions. The card recommends the offer
  for the first on the waiting list when a seat is free; it never makes it.

## Rules kept

- The server decides. `mam_adm_act()` re-asks `mam_adm_next_actions()` before
  any move, so a refused move is refused whatever the form posted.
- No second implementation: every move goes through `mam_adm_decide`,
  `mam_adm_transition`, `mam_admission_convert` or `mam_faculty_set_status`.
  The superseded handlers (`app_status`, `summer_set_status`, `adm_decide`,
  `adm_transition`, `adm_convert`, `adm_accept_offer`, `adm_close_duplicate`)
  are gone, so a stale select form is refused by deny-by-default.
- Nothing decides on its own. The recommendation is a suggestion; the AI
  placement suggestion is off unless `ai_provider` is set, asked for on
  purpose, labelled "Suggestion — not a decision", and writes nothing; the
  expiry sweep acts only on a date a person wrote into the offer.
- A refusal is never bulk and never held (it closes the application).

## Owner decisions

1. **Default offer expiry** — 14 days (`admissions_offer_days`). Shorter for a
   term about to start?
2. **Deposit on acceptance** — not required. Should accepting require the
   tuition (or a deposit) within the window, or is a yes enough to hold the
   place until the invoice is due?
3. **Second check before release** — should releasing a decision need a
   second admissions person, as offline payments do?
4. **Scheduled release** — wanted (e.g. all offers for an intake at 9:00 on a
   set day)?
5. **Yes converts immediately** (NGG) or **after payment** (as built)?
