# Research: graphics for the three portals

*3 December 2026. Research for the student, instructor and guardian portal redesign.
Every claim carries its source. Where a source could not be read in full, or is a
vendor's own marketing or a third-party summary, this says so.*

## 0. What this is for, and how it was gathered

The owner wants the portals to carry real graphics (illustration, imagery, icons,
charts, progress visuals) like a standard modern product app. The academy already
has two visual assets: a **monochrome hand-drawn pencil and ink style** (graphite
cross-hatching, hands on an acoustic guitar, pale grey paper) set against orange
(`#E2650F` family) type, and **photographs of real classes**. This report covers
how comparable products use graphics, what published design systems say,
how to make the sketch style a working system, which icon set to use, what the
evidence on children and teenagers says, and the house rules any proposal must keep.

Method: web search and direct reading of the pages cited. Icon names in section 4
were checked against each library's published package metadata on 3 December
2026 (`lucide-static` 1.87.0, `@phosphor-icons/core` 2.1.1, `@tabler/icons`
3.55.0, Google Fonts' Material Symbols metadata), not against memory. Some
sources could not be read directly: Material 3's site renders client-side (Material
points come from Google's developer documentation instead), IBM Carbon timed out
and Intuit's page redirects (both are cited from search extracts and marked so),
and Shopify's Polaris illustration page now redirects to the general Polaris docs,
so the Shopify points come from its current empty-state pattern.

---

## 1. How learning and family apps use graphics

### Duolingo
- **Illustration style.** Few shapes, vector curves that scale across phone and
  tablet, details exaggerated, objects given space to read as silhouettes. The
  reasons it gives are production speed for a small team, clarity ("learners may
  answer wrongly if visuals are unclear") and humour to lower fear of mistakes
  ([Duolingo blog, shape language](https://blog.duolingo.com/shape-language-duolingos-art-style/)).
- **Where it appears.** Vocabulary and sentence illustrations, UI icons, and
  animated skill icons on the home path, which "hold attention longer than static
  icons" (same source).
- **Progress.** A daily streak with a flame and milestone celebrations at 50, 100
  and 365 days. Duolingo's own team questioned whether "keeping the flame alive"
  translates across cultures and redesigned the milestone around the mascot
  instead ([Duolingo blog, streak milestone design](https://blog.duolingo.com/streak-milestone-design-animation)).
  Third-party analysis notes the most effective streak systems include recovery
  (freezes, grace periods) ([Smashing Magazine, Feb 2026](https://smashingmagazine.com/2026/02/designing-streak-system-ux-psychology/)).
- **Relevance.** Duolingo also runs weekly leagues ranking learners. That half of
  the model is excluded here (section 6). The streak, the milestone moment and the
  path are usable.

### Khan Academy and Khanmigo
- **Progress.** Each skill moves through four mastery levels (Attempted, Familiar,
  Proficient, Mastered), each with its own icon shown beside every skill
  ([Khan Academy support](https://support.khanacademy.org/hc/en-us/articles/38554738905997-What-teacher-reports-are-available-on-Khan-Academy-Reimagined)).
- **Parents.** Parents on Khan Academy Kids repeatedly ask for "a visual that
  shows all the units… and colours in which is done / not done", which the parent
  view lacks ([community request](https://support.khanacademy.org/hc/fr/community/posts/360062531571/comments/4420586812429);
  [Khan Kids help](https://khankids.zendesk.com/hc/en-us/articles/360041615571)).
- **Khanmigo.** Khan Academy reports simplifying the tutor's interface by "reducing
  wordiness and streamlining action bubbles" ([Khan Academy blog](https://blog.khanacademy.org/khanmigo-features/)).

### Seesaw
- Families see a **journal of the child's work**, pinned items first, then
  chronological, filterable by folder; they see **only approved work** and may
  like, voice-comment and text-comment but not post
  ([Seesaw help, navigating as a family member](https://help.seesaw.me/hc/en-gb/articles/203729445)).
  The 2024 update added class icons, themes, folder colours and student profile
  icons ([Seesaw product updates 2024](https://help.seesaw.me/hc/en-us/articles/23426369018253-Seesaw-Product-Updates-2024)).
- The graphic is the child's own work (photo, video, drawing), not decoration. That
  maps directly onto MAM's recorded takes and recital photographs.

### ClassDojo
- Each child has a customisable monster **avatar**
  ([ClassDojo](https://classdojo.com/homeMonsterCustomizer)); teachers award and
  subtract points, and "needs work" points can show as a red negative on the
  avatar ([teacher guide](https://sites.google.com/ochieseeducation.ca/teachertech/classdojo/points-behaviour)).
- Parents see point reports only if the teacher shares them, and teachers choose
  all, positive-only or none ([ClassDojo help, parent controls](https://help.classdojo.com/hc/en-us/articles/41204302339981-Parent-Controls)).
- **Relevance.** The avatar is a useful idea; a public point tally is not (section 6).

### Google Classroom
- Since 2019, **custom illustrations serve as class header images** "to better
  differentiate between a student's classes", with 78 illustrated themes on launch
  ([9to5Google](https://9to5google.com/2019/01/09/google-classroom-material-theme/);
  [Google blog](https://blog.google/products-and-platforms/products/education/new-year-new-classroom/)).
  This is the clearest precedent for one illustration per class or instrument.

### Canvas Student and Canvas Parent
- Parents can **colour-code each child's courses** by subject or by child, and set
  alerts when an assignment or course average falls below a threshold
  ([LISD guide](https://lisd.helpjuice.com/general-tips-for-canvas-observers);
  [Canvas community](https://community.canvaslms.com/docs/DOC-9914)). The App Store
  listing declares "Differentiate Without Color Alone" support
  ([App Store](https://apps.apple.com/us/app/canvas-parent/id1097996698)).
- **Relevance.** A colour per child is a strong guardian pattern, but MAM has
  one palette per page, so the per-child marker should be the child's photo or
  initials plus a name, not a second hue.

### Brightwheel
- A **per-child activity feed**, newest first, filterable by date and type,
  carrying photos, videos, check-in and check-out, and learning activities;
  parents can "like" photos; a daily report arrives by email
  ([Brightwheel help, activity feed](https://intercom.help/brightwheel/en/articles/942392-student-activity-feed)).
  One teacher's review calls the feed "continuous" with no way to separate rooms
  ([App Store reviews](https://apps.apple.com/app/902823296)), a warning against
  an undifferentiated timeline.

### Toddle
- The family app has a **Portfolio card** opening to a grid of the child's posts,
  and a **progress report card** that appears only when the school publishes a
  report, with an email and in-app notice
  ([Toddle help](https://support.toddleapp.com/en/articles/8612371-overview-of-class-portfolio-for-family-members);
  [Toddle help, progress reports](https://support.toddleapp.com/en/articles/9285909-how-can-family-members-view-their-child-s-progress-reports-for-pyp)).
  Evidence from the portfolio feeds the report
  ([Toddle](https://www.toddleapp.com/?p=9637)).
- **Relevance.** This is the "marks only after a panel publishes them" rule,
  shipped by a mainstream product: the report card does not exist for the family
  until it is published.

### Headspace
- Illustration is the brand's centre; Headspace says its warm style and colour
  exist to make difficult subjects feel approachable
  ([Apple, Behind the Design](https://developer.apple.com/news/?id=fkfnhq8u)).
  The core illustration team was reported as two people
  ([Blush interview](https://blush.design/blog/post/headspace-mindfulness-app)),
  and a design-system case study reports ~85% of a design file is tokens and
  components ([Figma](https://www.figma.com/customers/building-a-design-system-that-breathes-with-headspace/)).
  A small team can sustain a recognisable style if the system is strict.

### Simply Piano, Yousician, Flowkey (instrument learning)
- **Simply Piano:** up to three stars per song with a recommended target, progress
  bars, on-screen celebrations ([Simply help](https://piano-help.hellosimply.com/en/articles/7943591-understanding-star-levels);
  [Pianist](https://www.pianistmagazine.com/blogs/reviews/5-reasons-why-the-simply-piano-app-is-the-ideal-learning-tool-for-you/)).
- **Yousician:** a score and stars at the end of every exercise, stars gating
  harder material, a **weekly** streak, per-session goals in stars or minutes, and
  leaderboards in weekly challenges ([Yousician support](https://support.yousician.com/hc/en-us/articles/201558312-How-to-navigate-through-the-main-tabs);
  [StriveCloud](https://strivecloud.io/play/yousician-gamification-playbook)).
- **Flowkey:** a **circle that fills** with course percentage; a scrolling score
  over a keyboard view with loop and slow motion ([App Store](https://apps.apple.com/app/flowkey/id1020357408)).
- **Relevance.** All three score a child's playing automatically, which MAM refuses.
  What carries over is the *container* (a progress ring per course, a weekly
  cadence, a target set by a person), never the machine score.

### Tonara, My Music Staff, Teachworks (studio tools)
- **Tonara** listens, awards points by practice length and consistency, and shows
  studio and global leaderboards ([Soundbrenner](https://www.soundbrenner.com/blogs/articles/tips-to-keep-your-music-students-engaged);
  [The Strad](https://www.thestrad.com/accessories/the-tonara-teaching-and-practice-app/8477.article)).
  Both leaderboards are refused here; parents seeing practice length and days is
  kept.
- **My Music Staff** portal home shows weekly assignments, practice goals, lesson
  notes and resources; students log practice by hand or with a timer
  ([My Music Staff](https://www.mymusicstaff.com/student-portal/)).
- **Teachworks** gives families calendar, lesson history and invoices
  ([Teachworks](https://teachworks.com/features/communication)).
- **Relevance.** These are text-and-table products. MAM's portals already do more
  than they do; they are a floor, not a model.

### Notion, Linear, Stripe (empty states)
- Gallery reviews describe Linear using minimal icons and Notion simple monochrome
  illustrations, with sample templates offered in the empty state
  ([SaaS UI](https://www.saasui.design/empty-state-ui-design);
  [Eleken](https://www.eleken.co/blog-posts/empty-state-ux)). These are
  secondary sources.
- Stripe's own guidance: the title states what is missing; the table supports an
  optional call to action ([Stripe docs](https://docs.stripe.com/stripe-apps/patterns/empty-state)).

### Patterns across the set

| Pattern | Who | Fit for MAM |
|---|---|---|
| Illustration in empty states and milestones, not on every screen | Duolingo, Atlassian, Notion | Yes |
| One illustration per class or subject as an identifier | Google Classroom | Yes, per instrument |
| The child's own work as the image | Seesaw, Toddle, Brightwheel | Yes: takes, recitals |
| Progress ring or bar per course | Flowkey, Simply Piano, Khan mastery icons | Yes |
| Streak and milestone | Duolingo, Yousician (weekly) | Yes, personal only |
| Report visible only once published | Toddle | Already the rule |
| Leaderboards, machine scores of playing, public points | Duolingo leagues, Yousician, Tonara, ClassDojo | **No** |
| Bottom tab bar, 3 to 5 labelled destinations | almost all | Already the rule |

---

## 2. Published guidance on illustration and iconography

### When an illustration earns its place
- **Atlassian:** decide first whether an illustration is necessary; "consider
  icons, copy, or an ambient pattern" first; don't overuse (it raises cognitive
  load); no purely decorative or collage images in product; "illustration should
  work with the message, not replace it". Spot illustrations represent a single
  concept, for empty states, error states and celebrating wins
  ([Atlassian, illustrations](https://atlassian.design/foundations/illustrations)).
  Empty-state copy should be short because people scan
  ([Atlassian, empty state](https://atlassian.design/foundations/content/designing-messages/empty-state)).
- **GOV.UK:** "Avoid using images for unnecessary decoration"; illustrations to
  simplify something complex; flat colour, consistent line widths across a set,
  no shadows or gradients unless they show depth; written content must carry all
  the information ([GOV.UK Design System, images](https://design-system.service.gov.uk/styles/images)).
- **Shopify (Polaris successor):** the graphic is optional; the heading and action
  carry the meaning; one graphic; skip it in dense contexts; distinguish "nothing
  here yet" from "your filter matched nothing"; one primary action
  ([Shopify, empty state](https://shopify.dev/docs/api/app-home/patterns/compositions/empty-state)).
- **SAP Fiori:** illustrations pair with a solution-oriented message, not filler
  ([SAP Fiori, UX illustrations](https://www.sap.com/design-system/fiori-design-web/v1-136/foundations/visual/ux-illustrations)).
- **Intuit QuickBooks:** use sparingly for clarity and context, no text or numbers
  inside illustrations, never mix illustration styles (summarised from
  [design.intuit.com](https://design.intuit.com/quickbooks/brand/design-foundations/illustrations); the page now redirects, so this is from the search extract).
- **Mailchimp's** 2018 system is a deliberately imperfect, hand-drawn style
  (third-party summary, [Standards](https://standards.site/examples/mailchimp)) —
  evidence that a hand-drawn look can carry a product brand.

### Sizes
- **GitLab:** large 288px (promotion), medium 144px (empty and error states),
  small "spot" 72px (banners, tight space), extra small 36px (inside compositions)
  ([GitLab, illustration](https://design.gitlab.com/product-foundations/illustration)).
- **SAP Fiori:** large 320×240, medium 160×160, small 128×128, extra small 45×45
  ([SAP Fiori](https://www.sap.com/design-system/fiori-design-web/v1-136/foundations/visual/ux-illustrations)).
- **Sprout Social:** empty-state content no wider than 400px
  ([Seeds](https://seeds.sproutsocial.com/components/empty-state/usage/)).

### Pictograms are not icons
- **IBM Carbon:** pictograms represent concepts; UI icons perform actions; never
  use a pictogram at icon scale; use pictograms sparingly; they must meet 4.5:1
  contrast; UI icons sit on a 16px artboard (20, 24, 32 allowed), centre-aligned
  with text, monotone ([Carbon pictograms](https://carbondesignsystem.com/elements/pictograms/usage/);
  [IBM pictogram usage](https://www.ibm.com/design/language/iconography/pictograms/usage);
  [Carbon icons](https://carbondesignsystem.com/elements/icons/usage/)). The Carbon
  pages did not load directly; these points are from the search extracts.

### Icons and labels
- **NN/g:** labels should be visible at all times, without hover; most icons have
  no standard meaning, so a text label is necessary ([NN/g, icon usability](https://www.nngroup.com/articles/icon-usability/);
  [video](https://www.nngroup.com/videos/icon-text-labels/)).
- **GOV.UK:** pair icons with visible text, never one icon for two meanings, and
  give an icon beside its label `alt=""` (source above).
- **Material Symbols:** a variable font with fill, weight (100–700), grade and
  optical size (20–48dp) axes; optical size keeps stroke weight consistent as size
  changes ([Google, Material Symbols guide](https://developers.google.com/fonts/docs/material_symbols);
  [Material blog](https://material.io/blog/introducing-symbols)).

### Tab bars
- **Apple HIG:** navigation, not actions; keep it visible; use the appropriate
  number of tabs and avoid overflow; **don't disable or hide a tab when its content
  is empty — explain why instead**; include labels, single words where possible;
  prefer filled symbols for the selected state; reserve badges for critical
  information "so you don't dilute their impact"; aim for five or fewer
  ([Apple HIG, tab bars](https://developer.apple.com/design/human-interface-guidelines/tab-bars)).
- **Android / Material:** a navigation bar holds three to five destinations of
  equal importance ([Android, layout and nav patterns](https://developer.android.com/design/ui/mobile/guides/layout-and-content/layout-and-nav-patterns)).

### Alt text, charts, contrast
- **GOV.UK:** every image has an `alt`, empty for decoration; charts get short alt
  text plus a longer description visible to everyone, with the data available as
  text (source above).
- **W3C:** complex images take a short alt plus a long description, best grouped
  in a `<figure>` with `<figcaption>` ([W3C, complex images](https://www.w3.org/WAI/tutorials/images/complex/)).
- **WCAG 1.4.11:** chart lines, bars and slices that a reader must discern need 3:1
  against adjacent colours; a chart whose values are also printed as labels can be
  treated as not applicable ([W3C, non-text contrast](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast)).
- **Polaris** treats empty-state illustrations as decorative with empty alt
  (search extract of [Polaris empty state](https://polaris.shopify.com/components/layout-and-structure/empty-state)).

### Dark mode
- Atlassian ships light and dark versions of artwork
  ([Atlassian](https://atlassian.design/foundations/illustrations)).
- GitLab warns that strokes may vanish on a dark surface and muted elements read
  much stronger there unless placed on a lighter container; its component adapts
  colour mode automatically ([GitLab](https://design.gitlab.com/product-foundations/illustration),
  search extract).

### Performance and format
- GOV.UK recommends SVG where an image holds essential text, because it stays
  crisp when zoomed (source above).
- Duolingo uses vector curves so one file scales across devices
  ([Duolingo](https://blog.duolingo.com/shape-language-duolingos-art-style/)).
- SVG filters (`feTurbulence`) can generate paper grain, but each octave costs
  computation; keep octaves low ([CSS-Tricks](https://css-tricks.com/?p=335760);
  [Codrops](https://tympanus.net/codrops/2019/02/19/svg-filter-effects-creating-texture-with-feturbulence/);
  [MDN](https://developer.mozilla.org/en-US/docs/Web/SVG/Reference/Element/feTurbulence)).

### Rules extracted
1. An illustration earns its place only where it says something the words cannot:
   an empty state, a first visit, a milestone, an identifier for a class. Not on
   every card.
2. Words carry the meaning; the picture supports it. Decorative images take
   `alt=""`; informative ones take a sentence.
3. Three sizes are enough: spot (~72px), medium (~144–160px), large (~288–320px).
4. One style, consistent line widths, no mixing.
5. Pictograms and icons are different things at different sizes.
6. Every icon has a visible label; one meaning per icon.
7. Charts carry their numbers as text and meet 3:1 where they don't.
8. Plan a dark version; don't rely on automatic inversion.
9. Prefer SVG; keep filter effects cheap.

---

## 3. Turning the pencil sketch into a product system

The academy's sketch is a **hero** style: dense graphite hatching on textured
paper. That is right on a letterhead or a landing page and wrong at 72px, where
hatching turns to grey mush. Duolingo's rule (few shapes, clear silhouettes,
only the detail needed) and GitLab's size tiers point to **one style drawn at
three levels of detail**.

### Three tiers

| Tier | Size | Detail | Where |
|---|---|---|---|
| **Hero** | 288–320px wide | Full hatching, paper texture, hands and instrument | First-visit welcome, recital night, termly report cover, certificate |
| **Empty-state** | 144–160px | Outline plus one or two zones of hatching, no texture | "No lessons this week", "No messages", "Nothing to mark" |
| **Spot** | 72px | Single-weight line, no hatching, one accent fill at most | Instrument identifier on a class card, milestone badge |

Below 72px the system hands over to the **icon set** (section 4). Carbon's rule
that a pictogram must not appear at icon scale applies
([Carbon](https://carbondesignsystem.com/elements/pictograms/usage/)).

### Line weight
- Fix one stroke width per tier in the source file (for example 2px at spot,
  1.5px at medium, variable at hero) and draw on a grid matched to the tier, as
  GOV.UK asks for consistent line widths across a set
  ([GOV.UK](https://design-system.service.gov.uk/styles/images)).
- In SVG, use `vector-effect="non-scaling-stroke"` only where a drawing is scaled
  between tiers; otherwise export each tier at its own size so line weight stays
  true. Presentation attributes on SVG elements are not `style=` attributes and do
  not break the house rule against inline styling.

### Subject library (first commission)
Instruments the academy teaches (piano and keyboard, acoustic guitar, drums and
percussion, violin, voice, and any others on the course list), each played **by
hands**, matching the existing guitar sketch; a music stand with an open score; a
metronome; a calendar page; a certificate with a ribbon; a cluster of notes and a
treble clef; headphones and a phone recording a take; a stage with a single
spotlight for recitals; a teacher's hand pointing at a score (teach-back); an
envelope or message bubble; a wallet or receipt (fees); a door or QR card
(check-in). Duolingo's point about cultural context
([Duolingo](https://blog.duolingo.com/shape-language-duolingos-art-style/))
suggests including West African instruments the academy teaches (for example
talking drum or shekere) if they are on the syllabus. GOV.UK advises avoiding
people or showing a range of people; hands only, as in the existing artwork,
sidesteps that, and Atlassian's spot illustrations "usually do not include any
people" ([Atlassian spot](https://atlassian.design/resources/illustration-library/spot/)).

### Colour
- Graphite on paper, plus **one** accent: the academy orange, applied to one object
  per drawing (the metronome's weight, a single note, the certificate ribbon).
  Atlassian's colourful-for-wins, neutral-for-routine split
  ([Atlassian](https://atlassian.design/foundations/illustrations)) becomes:
  monochrome for empty states and routine screens, the orange accent only on
  milestones and celebrations.
- The accent in the drawing must be the page's own accent token, so a drawing
  never introduces a second palette.
- Illustrations carry no text or numbers ([Intuit](https://design.intuit.com/quickbooks/brand/design-foundations/illustrations)).

### Producing them as SVG
- Draw by hand (pencil or digital), then **vectorise and simplify** per tier. Hatching
  should be drawn as a small number of grouped paths, not thousands of traced
  fragments, or file size climbs.
- Strokes and fills use `currentColor` and one accent class, so the same file
  serves light and dark themes through tokens rather than two copies.
- Paper grain: either a single small tiled raster under the hero tier only, or an
  `feTurbulence` filter with one or two octaves ([CSS-Tricks](https://css-tricks.com/?p=335760)).
  Never on spot or empty-state tiers.
- Ship as files referenced by `<img>` (cached, CSP-friendly) or a sprite; inline
  only where the drawing must take a theme colour.

### Sourcing

| Route | Pros | Cons |
|---|---|---|
| **Commission an illustrator** to extend the existing artwork | Matches the official style; clear ownership by contract | Cost and time; needs a brief and a subject list |
| **Line-art libraries** | Fast | Style will not match graphite hatching; licences vary: Open Peeps is CC0 ([Open Peeps](https://openpeeps.com)); unDraw's own licence allows commercial use but forbids redistributing in packs or building a competing service ([unDraw licence](https://undraw.co/license)) |
| **AI image generation** | Fast drafts | The US Copyright Office concluded in January 2025 that prompts alone do not make the user an author, so purely generated output may not be protectable; human selection, arrangement and modification can be ([US Copyright Office](https://www.copyright.gov/newsnet/2025/1060.html); [Sidley](https://www.sidley.com/en/insights/newsupdates/2025/02/us-copyright-office-issues-report-on-artificial-intelligence-and-copyrightability)). Nigerian law was not researched here. |

Headspace's small in-house team shows a commissioned, strictly governed library is
sustainable ([Blush](https://blush.design/blog/post/headspace-mindfulness-app)).
The recommended route is to commission, with the brief derived from the existing
guitar sketch and the tiers above; AI may be used for internal thumbnails only.

### Dark mode
- Do **not** invert the paper texture: an inverted grey paper becomes a muddy
  near-black with light speckle. Instead drop the texture in dark mode, draw the
  lines in the light ink token, and, where a drawing depends on its pale ground,
  place it on a lighter container as GitLab advises
  ([GitLab](https://design.gitlab.com/product-foundations/illustration)).
- Hatching reads heavier on dark (GitLab's "muted elements appear much stronger");
  reduce hatching opacity in dark mode through a token.
- Check the accent's contrast against both grounds (the portals already measure
  this; the accent-on-ink token inverts).

### Photography
Real class photographs are the academy's strongest asset and are what Seesaw,
Toddle and Brightwheel put in front of families. GOV.UK limits photographs to
"lifelike representation", not abstract concepts or stock
([GOV.UK](https://design-system.service.gov.uk/styles/images)). Use photographs
where they are the child's own record (recital, take, class photo shared with
consent) and the sketch everywhere the subject is a concept. Never mix both in one
card. Media consent and first-name-only rules already govern which photographs a
page may show.

---

## 4. Icon set

All four candidates are open source with permissive licences: Lucide **ISC**,
Phosphor **MIT**, Tabler **MIT**, Material Symbols **Apache-2.0** (each package's
published `license` field). Names below are exact, from the package metadata on
3 December 2026.

| Need | Lucide 1.87.0 | Phosphor 2.1.1 | Tabler 3.55.0 | Material Symbols |
|---|---|---|---|---|
| Metronome | `metronome` | `metronome` | `metronome` | — |
| Music note | `eighth-note`, `eighth-notes`, `half-note`, `sixteenth-notes` | `music-note`, `music-notes` | `music` | `music_note` |
| Clef | `clef-treble`, `clef-bass`, `clef-alto` | — | — | — |
| Piano | `piano`, `keyboard-music` | `piano-keys` | `piano` | `piano` |
| Drum | `drum`, `drumstick` | — | — | — |
| Guitar | `guitar`, `guitar-electric` | `guitar` | `guitar-pick` only | — |
| Voice | `mic-vocal` | `microphone-stage` | `microphone` | `mic` |
| Recording | `audio-lines`, `audio-waveform` | `waveform` | — | `graphic_eq` |
| Repertoire | `list-music`, `file-music` | `playlist` | `playlist` | `queue_music`, `library_music` |
| Certificate | `certificate`, `award`, `medal` | `certificate`, `medal`, `seal-check` | `certificate`, `award`, `medal` | `workspace_premium`, `military_tech` |
| Attendance / check-in | `calendar-check`, `user-check`, `clipboard-check`, `scan-qr-code`, `qr-code` | `calendar-check`, `user-check`, `qr-code`, `scan` | `calendar-check`, `user-check`, `qrcode`, `scan`, `checklist` | `event_available`, `how_to_reg`, `person_check`, `qr_code_scanner`, `fact_check` |
| Streak | `flame` | `fire` | `flame` variants (e.g. `calendar-flame`) | `local_fire_department` |
| Lessons / school | `book-open`, `graduation-cap`, `school` | `book-open`, `graduation-cap`, `student`, `chalkboard-teacher`, `exam` | `book`, `school` | `menu_book`, `school` |
| Fees | `wallet`, `receipt` | `wallet`, `receipt` | `wallet`, `receipt` | `wallet`, `receipt_long` |
| Family | `users` | — | — | `family_restroom`, `child_care` |
| Time | `timer`, `clock`, `hourglass` | `timer` | `clock-*` | `timer` |
| Violin, trumpet, saxophone | — | — | — | — |

Observations:
- **Lucide has the widest music coverage** (metronome, piano, drum, guitar, clefs,
  four note glyphs, vocal mic, waveform) as well as the certificate and attendance
  set. Older `music` names may survive in Lucide only as deprecated files; use the
  names above.
- **No set has violin, trumpet or saxophone.** Those belong in the commissioned
  spot illustrations, which is also the right tier for an instrument identifier.
- **Phosphor** has six weights including duotone and a `student`/`chalkboard-teacher`
  pair, but no drum.
- **Material Symbols** lacks metronome, guitar and drum, and is a variable font;
  font icons are harder to subset and give less per-icon control than SVG.
- **Tabler** is the largest set (5,525) but its music coverage is the thinnest.
- A stroke-based set (Lucide or Tabler) sits naturally next to a line drawing;
  filled glyphs fight hatching.

Use: one set, as an SVG sprite or inline SVG with `currentColor`, sized 20 or 24px
with a visible label every time (NN/g, GOV.UK above). Apple's selected-tab
convention (filled when selected) needs a set with both states; Lucide is
outline-only, so mark the selected tab by the existing indicator and weight
rather than a second glyph, or choose Phosphor (regular and fill weights).

---

## 5. Children, teenagers and parents

### Children (3–12)
- Design for narrow bands: **3–5, 6–8, 9–12**; children notice when a site is
  "for babies" ([NN/g, children's websites](https://www.nngroup.com/articles/childrens-websites-usability-issues/)).
- Young children read tentatively, older ones scan; recommended type 14pt for
  young and 12pt for older children; they skip long instructions; young children
  avoid scrolling and scroll only when the design clearly signals more (same).
- Children like animation and sound (adults usually do not), expect to tap
  pictures and characters, and recognise standard media controls (play, pause,
  volume) from age 3 (same).
- Children cannot tell adverts from content (same) — a reason to keep promotional
  banners out of the student portal.
- Touch targets for young children: **at least 2cm × 2cm**, four times the adult
  1cm; a 5mm close button defeated 7-year-olds; offer a non-drag alternative to
  any drag ([NN/g, physical development](https://www.nngroup.com/articles/children-ux-physical-development/)).

### Teenagers (13–17)
- Teens read less than adults; aim at about a 6th-grade reading level; short
  sentences and chunks; impatient and blame the site; dislike "heavy animations,
  garish colors, and childish styling" and prefer neutral graphics; dislike tiny
  type and clutter; slow loading is a deal-breaker and many use older devices
  ([NN/g, teenagers](https://www.nngroup.com/articles/usability-of-websites-for-teenagers/);
  [NN/g report](https://www.nngroup.com/reports/teenagers-on-the-web/)).
- Implication: one student portal serves a 7-year-old and a 16-year-old, so the
  sketch style (grown-up, not cartoon) is an advantage. Celebration should be
  restrained enough that a teenager is not embarrassed by it.

### Parents
- Parents want a **completion visual**: what is done, what is next
  ([Khan community](https://support.khanacademy.org/hc/fr/community/posts/360062531571/comments/4420586812429)).
- They want a per-child view and the child's actual work (Seesaw, Toddle,
  Brightwheel above), and published reports with a notification (Toddle).
- They act on thresholds and alerts rather than raw data (Canvas Parent above).

### Accessibility points specific to graphics and charts
- Target size: WCAG 2.5.8 requires 24×24 CSS px; 2.5.5 sets 44×44
  ([W3C, target size](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html)).
  The portals' 44px floor already exceeds the minimum; NN/g's 2cm for young
  children argues for larger primary actions on the student Home and Train screens.
- Charts: text alternative plus visible values; 3:1 for marks the reader must
  discern; never colour alone (W3C and GOV.UK above; Canvas's "Differentiate
  Without Color Alone").
- Motion: WCAG 2.3.3 Animation from Interactions and the `prefers-reduced-motion`
  technique ([W3C, animation from interactions](https://www.w3.org/WAI/WCAG22/Understanding/animation-from-interactions.html);
  [W3C C39](https://www.w3.org/WAI/WCAG22/Techniques/css/C39)).

---

## 6. Constraints, and how the findings sit against them

| House rule | What the research offers | Verdict |
|---|---|---|
| No cohort ranking or leaderboard of children | Duolingo leagues, Yousician challenges, Tonara studio and global boards, ClassDojo points | Exclude every one. Keep personal streak, personal best, a milestone. |
| No automatic score of a child's playing | Simply Piano stars, Yousician score, Flowkey listening, Tonara "AI" | Exclude. Keep the progress *container* (ring, path), filled by lessons completed and a teacher's published judgement. |
| Marks only after a panel publishes them | Toddle shows a report only once published | Adopt Toddle's pattern: the report card is an illustrated "not yet published" state until it is. |
| No inline style attributes | Progress rings and bars are often drawn with inline widths | Draw rings with SVG `stroke-dasharray` set by a class per whole percent, like the existing `[data-pct]` bar table, or by SVG presentation attributes. No `style=`, from markup or script. |
| No emoji icons | Duolingo and others use emoji in copy | Use the icon set and spot illustrations; never a Unicode or emoji glyph. |
| Guardian sees practice as progress, not the log | Tonara and My Music Staff show logs to parents | Show minutes, streak and days as a week strip and one figure, not rows. |
| Motion marks change and respects reduced motion | Duolingo animates milestones; kids like animation, teens dislike heavy animation | Animate only a new milestone, once per device; nothing on load; under reduced motion, no movement. |
| 16px form controls | — | Unaffected by graphics. |
| One palette per page | Canvas colour-per-child; Google Classroom 78 themes | One accent only. Distinguish children and classes by photo, initials and illustration, not hue. |

---

## Recommendations

1. **Commission one illustration library in three tiers** (hero 288–320px,
   empty-state 144–160px, spot 72px), extending the existing guitar sketch; no
   hatching below 144px. ([GitLab](https://design.gitlab.com/product-foundations/illustration); [SAP Fiori](https://www.sap.com/design-system/fiori-design-web/v1-136/foundations/visual/ux-illustrations); [Duolingo](https://blog.duolingo.com/shape-language-duolingos-art-style/))
2. **Illustrate only empty states, first visits, milestones and class identifiers**;
   words always carry the meaning. ([Atlassian](https://atlassian.design/foundations/illustrations); [GOV.UK](https://design-system.service.gov.uk/styles/images); [Shopify](https://shopify.dev/docs/api/app-home/patterns/compositions/empty-state))
3. **Graphite plus one accent**, the page's own orange token, on one object per
   drawing; monochrome for routine, accent for wins. ([Atlassian](https://atlassian.design/foundations/illustrations))
4. **Hands, not faces**, in the subject library; include the instruments actually
   taught, with violin, brass and West African instruments as spot drawings
   because no icon set has them. ([GOV.UK](https://design-system.service.gov.uk/styles/images); section 4)
5. **Ship SVG with `currentColor`**, paper texture only on the hero tier, dropped
   (not inverted) in dark mode, hatching lightened by token.
   ([GitLab](https://design.gitlab.com/product-foundations/illustration); [CSS-Tricks](https://css-tricks.com/?p=335760))
6. **Adopt Lucide** as the single icon set (widest music and attendance coverage,
   ISC licence), 20–24px, as an SVG sprite. (section 4)
7. **Every icon has a visible label; one meaning per icon**; icons beside labels
   take `alt=""`/`aria-hidden`. ([NN/g](https://www.nngroup.com/articles/icon-usability/); [GOV.UK](https://design-system.service.gov.uk/styles/images))
8. **Keep the bottom bar at five labelled destinations, never hide an empty tab**,
   and use badges only for something that needs action. ([Apple HIG](https://developer.apple.com/design/human-interface-guidelines/tab-bars); [Android](https://developer.android.com/design/ui/mobile/guides/layout-and-content/layout-and-nav-patterns))
9. **A progress ring per course** filled by lessons completed and published
   outcomes, plus Khan-style named stages, never a machine score of playing.
   ([Flowkey](https://apps.apple.com/app/flowkey/id1020357408); [Khan Academy](https://support.khanacademy.org/hc/en-us/articles/38554738905997-What-teacher-reports-are-available-on-Khan-Academy-Reimagined))
10. **A personal streak with recovery and a weekly view**, celebrated at milestones
    only, never ranked against classmates. ([Duolingo](https://blog.duolingo.com/streak-milestone-design-animation); [Smashing](https://smashingmagazine.com/2026/02/designing-streak-system-ux-psychology/); [Yousician](https://support.yousician.com/hc/en-us/articles/201558312-How-to-navigate-through-the-main-tabs))
11. **Guardian Home as a per-child card with the child's photo**, a week strip of
    practice days and minutes, and the next class, then a feed of the child's own
    takes and recital photos within consent. ([Seesaw](https://help.seesaw.me/hc/en-gb/articles/203729445); [Brightwheel](https://intercom.help/brightwheel/en/articles/942392-student-activity-feed); [Toddle](https://support.toddleapp.com/en/articles/8612371-overview-of-class-portfolio-for-family-members))
12. **Termly report as an illustrated "not yet published" state** until ratified,
    with a notification on release. ([Toddle](https://support.toddleapp.com/en/articles/9285909-how-can-family-members-view-their-child-s-progress-reports-for-pyp))
13. **Charts show their numbers as text**, meet 3:1, and never rely on colour.
    ([W3C 1.4.11](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast); [W3C complex images](https://www.w3.org/WAI/tutorials/images/complex/))
14. **Design the student portal for 6–17**: large primary targets on Home and Train
    (towards 2cm), short sentences, restrained celebration that a teenager will not
    find childish. ([NN/g children](https://www.nngroup.com/articles/childrens-websites-usability-issues/); [NN/g physical](https://www.nngroup.com/articles/children-ux-physical-development/); [NN/g teens](https://www.nngroup.com/articles/usability-of-websites-for-teenagers/))
15. **Commission rather than generate**; if AI drafts are used, keep them internal,
    because purely prompted output may not be protectable.
    ([US Copyright Office](https://www.copyright.gov/newsnet/2025/1060.html))
