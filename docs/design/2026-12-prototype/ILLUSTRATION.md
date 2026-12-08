# Illustration: where it goes, and the pictures to commission

The first pass put a pencil line drawing of an instrument into every hero. On a
dark panel it was turned negative with `filter: invert(1)`, which turned the
amber into brown. It also squeezed the class's checks into a narrow column and
told a teacher nothing. In the children's portal the same drawings were faded
to 55% behind a play button (they looked like a broken video), cropped behind
the "Bring" card (on a phone they covered its heading), and dropped beside the
practice timer and the child's name where they added nothing.

## What the research says

- **Decoration is ignored on task screens.** In NN/g's eyetracking studies,
  people look at images that carry information and skip decorative ones.
  On pages where images were mainly decorative, they quickly learned to skip
  them and read the text instead.
  [NN/g, *Not all images are the same*](https://www.nngroup.com/articles/photos-as-web-content/) ·
  [NN/g, zigzag layout](https://nngroup.com/articles/zigzag-page-layout)
- **Design systems limit illustration to a few jobs**: empty states, onboarding,
  and moments. They never use it for data, statuses or warnings, and never
  "solely for decoration". Every illustration comes with a message.
  [SAP Fiori, UX illustrations](https://www.sap.com/design-system/fiori-design-web/v1-136/foundations/visual/ux-illustrations) ·
  [SAP Fiori, illustrated message](https://www.sap.com/design-system/fiori-design-web/v1-154/ui-elements/illustrated-message-web-component/usage) ·
  [Atlassian, illustrations](https://atlassian.design/foundations/illustrations)
- **Fixed sizes and one style.** Each tier has a fixed size: SAP's spot is 128px and its dialog 160px; Atlassian's spot heroes are 600px.
  Art is not scaled arbitrarily, and the team agrees one style.
  [SAP Fiori](https://www.sap.com/design-system/fiori-design-web/v1-120/foundations/visual/ux-illustrations) ·
  [Atlassian spot heroes](https://atlassian.design/resources/illustration-library/spot-heroes/) ·
  [Shopify on illustration style](https://www.shopify.com/partners/blog/digital-illustration) ·
  [Toast, spot vs hero](https://brand.toasttab.com/brand-elements/illustrations)
- **Light and dark come from the artwork, not a CSS filter.** GitLab puts
  objects on solid-filled containers so the same art works on both.
  [GitLab, illustration](https://design.gitlab.com/product-foundations/illustration)

## The rules here

1. **Adult work screens carry no illustration.** That covers the instructor, student (9+),
   family and admin screens. The space goes to the next class, its checks and the jobs.
2. **The children's portal (5–8) has three jobs for art, and only three:**
   `welcome` (the Home hero), `journey` (beside the levels) and `celebrate`
   (the "5 days this month!" moment). Each slot shows the child's own instrument.
3. **An illustration is never recoloured, faded, cropped, overlapped or placed behind
   content.** It sits on its own ground at a fixed size: hero 360px wide, spot 160px wide,
   both 4:3. It is `aria-hidden` because the words beside it say the same thing.
   Low-data mode hides it.
4. **A picture is never a fake control.** A lesson's play button shows either a real
   video poster or no picture at all.

## Files

`assets/ill/<slot>-<instrument>.webp`, at 1440×1080 (4:3), with a transparent or cream
`#FFF6E6` background. Each file is under 80 KB.
`<instrument>` is one of `drums`, `piano`, `guitar`, `mic` (voice), `notes` (violin),
`metronome` (theory). Until a file exists, `kIll()` falls back to the line drawing in
`assets/draw-*.svg`. Dropping a file in place makes it live with no code change.

That is 18 pictures: 3 slots × 6 instruments.

## Prompts

Paste the **style block** at the start of each prompt.

### Style block (every image)

> Flat editorial illustration for a children's music academy app in Lagos, Nigeria.
> Simple rounded shapes with a soft grain texture, no outlines thicker than 3px,
> no gradients except gentle shading. A limited palette, only: deep warm brown
> #211A13, amber #F2A93B, soft amber #F7C97A, cream #FFF6E6, warm grey #E6E2DC,
> leaf green #2E7D5B. Light from the top left. Children are Black Nigerian kids
> aged 5–8, with natural hair (cornrows, puffs, short coils), in everyday clothes, not
> school uniform. Friendly and calm, not hyper or cartoonish, and no exaggerated
> features. Composition centred with generous empty space around it, so it reads
> at 160px wide. Transparent background. 4:3 landscape. No text, letters, numbers,
> logos or watermarks. No music notation with readable notes. Not photorealistic,
> not 3D, not anime.

### `welcome-*`: Home, "Hello, Femi"

The child is pleased to be here and ready to play. One child, one instrument, mid-motion.

- `welcome-drums`: A small boy sits at a child-sized snare drum, sticks raised and
  smiling as if about to play the first beat. The drum is amber with a cream head.
- `welcome-piano`: A girl at a small upright piano, hands hovering over the keys and
  feet not quite reaching the floor. She looks pleased.
- `welcome-guitar`: A child holding a small classical guitar across the lap, one hand on
  the neck, strumming. The guitar body is amber.
- `welcome-mic`: A child singing with one hand on the chest and eyes closed happily.
  Three soft cream sound-curves rise from the mouth. No microphone stand.
- `welcome-notes`: A child holding a small violin under the chin, bow resting on
  the strings, standing straight.
- `welcome-metronome`: A child sitting cross-legged, tapping a beat on the knee beside a
  wooden metronome with an amber pendulum mid-swing.

### `journey-*`: beside "My drums journey"

A path that goes somewhere, with the child partway along it. It must not suggest a race
or other children ahead, because the page says "Nobody else is on it."

- `journey-drums` (and the same idea for each instrument): A gentle winding path of
  five round stepping stones across a cream ground. The child walks on the third stone,
  carrying a small drum. The first two stones have a soft green tick shape, and the
  last stone glows amber. No other people.
- For the other five, swap what the child carries: `journey-piano` (a small
  keyboard under the arm), `journey-guitar` (a guitar on the back), `journey-mic` (singing
  as they walk, with sound-curves), `journey-notes` (a violin case), `journey-metronome`
  (a metronome held in both hands).

### `celebrate-*`: the "5 days this month!" moment

A quiet, proud celebration. Nothing flashy, because the moment also appears for children
who see it often.

- `celebrate-drums` (and the same for each instrument): The child holds the instrument up
  with both hands, smiling. A few amber and green paper confetti shapes and two small
  stars sit around them. A small amber ribbon rosette is pinned on the chest.
- For the other five, the child holds their own instrument: a small keyboard, a guitar,
  a hand over the heart while singing, a violin and bow, or a metronome.

### Check each picture before it goes in

- [ ] Only the six palette colours appear, with no pure black and no pure white.
- [ ] It reads at 160px wide: one subject and a clear silhouette.
- [ ] It contains no text, logo or readable notation.
- [ ] The background is transparent, or flat cream #FFF6E6.
- [ ] It is exported at 1440×1080 WebP, quality about 80, under 80 KB.
- [ ] The child looks like a child of 5–8, and is not a real or recognisable person.
