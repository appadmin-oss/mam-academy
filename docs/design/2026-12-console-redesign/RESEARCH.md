# Admin console redesign — research (2026-12-03)

Two rounds. The first looked outward at how good back-office tools solve the
owner's five complaints. The second looked inward, checking that the proposal
covers every existing screen and work queue.

## Round 1: how good tools do it

Every point below was checked against a source page that was opened, or a
search result quoting the source. No usable primary material was found for
Veracross, Jackrabbit or the NHS back office.

**Navigation**
- Stripe's sidebar opens with a handful of daily items (Home, Balances, Transactions, Customers, Product catalog), then pinned shortcuts, with rarely used products under **More**. https://docs.stripe.com/dashboard/basics
- GitLab's sidebar has two levels at most ("There is not a third level of depth"), and top-level names are 1–2 words with an icon. https://design.gitlab.com/patterns/navigation-sidebar
- NN/g: more than two levels of disclosure "typically have low usability". https://www.nngroup.com/articles/progressive-disclosure/
- Arbor, a UK school MIS, opens on favourites and prompts in "your to do list", and its menu has only four items (My Items, Students, School, System). https://support.arbor-education.com/hc/en-us/articles/14938471215261
- Teachworks (a tutoring and music-school tool) opens on a dashboard of widgets each person can choose. https://intercom.help/teachworks-e2d272c6e669/en/articles/14124151
- Shopify's home page shows status, metrics, clear actions and items needing attention, with one banner at a time. https://shopify.dev/docs/api/app-home/latest/patterns/templates/homepage
- Records are hubs: a Stripe customer page holds that customer's subscriptions, payments, invoices and quotes. Stripe's search finds records, takes field filters, keeps the query in the URL, and `?` lists the shortcuts. https://docs.stripe.com/dashboard/search

**Daily work**
- Linear's Inbox gathers work from everywhere and is cleared from the keyboard (`J`/`K` to move, `H` to snooze), with each item opening in place. Triage is a separate team queue. https://linear.app/docs/inbox · https://linear.app/docs/triage
- Intercom shows views with counts down the left and a details panel toggled with `]`. https://www.intercom.com/help/en/articles/7911926
- In Shopify's index tables, ticking rows swaps the toolbar for a bulk bar showing the count. A destructive action gets a confirm modal, and the result is a toast. https://shopify.dev/docs/api/app-home/latest/patterns/compositions/index-table
- Shopify's record pages put what the record is in the main column and status and summaries in a side column, with one primary action per section. https://shopify.dev/docs/api/app-home/latest/patterns/templates/details

**Visual**
- Linear cut colour from its chrome for a neutral, timeless look, to "reduce visual noise" and "increase the hierarchy and density" of navigation. https://linear.app/now/how-we-redesigned-the-linear-ui
- Carbon uses fixed table row heights (24, 32, 40, 48px), with the toolbar matching the row. https://carbondesignsystem.com/components/data-table/style
- Carbon dashboards put the most important figure top-left and separate groups with white space rather than boxes. https://carbondesignsystem.com/data-visualization/dashboards/
- Atlassian gives each message type one colour and one icon, and uses a banner only for critical system-wide problems. https://atlassian.design/foundations/content/designing-messages/

**Words**
- GOV.UK adds hint text only when research shows people need it: no hint that repeats the label, no "please note", and short errors. https://www.gov.uk/service-manual/design/writing-for-user-interfaces
- GOV.UK caps sentences at 25 words. https://insidegovuk.blog.gov.uk/2014/08/04/sentence-length-why-25-words-is-our-limit/
- Polaris buttons are a verb and a noun ("Create order"). https://polaris.shopify.com/patterns/common-actions/best-practices
- Tooltips are for nice-to-know only: never essential information, and they don't work on touch. https://shopify.dev/docs/api/app-home/polaris-web-components/overlays/tooltip
- GOV.UK says not to hide, behind a disclosure, information most users need. https://design-system.service.gov.uk/components/details/

## Round 2: does the proposal cover the console?

- All **38** screens in `mam_console_nav()` are mapped to a new home in PROPOSAL.md. None is dropped.
- All **16** queues counted by `mam_console_badges()` land in Today. Seven more have no badge today and also land there: second checks (`mam_fee_second_check_state()`), invoice drafts (`fee-review.php`), held and unreleased decisions plus offers about to lapse (the admissions model), plan requests, overpayments and outbox failures.
- Record hubs:
  - A unified student record already exists (`mam_academic_record()`, read-only, dual-read across both enrolment models), so the Student page needs no new data.
  - The Family page reads `parent_links` and identity guardianships, plus `mam_fee_whose_fees()`.
  - The Class page reads the roster provider together with `cohort_staff`.
  - The Staff page reads vetting, `teaching.php` and earnings.
- Tests that encode the old structure, and would be replaced: `test_console.php` asserts nine areas, at most six sections per area, and that a section label matches its page title.

## Measurements behind the proposal

These come from a Playwright pass over every screen at 1440px, with the owner signed in, against the seeded review academy (`scratchpad/rcbrowse/audit.js`).

| Screen | Height (px) | Words | Explanatory words |
|---|---|---|---|
| settings | 6063 | 1555 | 608 |
| system | 4680 | 1312 | 574 |
| governance | 4138 | 717 | 136 |
| roster | 3283 | 623 | 353 |
| dataprotection | 2804 | 731 | 282 |
| letters | 2221 | 555 | 356 |
| timetable | 2148 | 538 | 187 |
| vetting | 1756 | 617 | 347 |
| invoices | 1615 | 500 | 276 |
| … all 38 | — | 14,391 | 6,351 (58% of non-table words) |

## Round 3: step-by-step navigation and wayfinding (2026-12-03)

These are the sources that were opened and read. Points marked † were not checked against an open page, because the page redirects or returns 404.

- **Breadcrumbs show where a page sits, not the history of pages visited.** They are skipped on structures only one or two levels deep, and the current page is the last item and is not a link. https://www.nngroup.com/articles/breadcrumbs/
- **Use a back link or breadcrumbs, never both.** The back link names its destination and returns the user to the page "in the state they last saw it". https://design-system.service.gov.uk/components/back-link/
- **A drawer is for a quick look, a quick edit or reference, and opens only when the user asks.** Content that doesn't fit, or belongs to a bigger flow, gets a full page. Modals and toasts are for confirming. https://design.gitlab.com/components/drawer
- **Inline drawers sit beside the page and leave it usable.** Avoid several overlay drawers at once. https://fluent2.microsoft.design/components/web/react/core/drawer/usage
- **Only one right panel open at a time.** https://carbondesignsystem.com/components/UI-shell-right-panel/usage/
- **Modals only for critical warnings.** https://www.nngroup.com/articles/modal-nonmodal-dialog/
- **Peek a record in a queue.** Space opens a preview, and J/K move through the list while it stays open. https://linear.app/docs/peek
- **Question pages, check answers, task lists.** One question per page, a "Continue" button, and a back link that never breaks the browser's Back button. The check-answers page has a "Change" link per row that returns to it. A task list is only for long work done over several sessions, with minimal statuses. https://design-system.service.gov.uk/patterns/question-pages/ · /check-answers/ · /complete-multiple-tasks/
- **Navigating on a phone.** A bottom bar holds five destinations or fewer, and each tab keeps its own state. A hamburger menu is the least discoverable choice. https://www.nngroup.com/articles/mobile-navigation-patterns/ · https://developer.apple.com/design/human-interface-guidelines/tab-bars
- **Two kinds of tabs.** Navigation tabs load separate pages; in-page tabs switch related content. Never mix the two in one strip. https://www.nngroup.com/articles/tabs-used-right/
- **Two-person approval.** No design system has a pattern for it, so the console's own rule stands: the checker retypes the figures and never sees the recorder's.

**Rules adopted for the console**
1. Every state has a URL: each view, record, panel (`?panel=student:42`), step and filter, and all of them work without JS.
2. A record has one trail (Area › Family › Child), with the current page unlinked. Area views have no breadcrumbs. On a phone, only the parent shows: "← Family: Adeyemi".
3. Back controls name where they go. A bare "Back" appears only inside a step-by-step form.
4. Going back restores the list exactly. Filters, sort, page and ticked rows live in the query string. A record carries a checked `return=`, and the row is brought back into view by its anchor.
5. The side panel is for reading and one-step moves. A full page is for editing, or for anything with more than about five fields or with consequences.
6. Panels never stack. A link inside a panel replaces it (with a link back), or opens the full page. "Open full page" sits in the panel's header.
7. Queues: J/K move between records with the panel open. "Next" and "N of M" are worked out on the server from the same filter.
8. After an action you land on the next item in the queue, with a toast saying what was done. When the queue is empty it says "Nothing needs you." Errors stay beside the control that failed.
9. Modals are only for confirming something destructive or irreversible.
10. Short tasks of up to about four steps use a stepper: server-checked steps, a check-answers page, and a confirmation showing the reference and what happens next.
11. Long or multi-session work uses a task list: verb names, two or three statuses, resumable from its URL.
12. Two-person checks are two screens and two people. The recorder lands on "Waiting for a second check", never "Done".
13. A task launched from anywhere returns you to where you started. The `return=` origin gets a toast and a link to the new record.
14. An area's views are navigation tabs (one URL each, six at most). In-page tabs are used only inside a record.
15. Phone: a bottom bar with Today, Admissions, People, Classes and More. Panels open full screen with a named back link. Tables become one-line lists. Consequential edits stay on the desktop (`admin/phone.php` keeps its refusals).

## Round 4: motion and interaction detail (Emil, Impeccable, Rauno), 2026-12-03

Primary sources read: the cloned Impeccable repo and Emil's skills repo, plus emilkowal.ski, rauno.me, interfaces.rauno.me and vercel.com/design/guidelines. This round goes beyond the portal rules already set out in `../2026-11-design-system/RESEARCH.md`.

**Motion, component by component**
- **Side panel opened from a row** (an occasional action): `translateX` on the drawer curve, about 250ms in and 200ms out, leaving the way it came. **Moving to another row while the panel is open swaps the content with no animation**. Emil's `remove-animations` deletes sidebar slides and crossfades. https://emilkowal.ski/ui/building-a-drawer-component
- **Toast**: the Sonner model. CSS transitions (keyframes cannot be interrupted), enter and exit from the same edge, 4s, paused on hover and while the tab is hidden, announced in a polite `aria-live` region. Prefer Undo to a confirmation dialog. https://emilkowal.ski/ui/building-a-toast-component
- **⌘K palette**: "100+ times/day — No animation. Ever." The highlight does not animate either. https://emilkowal.ski/ui/you-dont-need-animations
- **Bulk bar**: zero layout shift (fixed, sticky, or with space reserved). When a pointer action reveals it, 150–200ms of opacity plus a small translate; when the keyboard does, it appears instantly.
- **A row leaving the inbox**: it stops taking up space at once and its height is never animated. The toast tells the story. https://interfaces.rauno.me
- **"⋯" menu**: no animation for menus used many times a day. If one is animated: opacity plus `scale(0.95)`, 200ms or less, `transform-origin` at the trigger.
- **Tabs, views and page loads**: none. Impeccable bans "orchestrated page-load sequences" (`operate.md`).
- **Loading**: a loader appears only after about 200ms and stays at least 300ms, and a skeleton reuses the row component. Optimistic updates roll back with feedback. A busy button keeps its label and says "Saving…".
- **Numbers**: never count up. `tabular-nums` everywhere.

**Impeccable rules added for the console** (https://github.com/pbakaus/impeccable/tree/main/skill/reference)
- **Type**
  - One family for data and labels; a display face never goes in labels or data (`product-ban-display-fonts-ui`). The serif stays for page titles only.
  - A fixed scale with a ratio of 1.125–1.2, never clamp.
  - Monospace only for references and figures, never as a costume.
- **Colour**
  - The accent marks only the primary action, the current selection and focus (`product-color-accent-only`).
  - A second neutral for the rail, toolbars and panels (`product-color-second-neutral`).
  - Named states, always paired with a word or an icon; 3:1 contrast for controls and focus.
- **Components**
  - Seven states for every control (default, hover, focus, active, disabled, loading, error).
  - Menus use the popover API, `<dialog>` or fixed positioning so they never clip.
  - A modal is never the first thought.
- **Empty states** come in five kinds: first use, cleared, no results, no permission, error. Each gives a way forward.
- **Bans**
  - A big hero figure with a small label (`skill-ban-hero-metric`). This matters for the dashboard's KPI row.
  - Grids of identical cards.
  - Decorative sparklines and rings.
  - Numbered section markers.
  - Hard offset shadows, glyph icons, glows.
- **Critique**
  - Nielsen's ten heuristics, each scored 0–4.
  - Cognitive load: groups of 4 or fewer, and 4 or fewer visible options at a decision.
  - Personas "Alex" (power user, keyboard and bulk) and "Sam" (keyboard only, 200% zoom).

**Rauno and Vercel details**
- Lists have no dead space between rows. A hit target is at least 24px, or 44px on a phone.
- Arrow keys move through lists.
- `:focus-visible` rings are never hidden behind sticky bars.
- Disabled buttons get no tooltips.
- Font weight never changes on hover or selection.
- Toggles apply immediately.
- Feedback appears beside the control that triggered it.
- State lives in the URL, and Back restores scroll.
- Navigation uses `<a>`, so ⌘-click opens a new tab.

**Testable motion and interaction rules adopted**
1. ⌘K, tabs, view switches and page loads have zero transitions.
2. Moving to another row while the panel is open swaps its content with no transition.
3. The panel animates only `transform`/`opacity`, 300ms or less in, faster out, on `--ac-ease-drawer`.
4. A removed row leaves the layout immediately; `height`/`margin` are never transitioned.
5. Toasts: CSS transitions, the same edge in and out, paused on hover and while hidden, Undo for reversible actions, `aria-live="polite"`. Errors use `role="alert"` and stay until dismissed.
6. Menus are instant (or animated for 200ms or less from the trigger, never from `scale(0)`).
7. The bulk bar causes no layout shift.
8. A loader appears after about 200ms and stays at least 300ms; a skeleton reuses the row component.
9. No count-up animation; `tabular-nums` on every figure.
10. `transition: all` appears nowhere; reduced motion turns every translate and scale into opacity only.
11. Accent colour only on the primary action, the current selection and focus; status colour always comes with a word.
12. Every control has its seven states; each empty state names its kind and gives the next action.

## Round 5: platforms and consoles (2026-12-03)

Most sources describe principles rather than pixel values; any number given below comes from its source.

- **Linear** (redesign 2024, refresh March 2026). Themes come from three inputs (base, accent, contrast) in LCH. The chrome hue is held back, and the sidebar was made "a few notches dimmer" so the content leads. Fewer, smaller icons. "Structure should be felt not seen." "Don't compete for attention you haven't earned." Warmer greys. https://linear.app/now/behind-the-latest-design-refresh
- **Stripe.** Spacing of 2, 4, 8, 16, 24, 32, 48. Borders are called keylines. Pinned and recently visited pages appear as Shortcuts in the sidebar, and `?` shows the shortcuts. https://docs.stripe.com/stripe-apps/style
- **Vercel Geist.** Every step of a colour scale has one job: backgrounds 1–3, borders 4–6, fills 7–8, text 9–10. Radii are 6 for surfaces, 12 for menus and modals. Type is split into Label and Copy, with 14 as the workhorse, 13 for secondary text with tabular figures, and 12 for busy views. https://vercel.com/geist/colors
- **GitHub Primer.** Pages max out at 1280px. A list–detail view becomes two pages on a narrow screen. Status colours come in a muted pair and an emphasis pair. Tables have three densities, numbers right-aligned, and at most one row action outside the menu. https://primer.style/product/components/data-table
- **Shopify admin, new look (rolled out from 15 September 2026).** Search and notifications move into the side navigation. "Reduced containers… letting the structure of the page do more of the work." Inter. Higher density. https://www.shopify.com/blog/admin-new-look
- **Attio record page, 2026.** Title and primary actions sit together top left. Attributes are shown first in a detail column. Automation events are collapsed in the timeline. https://attio.com/changelog/2026/record-page-redesign
- **Intercom inbox.** Three panes plus a details panel. Every action is in ⌘K, and extra context stays hidden until expanded. https://www.intercom.com/blog/announcing-intercoms-next-gen-inbox
- **Superhuman.** Inbox zero as the goal state. The palette shows each command's shortcut, so people learn it.
- **Raycast.** The search field is larger than the results. A bottom action bar shows context and toasts on the left, and actions with their shortcuts on the right. One outline icon style. https://www.raycast.com/blog/a-fresh-look-and-feel
- **Gusto.** "No product dead ends." Actions appear in context. "Ask customers only to approve results."
- **Arbor MIS.** Home shows notices, then a personal to-do list (incomplete registers, incidents, cover), then student alerts and quick actions.
- **My Music Staff.** Home is today's lessons, with attendance marked in place. Admins see overdue attendance for all teachers.
- **GOV.UK.** Summary list rows are key / value / Change, with the row borders kept. A summary card has at most two or three header actions. https://design-system.service.gov.uk/components/summary-list/
- **2025–26 trends.** Calm interfaces: control *when* information appears rather than removing it. Navigation recedes while content leads, with fewer containers. Search and notifications move into the rail. Pins and recents. Inbox-style homes.

**What makes a console feel ordered:**
1. One page surface, structured by alignment, hairlines and space.
2. Navigation that is quieter than the content.
3. Colour used only as a signal.
4. Short scales in which every step has a job.
5. The same place for the same thing, every time.
6. A home page that answers "what needs me".
7. The keyboard as a first-class path.
8. Low-value detail collapsed but always reachable.
