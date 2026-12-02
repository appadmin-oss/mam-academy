# UX psychology — the six principles, and how MAM may use them

Source: "The UX Psychology Behind Apps People Can't Stop Using" (uxpeak, 11 min), supplied
by the owner on 2026-12-02. Read from its frames (no transcript was available here), so the
names below are the video's own on-screen captions.

| # | Principle (video's caption) | The video's example | What MAM takes from it | What MAM refuses |
|---|---|---|---|---|
| 1 | **Decision fatigue** → smart defaults | "Book a Table": empty date / time / guests / seating dropdowns become *Tomorrow*, popular-time chips (7:00 marked), 2 guests, three seating tiles — and the button counts the result ("Search 12 available tables") | Pre-fill what the data already knows; show a few likely options as chips with "most chosen" marked; keep "see all"; let the button say what it will do | A default that commits money or consent. A default is a suggestion the person can see and change, never a pre-ticked box |
| 2 | **Goal gradient effect** | Sign-up progress that starts at 20% with "Sign up ✓" already ticked; LinkedIn profile-strength levels; locked sections | Credit steps already done; show the remaining distance in steps, not only percent; say "almost there" only when it is true | Progress invented to look further along; locking a child's learning behind a nag |
| 3 | **Reciprocity** | A free SEO report shown before "Create account" (low vs high conversion) | Give something real before asking for details: the advisor's recommendation, the fee for the chosen path, the audition checklist | Gating something that should be free behind a sign-up |
| 4 | **IKEA effect** (ownership) | "Design your profile" before sign-up; Duolingo's first lesson before the account | Let a family build their plan (instrument, path, level) and show it back to them as *theirs*; a student's own work and goals front and centre | Making a person re-enter what they already built |
| 5 | **Loss aversion / status quo bias** | "Your files will be deleted in 3 days" beats "Upgrade to Premium" | Show a REAL expiry or deadline, with its date, where the decision is made (a make-up credit lapsing, an intake closing, a draft expiring, an invoice due) | Fear copy to children; fake countdowns; **confirmshaming** ("I'll risk it", "Maybe later" in shaming red) — the video shows these and MAM does not copy them |
| 6 | **Contrast effect** (anchoring) | "$49/month — just 2.6%" next to a $1,899 laptop | Show a price beside its true context: per lesson against the term, the deposit against the total, a bursary or sibling saving against the gross | Invented "was" prices; anchoring a family to a figure that is not a real price |

These sit under PRODUCT.md and DESIGN.md: where a rule there refuses something (rankings
of children, streak pressure, a mark computed by the machine, dishonest copy), the refusal
wins and the principle is not applied there.

## What was built (2026-12-02) — and what was refused

Audited across the public admissions path and the three portals; `api/tests/test_ux_psychology.php`
pins each item below.

**Found on the way, fixed first (privacy and honesty, not psychology):**
- The student was told "Nobody else can see your streak — not your instructor". Teachers see
  practice by design (growth.php), and **guardians were sent practice** (minutes in the KPI block,
  "Practised N min" wins, the growth view's weekly minutes and streak) although `practice_logs`
  is in `MAM_PARENT_NEVER`. Guardian payloads now carry no practice figure; the child's sentence
  names exactly who sees what.
- `/book` said "Refundable within 24h" and "non-refundable after 24 hours"; `/policies` says the
  registration fee is non-refundable. `/book` now matches `/policies`. **Owner: if a 24-hour refund
  is the real practice, change `/policies` first — the policy is the binding text.**
- "Places each intake are limited" (no capacity exists per intake), "Most popular" / "Most chosen"
  badges (no count behind them), and `/thank-you`'s "a copy is stored in your browser" (nothing
  writes it) and "within 24 hours" promise — removed or replaced with what is true.
- An optional consent was styled as an urgent red alarm in the guardian portal — now a neutral question.
- The practice-log route accepted ANY date, the future included.

| Principle | Public admissions (`/apply`, home, `/status`) | Portals |
|---|---|---|
| Decision fatigue | The recommended programme for the learner's age, and In person for ages 4–7, are preselected with a sentence saying so; `?discipline=` / `?style=` / `?extra=` from other pages answer their questions | Practice log preselects last session's length ("the same as last time"); a Yesterday option, clamped server-side |
| Goal gradient | "Question N of 15" counts review and payment too; the bar credits the current step and reaches 100% only when done; "almost there" in the last three; "Part N of 4" on a phone; `/status` says "Stage N of M" | Lessons and exams still needed for the next tier, from the tier's own thresholds; "almost there" never on an average-based tier |
| Reciprocity | Instrument, age, programme recommendation and the fee come BEFORE the name and contact details | (No change needed beyond the consent fix) |
| IKEA effect | Extra courses built in the estimator carry into the form; "Your plan" shown back on the done screen | "What you're working on" (their pieces and goals) on Home; their pieces offered in the practice log |
| Loss aversion (truthful) | The term start DATE beside Apply; a saved draft offered back on the homepage and announced on a phone | The open exam's closing time, the appeal deadline, the first make-up credit's expiry — real dates, no timers |
| Contrast | "About $X a week over a 12-week term" beside each term fee; the sibling discount's percentage (its cap is in the invoice currency, so not printed beside dollars) | An invoice shows the gross and what aid/discounts took off it, and what is paid; "Pay in 3" shows the instalments from the plan's own split |

**Refused, deliberately:** confirmshaming ("I'll risk it"), countdowns or "streak at risk" nudges
to children, invented popularity or scarcity, any default on consent, terms or payment, and any
practice figure for a guardian.

## Second pass (2026-12-02, same day)

**The owner overruled the practice change:** "Parents need to know their child's progress."
A guardian now sees practice as progress — minutes over the last seven days, this week's days,
the streak, "Practised 20 min" wins, the growth view's weekly minutes. What stays the student's
is the LOG: its notes and what was played (`MAM_PARENT_NEVER` keeps naming `practice_logs`).
Making that true needed one real fix: the growth timeline embedded the full practice rows,
notes included — it now carries the figures only (`practiceStats`), which also made its
"Practice streak" line render for the first time (it read `.streak` off the wrong object).
The student's sentence now says it: teachers see your practice; your family sees how much,
never your notes. Tests plant a note and assert no guardian payload carries it.

Built from the "not done" list:
- **Getting started** (goal gradient): `mam_onboarding_for($id, 'student'|'guardian')` groups the
  derived checklist by who acts — *yours to do*, *for the child to do*, *the academy's part* — with
  the screen to act on. Student Home (below the one next step) and the guardian dashboard. Money is
  never an item; a child's consents are the guardian's; null when complete, so it disappears.
- **"Lately"** (reciprocity): the children's good news above the guardian's "This week" asks.
- **Instructor scheduling defaults** (decision fatigue): `mam_iportal_schedule_defaults()` — the
  class's latest session that ran sets time, length, room, kind and weekday, and the date is the next
  free one; the form says "Filled in from the last session, …". No history, no claim.
- **Motion** (the owner's "UX animation principles"): motion marks CHANGE, never presence. A tick
  that became true since this device last looked pops in; a new "Lately" row rises 6px; once, under
  300ms, ease-out. A first visit animates nothing. Reduced motion keeps a fade, no movement.

**Still not done:** a per-lesson figure on invoices. A fee line has a free `kind` and a `qty`, but
nothing says a quantity is *lessons*; printing "≈ ₦X a lesson" off a guess would be an invented
contrast. It needs a line kind (or unit) that states it, set where tuition lines are written.
