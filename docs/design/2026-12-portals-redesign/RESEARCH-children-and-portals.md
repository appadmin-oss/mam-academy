# Children, KTAMS and the portals — research (2026-12-03)

Companion to `PROPOSAL-portals.md`, `RESEARCH-portals.md` and `AUDIT-portals.md`.
Those cover the general case (illustration as a system, icons, what Seesaw, Toddle,
Google Classroom and Flowkey do, the house rules). This document answers four new
questions: how products for children aged roughly 5–15 are designed, how the
academy's pencil-sketch style can be warm for a child without turning into a
cartoon, which screen patterns are worth copying for navigation, multi-child
guardians and the instructor's day, and how music apps structure a submission.

Method: web search and direct reading of the pages cited, 3 December 2026. Where a
page could not be read and the point comes from a search extract or secondary
commentary, it is marked so. Vendor marketing is labelled as vendor-described.

The house rules this must keep (CLAUDE.md): no ranking of children against each
other, no automatic score of a child's playing, a guardian sees practice as
PROGRESS (minutes, streak, days — never the log's rows), the mastery band only
through `mam_mastery_publishable()`, 16px minimum on controls, one palette per
page, no inline style, reduced motion honoured, and refusals enforced in the
provider rather than the template. Under 18 is a child (`MAM_ADULT_AGE`);
under 13 is a managed account; KTAMS is the under-16 programme.

---

## 1. Designing for children

### 1.1 Age is the first design variable

Every serious source treats children as several audiences, not one.

- The UK ICO's Children's Code divides childhood into five bands — **0–5
  (pre-literate and early literacy), 6–9 (core primary), 10–12 (transition),
  13–15 (early teens), 16–17 (approaching adulthood)** — and says age ranges "are
  not a perfect guide" but are a fair guide to capacity. In 0–5 "text based
  information is of very limited use"; in 6–9 "literacy levels can vary
  considerably"; 10–12 are "impulsive and reward-sensitive" and "may still prefer
  media such as video"; 13–15 "often compare themselves negatively to others" and
  may hesitate to ask a parent for help
  ([ICO, Annex B](https://ico.org.uk/for-organisations/uk-gdpr-guidance-and-resources/childrens-information/childrens-code-guidance-and-resources/age-appropriate-design-a-code-of-practice-for-online-services/annex-b-age-and-developmental-stages/)).
- NN/g's research with children aged 3–12 concludes that "even a few years make a
  big difference in children's cognitive abilities"
  ([NN/g, kids' cognition](https://www.nngroup.com/articles/kids-cognition/)), and
  its teenager research calls age-targeted design "crucial, with very fine-grained
  distinctions between age groups"
  ([NN/g, teenagers](https://www.nngroup.com/articles/usability-of-websites-for-teenagers/)).

KTAMS spans three of the ICO's bands. One child-mode for a 5-year-old and a
15-year-old would fail both. The portal needs **bands inside the mode**.

### 1.2 Reading level and voice

- **Pre-readers and early readers.** Khan Academy Kids minimises written language
  "in favor of clear, child-friendly icons and animations", and every text element
  can be tapped to hear it read aloud; stories highlight words as they are read
  ([Khan Academy blog, English language acquisition](https://blog.khanacademy.org/supporting-english-language-acquisition-with-khan-academy-kids/)).
  Toca Boca goes further: a company line is that "having a lot of text is no good
  with young users", and several titles have no text at all
  ([GamesBeat on Toca Boca](https://gamesbeat.com/how-toca-boca-got-100m-mobile-downloads-by-putting-kids-first/);
  [EdSurge](https://www.edsurge.com/news/2015-09-18-understanding-the-toca-boca-phenomenon)).
- **Audio is fragile.** NN/g watched an audio explanation in a PBS Kids game fail
  because the browser blocked sound, and an audio prompt ("use the mouse to click
  the bucket") push a child off the trackpad she preferred and out of the site.
  The visuals that worked were the ones "clear enough even without the
  simultaneous audio instructions"
  ([NN/g, kids' cognition](https://www.nngroup.com/articles/kids-cognition/)).
  Audio must be an addition to a self-explanatory screen, never the only channel.
- **Make connections explicit.** Children under about 7 could not link abstract
  pieces (coins to a number, an animal to its food). The fix was to put the
  related things side by side (same source).
- **Teenagers.** NN/g: teens don't want to read much online, younger teens read
  less well, so write short sentences at roughly a 6th-grade level; avoid anything
  that "sounds condescending or babyish"; the word "kid" is a "teen repellent"
  ([NN/g, teenagers](https://www.nngroup.com/articles/usability-of-websites-for-teenagers/)).

For MAM this means: the adult portal's sentences are already short; KTAMS mode
shortens them further for the youngest band, adds a "read it to me" control that
reads the screen's one instruction, and never uses the word "kids" anywhere a
13-year-old can see it.

### 1.3 Big targets, simple gestures

NN/g's motor-development research gives the numbers: children need touch targets
of **at least 2 cm × 2 cm**, about four times the adult 1 cm; a 5 mm close button
defeated 7-year-olds and sent them to the App Store by mistake. Fine motor control
is "very limited" at 3–5, "limited" at 6–8 and "well developed" only by 9–12.
Precise dragging frustrates even on touch; offer **tap-to-place as an alternative
to every drag**, and avoid two-handed or fast-reaction interactions under 8
([NN/g, physical development](https://www.nngroup.com/articles/children-ux-physical-development/)).

At CSS pixels on a phone, 2 cm is roughly 75–80px. The portals' current floor is
44px (the 16px rule is for type). KTAMS mode's younger band needs a larger floor
for its primary actions — check-in, start practice, record — not for every link.

### 1.4 Characters, or none

- **For.** Khan Academy Kids uses five animal characters; Kodi the bear gives
  instructions, tips and encouragement, and audio prompts are spaced through the
  activities ([Khan Academy Kids, characters](https://khankids.zendesk.com/hc/en-us/articles/360049358751-Learn-more-about-the-characters-inside-Khan-Academy-Kids)).
  For a pre-reader a character is a voice with a face: it gives the instruction a
  speaker.
- **Against.** Duolingo's owl became a guilt engine; a company spokesperson
  defended "guilt-tripping" notifications as effective, some parents complained
  that the owl upsets their children, and a commentator cites research that guilt
  and shame trigger defensive reactions
  ([TU/e Cursor, "Guilt-tripped by an owl"](https://cursor.tue.nl/en/opinion/alain-starke/guilt-tripped-by-an-owl);
  [Business Insider NL](https://businessinsider.nl/duolingo-is-mean-whiny-and-annoying-gen-z-loves-it/)).
  Prodigy's characters and avatars sat inside a design that, per a 22-group
  complaint to the US FTC, pushed paid membership on children and made members'
  avatars and progress visible to classmates
  ([Fairplay complaint PDF](https://fairplayforkids.org/wp-content/uploads/2021/02/Prodigy_Complaint_Feb21.pdf);
  [Education Week](https://www.edweek.org/technology/popular-interactive-math-game-prodigy-is-target-of-complaint-to-federal-trade-commission/2021/02)).
- **Teenagers** reject anything juvenile (NN/g above).

A mascot helps when it **speaks instructions to children who cannot yet read**,
and hurts when it **carries emotion about the child's behaviour** (sad when you
skip, proud when you return) or when older children are made to share the
younger ones' companion. See §2.4 for the MAM conclusion.

### 1.5 Colour and type for children

- Early-reader typefaces use "infant" letterforms — single-storey **a** and **g** —
  as in Sassoon Primary, built after two years of research into which letterforms
  children read most easily, and Andika, a free OFL face designed for beginning
  readers ([Andika](https://en.wikipedia.org/wiki/Andika_(typeface));
  [Fonts.com, typography for children](https://www.fonts.com/content/learning/fyti/situational-typography/typography-for-children)).
  These are search-extract and secondary sources; the size ranges quoted there are
  low-authority and not used here.
- NN/g: teens dislike tiny text, and heavy animation and bright colours suit
  younger children, not teens
  ([NN/g, teenagers](https://www.nngroup.com/articles/usability-of-websites-for-teenagers/)).

For MAM: the portal already has a 16px control floor and a 14px body role. The
youngest band should move body to the 17px "name" role and set the instruction
in a face with infant letterforms (Andika is free and could be self-hosted, which
the CSP requires). Colour should **not** change between bands — the one-palette
rule holds, and brightness is what teens read as babyish. What changes is size,
quantity of words and the amount of illustration.

### 1.6 Celebration and reward without manipulation

- **The evidence on rewards.** Deci, Koestner and Ryan's meta-analysis of 128
  experiments found that expected, tangible rewards tied to doing, completing or
  performing a task significantly undermined children's free-choice intrinsic
  motivation ([PubMed abstract](https://pubmed.ncbi.nlm.nih.gov/10589297/);
  [full text](https://home.ubalt.edu/ntygmitc/642/Articles%20syllabus/Deci%20Koestner%20Ryan%20meta%20IM%20psy%20bull%2099.pdf)).
  Their 2001 follow-up adds that verbal praise can also become controlling when
  people act to earn it
  ([2001 review](https://www.selfdeterminationtheory.org/SDT/documents/2001_DeciKoestnerRyan.pdf)).
  For a music academy, where the long-term goal is a child who plays for its own
  sake, this is the central finding: **celebrate what the child did, unexpectedly
  and informationally ("You played every day this week"), never pay for it with
  points the child is told to chase.**
- **The ICO's line.** Standard 5 (detrimental use of data) names "reward loops,
  continuous scrolling, notifications and auto-play" and says designs that make it
  hard for a child to disengage are likely to breach fairness. Its mitigations:
  present the option to continue neutrally, never imply the child will "lose out"
  by stopping, require an active choice to continue, and offer pause "without
  losing their progress"
  ([ICO, standard 5](https://ico.org.uk/for-organisations/uk-gdpr-guidance-and-resources/childrens-information/childrens-code-guidance-and-resources/age-appropriate-design-a-code-of-practice-for-online-services/5-detrimental-use-of-data/)).
  Standard 13 (nudges) forbids nudging children towards weaker privacy, and
  encourages nudging "towards wellbeing enhancing behaviours", such as pause
  buttons ([ICO, standard 13](https://ico.org.uk/for-organisations/uk-gdpr-guidance-and-resources/childrens-information/childrens-code-guidance-and-resources/age-appropriate-design-a-code-of-practice-for-online-services/13-nudge-techniques/)).
- **Toca Boca** builds "digital toys" with no scores, no fail states and no end
  ([GamesBeat on Toca Blocks](https://gamesbeat.com/toca-blocks-brings-world-building-to-a-new-younger-audience/)).
  Not a model for a lesson, but proof that children engage without a leaderboard.

MAM already has the right primitives: `MAM_PORTAL.celebrate()` marks a milestone
once per device and never animates under reduced motion; the effort leaderboard
was removed. KTAMS mode should keep celebration **rare, specific and attached to
real work** (first recording handed in, first recital, a full week of practice,
a tier certificate) and should never add currency, XP or shop items.

### 1.7 Streaks that don't guilt

Duolingo's streak freeze fills a missed day so the streak survives; learners can
hold two at a time, and Duolingo once repaired streaks broken by its own outage
([Duolingo, streak habit](https://blog.duolingo.com/how-duolingo-streak-builds-habit);
[Duolingo, protecting streaks](https://blog.duolingo.com/protecting-streaks-from-site-issues)).
Critics note repair is paid in gems that can cost real money
([Deceptive Design](https://www.deceptive.design/articles/when-a-user-uses-duolingo-on-a-series-of-consecutive-days-this-is-called-a-streak-if-users-miss-a-day-they-can-pay-to-repair-it)),
and a survey of 859 streak designs is titled "streaks are about losing"
([Mobbin](https://mobbin.com/blog/streaks-are-about-losing-a-study-of-859-streak-designs)).
Parent guides describe Duolingo ABC, its children's app, as avoiding the main
app's high-pressure streak (editorial, not a Duolingo statement:
[ScreenWise](https://screenwiseapp.com/guides/managing-duolingo-streaks-when-gamification-becomes-stressful)).

The portal already measures two weeks honestly (`weekMin` rolling, `weekDays`
Monday–Sunday) and already has a streak-freeze in the achievements layer. For
children the safer shape is **days practised this week, drawn as seven squares**,
rather than an unbroken count that can fall to zero: a missed Tuesday leaves six
filled squares, not a lost 40-day streak. The streak count can stay for 13–15
(and adults), always with `streak_private` — nobody else sees it.

### 1.8 Parental gates and grown-up sections

- Apple requires a **parental gate** in Kids-category apps before external links,
  permission requests or purchases
  ([Apple, kids apps](https://developer.apple.com/app-store/kids-apps/);
  [Apple developer news, 2019](https://developer.apple.com/news/?id=091202019a)).
- Khan Academy Kids puts settings behind "For Parents" → a "Grown-Ups Only" step
  ([Khan Academy Kids help](https://khankids.zendesk.com/hc/en-us/articles/360047566151)).
  NN/g saw a content wall work because it asked for something "extremely
  difficult for kids" (reading Chinese numerals) — a gate must be hard for the
  child and easy for the adult ([NN/g, kids' cognition](https://www.nngroup.com/articles/kids-cognition/)).
- Seesaw warns that a family account on a device the child can reach is reachable
  from its account switcher, and recommends keeping the adult account on the
  adult's own phone ([Seesaw, account switching](https://help.seesaw.me/hc/en-us/articles/7457514926861)).

MAM's situation is better than a shared-device app's: the guardian has their own
login and portal, and scopes are enforced on the server. A gate is therefore only
needed where a KTAMS child's own portal offers an adult action: paying, opening an
external link (a recital livestream, a store), changing contact details, or
sending a message off the class space. The simplest honest gate is **"Ask your
grown-up — this opens in their portal"** with no control at all, rather than a
maths puzzle that a 10-year-old can solve.

### 1.9 Telling the child that adults can see

The ICO's standard 11 says that if parents can monitor a child, the child must be
given "a clear and obvious sign" while monitoring is active, with age-appropriate
explanation: audio or video for 0–5, material parents use to explain for 6–9,
material the child can read alone for 10–12, and an explanation of "the balance
between parental and child privacy rights" for 13+
([ICO, standard 11](https://ico.org.uk/for-organisations/uk-gdpr-guidance-and-resources/childrens-information/childrens-code-guidance-and-resources/age-appropriate-design-a-code-of-practice-for-online-services/11-parental-controls/)).
The UK code does not bind a Lagos academy, but it is the most detailed public
standard and its guidance is directly usable.

MAM's guardian layer already limits what a guardian sees (`MAM_PARENT_NEVER`:
practice log rows, teach-back recordings, a teenager's messages). What the
student portal lacks is the **other side**: a plain statement, on the child's
own screen, of who can see what. One "Who can see this" line under the practice
card and on Account would satisfy the ICO's sign, with wording per band.

### 1.10 Nigeria's NDPA

The NDPA (s.65) defines a child by the Child's Rights Act — under 18. Section
31(1) requires consent from a parent or legal guardian; s.31(2)–(3) require the
controller to verify age and the authenticity of that consent; s.31(4) excepts
processing that protects the child's vital interests; s.31(5) lets the NDPC make
regulations for children of 13 and over using services directly
([FPF, NDPA explained](https://fpf.org/blog/nigerias-new-data-protection-act-explained/);
[Aluko & Oyebode](https://aluko-oyebode.com/insights/child-data-protection-in-nigeria/);
[KPMG review](https://assets.kpmg.com/content/dam/kpmg/ng/pdf/nigeria-data-protection-act2023_kpmg-review.pdf)).
These are secondary commentaries; no s.31(5) regulations were found. The repo
already follows this (`MAM_ADULT_AGE`, guardian consent on `/apply`, managed
accounts under 13). The design consequence: KTAMS mode collects nothing new, adds
no profile fields, and keeps every consent with the guardian.

### 1.11 How the products adapt across age bands

| Product | Ages | Adaptation found |
|---|---|---|
| Khan Academy Kids | 2–8 | Pre-reader UI, tap-to-hear, characters; settings behind "For Parents" ([App Store](https://apps.apple.com/app/1378467217)) |
| Duolingo ABC | 3–8 | Separate app, parent sets up and gives age; gentler gamification ([Common Sense privacy](https://privacy.commonsense.org/evaluation/Duolingo-ABC---Learn-to-Read)) |
| Epic! | to 12 | Up to four child profiles under one parent; parent dashboard shows what and how long each child read ([Internet Matters](https://www.internetmatters.org/advice/apps-and-platforms/skills-building/epic/)) |
| Simply Piano | family | Per-person profiles created with name and age; parent can hide songs; ad-free, no contact with strangers (vendor-described: [Simply](https://www.hellosimply.com/family/piano-for-kids); [profiles help](https://piano-help.hellosimply.com/en/articles/2749747-multiple-profiles-basics-and-pricing)) |
| Yousician | 7–9+ | Family plan of four accounts; reported to have no parental controls ([Internet Matters](https://www.internetmatters.org/advice/apps-and-platforms/skills-building/yousician)) |
| Prodigy | 6–14 | Cautionary: membership pressure aimed at children, visible status ([Fairplay](https://fairplayforkids.org/pf/prodigy/)) |

Busuu publishes no children's mode that this search found, so it offers nothing
here. The pattern across the rest is **one product, a profile per person, the
adult's controls in a separate place**, with the youngest given a separate app
only where the interaction model (pre-reading) is wholly different. MAM's
youngest KTAMS children are 5–8: they need a different *amount* of interface,
not a different product, which argues for a **mode**.

---

## 2. Making the sketch style warm for children

### 2.1 What already exists

`RESEARCH-portals.md` §3 turns the academy's graphite sketch into a product
system (three sizes, simplified below 144px, one drawing per screen, commissioned
not generated). The open owner decision is whether orange appears inside a
drawing (Decision 3). This section asks only what makes the same style read as
warm to a 6-year-old without turning it into a cartoon.

### 2.2 Precedents: line first, one colour, movement in the line

- **Quentin Blake** is the clearest precedent for a loose ink line with colour
  added afterwards and allowed to escape the outline: critics describe colour
  "bleeding with carefree abandon over the ink outlines to give a sense of
  movement", drawn in waterproof ink so the line survives the wash; Blake likens
  his drawing to handwriting ([Inside Story](https://insidestory.org.au/the-innocence-of-quentin-blake/);
  [Quentin Blake, studio tour](https://quentinblake.com/studio-tour);
  [Britannica](https://britannica.com/biography/Quentin-Blake)). The style is read
  by children *and* adults as warm, and it is not a cartoon: proportions are
  observed, figures are not reduced to round shapes.
- **Moshi** (Mind Candy) moved from its flat, shape-built monster style to a
  redesign by Fiasco Design using **white line-drawn illustrations on a single
  colour field** (search extract of [Creative Boom](https://www.creativeboom.com/inspiration/mindfulness-for-kids/)).
- **Headspace** built a warm illustration system deliberately free of the
  "mystical" visual clichés of its category, kept consistent by strict rules, and
  later widened characters' expressions beyond a smile to the full range of moods
  ([Blush, Karen Hong](https://blush.design/blog/post/headspace-mindfulness-app);
  [Creative Lives in Progress, Anna Charity](https://creativelivesinprogress.com/article/anna-charity)).
  No written brief for its children's art was found; Common Sense notes the app
  may suit younger children less well because it leans on audio rather than
  images ([Common Sense](https://www.commonsensemedia.org/app-reviews/headspace-sleep-meditation)).

### 2.3 What makes a sketch warm without making it childish

Drawn from the precedents above, not from a single source:

1. **Subject, not style, carries the age.** The same graphite hand that draws an
   adult's guitar can draw a child-sized violin, a music stand at child height, a
   pair of small hands on keys, a practice corner with a cushion and a lamp.
   Warmth comes from the situations shown (home, a teacher's hands guiding, a
   recital bow) rather than from round shapes and faces.
2. **One warm colour, used as Blake uses wash.** A single orange wash laid behind
   the drawn object, deliberately loose of the line, reads as warm and handmade.
   This resolves Decision 3 for KTAMS only: one wash per drawing, behind one
   object, never as a text colour (orange fails as text, per the existing
   fill/text token split).
3. **Less hatching, more air.** Dense cross-hatching reads as serious; the youngest
   band gets the simplified "spot" drawings with more white space, which the
   existing rule already requires below 144px.
4. **Movement through the line, not through bounce.** A drawing that draws itself
   — the SVG `stroke-dashoffset` technique, each path drawn in sequence — is the
   one motion native to a sketch style. Under `prefers-reduced-motion` the
   finished drawing appears at once; scripts must check the media query before
   starting ([Jake Archibald, animated line drawing](https://jakearchibald.com/2013/animated-line-drawing-svg/);
   [Motion docs, SVG animation](https://motion.dev/docs/svg-animation)). This
   only works on line art supplied as stroked paths, which is a requirement to put
   in the illustrator's brief. It fits DESIGN.md's rule that motion marks change:
   it plays once, at a milestone, never on load.
5. **No text inside drawings** (already a house rule), which also keeps them
   usable across all three bands.

### 2.4 A mascot for MAM?

Recommendation: **no mascot, but a voice.** The one job a character does well
(§1.4) — speaking an instruction to a child who cannot read it — is done by the
"read it to me" control and by the teacher's own recorded voice, which the
academy already stores on assignments. A drawn character would have to appear in
the 13–15 band too (or vanish at 13, which tells a child they have been demoted
from it), and it invites exactly the emotional framing the ICO warns against.
If the owner wants a figure, the defensible version is an **instrument drawn in
the sketch style for each child's own instrument**, shown on their Home, with no
face and no feelings.

---

## 3. Navigation, multi-child guardians and the instructor's day

### 3.1 Bottom tabs or a home hub on mobile

NN/g's study of 179 participants found hidden navigation (the hamburger) less
discoverable than visible or combined navigation on both desktop and mobile
([NN/g, hamburger menus](https://www.nngroup.com/articles/find-navigation-mobile-even-hamburger/)),
and notes that more than five options will not fit a tab bar at a usable target
size ([NN/g, mobile navigation patterns](https://www.nngroup.com/articles/mobile-navigation-patterns/)).
The proposal's five labelled tabs per portal is right for adults and teens.

For the youngest band, five tabs are four too many for a child who cannot read
the labels. The products in §1.11 for under-8s use a **single hub** (Khan
Academy Kids' path, Epic's shelf) with big picture cards. KTAMS 5–8 should
therefore keep the same five destinations in the code but present **Home as a
hub of three to four large drawn cards** (My class, Practise, My music, Show my
teacher) with the tab bar still present for the adult who helps. This is a
presentation change only; the screens and providers are the same.

### 3.2 Guardians with several children

- **ClassDojo**: one family feed of class, school and portfolio posts for every
  child, plus a "Kids" screen to add children and log into their accounts;
  portfolio items reach the family only after the teacher approves them
  ([ClassDojo family overview PDF](https://www.providenceschools.org/cms/lib/RI01900003/Centricity/Domain/2857/ClassDojo_Family_Account_Overview.pdf);
  [ClassDojo portfolios](https://www.classdojo.com/portfolios/)).
- **Brightwheel**: the home screen lists the children; tapping a name opens that
  child's feed, newest first, filterable by date and type; a daily report per
  child can be emailed ([Brightwheel help, activity feed](https://intercom.help/brightwheel/en/articles/942392-student-activity-feed)).
- **Seesaw**: one app, switch between accounts; every signed-in account notifies,
  and a parent of two reports receiving everything twice
  ([Seesaw, account switching](https://help.seesaw.me/hc/en-us/articles/7457514926861);
  [App Store](https://apps.apple.com/us/app/seesaw-parent-and-family/id930565469)).
- **ParentSquare**: one combined feed across schools, per-school notification
  choices (instant, daily digest, off), urgent alerts that cannot be switched
  off; reviewers say it is "not very friendly" beyond one or two children
  (district help and reviews:
  [Hillsboro SD](https://www.hsd.k12.or.us/departments/communications/parentsquare-information-for-families/managing-notifications);
  [App Store](https://apps.apple.com/us/app/parentsquare/id908126679)).

Screen pattern worth copying: **a family Home that lists each child as one card
with the single most important fact (next class, practice days this week, one
action), and a per-child page behind it**; one family-level total for money (the
portal already has this on Fees); and a **daily digest** rather than one
notification per child per event, with safeguarding and money exempt from
muting (already `mam_guardian_channels()`'s override). Avoid Seesaw's duplicate
notifications by sending one message that names every child concerned.

### 3.3 The instructor's "today"

- **My Music Staff**: a "Home Agenda" for the day listing upcoming students, each
  marked present from the agenda, with lesson notes written in the same step and
  a "View Recent Notes" button
  ([My Music Staff, getting started](https://www.mymusicstaff.com/the-next-level/);
  [release note](https://mymusicstaff.com/?p=27884)).
- **Teachworks**: the dashboard's "Uncompleted Lessons" widget opens a lesson
  completion form (attendance plus notes; internal notes hidden from families,
  shared notes visible); an add-on marks attendance for a whole group at once
  ([Teachworks tutorial](https://teachworks.com/tutorials/completing-lessons);
  [dashboard help](https://intercom.help/teachworks-e2d272c6e669/en/articles/11472040-the-teachworks-dashboard)).
- **Google Classroom**: a To-do page whose default view is "To review"; marking an
  item reviewed clears it ([Google support](https://support.google.com/edu/classroom/answer/6020284)).
  **Toddle**'s equivalent is a "To-review" tab in its Assignments manager
  ([Toddle help](https://support.toddleapp.com/en/articles/9278000-revamped-view-of-assignments-formerly-class-stream)).

The pattern is consistent: **today's sessions in time order, each closing with
one action (register + note), then a queue of what is owed, which empties as it
is done.** MAM's Today already has the queue; the proposal adds the timeline. Two
details to copy: write the private note and the family-visible note in one form,
clearly labelled (MAM's progress report already separates them); and let the
register be marked for the whole class in one press ("All present", then
exceptions).

---

## 4. Structured submissions in music education apps

| App | What the student submits | Teacher side | Notes |
|---|---|---|---|
| Tonara (closed) | Practice time, completed assignment items, recordings via messages | Studio dashboard, weekly assignments with reference recordings | Points, stickers, studio leaderboards ([TopMusic](https://topmusic.co/6-ways-to-save-time-with-tonara-in-your-piano-studio/); [Leila Viss](https://www.leilaviss.com/blog/tonara)) |
| Practice Space | Practice clock and history, streaks, video only (no audio) | Assignments with details, tagged attachments, suggested daily minutes; comment on videos | Gems ([Leila Viss](https://www.leilaviss.com/blog/transition-from-tonara-to-practice-space); [App Store](https://apps.apple.com/us/app/practice-space/id1451645821)) |
| SmartMusic | Recording plus a comments box | Auto score or a custom rubric; teacher can listen before confirming | MakeMusic suggests students say in a few words what they are most proud of ([MakeMusic](https://www.makemusic.com/blog/pro-tips-for-creating-assignments-in-makemusic-cloud/)) |
| MatchMySound | Recording with backing track or metronome | Reference comparison, numeric scores and graphs, comments per piece | Users report unreliable scoring ([App Store](https://apps.apple.com/us/app/matchmysound/id1517361229)) |
| Seesaw activity | Drawing, voice, emoji choice | Teacher-built templates | "Emoji exit ticket" for grades 1–3; sentence-stem reflections for 3–5 ([Seesaw activity](https://app.seesaw.me/activities/8p82i9/emoji-exit-ticket); [reflections](https://app.seesaw.me/activities/0gxr0k/emoji-reflections-2-plenary)) |
| My Music Staff | Practice log by timer or manual entry | Embedded reference video, In-progress/Completed | ([My Music Staff](https://www.mymusicstaff.com/?p=64549)) |

A school's SmartMusic unit shows the full loop: record, self-assess and reflect,
practise for two weeks, re-record and submit again
([Kamehameha Schools blog](https://blogs.ksbe.edu/eola/?p=516)). MakeMusic itself
argues that software assessment is "only as valuable as" the self, peer and
teacher assessment around it (search extract,
[MakeMusic lesson plan](https://makemusic.com/educator-resources/lesson-plans/high-school/using-smartmusic-self-assessment)).

### How children self-assess without scores

- **Feeling, not grading, for the youngest.** Seesaw's grades 1–3 template asks a
  child to pick the face that matches how they feel about the work, with a
  microphone to say more.
- **"Two stars and a wish"** — two things that went well, one to work on — is
  widely used in UK primary schools; sources disagree whether it suits 5–7s, and
  the NCME notes it only works if the child then gets to revise
  ([NCME](https://ncme.org/wp-content/uploads/2025/10/Formative-Assessment-Self-Two_Stars_and_a_Wish_Description.pdf);
  [TES](https://www.tes.com/teaching-resource/two-stars-and-a-wish-3008921)).
- **Pride first.** MakeMusic's prompt ("what are you most proud of") is a
  one-line reflection that never asks the child to rate themselves.

What MAM should take, and refuse: take the **parts** (recording, practice minutes
since the last lesson, a short reflection, a self-check); refuse the **score**
(MatchMySound's numbers and SmartMusic's auto-score are the automatic scoring of
playing that CLAUDE.md forbids) and the **points** (Tonara's stickers and
leaderboards). The marking sheet remains the teacher's, audio-only, and the
self-check is never shown as a mark.

A KTAMS hand-in, by band:

- **5–8:** record (one big button) → "How did it feel?" three drawn faces (easy /
  OK / tricky), with "Say it instead" by voice → send. The face is about the
  piece's difficulty, not the child's worth.
- **9–12:** record → practice minutes pre-filled from the log, editable → "Two
  stars and a wish": two short "went well" picks from a list the teacher wrote
  for the piece ("steady beat", "right notes in bar 4") plus one "next time" →
  optional typed note → send.
- **13–15 and adults:** record → practice minutes → "What are you proud of?" and
  "What will you work on?" (short text) → send.

The teacher sees the self-check beside the recording as context. The guardian
sees that work was handed in and the practice minutes, never the self-check or
the recording (`MAM_PARENT_NEVER` already covers teach-backs; extend it to the
self-check).

---

## 5. KTAMS mode — specification

**What it is.** A presentation mode of the student portal (and of the guardian's
view of a KTAMS child), not a second app. Decided on the server: the provider
returns `mode: 'ktams'` and `band: 'early' | 'middle' | 'teen'` from the
enrolment's programme and the student's date of birth (unknown age counts as the
youngest band, matching the house rule that unknown age is a child). Set on
`<body data-mode="ktams" data-band="…">`; every change is CSS or copy keyed off
those two attributes plus provider-chosen strings. No new routes, writes or
tables. Bands follow the ICO's: early 5–8, middle 9–12, teen 13–15. The band name
is never shown to the child.

| Area | Adult student | KTAMS early (5–8) | KTAMS middle (9–12) | KTAMS teen (13–15) |
|---|---|---|---|---|
| **Wording** | Current | One instruction per screen, ≤8 words, second person ("Play your piece for Ms Ade"); "read it to me" button reads it | Short sentences, plain verbs, no jargon without a drawing | As adult; never "kids", never "little" |
| **Size** | 16px controls, 14px body | Body at the 17px role; primary actions ≥ 2 cm (~80px) high; tap alternative to every drag | Body 15px; primary actions 56px | As adult |
| **Type** | Inter | Instruction line in a face with infant a/g (Andika, self-hosted) | Inter | Inter |
| **Illustration** | One spot drawing per screen at most | Spot drawing on every Home card; the child's instrument drawn on Home; one orange wash per drawing | Drawings on Home, empty states, milestones | As adult |
| **Navigation** | Five tabs | Home is a hub of 3–4 large drawn cards; tab bar kept for the helping adult | Five tabs | Five tabs |
| **Practice** | Streak count + week strip | Seven-square week only, no count | Week strip; streak count with "only you see this" | As adult |
| **Celebration** | `celebrate()` once per milestone | Line-draw-on drawing, one sentence naming what was done; no points | Same, plus tier certificates | Same, quieter |
| **Hand-in** | Recording + note | Record → three faces or voice → send | Record → minutes → two stars and a wish → send | Record → minutes → proud / next → send |
| **Adult actions** | In portal | "Ask your grown-up — this is in their portal" (no control) for pay, links out, contact changes | Same | Same, with a link to show their guardian |
| **Who can see** | Account page | A drawn eye beside practice and hand-ins: "Your teacher can see this. Your grown-up sees how many days you practised." Read aloud | Same, in words | Explains the balance: guardian sees days and minutes and fees, not your notes or recordings |
| **Guardian visibility** | n/a | Practice as progress; hand-in done or not; never the recording, log rows, self-check or notes | Same | Same, plus `MAM_PARENT_NEVER` keeps a teen's messages private |

What never changes in any band: the palette, the refusals (no ranking, no score of
playing, band via `mam_mastery_publishable()` only), reduced-motion behaviour,
16px minimum on form controls, no inline style, and that the server decides.

---

## 6. Recommendations (15)

1. **Make KTAMS a server-decided mode with three bands** (5–8, 9–12, 13–15),
   keyed on `data-mode`/`data-band`, not a second app. ICO Annex B; NN/g "a few
   years make a big difference"; product pattern in §1.11.
2. **One instruction per screen for 5–8, with a "read it to me" control**, and
   design every screen to work with the sound off. Khan Academy Kids; NN/g on
   blocked audio and misleading prompts.
3. **Raise primary-action targets to ~2 cm for 5–8 and give every drag a tap
   alternative.** NN/g physical development.
4. **Never show the word "kids" or a childish label to 13–15**, and keep the teen
   band visually identical to the adult portal apart from privacy wording. NN/g
   teenagers.
5. **No mascot; give instructions a voice instead** (read-aloud and the teacher's
   own recordings). Khan Academy Kids for the job a character does; Duolingo and
   Prodigy for the harm.
6. **Brief the illustrator for child-situations in the existing sketch hand, as
   stroked paths, with one loose orange wash per drawing.** Quentin Blake; Moshi
   redesign; RESEARCH-portals.md §3.
7. **Animate drawings only by line-draw-on, once, at a milestone, skipped under
   reduced motion.** SVG stroke technique; DESIGN.md motion rule.
8. **Celebrate specific work, rarely and unexpectedly; add no points, currency or
   shop.** Deci, Koestner and Ryan 1999; ICO standard 5.
9. **For 5–8, replace the streak count with a seven-square week; keep the count
   private for older students.** Duolingo freeze and its critics; Mobbin's
   "streaks are about losing".
10. **Offer stopping neutrally: no "you'll lose your streak" copy, and pausing
    practice never costs progress.** ICO standard 5 mitigations.
11. **Put adult actions behind "Ask your grown-up", not behind a puzzle.** Apple
    parental gate; Khan "Grown-Ups Only"; Seesaw's shared-device warning — MAM's
    guardian already has a separate login.
12. **Show the child who can see their things, worded per band.** ICO standard 11;
    `MAM_PARENT_NEVER`.
13. **Structure the hand-in as record → practice minutes → band-appropriate
    reflection, and keep the self-check away from guardians and out of any
    mark.** SmartMusic loop; Seesaw faces; two stars and a wish; the
    no-automatic-score rule.
14. **Guardian Home: one card per child with one fact and one action, one family
    money total, one digest naming every child.** ClassDojo, Brightwheel,
    ParentSquare; Seesaw's duplicate notifications.
15. **Instructor Today: sessions in time order, each closed by register + note in
    one form with "All present" then exceptions; the owed queue empties as it is
    done.** My Music Staff Home Agenda; Teachworks completion; Google Classroom
    "To review".

Open questions for the owner: whether the youngest band's hub replaces the tab
bar or sits above it; whether Andika (a second typeface) is acceptable for the
instruction line; and whether a guardian may switch a child between bands (for
a strong reader of 7 or a struggling reader of 11) — the research supports
allowing it, since the ICO says age is "not a perfect guide".
