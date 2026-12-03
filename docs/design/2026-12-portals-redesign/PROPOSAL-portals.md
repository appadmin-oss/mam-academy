# Portals redesign — proposal (2026-12-03)

Status: **for the owner to confirm.** No code changes until confirmed.
Covers the student, guardian and instructor portals. Evidence: `AUDIT-portals.md`
(62 screens measured, screenshots in `/home/user/ux/portals-audit/`) and
`RESEARCH-portals.md` (sources for every rule below).

## What's wrong (measured)

| Measure | Now |
|---|---|
| Screens | 62 (student 22, instructor 25, guardian 15) |
| Photographs or illustrations | **0** on every screen; every person is an initials circle, though headshots are stored |
| Icons | 207, all Font Awesome solid, no labels on many |
| Charts or progress visuals | 30, on only 7 screens |
| Near-empty screens (≤ 60 words, one viewport) | 29 |
| Screens over two phone heights | 10 (instructor class page 3,700px, guardian Fees 3,484px) |
| Desktop | content stops at 560px inside 1,040px cards |

The owner's words: text-only, terrible UX, poor icons. The numbers agree.

## What good apps do (RESEARCH-portals.md)

- **Pictures mark moments, not every screen**: empty states, first visits, milestones, a picture per class (Google Classroom, Atlassian, GOV.UK, Shopify).
- **The child's own work is the best picture**: their photo, their recording, their certificate (Seesaw, Toddle, Brightwheel).
- **Progress is drawn**: a ring per course (Flowkey), named stages (Khan Academy), a streak (Duolingo — the personal part only).
- **Icons always have words**, tabs stay labelled, badges only for things needing attention (Apple HIG, NN/g).
- **Children need big targets and short words; teenagers hate childish styling** (NN/g). A grown-up sketch style fits ages 6–17 better than cartoons.

## The proposal

### 1. One visual language for all three portals

- **Icons:** Lucide (the console's set), outline, labelled. Music is covered: `metronome`, `piano`, `drum`, `guitar`, `clef-treble`, `eighth-note`, `mic-vocal`, `certificate`, `calendar-check`, `scan-qr-code`, `flame`. Font Awesome goes.
- **Illustration:** the official hand-drawn sketch style (design system, "Illustration"), in three sizes: spot 72px, medium 160px, large 320px. Simpler drawings at small sizes (no cross-hatching below 144px); icons below 72px. One drawing per screen at most.
- **Photography:** real class photos on sign-in, welcome and empty "your class" screens, with media consent.
- **People:** the stored photo replaces the initials circle wherever there is one (consent-gated as today).
- **Charts:** progress ring, streak strip, attendance bar, fee balance bar, practice-minutes columns. Every chart prints its number as text, reaches 3:1, never relies on colour alone, and takes its values from `data-pct` classes (no `style=`).
- **Palette:** keep each portal's current tokens (portal-v2.css) and add the illustration and photo rules. *(Decision 2.)*

### 2. Student portal (Home · Practise · Learn · Classes · More)

- **Home**: their photo and name, the one next step (kept — it works), next class card with the instrument drawing, streak strip, and a progress ring per course.
- **Practise**: one big "Start practice" button (not four), the metronome and timer as drawn tools, the week drawn as seven days.
- **Learn**: a card per course with its instrument drawing and ring; lessons as a path of named stages (Starter → Grand Master, already in the data).
- **Classes**: the class with its picture, check-in as one large QR/button, attendance drawn as a bar.
- **Milestones**: a full-screen drawing moment once per milestone (the existing `celebrate`, restyled — today the card renders unstyled).

### 3. Guardian portal (Home · Children · Fees · Messages · More)

- **Home**: each child as a photo card: this week's practice (minutes, streak, days — never the log), next class, any action needed.
- **Fees**: one family balance at the top with **Pay all**, invoices as short rows; the bank-transfer form opens only when chosen (today 24 inputs are open at once).
- **Reports**: the published report with the band drawn, unevidenced competencies named once, as now.
- Empty states drawn ("No messages yet").

### 4. Instructor portal (Today · Register · Marking · Students · More)

- **Today**: a real day view (timeline of sessions, with the class picture), then the queue (registers, marking, reports owed). Today it is mostly empty.
- **Register**: kept; larger marks with icon + word.
- **Class page**: tabs (Roster · Sessions · Syllabus · Notices) instead of four always-open forms; each form opens when asked for.
- **Marking**: kept as is (audio-only control untouched); waveform drawn.
- **Students**: photo grid instead of a text list.

### 5. What does not change

Every refusal stays in the provider: no ranking of children, no automatic score
of playing, marks only after the panel publishes, no risk score, guardians see
practice as progress. Routes, providers and writes stay; the redesign is markup,
CSS and the drawing set. 16px controls, one palette per page, reduced motion,
the accessibility contract — all kept.

## Fix first (found by the audit)

1. **Achievement card unstyled** on student Attend (its CSS lives in `portal.css`, which v2 no longer loads).
2. **Check the class times.** The audit saw "Check-in opens 5:33 PM" for a 5:03 PM class: `P.timeLagos` reads a time with no offset as UTC. Either a provider sends Lagos wall clock without `+01:00`, or the seed did. To be traced before the redesign.
3. Instructor `record` screen opened without a student id shows "You do not have access" rather than "Choose a student".

## The drawing set (to commission)

About 18 drawings, in the official style: guitar (have), piano/keyboard, drums,
violin, voice/mic, trumpet, saxophone, metronome, music stand, score, calendar
page, certificate, practice timer, empty inbox, empty class, welcome, milestone,
sign-in. Each drawn once and delivered as single-colour SVG at the three sizes.
Commissioned, not generated (protectability; RESEARCH-portals.md §3).

## How it gets built

1. Design system: add a portal section (icons map, drawing slots, charts, photo card, child card).
2. Claude Design draws: student Home + Practise, guardian Home + Fees, instructor Today + Class page, at 390 and 1440. Owner reviews.
3. Rebuild in code one portal at a time, tests and browser pass per portal.

## Decisions for the owner

1. The five tabs per portal above, or changes.
2. Keep each portal's current colours, or move all three onto the console's palette.
3. Orange inside a drawing: none (your guitar poster) or one object per drawing (research's suggestion).
4. Who draws the set: a commissioned illustrator (recommended), or placeholders from the guitar until then.
5. Which screens Claude Design draws first.
