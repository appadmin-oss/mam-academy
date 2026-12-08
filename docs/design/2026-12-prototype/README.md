# 2026-12 prototype: admin console and the four portals

A clickable prototype of the redesigned admin console and the instructor, student,
children's (KTAMS 5–8) and family portals. It is the reference for the build work in
`portal/`, `admin/` and `api/`; it is not part of the running site.

- **Open it:** `docs/design/2026-12-prototype/index.html` in a browser. Everything is
  sample data held in memory; nothing is saved and nothing reaches the API.
- **Switch view:** the account menu at the top of the sidebar (in the children's portal,
  the people icon at the top right) moves between admin, instructor, student, children's
  and family views.
- **Rebuild:** edit a file in `src/`, then `cd src && python3 build.py`. It concatenates
  the modules in a fixed order into one inline script and writes `../index.html`.
  A later module overrides an earlier one (it wraps `_render`, or reassigns a page
  function), so the build order in `build.py` matters.

Companion documents in this folder's parent: `2026-12-REDESIGN.md`,
`2026-12-portals-redesign/`, `2026-12-ux-psychology/`.

## Terms and dates

The prototype uses MAM's own sessions from
`api/modules/academics/lib/academic-session.php`: TONI, MEDI, Summer and DOMI, each
followed by a one-week break. "Today" is fixed at Sat 5 Dec 2026, week 11 of DOMI 2026.

## What each portal does now

### Instructor (class-first)

| Area | What it does | Source |
| --- | --- | --- |
| Menu | Today · My classes (each class listed) · Students · Messages; then Me (earnings and clearance, availability, training, account, handbook) and Academy (Space, recitals, notices) | `src/rebuild.js` |
| Today | Next class with its checks (plan approved, hand-ins, who is teaching), three jobs with time estimates, the week's classes | `src/rebuild.js` |
| A class | Overview · Plan · Register · Classwork · Marks · People | `src/rebuild.js`, `src/classapp.js` |
| Lesson plans | Draft → submitted → changes → approved → taught → logged → signed off, with history; the log has a family note and a private staff note | `src/lessons.js`, `src/next2.js` |
| Marking | Bands, never percentages; a voice reply can go with the mark | `src/classroom.js`, `src/next.js` |
| Timetable | Week calendar and list | `src/teach3.js`, `src/tt3.js` |
| Earnings and clearance | Pay read from taught sessions, a year of payslips, clearance renewals | `src/teach3.js` |
| Recitals | Running order with times, Ready / Needs work per student, rehearsals, propose a student | `src/rec2.js` |

### Student (9+)

| Area | What it does | Source |
| --- | --- | --- |
| Today | Practice ring for the day's goal, the routine, the week's days, three cards (next class, teacher's note, challenge) | `src/rebuild.js` |
| A class | Course (12 weeks down the page, this week open with objectives, materials and the task) · Stream · People · My marks; the teacher's voice reply at the top | `src/rebuild.js`, `src/next.js` |

### Children's portal (KTAMS 5–8)

Follows the approved `P-K5-*` designs. Five places: Home · Practise · Learn · Classes ·
More. A bottom bar on phones, a left rail on wider screens.

| Area | What it does | Source |
| --- | --- | --- |
| Home | Greeting, the week as ticks, Play, the teacher's message, My class, Show my teacher, My music | `src/kids5.js` |
| Practise | Play with the music on a timer, or log minutes; the family sees days, not minutes | `src/kids5.js` |
| Learn | Songs (learn it · show the teacher · keep it warm) and lessons with "How did it go?" | `src/kids5.js` |
| Classes | Class card ("I'm here" on the day), this week's three steps, the job for the teacher, messages, classmates by first name, stickers | `src/kids3.js`, `src/kids5.js` |
| More | Name and MAM number, grown-ups, recordings, certificates, Bigger words, Read things to me, keeping safe | `src/kids5.js` |
| Reading aloud | Tap any words to hear them; press and hold a button to hear its name | `src/next2.js` |
| Is something wrong? | Tell someone at MAM, tell the teacher, talk to a grown-up, or record a message | `src/kids5.js` |

No points to chase, no leaderboards, no streak that breaks, no mascot. Marks and other
children's work are never shown to children.

### Family

| Area | What it does | Source |
| --- | --- | --- |
| Home | "Needs you" now and later, each child's week, make-up credits, weekly summary | `src/family2.js`, `src/next.js` |
| A child | Notes from the teacher, attendance, the child's hand-ins with marks and voice replies; the family can comment, checked first and seen by the teacher before the child | `src/next2.js` |
| Consents | Five separate permissions per child, each switched on or off at once, with a history of changes | `src/next.js` |
| Weekly summary | WhatsApp, email, both or off; Friday, Saturday or Sunday; preview of the message | `src/next.js` |
| Make-ups | Use a credit to book a make-up hour or a spare place in another class of the same instrument | `src/next.js` |

### All portals

| Area | What it does | Source |
| --- | --- | --- |
| Messages | Threads with families copied in; every message to a student is checked against the handbook and policy (phone numbers, off-platform contact, secrets, meeting, money, unkind words) and held for the safeguarding lead when it matches; quiet hours 21:00–07:00 hold messages until morning | `src/msg.js` |
| Space | The community, separate from class: channels by instrument, posts, questions, teacher's picks; children react only | `src/space2.js` |

## Research behind it

The research (children's apps, class pages, instructor tools, safeguarding rules, layout
and UX) lives in a shared doc: "MAM portals · research: children, classes, instructors,
safeguarding". The main points:

- Speak to children rather than make them read; one next step on Home.
- Work lives in Classwork or the course page; the Stream is for news.
- Attendance, the lesson note and pay come from the same session record.
- A verified guardian consents for every child, purpose by purpose (NDPA 2023 s.26, s.31),
  and can withdraw as easily as they agreed.
- Staff contact children only through MAM's own channels; settings start private.
- Children's tap targets at least 75 px; 3–5 items in a bottom bar; a side rail on desktop.

## Building it for real

The live portals are `portal/instructor/`, `portal/student/`, `portal/parent/` (apps in
`assets/js/portal-{instructor,student,guardian}.js`, styles in `assets/css/portal-v2.css`)
and `admin/console.php`. Much of the machinery already exists; the work is mostly
extending it and reshaping the screens. Suggested order, each its own `afv/` branch with
tests, following CLAUDE.md (no `style=` anywhere, writes through `admin/index.php` for
the console, `mam_audit()` on every mutation):

| # | Piece | Builds on | New |
| --- | --- | --- | --- |
| 1 | Staff → student messages screened and held, quiet hours 21:00–07:00 | `mam_space_screen()` (`community/lib/spaces.php`), `mam_sg_auto()`, guardian threads (`guardian-comms.php`) | A hold queue in the console inbox; quiet-hours scheduling |
| 2 | Consent per purpose, withdraw as easily as agreeing, history | `consent.php` (`mam_consent_allows()`) | Purposes beyond media, a history view, family switches in `portal/parent/` |
| 3 | Lesson log: family note and private note | `progress_reports`, `preclass.php` | Two note fields; the family note reaches that cohort's guardians only after logging |
| 4 | Instructor portal, class-first | `MAM_IPORTAL_SCREENS`, `instructor/portal` providers | Menu, Today and the class page tabs (each screen needs its `case`, see CLAUDE.md) |
| 5 | Children's portal (KTAMS 5–8) | student portal KTAMS mode | The five places, tap-to-hear, 75 px targets, no ranking |
| 6 | Family weekly summary | `mam_parent_weekly_status()`, automations registry | A scheduled automation with channel and day per family |
| 7 | Make-up booking by families | `makeup.php`, make-up credits in `guardian-comms.php` | A booking screen choosing a session with a free seat |
| 8 | Family comments on their own child's hand-ins | stored takes, `mam_space_screen()` | A comment held for the teacher before the child sees it |
| 9 | Teacher voice replies on marked hand-ins | stored files (`/api/media/object`), `marking.php` | A recorded reply attached to the feedback, access-gated like a take |
