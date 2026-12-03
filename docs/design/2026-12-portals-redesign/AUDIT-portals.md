# The three portals — before-state audit (2026-12-03)

The current state of the student, instructor and guardian portals, measured in a
real browser as the baseline for the 2026-12 redesign. Nothing in the product was
changed to produce it.

## How this was measured

- **App:** PHP built-in server + the router recipe in `CLAUDE.md`, a fresh SQLite
  database (the existing dev DB was moved aside and restored afterwards).
- **Seed** (`/home/user/ux/portals-audit/seed.php`, outside the repo): one
  instructor (Tunde Bakare) leading one cohort (*Piano Foundations TONI-26A*, piano)
  with three students; six held weekly sessions with a register, one session today
  (~3 h ahead) and three ahead; three assignments, two hand-ins waiting to be marked;
  eight practice logs; one class announcement; one guardian (Ngozi Okonkwo,
  full access) linked to two children (Ada, Chidi); one issued invoice per child
  (one due in 10 days, one 3 days overdue). No ratified report, no recital, no
  bursary, no messages — those screens show their empty states.
- **Browser:** Playwright Chromium, signed in through `/portal/login`, light
  scheme, 390×844 and 1440×900 at deviceScaleFactor 1, full-page captures.
  Screens were opened by clicking their `[data-screen]` control (bar, rail or
  More list). Seven sub-screens with no nav entry (`work`, `courses`, `syllabus`,
  `reschedule`, `qr`, guardian `concern`) were opened by hash; the instructor
  `cohort`, `session`, `handins`, `grades`, `lessons` were opened from the link on
  their parent screen.
- **Screenshots:** `/home/user/ux/portals-audit/<portal>/<screen>-<width>.png`
  (`parent` = guardian). Raw numbers: `/home/user/ux/portals-audit/metrics.json`.
  Script: `/home/user/ux/portals-audit/shoot.cjs`.
- **What each column counts** (inside `#main` only — the shared bar/rail is
  counted once, below): *Height* = document height in px; *Words* = visible
  text; *Icons* = Font Awesome `<i>` + icon-sized svg/img (≤40px); *Emoji*;
  *Imagery* = photographs, illustrations, big svg, CSS background images;
  *Charts* = `.p-bar`, `.p-week`, `.s-week`, `.i-regbar`, `.p-crit`,
  progress/meter/canvas; *Cards* = `.p-card`, ink cards, `.p-empty`;
  *Buttons* = buttons and button-styled links; *Rows* = `.p-row`; *Inputs* =
  form controls. Counts are the 390 run; the 1440 run differs only where noted.
- **Icons rendered.** Font Awesome 6.5 loaded from cdnjs through the proxy and
  every glyph drew (checked in the captures) — no blank-icon artefacts in this
  set. (`document.fonts.check()` reported false; the pictures are the truth.)
- **Two capture artefacts, not bugs:** at 390 the fixed bottom bar is painted
  once, at the viewport's foot (~y 770), in the middle of a long full-page
  image; at 1440 the sticky rail's white background stops at y 900 on tall
  pages. Both are how a full-page screenshot paints fixed/sticky elements.

## Headline numbers

| | Student | Instructor | Guardian | All |
|---|---|---|---|---|
| Screens captured | 22 | 25 | 15 | **62** |
| Photographs / illustrations in content | 0 | 0 (1 QR code) | 0 | **0** |
| Emoji | 0 | 0 | 0 | 0 |
| Icon style | Font Awesome 6 solid, monochrome | same | same | one set |
| Font Awesome icons in content | 81 | 73 | 53 | 207 (31 + 23 of them in the two handbooks) |
| Charts / visual progress elements | 14 (12 on Growth) | 2 (register bar) | 14 (12 on Growth) | 30, on 7 screens |
| Words, all screens at 390 | 2,303 | 2,011 | 2,161 | 6,475 |
| Screens taller than 2 phone screens (>1,690px at 390) | 5 | 3 | 2 | 10 |
| Sparse screens (≤60 words, fit one viewport) | 11 | 13 | 5 | 29 |

Chrome on every screen: a top bar (name + one icon button) and five
destinations, each a Font Awesome icon + word; the More sheet adds 10–15 icon
rows. Every person is an initials disc — the portals show no photograph of
anybody, though students' headshots are stored (`users.avatar_url`).

## Per-screen measurements

### Student

| Screen | Title | Height 390 / 1440 | Words | Icons (FA) | Emoji | Imagery | Charts / progress | Cards | Buttons | Rows | Inputs |
|---|---|---|---|---|---|---|---|---|---|---|---|
| home | Good afternoon, Ada | 2105 / 1860 | 253 | 12 | 0 | 0 | 1 | 7 | 7 | 2 | 0 |
| train | Train | 2590 / 2346 | 254 | 4 | 0 | 0 | 1 | 7 | 17 | 7 | 7 |
| learn | Where I stand | 1477 / 1168 | 150 | 7 | 0 | 0 | 0 | 6 | 3 | 5 | 0 |
| attend | Attend | 2214 / 1906 | 265 | 0 | 0 | 0 | 0 | 6 | 1 | 12 | 0 |
| money | Fees & charges | 909 / 965 | 37 | 1 | 0 | 0 | 0 | 2 | 1 | 1 | 0 |
| repertoire | Repertoire | 909 / 965 | 30 | 2 | 0 | 0 | 0 | 2 | 2 | 0 | 2 |
| growth | My growth | 1193 / 1067 | 165 | 2 | 0 | 0 | 12 | 3 | 1 | 0 | 4 |
| recitals | Recitals | 909 / 965 | 27 | 2 | 0 | 0 | 0 | 1 | 1 | 0 | 0 |
| space | Community | 909 / 965 | 47 | 1 | 0 | 0 | 0 | 1 | 4 | 0 | 0 |
| concern | Tell the safeguarding officer | 844 / 900 | 72 | 1 | 0 | 0 | 0 | 1 | 1 | 0 | 3 |
| account | Your account | 1836 / 1800 | 121 | 1 | 0 | 0 | 0 | 6 | 5 | 1 | 8 |
| card | Your ID card | 844 / 900 | 52 | 2 | 0 | 0 | 0 | 3 | 2 | 0 | 0 |
| orders | Store orders | 844 / 900 | 17 | 2 | 0 | 0 | 0 | 2 | 2 | 0 | 0 |
| applications | Applications | 844 / 900 | 30 | 3 | 0 | 0 | 0 | 3 | 3 | 0 | 0 |
| support | Help & feedback | 1031 / 900 | 70 | 2 | 0 | 0 | 0 | 1 | 6 | 0 | 4 |
| notices | Notices | 844 / 900 | 37 | 1 | 0 | 0 | 0 | 1 | 1 | 1 | 0 |
| handbook | Student handbook | 2414 / 1728 | 320 | 31 | 0 | 0 | 0 | 0 | 1 | 0 | 0 |
| a11y | Display & access | 844 / 900 | 59 | 0 | 0 | 0 | 0 | 3 | 8 | 0 | 0 |
| work | Your work | 1155 / 943 | 142 | 2 | 0 | 0 | 0 | 3 | 5 | 0 | 0 |
| courses | Courses | 845 / 900 | 99 | 1 | 0 | 0 | 0 | 2 | 2 | 1 | 3 |
| syllabus | Syllabus | 844 / 900 | 24 | 2 | 0 | 0 | 0 | 1 | 1 | 0 | 0 |
| reschedule | Move a class | 844 / 900 | 32 | 2 | 0 | 0 | 0 | 1 | 1 | 0 | 0 |
| **Total (22)** | | 27248 | 2303 | 81 | 0 | 0 | 14 | 62 | 75 | | |

### Instructor

| Screen | Title | Height 390 / 1440 | Words | Icons (FA) | Emoji | Imagery | Charts / progress | Cards | Buttons | Rows | Inputs |
|---|---|---|---|---|---|---|---|---|---|---|---|
| home | (none) | 844 / 900 | 36 | 3 | 0 | 0 | 0 | 2 | 4 | 2 | 0 |
| register | Register | 844 / 900 | 54 | 2 | 0 | 0 | 2 | 1 | 11 | 0 | 0 |
| marking | Marking | 844 / 900 | 60 | 3 | 0 | 0 | 0 | 1 | 2 | 2 | 0 |
| students | Students | 844 / 900 | 58 | 5 | 0 | 0 | 0 | 1 | 3 | 3 | 1 |
| teachbacks | Teach-backs | 844 / 900 | 17 | 2 | 0 | 0 | 0 | 1 | 0 | 0 | 0 |
| report | Termly report | 844 / 900 | 15 | 3 | 0 | 0 | 0 | 1 | 3 | 3 | 0 |
| earnings | Earnings | 844 / 900 | 20 | 0 | 0 | 0 | 0 | 2 | 0 | 1 | 0 |
| classes | Classes | 844 / 900 | 31 | 2 | 0 | 0 | 0 | 1 | 2 | 1 | 0 |
| cohort | Piano Foundations TONI-26A | 3700 / 3346 | 408 | 11 | 0 | 0 | 0 | 7 | 16 | 22 | 31 |
| session | Scales & sight-reading | 2089 / 1932 | 139 | 2 | 0 | 0 | 0 | 7 | 10 | 0 | 9 |
| assignments | Assignments | 1016 / 900 | 106 | 0 | 0 | 0 | 0 | 2 | 3 | 2 | 5 |
| handins | Record the G major scale | 844 / 900 | 67 | 1 | 0 | 0 | 0 | 3 | 4 | 0 | 3 |
| gradebook | Gradebook | 844 / 900 | 62 | 3 | 0 | 0 | 0 | 1 | 3 | 3 | 0 |
| grades | Ada Okonkwo | 1025 / 915 | 74 | 1 | 0 | 0 | 0 | 4 | 3 | 0 | 7 |
| lessons | Ada Okonkwo | 844 / 900 | 67 | 5 | 0 | 0 | 0 | 1 | 7 | 0 | 5 |
| record | Record | 844 / 900 | 8 | 1 | 0 | 0 | 0 | 1 | 0 | 0 | 0 |
| analytics | Analytics | 844 / 900 | 106 | 1 | 0 | 0 | 0 | 1 | 0 | 0 | 0 |
| notices | Notices and resources | 1372 / 1186 | 106 | 0 | 0 | 0 | 0 | 4 | 2 | 1 | 7 |
| recitals | Recitals | 844 / 900 | 24 | 1 | 0 | 0 | 0 | 1 | 0 | 0 | 0 |
| space | Community | 844 / 900 | 48 | 1 | 0 | 0 | 0 | 1 | 4 | 0 | 0 |
| concern | Tell the safeguarding officer | 844 / 900 | 72 | 1 | 0 | 0 | 0 | 1 | 1 | 0 | 3 |
| account | Your account | 1235 / 1262 | 57 | 0 | 0 | 0 | 0 | 3 | 2 | 1 | 7 |
| handbook | Instructor handbook | 1967 / 1280 | 284 | 23 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| a11y | Display & access | 844 / 900 | 59 | 0 | 0 | 0 | 0 | 3 | 8 | 0 | 0 |
| qr | Scan to check in | 844 / 900 | 33 | 2 | 0 | 1 | 0 | 1 | 1 | 0 | 0 |
| **Total (25)** | | 27596 | 2011 | 73 | 0 | 1 | 2 | 51 | 89 | | |

### Guardian (`parent`)

| Screen | Title | Height 390 / 1440 | Words | Icons (FA) | Emoji | Imagery | Charts / progress | Cards | Buttons | Rows | Inputs |
|---|---|---|---|---|---|---|---|---|---|---|---|
| dashboard | (none) | 2451 / 2215 | 288 | 28 | 0 | 0 | 0 | 7 | 7 | 11 | 0 |
| children | Children | 1164 / 1030 | 156 | 0 | 0 | 0 | 2 | 2 | 6 | 0 | 0 |
| reports | Termly report | 844 / 900 | 45 | 2 | 0 | 0 | 0 | 1 | 1 | 0 | 0 |
| finance | Fees | 3484 / 3148 | 411 | 5 | 0 | 0 | 0 | 4 | 11 | 3 | 24 |
| messages | Messages | 844 / 900 | 50 | 2 | 0 | 0 | 0 | 2 | 4 | 0 | 0 |
| consents | Consents & forms | 1300 / 969 | 185 | 4 | 0 | 0 | 0 | 4 | 7 | 0 | 0 |
| timetable | Timetable & term dates | 844 / 900 | 58 | 4 | 0 | 0 | 0 | 1 | 0 | 4 | 0 |
| makeup | Make-up lessons | 844 / 900 | 127 | 0 | 0 | 0 | 0 | 2 | 0 | 0 | 0 |
| bursary | Apply for a bursary | 844 / 900 | 124 | 1 | 0 | 0 | 0 | 1 | 1 | 0 | 3 |
| growth | Ada Okonkwo’s growth | 1217 / 1040 | 163 | 3 | 0 | 0 | 12 | 3 | 1 | 0 | 0 |
| space | Community | 844 / 900 | 45 | 1 | 0 | 0 | 0 | 1 | 3 | 0 | 0 |
| safeguarding | Safeguarding & who to tell | 1240 / 900 | 246 | 1 | 0 | 0 | 0 | 3 | 2 | 0 | 0 |
| complaints | Complaints & appeals | 844 / 900 | 131 | 0 | 0 | 0 | 0 | 3 | 2 | 0 | 0 |
| concern | Tell the safeguarding officer | 844 / 900 | 73 | 2 | 0 | 0 | 0 | 1 | 2 | 0 | 3 |
| a11y | Display & access | 844 / 900 | 59 | 0 | 0 | 0 | 0 | 3 | 8 | 0 | 0 |
| **Total (15)** | | 18452 | 2161 | 53 | 0 | 0 | 14 | 38 | 55 | | |

## Every screen, with its purpose

### Student (`portal/student/`, `assets/js/portal-student.js`)

Bar: Home · Train · Learn · Attend · More. Fees opens from the receipt icon in the top bar and from More.

| Screen | Purpose |
|---|---|
| home | Greeting, the one next step (ink card), today's class with the check-in window, "Also needs you", the practice week strip + streak, the piece being worked on, the Getting-started checklist, the latest class notice, money owed |
| train | Pre-class preparation, log practice (minutes + focus), the practice log, teach-back, spaced recall ("Keep it warm"), personal challenges, own recordings |
| learn | Titled *Where I stand*: links to Work / Courses / Syllabus, the Mastery Score (or "Not yet"), the unevidenced competencies, attendance/punctuality beside the score, courses, weeks ahead |
| attend | Today's class + check-in, before-class prep, four KPI tiles, the attendance record, milestones, coming up, make-up suggestions |
| money | Fees & charges: outstanding, invoices (student's read-only view) |
| repertoire | Pieces being learnt → recital |
| growth | Twelve weeks, week by week: practice minutes and classes, "Lately" sentences |
| recitals | Recitals the student can join |
| space | Community / class spaces (no private messages) |
| concern | Tell the safeguarding officer (form) |
| account | Details, photo, password, devices |
| card | The student's ID card and username |
| orders | Store orders |
| applications | Applications and Auditer status |
| support | Help & feedback form |
| notices | Class notices and resources |
| handbook | Static student handbook |
| a11y | Display & access (text size, theme, easier font, less data) |
| work | Hand-ins: overdue · another go · due · with teacher · marked |
| courses | Enrolments, certificates, add a course |
| syllabus | The programme week by week |
| reschedule | Ask to move a class (paid reschedule) |
| *lesson, exam* | Not captured — need a published module/exam id (none seeded) |

### Instructor (`portal/instructor/`, `assets/js/portal-instructor.js`)

Bar: Home · Register · Marking · Students · More. The shield in the top bar opens Earnings/clearance.

| Screen | Purpose |
|---|---|
| home | Next class (ink card, Take the register, QR), "Action required" queue |
| register | Mark present/late/absent per student, All present, Online class |
| marking | Performances waiting, oldest first; the audio-only notice |
| students | Roster with attendance % and band; no risk score |
| teachbacks | Teach-backs waiting for review |
| report | Termly report drafts per student |
| earnings | Read-only earnings statement |
| classes | The instructor's classes |
| cohort | One class: sessions coming/earlier, chat & share settings, schedule one, schedule a weekly series, syllabus, propose a syllabus change |
| session | One session: register, check-in code, clock in/out, move it, remind, call link, lesson record, progress reports |
| assignments | Set work for a class or a student |
| handins | One set of hand-ins: mark it / ask for another go |
| gradebook | Marks this teacher gave, per student |
| grades | One student's marks from this teacher |
| lessons | One student's lessons; tick done |
| record | A student's academic record — opened without an id here, so it shows "You do not have access to that." (not a fair capture) |
| analytics | Formative class analytics, notice first |
| notices | Post a notice / resource to a class |
| recitals | Recital readiness and crew |
| space, concern, account, handbook, a11y | As for the student |
| qr | Check-in QR for today's session |

### Guardian (`portal/parent/`, `assets/js/portal-guardian.js`)

Bar: Home · Children · Reports · Fees · More. Bell opens Messages.

| Screen | Purpose |
|---|---|
| dashboard | Money owed (per child), "Lately" feed, "This week", a children link, one Getting-started checklist per child, a scope explanation |
| children | One card per child: number, username, attended %, band, make-up credits, practice strip, report / fees / reset password |
| reports | The ratified termly report (empty until ratified) |
| finance | *Fees*: the family's outstanding total, then every invoice with its bank-transfer claim form, instalments, query, discount code; bursary link |
| messages | Threads with staff; how we reach you |
| consents | Consents and forms, with withdraw |
| timetable | Coming classes and term dates |
| makeup | Make-up credits and their rules |
| bursary | Apply by household income band |
| growth | The selected child's twelve weeks |
| space | Read-only class spaces + marked work |
| safeguarding | Who to tell, emergency numbers, the officer |
| complaints | Three-stage complaints and appeals |
| concern | Tell the safeguarding officer (form) |
| a11y | Display & access |

## Top 12 UX problems (seen in the screenshots)

1. **Times are off by an hour wherever a wall-clock string is formatted in
   the browser — a correctness bug, not cosmetics.** `P.timeLagos()`
   (`assets/js/portal.js` `lagosDate`) appends `Z` to a zone-less string, but
   the server sends Lagos wall-clock (`mam_session_wall`). The student's class
   at 5:03 PM says **"Check-in opens 5:33 PM WAT"** — thirty minutes *after*
   it starts (should be 4:33) — on Home and Attend
   (`student/home-390.png`, `student/attend-390.png`); the guardian Home's
   "This week" lists the same class at **6:03 PM** while their own Timetable
   says 5:03 (`parent/dashboard-390.png` vs `parent/timetable-390.png`).
   Fix before any redesign is judged.
2. **Celebrations render unstyled.** On Attend the "Achievement unlocked ·
   First submission in" card paints as bare text at the bottom-left of the
   page (`student/attend-390.png`, foot). `MAM_PORTAL.celebrate()` builds
   `.mam-celebrate*` markup whose rules live in `portal.css`, which the v2
   portals no longer load; `portal-v2.css` has none.
3. **The guardian Fees screen is 3,484px — four phone screens — because every
   invoice carries a fully open bank-transfer form** (7 fields + file + submit
   each) before the family has said how they will pay
   (`parent/finance-390.png`). 24 inputs, 11 buttons; there is no "pay
   everything" action, and the two "Pay in 3 instalments" buttons sit directly
   under "Send to the office" in near-identical weight.
4. **The instructor's class page is a 3,700px stack of four always-open
   admin forms** (chat/share settings, schedule one, schedule a series,
   propose a syllabus change; 31 inputs, 16 buttons) under the session list
   (`instructor/cohort-1440.png`). The chat/share radios use the browser's
   default `fieldset`/`legend` border — the only unstyled controls in the
   three portals — and "Syllabus · 12 weeks" is an empty card.
5. **Instructor Home uses ~40% of a phone and has no title, no day, no week.**
   One ink card and a two-row queue, then empty grey (`instructor/home-390.png`).
   No timetable of the rest of today/this week, no greeting, no h1 (the
   guardian Home has none either). "18 progress reports to write · 41d waiting"
   is the only weight on the page.
6. **No imagery anywhere — 62 screens, 0 photographs or illustrations, every
   person an initials disc.** The academy is a music school for children; the
   register, the roster, the child cards and the marking queue show "AO",
   "CO", "BA" while headshots exist in `users.avatar_url`
   (`instructor/register-1440.png`, `parent/children-390.png`). Empty states
   are one icon + a sentence (29 sparse screens), e.g. `student/recitals-390.png`,
   `instructor/teachbacks-390.png`.
7. **Desktop layout leaves the right half of each card dead and misaligns its
   figures.** Cards run the 1,040px column but their contents cap at 560px, so
   the figure that heads a card floats mid-card: "2h 30m in 7 days", "5 of 8"
   (whose progress bar then runs the full width under it) and "$315.00" all end
   at x≈860 in a card ending at x≈1,255 (`student/home-1440.png`). Same on the
   register (buttons in the left 560px, `instructor/register-1440.png`).
8. **Too many equal-weight primary buttons.** Train has 17 buttons and four
   full-width ink buttons in one scroll ("I have prepared this", "Log it",
   "Send it", plus the hero) (`student/train-390.png`); guardian Children has
   two ink "Open … report" buttons that both lead to an empty report
   (`parent/children-390.png` → `parent/reports-390.png`). DESIGN.md says one
   `.p-primary` per view.
9. **Home is a long stack of same-shaped cards with no hierarchy after the
   first.** Student Home: 7 cards, 2,105px; guardian Home: 7 cards, 2,451px,
   including two 8-item Getting-started checklists (one per child) and a
   five-row "Lately" feed where three rows are "Practised 15/20/25 min" on the
   same day (`parent/dashboard-390.png`). Money ($615, red border) is the first
   thing a guardian sees, above anything about the children.
10. **KPI tiles say little and can mislead.** Attend shows "5 · In a row",
    "83% · Attendance", "1 OF 12 · Week" (six sessions have been held) and an
    orphaned fourth tile "6 · Marked" on its own row (`student/attend-390.png`);
    Learn shows Attendance 83% and Punctuality 83% side by side, and a
    "The 80% mark is a standard…" notice with no 80% mark on the page
    (`student/learn-390.png`); guardian child cards show "Not enough yet · band"
    and "0 · credits left" as headline figures (`parent/children-390.png`).
11. **Names don't match.** The Learn tab opens a page titled "Where I stand";
    the guardian's Fees tab is "finance" in the hash; the instructor's QR page
    prints the raw 140-character check-in URL under the code
    (`instructor/qr-390.png`); make-up suggestions on Attend offer *today's own
    class* as a make-up for an earlier one (`student/attend-390.png`).
12. **Visual language drifts between portals for the same thing.** The practice
    week strip is orange on the student's Home and Train but green on the
    guardian's child card; the "Getting started" checklist draws a progress bar
    at 1440 but not at 390; long policy prose (scope explanation, make-up
    rules, safeguarding, complaints: 127–246 words each) sits in the same card
    style as actions, so reading and doing look alike.

## What is already good and must be kept

- **The refusals, stated as sentences, at the layer the screen reads from**:
  no cohort ranking ("Your streak is never shown to your class"), no risk
  score on Students, the audio-only marking notice, "Not yet … That is not a
  zero", "Nothing is withheld from a student over money", "an acknowledgement,
  not a receipt". The redesign may restyle these, never drop them.
- **One next step on student Home**, in the ink card, and the imminent class
  outranking it — the right model; it just needs the rest of Home ordered as well.
- **The register** (`instructor/register-390.png`): three large targets per
  child, All present, per-mark saving with the "dropped signal" promise, and
  a live "0 of 3 marked" bar. Fast and honest.
- **The marking queue**: oldest first, waiting age, second-marker chip.
- **The guardian child switcher and per-child money split**, and the family
  total from one call.
- **Growth** (`student/growth-390.png`, `parent/growth-390.png`): the only real
  chart, week-by-week, comparing a child only with themselves.
- **The shared system**: one stylesheet, tokens for type/spacing/elevation,
  AA-checked fill/text pairs, the 44–52px targets, Display & access shared by
  all three portals, focus moving on paint, errors as alerts, deferred loading,
  reduced motion. The rows-not-cards rule for lists works well where used
  (Attend record, Marking, Timetable).
- **Empty states that teach**: Reports explains why there is no provisional
  mark; Messages says what will appear; Make-up explains whose cancellations
  count. Keep the words, give them a picture.
- **Font Awesome as the single icon set** (no emoji anywhere): keep one set;
  self-host it so the portals don't depend on a CDN for meaning.
