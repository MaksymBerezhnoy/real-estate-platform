# 1006 Agencies block

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #69, #85, #94, #107, #113, #158, #166, #167, #173; plan section on design (row
  of the home page) and stage 3 (the aggregator); prototype `docs/prototype/Main.dc.html` (section
  `#agencies`)
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1004 Property summary](1004-property-summary.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

`mbre/agencies` is a dynamic block that lists real estate agencies as cards. A card shows the
initials of the agency in place of a logo, its name, the number of its properties for sale and a
link to the catalog filtered by the agency. The agencies with the most properties for sale come
first.

An agency is a term of the taxonomy `mbre_agency` (see [0002](0002-property-data-model.md)). The
number of properties comes from the search index, not from the term count of WordPress (see
[0100](0100-property-search-index.md)). The list is built by `MB\RealEstate\Grid\AgencyList`; the
block template only prints it.

The theme uses the block twice: four agencies in the "Agencies in the catalog" section of the
home page, and all agencies (up to 24) on the page of agencies (see
[0005](0005-site-pages-and-templates.md)).

Registration: the block is built from `web/app/plugins/mb-real-estate/blocks/agencies` into
`build/agencies`, and `MB\RealEstate\Blocks\BlockRegistrar` registers every built directory with
a `block.json` on `init` (see [0001](0001-platform-overview.md)).

---

## Goals

- Show which agencies sell in the catalog and how much each one sells.
- Lead from an agency to its properties: the catalog with the agency filter, in the language of
  the page.
- Show a number that equals the number of results behind the link.
- Never link to an empty catalog while the index can answer.
- Keep one limit of the number of agencies for the server and the editor.

## Non-goals

- No page of an agency: the archive of an agency term redirects to the filtered catalog (see
  [1001](1001-property-grid.md)).
- No phone, address, logo or description on a card. The phone of an agency is shown on the page
  of a property (see [1004](1004-property-summary.md)).
- No pagination and no search of agencies. The limit is 24.
- No choice of agencies by hand and no other order.
- No translation of agency names: they are proper names shared by both languages.
- No data from other sites of a network. The aggregator of stage 3 is planned, not built.
- No JavaScript on the front end.

---

## User-facing behavior

- The block is a list of cards. A card has:
  - a square with the initials of the agency, hidden from screen readers;
  - the name of the agency as a heading;
  - the line "N properties" (plural by language, the number formatted by the locale), when the
    index can answer;
  - the link "All properties of the agency". For a screen reader the link text ends with the name
    of the agency, so the links of the list differ.
- The link opens the catalog of the current language filtered by the agency. The catalog shows
  the agency as a filter that can be removed.
- Order: the number of properties for sale, largest first; agencies with the same number go by
  name.
- An agency without a property for sale in the language of the page is not listed.
- The block shows at most `count` agencies, and `count` is brought into 1 to 24.
- Without any agency to show the block prints nothing at all. A heading that the template puts
  above the block stays.
- The cards stand in columns at least 300 px wide. Four cards form two rows of two where only
  three would fit on a line, so no row has a single card.

---

## Data model

`block.json` (`web/app/plugins/mb-real-estate/blocks/agencies/block.json`):

| Field | Value |
| --- | --- |
| `name` | `mbre/agencies` |
| `apiVersion` | 3 |
| `category` | `theme` |
| `attributes.align` | string, default `wide` |
| `attributes.count` | integer, default `3`: number of agencies, 1 to 24 |
| `attributes.headingLevel` | integer, default `3`: level of the agency names, 2 to 6 |
| `supports` | `align: [ "wide" ]`, `anchor: true`, `html: false` |
| `example` | `{ "viewportWidth": 1200 }` |
| `editorScript` | `file:./index.js` |
| `style` | `file:./style-index.css` |
| `render` | `file:./render.php` |

There is no `save` function; the post content keeps only the block comment with its attributes.
The block uses no block context.

`block.json` has no `minimum` and `maximum` for `count` on purpose: WordPress replaces a value
that breaks the schema with the default, so 99 would show 3 agencies instead of 24.

Constant: `AgencyList::MAX_COUNT = 24`
(`web/app/plugins/mb-real-estate/src/Grid/AgencyList.php`). The demo catalog has 20 agencies, and
the page of agencies shows them all.

---

## Server-side contract

### `AgencyList::find( int $count ): list<array{term: WP_Term, total: int|null}>`

1. Reads the terms of `mbre_agency` with `get_terms()`: `hide_empty` true, ordered by name.
   Anything but a list gives an empty result.
2. Asks the index for the numbers:
   `PropertySearch::count_by_agency( IndexLanguage::current() )`. It returns the number of index
   rows per `agency_id` with `lang` equal to the language of the page and `is_sold = 0`, or null
   when the index is not filled or the query fails.
3. When the numbers are known, keeps only the agencies that have one.
4. Sorts by the number, largest first. The sort is stable, so equal agencies keep the order of
   their names. Without the numbers the term count of WordPress is used for the order.
5. Returns the first `max( 1, min( 24, $count ) )` agencies, each with its term and its number,
   or null in place of the number.

Consequences:

- The number of an agency is the number of results of a catalog search by that agency in the
  same language: both read the index with the same conditions.
- A property with several agencies counts for one of them, the one with the lowest term ID,
  because the index row stores only that one (see [0100](0100-property-search-index.md)).
- While the index cannot answer, no number is printed: the term count includes sold properties
  and both languages, and a wrong number is worse than none. The order then follows the term
  count, and an agency whose properties are all sold stays in the list.

### Template

Source: `web/app/plugins/mb-real-estate/blocks/agencies/render.php`.

```
<div class="mbre-agencies [alignwide]">
  <ul class="mbre-agencies__list" role="list">
    <li class="mbre-agencies__card">
      <div class="mbre-agencies__header">
        <span class="mbre-agencies__initials" aria-hidden="true">KN</span>
        <div class="mbre-agencies__about">
          <h3 class="mbre-agencies__name">Name</h3>
          <p class="mbre-agencies__total">12 properties</p>
        </div>
      </div>
      <a class="mbre-agencies__link" href="{catalog}?mbre_agency_id={term ID}">All properties of
        the agency<span class="screen-reader-text"> Name</span></a>
    </li>
  </ul>
</div>
```

- `count` defaults to 3 when the attribute is missing or not an integer.
- The heading element is `h{headingLevel}`; a level that is not an integer from 2 to 6 gives
  `h3`.
- The name is the term name with HTML entities decoded, printed through `esc_html()`.
- Initials: `Initials::of()` (`src/Card/Initials.php`): the first letters of the first two
  words, or the first two letters of a single word, in upper case. An apostrophe is part of a
  word, and a number counts as a word.
- Number line: `_n( '%s property', '%s properties', $total )` with the number from
  `LocalNumber::format()`. Not printed when the number is null.
- Link: `CatalogTerms::url( $term )`, which is the archive link of `mbre_property` for the
  current language with the query argument `mbre_agency_id` set to the term ID. The agency filter
  itself belongs to [1001](1001-property-grid.md).
- `role="list"` is set because Safari does not announce a list without markers as a list.
- When `AgencyList::find()` returns nothing, the template prints nothing, not even the wrapper.

### Language

- The taxonomy `mbre_agency` is not translated by Polylang: one term serves both languages (see
  [0003](0003-languages-and-translations.md)). The name on an English page is the same text as on
  a Ukrainian page.
- The number and the list depend on the language: only index rows of the language of the page
  count.
- The link leads to the catalog of the language of the page, `/properties/` or `/en/properties/`
  on the demo site.

### Queries and caching

- The block has no cache of its own: no transient and no object cache key.
- With a cold object cache and an index that is not filled the block makes three queries, for
  any number of agencies: the IDs of the terms, the terms and the state of the index. With a warm
  cache it makes none.
- When the index is filled, one more query runs on every render: the `GROUP BY agency_id` count
  on the index table. It is not cached.

---

## Admin area/Editor contract

Source: `blocks/agencies/edit.js`, `blocks/agencies/index.js`,
`web/app/plugins/mb-real-estate/src/Editor/BlockSettings.php`.

- `index.js` registers the block with `registerBlockType( metadata.name, { edit: Edit } )` and no
  `save`.
- Sidebar panel "Settings":

| Control | Attribute | Rule |
| --- | --- | --- |
| "Number of agencies" | `count` | A slider from 1 to `window.mbreAgenciesSettings.maxCount`. A reset gives the default of `block.json`, 3. |
| "Heading level" | `headingLevel` | A list from H2 to H6 (`editor/heading-options.js`): one level below the heading above the agencies. |

- The limit comes from PHP. `BlockSettings::print_settings()` runs on
  `enqueue_block_editor_assets` and adds the inline script
  `window.mbreAgenciesSettings = { "maxCount": 24 };` before the editor script of the block (the
  handle from `generate_block_asset_handle( 'mbre/agencies', 'editorScript' )`). `edit.js` has no
  copy of the number.
- Without that global (for example a build without the service) the editor does not fail: the
  slider goes up to 100, the default of `RangeControl`, and the server still applies its limit.
- The canvas shows the server render through `ServerSideRender` with `count` and `headingLevel`,
  wrapped in `Disabled` so that the links cannot be followed.
- When the server prints nothing, the placeholder says "The agencies appear when they have
  published properties."
- The toolbar offers the wide alignment; the HTML anchor is in the "Advanced" panel.

---

## Frontend/runtime contract

- Assets: the style `style-index.css` on pages that render the block and in the editor; the
  editor script `index.js` in the block editor. No view script.
- The block has no `__js` classes and no data attributes for scripts.
- Colors, spacing, radii and font sizes come from `theme.json` through the WordPress CSS
  variables.
- Layout (`blocks/agencies/style.scss`): the wrapper is a size container
  (`container-type: inline-size`). The list is a grid of
  `repeat( auto-fill, minmax( min( 300px, 100% ), 1fr ) )`. When the container is 940 px to
  1259.98 px wide and the list has exactly four cards, the grid has two columns.
- A long name wraps anywhere, so it does not widen its card.
- Accessibility: a real list with `role="list"`; the names are headings of the chosen level; the
  initials are `aria-hidden`; every link has a unique name through its hidden suffix.
- The block works the same without JavaScript.

---

## Performance considerations

- The cost does not grow with the number of agencies: a fixed number of queries, and one
  aggregate query on the index.
- The aggregate query reads the rows of one language that are for sale and groups them by
  agency. It runs on every view of the home page and of the page of agencies. Its time on the
  catalog of 10 000 properties was not measured apart.

---

## Security considerations

- Term names are printed as text through `esc_html()`; the link passes `esc_url()`; the heading
  tag passes `tag_escape()` after a check against the allowed levels.
- The inline settings are encoded with `wp_json_encode()` and `JSON_HEX_TAG`.
- The block takes no input from the visitor. `count` and `headingLevel` are editor settings and
  are still limited on the server.
- The list is public data: agencies with published properties. The numbers come from the index,
  which holds only public properties (see [0100](0100-property-search-index.md)).

---

## Known limits and open decisions

- Accepted limits:
  - 24 agencies and no pagination. Enough for the demo catalog of 20; a bigger catalog needs
    pagination (#158).
  - While the index cannot answer, the order uses the term count, which includes sold
    properties and both languages, and an agency with only sold properties is listed with a link
    to an empty catalog (#173).
  - `hide_empty` of WordPress hides an agency only when it has no published property at all.
    Whether a property is for sale and in which language is decided by the index.
  - The count query is not cached.
  - "Квартал 44" gives the initials "К4": a number counts as a word (#69).
  - The heading above the block and its intro belong to the template, so they stay when the block
    prints nothing (#69).
  - The new settings were not tried by hand in the editor, and the block was not checked with a
    screen reader or on a real phone (#113, #167, #173).
- Gaps:
  - The prototype calls the section "Agencies of the network" and gives each agency a sentence
    about itself and its own site. There is no network before stage 3, so the section is
    "Agencies in the catalog" and a card has no sentence (#69). The plan promises a block
    "Agencies of the network" that reads the network in stage 3; that is not built.
  - The prototype shows three agencies; the home page shows four with a link to all of them.
- Open decisions:
  - Agency names stay Ukrainian on English pages. The reference data of the generator has an
    English name for every agency, but the shared term has one name (see
    [0103](0103-demo-data-generator.md)). Noticed after stage 1, not decided; transliteration was
    left out of the design fixes on purpose.

---

## Acceptance criteria

- [x] Agencies with more properties come first, equal ones go by name, and agencies with no
  published property are skipped (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] With a filled index a card shows the number of properties for sale, sold ones do not count,
  and an agency with only sold properties is not listed
  (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] Without the index no number is printed and the order comes from the term counts
  (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] `count_by_agency()` counts by language, leaves out sold properties, equals the total of a
  search by that agency and returns null without the index
  (`tests/Integration/Search/PropertySearchTest.php`)
- [x] The names have the chosen heading level, the third one by default and instead of a wrong
  one (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] The number of agencies stays between 1 and 24; a value that is not an integer gives the
  default 3 (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] A card has the initials hidden from screen readers, the name and exactly one link, to the
  catalog filtered by the agency, with the name as a hidden suffix
  (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] A name with markup is printed as text (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] Without agencies, or with empty ones only, there is no markup at all
  (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] The number of queries does not grow with the agencies, and a warm cache needs none while
  the index is not filled (`tests/Integration/Blocks/AgenciesBlockTest.php`)
- [x] The editor gets `maxCount` equal to `AgencyList::MAX_COUNT`, and `edit.js` reads it by that
  name (`tests/Integration/Editor/BlockSettingsTest.php`)
- [x] The default `count` of `block.json` is inside the limits of the server
  (`tests/Integration/Editor/BlockSettingsTest.php`)
- [x] The settings service is registered when the plugin boots
  (`tests/Integration/PluginLoadedTest.php`)
- [x] Agencies are not a translated taxonomy (`tests/Polylang/LanguagesTest.php`)
- [x] The home page shows four agencies and a link to the page of all agencies when that page
  exists (`tests/Integration/Theme/HomePageTest.php`)
- [x] The page of agencies shows every agency of the demo reference data with its name as a
  level 2 heading (`tests/Integration/Theme/PagesTest.php`)
- [x] A click on an agency of the home page opens the catalog with the agency filter, every card
  there names that agency, and removing the filter gives more results (`tests/e2e/home.spec.js`)
- [x] The four cards of the home page fill their rows from 600 to 1440 px, in both languages
  (`tests/e2e/home-layout.spec.js`)
- [x] The links of the page of agencies are large enough for a finger on a phone, in both
  languages (`tests/e2e/touch.spec.js`)
- [ ] The number on a card of an English page counts only English properties (no automated test
  of the block; the count by language is covered in
  `tests/Integration/Search/PropertySearchTest.php`)
- [ ] The link of a card on an English page leads to the English catalog (no automated test)
- [ ] The slider of the editor goes from 1 to 24 and saves `count` (no automated test)
- [ ] The block lists the agencies of every site of the network (not implemented: stage 3)
