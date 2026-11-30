# Portals critique — before the 2026-11 design-system pass

⚠️ DEGRADED: single-context (no sub-agent run; the design review and the
mechanical evidence were gathered in one context, in that order).

Scope: the three v2 portals (student 21 screens, instructor 20, guardian 14),
each captured at 390×844 and 1440×900 in light and dark against a seeded
family — two children, two classes, invoices with a bursary, an approved plan,
an office receipt and a pending transfer — 220 captures in
`/home/user/ux/design/before/`. Mechanical evidence from impeccable's
`detect` on the portal sources and a DOM probe run on every rendered screen
(both scratch tooling, not in the repo).

## Design health (Nielsen, 0–4), across the three portals

| # | Heuristic | Score | Key issue |
|---|---|---|---|
| 1 | Visibility of system status | 4 | Honest write states, labelled stale reads, deferred loading — the strongest part of the system |
| 2 | Match system / real world | 3 | "Finance" for what a family calls fees; "Statement of account" jargon |
| 3 | User control and freedom | 3 | Back controls name their destination; the guardian must leave Fees to change child |
| 4 | Consistency and standards | 2 | 20 text sizes; three card headers (eyebrow, label, title); rows and cards break on desktop |
| 5 | Error prevention | 3 | Transfer form shown twice when online pay is off (button and form both) |
| 6 | Recognition rather than recall | 2 | Fees are per child: a two-child family has to remember the other balance |
| 7 | Flexibility and efficiency | 3 | Rail + bar + sheet are standard; switcher exists only on the desktop rail |
| 8 | Aesthetic and minimalist design | 2 | Eyebrow labels, side-bars, nested cards, 150ch prose on desktop |
| 9 | Error recovery | 3 | Failures are sentences; a failed screen load has no "try again" |
| 10 | Help and documentation | 3 | Boundaries stated as sentences; dunning explained |
| | **Total** | **28/40** | **Good** — a solid foundation with consistency debt |

## Design specificity verdict

Authored, not interchangeable: the refusals ("Nothing is withheld from a child
over money"), the bands-not-percentages, the honest write states and the
serif page titles are specific to this academy. What reads as generic is the
*finish*: uppercase micro-labels over everything, a left accent bar to say
"this one matters", and desktop columns that simply stretch.

**Deterministic scan** (detector + DOM probe, all 220 captures):

| Finding | Count | Where |
|---|---|---|
| Eyebrow label above a heading (ban) | 16 renders, 3 templates | student hero "Nothing outstanding" / "Next"; student next-class "Later today"; instructor session card |
| Side bar on a rounded box (ban) | 50 renders, 3 rules | `.s-next` border-left; desktop rail active `::before`; `.p-card.is-thread` |
| Nested card | 32 renders | `.p-empty` (itself a card) inside a `.p-card` |
| Decorative stripes (detector) | 1 rule | `.i-wave` placeholder band |
| Text under 12px | 456 nodes | every `.p-label` (11px exception) |
| Contrast < 4.5:1 | 14 renders | the desktop child switcher's unselected name: `--text-3` on `--sunken`, 4.44:1 |
| Distinct text sizes | 20 | 11 12 12.5 13 13.33 13.5 14 14.5 15 15.5 17 20 21 22 23 26 30 34 40 42 |
| Horizontal overflow at 390 | 0 | — |
| `overused-font` (Inter) | 3 | rejected — see RESEARCH.md |

## Priority issues

1. **[P1] A family's fees are split by child.** Finance shows one child at a
   time; Home sums the balance, then the Pay button lands on one child and the
   other balance is a screen away. Two children, two invoices, two plans, two
   sets of receipts — and the bursary and the pending transfer live on
   different screens. *Fix:* one Fees screen for the family — the total, each
   child's invoices in turn, every receipt and acknowledgement, aid — with the
   existing pay / plan / transfer / query controls per invoice.
   *Command:* `/impeccable layout`, `/impeccable clarify`.
2. **[P1] The transfer form renders twice when online payment is off.** The
   offline block shows "I paid by bank transfer" and, under it, the full form
   that button would open — two routes to one action, one of them dead.
   *Fix:* the opener only when the form is not already open.
   *Command:* `/impeccable harden`.
3. **[P1] Desktop structure breaks.** A card that is also a row (`button.p-card.p-row`)
   stacks icon / text / chevron vertically at ≥900px because the desktop card
   rule sets `flex-direction: column`; cards run 1,115px wide with prose at
   ~150 characters a line while the dark session card stops at 620px, so no
   two right edges agree; the bell's count badge sits on the bell.
   *Fix:* one content column, prose capped at 72ch, the row direction
   restored, the badge kept a dot on icon buttons.
   *Command:* `/impeccable layout`, `/impeccable adapt`.
4. **[P2] No type or spacing system, only values.** 20 sizes including
   half-steps (13.5 / 14.5 / 15.5 / 12.5) no reader can tell apart, and
   spacing at 6/10/14/18 beside 8/12/16/20. *Fix:* a role scale (12 · 13 · 14
   · 15 · 17 · 20 · 26) and a 4px spacing scale as tokens; tight groups,
   generous separation. *Command:* `/impeccable typeset`, `/impeccable layout`.
5. **[P2] Banned decoration carries meaning it should not need to.** Eyebrows
   above the session and next-step titles, a left accent bar on the next
   class, the rail's active marker as a side bar. The title, the time and the
   active background already say it. *Command:* `/impeccable quieter`.

## Persona red flags

- **Ngozi (guardian, two children, Android, reads on the bus):** opens Home,
  sees ₦/$271,000 owed, taps Pay → lands on Ada only; must find Chinedu via the
  desktop-only switcher or the Children screen. Two "Media and newsletter
  consent" rows with no child named.
- **Diaspora guardian on a laptop:** the 150-character prose lines and the
  full-width payment form (1,078px inputs for a reference number) read as an
  unfinished admin page, not the academy.
- **Ada (12, student, phone):** "Later today" eyebrow + serif title + accent
  bar + green "Check-in opens" line: four signals competing on one card.
- **Kemi (instructor, desktop):** session card and the action list don't share
  an edge; dark-mode date and file inputs render light-theme chrome
  (no `color-scheme`).

## Minor observations

- Dark mode: native date picker icon and file button are light-theme chrome.
- Default UA selection highlight and caret; no theming of browser surfaces.
- Press feedback is absent on every control (no `:active` state); hover is
  unstyled on rows.
- The sheet and toast appear with no transition; the switch knob uses the
  default `ease` at 150ms.
- A failed screen load paints the empty-state card with no retry.

## What's working

- The honesty machinery: no optimistic ticks, errors as alerts, deferred
  loading, stale reads labelled.
- The fill/text token split and `--on-ink`, measured in both themes.
- The row as a hairline, not a card; one primary per view.

## After the pass (re-measured on the same 220 captures)

Captures in `/home/user/ux/design/after/`, same seed, same probe.

| Finding | Before | After |
|---|---|---|
| Eyebrow label above a heading | 16 renders | 0 |
| Side bar on a rounded box | 50 renders | 0 |
| Card nested in a card | 32 renders | 0 (14 redundant wrappers removed; 3 cards that hold an empty state plus an action keep it, drawn flat) |
| Decorative stripes | 1 rule | 0 |
| Text under 12px | 456 nodes | 0 |
| Contrast < 4.5:1 | 14 renders | 0 |
| Distinct text sizes | 20 | 12 (7 text roles + 5 Bebas figure sizes) |
| Horizontal overflow at 320 / 390 | 1 screen at 320 (Fees, 27px, found in this pass) / 0 | 0 / 0 |
| Controls with no visible keyboard focus | `<summary>` everywhere; the instructor student search | 0 (Chrome's native date-picker stop keeps its own ring) |

Priority issues: 1 (family Fees) — done; 2 (duplicate transfer form) —
fixed; 3 (desktop structure) — one 1,040px column, prose at 72ch, row-cards
restored, the bell keeps a dot; 4 (scales) — `--fs-*`, `--sp-*`, `--elev-*`
tokens; 5 (banned decoration) — removed. Heuristic 6 (recognition) and 4
(consistency) are the ones that moved; a re-score is left to the owner's
review of the captures rather than claimed here.
