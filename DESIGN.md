---
name: MAM Academy portals
description: The portal-v2 design system — student, guardian and instructor portals on one stylesheet, refined 2026-11.
colors:
  bg: "#FFFFFF"
  raised: "#FFFFFF"
  sunken: "#F3F3F2"
  quiet: "#F6F6F5"
  inset: "#ECE9E4"
  ink: "#211A13"
  on-ink: "#FFFFFF"
  text: "#211A13"
  text-2: "#3D342B"
  text-3: "#6E655C"
  text-on-chip: "#6E655C"
  accent: "#F2A93B"
  accent-text: "#9A5B00"
  accent-ink: "#211A13"
  accent-on-ink: "#F2A93B"
  good: "#2E7D5B"
  good-text: "#1F7A4D"
  warn: "#7A4A00"
  warn-bar: "#C77E00"
  bad: "#B42318"
  bad-line: "#B42318"
  fill-good: "#1F7A4D"
  fill-warn: "#9A5B00"
  fill-bad: "#B42318"
  on-fill: "#FFFFFF"
  dark-bg: "#120E0A"
  dark-raised: "#1F1914"
  dark-ink: "#F4EFE9"
  dark-text: "#F4EFE9"
  dark-text-3: "#A39A90"
  dark-accent: "#F2A93B"
  dark-accent-text: "#F2A93B"
  panel: "#211A13"
  dark-panel: "#2A1E14"
  console-page: "#FAFAF9"
  console-surface: "#FFFFFF"
  console-chip: "#F0F0EF"
  console-active: "#EBEBE9"
  console-ink: "#0B0B0C"
  console-ink-hover: "#26262B"
  console-ink-3: "#4A4A50"
  console-ink-4: "#5D5D63"
  console-accent: "#E2650F"
  console-accent-text: "#B34708"
  console-good: "#0A6344"
  console-warn: "#8A5A00"
  console-bad: "#B0203C"
  console-scrollbar: "#8E8E94"
  console-scrim: "rgba(11, 11, 12, 0.48)"
typography:
  h1:
    fontFamily: "Cormorant Garamond, Georgia, serif"
    fontSize: "26px"
    fontWeight: 700
    lineHeight: 1.15
    letterSpacing: "-0.015em"
  h2:
    fontFamily: "Cormorant Garamond, Georgia, serif"
    fontSize: "20px"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.01em"
  name:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "17px"
    fontWeight: 700
    lineHeight: 1.25
  title:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "15px"
    fontWeight: 700
    lineHeight: 1.35
  prose:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "15px"
    fontWeight: 400
    lineHeight: 1.65
  body:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.6
  meta:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 400
    lineHeight: 1.5
  caption:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "12px"
    fontWeight: 400
    lineHeight: 1.45
  label:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "12px"
    fontWeight: 700
    lineHeight: 1.2
    letterSpacing: "0.07em"
  figure:
    fontFamily: "Bebas Neue, Impact, sans-serif"
    fontSize: "40px"
    fontWeight: 400
    lineHeight: 1
rounded:
  control-sm: "11px"
  control: "8px"
  card: "12px"
  control-lg: "14px"
  card-lg: "18px"
  sheet: "22px"
  pill: "100px"
spacing:
  sp-1: "4px"
  sp-2: "8px"
  sp-3: "12px"
  sp-4: "16px"
  sp-5: "20px"
  sp-6: "24px"
  sp-8: "32px"
  sp-12: "48px"
components:
  card:
    backgroundColor: "{colors.raised}"
    rounded: "{rounded.card-lg}"
    padding: "20px"
  row:
    textColor: "{colors.text}"
    padding: "12px 20px"
    height: "60px"
  button-primary:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.on-ink}"
    rounded: "{rounded.control-sm}"
    height: "44px"
  button-action:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.on-ink}"
    rounded: "{rounded.control-lg}"
    height: "52px"
  button-pay:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.on-ink}"
    rounded: "{rounded.control-lg}"
    height: "56px"
  chip-good:
    textColor: "{colors.good-text}"
    rounded: "{rounded.pill}"
    typography: "{typography.caption}"
  field:
    backgroundColor: "{colors.raised}"
    textColor: "{colors.text}"
    rounded: "{rounded.control}"
    height: "48px"
---

# MAM Academy portals — design system

The source of truth is `assets/css/portal-v2.css` (scoped under
`[data-portal="v2"]`); this file records it. Product truth is in
`PRODUCT.md`; the measured accessibility contract and the traps are in
`CLAUDE.md`. The research behind the 2026-11 refinement is
`docs/design/2026-11-design-system/RESEARCH.md`, the before-state
`CRITIQUE.md` beside it.

## Overview

**Operate mode** on all three portals: the visitor came to finish a task, so
the interface is a working product of its category first — a bottom bar on a
phone, a left rail on a desktop, a More sheet, lists, cards, standard form
controls. The academy's world lends only four things: the cool grey ground
with ink panels and one warm orange accent; serif page titles (Cormorant
Garamond) over an Inter interface; Bebas Neue for figures; and one signature
move — **the ink card**: each home screen leads with ONE dark panel holding
the one next thing (the instructor's session, the student's next step), and
nothing else on the screen is dark.

Calm and precise. Brand lives in the details: tabular figures, the serif
title, the accent used only for "now" and for focus.

**Modes per surface.** Portals: Operate. The admin console: Operate (done
2026-11-30, see "The admin console" below). The public site: Persuade for landing pages, Read for policies and
guides (next pass). A surface's mode is set by what its visitor needs, not by
the product.

## Colors

Restrained: neutrals carry the page, one accent carries "now / selected /
focus", and the semantic trio carries state.

⚠️ **The palette is the 2026-12 prototype's warm set** (owner, 2026-12-08:
"use the prototype's warm palette. Use EVERYTHING AS IS in the prototype").
The tokens map one to one onto the prototype's `--u-*` (light) and
`.cl.u-dark` (dark): ink `#211A13`, body `#3D342B`, mute `#6E655C`, amber
`#F2A93B` with `#9A5B00` for amber words, a WHITE page, card edge `#E6E2DC`,
control edge `#CFCAC4`. Every pair was measured before it shipped (text-3 5.71:1
on white and 5.14:1 on `sunken`, so one mute serves chips too). `panel` is the
prototype's dark class card; unlike `ink` it stays dark in dark mode.

- **Surfaces.** `bg` page, `raised` cards and the rail, `sunken` chips and
  segmented controls, `quiet` calm panels, `inset` tracks and avatars.
- **Text.** `text` > `text-2` (body) > `text-3` (meta, 5.71:1 on `bg`).
  `text-on-chip` is the same warm mute now (5.14:1 on `sunken`); keep the token.
- **⚠️ Fills vs text.** `accent`, `good`, `warn-bar`, `bad-line` are FILLS
  (bars, dots, borders). Words use `accent-text`, `good-text`, `warn`, `bad`.
  A solid state carrying a word uses `fill-good/warn/bad` with `on-fill`.
- **⚠️ `ink` inverts in dark mode.** Anything painted on it uses `on-ink`,
  `on-ink-2`, `on-ink-line`, `accent-on-ink` — the pair flips with the theme.
- **Dark** is its own palette (not a filter), declared with
  `color-scheme: dark` so native controls follow.
- **Browser surfaces.** `--selection` (amber at 30%), `caret-color`
  and `accent-color` = `accent-text`, `scrollbar-color` = `--scrollbar`.

## Typography

One role scale, fixed px, seven steps (tokens `--fs-*`):

| Role | Size / leading | Face | Use |
|---|---|---|---|
| h1 | 26 / 1.15, −0.015em | serif 700 | the page title (also drawn in the top bar at 20) |
| h2 | 20 / 1.25, −0.01em | serif 700 | card headlines, the ink card's title, section titles |
| name | 17 / 1.25 | Inter 700 | a person |
| title | 15 / 1.35 | Inter 700 | row and card titles |
| prose | 15 / 1.65 | Inter 400 | paragraphs a reader actually reads |
| body | 14 / 1.6 | Inter 400 | card-supporting copy, controls |
| meta | 13 / 1.5 | Inter 400 | meta lines, notices |
| caption | 12 / 1.45 | Inter 400 | the floor for running text |
| label | 12 / 1.2, +0.07em caps | Inter 700 | a section heading of ≤6 words |

- 16px is the **form-control floor** (iOS zoom), not a role.
- Figures (money, counts) are Bebas Neue, tabular: 40 (34 desktop), 22 in a KPI.
- Every number that is the content is `tabular-nums`.
- Headings `text-wrap: balance`, body `text-wrap: pretty`; prose capped at
  72ch on desktop.
- The Display & access settings scale the root (112.5% / 125%), switch to
  Atkinson Hyperlegible, or drop web fonts ("Less data").

## Layout

- **Spacing scale** (`--sp-*`, 4px base): 4 · 8 · 12 · 16 · 20 · 24 · 32 · 48.
  Inside a group 4–12; between cards 16; card padding 20; page regions 32+.
  More space above a heading than below it (card head: 16 top, 8 bottom).
- **Phone (<900px).** Sticky top bar naming the screen; content in a 16px
  gutter; fixed bottom bar of five destinations; the More sheet for the rest;
  `--bar-reserve` keeps the last row clear of the bar plus the safe area.
- **Desktop (≥900px).** A 248px left rail (brand, destinations, the More list
  inline, the person at the foot) and ONE content column, 1,240px including
  32px gutters (the prototype's `.pg`, 2026-12-08), shared by the top bar and
  every screen of all three portals.
  Cards take the column's full width; it is their action rows that are capped
  (560px) and their prose (72ch).
- Rows, not cards, for lists: a `.p-row` is a hairline and a 60px target.
- Responsive changes are structural (bar → rail, sheet → inline list,
  `.p-row` wrap below 360px), never fluid type.

## Elevation & Depth

One ladder; each step an offset with a soft blur:

| Token | Light | Use |
|---|---|---|
| `--elev-1` | `0 1px 2px / 5%` + `0 1px 1px / 3%` | cards (beside their hairline border) |
| `--elev-2` | `0 1px 3px / 10%` + `0 2px 6px / 6%` | the selected segment, a switch knob |
| `--elev-3` | `0 8px 24px / 18%` + `0 2px 6px / 8%` | toasts — anything floating over the page |
| `--elev-sheet` | `0 −12px 40px / 18%` | the More sheet, casting upward |

Dark mode deepens every step (black at 30–50%). "Less data" removes all
shadows.

## Shapes

Radii are tokens only (`--radius-*`); the one literal in the stylesheet is the
4px focus-ring corner. Phone: cards 18, full-width controls 14, small
controls 11, sheet 22. Desktop: cards 12, controls 8. Pills 100.

## Components

- **Card** `.p-card` — raised, rule border, `elev-1`, 20px padding.
  Variants: `is-flush` (rows edge to edge), `is-quiet`, `is-urgent` (full
  bad-line border), `is-thread` (full accent-line border).
- **Ink card** `.i-next` / `.s-hero` — the one dark panel; title first, then
  the meta line opening with the *when* (`.p-when`), then a capped action row.
- **Row** `.p-row` — icon gutter, main column (`flex: 1 1 0`), trailing chip
  or figure, chevron for navigation.
- **Buttons** — `.p-primary` (one per view), `.p-outline`, `.p-ghost`,
  `.p-action` (52px full-width card action; `is-pay` 56px; `is-alt` outlined),
  `.p-icon` (44px target), `.p-back` (names its destination).
- **Chip** `.p-chip` (+ `is-good/warn/bad/accent`) — 12px, pill, words.
- **Notice** `.p-notice` — icon + words, never colour alone.
- **Field** `.p-field` — persistent `<label for>`, 16px input, error as icon +
  words beside the control (`role="alert"`).
- **States** — empty `.p-empty` (teaches the next step); loading = the same
  shape with a spinner, deferred 300ms; error `.p-empty.is-error` with the way
  back; stale `.p-stale`; write feedback `.p-toast` (errors are alerts and do
  not time out).
- **Child switcher** (guardian) `.p-switcher` — a segmented control in the
  top bar, on every child-scoped screen.

### Motion

Purposeful only: a press, a surface arriving, a state flipping. Never on load,
tab change or a list painting.

| What | Property | Duration | Easing |
|---|---|---|---|
| Press | `transform: scale(0.97)` | 120ms | `--ease-out` `cubic-bezier(0.23,1,0.32,1)` |
| Hover (pointer devices only) | background / border colour | 160ms | ease-out |
| Switch | knob transform, track colour | 160ms | ease-out |
| Toast in | opacity + 8px rise, origin bottom | 200ms | ease-out |
| Sheet in | `translateY(100%)` → 0, origin bottom; scrim fade | 280ms | `--ease-drawer` `cubic-bezier(0.32,0.72,0,1)` |
| Sheet / toast out | — | instant | exit faster than enter |
| Something new since last visit (a checklist tick, a "Lately" row) | tick `scale(0.6)`→1 / row 6px rise, with opacity | 240ms / 200ms | ease-out |

**Motion marks change, never presence** (2026-12): `sinceLast(key, ids)` in the
portal scripts remembers per device what was already seen; only what became
true since then moves, once. A first visit animates nothing. Movement shows
cause (this happened), timing stays under 300ms, exits are instant, and under
reduced motion the change still fades in without moving.

Reduced motion: no movement (no scale, rise or slide); opacity and colour
changes stay; the loading spinner keeps turning, slowed.

## The admin console (`assets/css/admin-v2.css`, 2026-11-30)

The second pass. The console keeps its OWN palette — the light warm-neutral
one (`--ac-page #FAFAF9`, `--ac-ink #0B0B0C`, the orange `--ac-accent`),
not the portals' cool grey and not the warm dark `main.css` palette the
retired `admin/index.php` used — and takes everything else from this
system as `--ac-` tokens. Before-state, ranked findings and counts:
`docs/design/2026-11-design-system/CRITIQUE-console.md`; pinned by
`test_console_design_system.php`. The phone subset (`admin/phone.php`,
the `.ap-*` block) shares the sheet and its tokens but keeps its own 52px
control scale and was not part of the pass.

- **Type.** `--ac-fs-caption/meta/body/title/name/h2/h1` = the same
  12 · 13 · 14 · 15 · 17 · 20 · 26. The page title is Cormorant Garamond at
  26 (it was Inter 28); KPI figures are Inter 700 at 20, tabular (they were
  24 — data beside the title, not a hero number). Density comes from most
  text sitting on body and meta, never from going under 12. Tracked caps
  (column heads, the rail's group label, tags) use one tracking,
  `--ac-track-label` (0.07em). Every `.ac-table` is `tabular-nums`.
- **Spacing.** `--ac-sp-1…12`, the same 4px scale; table rows read
  `--ac-row-y` (12 comfortable, 8 compact).
- **Depth.** `--ac-elev-1` (cards and the KPI strip, beside their hairline),
  `-2` (the switch knob, the lifted rail head), `-3` (a filter menu),
  `-overlay` (⌘K and the phone rail over `--ac-scrim`). Nothing else casts.
- **Focus.** One ring everywhere: 2px `--ac-accent-d`, offset 2. The TEXT
  accent, because the fill accent is 2.88:1 against the selected rail tint;
  `--ac-accent-d` is 5.50 on white, 4.60 on the tint, 3.58 against ink.
  Fields ring on `:focus` and `:focus-within` (Chrome's date-picker stop).
- **Phone.** Every table stacks below 720px (CLAUDE.md) and a stacked row
  is a hairline, not a card inside its card. Controls are 16px and 44px
  tall there; notes 15px.
- **Browser surfaces.** `color-scheme: light`, `::selection`,
  `caret-color` and `accent-color` = `--ac-accent-d`, a thin
  `scrollbar-color` (the rail's bar is no longer hidden).
- **Motion.** Press `scale(0.97)` 120ms ease-out on buttons, pills and the
  segmented control; hover only under `(hover: hover) and (pointer: fine)`;
  the switch knob moves by transform; the phone rail slides in on the
  drawer curve and closes instantly. ⌘K, filter menus, screen changes and
  lists do not animate. Reduced motion keeps colour and drops movement.
- **The Applications inbox (2026-11-30).** The owner's "this admissions
  page is not clean" was answered with NGG's inbox and standard inbox
  practice: ONE toolbar row (kind segmented control, a Show menu, flag chips,
  an "N overdue" chip in place of a prose banner, search); a list grouped
  Overdue · New · Waiting with each row's waiting time toned against its
  stage's promise (`mam_adm_sla`: neutral, warn at two thirds, bad past);
  the open application as ONE card — header, a two-column summary with the
  rest behind "More details", a dot stepper, readiness as "N of M ready"
  with only the open items, and ONE action bar (`mam_adm_action_bar`: the
  recommended move as the primary, three more, the rest in More, refused
  moves listed there with their reason). A move opens a panel only when it
  needs input; a toast says what happened and who was told. Keys j/k ·
  Enter · x · 1–3 · s · ? (an overlay), never while typing. Below 1181px the
  list and the application are two views; on a phone the action bar is
  sticky above the safe area. Measured: the detail went from ~3,100px to
  ~530–920px at 1440. Explanatory paragraphs moved into `title`s or out.
- **The open application as a record page (2026-11-30, second pass).** The
  owner's "Improve the interface": the primary move sat under an eight-item
  checklist, the facts were one debug string, two counts disagreed, the
  toolbar had five control styles. Now, after Salesforce's highlights panel and
  Linear/Front's issue view: the HEADER holds name (20/600), the stage pill
  with the stepper as small dots beside it ("Step N of M" — the stage's name
  is said once, by the pill), the meta line, and the action bar; it sticks
  under the top bar at ≥1181px, and on a phone the bar is fixed above the safe
  area. Then the move's panel, the key facts as a strip (label 12 muted over
  value 14 — `mam_adm_highlights`: Instrument/Course, Programme by its
  catalogue name, Level, Mode, Applied, Age; never a raw ISO date), the
  contacts as label-beside-value lines (a "Letters" row slots in there),
  readiness (one neutral to-do mark; red only on an item that stops the
  refused main move; every fix the same quiet small button with a short verb),
  More details, History. Sections are separated by space (24), not boxes;
  links in the card underline on hover, except a blocker's inline fix. The
  toolbar's controls all read `--ac-ctl-h` (36, 44 on a phone) with one rule
  and one corner; "Overdue" is a chip whose count badge alone is red. A list
  row is two lines: name and waiting time (right, tabular) on the first; the
  stage only when it differs from its run's usual one (said once, in the run's
  heading), the reference line, "by guardian" (the middle field truncates
  first) and the flags on the second. The page title and the list read ONE
  count (the model's total; a filtered view says "N of M shown").
- **Bans held.** No side bar (the rail's current area is a tint and a
  weight; a timetable event is a tint with a full border); no area eyebrow
  above the strip (the `<nav>`'s accessible name carries it); no card grid as
  page structure (the cohort board is a table); no glass; no Unicode glyph
  as an icon (the settings chevron is drawn).

## The admission letter (`assets/css/letter.css`, 2026-11-30)

A **document**, not a screen: the owner's A4 letterhead
(`docs/design/letterhead/Letterhead-A4.pdf`) reproduced in HTML and in the PDF,
from one set of point measurements (`MAM_LETTER_GEO` in `letter-pdf.php`).

- **Frame.** Navy bar with orange on its right quarter at the top; orange left
  quarter then navy at the foot; 6pt each. Hairlines `#E3E6EA` at 120.25pt and 781pt.
  48pt margins. `@page { size: A4; margin: 0 }`, print colours exact.
- **Head.** The logo tile (62.5pt, 10pt corners), "MAM Academy" in Cormorant
  Garamond Bold 27.7pt, "MYSTERY · ART · MUSIC" Inter SemiBold 7.5pt tracked 2.08pt
  in `accent-text`; contact column right: email `accent-text`, phone `text-2`,
  website SemiBold `ink`.
- **Meta.** "OUR REF" / "DATE" labels SemiBold 7.5pt tracked, `text-3`; values 9.45pt.
- **Body.** Inter 10.1pt on 16.5pt; recipient (name SemiBold) on 16.25pt; the
  subject in Cormorant Bold 15.75pt; "Yours faithfully,"; the signatory SemiBold
  and "[Position], MAM Academy" in `text-3`.
- **Verify block** above the footer rule: the QR (50pt) and "VERIFY THIS LETTER"
  with the short address. **Footer** as the letterhead: Office address left,
  "Instruments · Voice · Theory / Onsite in Lagos and online" right, 7.1pt.
- **Rules.** Self-hosted fonts (`assets/fonts`), the same files the PDF embeds.
  Kerning and ligatures off so the page breaks lines where the PDF does. No
  `style=` attributes. A replaced letter carries a faint "Replaced" stamp; a
  withdrawn one is not drawn at all. Around it on screen: one toolbar (Download
  PDF), horizontal scroll on a phone, nothing else.

## Do's and Don'ts

Do:
- Put the *when* in the meta line under a title.
- Use a full border, a tint, or a leading icon to mark a special card.
- Measure every new text/background pair in both themes (≥4.5:1, 3:1 large).
- State a refusal as a sentence; name the action on every control.
- Bump `portal-v2.css?v=` on all three portal pages.

Don't (bans):
- ⛔ A kicker/eyebrow label above a heading — except where a screen is the
  2026-12 prototype AS IS (owner, 2026-12-08): the instructor Today's "Next
  class". Such a screen's CSS sits between `⟦prototype⟧` and `⟦end prototype⟧`
  and carries the prototype's own sizes; the role-scale test reads around it.
- ⛔ A bar down one side of a rounded box (border, inset shadow or pseudo-element).
- ⛔ A card inside a card (an empty state inside a card loses its card).
- ⛔ Gradient text; glass as decoration; emoji or Unicode glyphs as icons.
- ⛔ Inline styles, from markup or from JavaScript.
- ⛔ A fill token for words; white hardcoded on `ink`.
- ⛔ `transition: all`, `ease-in`, animation on frequent or keyboard actions,
  ungated hover motion.
- ⛔ Text below 12px; a form control below 16px.
