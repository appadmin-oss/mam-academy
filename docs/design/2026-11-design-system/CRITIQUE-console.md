# Admin console critique — before the 2026-11 design-system pass

⚠️ DEGRADED: single-context (no sub-agent run; the design review and the
mechanical evidence were gathered in one context, in that order).

Scope: `admin/console.php` and its 36 screens (`mam_console_screens()`),
each captured at 390×844 and 1440×900 against a seeded academy — two
classes, six students, a two-child guardian, four invoices (issued,
part-paid with a bursary, overdue, draft), an office receipt checked by a
second person, a bank transfer the family reported and nobody has checked
yet, applications of every kind (year-round, Grand Musician, Crash, summer,
Scholars Initiative, faculty), a bursary application and eleven identity
review items. 72 captures in `/home/user/ux/console/before/`. Mechanical
evidence from impeccable's `detect` on the console sources and a DOM probe
run on every rendered screen, plus a Tab walk of the first 60 stops (all
scratch tooling, not in the repo). `admin/phone.php` shares the stylesheet
but is a separate surface and was not part of this pass.

**Palette.** The console's own palette is the light warm-neutral one in
`admin-v2.css` (`--ac-page #FAFAF9`, `--ac-ink #0B0B0C`, the orange
`--ac-accent #E2650F`), light since the Control Room model of 2026-11-25.
The warm dark `--bg:#1B140D … --gold:#E8961F` palette lives in `main.css`
and belongs to the retired `admin/index.php`, not to the console. Nothing in
the critique makes the console palette unworkable: every rendered text pair
already clears 4.5:1. This pass refines it; it does not rebrand it.

## Design health (Nielsen, 0–4)

| # | Heuristic | Score | Key issue |
|---|---|---|---|
| 1 | Visibility of system status | 4 | Failed reads printed with the database's words; badges roll up per area; flash after every write |
| 2 | Match system / real world | 3 | Task words in ⌘K; a few screen names are the office's ("Ledger & FX") |
| 3 | User control and freedom | 3 | Every write posts back to its screen; no undo, by design (audited writes) |
| 4 | Consistency and standards | 2 | Three focus treatments; nine one-off shadows; 131 spacing values off the 4px grid; active part pill never drawn as active |
| 5 | Error prevention | 3 | Second-person checks, confirm on destructive actions; inputs on a phone zoom the page |
| 6 | Recognition rather than recall | 3 | Two-level IA with the area named — as an eyebrow |
| 7 | Flexibility and efficiency | 3 | ⌘K, `G`+letter, density toggle; table headers scroll away on long tables |
| 8 | Aesthetic and minimalist design | 2 | A card of row-cards on every phone table; filter chips boxed in a card; a card grid as the cohort board |
| 9 | Error recovery | 3 | Errors are sentences with the recovery named |
| 10 | Help and documentation | 3 | Every panel ends with the note saying what the screen does not do |
| | **Total** | **29/40** | **Good** — honest machinery, finish debt |

## Design specificity verdict

Authored where it matters: the notes ("Whoever recorded a payment never
checks it", "Aid is not a discount"), the failure register, the refusal to
offer a one-handed void on a phone. What reads as assembled is the finish —
browser-default selection, caret and focus, an accent side bar on the
active rail item, ad-hoc shadows (one of them glass), and phone tables that
draw a bordered card for every row inside a card that is already there.

**Deterministic scan** (detector + DOM probe, 72 captures):

| Finding | Count | Where |
|---|---|---|
| Side bar on a rounded box (ban) | 76 renders, 3 rules | `.ac-navbar` on the active rail item (every screen, both widths); `.ac-wk-ev` timetable event (border-left 3px); `.ac-presult.is-active` in ⌘K |
| Eyebrow above a heading (ban) | 27 screens | `.ac-strip-eyebrow` — the area name in tracked caps above the section strip and the page title |
| Card nested in a card | 249 rows on 33 screens (390) | every stacked table row is a bordered, rounded card inside its `.ac-card` |
| Card grid as page structure | 1 screen | Cohorts: a grid of equal cards (`.ac-kpis > .ac-card`) that is a list of classes |
| Glass as decoration | 1 rule | `.ac-railstick.is-lifted` — `backdrop-filter: blur(14px)` on the rail head |
| Unicode glyph as an icon | 1 rule | Settings group disclosure `content: '›'` |
| Form controls under 16px | 261 controls (390) | every `.ac-input/.ac-select/.ac-textarea` is 14px — iOS zooms the page on focus |
| Focus with no visible ring | 12 stops + every field | `.ac-input:focus` sets `outline: 0` and a 3px ring of the accent at **9% alpha** (≈1.1:1 against white) |
| Off-scale type | 2 sizes of 7 | 24 (KPI value) and 28 (page title) are not on 12·13·14·15·17·20·26 |
| Spacing off the 4px grid | 131 declarations, 14 values | 1 2 3 5 6 7 9 10 11 13 14 18 22 26 px |
| Shadows | 9 distinct, no ladder | 0 30px 80px / 0 16px 40px / −24px 0 60px / 12px 0 40px / 0 8px 22px … |
| Motion | 0 press states; `left` animated; `ease` default | switch knob animates `left`; rail and disclosure on `ease`; hover ungated |
| Browser surfaces | 0 themed | no `color-scheme`, `::selection`, `caret-color`; `.sc` hides the rail's and main column's scrollbars outright |
| Active part pill not drawn | 1 helper, every parted screen | `ac_parts()` writes `aria-current="page"`, the CSS styles `aria-current="true"` |
| Inline style in the shell | 1 | the failed-read card in `console.php` (`style="margin-top:12px"`) |
| Sticky table headers | 0 of 56 tables | long tables lose their column names on scroll |
| Contrast < 4.5:1 | 0 | — |
| Horizontal overflow at 390 | 0 | — |
| Right-aligned figures | 84 of 85 numeric cells | one count column left-aligned |
| `overused-font` (Inter) | 1 | rejected — see RESEARCH.md |

## Priority issues

1. **[P1] Phone fields zoom the page, and fields show no focus.** 261
   controls at 14px under the portals' 16px floor; on iOS every tap into a
   console field zooms and stays zoomed. On a desk, a focused field is told
   apart only by a 9%-alpha wash. *Fix:* 16px on controls below 720px; one
   focus ring (2px accent outline, offset) on every control, fields
   included. *Command:* `/impeccable harden`.
2. **[P1] Phone tables are cards inside cards.** Each stacked row draws its
   own border and radius inside the card holding the table — 249 boxes on
   33 screens, a page of nested frames. *Fix:* a stacked row is a hairline,
   as `.p-row` is in the portals; the card stays the only container.
   *Command:* `/impeccable quieter`, `/impeccable layout`.
3. **[P2] Banned decoration.** The active rail item's accent bar, the
   timetable event's 3px left border, ⌘K's active-row bar, the area
   eyebrow above every strip, the glass rail head. The background, weight
   and `aria-current` already say "here". *Fix:* tint + weight; a full
   border on an event; the area named by the rail and the strip's
   accessible name, not a kicker. *Command:* `/impeccable quieter`.
4. **[P2] No depth, spacing or motion system — only values.** Nine
   shadows, 131 off-grid spacings, no press feedback, `left` animated.
   *Fix:* the portals' scales as `--ac-` tokens: `--ac-sp-*` (4px base),
   `--ac-elev-1/2/3`, `--ac-ease-out`/`--ac-ease-drawer`, four durations;
   press `scale(0.97)`; hover gated to fine pointers.
   *Command:* `/impeccable layout`, `/impeccable animate`.
5. **[P2] The type scale is almost the portals' and not quite.** Seven
   sizes, two off-scale (24, 28); page titles in Inter while the portals
   set them in the serif; tracked caps at four different trackings.
   *Fix:* `--ac-fs-*` = 12·13·14·15·17·20·26; h1 in Cormorant Garamond;
   one label tracking (0.07em). *Command:* `/impeccable typeset`.
6. **[P3] The cohort board is a card grid.** Two classes become two
   dashboard tiles; twenty classes become a wall. *Fix:* a table — name,
   course and lead, seats with the meter, status, actions — which also
   stacks on a phone like every other table. *Command:* `/impeccable layout`.

## Persona red flags

- **Registrar on an iPhone, chasing a bank transfer:** taps the reference
  field on Invoices, the page zooms to 114%, the Verify button is
  off-screen; zooms out; the next field zooms again.
- **Office manager on a desk, keyboard only:** tabs into the filter row on
  Students; the search box gives no sign it has focus.
- **Bursar scanning Invoices at 1440:** forty rows down, the header row is
  gone; "Shown as" and "Total" are two naira-shaped columns with no label.
- **Head of teaching on Cohorts:** two cards for two classes; the action
  ("Roster") is in a grey footer that looks like a note.

## Minor observations

- The rail's and the main column's scrollbars are hidden outright (`.sc`),
  so a short laptop screen gives no sign the rail scrolls.
- KPI strips lead 21 screens. Kept: each tile is data and links to the rows
  behind it; they are re-set smaller (20px) so the page title leads.
- Filter chips sit in a bordered box (`.ac-tabs`), a container for one row
  of controls.
- `.ac-def-block` carries a hardcoded fallback colour (`#E6DED2`) from the
  retired warm palette.

## What's working

- The failure register: a read that fails is printed, never an empty table.
- Phone tables stack with derived labels and explicit ARIA roles.
- One primary per panel, a note at the foot of each, and actions named by
  verb ("Verify and issue the receipt", "Open a draft", "Save the decision").
- Measured contrast on every rendered pair.

## After the pass (re-measured on the same 72 captures)

Captures in `/home/user/ux/console/after/`, same seed, same probe and Tab
walk.

| Finding | Before | After |
|---|---|---|
| Side bar on a rounded box | 76 renders, 3 rules | 0 |
| Eyebrow above a heading | 27 screens (`.ac-strip-eyebrow`) | 0 (the probe's one remaining hit is the timetable's weekday header over a time cell — a grid, not a kicker) |
| Card nested in a card (stacked rows, 390) | 249 rows on 33 screens | 0 |
| Card grid as page structure | 1 screen | 0 (Cohorts is a table) |
| Glass as decoration | 1 rule | 0 |
| Unicode glyph as an icon | 1 rule | 0 (drawn chevron) |
| Form controls under 16px at 390 | 261 | 0 |
| Focus stops with no visible ring | 12 + every field (9% wash) | 0 |
| Text sizes | 7 (24 and 28 off-scale) | 8, all on the scale: 12 13 14 15 17 20 26 + 16 on phone controls only |
| Spacing off the 4px grid | 131 declarations | 0 |
| Distinct shadows | 9 | 4 ladder steps (+ the KPI strip's hairline dividers) |
| Press states | 0 | buttons, pills, segmented control, facet chips |
| Hover rules outside a pointer gate | 15 | 0 |
| Themed browser surfaces | 0 | color-scheme, selection, caret, accent-color, scrollbar |
| Current part pill drawn | no | yes |
| Inline style in the shell | 1 | 0 |
| Tabular figures missed | 1 | 0 |
| Contrast < 4.5:1 / overflow at 390 / JS errors | 0 / 0 / 0 | 0 / 0 / 0 |
| impeccable `detect` | 9 (side-tab 1, radius 1, colour 6, font 1) | 2 (`#000` in the strip's mask gradient; `overused-font`, rejected) |

Priority issues: 1 (phone fields, focus) — done; 2 (cards in cards) —
done; 3 (banned decoration) — done; 4 (depth, spacing, motion) — tokens
and one motion block; 5 (type) — done; 6 (cohort board) — a table.

**Left for the owner.** Sticky table headers: every console table sits in
a horizontally scrolling `.ac-tablewrap`, and a sticky `th` sticks to that
wrapper, not the page — doing it means giving up sideways scroll on the
widest desktop tables. A dark palette: the console has none and the brief
was refinement, so `color-scheme` is `light` only. Per-field server errors:
the writes live in `admin/index.php` and answer with the flash; fields now
mark themselves `:user-invalid` on the browser's own checks only. The 21
KPI strips are kept as data (each tile links to its rows) and set smaller,
not removed.

### Contrast, every pair this pass changed or introduced (light; the console has no dark palette)

| Pair | Ratio | Need |
|---|---|---|
| Focus ring `#B34708` on white / page `#FAFAF9` / rail tint `#EBEBE9` / ink | 5.50 / 5.26 / 4.60 / 3.58 | 3:1 |
| (rejected) fill accent `#E2650F` ring on the rail tint | 2.88 | 3:1 |
| `--ac-ink` on the rail tint `--ac-active` | 16.48 | 4.5 |
| `--ac-ink-3` on `--ac-active` (hovered current area) | 7.37 | 4.5 |
| `--ac-on-ink` white on `--ac-ink` / on `--ac-ink-hover` | 19.67 / 15.06 | 4.5 |
| ink on `--ac-selection` (accent 20% over white) | 15.54 | 4.5 |
| `--ac-bad` invalid-field border on white | 6.74 | 3:1 |
| KPI figures, 20px bold: bad / warn / good on white | 6.74 / 5.93 / 7.29 | 3:1 (large) |
| Scrollbar thumb `#8E8E94` on the rail / white | 3.12 / 3.26 | — (UA control; set at 3:1 so the affordance shows) |
