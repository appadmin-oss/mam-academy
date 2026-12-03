# Admin console — the design brief (2026-12-03)

This brief is what Claude Design draws from. It distils PROPOSAL.md (structure, confirmed by the owner) and the five research rounds in RESEARCH.md. The owner's direction: **same colours, a new look.** The work is drawn in batches, one step after another.

## Owner decisions
- **Structure:** Today · Admissions · People · Classes · Money · Reports. The foot holds Compliance (Safeguarding, Vetting, Data protection, Community, Audit trail) and Settings (Settings, System health, Identity review). The avatar menu holds My account, Phone view and Sign out.
- **Colours stay** (the values below). The look is new.
- **Everything gets drawn**, in batches:
  1. Design system, then the shell and Today.
  2. Student record (plus Family and Staff).
  3. Admissions, Applications and the decision.
  4. Invoices, payments and the second check.
  5. The Class record, Timetable and Attendance.
  6. Reports, Compliance and Settings.
  7. Manage: People & access (staff record, access matrix, invitations, offboarding), the Settings home and Integrations, catalogue records (rooms, levels, price books, rubrics, store), import. Rules in MANAGEMENT.md.

The design system is published at https://claude.ai/artifact/UawitMnxcKU5fYAmVfEtsS: tokens, 25 components and the brand book. It is private to the owner until they share it.

## Palette (unchanged values; new jobs)
| Token | Value | Job |
|---|---|---|
| page | #FAFAF9 | the one page surface |
| rail | #F3F2F0 (new second neutral, from the page) | rail, toolbars, the side panel's header |
| surface | #FFFFFF | rows on hover, panels, menus, inputs |
| ink / ink-2 / ink-3 / ink-4 / ink-5 | #0B0B0C / #2B2B30 / #4A4A50 / #5D5D63 / #9A9AA0 | text, by importance; ink-5 for disabled and placeholder text only |
| line / line-2 / line-3 | #ECECEA / #E2E2DF / #D6D6D3 | row hairlines / section rules / control borders |
| accent | #E2650F | marks only, never text: checked controls, the current step, Today's count, the open row's wash. The primary button stays **ink**, as it is today |
| accent-d | #B34708 | links, the focus ring |
| good · warn · bad | #0A6344 · #8A5A00 · #B0203C on their 9–12% washes | status, always with a word and a 6px dot |
| check (new) | indigo #4338CA on its wash | "Waiting for a second check": two-person money is never mistaken for anything else |

## Type
- **Inter** for everything a person reads to work. Sizes 12·13·14·15·17·20·26, weights 400, 500 and 600 only, `tabular-nums` on every figure.
- **Cormorant Garamond** for exactly two things: the page title (26px, 600), and the name on a record page (32px). Never in a table, card, figure, button or the navigation.
- Column labels are 12px/500 in sentence case. No tracked capitals and no eyebrows.

## Shape and space
- 4px grid. A gap of 4–12 inside a group, 16–24 between groups, 32–48 between sections.
- **No boxes inside boxes.** A page is a header, then sections separated by space and a hairline. Cards appear only for a record's side column and for floating layers.
- Radii: 6 for controls, chips and rows; 8 for cards; 12 for menus, the palette, the panel and modals.
- Shadows only on things that float (menu, palette, panel, toast): three steps.
- Icons: one outline set, 16px in tables and 20px in the rail, 1.5px stroke, coloured like the text. No coloured tiles.

## Shell
- **Rail**, 232px (56px collapsed), on the rail neutral with no border.
  - Head: the academy mark, the term, and the search box.
  - Body: the six areas with quiet counts, then a "Pinned" group (pages the user pins), then the foot (Compliance, Settings), then the avatar.
  - The active item is ink on a white pill. No accent bar.
  - Labels are 14/500 in ink-3; the active one is in ink.
- **Page header**, 56px:
  - Left: breadcrumbs on a record (13px, current page unlinked), or the area's view tabs.
  - Right: the page's primary action.
  - A hairline appears once the page has scrolled.
- **Title row:** the serif title, one line of counts in 13px ink-4, and actions on the right. No subtitle sentence.
- **Content** maxes out at 1280px. A record has a 2/3 main column and a 1/3 side column.
- **Phone:** a bottom bar (Today · Admissions · People · Classes · More). Panels and records open full screen with a named back link ("← Family: Adeyemi"). Tables become one-line lists with two or three facts.

## Today
- Above the list sits one line of figures: enrolled, owed, collected this term, registers marked today. These are quiet 20px figures with no sparklines.
- **The list** is grouped as Overdue · Today · Waiting on someone else (second checks, the DSO), with counts. It can be filtered by area, and each filter shows its count.
- **Each row:**
  - an icon for its kind
  - what it is, in up to 8 words ("Bank transfer to check")
  - who it concerns
  - how long it has waited or when it is due (tabular)
  - one button with a verb ("Check", "Decide", "Mark register")
  - and "⋯".
- Clicking a row opens the **side panel** (480px, on the right, without dimming the page). J/K move to the next row and the panel swaps its content with no animation. "Open full page" sits in the panel's header.
- After an action, the row leaves the list, a toast says what happened (with Undo where the action allows it), and the panel moves on to the next item.
- When the list is empty: "Nothing needs you." Then the time it was last cleared, and a link to today's classes.

## Records (Student, Family, Class, Staff, Application, Invoice)
- **Header:** breadcrumbs, the name in the serif, a status chip, the primary action, and "⋯". Below that, one strip of key facts (for a student: age · programme · class · balance · guardian).
- **Main column:** sections with sentence-case headings (Classes, Attendance, Progress, Money, Letters), then History, with system events collapsed.
- **Side column:** summary lists (key / value / Change) for contacts, guardians and consent, flags.
- Every row in every list links to its record. Records link to each other (student ↔ family ↔ class ↔ invoice).

## Lists and tables
- Rows are 44px, or 36px in compact, set per user.
- Hairlines between rows only. The header stays pinned while scrolling. Figures are right-aligned.
- The last column holds one verb plus "⋯". Refused actions are listed in "⋯" as disabled, with the reason.
- Ticking a row brings up a **bulk bar** at the foot ("3 selected · Release · Schedule · Clear"), with no layout shift.
- A filter row of quiet chips sits above the table, with the search inside it. Filters live in the URL.
- **Empty states** are one sentence and one button. Each names its kind: first use, nothing left, no results, no access, or error.

## Words
- Subtitles are 12 words at most, labels 1–3 words, and buttons a verb plus a noun.
- **No notes on the page.** The rules move to a "How this works" drawer, opened with `?` or the ⓘ beside a section heading, word for word.
- Errors appear beside the field and say what to do.

## Motion (Emil, Impeccable, Rauno)
- **None** for the ⌘K palette, tabs, view switches, page loads, list paint, counts, hover on rows, or moving between rows while the panel is open.
- **The panel:** translateX in 250ms on cubic-bezier(0.32,0.72,0,1), out in 200ms.
- **Toasts:** a CSS transition from the bottom edge, 4s, paused on hover.
- **Menus:** instant.
- **Buttons:** scale 0.97 on press.
- **Reduced motion:** opacity only.

## Keyboard
- ⌘K finds records (names, refs, invoice numbers) and actions, and shows each action's shortcut.
- `?` lists the shortcuts.
- G then a letter goes to an area.
- J/K move, Enter opens, E runs the primary action, X ticks a row, Esc closes.
