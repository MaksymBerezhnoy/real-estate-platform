# 1003 Property gallery

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #68, #81, #85, #94, #110, #128, #168, #170, #174; plan section on design (row
  of the property page); prototype `docs/prototype/Property.dc.html` (the photo mosaic)
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0104 Property media](0104-property-media.md)
  - [1000 Property card](1000-property-card.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

`mbre/property-gallery` is a dynamic block that shows the photos of one property. The server
prints a mosaic of at most five photos, each one a link to its full file. With JavaScript a click
on a tile opens a full-screen photo viewer with every photo of the property. The property comes
from the block context (`postId`), so the block has no setting that names a property.

The block stands at the top of the property page template, right under the breadcrumbs (see
[0005](0005-site-pages-and-templates.md)). The list of photos and their order come from
`MB\RealEstate\Media\PropertyPhotos` (see [0104](0104-property-media.md)); the badge over the
first photo comes from the card rules (see [1000](1000-property-card.md)).

Registration: the block is built by `@wordpress/scripts` from
`web/app/plugins/mb-real-estate/blocks/property-gallery` into `build/property-gallery`, and
`MB\RealEstate\Blocks\BlockRegistrar` registers every built directory that has a `block.json` on
`init`. The mechanism is described in [0001](0001-platform-overview.md).

---

## Goals

- Show the photos of a property at the top of its page without a layout shift and with the first
  photo as the largest contentful paint.
- Let a visitor look through every photo in a viewer with a mouse, a keyboard or a touch on the
  buttons.
- Work without JavaScript: every tile is an ordinary link to the full photo.
- Print only the photos of the mosaic into the page; the browser loads a photo of the viewer only
  when the viewer needs it.
- Show the same number of photos that the card of the property shows.
- Never reveal photos of a property that the visitor may not see.

## Non-goals

- No swipe gestures in the viewer. A touch screen uses the previous and next buttons.
- No zoom, no thumbnails strip, no video, no captions other than the alternative text.
- No setting to choose photos or their order in the block. The order is edited in the photos
  panel of the property (see [1009](1009-property-editor-panels.md)).
- The core Gallery block is not used: it does not order by the gallery order, does not put the
  featured image first, has no tile with a count and its tiles are not links without JavaScript.
- No check that the file of a photo still exists on the disk on every view.

---

## User-facing behavior

### Mosaic

- The mosaic has `min( number of photos, 5 )` tiles. A tile is a link (`<a>`) to the full file of
  its photo.
- With more than five photos the fifth tile has a dark layer with the text "All N photos". With
  exactly five photos there is no layer.
- A property without photos gets one tile with a camera icon and no link, and no viewer.
- The badge of the card stands over the first photo: "Sold" for a sold property, otherwise
  "New" or "Price reduced" by the card rules, otherwise nothing. A click on the badge goes to the
  photo below it.
- Layout by width (the widths in `render.php` follow `style.scss`):

| Width | Layout |
| --- | --- |
| below 600 px | Only the first tile, 3:2. A pill in its corner says "N photos" when there are two or more. The other tiles are hidden. |
| 600 to 899 px | Two columns. The first tile takes the whole row; a last tile without a pair takes the whole row. Every tile is 3:2. |
| from 900 px | 460 px high, columns `13fr 4fr 4fr`, two rows. The first tile takes the left column and both rows. |

- From 900 px the small tiles depend on their number: one photo takes the whole width; with two
  the second one takes the right side at full height; with three the two small ones stand one
  above the other; with four the fourth one takes the whole second row of the right side; with
  five they are a 2 x 2 grid.

### Viewer (with JavaScript)

- A plain click on a tile (the main button, no modifier key) opens the viewer on the photo of
  that tile. A click with Ctrl, Cmd, Shift, Alt or another button keeps the browser behavior and
  opens the file.
- The viewer is a native `<dialog>` opened with `showModal()`: it covers the screen, the page
  behind it is inert and the focus stays inside the dialog. The page behind does not scroll
  while it is open.
- The bar at the top shows the counter "3 / 12" and the close button. The photo is shown whole
  (`object-fit: contain`), is never drawn larger than its file, and has the same free space above
  and below it.
- With two or more photos the viewer has the buttons "Previous photo" and "Next photo". The keys
  Arrow Left and Arrow Right do the same, unless Alt, Ctrl or Cmd is held. After the last photo
  comes the first one, and before the first one the last one, so no button is ever disabled.
- Escape (handled by the browser) and the close button close the viewer. The focus returns to the
  tile that opened it, without scrolling the page. The address of the page does not change.
- A screen reader hears the label of the current photo, "Photo 3 of 12: Kitchen", from a polite
  live region when the photo changes; the same element describes the dialog.

### Without JavaScript

- A tile opens the full file of its photo in the browser.
- Photos from the sixth on are not reachable. Below 600 px only the first photo is reachable.

### What is not shown

- The block prints nothing when the context has no post, the post is not an `mbre_property`, is
  not published, or has a password that this visitor has not entered.
- After the password is entered the photos appear, but the badge does not.

---

## Data model

The block stores nothing of its own. `block.json`:

| Field | Value |
| --- | --- |
| `name` | `mbre/property-gallery` |
| `apiVersion` | 3 |
| `category` | `theme` |
| `attributes.align` | string, default `wide` |
| `usesContext` | `postId`, `postType` |
| `supports` | `align: [ "wide" ]`, `anchor: true`, `html: false`, `interactivity: true` |
| `example` | `{}` (the inserter preview) |
| `editorScript` | `file:./index.js` |
| `viewScriptModule` | `file:./view.js` |
| `style` | `file:./style-index.css` |
| `render` | `file:./render.php` |

There is no `save` function: the post content keeps only the block comment, and `render.php`
prints the markup on every view.

Photos are read, never written, by this block:

- `PropertyPhotos::find( int $post_id ): list<int>` returns the image attachments whose parent is
  the property, ordered by `menu_order` and then by ID, with the featured image moved to the
  first place wherever it is attached. An attachment that is not an image with a file is left
  out. A property can have at most 50 photos (`PhotosField::MAX_PHOTOS`). Storage, sizes and WebP
  belong to [0104](0104-property-media.md).

---

## Server-side contract

Source: `web/app/plugins/mb-real-estate/blocks/property-gallery/render.php`.

### Visibility

- The post ID is `$block->context['postId']`. A missing or zero ID prints nothing; the current
  post of the loop never stands in for it.
- The post must pass `Property::is_viewable()`: an `mbre_property` that is published and whose
  password, if any, this visitor has entered.

### Markup

```
<section class="mbre-property-gallery [alignwide]" aria-label="Property photos"
         data-wp-interactive="mbre/property-gallery" data-wp-context="{...}">
  <span class="mbre-property-gallery__badge mbre-property-gallery__badge--{new|price-reduced|sold}">
  <div class="mbre-property-gallery__mosaic">
    <a class="mbre-property-gallery__tile" href="{full file}" data-mbre-index="{0..4}"
       data-wp-on--click="actions.open"> <img class="mbre-property-gallery__image"> ... </a>
  </div>
  <dialog class="mbre-property-gallery__viewer" aria-label="Property photos"
          aria-describedby="{id}-label"> ... </dialog>
</section>
```

- The wrapper attributes come from `get_block_wrapper_attributes()`.
- The `<dialog>` is printed only when the property has at least one photo. The previous and next
  buttons are printed only when it has at least two.
- The ID prefix of the live region is `wp_unique_prefixed_id( 'mbre-property-gallery-' )`, so two
  galleries on one page share no ID.

### Tiles

| Property of a tile image | Rule |
| --- | --- |
| Source | `wp_get_attachment_image( $id, 'large', false, ... )`, so WordPress adds `src`, `srcset`, `width` and `height` of the `large` size and its siblings |
| `loading` | None on any tile: the mosaic is at the top of the page. A lazy image would also get `auto` in its `sizes`. |
| `fetchpriority` | `high` on the first tile only |
| `alt` | The label of the photo (below). Empty on the fifth tile when it has the "All N photos" text, which names the link instead. |
| `sizes` | By the number of tiles and the place of the tile, see the table below |

| Tile | `sizes` |
| --- | --- |
| The only tile | `(min-width: 1320px) 1272px, 100vw` |
| First of several | `(min-width: 1320px) 773px, (min-width: 900px) max(690px, 59vw), 100vw` |
| Second of two | `(min-width: 900px) 690px, (min-width: 600px) 100vw, 1px` |
| Second or third of three | `(min-width: 900px) 488px, (min-width: 600px) 50vw, 1px` |
| Fourth of four | `(min-width: 900px) 488px, (min-width: 600px) 100vw, 1px` |
| Any other | `(min-width: 900px) 336px, (min-width: 600px) 50vw, 1px` |

The `1px` makes a phone, which hides these tiles but still downloads them, take the smallest
file.

### Texts of a photo

- Label: `Photo %1$d of %2$d: %3$s` with the number of the photo, the number of all photos and
  the alternative text of the attachment (`_wp_attachment_image_alt`, tags stripped), or the
  title of the property when the attachment has none.
- In the mosaic the `alt` of a tile is the label, so two photos with the same alternative text
  are links with different names.
- In the viewer the `alt` of the photo is the alternative text of the attachment, or the label
  when there is none. The label itself is in the live region.
- The pill of a phone, "N photos", is `aria-hidden`: the link has a name already.

### Context for the viewer

`wp_interactivity_data_wp_context()` prints this object on the `<section>`:

| Key | Type | Initial value |
| --- | --- | --- |
| `photos` | list of objects | Every photo of the property, in the gallery order |
| `photos[].src` | string | URL of the full file |
| `photos[].width`, `photos[].height` | int or null | Size of the full file; null when WordPress does not know it (a zero would hide the photo) |
| `photos[].srcset` | string | `wp_get_attachment_image_srcset( $id, 'full' )`, may be empty |
| `photos[].sizes` | string | `min(100vw, {100 * width / height}vh, {width}px)`, or `100vw` without a known height |
| `photos[].alt` | string | Alternative text or the label |
| `photos[].label` | string | The label |
| `current` | int | `0` |
| `nearby` | list of int | `[]`: numbers of the photos that the viewer loads |
| `isOpen` | bool | `false` |

The server markup of the viewer has one `<img>` inside a `<template>` without `src` and `srcset`,
so no photo of the viewer is requested before the viewer opens.

### Badge

`PropertyCardFactory::create()` gives the card. A sold property has the badge `sold` with the
text "Sold"; otherwise the badge and its text are the ones of the card. `create()` returns no card
for a property with a password, also an entered one, so such a property has no badge.

### Queries

The number of database queries does not depend on the number of photos: the attachments and
their meta are read in a fixed number of queries.

---

## Admin area/Editor contract

Source: `blocks/property-gallery/edit.js`, `blocks/property-gallery/index.js`.

- `index.js` registers the block with `registerBlockType( metadata.name, { edit: Edit } )` and no
  `save`.
- The block has no settings panel. The toolbar offers the wide alignment and the sidebar the
  HTML anchor, both from `supports`.
- Inside a property (`context.postType === 'mbre_property'` and a `postId`) the editor shows the
  server render through `ServerSideRender`, wrapped in `Disabled` so that the tiles cannot be
  clicked. The view script does not run in the editor, so the viewer does not open there.
- The preview request carries `post_id` and `mbre_modified` (the date of the last save), built by
  `usePreviewQueryArgs()` from `editor/server-preview`; the preview is requested again after the
  property is saved. See [1009](1009-property-editor-panels.md).
- When the server prints nothing, the placeholder says "The photos appear when the property is
  published without a password."
- Anywhere else (a template in the Site Editor, a page) the block is a placeholder with the text
  "The photos of the property appear here."

---

## Frontend/runtime contract

Source: `blocks/property-gallery/view.js`, `blocks/property-gallery/photos.mjs`,
`blocks/property-gallery/style.scss`.

### Assets

| Asset | Loaded |
| --- | --- |
| View script module `view.js` | By WordPress on pages that render the block; depends on `@wordpress/interactivity` |
| Style `style-index.css` | By WordPress on pages that render the block, and in the editor |
| Editor script `index.js` | In the block editor only |

The script and style handles are the ones WordPress generates from the block name. `view.js`
imports `isPlainClick()` from `blocks/property-grid/navigation.mjs`.

### Interactivity API store `mbre/property-gallery`

All data is in the local context of each `<section>`, so every gallery of a page opens only its
own viewer. The store has no global state values, only derived ones.

| Kind | Name | Contract |
| --- | --- | --- |
| Derived state | `state.counter` | `"{current + 1} / {photos.length}"` |
| Derived state | `state.label` | `photos[ current ].label` |
| Derived state | `state.photo` | `photos[ index ]` for one image of the viewer (`index` comes from `data-wp-each--index`) |
| Derived state | `state.isCurrent` | `index === current`; other images of the viewer are `hidden` |
| Action | `actions.open` | Synchronous (`withSyncEvent`). On a plain click: prevents the navigation, remembers the tile, shows the photo of `data-mbre-index`, sets `isOpen` |
| Action | `actions.close` | Sets `isOpen` to false |
| Action | `actions.showPrevious`, `actions.showNext` | Move by one photo in a circle |
| Action | `actions.handleKey` | Arrow Left and Arrow Right move; ignored with Alt, Ctrl or Cmd |
| Action | `actions.handleClose` | On the `close` event of the dialog (close button or Escape): `isOpen` false, `nearby` emptied, focus back to the tile with `preventScroll` |
| Callback | `callbacks.syncViewer` | `data-wp-watch` on the dialog: calls `showModal()` or `close()` so that the element follows `isOpen` |

- `nearby` holds the current photo and its two neighbours, without repeats, in the gallery order
  (`getNearby()` in `photos.mjs`). The viewer renders one `<img>` per number in `nearby`, so the
  neighbours are loaded ahead and nothing else is.
- `step( current, offset, total )` in `photos.mjs` is `( current + offset + total ) % total`.
- The tile to return the focus to is a module variable: only one viewer can be open on a page.

### JavaScript hooks

The block has no `__js` classes. The script finds its elements through the directives
(`data-wp-on--click`, `data-wp-watch`, `data-wp-each--index`, `data-wp-bind--*`, `data-wp-text`)
and reads the number of a tile from `data-mbre-index`. The `mbre-property-gallery__*` classes are
for styling only.

### Styles

- Colors, spacing, radii and font sizes come from `theme.json` through the WordPress CSS
  variables.
- `html:has(.mbre-property-gallery__viewer[open]) { overflow: hidden; }` stops the page behind
  the viewer from scrolling.
- The viewer is a grid of three rows only while it has the `open` attribute: the bar, the photo
  and a free row as high as the bar. Buttons are 44 x 44 px.
- The photo of the viewer gets its size from the `width` and `height` attributes of the file and
  is limited by `max-width` and `max-height` of 100%. The size does not depend on `sizes`,
  because Safari does not count `sizes` again when the screen changes.

### Accessibility

- The section has the accessible name "Property photos"; the dialog has the same name and is
  described by the live region with the label of the current photo.
- The live region is `aria-live="polite"` and `aria-atomic="true"`; the visible counter is
  `aria-hidden`.
- Buttons have the names "Close", "Previous photo", "Next photo". Icons are `aria-hidden`.
- Tiles and buttons have a visible focus outline.

---

## Performance considerations

- The first tile is the candidate for the largest contentful paint: it is not lazy and has
  `fetchpriority="high"`. On the property page it is the only image with a high priority.
- At most five images are requested for the mosaic. Below 600 px four of them are the smallest
  file of their `srcset`.
- The context attribute grows with the number of photos: each photo adds its `srcset`. The limit
  is 50 photos per property.
- The card counts the photos with `PhotoCounter`, which follows the rules of
  `PropertyPhotos::find()`; after the gallery has run, the count needs no further query on the
  same page.

---

## Security considerations

- Every attribute is escaped: `esc_url()` on the links, `esc_attr()` and `esc_html()` on texts,
  and the context is encoded by `wp_interactivity_data_wp_context()`. An alternative text with
  quotes or markup cannot leave its attribute.
- The visibility rule is `Property::is_viewable()`; drafts, private properties and properties
  with a password that was not entered print nothing, also in the editor preview.
- The block has no input from the visitor and no REST route.

---

## Known limits and open decisions

- Accepted limits:
  - No swipe on touch screens, only the buttons (#68).
  - Without JavaScript the photos from the sixth on are not reachable, and below 600 px only the
    first one is: the other tiles are hidden there to keep the price on the first screen (#68,
    #174).
  - Below 600 px the hidden tiles are still downloaded, as their smallest file.
  - A photo whose file was deleted from the disk but not from the media library still has a tile.
    Checking each file would cost a disk read per photo on every view (#68).
  - After a password is entered the badge is missing, because the card factory gives no card for
    a property with a password (#68).
  - A draft shows no photos, also in its preview on the site.
  - The photo of the viewer is a little smaller than the screen allows: the free row below it
    equals the bar above it (#168).
  - The viewer was checked in Chromium and WebKit by the browser tests. A real phone, Firefox and
    a screen reader were never tried.
  - The mosaic of the phone differs from the prototype, which wraps the small photos under the
    big one.
- Gaps:
  - The prototype shows alternative texts such as "Photo: living room" and a link "All 12
    photos"; the block names a tile "Photo 1 of 12: ..." and makes the whole fifth tile the link.
- Open decisions:
  - Swipe gestures in the viewer: their absence was flagged when the block was built (#68) and
    never decided.

---

## Acceptance criteria

- [x] The mosaic has at most five tiles, and the fifth one says "All N photos" only when there
  are more than five photos (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] A property without photos gets a placeholder tile and no dialog
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] A property with one photo has a dialog without the previous and next buttons
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] Every tile is a link to the full file of its photo and carries its number in
  `data-mbre-index` (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The first tile has `fetchpriority="high"`, no tile has `loading`, and no `sizes` has `auto`
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The small tiles end their `sizes` with `1px`
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The image of the viewer has no `src` and no `srcset` in the server markup
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] Only the first photo of the gallery has a high priority on the property page
  (`tests/Integration/Theme/PropertyPageTest.php`)
- [x] The first tile shows "N photos" for a phone when there are two or more photos
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The badge follows the card: none, "Price reduced", and "Sold" for a sold property
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The context has the width and height of each file, and null for an unknown size
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] A photo has its own alternative text or a numbered one, and neither can break out of the
  markup (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] Photos with the same alternative text are links with different names
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] Nothing is printed for a draft, a private property, a property with a password, another
  post type or a missing context (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] An entered password opens the photos
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The number of queries does not depend on the number of photos
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] Two galleries of one page share no ID
  (`tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [x] The photos go by `menu_order`, then by ID, with the featured image first, and only images
  with a file count (`tests/Integration/Media/PropertyPhotosTest.php`)
- [x] The card counts the same photos that the gallery shows
  (`tests/Integration/Card/CardCacheTest.php`)
- [x] The photos step in a circle, and only the current photo and its neighbours are loaded
  (`blocks/property-gallery/photos.test.mjs`)
- [x] A click on the first photo opens the viewer, the next button shows photo 2, Escape closes
  the viewer, the focus returns to the tile and the address does not change
  (`tests/e2e/property.spec.js`)
- [x] The photo of the viewer fits a phone, a tablet and a computer screen, also after the screen
  changes, with equal space above and below and never larger than its file
  (`tests/e2e/property.spec.js`)
- [x] An English property shows its photos with English labels and alternative texts
  (`tests/e2e/languages.spec.js`)
- [x] On a 375 px phone the price of the property is on the first screen under the single photo
  (`tests/e2e/mobile.spec.js`)
- [ ] The arrow keys move through the photos, and Alt with an arrow does not (no automated test)
- [ ] The close button closes the viewer and returns the focus (no automated test)
- [ ] A click with Ctrl or Cmd on a tile opens the file instead of the viewer (no automated test)
- [ ] The focus stays inside the open viewer (no automated test; it relies on `showModal()`)
- [ ] Without JavaScript a tile opens its full photo in the browser (no automated browser test;
  the links are covered by `tests/Integration/Blocks/PropertyGalleryBlockTest.php`)
- [ ] The editor shows the server preview inside a property and a placeholder elsewhere (no
  automated test)
