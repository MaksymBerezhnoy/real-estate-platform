# 0005 Site pages and templates

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #47, #56, #57, #66, #67, #69, #72, #99, #150, #158, #159, #164, #165, #167, #168,
  #172, #173, #174, #177, #189; plan section on design (table of screens); prototype
  `docs/prototype/Main.dc.html`, `Catalog.dc.html`, `Property.dc.html`, `Map.dc.html`
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0004 Theme design system](0004-theme-design-system.md)
  - [0105 SEO](0105-seo.md)
  - [1000 Property card](1000-property-card.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1002 Property search form](1002-property-search-form.md)
  - [1003 Property gallery](1003-property-gallery.md)
  - [1004 Property summary](1004-property-summary.md)
  - [1005 Mortgage calculator](1005-mortgage-calculator.md)
  - [1006 Agencies block](1006-agencies-block.md)
  - [1007 Photo story](1007-photo-story.md)
  - [1008 Property map](1008-property-map.md)

---

## Summary

This spec describes the screens of the site as compositions: which template serves an address,
which patterns and blocks it is made of, in which order and with which attributes, what a phone
changes, and how each screen compares with the design prototype.

Templates are HTML files in `web/app/themes/mb-real-estate-theme/templates`. A template with text
takes it from a PHP pattern in `patterns/`, because an HTML template cannot translate a string or
build an address. Four screens are real WordPress pages (about, agencies, map search, mortgage):
the page in the database only names a pattern, and the command `wp mbre pages setup` of the plugin
creates it in both languages.

The header, the footer and the design system are in [0004](0004-theme-design-system.md). What a
block does is in its own spec; here only its place and its attributes are stated. Titles,
descriptions and other tags for search engines are in [0105](0105-seo.md); languages are in
[0003](0003-languages-and-translations.md).

---

## Goals

- Every screen of the prototype exists as a template built from blocks, in Ukrainian and English.
- One `h1` on every screen, and a heading order without gaps.
- The order of the parts in the document is the order on the screen at every width: nothing is
  reordered in CSS, so the keyboard and screen readers follow what is seen.
- On a phone the main thing of a screen (the search, the first property, the price) is on the
  first screen.
- A text of a page lives in the repository and is translated like the rest of the theme.
- The pages can be created by one command that is safe to repeat in every deployment.
- A district, a property type and an agency open the catalog with a filter, not a second list.

## Non-goals

- No page templates saved through the Site Editor: the repository is the source.
- No template for a term archive, a search or an author: `index.html` is the fallback.
- No blog design. `single.html` and `index.html` are minimal.
- No pagination on the agencies page (24 agencies at most, the demo catalog has 20).
- The catalog filters are not carried over to the map page.
- No visitor accounts, requests to agencies or forms other than the search and the calculator.

---

## User-facing behavior

### Addresses

| Screen | Ukrainian | English | Template |
| --- | --- | --- | --- |
| Home | `/` | `/en/` | `front-page.html` |
| Catalog | `/properties/` | `/en/properties/` | `archive-mbre_property.html` |
| Property | `/property/{slug}/` | `/en/property/{slug}/` | `single-mbre_property.html` |
| Map search | `/map/` | `/en/map-search/` | `wide-page.html` |
| Agencies | `/agencies/` | `/en/real-estate-agencies/` | `wide-page.html` |
| Mortgage | `/mortgage/` | `/en/mortgage-calculator/` | `page.html` |
| About the project | `/about/` | `/en/about-the-project/` | `page.html` |
| Missing address | any | any under `/en/` | `404.html` |
| Another page | its slug | its slug | `page.html`, or `wide-page.html` when chosen |
| Post | its permalink | its permalink | `single.html` |
| Anything else | - | - | `index.html` |

Every template starts with the template part `header` and ends with the template part `footer`.
Between them is one `main` group with a constrained layout.

### Home

`templates/front-page.html`. WordPress uses it for the front page with any reading settings, so no
page exists for it. `main` has no top padding and a block gap of `100`. Patterns in order:

| # | Pattern | Blocks | Data |
| --- | --- | --- | --- |
| 1 | `mb-real-estate-theme/hero` | `mbre/photo-story` with the hero photo, its two scene files and the places of the photo. Inside: the `h1` "Find your home in Kyiv" (`display`), a subtitle, `mbre/property-search`; then three text steps | static texts; links to the districts `podilskyi` and `obolonskyi` when their terms exist |
| 2 | `mb-real-estate-theme/new-properties` | `h2` "New properties", link "All properties" to the catalog, `mbre/property-grid {"count":4,"className":"is-style-row"}` with `mbre/property-card` | the four newest public properties |
| 3 | `mb-real-estate-theme/districts` | `h2` "Districts of Kyiv", a grid group of four `core/cover` tiles | Podilskyi, Pecherskyi, Dniprovskyi with a photo each, then "All of Kyiv" without a photo |
| 4 | `mb-real-estate-theme/agencies` | group with the anchor `agencies`: `h2` "Agencies in the catalog", a note, link "All agencies", `mbre/agencies {"count":4}` | four agencies |
| 5 | `mb-real-estate-theme/mortgage` | group with the anchor `mortgage`: `h2` "Calculate your monthly payment", a note, `mbre/mortgage-calculator {"headingLevel":3,"showTitle":false}` | the calculator with its own price field, 100000 at first |

- Hero. The attribute `places` holds points of the photo in its own pixels (1920 x 1280): three
  labels (River Station, Poshtova Square, Havanskyi Bridge) and one link for each of the two
  districts with the note "View properties". Each text step is a group with the classes
  `mbre-photo-story__step photo_story_step__js`. Without JavaScript, without WebGL 2 and with
  reduced motion the hero is the photo with the heading and the search (see
  [1007](1007-photo-story.md)).
- District tiles. A tile is a cover with the class `mbre-tile`, a 50% `contrast` layer and one
  link that covers the whole tile. The link opens the catalog filtered by the district. The fourth
  tile (`mbre-more-tile`, `primary`, with an arrow) opens the whole catalog. A district without a
  term in the language of the page has no tile; without any district the whole section is not
  printed. The photos are decorative (`alt=""`).
- "All agencies" is printed only while the agencies page is readable.
- Headings: one `h1`; `h2` for each section; `h3` for the cards, the agencies and the title of the
  calculator, which is hidden from sight.

Phone (below 600 px): the new properties are one row that scrolls sideways with a part of the next
card in sight; the tiles stand two by two (up to 899 px) and are 120 px high instead of 200; the
calculator has one level of space around its fields. Without the story of the hero the page is
shorter than 4500 px at 320 and 375 px.

### Catalog

`templates/archive-mbre_property.html`. `main` has a padding of `100` above and below.

| # | Part | Attributes | Data |
| --- | --- | --- | --- |
| 1 | pattern `mb-real-estate-theme/catalog-title` | `core/heading` level 1, wide, class `mbre-catalog-title` | the name of the catalog with the chosen type and district, from `MB\RealEstate\Seo\CatalogTitle::of_request()` |
| 2 | `mbre/property-grid` with `mbre/property-card` | `count: 20`, `headingLevel: 2`, `showFilters: true` | the filter panel, the count, the sort order, 20 cards a page, the pagination |

- Without the plugin class the heading is "Real estate for sale in Kyiv".
- The heading is a region of the Interactivity API router, so it follows the filters without a
  page load (see [0004](0004-theme-design-system.md) and [1001](1001-property-grid.md)).
- The cards are `h2`, so the page does not jump from `h1` to `h3`.

Phone: the text field and a "Filters" button with the number of chosen filters stay above the
results and the other filters open under them; the link to the map is a row of its own. All of it
belongs to the block ([1001](1001-property-grid.md)).

### Property

`templates/single-mbre_property.html`. `main` has a top padding of `50`, a bottom padding of `100`
and a block gap of `60`.

| # | Block | Attributes | Shows |
| --- | --- | --- | --- |
| 1 | `core/breadcrumbs` | `showHomeItem: false`, wide, `muted`, `small` | catalog / city / district / title |
| 2 | `mbre/property-gallery` | none | the photos |
| 3 | group `mbre-property` | wide, grid with one column | the three parts below |
| 3.1 | group: `core/post-title` (level 1), `mbre/property-summary {"part":"address"}` | | title and address |
| 3.2 | `mbre/property-summary` | `calculatorAnchor: "mortgage"`, class `mbre-property__price`, part `price` by default | price, price per m2, monthly payment, agency, phone, link to its properties |
| 3.3 | group: `mbre/property-summary {"part":"facts"}`; group `mbre-property__description` with the pattern `mb-real-estate-theme/description-title` (`h2` "About the property") and `core/post-content` (class `property_description__js`, `large`); `mbre/property-summary {"part":"features"}`; `mbre/mortgage-calculator {"anchor":"mortgage"}` | | facts, description, features, calculator |
| 4 | `mbre/property-grid` with `mbre/property-card` | `count: 4`, `similar: true` | similar properties |

- The breadcrumbs go through the city and the district of the property. The plugin service
  `MB\RealEstate\Blocks\PropertyBreadcrumbs` chooses the district and replaces the term addresses:
  the first two items lead to the catalog, the district to the catalog filtered by it.
- The monthly payment of the price panel is a link to `#mortgage`, the anchor of the calculator.
- From 960 px `assets/css/property.css` makes two columns, `minmax(0, 1fr)` and 360 px. The price
  panel takes the right one and stays in view (`position: sticky`, when the screen is at least
  400 px high). Everything else is in the left column. Below 960 px the parts stand in the order
  of the document.
- The description is at most `60ch` wide. Without a description its heading is hidden.
- Headings: `h1` the title; `h2` "About the property", "Features", the calculator.

States:

| State | Page |
| --- | --- |
| Password not entered | the title, the heading of the description and the password form; no price, facts, photos, calculator or similar properties; the breadcrumbs keep the catalog and the title |
| Sold | no calculator and no empty place for it; the similar properties stay |
| Nothing similar | no section and no gap above the footer |
| No description, no data | the page is still rendered; empty parts print nothing |
| Draft preview | title, description and breadcrumbs; no price panel |

Phone (below 600 px): one column; the price comes right after the title and the address; the
gallery shows one photo with the number of all ([1003](1003-property-gallery.md)); the last
breadcrumb, which repeats the title, is hidden. A link of the breadcrumbs keeps a 44 px area for a
finger.

### Map search

Page on `wide-page.html`; content pattern `mb-real-estate-theme/map-page`:

1. `h1`: the page title, wide (from the template).
2. `core/buttons`, wide, with one outline button "Show as a list" that leads to the catalog.
3. `mbre/property-map {"align":"wide"}`: the map, the price markers, the list of cards and the
   drawing of an area ([1008](1008-property-map.md)).

The pattern and the block print no other `h1`. The header marks "Map" here.

### Agencies

Page on `wide-page.html`; content pattern `mb-real-estate-theme/agencies-page`: a wide group with
an intro in `large`, a note that the agencies are invented, and
`mbre/agencies {"count":24,"headingLevel":2}`. Every agency with properties for sale is listed,
the ones with the most properties first.

### Mortgage

Page on `page.html`; content pattern `mb-real-estate-theme/mortgage-page`: an intro in `large`,
`mbre/mortgage-calculator {"showTitle":false}` (its title is the `h1` of the page for sighted
visitors), and a button "Choose a home in the catalog".

### About the project

Page on `page.html`; content pattern `mb-real-estate-theme/about`: what the project is; what is
real and what is invented; "What is inside" (a list of five parts); "How fast the search is" (a
table of four searches with the time of the usual WordPress query and of the index table, in
milliseconds, and the limits of the measurement); "What comes next"; "Read more" (five links to
the public repository, list class `mbre-link-list`). The numbers of the table are translated
strings copied from `docs/benchmarks/scaling.md`.

### Missing address

`templates/404.html`, padding `110`; pattern `mb-real-estate-theme/page-not-found`: `h1` "Page not
found", a note, `mbre/property-search`, and two outline buttons, "Go to the catalog" and "Go to
the home page". The search is the main action. The answer has the status 404.

### Generic templates

| Template | Blocks |
| --- | --- |
| `page.html` | `core/post-title` (level 1, content width), `core/post-content` (full, constrained) |
| `wide-page.html` | the same with a wide title; chosen per page as "Wide page" |
| `single.html` | `core/post-title` (level 1), `core/post-date`, `core/post-content` (full, constrained) |
| `index.html` | pattern `mb-real-estate-theme/posts`: `h1` "Latest posts", `core/query` that inherits the main query (titles as links, date, excerpt), pagination "Newer" and "Older", and "There are no posts yet." |

### Comparison with the prototype

| Screen | The prototype has, the site does not | The site has, the prototype does not |
| --- | --- | --- |
| Home | "Popular" links to five districts under the search; a link "draw a search area on the map" in the form; tiles of Obolonskyi and Holosiivskyi; a sentence under each agency and the heading "Agencies of the network"; a mortgage banner with a button to the calculator | the photo story of the hero with three text steps and district links on the photo; lists of districts and prices in the search form; the tile "All of Kyiv"; four agencies with the number of their properties and the link "All agencies"; the calculator itself in the mortgage section |
| Catalog | the filter panel above the heading; one price limit "up to" | the heading above the panel; price and area "from" and "to", floors, the agency filter; the "Filters" button on a phone; the heading that names the type and the district |
| Property | year of construction among the facts; a table of characteristics (living area, kitchen area, condition, heating, bathroom, parking); a "Nearby" list; the calculator in the right column; "Buy" as the first breadcrumb | features as chips; the property type among the facts; the price panel that stays in view; the calculator as the last part of the left column; one photo on a phone |
| Map search | a summary line with the count under the title; "Show as a list" beside the title; a drawn picture of the city as the map | the button under the title; the count in the text above the list of the block; a real map with OpenStreetMap tiles |
| Header and footer | see [0004](0004-theme-design-system.md) | a "Map" item in the header and "Map search" in the footer |

---

## Data model

### Pages file

`data/pages.json` lists the pages of the theme. Shape of one entry:

```json
"agencies": {
  "pattern": "mb-real-estate-theme/agencies-page",
  "template": "wide-page",
  "uk": { "slug": "agencies", "title": "...", "description": "..." },
  "en": { "slug": "real-estate-agencies", "title": "Agencies", "description": "..." }
}
```

| Key | Required | Meaning |
| --- | --- | --- |
| entry name | yes | name for messages: `about`, `agencies`, `map`, `mortgage` |
| `pattern` | yes | slug of the pattern that is the text of the page |
| `template` | no | page template of the theme; without it the default `page.html` |
| `uk`, `en` | yes | `slug`, `title` and `description`, each a non-empty string |

| Page | Pattern | Template | Ukrainian slug | English slug | English title |
| --- | --- | --- | --- | --- | --- |
| `about` | `mb-real-estate-theme/about` | default | `about` | `about-the-project` | About the project |
| `agencies` | `mb-real-estate-theme/agencies-page` | `wide-page` | `agencies` | `real-estate-agencies` | Agencies |
| `map` | `mb-real-estate-theme/map-page` | `wide-page` | `map` | `map-search` | Map search |
| `mortgage` | `mb-real-estate-theme/mortgage-page` | default | `mortgage` | `mortgage-calculator` | Mortgage |

The Ukrainian titles and both descriptions are in the file.

### What a created page stores

| Field | Value |
| --- | --- |
| `post_type`, `post_status` | `page`, `publish` |
| `post_name`, `post_title` | slug and title of the language |
| `post_excerpt` | the description; it becomes the description for search engines ([0105](0105-seo.md)) |
| `post_content` | `<!-- wp:pattern {"slug":"{pattern}"} /-->` and nothing else |
| page template | `template` of the entry, empty for the default |
| language and translation link | set through Polylang when the site has both languages |

No meta key and no option marks these pages. The command recognizes its page by the address and by
the name of the pattern in the content. The theme finds a page by its Ukrainian slug
([0004](0004-theme-design-system.md)), so the four Ukrainian slugs must stay; an English slug may
be changed.

---

## Server-side contract

### Command: wp mbre pages setup

`MB\RealEstate\Cli\PagesCommand::setup()`
(`web/app/plugins/mb-real-estate/src/Cli/PagesCommand.php`), registered in
`web/app/plugins/mb-real-estate/mb-real-estate.php` with the file `data/pages.json` of the
repository root. It has no arguments and no flags. The work is done by
`MB\RealEstate\Pages\ThemePage` (`web/app/plugins/mb-real-estate/src/Pages/ThemePage.php`):
`all( string $file ): array`, `check(): void`, `create(): ?array`, `warnings(): array`.

Order of a run:

1. Read the file. A missing or empty text stops the run:
   `The page "{name}" has no "{path}" in the file of the pages.`
2. Check every page before the first change (`check()`). A problem here leaves the site as it was.
3. For each page create what is missing (`create()`), then print its warnings.

Languages: Ukrainian always; English when Polylang has it and Ukrainian is the default language
(`EnglishVersions::are_possible()`). Then each new page gets its language, and the two pages are
linked as translations in the last step, so a repeated run finishes a run that failed before the
link.

Finding the existing pages: by the slug of each language with `get_page_by_path()`; when only one
of the two is found, its Polylang translation is taken as the other. A page is complete when every
language has its page and the two are linked.

| Situation | Result |
| --- | --- |
| Nothing is missing | `Success: Nothing to create.` |
| Pages created | `Success: Created {permalink} and {permalink}` for each entry |
| Both exist, not linked | `Success: Linked the two pages "{name}".` |
| The active theme has no such pattern | error, nothing changed; the command first clears the cached list of pattern files and registers the patterns again |
| The theme has no such page template | error, nothing changed |
| A found post is in the trash, is not a page, or has another language | error, nothing changed |
| A page with a text of its own would need a translation | error, nothing changed |
| A page with a text of its own, nothing missing | warning `The post {ID} has a text of its own and is left as it is.` |
| A page is not published | warning `The post {ID} is not published: visitors cannot open it.` |
| WordPress fails to save a page or the link | error; the pages created before it stay, and the next run creates the rest |

The command never updates or deletes an existing page. It is a step of every deployment (see
[0007](0007-environments-and-deployment.md)).

### The catalog is the archive of the post type

- The post type `mbre_property` has `has_archive: 'properties'` and the permalink base `property`
  ([0002](0002-property-data-model.md)). The archive address is the catalog.
- `MB\RealEstate\Grid\CatalogArchive` (`src/Grid/CatalogArchive.php`) answers the main query of
  the archive with no posts and no SQL through `posts_pre_query`, because the grid reads the search
  index. It acts only on the front end, for the main query of the archive, and not for a feed.
- Consequence: `/properties/` answers 200 also when empty; `/properties/page/2/` and `?paged=2`
  answer 404. The grid has its own page parameter, `mbre_page`.
- A Query Loop that inherits the main query would show nothing in this template.

### Term links open the filtered catalog

`MB\RealEstate\Grid\CatalogTerms` (`src/Grid/CatalogTerms.php`):

| Taxonomy | Query parameter of the catalog | Value |
| --- | --- | --- |
| `mbre_property_type` | `mbre_type` | term ID |
| `mbre_location` | `mbre_district` | ID of the district; a part of a district gives its district; the city gives the catalog without a filter |
| `mbre_agency` | `mbre_agency_id` | term ID |

- `CatalogTerms::url( WP_Term $term ): ?string` returns that address, or `null` for another
  taxonomy or without the archive. The theme uses it for the district links, and the breadcrumbs
  use it for the city and the district.
- On `template_redirect` (priority 9, ahead of the canonical redirect) the archive of such a term
  redirects to that address with `wp_safe_redirect()` (status 302). Feeds and searches are not
  redirected.
- The three taxonomies are removed from the sitemap of taxonomies (`wp_sitemaps_taxonomies`).
- The footer links the property types by their term links, which redirect; the districts by the
  catalog address directly.

### Wide and full alignment in page templates

In `page.html`, `wide-page.html` and `single.html` the `main` group is constrained and
`core/post-content` is full-aligned with a constrained layout of its own. So a block of the page
content can be as wide as the text (760 px), wide (1272 px) or full. Without the full alignment
the content would be constrained twice and a wide block would stay 760 px. A template for page
content must keep this pair of attributes.

`wide-page.html` differs from `page.html` only in the wide alignment of the title, so the title
and a wide block below it start at the same left edge. Its name is not `page-wide`, because
WordPress would apply `page-wide.html` by itself to a page with the slug `wide`.

### Patterns

All are PHP files in `web/app/themes/mb-real-estate-theme/patterns` with `Inserter: no`.

| Slug | File | Used by |
| --- | --- | --- |
| `mb-real-estate-theme/hero` | `hero.php` | `front-page.html` |
| `mb-real-estate-theme/new-properties` | `new-properties.php` | `front-page.html` |
| `mb-real-estate-theme/districts` | `districts.php` | `front-page.html` |
| `mb-real-estate-theme/agencies` | `agencies.php` | `front-page.html` |
| `mb-real-estate-theme/mortgage` | `mortgage.php` | `front-page.html` |
| `mb-real-estate-theme/catalog-title` | `catalog-title.php` | `archive-mbre_property.html` |
| `mb-real-estate-theme/description-title` | `description-title.php` | `single-mbre_property.html` |
| `mb-real-estate-theme/page-not-found` | `page-not-found.php` | `404.html` |
| `mb-real-estate-theme/posts` | `posts.php` | `index.html` |
| `mb-real-estate-theme/about` | `about.php` | the page `about` |
| `mb-real-estate-theme/agencies-page` | `agencies-page.php` | the page `agencies` |
| `mb-real-estate-theme/map-page` | `map-page.php` | the page `map` |
| `mb-real-estate-theme/mortgage-page` | `mortgage-page.php` | the page `mortgage` |

A pattern is as large as its section. The catalog and the property page have one text each, so
only their heading is a pattern and the template still shows the structure. Internal addresses
come from `mbre_catalog_url()`, `mbre_term_links()`, `mbre_page_links()` and `home_url( '/' )`.

---

## Admin area/Editor contract

- The four pages can be opened in the editor, but saving one there replaces the pattern reference
  with the content of the pattern in the language of the administrator. From then on the text
  lives in the database, is not translated by the theme and does not follow the repository. The
  command only warns about such a page.
- The page template "Wide page" can be chosen for any page in the editor. The choice is stored
  with the page.
- A template saved in the Site Editor overrides its file until it is reset.
- `mbre/photo-story` is not in the inserter; only the hero pattern adds it.

---

## Frontend/runtime contract

- Anchors: `#agencies` and `#mortgage` on the home page (targets of the fallback links of the
  header and the footer), `#mortgage` on a property page (target of the monthly payment; absent
  for a sold property).
- Stylesheets of the theme used by the screens: `mbre-cover` for the tiles, `mbre-property` for the
  property page ([0004](0004-theme-design-system.md)). The theme has no script.
- JavaScript hook classes in the templates: `property_description__js` on the description of a
  property (used by the browser tests), `photo_story_step__js` on each text step of the hero (read
  by the script of the photo story).
- Without JavaScript: the home page is the photo with the search; the search form, the catalog
  filters and the pagination work as plain forms and links; the monthly payment leads to the
  calculator; the map page says that it needs JavaScript and links to the catalog.
- Images of the home page: the hero photo loads first with a high priority; the district photos
  load lazily with fixed dimensions.

---

## Performance considerations

- Lighthouse CI checks the home page, the catalog, a property and the pages about the project, of
  agencies and of the mortgage in both languages, with limits for the largest paint, layout shift,
  image and script weight, and a score of 100 for accessibility and SEO (see
  [0006](0006-quality-gates-and-ci.md)). The map page is not in that list.
- The main query of the catalog costs no SQL.
- The hero loads its scene files only after the first action of the visitor.

---

## Known limits and open decisions

Gaps against the prototype and the plan:

- **The property page is poorer than the prototype.** It has no year of construction, no table of
  characteristics (living area, kitchen area, condition, heating, bathroom, parking) and no
  "Nearby" list. None of these fields is in the data model, and adding them changes the model.
  Open decision for the owner. The phone of the agency, which was a part of this gap, is on the
  page now (#173).
- **Area filter.** The plan promised a filter by area and the first catalog had none. The panel of
  the catalog has it now as lists of limits "from" and "to" (#172); a value between two limits
  cannot be chosen. The form of the home page still has no area and no lowest price.
- **The calculator is not in the right column** as in the prototype but the last part of the left
  one, so that no column is empty and the document order is the visible one. On a phone it is far
  down the page; the monthly payment links to it (#165).
- **The first breadcrumb says "All Properties", not "Buy"**: WordPress takes a label of the post
  type (#72).
- **The map page** has no summary line under its title, the button stands under the title and not
  beside it, and the page uses the shared wide template instead of a template of its own as the
  plan first said (#189).
- **District tiles** show three districts, because only they have a photo that really shows the
  district; the prototype also has Obolonskyi and Holosiivskyi (#69, #167).
- **The hero shows one district link on a narrow upright screen**, because it shows a narrower
  part of the photo. The owner accepted it for now (2026-12-27).

Accepted limits:

- **The text of the page about the project is behind the product.** It says that a map and a
  search in plain words come next, and one row of its table is named "for the future map"; both
  exist now. Its numbers are copied by hand from `docs/benchmarks/scaling.md`; nothing compares
  them.
- **A feature has no screen of its own.** The archive of an `mbre_feature` term is public, is not
  redirected and has no template, so by the template hierarchy it falls to `index.html` with the
  heading "Latest posts". The same holds for a WordPress search. Nothing on the site links there.
  Not verified in a browser.
- **`/properties/?s=...` shows the whole catalog**: the main query is empty and the catalog has its
  own text filter, `mbre_text` (#57).
- **A term redirect drops the other parameters** of the address, and `/page/2/` of a term archive
  leads to the first page of the catalog (#67).
- **A protected property shows its title**, and the generated titles contain the street and the
  house number (#72).
- **Without agencies** the heading and the note of the home section stay, because they are in the
  pattern and the block prints nothing (#69). The same holds for "New properties" on a site
  without properties.
- **The agencies page has no pagination**: 24 agencies at most (#158).
- **The English addresses differ from the Ukrainian ones**, because the free version of Polylang
  does not allow the same slug in two languages (#150).
- **`wide-page.html` is almost a copy of `page.html`**: a common change has to be made in both
  (#56).
- **The pages do not exist until the command has run** on an environment. Until then the header
  and the footer use their fallbacks ([0004](0004-theme-design-system.md)).
- **"Sample Page" of WordPress** is not removed by any code; the deployment notes have a command
  for it (#168).

Not verified:

- A real phone, a real screen reader, Firefox.
- The templates and the four pages in the Site Editor and in the block editor, including what
  saving a page there does on a live site.
- Lighthouse on the map page.

---

## Acceptance criteria

- [x] The home page has one `h1` and its sections in the order new properties, districts,
  agencies, mortgage, with any reading settings and in both languages
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The search form stands in the hero and the grid of new properties has no filter panel
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The calculator of the home page starts with its own price, 100000, in a number field
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The home page has four tiles: three districts, each with one link to the filtered catalog,
  and "All of Kyiv" without a photo; the footer names the same districts
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] A district without a term has no tile, and without districts the section has no heading
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The home page shows four agencies and the link "All agencies" only when the agencies page
  exists (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] A site without properties still has a home page with the mortgage section
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] At 320 and 375 px the home page without the story is shorter than 4500 px, the tiles stand
  two by two and nothing scrolls sideways (`tests/e2e/home-layout.spec.js`)
- [x] The catalog renders one `h1`, which is a router region, the panel and the cards in both
  languages (`web/app/plugins/mb-real-estate/tests/Integration/Grid/CatalogArchiveTest.php`)
- [x] The main query of the catalog reads no posts, `/properties/page/2/` is a 404, and other
  pages and queries keep their posts
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/CatalogArchiveTest.php`)
- [x] The archive of a property type, a location and an agency redirects to the catalog with its
  filter, ahead of the canonical redirect, and the three taxonomies are not in the sitemap
  (`web/app/plugins/mb-real-estate/tests/Integration/Grid/CatalogTermsTest.php`)
- [x] `single-mbre_property.html` serves properties only; a post gets `single.html`
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PropertyPageTest.php`)
- [x] A property page prints breadcrumbs, gallery, title, address, price, facts, description,
  features and calculator in this order, with the headings `h1`, `h2`, `h2`, `h2`
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PropertyPageTest.php`)
- [x] The monthly payment links to the calculator, which starts with the same amount
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PropertyPageTest.php`)
- [x] The breadcrumbs go through the city and the district and lead to the catalog and the
  filtered catalog (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PropertyPageTest.php`)
- [x] Behind a password a property shows only its title and the form; a sold one has no
  calculator; without similar properties the section prints nothing
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PropertyPageTest.php`)
- [x] The price of a property comes right after its address, and on a wide screen it stays in view
  and no column is empty (`tests/e2e/property.spec.js`)
- [x] The catalog, its filters and a property fit a phone (`tests/e2e/mobile.spec.js`)
- [x] The agencies page uses the wide template and lists every agency of the demo catalog under
  one `h1` (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PagesTest.php`)
- [x] The mortgage page has the calculator with a price field, a hidden title and a link to the
  catalog (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PagesTest.php`)
- [x] The map page uses the wide template and shows one map block under a link to the catalog,
  without an `h1` of its own
  (`web/app/plugins/mb-real-estate/tests/Integration/Cli/PagesCommandTest.php`,
  `tests/e2e/map.spec.js`)
- [x] `wp mbre pages setup` creates every page of the file once, with its pattern, template and
  excerpt, and a second run creates nothing
  (`web/app/plugins/mb-real-estate/tests/Integration/Cli/PagesCommandTest.php`)
- [x] With both languages the command creates the two pages of each entry and links them, and
  finishes an unfinished run (`web/app/plugins/mb-real-estate/tests/Polylang/SiteLanguagesTest.php`)
- [x] The command stops before any change for a mistake in the data file, a missing theme, a file
  that has taken an address, a page in the trash or in another language
  (`web/app/plugins/mb-real-estate/tests/Integration/Cli/PagesCommandTest.php`,
  `web/app/plugins/mb-real-estate/tests/Polylang/SiteLanguagesTest.php`)
- [x] A page of somebody else at one of the addresses stays as it is
  (`web/app/plugins/mb-real-estate/tests/Integration/Cli/PagesCommandTest.php`)
- [x] A pattern added after WordPress cached the list of pattern files is still found
  (`web/app/plugins/mb-real-estate/tests/Integration/Cli/PagesCommandTest.php`)
- [x] The missing page has the search and links to the catalog and the home page in both
  languages, and answers 404
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/TemplatesTest.php`,
  `tests/e2e/not-found.spec.js`)
- [x] The list of posts has its heading, pagination labels and empty text in Ukrainian
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/TemplatesTest.php`)
- [x] Every internal link of the home page leads to something that exists
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [ ] A wide block in the content of a page is 1272 px wide and a full block spans the screen (no
  automated test)
- [ ] The page about the project prints its sections and the table of times (no automated test of
  its content; `tests/e2e/languages.spec.js` only opens it in both languages)
- [ ] The archive of an `mbre_feature` term has a screen that fits it (not implemented)
- [ ] The property page shows the year of construction, the characteristics table and the "Nearby"
  list of the prototype (not implemented)
