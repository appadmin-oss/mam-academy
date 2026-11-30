# Build notes — retiring the student classic dashboard (2026-11-30)

`portal/student/classic.html` was the ~3,100-line legacy student dashboard
(23 tabs, ~40 API calls) that stayed live beside the redesigned portal because
it still served what the redesign had not rebuilt. Every capability it carried
now lives in the student portal v2 (`portal/student/`), inside one of the five
destinations from `HANDOFF-student-guardian.md` §2 — **Home · Train · Learn ·
Attend · More** — and `classic.html` is a small page that forwards to it.

Guarded by `api/tests/test_student_classic_retired.php`, which holds this
inventory to the code: every classic API call is either carried by the v2
portal or listed below as a deliberate drop; every old `#tab` maps onto a v2
screen; nothing links to the retired page.

## How it is built

- **One read provider per screen** in `api/modules/portals/lib/student-portal.php`
  (`GET /api/student/portal?screen=…`): `work`, `courses`, `syllabus`, `notices`,
  `reschedule`, `recitals`, `orders`, `support`, `account`, `applications`.
  `MAM_SPORTAL_HOME_OF` says which destination each sits in.
- **No new business logic.** Where the classic page's data came from SQL written
  inline in a route, that SQL moved into the lib that owns the table and the
  route now calls it, so the route and the screen read ONE source:
  `mam_student_assignments()`, `mam_student_upcoming_sessions()` (lms.php),
  `mam_reschedule_student_view()` (reschedule.php), `mam_recital_student_view()`
  (recital.php), `mam_surveys_for_student()` (support.php), `mam_referral_view()`
  (referrals.php), `mam_student_applications()` (admissions.php),
  `mam_student_payments()` (payments.php), `mam_store_orders_for_student()` (store.php).
- **Writes stay on the routes they always used** (`student/submit`,
  `student/assignment-complete`, `student/tickets`, `auth/change-password`, …).
  Every write goes through `write()`, which now puts a failure **beside the
  control that failed** (`role="alert"`, the field marked `aria-invalid` and
  focused) and falls back to the toast only when the control has gone.
- **No `style=` anywhere**, including from JS. Bars (challenges, the Auditer
  report) use the `[data-pct]` table.
- **Old links.** `LEGACY_HASH` in `assets/js/portal-student.js` is the one map
  from classic tab names to v2 screens. `classic.html` forwards its hash; the
  portal resolves it, so links already sent in notifications and emails
  (`/portal/student/#payments`, `#learning`, `#checkin`, `#attendance`) land on
  the right screen. New mail links the v2 names. A bare `/portal/student/classic.html`
  lands on the portal, which (as before, `portal.js`) resumes the reader's last screen.

## Inventory — every classic tab

| Classic tab | What it did | Where it lives in v2 | Notes |
|---|---|---|---|
| `#overview` | Greeting, KPIs, latest application, active learning, AI note, survey banner, temp-password banner | **Home** | Next step + class + streak were already there. "Also needs you" now carries: work to hand in, a temporary password, a survey waiting. Applications → More › Applications. AI note **dropped** (below). KPI tiles dropped as duplicates of what each screen states. |
| `#prepare` | Pre-class prep + teach-back | **Train** | Already rebuilt (2026-09). |
| `#learning` | Courses & results, certificates, attendance roll-up | **Learn** (+ Learn › Courses) | Certificates on Courses; attendance on Attend. |
| `#courses` | Course table, add a course, waitlists, per-course syllabus + results | **Learn › Courses** | Add a course (`student/add-course`, waitlisted answer stated with queue position), leave a waitlist, certificates (open + verify), "See the weeks" → Syllabus. Per-course raw scores **dropped** (below). |
| `#curriculum` | Programme syllabus, programme switcher | **Learn › Syllabus** | Only a programme the student is enrolled on is shown, whatever is asked for. |
| `#assignments` | To do / completed, hand in a link or record a take, mark done, submission status + feedback + timestamped notes | **Learn › Your work** | Task-first: *To hand in* (overdue · another go · due) → *With your teacher* → *Marked* → *Done*. Hand in a link or record a take (take-recorder.js), mark done / reopen, the teacher's words and timestamped notes (seekable on the recording). The per-criterion rubric marks are **not** shown (below). |
| `#practice` | Practice log, insights, practice coach (AI), challenges | **Train** | Log was already there. Personal challenges added (own targets, no comparison, bar via `data-pct`). Practice tip (AI) on demand, only when the academy has AI on, labelled as AI. Classic "insights" duplicated the 7-day figures Train already shows. |
| `#repertoire` | Pieces + status | **More › Repertoire** | Already rebuilt. |
| `#recitals` | Open calls, put a piece forward, withdraw | **More › Recitals** | Offerable pieces decided by the server (`mam_recital_student_view`); with none, the screen says why and opens Repertoire. |
| `#checkin` | Today, check in, clock out, next class + readiness, XP, attendance streak, achievements, accountability, one-tap page link | **Attend** | Check-in/clock-out/window were already there; added the attendance streak ("In a row"), milestones (achievements, celebrated once per device), the `/checkin` one-tap link. Accountability exceptions are on Fees. XP **dropped** (below). |
| `#classes` | Classes + upcoming sessions + Google Calendar link | **Attend** | "Coming up" list. Calendar: the More sheet's calendar subscription (Google / Apple / Outlook) replaces the per-session Google link. |
| `#attendance` | Session-by-session record, make-up classes | **Attend** | Already rebuilt (record + make-up suggestions with the §3.5 rule). |
| `#reschedule` | Ask to move a session, quote, cancel, pay from wallet | **Attend › Move a class** | Quote, request, cancel. Paying the fee from a wallet **dropped** (below). |
| `#grades` | GPA, mean score, results table, term trend, mastery card | **Learn** (band) + **Learn › Courses** (outcome) | The band comes only through `mam_mastery_publishable()`. GPA / mean / totals / trend **dropped** (below). |
| `#progress` | "My MAM Journey" composite, class summary, lesson timeline, upcoming, assessment records, certificates, session progress reports, share with guardian | **Learn** (teacher's notes, lessons, certificates) + **More › Your account** (share links) | Session reports → Learn "Notes from your teacher". Share links: make (shown once), list, remove. The client-side composite and assessment records **dropped** (below). |
| `#auditer` | Auditer report / placement validity / checklist | **More › Applications** | Report dimensions as bars, recommended pathway, valid-until / expired (book again) / checklist link. |
| `#applications` | Applications table + invoice links | **More › Applications** | Plus "Start a new application" (the classic top-bar button). |
| `#payments` | Outstanding, pay tuition, referral card, payment history + receipts | **More › Fees & payments** | Tuition on an application: Pay online through the existing `payment/initialize` route, which REDIRECTS to the gateway; an invoiced placement answers `pay_by_invoice` and is paid by its invoice. Payment history with receipt links. Referral → Your account. |
| `#orders` | Store orders, pay pending | **More › Store orders** | Pending → "Pay in the store". |
| `#announcements` | Announcements + resources | **Home › Notices** (and More › Notices) | Home still shows the latest three, with "All notices and resources". |
| `#profile` | Photo, name/phone, change password, active sessions | **More › Your account** | Photo through the first-party headshot store (headshot.js), details, password, where you are signed in (sign out one / everywhere else). |
| `#support` | Feedback, surveys, help tickets + thread + reply | **More › Help & feedback** | Ask for help / Surveys / Feedback. A safety worry is pointed at "Worried about something?" (safeguarding), not a ticket. |
| `#handbook` | Student handbook (static) | **More › Student handbook** | The academy's wording, verbatim, as an inert `<template>` in `index.html`. |

Also on the classic page and accounted for: the **Practice Studio** link (More
sheet), **Display & access** / theme (v2's a11y screen), **sign out** (More),
the notification bell (not on v2; notifications still arrive by email —
owner decision 6 below), the command palette and live clock (dropped: chrome,
not capability).

## Inventory — every classic API call

| Call | v2 |
|---|---|
| `student/session-attendance` | Attend provider (`mam_sportal_attend`) |
| `student/surveys` | Help provider (`mam_surveys_for_student`) + POST from the app |
| `student/upcoming-sessions` | Attend + Reschedule providers (`mam_student_upcoming_sessions`) |
| `student/curriculum`, `course/outline` | Syllabus provider (`mam_lms_full_program_curriculum`, which builds each course's outline) |
| `courses` | Courses provider (`mam_lms_catalog`) |
| `student/add-course`, `student/waitlist` | Courses (POST from the app; list via `mam_lms_student_waitlists`) |
| `student/courses` | Courses provider (`mam_lms_student_courses`, outcome only) |
| `student/recitals` | Recitals provider (`mam_recital_student_view`) + POST |
| `student/repertoire` | Repertoire (unchanged) |
| `student/challenges` | Train provider (`mam_challenge_list`) + POST |
| `student/practice-log`, `student/practice-coach` | Train |
| `student/assignment-complete`, `student/submit` (+ `student/take` via take-recorder.js) | Your work |
| `student/submissions` | Your work provider (`mam_lms_student_submissions`, `mam_lms_markers`) |
| `student/makeup` | Attend provider (`mam_makeup_suggestions`) |
| `student/checkin`, `student/accountability` | Attend / Fees (unchanged) |
| `student/mastery` | Learn provider (`mam_mastery_publishable`) |
| `student/preclass` | Train (unchanged) |
| `student/reschedule` | Reschedule provider (`mam_reschedule_student_view`) + POST quote/create/cancel |
| `referrals` | Account provider (`mam_referral_view`) |
| `payment/initialize` | Fees (`MAM_API.initializePayment`, redirect) |
| `student/avatar`, `student/update-profile`, `auth/change-password`, `auth/sessions`, `auth/revoke-session`, `auth/revoke-others`, `upload/headshot` | Your account |
| `student/progress` | Your account (make / remove share links); list via `mam_progress_tokens_for_student` |
| `student/session-reports` | Learn provider (`mam_student_session_reports`) |
| `student/feedback`, `student/tickets` | Help & feedback |
| `/api/invoice/…`, `/api/certificate/…` | Applications, Fees, Courses |

## Dropped on purpose — and why

- **`student/grades` — GPA, a mean score and a term trend.** A 4.0 GPA and a
  mean to one decimal are exactly the thin composite `mam_mastery_publishable()`
  exists to withhold (handoff §2.2: "a band, never a decimal"; gotcha #12). The
  student's standing is Learn's band; Courses carries each course's finalised
  **outcome** (passed / not passed). The route stays (nothing else calls it).
- **`student/assessments` — per-component raw scores and a weighted total.**
  Same reason: the weighted "standing" is a composite, and the per-component
  scores are the raw inputs to it. (Marked class-space work, a teacher's words
  on handed-in work and the band are all still shown.)
- **The per-criterion rubric marks on handed-in work** (`feedback.rubric_json`)
  are not sent: the marking sheet's own rule (`MAM_MARKING_PUBLISH_NOTICE`) is
  that marks on a performance stay unpublished until the Examinations panel
  ratifies them. They reach the student on the ratified termly report. The
  screen says so (`marks_rule`). The classic page did not show them either.
- **`student/ai-narrative` — the AI "progress note".** It composes a note from raw course totals
  (`results.total_score`), so it could restate to a child the very figure the
  coverage floor withholds — and it reads as the academy's judgement. The
  practice tip (from practice logs only) is kept, on demand and labelled.
- **"My MAM Journey" composite** (classic `#progress`): a mastery percentage
  averaged in the browser from assessment and rubric scores — a client-computed
  composite, which §2.2 and the portal's own rule ("this file does not
  re-derive a mastery figure") both refuse.
- **XP points** (classic `#checkin`). Extrinsic points for a child; the handoff
  keeps the personal streak as a commitment device and refuses the rest of the
  gamification layer (§2.3, Children's Code). The attendance streak and the
  milestones (personal, never ranked) are kept.
- **Paying a reschedule fee from the wallet.** Students have no wallet (it
  became instructor earnings, "portal brief" #12); the button could only fail.
  A request waiting on a fee says the office will tell them how to pay.
- **`student/dashboard` — one request per screen.** The 14-section bundle is replaced by one
  provider per screen. The route stays for now (unused by any page).
- **`payment/verify` — the gateway redirect.** The classic page opened Paystack's inline popup
  and verified on its callback; v2 follows the redirect (as fee invoices do),
  and `/thank-you` verifies on return.
- **The cohort leaderboard** was refused and removed in 2026-09 (§2.3); the
  guard in `test_engagement2.php` now points at the v2 surface.
- **The wallet** — students have none (see above); classic no longer showed it.
- **KTAMS "kid hero"** (a playful practice card and a four-level roadmap): a
  styling variant, not a capability; its practice entry point is Train and its
  level is on Courses. Owner decision 4 below.
- **Live clock, command palette, per-session Google Calendar link** — chrome;
  the calendar subscription on the More sheet replaces the per-session link.

## Tests moved, not deleted

| Guarantee | Was asserted against | Now asserted against |
|---|---|---|
| The portal links the one-tap `/checkin` page (`test_checkin_page.php`) | classic Check-in tab | v2 Attend |
| Empty states offer an action; "not applied yet" links `/apply`; no-sessions attendance is null, never 0% (`test_dashboard_nulls.php`) | classic | v2 (Orders → library, Applications → `/apply`, `kpi(null)` → "—") |
| No cohort board (`test_engagement2.php`) | classic | v2 app + markup |
| Every control named; share-expiry and referral fields named; a failed challenges / referral / submissions read says so; the copy message follows the real result; errors through the shared translator; the boot redirect exits early; a failed boot resolves and offers Try again (`test_portal_forms.php`) | classic | v2 — `<label for>` on every control the rebuilt screens render (asserted by id), and the provider flags (`submissions_unavailable`, `referral_unavailable`, `challenges: null`) that let a screen say "could not check" instead of painting blank |
| The redesign links the classic page and it links back; the back-strip is a class (`test_student_portal_ui.php`) | — | inverted: the redesign does NOT link it; the page forwards; it carries no style attribute |

## Owner decisions

1. **Grade letters and GPA.** v2 shows a course's outcome and the mastery band,
   never the grade letter, GPA, mean or totals. If the academy wants students
   to see a ratified letter grade, it should arrive like the termly report does
   (ratified), not from `results` directly.
2. **The handbook's money clauses.** The ported handbook says outstanding
   obligations "may restrict access to services, assessments or
   certifications" and "portal access may be suspended". The portal states,
   per handoff §3.4, "Nothing is withheld from a student over money", and no
   mechanism exists to suspend over money. The handbook text was ported
   verbatim; the academy should reconcile the wording.
3. **Referral rewards** still credit `wallet_ledger` (`mam_referral_reward`),
   a balance students cannot see or spend. The screen says the office applies
   a tuition credit; the mechanism should match.
4. **KTAMS presentation.** The classic page had a child variant (emoji copy,
   a playful hero, a level roadmap). v2 is one design for every learner; say if
   under-16s should get a variant.
5. **`student/dashboard`, `student/grades`, `student/assessments`,
   `student/ai-narrative`** are now called by no page. They are left registered
   (removing routes is a separate change); delete them when nothing external
   depends on them.
6. **Notification bell.** v2 has none (it never did); notifications still go by
   email and the guardian channels. Say if the student portal should get one.

## Browser pass (2026-11-30)

Port 8316, temporary DB (restored afterwards), seeded: a student with an
assignment due, one overdue, one handed in and marked (teacher's words), one
done, a pending + a paid store order, an open recital and a polished piece, an
issued invoice, an application with tuition still to pay, a paid booking fee,
a help ticket, an announcement and a resource. Every screen walked at 390×844
and 1440×900, light and dark: no console errors, no horizontal overflow.
Screenshots in `/home/user/ux/student-classic/`.

- Keyboard through the hand-in: Tab reaches "Hand it in"; Enter opens the
  form and focus lands in the link field; Send with nothing → an alert under
  the field, the field `aria-invalid` and focused; a non-link → its own
  sentence; a real link → handed in, the card re-renders as "With your
  teacher" and focus returns to the card's heading.
- Measured and fixed in the pass: the handbook's notes were `display:flex`, so
  every `<strong>`/`<em>` became its own column at 390 (now block); device
  names were raw user-agent strings (now "Chrome on Linux"); a wrong current
  password read "That did not save. (ref: invalid_current_password)" (now
  "That is not your current password." — a small code→sentence table for this
  portal's own refusals); several equal-weight black buttons on Account (one
  primary per card now).
- Every old `#tab` from the classic page redirects to its screen (#assignments
  → Your work, #payments → Fees, #profile → Your account, #grades → Where I
  stand, #checkin → Attend, …).
