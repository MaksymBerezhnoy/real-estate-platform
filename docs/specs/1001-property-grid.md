# 1001 Property grid

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #28, #31, #32, #42, #43, #44, #52, #57, #64, #65, #67, #71, #76, #92, #96, #106,
  #109, #113, #118, #124, #133, #162, #164, #169, #171, #172, #192, #197;
  `docs/project-plan.md`, the paragraphs on the catalog page and on the filter panel on a phone,
  and week 3, days 1 and 5; prototype `docs/prototype/Catalog.dc.html`
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0105 SEO](0105-seo.md)
  - [1000 Property card](1000-property-card.md)
  - [1002 Property search form](1002-property-search-form.md)
  - [1008 Property map](1008-property-map.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

`mbre/property-grid` lists properties as cards. It is one block with three modes:

1. **Plain**: a fixed number of unsold properties in one sort order (the "New properties" row of
   the home page).
2. **Catalog**: the same list with a filter panel, a sort control, a result counter and
   pagination. The state lives in the query string. With JavaScript the block updates without a
   page load through the Interactivity API router; without it the panel is a plain GET form.
3. **Similar**: properties like the current one, with a heading and a link to the district
   (the property page).

The block decides which properties are shown; how one property looks is decided by the card
block saved inside it ([1000 Property card](1000-property-card.md)). All three modes read the
search index through the search service of [0102](0102-property-search-api.md); the REST search
route is not called by this block.

Sources: `web/app/plugins/mb-real-estate/blocks/property-grid/` (block files) and
`web/app/plugins/mb-real-estate/src/Grid/` (PHP). The catalog page that hosts the block is the
archive of the property post type ([0005](0005-site-pages-and-templates.md)).

---

## Goals

- A filtered catalog is an address: it can be shared, bookmarked, indexed and opened without
  JavaScript, and the server renders it.
- With JavaScript a filter, a sort order or a page changes the block without a page load, keeps
  the keyboard focus sensible and tells screen readers the new number of properties.
- The panel always shows exactly the filters that produced the results. A value the panel cannot
  show is not applied.
- The number of database queries does not depend on the number of cards.
- A grid without the panel never shows an error: while the index cannot answer it reads the
  posts.
- One card template: the saved inner card block is repeated for every property.

## Non-goals

- The search itself, its SQL and the REST route: [0102](0102-property-search-api.md).
- Building cards from JSON on the client. Decision (2026-12-14): the router navigates and the
  server renders the region, so there is one source of markup. The price is that each change
  loads the HTML of the whole page.
- A list of agencies in the panel. An agency filter exists only as a link target.
- Free-form numbers for price and area. They are lists; a value outside the lists is accepted
  only from the address.
- Filtering by the features of a property.
- More than one grid with a panel on a page: two panels would read the same parameters.
- Showing sold properties.

---

## User-facing behavior

### Modes

| Mode | Attributes | What is listed |
| --- | --- | --- |
| Plain | `showFilters` and `similar` false | The first `count` unsold public properties of the page language in the order `sort`. The query string is ignored. Without properties only the empty wrapper is printed. |
| Catalog | `showFilters` true, `similar` false | One page of `count` properties that match the filters of the query string; `sort` is the default order. |
| Similar | `similar` true (wins over `showFilters` and `sort`) | Up to `count` newest unsold properties of the same type and district as the current property, with a price from 70% to 130% of its price, without the current one. Prints nothing at all when there is nothing to show. |

When sorting a plain grid by price or by area, properties without that value are left out.

### Filter panel (catalog mode)

`web/app/plugins/mb-real-estate/blocks/property-grid/filters.php`. The form has
`role="search"` and the name "Property filters". Control IDs are `{grid id}-{field}`.

| Control | Parameter | Element | Options and rules |
| --- | --- | --- | --- |
| Text | `mbre_text` | `input type="search"` | Placeholder "District, street or title". Searches titles, addresses and district names ([0102](0102-property-search-api.md)). |
| Filters button | - | `button`, `aria-expanded`, `aria-controls` | "Filters" or "Filters (N)". Shown below 600 px when scripts run; see "Phones". |
| Property type | `mbre_type` | `select` | "All types", then the types in use. |
| District | `mbre_district` | `select` | "All districts", then the second-level locations in use. A city and a part of a district are not options. |
| Price from, to | `mbre_price_min`, `mbre_price_max` | two `select` | "Price from" / "Price to", then 60 000, 100 000, 150 000, 200 000, 300 000, 500 000 as "From $60 000" / "Up to $60 000". |
| Area from, to | `mbre_area_min`, `mbre_area_max` | two `select` | "Area from" / "Area to", then 40, 60, 80, 100, 150, 200 as "From 40 m²" / "Up to 40 m²". |
| Floor from, to | `mbre_floor_min`, `mbre_floor_max` | two `input type="number"` in a `fieldset` "Floor" | `min="1"`, `max="200"`, `step="1"`. See "Floors". |
| Rooms | `mbre_rooms` | radio buttons in a `fieldset` "Number of rooms" | "All", 1, 2, 3, "4+" (4 means four or more). |
| Show | - | `button type="submit"` | Hidden once the script works. |
| Reset the filters | - | link | Shown when any filter is active. Keeps the sort order. |
| Agency | `mbre_agency_id` | hidden input, text "Agency: {name}", link "Remove the agency filter" | Shown only when an agency is chosen through the address. |
| Counter | - | text | "Properties found: N" in the number format of the language. |
| Show on the map | - | link | Shown when the site has a map page; see "Extensibility". Carries no filters. |
| Sort order | `mbre_sort` | `select` with a visible label | "Newest first", "Cheapest first", "Most expensive first", "Largest first". |

- The lists of types and districts hold only terms that have properties. A term chosen through
  the address is added to its list while it is chosen, even without properties, so the result is
  an empty list and not the whole catalog.
- A price or an area chosen through the address that is not one of the list steps (for example
  `mbre_price_max=90000` from the AI search) is added to both lists of its range in its place.
- A reversed range (from above to) is put in order by the server: the panel, the links and the
  search get the ordered values.
- The two bounds of a range count as one filter.

### Floors

- A floor is one to three ASCII digits and a number from 1 to 200 (`MetaKey::Floor`). Leading
  zeros are allowed (`007`). The server (`GridFilters::floor()`) and the script
  (`blocks/property-grid/floor.mjs`) apply the same rule and share the test fixture
  `web/app/plugins/mb-real-estate/tests/fixtures/floors.json`.
- A wrong floor is explained next to its field: `Floor "from": enter a whole number from 1 to
  200.` (and the same for "to"; the source string has typographic quotes). The field gets
  `aria-invalid="true"` and is described by the message through `aria-describedby`.
- A wrong floor from the address does not filter and is not put into any link. The field shows
  it again when it is a string of up to nine digits, so that the visitor can correct it;
  anything else leaves the field empty with the same message.
- While a floor is wrong, the script applies no filter at all: a change of another control or
  Enter moves the focus to the first wrong floor. Decision (2026-12-22): applying the rest
  would show results that do not match the panel.
- The message appears after a pause in typing (400 ms) or when the visitor leaves the field, and
  goes away with the first right value. It waits until the mouse button is released (one second
  at most), so that the layout shift does not swallow a click on another control.
- A screen reader hears the message once, through the live region of WordPress.
- A reversed range typed by the visitor is swapped in the fields only when the visitor leaves
  both fields; the search is the same in both orders.
- When a floor bound is applied, the panel says "Houses are not shown: they have no floor." Both
  fields are described by this hint while it is there.

### Results

- Counter: "Properties found: N", or "The search is not available right now".
- Pagination (`blocks/property-grid/pagination.php`), shown from two pages: "Previous" (not on
  the first page), the first page, the neighbours of the current page, the last page, an
  ellipsis for gaps, "Next" (not on the last page). The current page has
  `aria-current="page"`. The accessible names are "Previous, page N" and "Next, page N". On a
  page after the last one "Previous" leads to the last page.
- Messages instead of an empty list (`blocks/property-grid/message.php`):

| Situation | Title | Extra |
| --- | --- | --- |
| The index cannot answer | "Please try again in a few minutes" | HTTP 503 |
| Page after the last one | "This page does not exist" | link "Go to the first page"; HTTP 404 |
| The page has rows, but none is public any more | "The properties on this page are no longer available" | |
| Filters are active, nothing found | "No properties match these filters" | advice by filter: price to or district: "Try a higher price or another district."; else text: "Try other words or fewer filters."; else "Try fewer filters."; link "Reset the filters" |
| No filters, nothing found | "There are no properties yet" | |

### Without a page load

With the script running (see "Frontend/runtime contract"):

- A change of a list, a radio button or the sort order applies at once. Typing in the text or a
  floor field applies after a pause of 400 ms. The focus stays on the control.
- The address changes with every applied filter. Typing replaces the history entry, and so does
  a change of the same control within one second (stepping through options with arrow keys);
  any other change adds an entry. Back and Forward restore the panel, the list, the counter and
  the address.
- While a new page is loading the results are dimmed and marked busy.
- After a page link the focus moves to the results region and the region scrolls into view.
  After "Reset the filters" or "Remove the agency filter" the focus moves to the panel.
- After each change a screen reader hears the counter text.
- What the visitor typed or chose while an answer was on its way is kept: a late answer does not
  take it back.
- A click with a modifier key or another mouse button is left to the browser (new tab).

### Phones

Below 600 px, when scripts run, the text field and the "Filters" button stay above the results
and the other filters open under the button. The button shows the number of chosen filters
among type, district, rooms and the three ranges; the text and the agency are not counted. The
panel stays open while its filters change the results. A wrong floor opens the panel and keeps
it open until it is corrected. Without scripts there is no button and every filter is in sight.

The grid style "Row on a phone" (`is-style-row`) turns a plain grid into one row that scrolls
sideways below 600 px, with a part of the next card in sight.

### Notice from the AI search

When the AI mode of the search form opens the catalog, the panel shows one line above the
filters that says how the phrase was understood, announces it, takes the focus and (for a parsed
phrase) opens the filters on a phone. The line disappears with the first change and is not shown
again on reload. See "Frontend/runtime contract" and
[1002 Property search form](1002-property-search-form.md).

---

## Data model

### Block attributes

`web/app/plugins/mb-real-estate/blocks/property-grid/block.json`. Nothing else is stored except
the saved inner card block.

| Attribute | Type | Default | Limits and meaning |
| --- | --- | --- | --- |
| `count` | integer | 8 | Number of properties, or properties per page in catalog mode. Clamped to 1..24 by the server (`PropertyGridQuery::MAX_COUNT`). |
| `sort` | string | `newest` | One of `newest`, `price-asc`, `price-desc`, `area-desc` (`MB\RealEstate\Search\SearchSort`). An unknown value means `newest`. Ignored in similar mode. |
| `headingLevel` | integer | 3 | Heading level of the card titles, 2 to 6; another value gives `h3`. In similar mode 3 to 6 (another value gives 3), and the block heading is one level higher. |
| `showFilters` | boolean | false | Catalog mode. |
| `similar` | boolean | false | Similar mode. |
| `align` | string | `wide` | `wide` or none (`supports.align: ["wide"]`). Chooses the `sizes` of the photos. |
| `className` | string | - | Core attribute. `is-style-row` selects the "Row on a phone" style. |

Other `block.json` fields:

| Field | Value |
| --- | --- |
| `name`, `apiVersion` | `mbre/property-grid`, 3 |
| `supports` | `align: ["wide"]`, `html: false`, `interactivity: true` |
| `usesContext` | `postId`, `postType` (similar mode) |
| `providesContext` | `mbre/headingLevel` from `headingLevel` |
| `allowedBlocks` | `mbre/property-card` |
| `styles` | `default` ("Grid", default), `row` ("Row on a phone") |
| `variations` | `similar` ("Similar Properties"): `similar: true`, `count: 4` |
| `editorScript` | `file:./index.js` |
| `viewScriptModule` | `file:./view.js` |
| `style` | `file:./style-index.css` |
| `render` | none: the plugin registers a render callback |

### Query string contract (catalog mode)

`web/app/plugins/mb-real-estate/src/Grid/GridFilters.php`. Every parameter has the prefix
`mbre_` (`GridFilters::PREFIX`); the rest of the name is a field of the search criteria. All
values are untrusted. A value that is not accepted is ignored without an error, so that the
panel never hides an active filter. Arrays are ignored.

| Parameter | Accepted value | Notes |
| --- | --- | --- |
| `mbre_text` | string | Invalid UTF-8 is dropped; cut to 200 characters; only spaces means none. |
| `mbre_type` | ID of a property type term, written as a plain integer | Replaced by its translation in the page language first. |
| `mbre_district` | ID of a second-level location term | Translated like the type. A city or a part of a district is ignored. |
| `mbre_agency_id` | ID of an agency term | Not `mbre_agency`: that is the query var of the taxonomy. |
| `mbre_price_min`, `mbre_price_max` | plain integer from 1 to 1 000 000 000 | No sign, leading zero, fraction or exponent. |
| `mbre_area_min`, `mbre_area_max` | plain integer from 1 to 100 000 | Whole square meters. |
| `mbre_floor_min`, `mbre_floor_max` | one to three digits, 1 to 200 | A refused value is explained in the panel. |
| `mbre_rooms` | `1`, `2`, `3`, `4` | 4 means four or more. |
| `mbre_sort` | a `SearchSort` value other than the default of the block | The default order has the empty value. |
| `mbre_page` | integer from 1 | Anything else means page 1. Above the last page: the "does not exist" message and 404. Capped at 100 000. |

- No filter parameter equals a public query var of WordPress (a test guards this).
- Links built by the block (`GridFilters::url()`, `reset_url()`, `url_without()`) are relative:
  `?` followed by the route parameters and the non-empty filters. Page 1 has no `mbre_page`.
  Other parameters of the address (for example `utm_*`) are not repeated.
- Plain permalinks: `web/app/plugins/mb-real-estate/src/Grid/RouteParameters.php` returns the
  public query vars that WordPress took from the address to find the page (such as
  `post_type=mbre_property` or `page_id=7`). They go first into every link and into the form as
  hidden inputs. Left out: `paged`, `page`, `cpage`, `preview`, `preview_id`, `preview_nonce`,
  `feed`, `embed`, `tb`, `replytocom`, `error`, `s`. With pretty permalinks, and inside a REST
  response, the list is empty.

### Term links

`web/app/plugins/mb-real-estate/src/Grid/CatalogTerms.php`:

- `CatalogTerms::url( WP_Term $term ): ?string` returns the catalog address with the filter of a
  term: `mbre_type` for a property type, `mbre_district` for a location, `mbre_agency_id` for an
  agency, null for another taxonomy. A city gives the catalog without a filter; a part of a
  district gives its district.
- The archives of the taxonomies `mbre_property_type`, `mbre_location` and `mbre_agency`
  redirect to that address (`template_redirect`, priority 9, status 302, one hop). Feeds and
  searches are not redirected.
- The three taxonomies are left out of the sitemap.

---

## Server-side contract

### Classes

| Class (`web/app/plugins/mb-real-estate/src/Grid/`) | Responsibility |
| --- | --- |
| `PropertyGrid` | Render callback of the block. `render( array $attributes, string $content, WP_Block $block ): string` starts an output buffer before the search, builds the data with `view()` and prints the template `build/property-grid/render.php`. `view( array $attributes, WP_Block $block, array $query ): ?GridView` reads the attributes, chooses the mode, runs the search, sends the HTTP status and renders the cards; null means "print nothing". |
| `GridView` | Data of the template: `items` (rendered cards), `panel`, `all_url`, `heading_level`, `is_row`. |
| `GridPanel` | Data of catalog mode: `id`, `filters`, `criteria`, `result`; `is_out_of_range()`, `found()`, `map_url()`. |
| `GridFilters` | Options and chosen values of the panel from the query string, the search criteria and the links. Public: `options`, `values`, `name()`, `types()`, `districts()`, `highest_prices()`, `rooms()`, `criteria()`, `wrong_floors()`, `is_active()`, `count_hidden()`, `url()`, `reset_url()`, `url_without()`. |
| `PropertyGridQuery` | IDs of plain mode: `ids( int $count, SearchSort $sort ): list<int>`, `clamp_count()`, `MAX_COUNT = 24`. |
| `SimilarProperties` | `find( int $post_id, int $count ): ?array{ids, url}`. |
| `GridStatus` | `send( bool $is_unavailable, bool $is_out_of_range )` and `is_own_page()`. |
| `GridImageSizes` | `for_align( string $align, bool $is_row = false ): string`, the `sizes` attribute of the card photos. |
| `RouteParameters` | `all(): array<string, string>`, see "Query string contract". |
| `CatalogTerms` | Term links and redirects, see above. |
| `CatalogArchive` | Answers the main query of the property archive with no posts and no SQL (`posts_pre_query`): the grid reads the index instead. As a result `/properties/page/2/` and `?paged=2` are 404. See [0005](0005-site-pages-and-templates.md). |
| `CatalogMenuLink` | Completes navigation links to the catalog while it is open, so that WordPress marks them as current. See [0004](0004-theme-design-system.md). |
| `PublicListings` | Keeps non-public properties out of archives, feeds and the sitemap. See [0002](0002-property-data-model.md). |
| `AgencyList` | Belongs to [1006 Agencies block](1006-agencies-block.md). |

The block templates (`render.php`, `filters.php`, `header.php`, `message.php`,
`pagination.php` in `blocks/property-grid/`) only print: they read no request data, send no
status and create no service. `render.php` receives one variable, `$mbre_grid` (`GridView`).

Registration: `MB\RealEstate\Blocks\BlockRegistrar` registers the block with the render callback
`PropertyGrid::render()` and with `skip_inner_blocks`, so WordPress does not render the saved
card one extra time. The grid object is built in the plugin bootstrap
(`web/app/plugins/mb-real-estate/mb-real-estate.php`) with the same search service as the REST
route. The built template must match the PHP code: run `npm run build` after changing either.

### Rendering the cards

- The template of every item is the first saved inner block named `mbre/property-card`; other
  inner blocks are ignored. Without a saved card (the editor preview) a default card is used.
- `CardCache::prime()` is called once for the IDs of the page.
- Each card is rendered with the context `postId`, `postType`, `mbre/headingLevel` and
  `mbre/imageSizes`. A property that is no longer public renders an empty card and is skipped.
- `sizes` strings (`GridImageSizes`), which repeat the columns of the stylesheet:
  - wide: `(min-width: 1320px) 300px, (min-width: 1240px) calc(25vw - 30px), (min-width: 936px)
    calc(33.33vw - 32px), (min-width: 632px) calc(50vw - 36px), calc(100vw - 48px)`
  - content width: `(min-width: 808px) 368px, (min-width: 632px) calc(50vw - 36px),
    calc(100vw - 48px)`
  - row style: the prefix `(max-width: 599px) min(300px, 84vw), `.

### Markup

```
div.wp-block-mbre-property-grid.mbre-property-grid   (catalog mode: the router region)
  div.mbre-property-grid__header                     (similar mode: heading and link)
  form.mbre-property-grid__panel                     (catalog mode)
  div.mbre-property-grid__results[role=region]       (catalog mode)
    div.mbre-property-grid__message                  (instead of the list)
    ul.mbre-property-grid__list[data-mbre-cards] > li.mbre-property-grid__item > card
    nav.mbre-property-grid__pages
```

In plain and similar mode the list stands directly in the wrapper. The attribute
`data-mbre-cards` marks a list that has cards.

### Reading the index

All modes call `PropertySearch::search()` with the language of the page
(`IndexLanguage::current()`); see [0102](0102-property-search-api.md) for what it returns.

| Mode | Index answers and is complete | Index answers but may lack properties | Index cannot answer |
| --- | --- | --- | --- |
| Plain | index | posts (`WP_Query`) | posts (`WP_Query`) |
| Catalog | index | index, without a hint to the visitor | message, HTTP 503, `Retry-After: 60` |
| Similar | index | index | nothing is printed |

- The fallback of plain mode selects published properties without a password that are not sold,
  in the language of the page, with the same order as the index (equal values by ID). It prints
  nothing and never changes the status.
- Similar mode compares by the values of the index row of the current property
  (`RowBuilder::build()`): it needs a public property with a type, a district and a price above
  0. Price limits are whole dollars inside 70% and 130%. It asks for `count * 3 + 1` newest
  properties and chooses those whose cover files do not repeat, or at least do not stand side by
  side. The link "All properties in the district" is `CatalogTerms::url()` of the district. A
  sold property still shows similar ones.

### HTTP status

`GridStatus::send()` runs in catalog mode: 503 with `Retry-After: 60` when the index cannot
answer, 404 for a page after the last one, both with `nocache_headers()`. The page is still
rendered with its message. The status is set only for the grid of the requested page: not in
REST, feeds, WP-CLI or the editor preview, not for a grid in the content of a post listed inside
another page.

### Hooks

| Hook | Type | Arguments | Contract |
| --- | --- | --- | --- |
| `mbre_grid_page_shown` | action | `GridPanel $panel` | Fires in catalog mode when the grid of the requested page has its answer, before the head of the page is printed. The SEO services read the filters from it ([0105](0105-seo.md)). |
| `mbre_map_url` | filter | `mixed $url` (starts as `''`) | Address of the map search page in the language of the visitor. Only a whole `http` or `https` address with a host gives the "Show on the map" link; anything else gives no link. The theme answers it ([0005](0005-site-pages-and-templates.md)). |

---

## Admin area/Editor contract

`web/app/plugins/mb-real-estate/blocks/property-grid/edit.js`, `preview.js`, `index.js`.

InspectorControls, one panel "Properties":

| Control | Component | Attribute | Shown |
| --- | --- | --- | --- |
| "Similar to the current property" | `ToggleControl` | `similar` | always |
| "Show filters" | `ToggleControl` | `showFilters` | not in similar mode |
| "Number of properties" / "Properties per page" | `RangeControl`, 1 to `maxCount` | `count` (reset gives the default 8) | always |
| "Sort order" | `SelectControl` with `sortOptions` | `sort` | not in similar mode |
| "Card heading level" | `SelectControl`, H2 to H6 (H3 to H6 in similar mode) | `headingLevel` | always |

- Settings from PHP: `MB\RealEstate\Editor\BlockSettings`
  (`web/app/plugins/mb-real-estate/src/Editor/BlockSettings.php`) prints
  `window.mbreGridSettings = { maxCount: 24, sortOptions: [ { value, label } ] }` before the
  editor script of the block, on `enqueue_block_editor_assets`. The editor script has no
  fallback copies of these values.
- Inner blocks: `useInnerBlocksProps` with the template `[ [ 'mbre/property-card' ] ]`,
  `templateLock: 'all'`, mounted but hidden. `save` returns `<InnerBlocks.Content />`, so the
  post stores only the block comment with its attributes and the card template.
- Preview: the server render of the block through `useServerSideRender` (not the
  `ServerSideRender` component), printed as raw HTML inside `Disabled`. Only the attributes that
  change the picture are sent: `count`, `sort`, `showFilters`, or in similar mode `similar`,
  `count`, `headingLevel` with the preview arguments of the current property
  ([1009](1009-property-editor-panels.md)). The last preview stays on screen, dimmed, while a
  new one loads.
- An empty grid is recognised by the absence of the `data-mbre-cards` attribute in the response
  (`blocks/property-grid/has-cards.mjs`), never by a CSS class. Then a placeholder is shown:
  "There are no published properties to show.", or for similar mode a text that names the
  conditions. With `showFilters` the server explains an empty result itself.
- Similar mode outside a property shows a placeholder: "The properties similar to the current
  one appear here on the page of a property."
- The preview shows properties in the language of the edited post
  ([0003](0003-languages-and-translations.md)).
- The view script does not run in the editor: the panel in the preview is inert.

---

## Frontend/runtime contract

### Assets

- `build/property-grid/view.js` as a script module (`viewScriptModule`, module ID
  `mbre-property-grid-view-script-module`), built with `@wordpress/scripts
  --experimental-modules`. WordPress enqueues it for every grid, also without the panel.
- Loaded on demand with dynamic imports: `@wordpress/interactivity-router` (first navigation)
  and `@wordpress/a11y` (first announcement).
- `build/property-grid/style-index.css`.

### Store `mbre/property-grid`

Server state (`wp_interactivity_state()` in `render.php`, catalog mode only):

| Key | Content |
| --- | --- |
| `state.notices` | Fixed texts by name: `parsed`, `unrecognised`, `unavailable`, `plain`, `empty`. |

The store has no derived state. Everything else is the local context of one grid
(`data-wp-context` on the wrapper, printed by the server):

| Context key | Type | Meaning |
| --- | --- | --- |
| `id` | string | Grid ID, also the router region ID. |
| `text` | string | Applied text, as typed. |
| `lists` | object | Applied values of the `select` controls by parameter name. |
| `floorMin`, `floorMax` | string | Applied floors, or a refused floor to show next to its error. |
| `errors` | `{ floorMin, floorMax }` | Error texts, empty when right. |
| `invalid` | `{ floorMin, floorMax }` | `true` or `null` (no attribute). |
| `found` | string | Counter text to announce. |
| `isBusy` | boolean | A navigation is under way. |
| `isLive` | boolean | The script works: hides "Show", sets `novalidate`. False in server markup. |
| `isOpen` | boolean | Filters open on a phone. True from the server when a floor is wrong. |
| `focusOn` | `''`, `'results'`, `'panel'` | Where to move the focus after the next render. |
| `notice` | string | Text of the AI search notice. |

Actions:

| Action | Bound to | Does |
| --- | --- | --- |
| `navigate( href, { replace, reload } )` | called by other actions | Marks the grid busy, loads the router and navigates without its own announcement. Returns whether no newer navigation replaced it. If the router cannot be loaded, the form falls back to plain behavior and, with `reload`, the address is opened the usual way. |
| `submit` | form `submit` | Stops at a wrong floor, otherwise navigates to the form address. |
| `change` | form `change` | Checks a floor field that was left; for other controls navigates, replacing the history entry for a step within 1 s. |
| `type` | `input` of text and floor fields | Mirrors the value into the context, waits 400 ms and navigates with `replace`. |
| `leaveFloors` | `focusout` of the floor fieldset | Swaps a reversed range when both fields are left. |
| `toggleFilters` | Filters button | Opens or closes the filters; does not close over a wrong floor. |
| `changePage` | page links, "Go to the first page" | Follows the link through the router, then focuses the results. |
| `reset` | reset links, "Remove the agency filter" | Follows the link, then focuses the panel. |
| `showCard` | `focusin` of a row-style list | Scrolls the card that the keyboard reached fully into view. |
| `restore` | `window` `pageshow` | Clears the busy state of a page restored from the back-forward cache. |
| `leave` | `window` `popstate` | Drops what was typed and not applied. |

Callbacks:

| Callback | Directive | Does |
| --- | --- | --- |
| `followServer` | `data-wp-watch` on the wrapper | Runs after every navigation. Clears busy, writes the server values into the lists, the text and the floors (unless the form has something newer), opens the panel when the server says so, announces `found` (not on the first run) and sets `isLive`. |
| `showNotice` | `data-wp-init` on the notice line | Reads and removes the session storage entry `mbre_search_notice` (`{ url, notice }`). When `url` equals the current address and `notice` is a key of `state.notices`, shows and announces that text, focuses the panel and, for `parsed`, opens the filters. |
| `focusResults`, `focusPanel` | `data-wp-watch` | Move the focus when `focusOn` asks for it. |

Timing constants in `view.js`: typing pause 400 ms, step window 1000 ms, longest click 1000 ms.

### Router region and navigation

- The block wrapper carries `data-wp-interactive="mbre/property-grid"` and
  `data-wp-router-region="{id}"`. The ID comes from `wp_unique_prefixed_id(
  'mbre-property-grid-' )` and is the same for the same page with another query string.
- A navigation fetches the HTML of the new address and replaces the content of the region with
  the server markup of that page. Nothing is rendered on the client. The panel, the notice line,
  the map link, the messages, the list and the pagination are all server markup inside the
  region.
- The form address is built from `FormData` without empty fields
  (`blocks/property-grid/navigation.mjs`, `getFormUrl()`), so it equals what the server links
  to.
- The heading of the catalog is a second router region owned by the theme and
  [0105 SEO](0105-seo.md): it and the `<title>` follow the filters (type, district, page).

### Script hooks

The grid has no `__js` classes. The script finds elements by data attributes and element types,
never by a styling class:

| Hook | On | Used for |
| --- | --- | --- |
| `data-mbre-cards` | the list of cards | The editor preview tells an empty grid from one with cards. |
| `data-mbre-context="{key}"` | text and floor inputs | The context key of a typed field. |
| `data-mbre-error="{text}"` | floor inputs | Marks a floor field and carries its error text. |
| `select` (by `name`), `input[type="radio"]:checked`, `li` | inside the block | Syncing the lists, keeping unsent radio choices, scrolling a card. |

### Accessibility

- The panel is a `search` landmark; the results are a named `region` ("Found properties") with
  `aria-busy` while loading; the pagination is a `nav` named "Pages".
- Lists without a visible label have a visually hidden `label`; their first option names them.
  Floors and rooms are `fieldset` elements with visible legends.
- Controls are at least 48 px high, page links at least 44 px.
- Announcements use the polite live region of `@wordpress/a11y`; the router's own announcement
  is turned off.
- Focus outlines use the `primary` color of the theme. A wrong floor has the `error` color on
  its border and a text message; the error never relies on color alone.

### Progressive enhancement

- Without JavaScript the panel is a plain `GET` form with the "Show" button, the page links and
  the reset links are ordinary links, a phone shows every filter, and the browser validates the
  floor range itself. A wrong floor in the address is explained by the server.
- Until the script starts, `isLive` is false and the "Show" button is visible.
- When the router module cannot be loaded, the "Show" button comes back and the form and links
  work as plain navigation.

---

## Extensibility

- `mbre_grid_page_shown` and `mbre_map_url`: see "Hooks".
- `CatalogTerms::url()` is the way for other code to link to a filtered catalog.
- `GridFilters::types()`, `districts()`, `rooms()`, `highest_prices()` and `GridFilters::PREFIX`
  are reused by the search form so that both offer the same values
  ([1002](1002-property-search-form.md)).

---

## Performance considerations

- Plain mode, measured on a local site with 9 698 properties and four cards: the index answers
  in about 1.3 ms, the `WP_Query` fallback in 7 to 30 ms depending on the sort order.
- The number of queries of a grid does not depend on `count` in any mode. Similar mode with a
  warm object cache runs two queries, both to the index.
- The search counts the total in similar mode although the block does not use it.
- A filter change downloads the HTML of the whole catalog page.

---

## Security considerations

- The query string is public, read-only input: no nonce applies. Every value is validated
  against the options of the panel or a strict number format before it reaches the search, and
  escaped when printed (`esc_attr`, `esc_html`, `esc_url`; route parameters in hidden inputs
  with `esc_textarea`).
- The context JSON is encoded with `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP`.
- The AI notice is never text from the address or from the parser: the script picks one of the
  fixed server texts by name, and only when the stored address equals the current one.
- Password-protected properties are not in the index, so they are neither counted nor shown.
- `mbre_map_url` is accepted only as an absolute `http(s)` address and passed through
  `sanitize_url()`.

---

## Known limits and open decisions

Accepted limits:

- Plan deviation, recorded in the plan: the panel navigates with the router instead of calling
  the REST route.
- In catalog mode properties with an unknown price (0) stay in the list and come first in
  "Cheapest first"; a plain grid sorted by price leaves them out.
- An incomplete index is shown in the catalog without a hint to the visitor.
- Any floor bound hides all houses (their floor is 0). The panel says so.
- Price and area are lists: a price such as 175 000 cannot be chosen in the panel.
- A term whose properties are all sold is still offered and finds nothing.
- Links of the grid drop parameters that are not filters or the route. On a page with
  `preview`, `page` or `s` in the address a grid link leaves that state. The theme has the
  panel only on the catalog.
- A term archive redirect drops other parameters and `/page/2/` of a term leads to the first
  page of the catalog. A WordPress search on the archive (`?s=`) shows the whole catalog; the
  catalog has its own text filter.
- A mouse click held longer than one second after typing a wrong floor can be lost. Opening the
  sort list right after a wrong floor moves the field under the open list.
- The mouse wheel over a focused floor field changes its value.
- Until the script has loaded on a phone, the "Filters" button is there but does nothing; if the
  file fails to load it stays so.
- The "Show" button is visible until the script starts: one small shift of the panel.
- Between 600 and about 800 px an unfiltered catalog is one row taller, because "Number of
  rooms" does not fit beside the floors. At 320 px a long sort order can be cut in its list.
- Similar mode does not compare the number of rooms.
- The view module is loaded for a grid without the panel too.
- The catalog filters are not carried over to the map link: the map has no filter panel.
- `mbre_page` beyond 100 000 is treated as 100 000.

Gaps against the prototype (`docs/prototype/Catalog.dc.html`):

- The prototype panel has text, type, district, one "price to" list with five steps (up to
  300 000), rooms and a "Reset" button. The code adds "price from", a 500 000 step, area from
  and to, floor from and to and the agency line, and draws the reset as a text link.
- The area filter that the plan promised and an earlier review found missing is implemented as
  two lists (#172).
- The prototype pagination has page numbers and "Next" only; the code adds "Previous" and the
  ellipsis.
- The prototype link is named "Map search"; the code says "Show on the map", mirroring "Show
  as a list" on the map page.
- The placeholder of the text field is "District, street or title"; the prototype says "search
  by street or title".
- On a phone the prototype stacks the filters; the code hides them behind a button (recorded in
  the plan).

Not verified:

- A real phone, a real screen reader, Firefox.
- A browser with plain permalinks; Polylang with plain permalinks.
- Choosing a list value with the keyboard in an automated browser.
- The editor by hand: the sidebar controls, the preview states (loading, error, empty) and the
  hidden card in the List View. One browser test inserts the grid and reads its preview, in
  Chromium on the CI site only.

Open decisions (raised in review, not decided by the owner):

- Whether the catalog filters should be carried to the map page once the map has filters.
- Whether similar properties should also match the number of rooms.

---

## Acceptance criteria

- [x] `count` is clamped to 1..24 and is 8 by default
  (`web/app/plugins/mb-real-estate/tests/Unit/Grid/GridLimitsTest.php`,
  `web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The saved card is rendered once per property; without a saved card a default one is used;
  other inner blocks are ignored
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The grid passes the heading level and the photo `sizes` to its cards, and `sizes` matches
  the columns at every width
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`,
  `web/app/plugins/mb-real-estate/tests/Unit/Grid/GridImageSizesTest.php`)
- [x] The number of queries does not grow with the number of cards
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] A plain grid ignores the query string and lists only public, unsold properties in the
  chosen order
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`,
  `web/app/plugins/mb-real-estate/tests/Integration/Grid/PropertyGridQueryTest.php`)
- [x] Without the index, or with an incomplete one, a plain grid shows the same properties from
  the posts and prints no error
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/PropertyGridQueryTest.php`)
- [x] Every filter parameter changes the list, stays chosen in the panel and is kept by the page
  links (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`,
  `web/app/plugins/mb-real-estate/tests/Integration/Grid/GridFiltersTest.php`)
- [x] A value that the panel cannot show is not applied
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/GridFiltersTest.php`)
- [x] No filter parameter is a public query var of WordPress
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/GridFiltersTest.php`)
- [x] A chosen term without properties stays chosen and gives an empty result
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/GridFiltersTest.php`)
- [x] A price or an area outside the lists becomes an option in its place; a reversed range is
  put in order (`web/app/plugins/mb-real-estate/tests/Integration/Grid/GridFiltersTest.php`)
- [x] A wrong floor stays in its field with a message, does not filter and is not in any link
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The server and the script accept the same floors
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/GridFiltersTest.php`,
  `web/app/plugins/mb-real-estate/blocks/property-grid/floor.test.mjs`)
- [x] A floor bound shows the hint about houses
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The chosen agency is named, kept by the form and the pages and removed by its own link
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The pagination has "Previous" and "Next" with full names, an ellipsis for far pages, and
  no link to a previous page on the first one
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] A page after the last one sends 404 and an index that cannot answer sends 503, only for
  the grid of the requested page
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The empty state names the reason and its advice follows the chosen filters
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] Text printed while the cards are rendered stays inside the block
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/PropertyGridTest.php`)
- [x] With plain permalinks every link and the form lead to the page they are on
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/RouteParametersTest.php`,
  `web/app/plugins/mb-real-estate/blocks/property-grid/navigation.test.mjs`)
- [x] The archive of a type, a location or an agency redirects to the filtered catalog in one
  hop (`web/app/plugins/mb-real-estate/tests/Integration/Grid/CatalogTermsTest.php`)
- [x] Similar properties have the same type and district and a price from 70% to 130%, skip the
  current property and avoid equal covers side by side
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/SimilarPropertiesTest.php`)
- [x] Similar mode prints nothing without a public property, a type, a district, a price, the
  index or a card
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/SimilarPropertiesTest.php`)
- [x] The wrapper of catalog mode is one router region whose context carries the applied values
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The map link is printed once, only for an absolute `http(s)` address from `mbre_map_url`
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyGridBlockTest.php`)
- [x] The editor gets `maxCount` and `sortOptions` from PHP and reads them by these names
  (`web/app/plugins/mb-real-estate/tests/Integration/Editor/BlockSettingsTest.php`)
- [x] The editor preview finds the cards by `data-mbre-cards`, whatever the classes are
  (`web/app/plugins/mb-real-estate/blocks/property-grid/has-cards.test.mjs`)
- [x] A filter, a page link, "Previous" and Back change the catalog without a page load and keep
  the filter (`tests/e2e/catalog.spec.js`)
- [x] Typing filters after a pause and Back does not walk through the letters
  (`tests/e2e/catalog.spec.js`)
- [x] A wrong floor is explained once to a screen reader and stops every filter until it is
  corrected; a click that follows it is not lost (`tests/e2e/catalog.spec.js`)
- [x] A late answer does not take back what the visitor has chosen since
  (`tests/e2e/catalog.spec.js`)
- [x] Without JavaScript the filter works through "Show" and the pages through links
  (`tests/e2e/catalog.spec.js`)
- [x] On a phone the first property is on the first screen, the filters open with a button that
  counts them and stay open over a wrong floor; without JavaScript every filter is in sight
  (`tests/e2e/filters.spec.js`)
- [x] A screen reader hears the number of properties after a search (`tests/e2e/filters.spec.js`)
- [x] The catalog shows and announces the notice of the AI search and drops it after a change
  (`tests/e2e/ai-search.spec.js`)
- [x] The editor preview of a grid on an English page shows English properties
  (`tests/e2e/editor.spec.js`)
- [ ] After a page link the focus moves to the results, after a reset to the panel (no
  automated test)
- [ ] The sidebar controls of the editor change the attributes and the preview (no automated
  test)
- [ ] The "Row on a phone" style scrolls one row of cards sideways below 600 px (no automated
  test for the layout; the markup is covered by `PropertyGridBlockTest`)
