# Admin console redesign — proposal (2026-12-03)

Status: **for the owner to confirm.** No code changes until confirmed.
Once confirmed, Claude Design draws it (design system first, then the
screens below), and the console is rebuilt screen by screen against those
drawings.

## What's wrong (measured, 38 screens at 1440px, seeded academy)

| Measure | Now |
|---|---|
| Rail areas × sections | 9 areas, 38 screens, strips up to 6 wide |
| Explanatory words (notes, hints, footers) | **6,351 — 58% of every non-table word** |
| Screens that are more than half explanation | 25 of 38 |
| Screens taller than 1,500px | 14 (Settings 6,063px, System 4,680px, Governance 4,138px) |
| Places the day's work waits | 16 queues on 16 screens, shown only as rail badges; second checks, invoice drafts and held decisions have no badge at all |
| Buttons per roster row | 3, stacked (Finalise · Move… · Withdraw…) |
| Record pages | Student (partial), application, invoice. No family, class or staff record |

The owner named five problems: rough and disorderly, navigation,
look and feel, daily workflows, and too much text. The numbers bear out
all five.

## What good tools do (sources in RESEARCH.md beside this file)

- **The home page is a to-do list.** Arbor, a school MIS, opens on "your to do list". Linear has an Inbox. Shopify's home shows "items needing attention".
- **Few top-level items, two levels at most.** Stripe shows 5 daily items and puts the rest under More. GitLab: "There is not a third level". NN/g: more than two levels "typically have low usability".
- **Records are the hubs.** In Stripe, a customer page shows everything about that customer, and the office thinks in terms of "this family" rather than "the Fees module".
- **Detail opens in a side panel while you work through a queue** (Intercom, Linear). A full page is for editing.
- **One primary action per row or section.** Polaris uses verb + noun. Everything else goes in a menu.
- **Neutral chrome with one accent colour.** Colour means status only. Dividers separate rows instead of boxes, and table rows share one height (Linear, Carbon).
- **Fewer words.** GOV.UK adds hint text only when research shows people need it, and caps sentences at 25 words. Hide what only a few need, never what most need.

## The proposal

### 1. Structure: six areas plus a foot

```
Today          the inbox — every item of work, from every area
Admissions     Applications · Auditions · Letters · Teaching applications · Bursaries
People         Students · Families · Staff · Messages · Support
Classes        Classes · Timetable · Attendance · Calendar · Recitals · Curriculum
Money          Invoices · Payments · Staff pay · Price books · Charges · Store
Reports        every report, including the funnel and BI
──────────
Compliance     Safeguarding · Vetting · Data protection · Community · Audit trail
Settings       Settings · System health · Identity review
(avatar menu)  My account · Phone view · Sign out
```

There are now 6 working areas instead of 9. Rarely used tools sit in the foot, and no strip is wider than 6.

Where the 38 screens go:

| Today's screen | New home |
|---|---|
| Dashboard | **Today** (the figures become one line above the inbox) |
| Applications, Auditions, Letters, Faculty applications, Bursaries | Admissions views |
| Intake funnel | Reports |
| Students, Guardians & consent, Files & ID cards | People → Students / Families, and each person's record |
| Communications, Support | People → Messages / Support |
| Identity review | Settings (a cleanup queue; its open items also show in Today) |
| People & access, Staff & vetting | People → Staff (each staff record has access, vetting, classes and pay) |
| Instructor earnings, Instructor deductions | Money → Staff pay |
| Cohorts, Enrol & staffing | Classes → **one class record** (roster, staff, sessions, waiting list) |
| Timetable & rooms, Attendance, Academic calendar, Recitals & events | Classes views |
| Lessons, Assessment & boards | Classes → Curriculum |
| Invoices & payments, Ledger & FX, Price books, Charges, Store | Money views (Ledger becomes Payments) |
| Reports | Reports |
| Audit trail, Safeguarding, Community, Data protection | Compliance |
| System health, Settings | Settings |
| My account | avatar menu |

Access does not change: every view keeps the capability it has today. An
area with no view the reader may open is not shown.

### 2. Today: one inbox for every item of work

Today is one list that gathers what is now spread over 16 screens, plus the
items that never had a badge:

decisions to make · decisions to release · offers about to lapse · auditions
to book · teaching applications · bursaries to assess · **money waiting for a
second check** · invoice drafts to review · payment-plan requests · online
overpayments · registers not marked · recital pieces proposed · posts held or
reported · support tickets · waiver requests and disputes · deductions to
confirm · safeguarding concerns · instructors missing checks · children with
no guardian · identity items · data-protection requests · store orders · mail
stuck in the outbox.

- Each row shows what it is, who it concerns, how long it has waited (or when it is due), and **one** button.
- The list can be filtered by area, and every filter shows a count.
- Overdue items come first.
- Clicking a row opens it in a **side panel**, so you act without losing your place. `J`/`K` move between rows, and `Enter` opens one.
- When the list is empty, it says "Nothing needs you." Nothing else.
- Every count comes from the same reads that already exist (`mam_console_badges()`, the offline-payment and fee-review libraries, the admissions model), so Today invents no new rules.

### 3. Records as hubs

There will be four record pages, each reachable from any list, from search, and from Today:

- **Student**: enrolments and classes, attendance, the mastery band, invoices and balance, guardians and consent, ID card and photo, letters, and history. Built on `mam_academic_record()`, which already brings these together.
- **Family**: the children, each guardian's access scope, every invoice for the family, messages.
- **Class**: the roster with seats and the waiting list, the lead/assistant/cover, sessions and registers, the recital entries.
- **Staff**: classes taught, vetting, access and admin tier, pay and deductions.

Each record has two columns. The main column holds what the record *is*; the side column holds status, balance and flags. Each record also has **one primary action** (Enrol, Record payment, Mark register), with the other actions in a "More" menu.

### 4. Look and feel

- **Same palette, quieter.** The warm neutral and orange accent stay, and both pass contrast. Colour is used only to show status.
- **No boxes inside boxes.** A page is a header and one or two plain sections separated by space and hairlines. Cards are kept for figures and for side panels.
- **One page header**: the title, one line of counts, and the primary action on the right. No eyebrows, and no subtitle longer than a line.
- **Tables**: one row height (44px, or 36px in compact), header rows that stay visible while scrolling, numbers right-aligned, and one action per row plus a "⋯" menu. The roster's three stacked buttons become "Move" with "⋯" beside it.
- **Search finds records as well as screens.** ⌘K finds a child, a guardian, an application reference or an invoice number, and offers actions such as "Record a payment for Adebayo".

### 5. Text budget (a rule, enforced by a test)

- Page subtitle: 12 words at most. Labels: 1–3 words. Buttons: a verb and a noun.
- **No explanatory notes on the page.** The rules now printed under every panel move to a **"How this works"** drawer, opened with `?` or by the ⓘ beside a section title. Each rule is kept word for word; it just stops sitting between the office and the work.
- Empty states are one sentence and one button.
- Errors appear beside the field and say what to do: "Enter the bank reference."
- Target: explanatory words on screen go **from 6,351 to under 800**.

### 6. What does not change

- Every write still posts to `admin/index.php`. The handlers, `$actionCaps`, audit and two-person checks stay exactly as they are.
- The read providers stay. The new screens are new renderers over the same data.
- Every refusal the console enforces today still holds: second checks, refused moves listed with their reasons, held letters, and so on.
- `admin/phone.php` stays a separate, deliberately limited surface.
- Tests that encode the old structure (nine areas, the section-strip rules) are replaced with tests for the new rules. Tests that guard behaviour are kept.

## Managing things, people and settings (added 2026-12-03)

The owner asked that things and people can be managed properly, and that settings follow best practice. MANAGEMENT.md has the audit and the rules. In short:
- **The gaps.** 42 actions have no button. Settings are spread over nine screens, with the live-class keys duplicated. There is no per-person access and no view of who can do what. Payment, mail and AI keys are invisible. Rooms, levels, rubrics and the store catalogue cannot be managed. Settings changes keep no history.
- **The fix.** Every managed thing gets a list and a record (New, Edit, History, Archive). The Settings home becomes searchable, with a save bar per section, defaults shown, and history from → to. An Integrations page gets status cards with write-only keys. An Access screen lets the office grant abilities per person, using role templates and a second admin's approval. A staff record page, offboarding in three steps, price books with effective dates, and CSV import with a preview complete it.

## How it gets built

1. **Claude Design, design system.** Tokens, the page header, table, record layout, side panel, inbox row, empty state, and the "How this works" drawer.
2. **Claude Design, screens.** The shell, Today, the Student record, Admissions → Applications, Money → Invoices, and the Class record, each at desktop and phone width. The owner reviews them.
3. **Rebuild in code**, one area at a time behind the existing URLs, with old `?v=` addresses redirecting to their new home. Each area is tested, checked in a browser and committed before the next one starts.

## Decisions for the owner

1. The six-area structure above, or changes to it.
2. Whether Compliance (Safeguarding, Vetting) sits in the foot, or is a seventh working area. Its live items reach Today either way.
3. Visual direction: keep the warm-neutral and orange palette but quieter (recommended), or a new look.
4. Which screens Claude Design draws first.
