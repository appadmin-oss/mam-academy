# MAM Academy redesign — admin, instructor, student, parent (2026-12-03)

The one document for the whole redesign. It brings together the admin console
proposal (confirmed), the portals proposal and the research behind both. Detail
and sources live in the files it links to.

Status:
- **Admin console:** structure and look confirmed by the owner; design system published; screens next.
- **Portals:** proposal written; owner asked to continue on the recommended defaults (see "Decisions").
- **Built in parallel now** (separate branches, merging next): R2 storage, Kapso WhatsApp, the smarter application form, the motion pass, structured hand-ins with teacher remarks.

---

## 1. One academy, one visual language

Four surfaces, one family resemblance.

| | Admin console | Instructor portal | Student portal | Parent portal |
|---|---|---|---|---|
| Mode | Operate (the office, all day) | Operate (between lessons) | Learn and practise | Check and pay |
| Device | Desktop first, phone subset | Phone first | Phone first | Phone first |
| Palette | Console warm neutral + orange | Portal palette (portal-v2) | Portal palette | Portal palette |
| Pictures | None on working screens | Spot drawings, class photos, student photos | Drawings, photos, progress drawn | Child photos, drawings, progress drawn |

**Shared across all four**
- **Icons:** Lucide 0.400.0, outline, always with a word. Music set: `metronome`, `piano`, `drum`, `guitar`, `clef-treble`, `eighth-note`, `mic-vocal`, `certificate`, `calendar-check`, `scan-qr-code`, `flame`. Font Awesome goes. No set has violin, trumpet or saxophone: those are drawings.
- **Type:** Inter for everything people read to work; Cormorant Garamond only for a page title and a record name. (KTAMS 5–8 may add Andika for the one instruction line: decision.)
- **Illustration — the official style:** monochrome hand-drawn ink and graphite with hatching, on pale paper; instruments being played, close up; no faces. Orange beside a drawing, not in it (KTAMS 5–8 may get one loose orange wash: decision). Sizes: spot ~72px, medium ~160px, large ~320px; no cross-hatching below 144px; icons below 72px. At most one drawing per screen. Shipped as single-colour SVG (`currentColor`) so dark mode turns the lines light and drops the paper.
- **Photography:** real MAM classes; everyday colour for portals, black-and-white campaign treatment for the public site; media consent before a child appears; first names only.
- **People:** the stored photo replaces the initials circle wherever consent allows.
- **Charts:** progress ring, week strip, attendance bar, fee balance bar, practice-minutes columns. Every chart prints its number, reaches 3:1, never relies on colour, and takes widths from `data-pct` classes (no `style=`).
- **Motion (Emil Kowalski's rules, being enforced now):** motion marks a change, never decoration or load; nothing animates that is used constantly (⌘K, tabs, menus); UI under 300ms, ease-out in, faster or instant out; transform and opacity only; no scale from 0; hover only on fine pointers; reduced motion keeps opacity and drops movement; spinners keep spinning. Drawings may draw themselves once, at a milestone.
- **Words:** sentence case, verb + noun buttons, Lagos time always, errors beside the field and saying what to do, no emoji, no exclamation marks, no "please"/"successfully".

Design system (tokens, 27 components, brand book, photography, illustration):
https://claude.ai/artifact/UawitMnxcKU5fYAmVfEtsS

---

## 2. Admin console (confirmed)

Detail: `2026-12-console-redesign/PROPOSAL.md`, `DESIGN-BRIEF.md`, `MANAGEMENT.md`, `RESEARCH.md`.

**Measured:** 9 areas / 38 screens; 6,351 explanatory words (58% of non-table words); 16 queues on 16 screens; 42 actions with no button; settings over nine screens.

**Structure**
```
Today          one inbox of every item of work
Admissions     Applications · Auditions · Letters · Teaching applications · Bursaries
People         Students · Families · Staff · Messages · Support
Classes        Classes · Timetable · Attendance · Calendar · Recitals · Curriculum
Money          Invoices · Payments · Staff pay · Price books · Charges · Store
Reports        every report
── foot ──     Compliance (Safeguarding · Vetting · Data protection · Community · Audit)
               Settings (Settings · Integrations · System health · Identity review)
avatar         My account · Phone view · Sign out
```
- **Today:** Figures line, filters with counts, Overdue · Today · Waiting on someone else; one verb per row; rows open in a 480px side panel (J/K, Enter, E); empty = "Nothing needs you."
- **Records as hubs:** Student, Family, Class, Staff, Application, Invoice — two columns, one primary action, the rest in "⋯", DangerZone last.
- **Text budget:** subtitle ≤ 12 words; policies move to a "How this works" drawer (`?`). Target: 6,351 → under 800 words.
- **Manage properly:** every managed thing has list + record (New, Edit, History, Archive); Settings home with search, SaveBar per section, defaults shown, from→to history; Integrations page (R2, Kapso, Paystack, mail, AI) with write-only keys; Access screen with role templates and a second admin to raise access; offboarding Suspend → Deactivate → Erase; price books with effective dates; CSV import with preview; every orphan action gets its button.
- **Unchanged:** every write still posts to `admin/index.php`; providers, caps, audit, two-person checks and refusals stay; `admin/phone.php` stays a limited surface.

---

## 3. Instructor portal

Detail: `2026-12-portals-redesign/PROPOSAL-portals.md`, `AUDIT-portals.md`, `RESEARCH-children-and-portals.md` §3.3.

**Measured:** 25 screens; no pictures; Home mostly empty with no view of the day; class page 3,700px of four always-open forms.

**Tabs:** Today · Register · Marking · Students · More.
- **Today:** the day as a timeline in time order, each session with its class picture; each session closed by one form (register + note: "All present", then the exceptions); below it the owed queue (registers, marking, progress reports), which empties as it is done.
- **Register:** kept; bigger marks, icon + word, solid fill tokens.
- **Marking:** kept exactly — the audio-only control is untouched; waveform drawn.
- **Hand-ins (structured):** the student's parts in order; the teacher writes a **remark per part plus an overall remark**; the recording part feeds the existing marking sheet; the student's self-check shows beside the teacher's marks only after marking.
- **Class page:** tabs (Roster · Sessions · Syllabus · Notices); each form opens only when asked.
- **Students:** photo grid; a student's record with lessons, attendance and hand-ins.

---

## 4. Student portal (with KTAMS mode)

Detail: `PROPOSAL-portals.md`, `RESEARCH-children-and-portals.md` §1, §2, §4, §5.

**Measured:** 22 screens; no pictures; four full-width primary buttons on Train; achievement card renders unstyled.

**Tabs:** Home · Practise · Learn · Classes · More (renamed from Train and Attend).
- **Home:** photo and name, the single next step (kept), next-class card with the instrument drawing, week strip, a progress ring per course.
- **Practise:** one "Start practice" button; metronome and timer as drawn tools; the week drawn as seven days.
- **Learn:** a card per course with its drawing and ring; lessons as named stages (Starter → Grand Master).
- **Classes:** class picture, check-in as one large button/QR, attendance as a bar.
- **Milestones:** a drawing that draws itself once, one sentence naming what was done; no points, currency or shop.
- **Structured hand-in:** step by step, one part per step on a phone, server-saved drafts, review before sending, versions kept on "Ask for another go". Parts: recording · practice minutes (read from the log) · reflection · self-check (Not yet / Getting there / Got it — never a score) · question for the teacher · photo of written work. Teacher remarks come back laid against the same parts.

**KTAMS mode** — a server-decided mode of the same portal (`data-mode="ktams" data-band="early|middle|teen"`), not a second app; bands follow the UK children's code; unknown age counts as the youngest.

| | Adult | KTAMS 5–8 | KTAMS 9–12 | KTAMS 13–15 |
|---|---|---|---|---|
| Wording | Current | One instruction per screen, ≤ 8 words, "Read it to me" | Short sentences, plain verbs | As adult; never "kids" |
| Size | 16px controls | Body 17px, main buttons ~80px, tap for every drag | Body 15px, main buttons 56px | As adult |
| Home | Five tabs | Hub of 3–4 large drawn cards, tabs kept for the helping adult | Five tabs | Five tabs |
| Practice | Streak + week | Seven-square week, no count | Week + private streak | As adult |
| Hand-in reflection | Prompts | Three faces or speak | Two stars and a wish | Proud of / next time |
| Adult actions | In portal | "Ask your grown-up" | Same | Same, with a link to show them |
| Who can see | Account page | A drawn eye: "Your teacher can see this…", read aloud | In words | Explains the balance |

No mascot: read-aloud and the teacher's own recordings give instructions a voice. Celebrate specific work, rarely. Stopping is offered neutrally; a pause never costs progress.

---

## 5. Parent portal

Detail: `PROPOSAL-portals.md`, `RESEARCH-children-and-portals.md` §3.2.

**Measured:** 15 screens; no pictures; Fees 3,484px with 24 bank-transfer inputs open at once and no way to pay everything.

**Tabs:** Home · Children · Fees · Messages · More.
- **Home:** one photo card per child with one fact and one action (practice this week as minutes, days and streak — never the log; next class; anything needing them); one family money total; one daily digest naming every child.
- **Fees:** family balance at the top with **Pay all**; invoices as short rows; the transfer form opens only when chosen.
- **Reports:** the published report, band drawn, unevidenced competencies named once.
- **Hand-ins:** done or not, and the published outcome; never the recording, reflections or self-check; the overall teacher remark only where the guardian's scope already allows feedback.
- **WhatsApp:** opt-in per guardian with the number in E.164; reminders, invoices, receipts, offers and reports by approved template; STOP to opt out; never a refusal, invite link or password by WhatsApp.

---

## 6. What never changes

No ranking of children; no automatic score of a child's playing; marks only after the panel publishes; no risk score shown; guardians see practice as progress; the server decides every refusal and boundary; 16px controls; one palette per page; no inline styles; the accessibility contract; every write through the existing handlers.

---

## 7. Built alongside (branches merging next)

| Work | What |
|---|---|
| Cloudflare R2 | Every stored file (headshots, takes, recordings, payment slips, letter signatures, class-space files) through one storage layer; R2 private bucket with short presigned links, local disk fallback; resumable copy tool; Integrations card and test |
| Kapso WhatsApp | Templates for applications, decisions, offers, invoices, reminders, receipts, invites ("check your email"), recitals, reports; opt-in and STOP; inbound to the office; status card and test |
| Application form | Country ↔ dialling code both ways, E.164 phone, Nigerian states, email typo hint, live age driving the guardian/KTAMS steps, "same address", fees in local currency (estimate), draft saved time |
| Motion pass | Every animation audited and fixed against Emil's rules; static guards in the design-system tests |
| Structured hand-ins | Templates per assignment type, step-by-step hand-in, versions, teacher remarks per part and overall, KTAMS wording |

---

## 8. Fix first (found by the audit)

1. Achievement card unstyled on student Attend (its CSS is in `portal.css`, no longer loaded).
2. Class times possibly an hour out ("check-in opens 5:33 PM" for a 5:03 PM class): trace whether a provider sends Lagos time without `+01:00`.
3. Instructor student record opened without an id says "You do not have access" instead of "Choose a student".

---

## 9. How it gets built

1. Design system: add a portal section (icon map, drawing slots, charts, photo card, child card, KTAMS bands).
2. Claude Design draws, at 390 and 1440: console shell + Today + side panel; student Home + Practise (adult and KTAMS 5–8); structured hand-in; guardian Home + Fees; instructor Today + class page.
3. Rebuild in code one surface at a time behind the existing URLs; each tested, browser-checked and committed before the next.
4. Commission the ~18 drawings (guitar exists): piano, drums, violin, voice, trumpet, saxophone, metronome, music stand, score, calendar page, certificate, practice timer, empty inbox, empty class, welcome, milestone, sign-in — plus child-sized situations for KTAMS. Placeholders cut from the guitar until then.

---

## 10. Decisions for the owner

Taken on the recommended defaults until told otherwise:
1. Tabs as above (student Train → Practise, Attend → Classes).
2. Each portal keeps its colours; the console keeps its own.
3. No orange inside drawings for adults.
4. Commissioned illustrator; placeholders until then.
5. Drawing order as in §9.

Still open:
6. KTAMS 5–8: may a drawing carry one loose orange wash?
7. KTAMS 5–8: Andika for the instruction line (second typeface, self-hosted)?
8. KTAMS 5–8: does the drawn hub replace the tab bar or sit above it?
9. May a guardian move a child to another band (a strong reader of 7, a struggling reader of 11)?
10. May the repository hold photos of children (it is open source)? Until yes, they stay in the design system only.

---

## Files

```
2026-12-REDESIGN.md                       this document
2026-12-console-redesign/
  PROPOSAL.md  DESIGN-BRIEF.md  MANAGEMENT.md  RESEARCH.md
2026-12-portals-redesign/
  PROPOSAL-portals.md  AUDIT-portals.md
  RESEARCH-portals.md  RESEARCH-children-and-portals.md
```
