# 1008 Property map

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #185 (block and Leaflet), #189 (map search page), #191 (price markers), #194 (drawn
  area), #195 (readable markers), #196 (stage journey test and fixes), #198 (card list), #199
  (focus and scroll); `docs/project-plan.md`, the screen table (row of the map search) and
  stage 2, days 4-5 and 8; `docs/prototype/Map.dc.html`
- Related:
  - [0102 Property search API](0102-property-search-api.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [1000 Property card](1000-property-card.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0004 Theme design system](0004-theme-design-system.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)

---

## Summary

`mbre/property-map` is the map search: a Leaflet map of Kyiv with OpenStreetMap tiles, the
properties of the visible area as price markers, the same properties as cards in a list beside
the map (under it on a narrow screen), and a tool to draw an area and search only inside it.

The block is dynamic. The server prints the frame (the map element, the buttons, the list
column, the texts and the settings); a view script built on the WordPress Interactivity API
draws the map and asks the public REST search route for the properties. One answer draws both
the markers and the cards, so they always match.

The block lives in `web/app/plugins/mb-real-estate/blocks/property-map`. It is shown on the map
search page (`/map/`, `/en/map-search/`), whose composition belongs to
[0005](0005-site-pages-and-templates.md). The search route, its `polygon` argument and the
`card_html` field belong to [0102](0102-property-search-api.md).

---

## Goals

- Show where the properties for sale are, with a price on every marker that has room for it.
- Keep every property reachable: each one is its own link with its own name and keyboard stop.
- Keep markers readable where properties stand close together, without a clustering library.
- List the properties of the map as cards, in the same order, from the same answer.
- Let the visitor draw an area with a mouse, a finger or the keyboard and search inside it.
- Never send a request that the search route answers with 400.
- Never scroll the page by itself and never drop the focus out of the block.
- Load the map library only on a page that has the block, with no request to a CDN.

## Non-goals

- No clustering and no count bubbles. Decision: the map holds only the 50 newest properties of
  an area, so a bubble would count the loaded sample, not the properties there.
- No drawing plugin and no freehand drawing: corners are marked one by one.
- No repair of a wrong outline: an outline that crosses itself is refused, because a repair
  would search an area the visitor did not draw.
- No filters on the map. The filters of the catalog are not carried over to it.
- No pagination and no second request for the list.
- No block settings: the center, the zoom, the tile address and the limits are constants.
- No server-rendered properties: without JavaScript the block offers a link to the catalog.
- No popups: a marker is a link to the property page.

---

## User-facing behavior

### Map

- The map opens on the center of Kyiv (50.4501, 30.5234) at zoom 11, or closer on a wide
  element (see "Bounds").
- The visitor drags, zooms with the wheel, a pinch, a double click, the zoom buttons or the
  keyboard (arrow keys, plus and minus, on the map in focus).
- The corner shows a link to Leaflet and the credit of OpenStreetMap contributors with a link
  to the copyright page.
- The map cannot leave the box that the search accepts: latitude 49.9 to 50.9, longitude 29.8
  to 31.3. It cannot be zoomed out further than the zoom at which the whole element is inside
  that box.

### Price markers

- 300 ms after the map has come to rest, the properties of the visible area are requested. At
  most 50 are shown, the newest first.
- Each property is a link to its page. It is drawn as a price label (`$85K`, `$1.2M`, with the
  translated patterns in Ukrainian) or, where no label fits, as a 14 px point.
- A label never touches another label, an edge of the map, a button over the map or the point
  of another property. A label that stands beside its point has a short tail that ends at the
  point. A point alone always means a property without a label.
- The marker under the pointer or in focus is selected: it always shows its label, in the
  primary color, above all others.
- A click opens the property. A drag that starts on a marker moves the map and opens nothing.
- With a finger, the first tap on a point only opens its label and shows its card; the second
  tap opens the property. A tap on a label opens the property at once.
- A property without a price is shown as a bullet.

### List of cards

- The list shows one card per marker, in the order of the answer. A card is the compact
  variant of the property card: the photo beside the text.
- The text at the top of the list says how many properties the area has. When the area has more
  than 50, it gives the real number, says that 50 are shown and asks to zoom in.
- The pointer or the focus on a card selects its marker; the pointer or the focus on a marker
  outlines its card.
- Beside the map the list scrolls by itself to the card of a focused marker, of a tapped point,
  and of a marker on which the pointer has moved and then rested for 300 ms. A pointer that
  only passes over markers scrolls nothing.
- Under the map the list shows the first 10 cards and a button "Show all N". There a focused or
  tapped marker reveals its card with the cards before it; the page is not scrolled.
- Before the first answer the column says that the properties are loading. While a later
  request runs, the previous cards stay, dimmed.
- An area without properties hides the list; the text says so.

### Drawn area

- "Draw area" starts a drawing. Each click or tap on the map marks a corner. From the keyboard
  the arrow keys move the map and Enter marks its center, which a cross shows.
- While drawing, a drag does not move the map, one finger does not scroll the page, a press on
  a marker marks a corner under it and opens nothing. The zoom buttons, the wheel, a pinch and
  the arrow keys still work. The map is not searched while it moves.
- "Done", or a press within 8 px of the first corner once three corners exist, ends the
  drawing and searches inside the outline. The outline stays on the map.
- With an area set, moving or zooming the map does not search again. "Clear area" returns to
  the search of the visible area.
- Escape, or "Draw area" again, drops the drawing; the previous search stays as it was.
- A drawing with fewer than three different corners, or with an outline that crosses or
  touches itself, is refused with a text; nothing is sent and the previous search stays.
- A text over the map guides the drawing: a hint first (a short one where the main pointer is
  a finger), then the number of corners marked, or the reason of a refusal.

### Failure

- Any failed request (a network error, a response that is not OK, including 400, 429, 500 and
  503 while the index is not ready, or an answer that is not JSON) shows one text and a button
  "Try again". The markers and cards of the last answer stay, and the text says so; with
  nothing on the map a shorter text is shown.
- There is no automatic retry and no special text for 503.

---

## Data model

### Block attributes and supports (`blocks/property-map/block.json`)

| Field | Value |
| --- | --- |
| `name` | `mbre/property-map` |
| `attributes.align` | string, default `wide` |
| `supports.align` | `[ "wide" ]` |
| `supports.anchor` | `true` |
| `supports.html` | `false` |
| `supports.interactivity` | `true` |
| `supports.multiple` | `false`: one map per page; the view script relies on it |
| `editorScript` | `file:./index.js` |
| `viewScriptModule` | `file:./view.js` |
| `style` | `file:./style-index.css` |
| `viewStyle` | `file:./view.css` (the stylesheet of Leaflet) |
| `render` | `file:./render.php` |

There is no `save`: the post stores only the block comment. The block uses and provides no
block context. Nothing is stored in the database, in the address or in the browser: the state
of the map lives only in the page.

### Interface to the search route

The script calls `GET /wp-json/mbre/v1/properties` (owned by
[0102](0102-property-search-api.md)) with exactly these arguments:

| Argument | Value |
| --- | --- |
| `polygon` | The drawn area, or the four corners of the visible area cut to the box: `lat,lng,lat,lng,...`, six decimal places |
| `per_page` | `50` |
| `lang` | The language of the page |
| `_fields` | `id,link,title,price,latitude,longitude,card_html` |

No `sort` is sent: the default order of the route (newest first) decides which 50 are shown and
their priority for a label. The header `X-WP-Total` gives the number of properties in the area.
The item fields used: `id` (integer), `link`, `title`, `price` (number), `latitude`,
`longitude`, `card_html` (the compact card, see [1000](1000-property-card.md)).

A drawn area is a closed ring: at most 99 vertices and the first one again, which is the limit
of 100 vertices of the route. A visible area is four vertices, not closed.

---

## Server-side contract

Rendering: `blocks/property-map/render.php`. Registration: `MB\RealEstate\Blocks\BlockRegistrar`
registers every built block on `init`.

### What the template does

- Reads the box from `MB\RealEstate\Rest\PropertiesController::POLYGON_BOUNDS`
  (`[ west, south, east, north ]` = `[ 29.8, 49.9, 31.3, 50.9 ]`). This constant is the single
  source of the bounds for the route and for the map.
- Enqueues the style handles of `mbre/property-card`: the cards arrive after the page, and no
  other block of the map page would load their stylesheet.
- Calls `wp_interactivity_state( 'mbre/property-map', [ 'isDrawing' => false ] )`, so the
  server-side directive processing keeps `aria-pressed="false"` on "Draw area".
- Prints the wrapper with the class `mbre-property-map`, `data-wp-interactive`,
  `data-wp-on--keydown="actions.pressKey"` and `data-wp-context`.

### Context (`data-wp-context`)

| Key | Value | Meaning |
| --- | --- | --- |
| `center` | `[ 50.4501, 30.5234 ]` | Latitude, longitude |
| `zoom` | `11` | Initial zoom |
| `maxZoom` | `19` | Last zoom level of the tile server |
| `bounds` | `[ [ 49.9, 29.8 ], [ 50.9, 31.3 ] ]` | South-west and north-east corners, latitude first |
| `restUrl` | `rest_url( 'mbre/v1/properties' )` | Address of the search |
| `language` | `IndexLanguage::current()` | Language code for `lang` |
| `locale` | `determine_locale()` with a hyphen | For `Intl.NumberFormat` |
| `perPage` | `50` | Markers and cards of one answer |
| `texts` | object | Translated strings, below |

The JSON is encoded with `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP`. The
order of the keys is asserted by a test.

### Texts (`texts` of the context)

A script module has no translations of its own, so every string comes from PHP. The exact
English strings are in `render.php` and asserted in `PropertyMapBlockTest::test_context()`.

| Key | Use | Placeholders |
| --- | --- | --- |
| `zoomIn`, `zoomOut` | Names of the zoom buttons | |
| `attribution` | Credit of OpenStreetMap, HTML with one link | |
| `library` | `title` of the Leaflet link | |
| `thousands`, `millions` | Price patterns (`$%sK`, `$%sM`) | `%s` number |
| `found` | Count of the visible area | `%s` number |
| `capped` | More properties than shown | `%1$s` total, `%2$s` shown |
| `none` | Empty visible area | |
| `failed` | Failed request, nothing on the map | |
| `failedKept` | Failed request, the previous markers stay | |
| `showAll` | Name of the "Show all" button | `%s` number of cards |
| `area.found`, `area.capped`, `area.none` | The same three texts for a drawn area | as above |
| `drawHint` | First hint of a drawing, with the keys | |
| `drawTouch` | First hint where the main pointer is a finger | |
| `drawPoints` | Number of corners marked | `%s` number |
| `tooFew`, `crossing` | Reasons of a refusal; also the values of `state.refusal` | |

Static strings printed by the template: "Draw area", "Done", "Clear area", "Try again", the
loading text, the names "Map", "Properties on the map", "Properties in this area", and the
no-JavaScript text with the link "Open the catalog".

### Markup

```
div.wp-block-mbre-property-map.mbre-property-map.alignwide   (store, context, keydown)
  div.mbre-property-map__main
    div.mbre-property-map__stage                       (class --drawing from state.isDrawing)
      div.mbre-property-map__tools
        button "Draw area"                             (aria-pressed)
      div.mbre-property-map__canvas                    (role="region", the Leaflet map)
      div.mbre-property-map__tools.--below
        button "Done"                                  (hidden unless drawing)
        button "Clear area"                            (hidden unless an area is set)
        p.mbre-property-map__hint                      (aria-hidden copy of state.hint)
  aside.mbre-property-map__list
    div.mbre-property-map__status
      p.mbre-property-map__notice                      (role="status": hint + notice)
      button.mbre-property-map__retry "Try again"
    p.mbre-property-map__waiting
    ul.mbre-property-map__cards                        (filled by the script)
    button.mbre-property-map__more                     ("Show all N")
    noscript > p.mbre-property-map__empty              (link to the catalog)
```

"Draw area" is before the map in the document and "Done" and "Clear area" are after it: the
order of the Tab key depends on it. The `--drawing` class is on the stage, not on the map
element, because a class directive rewrites the `class` attribute and would wipe the classes
that Leaflet sets.

### Directives

| Element | Directives |
| --- | --- |
| Wrapper | `data-wp-interactive="mbre/property-map"`, `data-wp-on--keydown="actions.pressKey"`, `data-wp-context` |
| Stage | `data-wp-class--mbre-property-map__stage--drawing="state.isDrawing"` |
| "Draw area" | `data-wp-init="callbacks.keepDrawButton"`, `data-wp-bind--aria-pressed="state.isDrawing"`, `data-wp-on--click="actions.draw"` |
| Map element | `data-wp-init="callbacks.showMap"`, `data-wp-watch="callbacks.drawMarkers"`, `data-wp-watch---area="callbacks.drawArea"`, `data-wp-bind--aria-busy="state.isLoading"` |
| "Done" | `data-wp-init="callbacks.keepTool"`, `data-wp-bind--hidden="!state.isDrawing"`, `data-wp-on--click="actions.finish"` |
| "Clear area" | `data-wp-init="callbacks.keepClearButton"`, `data-wp-bind--hidden="!state.canClear"`, `data-wp-on--click="actions.clear"` |
| Hint over the map | `data-wp-init="callbacks.keepTool"`, `data-wp-bind--hidden="!state.hint"`, `data-wp-on--mousedown="actions.keepFocus"`, `data-wp-text="state.hint"` |
| Status | two spans: `data-wp-text="state.hint"` (visually hidden) and `data-wp-text="state.notice"` |
| "Try again" | `data-wp-init="callbacks.keepRetry"`, `data-wp-bind--hidden="!state.canRetry"`, `data-wp-on--click="actions.retry"` |
| Loading text | `data-wp-bind--hidden="!state.isWaiting"` |
| Card list | `data-wp-watch="callbacks.drawList"`, `data-wp-bind--hidden="!state.hasCards"`, `data-wp-bind--aria-busy="state.isLoading"`, `data-wp-class--mbre-property-map__cards--stale="state.isLoading"` |
| "Show all" | `data-wp-init="callbacks.keepMore"`, `data-wp-bind--hidden="!state.hasMore"`, `data-wp-on--click="actions.showAll"`, `data-wp-text="state.moreLabel"` |

A second `watch` on one element needs an ID after three hyphens (`data-wp-watch---area`). With
two hyphens WordPress skips the callback silently in a production build.

Everything hidden at the start carries the `hidden` attribute in the HTML, so nothing flashes
before the script starts.

---

## Admin area/Editor contract

- `blocks/property-map/edit.js` shows a static `Placeholder` with the block icon, the block
  title and one sentence saying what visitors see. The editor does not load `view.js`, so there
  is no map in the editor.
- No inspector controls, no toolbar controls besides the wide alignment.
- `blocks/property-map/index.js` registers the block without `save`.
- `"example": {}` gives the inserter preview the same placeholder.
- The map search page gets the block from the theme pattern `map-page`
  ([0005](0005-site-pages-and-templates.md)); it is not edited by hand.

---

## Frontend/runtime contract

Source: `blocks/property-map/view.js` and four modules of pure functions with Node tests beside
them: `markers.mjs` (area of the view, price label, placeholders), `placement.mjs` (where the
labels fit), `area.mjs` (the drawn outline), `cards.mjs` (the cards of the answer).

### Assets

| Asset | Loads | Size |
| --- | --- | --- |
| `build/property-map/view.js`, a script module with Leaflet 1.9.4 inside | Front end, only on a page where the block is rendered | about 167 KB, 50 KB compressed (Leaflet is about 146 KB of it) |
| `build/property-map/view.css`, the stylesheet of Leaflet | Front end, with the block | about 10 KB |
| `build/property-map/style-index.css` | Front end and editor | about 10 KB |
| `build/images/`, three images of Leaflet | Referenced by `view.css`; the block uses none of them | |
| The stylesheet of `mbre/property-card` | Enqueued by `render.php` | |

- Leaflet comes from npm, pinned to `1.9.4` in `package.json` of the plugin, and is bundled by
  `@wordpress/scripts` (`--experimental-modules`). No CDN. The module depends on
  `@wordpress/interactivity` only.
- CI fails when the build stops emitting `build/property-map/view.js` or `view.css`
  (`.github/workflows/ci.yml`).
- Sizes were measured on a local production build of the verified commit.

### Tiles

- Address: `https://tile.openstreetmap.org/{z}/{x}/{y}.png`, the constant `TILES` of `view.js`.
  The browser of the visitor requests the tiles; the site stores none.
- The credit required by the license is the `attribution` text, shown in the corner next to
  the link to Leaflet. License, version and the Tile Usage Policy are recorded in
  `data/README.md`, section "Map".
- The policy allows a site with little traffic and gives no guarantee of service. A site with
  real traffic needs a tile provider of its own: change `TILES`, `maxZoom` and the credit.

### Map options (`callbacks.showMap`)

| Option | Value |
| --- | --- |
| `center`, `zoom`, `maxZoom` | From the context |
| `maxBounds`, `maxBoundsViscosity` | The box; `1` (the map cannot be dragged out of it) |
| Lowest zoom | `map.getBoundsZoom( box, true )`, set again on every `resize` of the map |
| First view | `max( zoom, lowest zoom )`, without animation, before the first request |
| `zoomControl` | `false`; a zoom control with translated titles is added by the script |
| `zoomAnimation`, `fadeAnimation`, `markerZoomAnimation`, `inertia` | `false` with `prefers-reduced-motion: reduce`; `panBy()` then moves at once |
| Wheel zoom, double click zoom, box zoom, touch zoom, keyboard | Leaflet defaults (on) |

Other things the script does to the map:

- `focus()` of the map element always adds `preventScroll: true` (Leaflet focuses the map after
  a click on a zoom button, and the browser would scroll the page to show the whole map).
- The pane of the markers is moved after the controls in the document, so the Tab key reaches
  the zoom buttons and the credit before the markers. Stacking is by `z-index` and does not
  change.
- A pane `mbreDraft` (class `mbre-property-map__draft`, `z-index: 620`, no pointer events)
  holds the outline in progress above the markers.
- The Leaflet link of the credit is rebuilt with a translated `title`.
- When the element leaves the page the map is removed, the request is cancelled, timers are
  cleared and `area`, `isDrawing`, `points` and `refusal` are reset.

### Store `mbre/property-map`

State (plain values):

| Key | Type | Meaning |
| --- | --- | --- |
| `items` | array | Properties of the last answer, newest first, at most `perPage` |
| `total` | number | Properties in the area (`X-WP-Total`, or the number of items) |
| `status` | string | `idle`, `loading`, `ready`, `failed` |
| `hasAnswer` | boolean | False until the first answer |
| `selectedId` | number | ID of the property under the pointer or in focus, `0` for none |
| `limit` | number | Cards shown by a list under the map; starts at 10 |
| `area` | string | The drawn area as it is sent, `''` while the visible area is searched |
| `isDrawing` | boolean | True between "Draw area" and "Done", Escape or a second "Draw area" |
| `points` | number | Corners marked in the drawing in progress |
| `refusal` | string | `''`, `tooFew` or `crossing` |
| `isAreaAnswer` | boolean | Whether `items` and `total` answer a drawn area |
| `isTouch` | boolean | Whether the drawing started where `(pointer: coarse)` matches |

Derived state (getters):

| Key | Value |
| --- | --- |
| `hint` | While drawing: `drawPoints` when corners exist, else `drawTouch` or `drawHint`. Otherwise the text of `refusal`, or `''` |
| `notice` | `''` while drawing; a failure text when failed; `''` before the first answer; else `capped` when `total > perPage`, `found` when there are items, `none` otherwise, from `texts.area` when `isAreaAnswer` |
| `isLoading` | `status === 'loading'` |
| `hasFailed` | `status === 'failed'` |
| `isWaiting` | No answer yet and not failed |
| `hasCards` | `items.length > 0` |
| `hasMore` | `items.length > limit` |
| `moreLabel` | `showAll` with the number of items |
| `canClear` | An area is set and nothing is being drawn |
| `canRetry` | Failed and nothing is being drawn |

Actions:

| Action | What it does |
| --- | --- |
| `load( isRepeated )` | Requests the drawn area or the visible one; see "Requests" |
| `retry()` | Clears `refusal` and loads again, even for the same area |
| `showAll()` | Sets `limit` to the number of items; the first new card takes the focus |
| `draw( event )` | Starts a drawing, or drops the one in progress |
| `finish( event )` | Turns the drawing into the area and loads, or sets `refusal` |
| `clear()` | Empties `area` and `refusal`, focuses "Draw area", loads |
| `pressKey( event )` | While drawing: Escape drops the drawing; Enter on the map element marks its center |
| `keepFocus( event )` | `preventDefault()` on a press on the hint, wrapped in `withSyncEvent` |

Callbacks: `showMap` (init, creates the map, returns the cleanup), `drawMarkers` (watch: makes
the markers match `items`, sets `tabIndex` by `isDrawing`, places the labels), `drawList`
(watch: makes the list match `items`, `limit` and `selectedId`), `drawArea` (watch: the shape
of `area`), `keepDrawButton`, `keepClearButton`, `keepTool`, `keepRetry`, `keepMore` (init:
remember an element; the first three also register it as something no label may lie under).

Rules for code that extends the store:

- Leaflet objects, the running request, timers and element references live in a plain module
  object (`view`), not in the state: the store wraps state in proxies, which the library does
  not expect, and no directive draws from them.
- Writing `state.area` draws the shape but does not search: call `actions.load()` after it.
- Writing `state.selectedId` selects the marker and the card.
- An element added over the map must carry `data-wp-init="callbacks.keepTool"`, so that no
  label goes under it.
- `load` is a plain `async` function, not a generator: it is called from a timer outside any
  element and reads nothing from the context after its first `await`.

### Requests

- Every move, zoom and resize of the map ends with `moveend`. Each `moveend` restarts a 300 ms
  timer (`MOVE_DELAY`); the request is sent when it fires. Nothing is sent while drawing.
- The first request is sent when the map is created.
- The area sent is `state.area`, or the visible bounds cut to the box (`getPolygon()`).
- No request is sent when the area equals the one of the answer on the screen (the map did not
  move at the edge of the box, came back, or moved around a drawn area), or when a request for
  the same area is already running. "Try again" ignores both rules.
- A new request for another area aborts the running one (`AbortController`). An answer is used
  only if its request is still the current one, so an older answer never replaces a newer one.
  An aborted request is not a failure.
- An answer for another area than the previous answer resets `limit` to 10 and scrolls the
  list to its top.
- When nothing of the box is visible, no request is sent and the answer is empty.
- After a drawing that did not change the area (dropped or refused), the map is searched once
  if what would be asked differs from the last area dealt with; a request that failed before
  the drawing is not repeated by itself.

### Markers

- A marker is a Leaflet `divIcon` (class `mbre-property-map__pin`, no size) holding one
  `<a class="mbre-property-map__marker">` with `href` = `link`. Its text is the price label;
  its `aria-label` is the price and the title, or the title alone without a price.
- Price label (`getPriceLabel()`): the price rounded to thousands; below 1,000 thousand it is
  the `thousands` pattern with a whole number (at least 1), otherwise the `millions` pattern
  with at most one decimal in the number format of `locale`.
- A marker that stays in the next answer keeps its element. When a marker with the focus
  leaves, the map element takes the focus.
- A click on a marker never reaches the map (`stopPropagation` on `click` and `dblclick`).
- The link is not followed when the pointer moved more than 5 px between press and release
  (`CLICK_DISTANCE`), or when a finger pressed a marker drawn as a point. A click with no press
  before it (keyboard, script, assistive technology) is always followed.
- While drawing, markers have `tabIndex = -1` and `pointer-events: none`.

### Placement of labels (`placement.mjs`, `placeMarkers()` in `view.js`)

Runs after every answer, selection, move and zoom, when a button over the map shows or hides,
and once more when the fonts of the site are ready.

| Constant | Value | Meaning |
| --- | --- | --- |
| `LABEL_PADDING` | 8 px | Between a label and the edge of the map |
| `LABEL_GAP` | 4 px | Between two labels, and between a label and a control |
| `POINT_SIZE` | 14 px | A marker drawn as a point (24 px area for the pointer) |
| `POINT_COVER` | 3 px | How much of another property's point a label may cover |
| `TAIL` | 11 px | From a point to its label beside it |
| `POINT_NEAR` | 5 px | Points nearer than this are moved apart |
| `SPREAD_LIMIT` | 16 px | Farthest move of a point that is only near another one |

- Points nearer than 5 px on the screen are drawn beside each other: the first of the answer
  stays, the next go around it. Points in the very same place go as far as their number needs
  (14 px or more apart).
- In the order of the answer, a label takes the first place that fits: over its point, above,
  below, left, right. A place fits when the label and its tail are inside the padding, clear
  of the zoom buttons, the credit, the area buttons and the hint, 4 px from every label placed
  before, and cover no more than 3 px of any other point. A property with no free place is a
  point.
- The selected marker always has a label: its own place, or the first place that fits the map
  whatever it covers, or moved inside the padding and off the controls. It does not move its
  neighbours.
- Stacking: points, then labels, then the selected label.
- A label is measured once, when it is new. A move or a zoom reads only the boxes of the map
  and of the controls and then writes.
- The script writes on the link the classes `--dot`, `--beside`, `--selected` and the custom
  properties `--mbre-point-x`, `--mbre-point-y`, `--mbre-label-x`, `--mbre-label-y`,
  `--mbre-tail-x`, `--mbre-tail-y`, `--mbre-tail-turn`.

### Selection

- `mouseenter` or `focus` on a marker, and `mouseenter` or `focusin` on a card, write
  `state.selectedId`.
- When the pointer or the focus leaves, the selection goes to the marker or card that still
  has the focus or the pointer, and only then to none.
- The selection is drawn one frame after the event (watch callbacks run after the next frame).

### List (`callbacks.drawList`, `cards.mjs`)

- Each item is `<li class="mbre-property-map__item">` with the nodes of `card_html`. A card
  that stays in the next answer keeps its element and its focus; only an item out of place is
  moved. Classes: `--selected`, and `--extra` for an item past `limit` (hidden only when the
  list is under the map).
- `card_html` is never put on the page as HTML. `getCardNodes()` parses it in a document of
  its own and builds new nodes from an allow-list: the elements `article`, `h2` to `h6`, `a`,
  `div`, `p`, `span`, `ul`, `li`, `img` and of SVG `svg`, `rect`, `circle`, `path`; the
  attributes `class`, `role`, `aria-hidden`, `aria-label` on any of them, `href` on `a`, the
  image attributes on `img` and the geometry attributes of the SVG shapes. `href`, `src` and
  every `srcset` candidate must resolve to `http:` or `https:`. Anything else is dropped: an
  unknown element with all it holds, an unknown attribute alone.
- Consequence for [1000](1000-property-card.md): a new element or attribute in the markup of
  the card must be added to `ALLOWED` in `cards.mjs`, or it silently disappears from the list
  of the map. `cards.test.mjs` holds a card of the server that must come out unchanged.
- Scrolling to a card moves only the list (`list.scrollTo`), by as little as brings the whole
  card into view; smooth unless reduced motion is on. The page is never scrolled.
- The hover rule needs `(hover: hover)` and a pointer that moved on the marker; the delay is
  300 ms (`HOVER_DELAY`).

### Drawing (`area.mjs`, `actions.draw`, `finish`, `clear`, `pressKey`)

- Starting: the sliding map is stopped, the pending request timer is dropped, Leaflet's
  `dragging`, `doubleClickZoom` and `boxZoom` are disabled, `touchZoom` stays on.
- A corner is marked by a map click whose press and release are at most 5 px apart, or by Enter
  on the focused map (its center). The exact repeat of the last point is ignored.
- A point within 8 px (`CLOSE_DISTANCE`) of the first corner closes the outline when it has
  three or more corners; with fewer it does nothing. For 500 ms (`QUIET_TIME`) after closing,
  clicks and double clicks on the map are swallowed, so the second click of a double click
  neither zooms the map nor opens a property.
- There is no limit on the number of corners marked. `getArea()` prepares the outline: every
  point is moved into the box and rounded to millionths of a degree, a point repeated in a row
  is dropped, more than 99 vertices are reduced to 99 (Visvalingam-Whyatt: the vertex whose
  triangle with its neighbours is smallest goes first), fewer than 3 vertices give `tooFew`,
  a ring whose edges cross or touch gives `crossing`. The check is the same rule on the same
  whole numbers as `SearchPolygon::is_simple()` of the server.
- The value sent is the closed ring, `toFixed( 6 )`, `lat,lng` pairs joined by commas.
- An area that is set stays applied while a new one is drawn; only a valid "Done" replaces it.
- A refusal text stays until the next action of the visitor: a new drawing, "Clear area",
  "Try again", or a move of the map that began after the refusal appeared. An answer that
  arrives does not remove it.
- Shapes: the area is a Leaflet polygon with the class `mbre-property-map__area` (below the
  markers); the draft has also `mbre-property-map__area--draft` and corners with
  `mbre-property-map__corner` (5 px radius), in the draft pane.

### Focus and scroll

- Every `focus()` the script calls uses `preventScroll: true`.
- "Draw area" pressed from the keyboard (`event.detail === 0`) moves the focus to the map;
  pressed with a pointer it keeps the focus, so Escape is heard inside the block.
- When a drawing ends and the focus is not inside the map, "Draw area" takes it. After "Done"
  from the keyboard, "Clear area" takes the focus when it appears.
- "Clear area" gives the focus to "Draw area".
- The map element takes the focus when the focused element is about to disappear: a marker or
  a card that leaves, "Try again" when a new request starts, the list when an empty answer
  hides it, "Show all" when a short answer hides it.
- A card with the focus is never hidden by the limit: the limit grows to include it.
- A press on the hint over the map does not move the focus.

### Layout

- The block is a size container (`container-type: inline-size`).
- The map element is `min(680px, 80vh)` high; `60vh` when the viewport is up to 599 px wide, so
  a part of the page stays reachable for a finger.
- From 880 px of the block (a screen of about 1024 px): the list stands beside the map,
  `clamp(320px, 30cqi, 380px)` wide, at most as tall as the map, scrolls by itself, one column,
  all cards shown, no "Show all".
- Narrower: the list is under the map, in as many columns of at least 300 px as fit, with the
  first 10 cards and "Show all N".
- The area buttons lie over the map, to the right of the zoom buttons; "Done", "Clear area"
  and the hint are in a second row. Buttons and zoom buttons are at least 44 px high.
- Colors, radii, shadows, spacing and font sizes are `theme.json` variables
  ([0004](0004-theme-design-system.md)).

### Accessibility

- Map element: `role="region"`, `aria-label` "Map", `aria-busy` while loading, a visible focus
  ring. List column: `aside` with a name. Card list: `role="list"` with a name and `aria-busy`.
- One live region in the block: the `role="status"` text at the top of the list. It holds the
  hint (visually hidden there, because the same text is shown over the map with
  `aria-hidden="true"`) and the notice. It changes once per answer.
- "Draw area" is a toggle with `aria-pressed`.
- Tab order: "Draw area", the map, zoom in, zoom out, the two links of the credit, the markers,
  "Done" or "Clear area", "Try again", the cards, "Show all".
- Keyboard: arrow keys and plus or minus on the map; Enter on a marker opens the property;
  focus on a marker shows its label and its card; the whole drawing can be done with Tab,
  arrows, Enter and Escape.
- The cross in the center of the map while drawing is shown only when the map has
  `:focus-visible`, and is kept in forced colors.
- The tail of a label takes the link color in forced colors.

### JavaScript hook classes

The block has no `__js` classes. The view script reaches every element through the
Interactivity API (`getElement().ref` in `init` and `watch` callbacks) and through elements it
creates itself. The only selector in `view.js` is `querySelector( 'a' )` inside a card.

### No-JavaScript fallback

A `<noscript>` text in the list column says that the map and its list need JavaScript and
links to the catalog archive. The map area is an empty box.

---

## Performance considerations

- The map library loads only with the block. Other pages do not download it.
- One request per rest of the map, debounced by 300 ms, never repeated for the same area.
- One answer for markers and cards. Measured when the list was added: 50 cards add about
  11 ms and 4 queries to the request on the test database (the number of queries does not grow
  with the number of cards); the answer is about 165 KB of JSON, about 4 KB compressed there,
  and about 227 KB and 11 KB compressed on a site with 19 thousand properties.
- The cap of 50 is a readability limit: 100 labels (the page limit of the route) covered each
  other at this label size.
- Placement reads layout once per pass and measures a label once in its life.
- The map search page is not in the Lighthouse CI list: its largest paint would be a tile from
  a third-party server.

---

## Security considerations

- The route is public and read-only; the block sends no nonce and no personal data.
- `card_html` is treated as untrusted in the browser although the server escapes it: it goes
  through the allow-list of `cards.mjs`, never through `innerHTML`.
- Marker links are built with DOM calls; `title` and `price` reach the page as text and
  attribute values only.
- `attribution` is the one text that Leaflet prints as HTML. It is built in PHP from an escaped
  translation and a fixed link.
- The context JSON is encoded with the `JSON_HEX_*` flags and the wrapper attributes are
  escaped by `get_block_wrapper_attributes()`.
- Tiles are a third-party request from the visitor's browser to the OpenStreetMap servers,
  with the usual referrer.

---

## Known limits and open decisions

Accepted limits:

- The map is 680 px high. On a 1440 x 900 screen the block ends 53 px below the screen, and a
  focused card at the bottom of the list can be cut by the window until the page scrolls.
  Changing the height is a layout decision for the owner (it moves the list, the labels and
  the hint).
- The scroll caused by a click on a zoom button was reproduced only in Chromium. On a phone
  the focus can still move to a map that is partly off the screen.
- A second click later than 500 ms after an outline was closed is an ordinary click and zooms
  the map.
- A device with a coarse pointer and a keyboard gets only the touch hint, shown and announced,
  although Enter on the map still marks a corner there.
- At 1024 px only about two cards are visible beside the map.
- The price in an English card is written with a no-break space ("$38 000"), as in the catalog
  card, while the count above the list uses the number format of the locale
  ([1000](1000-property-card.md)).
- No grouping of points. Two points 5 to 7 px apart still cover each other. On a phone most
  markers are points, because the cap of 50 does not shrink with the screen. At the lowest
  zoom the map shows density only (3 or 4 labels).
- On a phone a point can lie under an area button or the hint and cannot be pressed there:
  only labels and tails keep clear of the buttons.
- The label of a property inside a drawn area can hang over the outline.
- The 50 newest properties of a large area are an arbitrary sample of it; the text says so.
- With an area set that holds more than 50 properties, the others can be reached only by
  drawing a smaller area.
- The map does not fit itself to the area after "Done".
- A selected label may cover its neighbours.
- Up to 100 links in the Tab order (markers, then cards). There is no skip link.
- "Done" is four Tab stops after the map while drawing.
- Under the map a card revealed by a tap on its marker stays below the fold.
- While an area is drawn the cards of the last answer stay links, although the markers stop
  being keyboard stops.
- The mouse wheel zooms the map and can catch a visitor who scrolls the page.
- One finger on the map moves the map, not the page.
- A pinch zooms the map while an area is drawn (kept on purpose: it is the only finger zoom
  while one finger marks corners).
- A hairline light seam can appear between rows of tiles at a fractional pixel offset on a
  screen with a device pixel ratio of 1. No fix was found that holds at every offset.
- The Leaflet credit has no flag image: its prefix is rebuilt as a plain link.
- `switch_to_locale()` on the server needs the language pack; without it the cards come in the
  locale of the site ([0102](0102-property-search-api.md)).
- A script that focuses "Draw area" and activates it in the same task still scrolls the page
  in WebKit. Nothing in the block or the theme does that.
- One WebKit scenario of the list in `tests/e2e/map.spec.js` (a focused card while the window
  gets narrow) has failed intermittently in CI. It is not fixed.

Gaps against the plan and the prototype (`docs/prototype/Map.dc.html`):

- The prototype has one row of buttons over the map; the block has two rows, because "Done"
  must come after the map in the document for the Tab order.
- The prototype buttons have an icon and a green fill; the block has text buttons in the base
  color, and "Done" in the contrast color.
- The prototype shows a count line under the page title; the block shows the count at the top
  of the list.
- The prototype card is a price, facts and an address; the block shows the compact property
  card with its title as `h2`.
- The prototype has an empty-state box with a heading; the block has one sentence in the
  status text.
- The prototype list is 380 px; the block list is 320 to 380 px.
- The map radius is 14 px (the `large` token), the prototype has 16 px.
- The prototype labels the "Clear" button with one word; the block says "Clear area".
- The plan's technology table still names a polygon drawing plugin; the area is drawn without
  one. The plan's stage 2 checklist still has "map search page by the prototype" unchecked.

Never verified:

- Touch on a real phone (gestures are emulated in Chromium and WebKit on a desktop; a swipe and
  a pinch in Chromium only).
- A screen reader. Safari and Firefox by hand.
- The look of labels, tails, the outline and the cross over real tiles, judged by eye.
- Inserting a new map block in the editor and saving the page.
- The reset of the state when the map element leaves the page (no test; nothing on the site
  removes the block).
- Almost every browser scenario runs with reduced motion emulated; the animated map is not
  covered.

Open decisions:

- The height of the map block on screens lower than the map.
- Whether two fingers should do nothing while an area is drawn.
- A skip link over the markers and the cards.
- A tile provider for a site with real traffic.
- Lighthouse limits for the map search page.

---

## Acceptance criteria

- [x] The block is registered with interactivity support, one script module and one front-end
  stylesheet (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyMapBlockTest.php`)
- [x] The context has the keys `center`, `zoom`, `maxZoom`, `bounds`, `restUrl`, `language`,
  `locale`, `perPage`, `texts` in this order; `bounds` equals `POLYGON_BOUNDS`, the center is
  inside it and `perPage` does not exceed the page limit of the search
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyMapBlockTest.php`)
- [x] "Draw area" is before the map and "Done" after it in the markup; "Done", "Clear area",
  "Try again", the loading text, the list and "Show all" are hidden in the server HTML; the
  block has exactly one `role="status"`
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyMapBlockTest.php`)
- [x] The map element has `role="region"`, a name and the directives `showMap`, `drawMarkers`
  and `drawArea` (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyMapBlockTest.php`)
- [x] The stylesheet of the card block is enqueued with the map, and the `<noscript>` text links
  to the catalog (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyMapBlockTest.php`)
- [x] The build emits `build/property-map/view.js` and `view.css` (`.github/workflows/ci.yml`)
- [x] The request carries `polygon` of the visible area, `per_page=50`, `lang` of the page and
  the seven `_fields`; several moves in a row make one request (`tests/e2e/map.spec.js`)
- [x] Markers are links named by price and title; the pointer and the focus select them
  (`tests/e2e/map.spec.js`)
- [x] The map cannot leave the box of the search, and an area at its edge is not asked for
  twice (`tests/e2e/map.spec.js`)
- [x] A late answer does not replace a newer one; a failed request shows the text and "Try
  again", which repeats it and gives the focus to the map (`tests/e2e/map.spec.js`)
- [x] In a crowd of 50 markers at 1280 and 375 px no two labels touch, none is cut by an edge
  or lies under a control, no point is under a label, and every marker gets a label when
  focused (`tests/e2e/map.spec.js`)
- [x] With a finger the first tap on a point shows its price and the second opens the property
  (`tests/e2e/map.spec.js`)
- [x] The list shows one card per marker from the same request; selection works both ways
  without moving the focus; a card with a script, an event handler, a `javascript:` address, a
  frame or an animated SVG runs nothing (`tests/e2e/map.spec.js`)
- [x] The list says that it is loading, empty or failed, and keeps the previous cards dimmed
  while a request runs (`tests/e2e/map.spec.js`)
- [x] The list is beside the map at 1440 and 1024 px and scrolls to the card of a focused or
  rested-on marker without moving the page; at 375 px it is under the map with 10 cards and
  "Show all" (`tests/e2e/map.spec.js`)
- [x] The focus stays in the block when an answer hides the list or "Show all"
  (`tests/e2e/map.spec.js`)
- [x] With the real search the list has as many cards as markers, in the language of the page
  (`tests/e2e/map.spec.js`)
- [x] A drawn area is sent as a valid closed ring, limits the search until it is cleared, and
  moving the map with an area set sends nothing (`tests/e2e/map-area.spec.js`)
- [x] A crossing outline, two corners and Escape leave the search as it was and send nothing
  (`tests/e2e/map-area.spec.js`)
- [x] An area can be drawn from the keyboard with Tab, arrow keys and Enter
  (`tests/e2e/map-area.spec.js`)
- [x] An outline of 110 corners is sent with at most 100 vertices (`tests/e2e/map-area.spec.js`)
- [x] A click on the first corner closes the outline, and the second click of a double click
  does nothing (`tests/e2e/map-area.spec.js`)
- [x] No price label lies under a button of the area or under the hint
  (`tests/e2e/map-area.spec.js`)
- [x] A refusal outlives a zoom that began before it and not a later move
  (`tests/e2e/map-area.spec.js`)
- [x] A click on a zoom button leaves the page where it is, and the hint of a drawing is inside
  the viewport at 1440 x 900 (`tests/e2e/map-area.spec.js`)
- [x] While drawing, a press on a marker marks a corner and opens nothing
  (`tests/e2e/map-area.spec.js`)
- [x] `getArea()` clamps, rounds, drops repeats, simplifies to 99 vertices and refuses crossing
  outlines, and still produces the fixture `tests/fixtures/drawn-area.txt` of the plugin
  (`web/app/plugins/mb-real-estate/blocks/property-map/area.test.mjs`)
- [x] The search answers 200 for that fixture and for the whole box with the marker fields
  (`web/app/plugins/mb-real-estate/tests/Integration/Rest/PropertiesPolygonTest.php`)
- [x] `getPolygon()` cuts the visible area to the box and `getPriceLabel()` shortens prices
  (`web/app/plugins/mb-real-estate/blocks/property-map/markers.test.mjs`)
- [x] The placement rules hold: the order of places, the gap, the cover of a point, tails,
  controls, the selected label, spread points
  (`web/app/plugins/mb-real-estate/blocks/property-map/placement.test.mjs`)
- [x] `cleanCard()` leaves a card of the server unchanged and drops everything outside the
  allow-list (`web/app/plugins/mb-real-estate/blocks/property-map/cards.test.mjs`)
- [x] A visitor reaches the map from the footer, draws an area searched by the real search,
  and a marker opens its property (`tests/e2e/journey.spec.js`)
- [ ] The state is reset when the map element leaves the page (no automated test)
- [ ] A response with status 503 is shown as a failed request with "Try again" (no automated
  test for 503; status 500 is covered in `tests/e2e/map.spec.js`)
- [ ] A swipe does not move the map and a pinch zooms it while drawing, in WebKit (no automated
  test; Chromium only in `tests/e2e/map-area.spec.js`)
- [ ] The map and its markers behave correctly with animations on (no automated test)
- [ ] The editor shows the placeholder of the block (no automated test)
- [ ] The map search page meets Lighthouse limits (no automated test; the page is not in the
  Lighthouse list)
