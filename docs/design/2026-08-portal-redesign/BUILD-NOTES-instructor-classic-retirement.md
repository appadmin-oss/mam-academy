# Build notes — retiring the instructor classic dashboard (2026-11-30)

`portal/instructor/classic.html` was the ~2,100-line legacy instructor dashboard
(13 tabs, 28 API routes) that stayed live beside the redesigned portal because it
still served what the redesign had not rebuilt. Every capability it carried now
lives in the instructor portal v2 (`portal/instructor/`), inside the five
destinations of the design — **Home · Register · Marking · Students · More** —
and `classic.html` is a small page that forwards to it. Same approach as the
student side the same day (`BUILD-NOTES-student-classic-retirement.md`).

Guarded by `api/tests/test_instructor_classic_retired.php`, which holds this
inventory to the code: every classic API call is either carried by v2 or listed
below as a deliberate drop; every old `#tab` maps onto a v2 screen; nothing
links to the retired page; each new provider's refusals hold.

## How it is built

- **One read provider per screen** in `api/modules/portals/lib/instructor-portal.php`
  (`GET /api/instructor/portal?screen=…`): `classes`, `cohort` (`&id=`),
  `session` (`&id=`), `assignments`, `handins` (`&set=`), `gradebook`, `grades`
  (`&id=`), `analytics`, `notices`, `account`, `record` (`&id=`).
  `MAM_IPORTAL_HOME_OF` says which destination each sits in. A provider that
  refuses returns `[]` and the route answers 403 — never an empty screen that
  reads as "nothing here". Two client-only screens: `qr` (reads the existing
  `instructor/session-attendance-qr`) and `handbook` (an inert `<template>`).
- **Every access check asks teaching.php** (gotcha #16). Two predicates were
  added there because they were being worked out inline:
  `mam_teaches_enrolment()` (a course enrolment: it names them, or its class is
  theirs) and `mam_teaching_role()` / `mam_teaches_class()` (the whole class —
  lead, assistant, date-window cover — as opposed to a cover booked for one
  session). One marking rule, `mam_iportal_may_mark()`, now answers for the
  marking sheet AND every write after it.
- **Writes stay on the routes the classic page used** (`instructor/sessions`,
  `instructor/assignment`, `instructor/assess`, `instructor/announce`, …).
  Every write goes through `write()`, which now puts a failure **beside the
  control that failed** (`inlineErr()`: the form's `.p-err`, `role="alert"`,
  the field `aria-invalid` and focused) and falls back to the toast only when
  the control has gone. `WORDS` turns this portal's own refusal codes into
  sentences. Forms are real `<form>`s, so Enter submits from any field.
- **No `style=` anywhere**, including from JS. The check-in QR is drawn by the
  vendored qrcodejs into a canvas that is never attached and shown as an `<img>`
  this app made, so the library's inline styling never reaches the page.
- **Old links.** `LEGACY_HASH` in `assets/js/portal-instructor.js` is the one
  map from classic tab names to v2 screens. `classic.html` forwards its hash;
  the portal resolves it on boot and on `hashchange`. `scan.php`'s link now
  names `#register`.

## Inventory — every classic tab

| Classic tab | What it did | Where it lives in v2 | Notes |
|---|---|---|---|
| `#overview` | Greeting + teaching line, "What needs you" worklist (progress reports due, registers not taken, work to review, next class), four KPI tiles, attendance doughnut, cohort fill bars, cohorts table, recent attendance | **Home** (+ More › Classes) | Home's action queue now carries **progress reports to write**, grouped by class and opening the session that owes them, and a temporary password ("Choose your own password", and boot lands on Account). Registers not taken now count held sessions too. Teaching line → Classes. KPI tiles / doughnut / fill bars **dropped** (below). |
| `#classes` | Cohort table: course, level, mode, dates, enrolled / capacity, status | **More › Classes & sessions** | A card per class (course · level · mode · students of places · next date; Assistant / Cover chip). Sessions a teacher only covers are listed as **sessions**, not as the class. |
| `#sessions` | Per cohort: session list, week grid (drag to move), generate a term, schedule one, fill bar, attendance sheet, QR, lesson notes, reschedule, reminder, held / cancel, clock in / out, join, meeting link, progress reports, standings, curriculum + propose | **Classes › a class** and **› a session** | Class: coming up / earlier, places filled, **Schedule one session** (no mode field — it takes the class's, and says so), **Schedule a weekly series** with **Check the dates** (from `mam_sched_slots()` via `mam_lms_bulk_sessions_plan()`, the same builder the create uses: free · clash · already meets · holiday), syllabus weeks, propose a change. Session: register (→ Register), **check-in code**, online class, clock in / out, move, reminder, call link, held / cancelled, lesson record, a progress-report form per student. Week grid **dropped** (below). |
| `#preclass` | Teach-back review: decision, six 1–5 areas, feedback; lesson status + mastery %, carry forward | **More › Teach-backs** | Already rebuilt (verdict + reply); the six areas (optional, formative) and the lesson status / mastery / carry-forward form added. |
| `#students` | Roster (name, email, phone, cohort), pin, roster CSV, drill-down (attendance summary + session list) | **Students** (+ a student › **Attendance record**) | Students was already rebuilt (bands and a sentence). The drill-down is `record`: attended % (or "—", never 0% for no records), present / late / absent, courses, the session list. Pins and CSV **dropped** (below). Contact details were never sent to an instructor (admin-only) and still are not. |
| `#assignments` | Set to a cohort or a student (title, instructions, due, reference recording); list; submissions with feedback (accept / revise / remedial / reject), bulk accept, AI draft, timestamped notes; delete | **More › Assignments** (bar: Marking) and **› a set** | Assignments are listed as the **sets** a teacher made (one press to a class is one row, not thirty). A set shows who has handed in; a hand-in is **marked on the existing audio-only marking sheet** ("Mark it" opens `renderGrade`), or sent back with words ("Ask for another go" = `revise`); notes pinned at m:ss and removed. Remove is offered only where the route allows it (theirs, nothing handed in). Bulk accept, remedial / reject outcomes and the AI draft **dropped** (below). |
| `#gradebook` | Per enrolment: grade pill (letter · total % · outcome), progress bar to the pass mark, record a mark (component, score, out of, week), list marks with edit / void, rubric scoring, new rubric, cohort filter | **More › Gradebook** and **› a student** | Grouped by class. One student's screen: **the marks this teacher gave** (the only ones the route lets them correct or remove), record a mark, correct / remove, score with a rubric, make a rubric. Where they stand is the **outcome** ("Passing", "Not passing yet", "No marks yet"). The total %, grade letter and bar **dropped** (below). |
| `#analytics` | Cohort table (students, attendance %, avg mastery, completion %, at-risk count), at-risk students named, arrival distribution | **More › Analytics** | Formative only: `MAM_ANALYTICS_INSTRUCTOR_NOTICE` is printed first, classes ordered by **name**, averages withheld below `MAM_ANALYTICS_MIN_ROSTER`, arrival bars via `data-pct`. The at-risk count and names **dropped** (below). |
| `#attendance` | Recent attendance table, link to Teaching, link to `/scan` | **Register** (+ a session, a student's record) | `#attendance` maps to Register. "Take the register at the door" (`/scan`) is a More-sheet row and on Classes. |
| `#earnings` | Balance, ledger with running balance | **More › Earnings & clearance** | Already rebuilt. |
| `#announce` | Post an announcement to a cohort, list them; share a resource (link or Drive upload), list them | **More › Notices & resources** | Posting now goes through `mam_lms_announce()`, **screened by `mam_space_screen()`** like a class-space post: a phone number, an email, a link or "talk somewhere else" is refused with the reason (a link belongs on a resource); words that read as a child at risk reach the safeguarding officer. Resources: a link, or a Drive upload when Drive is configured. |
| `#account` | Profile (name, phone, specialties, years, bio), change password, active sessions; temp-password banner | **More › Your account** | Same fields; "where you are signed in" with sign-out one / everywhere else. |
| `#handbook` | Instructor handbook (static) | **More › Instructor handbook** | The academy's wording, verbatim, as an inert `<template>` in `index.html` (styled with the student handbook's `.s-hb` set). |

Also on the classic page and accounted for: **Take the register** (`/scan`, a
More-sheet row), **Practice Studio** (More-sheet row), **Display & access** /
theme (v2's a11y screen), **sign out** (More), **Back to site** (the rail's brand
link). The **notification bell** and **command palette** were chrome, not
capability, and are not on v2 (as on the student side).

## Inventory — every classic API call

| Call | v2 |
|---|---|
| `instructor/sessions` (GET list, GET cohort, POST create / bulk_create / preview / reschedule / status / send_reminder / set_meeting_link) | Classes + class providers read; the class and session screens post every action |
| `instructor/session-attendance` | Register (unchanged) |
| `instructor/session-attendance-qr` | The `qr` screen |
| `instructor/clock` | Session (clock in / out) |
| `instructor/lesson-record` | Session (lesson record) |
| `instructor/progress-report` | Session (one form per student); list via `mam_progress_reports_for_session` |
| `instructor/curriculum` | Class (propose); outline via `mam_lms_course_outline` |
| `instructor/assignment`, `instructor/assignment-delete` | Assignments |
| `instructor/submissions` | Hand-ins provider (`mam_iportal_handins`) |
| `instructor/feedback` | Marking sheet (accepted) and Hand-ins (revise) |
| `instructor/markers` | Hand-ins (pin / remove a note) |
| `instructor/gradebook` | Gradebook provider (`mam_lms_instructor_gradebook`) |
| `instructor/assessments` | Grades provider (`mam_lms_enrollment_assessments(…, $me)`) |
| `instructor/assess`, `instructor/rubrics` | Grades (record, correct, remove; rubric score; new rubric) |
| `instructor/analytics` | Analytics provider (`mam_analytics2_instructor_cohorts`, `_arrival`) |
| `instructor/announce`, `instructor/resource`, `instructor/drive-upload` | Notices |
| `instructor/update-profile`, `auth/change-password`, `auth/sessions`, `auth/revoke-session`, `auth/revoke-others` | Account |
| `instructor/preclass`, `instructor/module` | Teach-backs |
| `instructor/student` | Record provider (`mam_iportal_record`) |
| `instructor/earnings` | Earnings provider (unchanged) |

## Dropped on purpose — and why

- **`instructor/dashboard` — one request per screen.** The 11-section bundle is
  replaced by one provider per screen (the design's rule for readers on mobile
  data). The route stays registered; nothing in the product calls it.
- **`instructor/feedback-draft` — an AI-written comment on a performance.** It
  drafts words about a child's playing for a teacher to sign, which sits badly
  beside the marking sheet's whole purpose (marks are heard, not guessed at) and
  the rule that nothing scores a child's playing. The teacher writes their own
  words. The route stays; owner decision 3.
- **Bulk "Accept selected".** It accepted hand-ins with no mark and no word,
  unheard — the exact thing the audio-only marking sheet exists to prevent.
  Each hand-in is marked on the sheet.
- **The "Assign remedial" and "Reject" outcomes.** v2 offers the sheet
  (accepted, with marks) and "Ask for another go" (revise, with words). A
  rejection is a dead end for a child; remedial work is a lesson status
  (Teach-backs › Status: Remedial, or carry it forward). Owner decision 4.
- **The grade letter, the total % and the progress bar to the pass mark.** The
  weighted total is a composite; v2 shows the marks the teacher gave and the
  outcome. Students never see it either (`BUILD-NOTES-student-classic-retirement.md`).
  Owner decision 1.
- **The at-risk count and the at-risk names** (classic Analytics). A label a
  child could be given — the Students screen's refusal. Students shows a plain
  sentence where something needs a person.
- **The week grid** (drag a session to move it). It was explicitly "a second
  way" to reschedule, and pointer-only; "Move it" on the session screen is the
  first way, by keyboard and on a phone.
- **The per-session Google Calendar link.** The More sheet's calendar
  subscription (Google / Apple / Outlook) replaces it.
- **The roster CSV and pinned students.** The CSV's email and phone columns were
  always blank (contact details are the office's) and a file of children's
  names leaving the system on a personal device has no record; pins were a
  convenience the search box covers.
- **KPI tiles, the attendance doughnut (Chart.js from a CDN), cohort fill bars,
  recent attendance.** Each duplicated what a screen now states (Classes: places
  filled; a session: its register; a student: their record).
- **Notification bell, command palette, live clock.** Chrome, not capability.

## Fixed on the way (found by building the screens, each now tested)

- **A session cover could not take the register they were booked for.**
  `mam_iportal_register()` compared the class's compatibility column, and
  `instructor/session-attendance`, `session-checkin-all` and
  `session-attendance-qr` asked about the CLASS. All four now ask
  `mam_teaches_session()`.
- **A cover booked for one session could, on that day, reschedule or cancel the
  class's other sessions** (`mam_teaches` is true on the day). `instructor/sessions`
  now asks `mam_teaches_class()`; the cover reaches their session only.
- **A class's lead could see a student in the gradebook and not mark them**:
  `instructor/assess`, `rubrics` (grade) and `assessments` asked "does the
  enrolment name me". They ask `mam_teaches_enrolment()`.
- **A class's second teacher could open a performance from their own queue and
  be refused the save**: `instructor/feedback`, `markers` and `feedback-draft`
  asked "did you write the assignment". They ask `mam_iportal_may_mark()`, the
  same rule the sheet opens on.
- **Home's QR button had no handler** (a dead control). It opens the check-in
  code.
- **The series preview and the create disagreed**: the preview had its own
  date loop that ignored "the class already meets then". Both now come from
  `mam_sched_slots()`.

## Tests moved, not deleted

| Guarantee | Was asserted against | Now asserted against |
|---|---|---|
| Every control named; the gradebook names the student; the pickers are named (`test_portal_forms.php`) | classic | v2 — one field helper writes `<label for>` beside every control (asserted id by id); a mark is recorded on one named student's screen with one form |
| Nothing fails silently; a failed note delete / notes load says so (`test_portal_forms.php`) | classic | v2 — `write()` puts the failure beside the control; the notes arrive with the hand-ins and a failed load says so |
| A failed boot resolves, offers Try again (`test_portal_forms.php`) | classic | v2 boot (`#whoMeta` resolves, `#dashRetry`) |
| The worklist panel: renders, grouped by class, teaching line from the cohort model, meeting link through the scheme guard (`test_instructor_worklist.php`) | classic | v2 Home's action queue and the Classes / session providers |
| One portal.css version across pages (`test_dashboard_nulls.php`) | listed classic | classic no longer loads it |
| The redesign links the classic page and it links back; the back-strip is a class (`test_instructor_portal_ui.php`, `test_student_portal_ui.php`) | — | inverted: no link, the page forwards, it carries no style attribute and no back-strip |
| The bulk register is gated like the single one (`test_attendance.php`) | `mam_lms_instructor_owns_cohort` | both ask `mam_teaches_session()` |

## Owner decisions

1. **The weighted total and grade letter on the instructor side.** v2 shows a
   teacher the marks they gave and the outcome. If teachers need the running
   total to see how close a student is to the pass mark, say so — it can be
   added to the instructor's screen without reaching a student.
2. **Announcements with links.** An announcement is now screened like a
   class-space post, so a Zoom link or a website in it is refused ("share a link
   as a resource"). If the academy wants teachers to put links in notices, the
   rule should be relaxed for staff in `mam_space_screen()`'s caller, not here.
3. **`instructor/dashboard` and `instructor/feedback-draft`** are now called by
   no page. They are left registered; delete them when nothing external depends
   on them.
4. **Remedial and rejected outcomes on a hand-in.** Not offered in v2. If the
   academy uses "reject", say what a student should see when it happens.
5. **Cover teachers and the class's notices.** A session cover can mark the
   register and write the reports for their session but cannot post to the
   class or set it work. Say if covers should.

## Browser pass (2026-11-30)

Port 8317, temporary DB (the real one restored afterwards), seeded: an
instructor leading one class (four students, a session later today, one held
yesterday with progress reports owed, three weekly sessions) and covering ONE
session of another teacher's online class; a second teacher covering a
different session of that class; an assignment set to the class with two
hand-ins (one marked, one with a pinned note); marks in the gradebook; a notice
and a resource. Every screen (21 hashes) walked at 390×844 and 1440×900, light
and dark: no console errors, no horizontal overflow, no `style` attribute in the
rendered screen. Screenshots in `/home/user/ux/instructor-classic/`.

- **Keyboard, set an assignment:** from the heading, Tab reaches "Set it to" in
  8 presses, then Title; Enter with no title → "Give it a title." beside the
  form (`role="alert"`), the field `aria-invalid` and focused; type title,
  instructions, due date, Enter → "Set for 4 students." and the set is listed.
- **Keyboard, create a session:** Enter with no date → "Choose the date.",
  focus on the date; type the date, Tab to the time, Tab to "Schedule it",
  Enter → "Session scheduled.", listed under Coming up. "Check the dates" for a
  series by keyboard → "1 session would be made. 3 left out." with each date's
  reason (the class already meets / a holiday).
- **A notice with a phone number** → "Not posted — It looks like a phone
  number. …" beside the form.
- **The cover teacher** sees only "Online B — rhythm" on Classes (no class
  card); opens it with the register and no move / cancel; the class timetable
  and the class's other session answer "You do not have access to that"; a
  reschedule posted straight to the route is refused (`forbidden`).
- **Old classic URLs** redirect: `classic.html#gradebook` → Gradebook,
  `#sessions` → Classes, `#announce` → Notices, `#attendance` → Register,
  `#preclass` → Teach-backs, `#account`, `#handbook`; a bare `classic.html`
  lands on the portal, which resumes the reader's last screen.
- **"Mark it"** on a hand-in opens the existing marking sheet ("Grade entry ·
  Listen without the video").
- Measured and fixed in the pass: the browser's Back between two sessions did
  not repaint (`hashchange` compared the screen name only, so `session/1` →
  `session/2` was ignored — now the whole hash); the day checkboxes stacked box
  over word because `.p-field > label` made them block; the fold summaries lost
  their disclosure triangle under `display:flex`.
