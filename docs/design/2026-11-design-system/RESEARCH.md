# Design-system research — the rules this pass adopts (2026-11)

Two published skills were read as reference text and are **not** vendored into
this repo: *Impeccable* (Paul Bakaus, v4.12 — `SKILL.md` + `reference/*.md`)
and Emil Kowalski's design-engineering skills (`emil-design-eng`,
`apple-design`, `review-animations`, `improve-animations`, `remove-animations`,
`ui-cheatsheet.md`, `performance-cheatsheet.md`). Paths below are relative to
each skill's root. The portals are an **Operate** surface (impeccable's term):
the visitor came to finish a task, so ambition shows as precision and
restraint, and brand lives in the details.

Where a rule here and `CLAUDE.md` disagree, **CLAUDE.md wins when it is
stricter** — its rules were measured on these screens, and tests pin them.

## Adopted — structure and layout

| Rule | Source | MAM |
|---|---|---|
| Operate mode: familiar controls, aligned grid, consistent spacing, a real type scale; the world lends type, palette, density and one signature move, never the navigation | impeccable `reference/mode-operate.md` | agrees — v2 already uses standard rail/bar/sheet |
| Fixed rem/px role scale, ratio ~1.125–1.2 between steps; one family for UI | impeccable `reference/operate.md` | agrees; tension with the 20 sizes in use (13.5/14.5/15.5 half-steps) — collapsed |
| Body measure 65–75ch; display tracking floor −0.04em; balanced headings | impeccable `reference/craft-floor.md`, `typeset.md` | agrees; desktop prose ran ~150ch — capped |
| Tight groups, generous separation, more space above a heading than below; one documented spacing scale on a 4px base | impeccable `craft-floor.md`, `layout.md` | agrees; 14px/12px/10px/18px were mixed — scale introduced |
| Depth = offset + soft blur; never a zero-offset halo or hard block shadow | impeccable `craft-floor.md` | agrees; five ad-hoc shadows → one elevation ladder |
| Group by proximity before adding containers; repeated cards only when genuinely equivalent | impeccable `layout.md` | agrees with CLAUDE's "a list row is a hairline" (`.p-row`) |
| Every interactive component has default, hover, focus, active, disabled, loading, error | impeccable `operate.md` | agrees with the a11y contract |
| Empty states teach; errors name the problem and the recovery; controls name their action | impeccable `clarify.md`, `craft-floor.md` | agrees ("Guard the meaning, not the copy") |
| Wayfinding: where am I, where can I go, how do I get out | emil `skills/apple-design/SKILL.md` §16 | agrees (`.p-back` names its destination) |
| Specific labels over generic umbrellas ("Fees", not "Finance") | emil `skills/apple-design/SKILL.md` §16 | adopted for the guardian's money screen |

## Adopted — bans (impeccable `reference/craft-floor.md`, "Refuse")

| Ban | MAM status before this pass |
|---|---|
| A kicker/eyebrow label **above a heading** — "a ban, not a default" | 3 templates (student hero, student next class, instructor session card) |
| A bar down one side of a rounded box (one-sided border, inset shadow or pseudo-element) | `.s-next`, `.p-card.is-thread`, the desktop rail's active marker |
| Nested cards — "always wrong" | `.p-empty` (a card) painted inside cards on several screens |
| Gradient text; glass as decoration; emoji/Unicode as icons | none found |
| Same-size icon+heading+text cards as page structure | none as structure; KPI tiles are data, kept |
| Decorative repeating-gradient stripes (detector) | `.i-wave` placeholder band |

## Adopted — browser surfaces (impeccable `craft-floor.md` "Browser surfaces")

Selection, caret, scrollbars, focus rings, underline offset and tabular
numerals themed from the palette; `color-scheme` declared per theme so native
controls (date pickers, scrollbars, file inputs) follow dark mode. Agrees with
CLAUDE's focus contract (focus on paint, a ring on every real control).

## Adopted — motion (Emil)

| Rule | Source |
|---|---|
| Ask "should this animate at all?" — 100+/day actions get none; never animate keyboard-initiated actions | `skills/emil-design-eng/SKILL.md` §Animation Decision Framework |
| Enter/exit uses a strong ease-out (`cubic-bezier(0.23, 1, 0.32, 1)`); never `ease-in` for UI | same; `ui-cheatsheet.md` |
| UI motion under 300ms; sheets/drawers up to ~500ms with the drawer curve `cubic-bezier(0.32, 0.72, 0, 1)` | same, "How fast" |
| `:active { transform: scale(0.97) }` on pressables (0.95–0.98) | same, "Buttons must feel responsive"; `apple-design` §1 |
| Never animate from `scale(0)`; start ≥0.95 with opacity | same |
| `transform-origin` at the trigger (modals/sheets from their edge) | same; `apple-design` §7 |
| Name exact properties, never `transition: all`; animate transform/opacity | `performance-cheatsheet.md`; `review-animations` standard 7 |
| Hover motion gated by `@media (hover: hover) and (pointer: fine)` | `emil-design-eng` §Accessibility; `review-animations` standard 8 |
| Exit faster than enter | `emil-design-eng` review checklist; impeccable `animate.md` |
| `tabular-nums` where figures change or align | `ui-cheatsheet.md`; impeccable `craft-floor.md` |
| Reduced motion = fewer and gentler, keep opacity/colour that carries state | `emil-design-eng` §Accessibility; impeccable `animate.md` |

## Tensions with MAM's own rules, and how they resolve

- **Reduced motion.** Emil and impeccable say reduced motion keeps meaningful
  opacity fades. CLAUDE.md's contract only requires that a progress indicator
  is never stopped. Resolution: movement (transform) is removed under
  `prefers-reduced-motion`; short opacity fades on the sheet and toast stay;
  the spinner keeps turning (slowed) exactly as `test_student_portal_ui.php`
  pins.
- **The 11px `.p-label`.** impeccable's 12px floor and CLAUDE's §4 floor both
  hold for running text; CLAUDE grants `.p-label` one 11px exception. This
  pass raises the label to the 12px floor (less tracking, lighter weight) —
  stricter than both, and the six-word rule in the test still applies.
- **Fills vs text.** impeccable's "on coloured surfaces tint secondary text
  from the hue" agrees with CLAUDE's `--*-text` / `--fill-*` + `--on-fill`
  split; nothing new uses a fill token for words.
- **Loading.** impeccable prefers skeletons to spinners; CLAUDE's measured rule
  is that a loading state is deferred 300ms and never dropped. Kept as is —
  screens repaint in tens of ms locally, so a skeleton would flash; the
  deferred indicator is the measured answer.
- **Modals.** impeccable distrusts modals; the portals' only overlay is the
  More sheet, which honours the `aria-modal` promise (focus in, trap, Escape,
  return). Kept.

## Rejected, and why

- **"Inter is overused — choose a face with personality"** (impeccable
  detector `overused-font`). Rejected: this is a refinement, not a rebrand;
  Inter + Cormorant Garamond + Bebas Neue are the committed portal-v2 world,
  and impeccable's own `operate.md` lists "system fonts and familiar sans
  defaults" as an Operate permission.
- **Springs, velocity handoff, momentum projection, rubber-banding**
  (`apple-design` §3–§9). Correct for gesture-driven UI; the portals have no
  drag or swipe interaction, and adding one to justify springs would be motion
  without a job.
- **Translucent `backdrop-filter` chrome** (`apple-design` §12). Rejected for
  this audience: mid-range Android on metered data is most traffic, and
  CLAUDE's "Less data" mode already strips shadows; blur on every scroll frame
  is a cost with no task benefit.
- **Stagger entrances on lists** (`emil-design-eng` §Stagger). These lists are
  loaded many times a day; `remove-animations` itself lists that as motion to
  delete.
- **Custom scrollbars as a restyle.** impeccable `operate.md` warns against
  reinventing standard affordances; only `scrollbar-color` (a theme tint of
  the native bar) is applied, never a replacement.
