# Rebuild map: every screen from the 2026-12 prototype

Owner's decision (2026-12-09): start all over, all five areas, from the
prototype. Redo the screens (markup, CSS, portal scripts); keep the server
(data, rules, tests). Verify each screen with Faithful against the prototype.

Method, taken from the skills the owner named:

- **Wayfinder (Matt Pocock):** this file is the map. Destination, decisions,
  open questions and out of scope are written down before code.
- **implement-spec:** work in vertical slices. A slice is one screen (or one
  screen family), wired to real data, verified on its own: tests green,
  Faithful run, browser click-through. Done slices are ticked here.
- **Prototype to production:** design tokens come out of the prototype once
  (`src/chrome.css`, `src/portals.css`) and every screen uses them. No React,
  no build step: the site is plain PHP + JS + CSS.
- **Turn into app:** evidence is stated by level, never blurred: *built*,
  *locally verified* (tests + browser), *Faithful-checked*, *on MySQL*.
  Nothing here is deployed by this work.
- **Nex AI hardening:** after each area, a pass over secrets, headers,
  input checks and backups (most already exist; the pass checks the new code).

## Destination

All five areas of the prototype running on real data:

| Area | Prototype hash | Live page |
| --- | --- | --- |
| Teacher | `#teach/…` | `portal/instructor/` |
| Student (9+) | `#learn/…` | `portal/student/` |
| Children (KTAMS 5–8) | `#kids/…` | `portal/student/` (young mode) — see open question 2 |
| Family | `#parent/…` | `portal/parent/` |
| Office | everything else | `admin/console.php` |

Crawled on 2026-12-09: 228 reachable routes, about 140 distinct screens
(the rest are the same screen for another class, student or week).

## Decisions made

1. Screens are redone; server rules and the ~11,000 tests stay. A screen
   whose data the server cannot give yet is not drawn with fake data: it
   either gets its server half built in the same slice, or waits (listed
   below), never a dead button.
2. One token file shared by all five areas, from the prototype.
3. Order: tokens → Teacher → Student → Children → Family → Office. Each area
   ends with the full suite on SQLite AND MariaDB and a hardening pass.
4. Every refusal already in the server stays (no marks to children, no
   cohort ranking, audio-only marking, a student is never in a family
   thread, quiet hours, two-person money checks, and the rest in CLAUDE.md).
   Where the prototype shows something a refusal forbids, the refusal wins
   and `faithful.deviations.json` says why.

## Owner answers (2026-12-09)

1. **Lesson plans: build the approval flow.** New tables and rules: draft →
   submitted → changes asked → approved → taught → logged → signed off. The
   office approves and signs off; the teacher writes and logs. Built in the
   teacher slice, server half first, with its own test file.
2. **Children's portal: its own page, `portal/kids/`.** Own frame, bottom
   bar and screens, as the prototype draws it. A student under
   `MAM_SPORTAL_YOUNG_AGE` is sent there; the server providers are shared
   with the student portal where the data is the same.
3. **Payslips: build them.** A monthly payslip per teacher made from the
   recorded earnings (`wallet_ledger`), frozen once issued, downloadable.
   Payout stays off-platform; a payslip states what was recorded, it moves
   no money.
4. **Expenses and price books: build both.** Expenses: recorded with a
   receipt, checked by a second person (the offline-payments rule). Price
   books: named price lists per centre/term; the fee quote reads the
   active book, never a client figure.

## Out of scope

- Deploying anything.
- Changing a server rule to match the prototype.
- WhatsApp sending (no provider configured): the prototype's WhatsApp
  choices appear only once a provider exists.

## Slices

Status: ☐ not started · ◐ in progress · ☑ done (built + tests + browser +
Faithful). "Server" says whether the data exists: **yes**, **part**, **no**.

### Teacher (`#teach`)

| ☐ | Screen | Prototype | Server |
| --- | --- | --- | --- |
| ☐ | Frame: rail, top bar, account menu, phone drawer | all | yes |
| ☐ | Today | `teach/today` | yes |
| ☐ | Timetable (week + list) | `teach/classes` | yes |
| ☐ | A class: overview | `teach/classroom-k*/overview` | yes |
| ☐ | A class: plan | `…/plan` | part → build approval (answer 1) |
| ☐ | A class: register | `…/register`, `teach/register/…` | yes |
| ☐ | A class: classwork | `…/work` | yes |
| ☐ | A class: marks | `…/marks` | yes (bands only) |
| ☐ | A class: people | `…/people` | yes |
| ☐ | Who's here (registers list) | `teach/registers` | yes |
| ☐ | Lesson plans list / one plan | `teach/plans`, `teach/plan/…` | no → build (answer 1) |
| ☐ | Marking queue, marked, teach-backs | `teach/marking…` | yes |
| ☐ | Grade one hand-in (audio-only) | `teach/grade/…` | yes |
| ☐ | Students list | `teach/students` | yes |
| ☐ | A student: standing, lessons, notes, collect | `teach/student/…` | yes |
| ☐ | Progress notes | `teach/notes` | yes |
| ☐ | Termly report | `teach/termly` | yes |
| ☐ | Curriculum | `teach/curriculum` | yes |
| ☐ | Messages | `teach/messages` | yes (family threads) |
| ☐ | Raise a concern | `teach/concern` | yes |
| ☐ | Earnings and clearance | `teach/earnings` | part → build payslips (answer 3) |
| ☐ | Availability | `teach/availability` | yes |
| ☐ | Training | `teach/training` | yes |
| ☐ | Recitals | `teach/recitals` | yes |
| ☐ | Notices and resources | `teach/notices` | yes |
| ☐ | Space (community) | `teach/space` | yes |
| ☐ | Account, Handbook | `teach/account`, `teach/handbook` | yes |
| ☐ | Search, Ask | (bar) | yes |

### Student (`#learn`)

| ☐ | Screen | Prototype | Server |
| --- | --- | --- | --- |
| ☐ | Frame | all | yes |
| ☐ | Today (practice ring, routine, three cards) | `learn/today` | yes |
| ☐ | A class: course, stream, people, my marks | `learn/classroom…` | yes (marks: bands) |
| ☐ | Hand-ins | `learn/handins` | yes |
| ☐ | Practice | `learn/practice` | yes |
| ☐ | Progress | `learn/progress` | yes (band, not raw) |
| ☐ | Challenges | `learn/challenges` | yes |
| ☐ | Repertoire | `learn/repertoire` | yes |
| ☐ | Recitals | `learn/recitals` | yes |
| ☐ | Messages | `learn/messages` | check: students are never in family threads |
| ☐ | My card | `learn/card` | yes |
| ☐ | Store | `learn/store` | yes |
| ☐ | Help and safety | `learn/help` | yes |
| ☐ | Space | `learn/space` | yes |

### Children (`#kids`)

| ☐ | Screen | Prototype | Server |
| --- | --- | --- | --- |
| ☐ | Frame (bottom bar / rail), read-aloud, bigger words | all | yes |
| ☐ | Home | `kids/home` | yes |
| ☐ | Practise (play with the music, log minutes) | `kids/practise`, `kids/play` | yes |
| ☐ | Learn / My music / a lesson | `kids/learn`, `kids/music`, `kids/lesson/N` | yes |
| ☐ | Journey | `kids/journey` | check |
| ☐ | My class | `kids/class`, `kids/classroom` | yes |
| ☐ | Show my teacher | `kids/show` | yes (hand-in) |
| ☐ | More | `kids/more` | yes |
| ☐ | Is something wrong? | `kids/help` | yes (safeguarding) |
| ☐ | Space | `kids/space` | yes |

### Family (`#parent`)

| ☐ | Screen | Prototype | Server |
| --- | --- | --- | --- |
| ☐ | Frame + child switcher | all | yes |
| ☐ | Home (needs you, each child's week, make-ups, summary) | `parent/home` | yes |
| ☐ | Children, a child | `parent/children`, `parent/child-…` | yes |
| ☐ | A child's class | `parent/classroom-…` | yes |
| ☐ | Practice (days, not rows) | `parent/practice-…` | yes |
| ☐ | Reports | `parent/reports…` | yes (ratified only) |
| ☐ | Calendar | `parent/calendar` | yes |
| ☐ | Fees and payments | `parent/fees` | yes |
| ☐ | Messages | `parent/messages` | yes |
| ☐ | Forms and consents | `parent/forms` | yes |
| ☐ | Safeguarding | `parent/safeguarding` | yes |
| ☐ | Account and contacts, Display and access | `parent/account`, `parent/display` | yes |

### Office (console)

| ☐ | Screen | Prototype | Server |
| --- | --- | --- | --- |
| ☐ | Frame (rail, bar, ⌘K) | all | yes |
| ☐ | Overview | `overview` | yes |
| ☐ | Inbox (all, applications, approvals, concerns, messages, payments, photos, requests) | `inbox/…` | yes |
| ☐ | Applications, Assessments, Letters, Enrolments and waitlists | `admissions`, `auditions`, `letters`, `enrolments` | yes |
| ☐ | Students, Families, Guardian links, ID cards | `members`, `families`, `links`, `idcards` | yes |
| ☐ | Classes, Timetable, Curriculum, Online, Make-ups, Exams | `classes`, `timetable`, `curriculum`, `online`, `makeups`, `exams` | yes |
| ☐ | Attendance, Check-in, Desks, Rota | `attendance`, `checkin`, `desks`, `rota` | yes (check rota) |
| ☐ | Recitals | `recitals` | yes |
| ☐ | Invoices, Payments, Payment plans, Fee queries, Bursaries, Referrals, Store | `invoices`, `payments`, `plans`, `queries`, `bursaries`, `referrals`, `store` | yes |
| ☐ | Expenses, Price books | `expenses`, `prices` | no → build both (answer 4) |
| ☐ | Reports (attendance, money, admissions, termly) | `reports`, `rep-…`, `reportsq` | yes |
| ☐ | Safeguarding, Incidents, Data protection, Audit log | `safeguarding`, `incidents`, `data`, `audit` | yes |
| ☐ | Community, Support | `spaces`, `support` | yes |
| ☐ | Settings (18 sections) | `settings/…` | yes except price books |
