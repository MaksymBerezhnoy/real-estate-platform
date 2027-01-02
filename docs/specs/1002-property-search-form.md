# 1002 Property search form

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #63, #172, #192, #196, #201; `docs/project-plan.md`, week 4, day 3 and stage 2,
  day 7; prototype `docs/prototype/Main.dc.html` (the search panel of the home page)
- Related:
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0106 AI search phrase parser](0106-ai-search-phrase-parser.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1008 Property map](1008-property-map.md)

---

## Summary

`mbre/property-search` is the search form of the home page and of the "page not found" page. It
prints one white panel; the photo and the heading around it belong to the page
([0005](0005-site-pages-and-templates.md)). The form never shows results itself: it opens the
catalog, and the filter panel of the catalog shows what was searched
([1001 Property grid](1001-property-grid.md)).

The form has two modes:

- **Classic**: a text field and four lists. It is a plain `GET` form that the browser submits to
  the catalog address of the current language. It needs no script.
- **AI search**: one field for a request in the visitor's own words. The script sends the phrase
  once to the parse route ([0106](0106-ai-search-phrase-parser.md)) and opens the catalog with
  the filters read from it. This mode exists only when the phrase parser has a language model to
  call, and only when the script runs.

Sources: `web/app/plugins/mb-real-estate/blocks/property-search/` and
`web/app/plugins/mb-real-estate/src/Ai/SearchMode.php`. The block has no PHP class of its own:
its lists come from `MB\RealEstate\Grid\GridFilters`.

---

## Goals

- A visitor starts a search from the home page and lands in the catalog with the same filters
  chosen in its panel.
- The form offers exactly the values that the catalog accepts.
- The classic mode works without JavaScript and adds no script to the page.
- The AI mode costs one request to the parser per phrase, and the visitor always ends up with a
  usable catalog: parsed filters, a text search, or the whole catalog.
- The answer of the parser is treated as untrusted data.
- The API key of the language model never reaches the page: the form learns only whether the
  mode is offered.
- Switching the mode moves nothing below the form.

## Non-goals

- Showing results or recognised filters in the form. Decision (2026-12-29): the filter panel of
  the catalog is the display of what was understood. The "Recognised" chips of the prototype
  that change while typing would mean a model call per keystroke.
- The parse route, its limits and the model: [0106](0106-ai-search-phrase-parser.md).
- The query string parameters: [1001](1001-property-grid.md) owns their names and validation.
- A lowest price, an area or a floor in the classic mode: they are in the catalog panel.
- A link to the map search from the form.
- Block settings: the block has no attributes.

---

## User-facing behavior

### Classic mode

Title: "Search by parameters". Fields, in this order:

| Field | Parameter | Element | Options |
| --- | --- | --- | --- |
| Text | `mbre_text` | `input type="search"` | Placeholder "District, street or title". |
| District | `mbre_district` | `select` | "All districts", then the districts in use (`GridFilters::districts()`). |
| Property type | `mbre_type` | `select` | "All types", then the types in use (`GridFilters::types()`). |
| Rooms | `mbre_rooms` | `select` | "Rooms: all", 1, 2, 3, "4+" (`GridFilters::rooms()`). |
| Price to | `mbre_price_max` | `select` | "Price to", then "Up to $60 000" ... "Up to $500 000" (`GridFilters::highest_prices()`). |
| Search | - | `button type="submit"` | - |

- The labels of the fields are visually hidden, so the first option of each list says what the
  list is about.
- "Search" opens the catalog of the current language with the chosen values in the query string.
  An empty form opens the whole catalog. Empty parameters stay in the address
  (`?mbre_text=&mbre_district=...`); the catalog ignores them.
- The form always starts empty.

### AI mode

Shown only when the mode is offered (see "Server-side contract") and the script has started.

- A switch with two buttons, "Classic" and "AI search", stands beside the title. The "AI search"
  button has a sparkles icon. The pressed button is the current mode.
- In the AI mode the title is "Describe what matters to you" and the form shows: a field for the
  phrase (its placeholder is the first example), the button "Find", a status line and "Try:"
  with three example phrases:
  - "Two rooms in Podil up to 120,000"
  - "House in Holosiiv up to 300,000"
  - "Three rooms in Obolon from 80 m²"
- An example fills the field and moves the focus there. It does not send.
- The chosen mode is remembered for the browser tab session. The phrase is not.
- "Find" (or Enter):

| Situation | What the visitor gets |
| --- | --- |
| Phrase of spaces only | Status "Type what you are looking for." Nothing is sent. (A truly empty field is stopped by the browser: it is `required` in this mode.) |
| Waiting | Status "Reading your request..." (the source string ends with an ellipsis character), the field is read-only, the button and the switch look busy and ignore presses. A second "Find" sends nothing. |
| Filters were read | The catalog opens with them in the address; the catalog says "Your request was turned into the filters below. Change any of them if they are not what you meant." |
| Only words were kept, or the parser refused the phrase (HTTP 400) | The catalog searches the phrase as text and says "Your request was searched as text." |
| Nothing was recognised, but words remain | Text search; "No filters were found in your request, so it was searched as text." |
| Nothing was recognised and no words remain (for example "!!!") | The whole catalog; "Nothing to search by was found in your request, so the whole catalog is shown." |
| The parser is unavailable: fallback answer for another reason, a 5xx, no network, not JSON, no answer in 10 s, or the request part of the script did not load | Text search with the phrase as typed; "The AI search is not available right now, so your request was searched as text." |
| Too many requests (HTTP 429) | The visitor stays on the form. Status "The AI search has had too many requests. Try again after HH:MM, or search by text now." The examples are replaced by the button "Search by text", which opens the catalog with the phrase as text. |

- The time in the 429 message is the end of the wait from the `Retry-After` header (60 seconds
  when the header is missing), rounded up to the minute and written as a clock time in the
  language of the page.
- The catalog texts above are printed by the grid block; the form only names which one to show.
- Back from the catalog returns a working form. A page restored from the back-forward cache
  stops waiting, and a 429 message left on it is cleared.
- The form is equally tall in both modes and in every state of the AI mode (idle, hint, waiting,
  refusal), at every width.

### When the AI mode is not offered

Without a configured model the form is exactly the classic one: one title, the fields, one
button. It has no switch, no AI part, no interactivity attribute, and its script is not loaded.

---

## Data model

- The block stores nothing: it has no attributes and no saved markup.
- Session storage of the browser tab:

| Key | Value | Written by | Read by |
| --- | --- | --- | --- |
| `mbre_search_mode` | `'ai'` or `''` | the switch | the form on start |
| `mbre_search_notice` | JSON `{ "url": string, "notice": string }` | the form, just before it opens the catalog | the grid block, once, then removed ([1001](1001-property-grid.md)) |

`notice` is one of `parsed`, `plain`, `unrecognised`, `empty`, `unavailable`. The phrase itself
is never stored. When the storage is blocked, the form starts in the classic mode and the
catalog opens without the notice.

---

## Server-side contract

### Block

`web/app/plugins/mb-real-estate/blocks/property-search/block.json`:

| Field | Value |
| --- | --- |
| `name`, `apiVersion` | `mbre/property-search`, 3 |
| `title`, `category`, `icon` | "Property Search", `theme`, `search` |
| `attributes` | none |
| `supports` | `anchor: true`, `html: false`, `interactivity: true` |
| `usesContext`, `providesContext` | none |
| `editorScript` | `file:./index.js` |
| `style` | `file:./style-index.css` |
| `viewScriptModule` | `file:./view.js` (module ID `mbre-property-search-view-script-module`) |
| `render` | `file:./render.php` |

### Rendering

`web/app/plugins/mb-real-estate/blocks/property-search/render.php`:

- The form is `<form role="search" method="get" action="{catalog}">`, named by its title through
  `aria-labelledby`. The title is a paragraph, not a heading.
- `{catalog}` is `get_post_type_archive_link( 'mbre_property' )`, the catalog of the current
  language. Without an archive link the block prints nothing.
- With plain permalinks the archive address has a query string (`?post_type=mbre_property`). A
  `GET` form replaces the query string of its action, so the block repeats those parameters as
  hidden inputs.
- Field names are `GridFilters::PREFIX` and the field (`mbre_text`, `mbre_district`,
  `mbre_type`, `mbre_rooms`, `mbre_price_max`). The option lists come from `GridFilters`, so
  they hold exactly the values the catalog accepts.
- IDs come from `wp_unique_prefixed_id( 'mbre-property-search-' )`: two forms on a page have
  their own labels and titles.
- Building the lists reads the property types and the districts: at most five queries to the
  term tables.

### Offering the AI mode

| Hook | Type | Contract |
| --- | --- | --- |
| `mbre_ai_search_offered` | filter, `bool $is_offered` (starts as `false`) | The block offers the AI mode only when the result is exactly `true`. `MB\RealEstate\Ai\SearchMode::is_offered()` answers with `FilterModel::is_configured()` of the model that the parse route uses, and with `false` when that check throws. The value tells the page nothing about the key except that there is one. |
| `render_block_mbre/property-search` | core filter | `SearchMode::skip_script()` dequeues the view script module when the mode is not offered. |

Whether a model is configured (the `.env` variable and the constant) belongs to
[0106](0106-ai-search-phrase-parser.md).

When the mode is offered, `render.php` adds:

- the server state of the store (`wp_interactivity_state( 'mbre/property-search', ... )`), one
  copy for all forms of the page:

| Key | Value |
| --- | --- |
| `route` | `rest_url( 'mbre/v1/search/parse' )` |
| `request` | Address of `build/property-search/request.js`, with its build version as `ver` |
| `language` | Language code of the page (`IndexLanguage::current()`) |
| `limits` | `{ rooms: 4, price: 1000000000, area: 100000, floor: 200, text: 200 }` |
| `texts` | `{ pending, empty, limited }`: the three status texts; `limited` has `%s` for the time |

- the interactivity attributes of the form and the local context (see "Frontend/runtime
  contract");
- the header with both titles and the switch, a wrapper `__panels` around the classic fields and
  the AI part.

### Interface to the parse route

Owned by [0106](0106-ai-search-phrase-parser.md). The form relies on:

- `POST {route}` with `Content-Type: application/json` and the body `{ "text": phrase, "lang":
  language }`;
- a 2xx JSON answer `{ status, reason, lang, filters }`, where `status` is `parsed` or
  `fallback`, `reason` names why a fallback happened (`nothing_recognised` is the one the form
  tells apart) and `filters` may hold `type`, `district`, `rooms`, `price_min`, `price_max`,
  `area_min`, `area_max`, `floor_min`, `floor_max` (numbers) and `text` (string);
- HTTP 429 with a `Retry-After` header in seconds for too many requests;
- HTTP 400 for a phrase the route refuses.

---

## Admin area/Editor contract

`web/app/plugins/mb-real-estate/blocks/property-search/edit.js` and `index.js`.

- No InspectorControls and no toolbar controls. The only editor setting is the HTML anchor
  (Advanced panel), so that a link can lead to the form.
- The preview is `ServerSideRender` of the same template, wrapped in `Disabled`: the form cannot
  be focused, filled in or submitted. The view script does not run in the editor, so the preview
  shows the classic fields, also on a site with the AI mode.
- The block is registered without `save`: the post keeps only the block comment, and a change of
  the template never invalidates saved blocks.
- The block is used in the theme patterns `hero` (home page) and `page-not-found`.

---

## Frontend/runtime contract

### Assets

| Asset | When it loads |
| --- | --- |
| `build/property-search/style-index.css` | With the block. |
| `build/property-search/view.js` (script module) | Only when the AI mode is offered. |
| `build/property-search/request.js` (script module) | Imported by `view.js` from `state.request` when the first phrase is sent. It is an extra webpack entry (`web/app/plugins/mb-real-estate/webpack.config.js`), not a chunk, to avoid the webpack loader. |

The home page with the AI mode must stay inside the script budget of the Lighthouse check
(92 160 bytes of scripts, [0006](0006-quality-gates-and-ci.md)); a browser test measures it and
checks that `request.js` is not part of the page load.

### Store `mbre/property-search`

State: the server state above (`route`, `request`, `language`, `limits`, `texts`). No derived
state.

Local context of one form (`data-wp-context`):

| Key | Type | Server value | Meaning |
| --- | --- | --- | --- |
| `isLive` | boolean | `false` | The script has started: shows the switch. |
| `isAi` | boolean | `false` | The AI mode is on. |
| `isBusy` | boolean | `false` | A phrase is with the parser. |
| `isLimited` | boolean | `false` | The last phrase was refused for too many requests. |
| `phrase` | string | `''` | Text of the phrase field. |
| `status` | string | `''` | Text of the status line. |

Actions and callbacks (`blocks/property-search/view.js`):

| Name | Bound to | Does |
| --- | --- | --- |
| `callbacks.start` | `data-wp-init` on the form | Sets `isLive`; restores the mode from `mbre_search_mode`. |
| `actions.setMode` | click on a switch button (`value` `''` or `ai`) | Ignored while busy. Sets `isAi`, clears the status and the refusal, stores the mode. |
| `actions.type` | `input` on the phrase field | Mirrors the value into `phrase`; clears the hint (not a refusal). |
| `actions.useExample` | click on an example | Ignored while busy. Copies the example into `phrase` and focuses the phrase field. |
| `actions.submit` | `submit` of the form | In the classic mode does nothing (the browser submits). In the AI mode prevents the submit, asks the parser once and opens the catalog, or shows the refusal. |
| `actions.searchAsText` | click on "Search by text" | Opens the catalog with `mbre_text` set to the phrase. |
| `actions.restore` | `pageshow` on `window` | Only for a page restored from the back-forward cache: aborts the request under way and clears busy, the refusal and the status. |

Directives of the markup: `data-wp-bind--hidden` shows one title, one part and either the
examples or "Search by text"; `data-wp-bind--aria-pressed` marks the mode; `data-wp-bind--value`,
`--required` and `--readonly` drive the phrase field; `data-wp-bind--aria-busy` marks the phrase
line; `data-wp-bind--aria-disabled` marks the buttons while busy; `data-wp-text` fills the
status.

### Asking the parser

`blocks/property-search/request.js`, `ask( state, phrase, catalog, signal )`:

- sends one `fetch` to `state.route`; gives up after 10 000 ms (the server gives the model less);
- returns `{ retryTime }` for a 429, otherwise `{ url, notice }`;
- sends nothing when the form has already stopped waiting.

`blocks/property-search/catalog-url.mjs` turns the answer into an address:

- `readFilters( filters, limits )` reads only the ten known names. A number filter must be a
  JavaScript number, whole, at least 1 and not above its limit from `state.limits` (`type` and
  `district` have no upper limit). Areas are rounded outwards to whole meters (`area_min` down,
  `area_max` up). The text is trimmed and cut to `limits.text` characters, by characters.
  Anything else is left out.
- `readAnswer( status, answer, phrase, limits )` chooses the values and the notice name as in
  the table of "AI mode".
- `getCatalogUrl( catalog, values )` sets each value as `mbre_{field}` on the form action, so the
  query string of plain permalinks is kept and the text is URL-encoded.

Nothing from the answer is printed by the form. The catalog validates its address again like any
other.

### Script hooks

| Class | On | Used for |
| --- | --- | --- |
| `mbre_search_phrase__js` | the phrase field | Moving the focus to it. |
| `mbre_search_examples__js` | the group of examples | Finding whether the focus is on an example before a refusal hides them. |

No style selects these classes, and the script selects no styling class.

### Accessibility

- The form is a `search` landmark named by the visible title of the current mode.
- The switch is a `group` named "Search mode" with two buttons that carry `aria-pressed`. The
  icon is `aria-hidden` and not focusable; the name of the button is its text.
- Every field has a `label`; the labels are visually hidden.
- The status line has `role="status"` and is always in the markup, outside the busy element, so
  a screen reader announces each new text.
- While waiting, only the line of the phrase is `aria-busy`. The buttons use `aria-disabled`,
  not `disabled`, so the focus stays where it is.
- The examples are a `group` labelled by "Try:".
- When a refusal hides the examples while the focus is on one of them, the focus moves to the
  phrase field. A focus elsewhere is left alone.
- The part of the other mode is hidden with the `hidden` attribute and `visibility: hidden`: it
  keeps its room and leaves the tab order and the accessibility tree.
- Keyboard: the switch buttons and the examples are ordinary buttons; Enter in the phrase field
  sends the phrase.
- Fields are 48 px high; the switch buttons, the examples and "Search by text" are at least
  44 px.

### Equal height

`blocks/property-search/style.scss`: the classic fields and the AI part stand in one grid cell
(`__panels`), and both titles stand in one cell, so the taller one sets the size in both modes.
The status line always has the room of one line. After a refusal the hidden examples keep the
room of the status and of themselves for the longer message and "Search by text". The switch
keeps its room before the script shows it; `@media (scripting: none)` removes that room.

### Progressive enhancement

- Without JavaScript the form of any site is the classic one and submits to the catalog. On a
  site with the AI mode the switch and the AI part stay hidden; the phrase field has no `name`,
  so it is never submitted.
- The classic mode with the script running is still a plain form submit.
- If `request.js` fails to load, the phrase goes to the text search.

---

## Performance considerations

- A page whose form does not offer the AI mode loads no script of this block.
- With the mode offered the view module is about 1.5 KB and the request part about 1.8 KB before
  compression; the request part is loaded only by a visitor who sends a phrase.
- One phrase is one request to the parser: the form does not ask while typing and ignores a
  second submit while waiting. Caching and rate limits are on the server
  ([0106](0106-ai-search-phrase-parser.md)).

---

## Security considerations

- The API key stays on the server. The page gets a yes or a no through
  `mbre_ai_search_offered`, the public route address and the limits.
- The answer of the parser is untrusted: only known names and checked numbers become address
  parameters, the text goes through `URLSearchParams`, and no part of the answer is inserted
  into the page. The notice in the catalog is a fixed text chosen by name.
- Term names and the archive link are escaped (`esc_html`, `esc_attr`, `esc_url`), also in the
  hidden inputs.
- The form sends the phrase to the site's own route, which forwards it to the language model
  provider. The page no longer tells the visitor so (see below).

---

## Known limits and open decisions

Accepted limits:

- Decision of the owner (2026-12-30): the note under the examples ("Experimental. Your request
  is sent to a language model...") was removed and nothing replaced it. The README still says
  what is sent.
- After a refusal for too many requests the examples disappear and "Search by text" stands in
  their place. This keeps the height of the form; it was not asked for separately.
- Words that the model drops while it recognises other filters cannot be detected by the form:
  "two rooms near a park" may open the catalog with two rooms only and the "turned into the
  filters" line.
- The mode cannot be switched while a phrase is with the parser; the request is not aborted.
- In a private window that blocks session storage the catalog opens without the notice.
- Without JavaScript on a site with the AI mode the hidden AI part still reserves its room: the
  form is taller than on a site without the mode and the room is empty.
- A browser that does not know the `scripting` media feature keeps the empty room of the switch
  when scripts are off.
- In the shorter mode there is empty room at the bottom of the form (about 50 px at 768 px).
  The status line is tight: 14 px text in a 16 px slot.
- The classic mode has only the highest price; the lowest price, the area and the floors are in
  the catalog.
- Empty parameters stay in the address of a classic search.
- The parameter prefix `mbre_` and the name `mbre_text` are written in `catalog-url.mjs` and
  `view.js` as literals; they repeat `GridFilters::PREFIX`.

Gaps against the prototype (`docs/prototype/Main.dc.html`):

- The prototype classic form has text, type and rooms. The code adds the district and the
  highest price lists.
- The prototype has a link "Draw a search area on the map" under the fields and a row of
  "Popular" district links. The form has neither: the map is reached from the header, the footer
  and the catalog, and the district list replaced the links.
- The prototype shows "Recognised:" chips while typing and a note that AI turns the request into
  catalog filters. Neither exists; the catalog panel shows what was understood.
- The prototype placeholder names "district, street or residential complex"; the search knows
  titles, addresses and district names, so the form says "District, street or title".
- The prototype colors the pressed "AI search" button green; both buttons use the same pressed
  color.
- The examples differ: two of the prototype's mention a park and the metro, which are not
  filters of the catalog.

Not verified:

- A real answer of the parser from the form in a browser: the browser tests always stub the
  route.
- A real restore from the back-forward cache: the tests send `pageshow` with `persisted: true`
  themselves.
- A screen reader, Firefox, a real phone.
- Inserting a new search block in the editor and saving it by hand.
- Widths between the 12 px steps of the height test and above 764 px other than 768, 1024 and
  1440 px.

Open decisions:

- Whether the page should tell the visitor that the phrase is sent to a language model, now that
  the note is gone.

---

## Acceptance criteria

- [x] The submitted classic form opens the catalog with the chosen filters, with pretty and with
  plain permalinks
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] The lists hold exactly the values that the catalog accepts
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] The first option of each list says what the list is about
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] Without a catalog address the block prints nothing
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] Two forms on one page have their own labels, IDs and titles
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] A term name and the archive link with markup are printed as text
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] The block supports an HTML anchor
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] Building the lists takes at most five queries to the term tables
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] Without a model, or when its check throws, the form has no AI markup, no directive and no
  script state
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] With a model the form has the switch, the AI part hidden until the script starts, the
  context, the state keys `route`, `request`, `language`, `limits`, `texts`, and the view module
  in the queue
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] The phrase field has no name, so a form with the AI mode still submits only its classic
  fields (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] The texts of the AI mode are translated into Ukrainian
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertySearchBlockTest.php`)
- [x] Only known filter names and numbers within the limits become catalog values; an area is
  widened to whole meters; the text is cut by characters
  (`web/app/plugins/mb-real-estate/blocks/property-search/catalog-url.test.mjs`)
- [x] Each kind of answer gives the documented catalog values and notice name
  (`web/app/plugins/mb-real-estate/blocks/property-search/catalog-url.test.mjs`)
- [x] A phrase is sent once; a signal aborted before or during the request stops it
  (`web/app/plugins/mb-real-estate/blocks/property-search/request.test.mjs`)
- [x] A parsed phrase opens the catalog with its filters, the notice and the focus on the panel
  (`tests/e2e/ai-search.spec.js`)
- [x] An answer with unknown fields, wrong values or markup in the text is not trusted
  (`tests/e2e/ai-search.spec.js`)
- [x] A phrase that was not parsed is searched as text, a phrase without words opens the whole
  catalog, and each case says only what is true (`tests/e2e/ai-search.spec.js`)
- [x] A parser that does not answer in ten seconds is not waited for
  (`tests/e2e/ai-search.spec.js`)
- [x] A refusal for too many requests names the time to try again and offers the plain search
  (`tests/e2e/ai-search.spec.js`)
- [x] While waiting a second submit sends nothing, and Back returns a working form
  (`tests/e2e/ai-search.spec.js`)
- [x] The English home page asks in English and opens the English catalog
  (`tests/e2e/ai-search.spec.js`)
- [x] The modes are switched and a phrase is sent from the keyboard
  (`tests/e2e/ai-search.spec.js`)
- [x] The form is as tall in the AI mode and its states as in the classic one, in both
  languages, and has the room of the switch before the script shows it
  (`tests/e2e/ai-search.spec.js`)
- [x] A refusal that hides the example in focus sends the focus to the phrase field
  (`tests/e2e/ai-search.spec.js`)
- [x] The scripts of the home page with the AI mode fit the Lighthouse budget and `request.js`
  is not part of the page load (`tests/e2e/ai-search.spec.js`)
- [x] Without JavaScript the form has no switch and searches by its fields
  (`tests/e2e/ai-search.spec.js`)
- [x] A visitor searches from the home page, narrows the results and opens a property
  (`tests/e2e/home.spec.js`)
- [x] Back from the catalog returns the form in the AI mode, without the phrase and without a
  second request (`tests/e2e/ai-search.spec.js`, `tests/e2e/journey.spec.js`)
- [x] The form of the "page not found" page leads to the catalog (`tests/e2e/not-found.spec.js`)
- [ ] The editor preview is inert and shows the classic fields (no automated test)
