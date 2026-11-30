# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

MAM Academy (academy.mamcentre.org) is a Nigerian music academy — Music, Arts,
Mystery — teaching instruments, voice and theory onsite in Lagos and online.
Four people use the signed-in product, each through their own portal:

- **Students** — children, teens and adults. A child checks in to class,
  logs practice, hands in a recording and sees where they stand. Under-13s
  have managed accounts their guardian resets.
- **Guardians** — parents and relatives paying for and following one or more
  children. A multi-child household is the default case, not an edge case.
  Many are diaspora guardians reading in another time zone and currency, and
  guardians skew older than the students.
- **Instructors** — take the register, mark performances (audio-only), write
  the two-hour progress note, manage classes, sessions and hand-ins.
- **The office** (admin console, a separate surface) — confirms money,
  ratifies reports, links families. Out of scope for this file's portals but
  shares the same product truth.

Most traffic is a **mid-range Android phone on metered mobile data**. Desktop
use is real (instructors at a desk, guardians at work) and gets the same
information given room, not a different product.

## Product Purpose

Run the academy on systems, not on individuals: a family sees attendance,
ratified termly reports, fees and consents without chasing anyone; a student
always knows the one next thing to do; an instructor finishes the register
and the marking without the office in the loop. Success is a task finished
in the portal that would otherwise have been a phone call.

## Positioning

The academy states what it measures and what it refuses to. Marks are bands
from a ratified report, never a raw percentage; nothing is withheld from a
child over money; a student's practice notes and messages stay theirs; a
payment is never shown as received before a second person at the office has
checked it. The portals make those refusals visible as sentences.

## Operating Context

- Three portals: `/portal/student/`, `/portal/parent/` (guardian),
  `/portal/instructor/`, one shared stylesheet (`assets/css/portal-v2.css`).
- Lagos time (WAT) is the academy's clock and is labelled; fees are invoiced in
  the invoice's own currency with a frozen rate, and a naira charge is an
  estimate until it clears.
- Families pay by Paystack online, by reported bank transfer (a claim, checked
  against the statement), or at the office (cash/POS/deposit, recorded by one
  person and checked by another). Acknowledgements are not receipts.
- Connectivity drops: a write reports what actually happened, never an
  optimistic tick.

## Capabilities and Constraints

- Server-rendered PHP + a JSON API, no build step; the portals are vanilla JS
  SPAs. No inline styling anywhere, including from JavaScript.
- Accessibility contract (CLAUDE.md): focus moves on paint; 16px floor on form
  controls; `viewport-fit=cover`; errors are alerts and do not time out;
  loading is deferred 300ms; reduced motion never stops a progress indicator;
  12px floor for running text.
- Display & access: larger text, an easier typeface, less data, dark mode —
  one preference shared by all three portals.
- The console took this design system on 2026-11-30 (its own palette kept); a public-site pass is next.

## Brand Commitments

- Name: MAM Academy, part of MAM Centre. Never "AfroTech".
- The portal-v2 world: cool grey ground, ink panels, one warm accent (orange),
  Cormorant Garamond for page titles, Inter for the interface, Bebas Neue for
  figures only.
- Voice: plain, specific, honest about limits ("Not counted as a zero", "This
  is an acknowledgement — not a receipt").

## Evidence on Hand

No testimonials, metrics or photography are used in the portals. Screens show
the family's own data only. Do not invent statistics or social proof.

## Product Principles

1. Say what happened — a write reports the server's answer, not a hope.
2. One next step — each screen leads with the one thing that needs the reader.
3. Refusals are stated, not hidden — a boundary is a sentence on the screen.
4. Money is never leverage — nothing about a child's lessons waits on a fee.
5. Built for the cheapest phone first — data, fonts and motion are spent only
   where they do a job.

## Accessibility & Inclusion

WCAG 2.2 AA as contracted in CLAUDE.md ("The accessibility contract"), with
measured contrast for every text/background pair in both themes, 44px touch
targets on mobile, and the Display & access settings above.
