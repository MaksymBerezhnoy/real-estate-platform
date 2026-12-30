# 1007 Photo story

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #177 (the block, its data and the hero pattern), #167 (the home page layout around
  the hero); `docs/project-plan.md`, technology table, row "WebGL2" and the screen table, row of
  the home page; `docs/prototype/Main.dc.html` (the static hero that the block replaces)
- Related:
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0004 Theme design system](0004-theme-design-system.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [1002 Property search form](1002-property-search-form.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)

---

## Summary

`mbre/photo-story` is the hero of the home page. It keeps one photo of Kyiv behind its content.
On the first screen the visitor sees the photo under a dark layer, the page title and the search
form. While the visitor scrolls, a scene drawn over the photo turns it into a line drawing, drops
dots on ten roofs, builds the city back, brings the evening and ends with links to the districts
that the photo shows. Three short texts wait on the screen while their pictures pass.

The scene is drawn with WebGL 2 and hand-written GLSL shaders, without a library. Its data (a
small map image and a binary file of lines and windows) is made from the photo by a script and
is loaded only after the first action of the visitor. Wherever the scene cannot or should not
run, the block is the photo with the first text and nothing else.

The block lives in the plugin (`web/app/plugins/mb-real-estate/blocks/photo-story`). The photo,
the scene data, the places and the texts come from the theme pattern
`web/app/themes/mb-real-estate-theme/patterns/hero.php`. The page composition belongs to
[0005](0005-site-pages-and-templates.md).

---

## Goals

- The first screen stays an ordinary photo with a heading and a search form: the scene costs
  nothing until the visitor acts.
- The scroll position alone decides what the scene shows; a text of any height meets its
  picture.
- The last picture leads to the catalog of the districts on the photo.
- A visitor without JavaScript, without WebGL 2, with `prefers-reduced-motion`, with a failed
  file or a lost WebGL context gets the photo with the first text, with no empty room.
- The keyboard reaches the district links after the search form.

## Non-goals

- No general-purpose block. The scene belongs to one photo: the roofs, the roads, the outlines
  and the places are points of `hero-kyiv-podil.webp`. Another photo needs its own data.
- No editor controls for the photo, the places or the timing. The block is hidden from the
  inserter (`supports.inserter: false`); only the theme pattern adds it.
- No animation library, no video, no Interactivity API store: a plain script module.
- No styles for right-to-left languages (the site has none).
- No fourth moment of the scene: a text after the third meets the last picture.

---

## User-facing behavior

### What the visitor sees

The scene is one timeline from 0 to 1 over the height of the block
(`blocks/photo-story/timeline.mjs`, `getState()`):

| Share of the way | What happens |
| --- | --- |
| 0 to 0.17 | The dark layer over the photo lifts (opacity 0.6 to 0) |
| 0.07 to 0.25 | The photo becomes a line drawing on dark paper with a faint grid |
| 0.18 to 0.29 | A dot falls on each of ten roofs, one after another, and sends rings |
| 0.37 to 0.63 | The city is built back, block by block, the nearest first |
| 0.57 to 0.75 | The names of places are shown (River Station, Poshtova Square, Havanskyi Bridge) |
| 0.66 to 0.87 | The evening comes: the picture darkens, windows light up, cars move on two roads |
| above 0.84 | The district links are shown (Podilskyi, Obolonskyi) |

- The three texts of the pattern are halfway through their wait at 0.27, 0.55 and 0.83. A step
  is 175svh tall (140svh up to 599 px wide) and its text is held on the screen while the step
  passes; the last picture has 60svh of room after the last text (75svh up to 599 px).
- The visible part of the photo moves and zooms slightly along the way (two camera paths: one
  for screens wider than tall, one for taller screens). At 0 it is exactly the part that
  `object-fit: cover` shows, so the scene replaces the photo unnoticed.
- A mouse moves near things more than far ones (a small parallax). Touch and pen do not.
- A label stands to the right of its point, or to the left where the picture ends. A label that
  fits neither side, or whose point is less than 90 px from the top of the screen, is not shown.
- A district link opens the catalog filtered by that district, in the language of the page.

### Phone variant

- A screen taller than wide shows a narrower part of the photo. The point of Obolonskyi is
  outside it, so only the Podilskyi link is shown. A phone on its side also shows one link: the
  second point is too close to the top edge for its label.
- Up to 599 px wide the text waits in the lower part of the screen (the holder starts at 20svh
  and ends 6svh above the bottom), so it stands under what it is about.
- The texts pass over the links; a text takes its own clicks and the room beside it lets clicks
  through to the links.

### Without the scene

The block is the photo under its dark layer with the first text (the heading, the paragraph and
the search form). The other texts and the places are not displayed, and the block is as tall as
its first text. This is what the visitor gets:

- without JavaScript;
- in a browser that does not know the `scripting` media feature (Safari before 17, Chrome before
  120): the styles that give the scene its room are skipped, and the script does not start;
- with `prefers-reduced-motion: reduce`, before the page is opened or changed while it is open
  (the scene gives way to the photo, and comes back when motion is allowed again);
- without WebGL 2, when a scene file does not load or a shader does not link;
- after the browser takes the WebGL context away (for good: the scene does not restart).

---

## Data model

### Block attributes (`blocks/photo-story/block.json`)

| Attribute | Type | Default | Meaning |
| --- | --- | --- | --- |
| `align` | string | `full` | Only `full` is supported |
| `photo` | string | `""` | URL of the photo, 1920 x 1280 px. Empty: the block prints nothing |
| `map` | string | `""` | URL of the map image of the scene |
| `lines` | string | `""` | URL of the binary file with lines and lights |
| `places` | array | `[]` | Points of the photo with a text, see below |

Supports: `align: [ "full" ]`, `anchor: true`, `html: false`, `inserter: false`. No block
context is used or provided. The attributes are stored in the block comment; the saved content
is only the inner blocks (`save` returns `<InnerBlocks.Content />`).

A place is an object:

| Key | Type | Meaning |
| --- | --- | --- |
| `x`, `y` | integer | The point, in pixels of the 1920 x 1280 photo |
| `text` | string | The name shown in the label |
| `note` | string, optional | A second line of the label (the pattern uses "View properties") |
| `url` | string, optional | With it the place is a link shown on the last picture; without it a name shown in the middle of the story |

The photo size 1920 x 1280 is fixed in `render.php` (the `width` and `height` of the image), in
`scene.js` (`PHOTO`) and in the shaders. A photo of another size breaks the scene.

### Inner blocks (contract with the pattern)

The block finds its texts by classes that the pattern puts on core Group blocks:

| Class | Where | Meaning |
| --- | --- | --- |
| `mbre-photo-story__first` | first inner block | The first screen: heading, paragraph, `mbre/property-search` |
| `mbre-photo-story__step` and `photo_story_step__js` | each next inner block | One step; its first child is the holder that sticks to the screen |
| `mbre-photo-story__panel` | inside a step | The white panel with the text; takes its own clicks, at most 420 px wide |

The pattern has three steps. The only `h1` is in the first screen; the step titles are
paragraphs.

### Scene data files (theme, `assets/images/`)

| File | Size | Format |
| --- | --- | --- |
| `hero-kyiv-podil.webp` | 197,536 bytes | The photo, 1920 x 1280, WebP quality 70 |
| `hero-kyiv-podil-map.webp` | 15,122 bytes | 480 x 320 WebP. Red: the time a point is built. Green: depth (0 far, 1 near). Blue: water. Six-bit values |
| `hero-kyiv-podil-lines.bin` | 46,940 bytes | Little-endian `uint16`: the number of lines, the number of lights, then four numbers per line (`x0, y0, x1, y1`) and four per light (`x, y, width, height`), in photo pixels multiplied by 32 |

Both data files are made from the photo by `bin/build-hero-story.py` (Python with
`opencv-python` and `numpy`, run by hand, not in CI; the results are committed):

```bash
python3 bin/build-hero-story.py hero-kyiv-podil.webp .
```

The script detects straight line segments at two scales, the skyline, the water and the sky. It
also holds hand-drawn outlines of eleven objects of the photo (with the order they are built in)
and of the tree line, and picks up to about 460 windows. The source, author and license of the
photo and of the files made from it are recorded in
`web/app/themes/mb-real-estate-theme/assets/images/README.md`.

In `scene.js` three more sets of points belong to this photo: `HOMES` (ten roofs), `ROADS` (two
roads with 24 and 10 cars) and the camera paths in `timeline.mjs` (`WIDE`, `NARROW`).

---

## Server-side contract

Rendering: `blocks/photo-story/render.php`. The block is registered with all built blocks by
`MB\RealEstate\Blocks\BlockRegistrar` (`src/Blocks/BlockRegistrar.php`).

- With an empty `photo` the block prints nothing.
- The wrapper has the classes `mbre-photo-story` and `photo_story__js`. Only when both `map` and
  `lines` are set it also has the class `has-scene` and the attributes `data-mbre-map` and
  `data-mbre-lines` (escaped URLs). Without them the block is the static photo.
- Order of the markup: the stage (the photo and the canvas), the inner blocks, then the places.
  The places lie over the picture but come after the texts in the document, so the Tab key goes
  from the search form to the district links.
- The photo: `<img>` with `alt=""`, `width="1920"`, `height="1280"`, `fetchpriority="high"` and
  no `loading` attribute. The canvas has `aria-hidden="true"`.
- A place with `url` is `<a href>` with the class `mbre-photo-story__place--link`; a place
  without it is `<span aria-hidden="true">`. Both carry `data-mbre-x` and `data-mbre-y`
  (integers). `text` and `note` are escaped with `esc_html()`, addresses with `esc_url()`.

Interface to the theme pattern (`patterns/hero.php`, owned by
[0005](0005-site-pages-and-templates.md)): the pattern passes the asset URLs with
`get_theme_file_uri()`, the three names, and one link per district that exists. District links
come from `mbre_term_links( 'mbre_location', ... )`: the address of the district in the catalog,
for the term of the current language ([0003](0003-languages-and-translations.md)). A district
without a term gets no place.

---

## Admin area/Editor contract

- `blocks/photo-story/edit.js`: the editor shows the photo and the inner blocks one under
  another (class `is-in-editor`), because the scene needs a page that scrolls. The steps are
  visible there. There are no inspector controls and no toolbar controls.
- `blocks/photo-story/index.js`: `save` returns the inner blocks only.
- The block cannot be inserted by hand. Its attributes are written by the pattern.
- The editor does not load the view script.

---

## Frontend/runtime contract

### Assets

| Asset | When it loads |
| --- | --- |
| `style-index.css` (`style` of `block.json`) | Front end and editor, with the block |
| `view.js` (`viewScriptModule`), bundles `scene.js`, `shaders.js`, `timeline.mjs` | Front end, as a script module, only on a page that has the block |
| The map image and the lines file | Requested by `scene.js` after the first action of the visitor |

The built `view.js` is about 13 KB (about 6 KB compressed), measured on a local production
build. It has no dependencies.

### JavaScript hook classes

| Class | Element |
| --- | --- |
| `photo_story__js` | The block wrapper (the script needs `[data-mbre-map]` on it) |
| `photo_story_stage__js` | The stage that holds the photo and the canvas |
| `photo_story_photo__js` | The photo |
| `photo_story_scene__js` | The canvas |
| `photo_story_step__js` | A step (set by the pattern) |
| `photo_story_place__js` | A place |

State classes written by the script: `is-running` (the canvas is visible), `is-static` (the
scene is off for good and its room is taken away), and on a place `is-visible` and `is-flipped`
(the label stands left of its point). The script writes the custom property `--mbre-dim` on the
stage (opacity of the dark layer, default 0.6) and `transform` on each place.

### Start (`blocks/photo-story/view.js`)

- The script handles the first `.photo_story__js[data-mbre-map]` of the page.
- When the page opens at the top, the scene waits for the first `scroll`, `pointermove`,
  `touchstart` or `keydown` on `window` (passive listeners). When the page opens scrolled
  (`window.scrollY > 0`), it starts at once.
- The scene starts only when the computed `position` of the stage is `sticky`. The styles give
  that only inside `@media (scripting: enabled) and (prefers-reduced-motion: no-preference)`,
  so the room of the scene is there from the first paint and nothing moves when the script
  starts.
- A change of `prefers-reduced-motion` to `no-preference` starts a scene that has not started.
- Any error of `startScene()` adds `is-static`: the block stays the photo with the first text.

### Scene (`blocks/photo-story/scene.js`, `shaders.js`)

- `canvas.getContext( 'webgl2', { alpha: false } )`; no context means an error.
- Loads the map image and the lines file and decodes the photo in parallel. The lines file is
  read with `fetch()`; a response that is not OK is an error.
- Four shader programs: the picture, the lines, the home dots and the lights (windows and
  cars). Lines, dots and lights are instanced four-point strips.
- Progress: `getStop()` gives the scroll position at which each text is halfway through its
  wait, measured from the page; `getProgress()` maps the scroll position between those stops to
  the moments 0.27, 0.55, 0.83 and 1. The scene never goes back while the page goes forward.
- The drawn progress follows the scroll with a short smoothing, which hides the steps of a
  mouse wheel.

### Performance rules

- One `requestAnimationFrame` loop, and none while the stage is out of sight
  (`IntersectionObserver`), while reduced motion is on or after the context is lost.
- The canvas has at most 2,600,000 pixels and a pixel density of at most 2.
- Every 40 frames: when more than 24 of them took longer than 26 ms and the quality is above
  0.5, the canvas gets 20 percent fewer pixels per side.
- A `ResizeObserver` on the stage recomputes the size and the stops.
- Scroll and pointer listeners are passive; the scroll position is read inside the frame loop.

### Accessibility

- The photo is decorative (`alt=""`), the canvas is hidden from assistive technology.
- Place names are `aria-hidden` spans; district links are real links whose name is the district
  and the note. Hidden links have `visibility: hidden`, so they are not keyboard stops until the
  last picture shows them.
- A focused link shows a 3 px outline in the accent color around its label.
- With reduced motion there is no scene and no scroll-driven change at all.

### No-JS fallback

Without scripts the `scripting: enabled` media query does not match: the stage is the photo
behind the first text, the steps and the places are `display: none`.

---

## Performance considerations

- The first screen is the photo alone (`fetchpriority="high"`, under 200,000 bytes, asserted by
  a test). The scene files (about 62 KB together) are not requested until the visitor acts, so
  a Lighthouse run, which does not scroll, measures the page without them.
- Lighthouse CI limits of the home page (`tests/lighthouse/lighthouserc.cjs`): LCP 4800 ms
  (measured 4.1 s on the CI site), images 460 KB (measured 430 KB: the hero photo and three
  district photos), scripts 90 KB for every page, layout shift 0.05.
- The pull request that added the block records no before and after numbers. A comparison made
  during development showed the LCP of the home page no worse with the block; it was not
  repeated for this spec (not verified).

---

## Known limits and open decisions

Accepted limits:

- One district link on a screen taller than wide (Podilskyi only), and on a phone on its side.
  Decision of the owner (2026-12-27): fine for now. Showing both there changes the design.
- The scene belongs to one photo. Replacing the photo means new data files, new `HOMES`, `ROADS`
  and camera paths, new outlines in `bin/build-hero-story.py` and new place points in the
  pattern.
- The scene has moments for three texts. A fourth text meets the last picture.
- No styles for right-to-left languages: labels are placed from the left edge.
- The name of the bridge at the right edge is visible only for a short part of the way, because
  its point enters the picture late.
- After a lost WebGL context the story is the photo until the page is reloaded.
- The shaders hold three colors as numbers (navy, silver, yellow), copies of the theme palette.
  The rule "colors only from `theme.json`" cannot reach GLSL; a palette change needs an edit of
  `shaders.js`.
- `bin/build-hero-story.py` runs by hand and its OpenCV version is not recorded, so a rebuild
  may not be byte-identical.

Gaps against the plan and the prototype:

- The prototype hero is a static photo with the heading and the search. The scene was added
  later; the plan was updated in the same pull request (a new technology row for WebGL 2 and
  the home page row), as a change of technology requires.

Never verified:

- The editor view of the block (the photo with the texts under it).
- Real old browsers, real phones, a lost context on iOS, a screen reader.
- Tests of the scene are skipped in a browser without WebGL 2 outside CI; in CI they fail
  instead, because both browsers there have it.

Open decisions:

- Whether a narrow screen should show both district links (a design change, left for a
  separate decision when the block was added).

---

## Acceptance criteria

- [x] The block is not offered in the inserter
  (`web/app/plugins/mb-real-estate/tests/Unit/Blocks/PhotoStoryBlockTest.php`)
- [x] The hero photo is the first image of the home page, has an empty `alt`,
  `fetchpriority="high"`, no `loading` attribute and weighs less than 200,000 bytes
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The hero has the only `h1` of the pattern and the search form, in the language of the
  request (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The hero links to the catalog of Podilskyi and Obolonskyi
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The scene files are not requested before the first action of the visitor and are requested
  after a scroll (`tests/e2e/story.spec.js`)
- [x] On a page that opens scrolled the scene starts without an action (`tests/e2e/story.spec.js`)
- [x] The first step text stands still in full sight for at least half a screen of scrolling, on
  a phone and on a desktop (`tests/e2e/story.spec.js`)
- [x] On the last picture each visible district link opens its catalog: both on a desktop, one
  on a phone (`tests/e2e/story.spec.js`)
- [x] The Tab key goes from the search form to the district links of the last picture
  (`tests/e2e/story.spec.js`)
- [x] On a phone the last text takes its own clicks (`tests/e2e/story.spec.js`)
- [x] A place at the right edge of the picture shows its name inside the screen
  (`tests/e2e/story.spec.js`)
- [x] Without JavaScript the story is the photo under its dark layer with the first text, and is
  as tall as that text (`tests/e2e/story.spec.js`)
- [x] The same holds without WebGL 2, when the lines file answers 404, in a browser without the
  `scripting` media feature and with `prefers-reduced-motion: reduce`, and no scene file is
  requested in the last two cases (`tests/e2e/story.spec.js`)
- [x] After a lost WebGL context the story is the photo again and stays so when it comes back
  into sight (`tests/e2e/story.spec.js`)
- [x] The scene gives way to the photo when reduced motion is turned on while the page is open,
  comes back when it is turned off, and starts for a visitor who allows motion later
  (`tests/e2e/story.spec.js`)
- [x] At progress 0 the scene shows the same part of the photo as `object-fit: cover`, with the
  dark layer at 0.6 and no stage started; at 1 every stage is complete and the links are shown
  (`web/app/plugins/mb-real-estate/blocks/photo-story/timeline.test.mjs`)
- [x] The visible part never leaves the photo for any screen ratio
  (`web/app/plugins/mb-real-estate/blocks/photo-story/timeline.test.mjs`)
- [x] A text halfway through its wait meets its moment (0.27, 0.55, 0.83), a text without a
  moment meets the last picture, and the progress never decreases while the page goes forward
  (`web/app/plugins/mb-real-estate/blocks/photo-story/timeline.test.mjs`)
- [x] Every `smoothstep` between two numbers in the shaders has the lower edge first
  (`web/app/plugins/mb-real-estate/blocks/photo-story/shaders.test.mjs`)
- [x] On a phone the home page is shorter than 4500 px when only the first screen of the story
  is counted, and has no side scroll (`tests/e2e/home-layout.spec.js`)
- [ ] With an empty `photo` the block prints nothing (no automated test)
- [ ] Without `map` or `lines` the wrapper has no `has-scene` class and no data attributes
  (no automated test)
- [ ] A place without `url` is an `aria-hidden` span and a place with `url` is a link
  (no automated test of the markup; the links are covered in the browser)
- [ ] The canvas never has more than 2,600,000 pixels and loses quality on a slow device
  (no automated test)
- [ ] The frame loop stops while the stage is out of sight (no automated test)
- [ ] The data files are what `bin/build-hero-story.py` produces from the photo
  (no automated test; the script runs by hand)
