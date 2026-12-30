# 0102 Property search API

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #40, #41, #50, #51, #54, #61, #76, #81, #83, #106, #126, #144, #169, #171, #172, #173,
  #186, #188, #198; plan sections "Search" and "Search by area (stage 2)" of the architecture,
  the stage 2 table (rows 2 and 3), the load section; prototype `docs/prototype/Catalog.dc.html`
  and `docs/prototype/Map.dc.html`; `docs/benchmarks/property-index.md`,
  `docs/benchmarks/polygon-search.md`, `docs/benchmarks/scaling.md`,
  `docs/benchmarks/object-cache.md`
- Related:
  - [0100 Property search index](0100-property-search-index.md)
  - [0101 Search index operations](0101-search-index-operations.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0106 AI search phrase parser](0106-ai-search-phrase-parser.md)
  - [1000 Property card](1000-property-card.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1002 Property search form](1002-property-search-form.md)
  - [1008 Property map](1008-property-map.md)

---

## Summary

This spec covers the one query layer over the property index table and its public REST route.
The PHP service `MB\RealEstate\Search\PropertySearch` takes validated criteria (filters, text,
an optional map area, sort order, page) and a language, and returns the IDs of one page with the
total. The route `GET /wp-json/mbre/v1/properties` exposes the same search to any client, with
strict argument validation, pagination headers and cache headers.

Every list of properties on the site reads through this layer: the catalog and the home page grid
call the PHP service, the map block calls the REST route. The index table itself (columns, keys,
how a row is built and kept in sync) is the subject of
[0100](0100-property-search-index.md); status and rebuild are in
[0101](0101-search-index-operations.md).

---

## Goals

- One search service for the server-rendered grid and for the REST route, so both give the same
  properties, totals and order.
- Answer from the index table only: no `WP_Query` with meta joins on the search path.
- Never show a partly filled or failed index as "nothing found": the caller gets `null` in PHP and
  503 over REST.
- The same results on MariaDB and MySQL 8, including a property exactly on the border of a map
  area.
- A public, read-only REST route whose answer depends only on its URL, so a browser or a shared
  cache may keep it for one minute.
- Bounded cost of a single request: limits on page size, page number, text length, number of
  words and polygon vertices.

## Non-goals

- Rentals (project decision: sales only).
- Showing sold properties in a search. Decision (2026-12-08): sold properties are hidden from the
  catalog and the map; the property page stays available. There is no argument that includes
  them.
- Searching the description. Decision (2026-12-08): the text search covers the title and the
  address, descriptions later. The names of the district were added to the searchable text
  afterwards (index schema version 4).
- Filtering by features (`mbre_feature`). The index has no feature column.
- Relevance ranking of text matches. A text only filters; the order is one of four fixed sorts.
- A separate "markers" query or mode for the map. The map asks for an ordinary page of the
  search, see "Consumers".
- Rate limiting of the search route. That is left to the web server or a CDN (README, "Before
  going to production").
- A server-side result cache or ETag. Caching is by HTTP headers only.

---

## User-facing behavior

What a visitor's search finds, whichever caller runs it.

- **Always applied:** the language of the request and `is_sold = 0`. Drafts, private and
  password-protected properties are not in the index
  ([0100](0100-property-search-index.md)), so they are neither found nor counted.
- **0 means "any"** in every filter, and an empty text means no text filter.
- **Rooms:** 1, 2 and 3 are exact; 4 means four or more (`SearchCriteria::MAX_ROOMS`).
- **Unknown values.** A price or an area of 0 is unknown and a floor of 0 is a house. Such a
  property is left out as soon as that value has a lower or an upper limit. A sort order alone
  keeps it, so the total does not depend on the sort; it comes last in every order by that value
  (decision of 2026-12-09 for "cheapest first").
- **Reversed range.** A lower limit above the upper one (price, area or floor) finds nothing. The
  service does not swap the limits; the catalog panel puts them in order before it searches
  ([1001](1001-property-grid.md)), and the AI parser drops such a pair
  ([0106](0106-ai-search-phrase-parser.md)).
- **Text.** The phrase is lowercased, apostrophe look-alikes become one sign, spaces and `_` are
  collapsed, and it is cut to 200 characters. It is split into words on anything that is not a
  letter, a mark or a digit, so search operators and quotes have no effect. Repeated words count
  once; words after the tenth are dropped. Every remaining word must match:
  - a word of 3 or more characters starts a word of the searchable text (prefix match);
  - a number matches a whole number: `12` finds houses 12, 12a and 12-a, not 120 or 112;
  - a word of 1 or 2 characters and a stopword must start a word of the text too.
  The searchable text is the title, the address (unless the title contains it) and the names of
  the district, in one column. So "sadova 2" also finds a "2-room" flat on that street, and the
  name of a district ("Obolon") finds its properties. A phrase without any letter or digit is no
  filter at all.
- **Map area.** With a polygon only properties inside it or exactly on its border are found. A
  property without coordinates is stored at the point (0, 0) and is never in an area over Kyiv.
- **Order.** `newest` (default): publication date, newest first. `price-asc`: price ascending,
  unknown prices last. `price-desc`: price descending. `area-desc`: area descending. Equal values
  follow the post ID, so pages never overlap.

---

## Data model

The search owns no storage. It reads the index table
`{$wpdb->prefix}mbre_property_index` and the index state options, both defined in
[0100](0100-property-search-index.md). Its own data are four immutable value objects in
`web/app/plugins/mb-real-estate/src/Search/`.

### `SearchCriteria` (`SearchCriteria.php`)

Built only with `SearchCriteria::from_input( array $input, ?SearchPolygon $polygon = null )`. The
input is untrusted and unslashed; unknown keys are ignored; the result is always valid. A value
that is not a number, is negative or does not fit a PHP integer becomes 0; a number above the
limit is lowered to the limit.

| Field | Type | Default | Limit | Meaning |
| --- | --- | --- | --- | --- |
| `type` | int | 0 | - | Property type term ID |
| `district` | int | 0 | - | District term ID |
| `agency` | int | 0 | - | Agency term ID |
| `rooms` | int | 0 | 4 | 1-3 exact, 4 means four or more |
| `price_min`, `price_max` | int | 0 | 1,000,000,000 | US dollars, range of `MetaKey::Price` |
| `area_min`, `area_max` | float | 0.0 | 100,000 | Square meters, range of `MetaKey::Area` |
| `floor_min`, `floor_max` | int | 0 | 200 | Range of `MetaKey::Floor` |
| `text` | string | `''` | 200 characters | Normalized by `SearchText::normalize()` |
| `sort` | `SearchSort` | `Newest` | - | Unknown value means `Newest` |
| `page` | int | 1 | 100,000 (`MAX_PAGE`) | From 1 |
| `per_page` | int | 12 (`PER_PAGE`) | 100 (`MAX_PER_PAGE`) | 0 or nonsense means 12 |
| `polygon` | `?SearchPolygon` | null | - | Never read from `$input` |

`offset()` returns `( page - 1 ) * per_page`. The polygon is a separate argument on purpose: the
criteria ignore nonsense, and an ignored area would show the whole catalog.

### `SearchSort` (`SearchSort.php`)

A string-backed enum. The values are stored in saved grid blocks and in links: do not rename.

| Case | Value | `ORDER BY` | Label (English source) |
| --- | --- | --- | --- |
| `Newest` | `newest` | `published_at DESC, post_id DESC` | Newest first |
| `PriceAscending` | `price-asc` | `price, post_id` | Cheapest first |
| `PriceDescending` | `price-desc` | `price DESC, post_id DESC` | Most expensive first |
| `AreaDescending` | `area-desc` | `area DESC, post_id DESC` | Largest first |

`SearchSort::from_value( mixed )` returns `Newest` for anything unknown. `label()` is translated.

### `SearchPolygon` (`SearchPolygon.php`)

One simple ring without holes. `SearchPolygon::from_vertices( mixed $vertices ): ?self` takes a
list of `[ longitude, latitude ]` pairs (numbers or numeric strings), closed or not, and returns
null unless all of this holds:

- every vertex is a list of exactly two finite numbers, longitude within 180 and latitude within
  90 degrees;
- after rounding to 6 decimal places and merging vertices repeated in a row, at least 3 different
  vertices remain;
- no two edges touch, cross or overlap (checked with integer math on millionths of a degree).

The class sets no limit on the number of vertices, and the edge check is quadratic: the caller
must limit the count first. `wkt()` returns `POLYGON((lng lat,...))` with 6 decimals, longitude
first, closed.

### `SearchResult` (`SearchResult.php`)

| Field | Type | Meaning |
| --- | --- | --- |
| `ids` | `array<int, int>` | Property IDs of the page, in order |
| `total` | int | Matches on all pages |
| `total_pages` | int | `ceil( total / per_page )` |
| `is_complete` | bool | False when an index write has failed and rows may be missing or outdated |

A caller must still check each post: after a change the sync hooks did not see, `ids` can hold a
property that is no longer published or has a password. `total` counts it anyway.

### Helpers

- `SearchText::normalize( string ): string` (`SearchText.php`): the one spelling of titles,
  addresses and phrases. A phrase must go through it; `SearchCriteria` does that.
- `SearchPhrase::parse( string )` (`SearchPhrase.php`): splits a normalized phrase into the words
  for the FULLTEXT key (`boolean_query()`, each as `+word*`) and the words checked row by row
  (`patterns()`). Constants: shortest indexed word 3 characters, 10 words, a list of 18 InnoDB
  stopwords, and a list of common words of titles and addresses ("street", "apartment",
  "district" and their Ukrainian forms). A common word, or the beginning of one, goes to the
  FULLTEXT key only when the phrase has no rarer word.
- `IndexLanguage` (`IndexLanguage.php`): `current()` is the language of the page, `requested(
  mixed )` the checked language of a request (the default language for an unknown one),
  `locale( string )` the locale of a language, `is_list_lost()` tells that Polylang has languages
  but could not read them. Codes are the two letters stored in the index. See
  [0003](0003-languages-and-translations.md).

---

## Server-side contract

### PHP service

`web/app/plugins/mb-real-estate/src/Search/PropertySearch.php`

```php
new PropertySearch( IndexTable $table, IndexState $state );
public function search( SearchCriteria $criteria, string $language ): ?SearchResult;
public function count_by_agency( string $language ): ?array; // array<int agency ID, int total>
```

- `search()` returns null when the index cannot answer: `IndexState::is_filled()` is false (the
  table is new or being filled), or a query failed. A caller shows an error then, never an empty
  catalog. Database errors are kept out of the page (`$wpdb->hide_errors()`) and go to the PHP
  error log.
- After a failed index write the search still answers, with `is_complete = false`.
- `count_by_agency()` counts unsold rows of a language per agency, with the same null rule.
  Agencies without properties are absent.
- The language is always passed in by the caller; the service does not ask Polylang.

**Queries.** All values go through `$wpdb->prepare()`; the `ORDER BY` is a fixed string of the
enum.

1. `SELECT COUNT(*) FROM <table> WHERE <conditions>`.
2. Unless the offset is at or past the total:
   `SELECT post_id FROM <table> WHERE <conditions> ORDER BY <sort> LIMIT %d OFFSET %d`.

Conditions, joined with `AND` (a filter with the value 0 or empty adds none):

| Condition | When |
| --- | --- |
| `lang = %s`, `is_sold = 0` | Always |
| `type_id = %d`, `district_id = %d`, `agency_id = %d` | The term filter is set |
| `rooms = %d`, or `rooms >= %d` for 4 | `rooms` is set |
| `price <= %d` and `price >= 1` | `price_max` is set |
| `price >= %d` | `price_min` is set |
| `area <= %F` and `area >= 0.01`; `area >= %F` | The same rule for the area |
| `floor <= %d` and `floor >= 1`; `floor >= %d` | The same rule for the floor |
| `MATCH (search_text) AGAINST (%s IN BOOLEAN MODE)` | The phrase has words for the FULLTEXT key |
| `search_text REGEXP %s`, one per word | Words checked row by row |
| `ST_Intersects( ST_GeomFromText( %s, 0 ), location )` | A polygon is given |

**Cheapest first without a price limit.** The plain order would put price 0 first, so:

- with a polygon, a district, an agency or any text word, one query sorts the matches by
  `price = 0, price, post_id`;
- otherwise the unknown prices are counted (`AND price = 0`), the known ones are read in the
  order of the price key (from the far end, reversed in PHP, when the page is in the second half)
  and the unknown ones follow by `post_id`. This takes up to four queries.

**MariaDB and MySQL.**

- `ST_Intersects`, not `ST_Contains`: for a point it means "inside or on the border" on both
  servers, while `ST_Contains` leaves a border point out on MySQL 8.
- Planar coordinates (SRID 0), as the `location` column stores them. There is no separate
  bounding box condition.
- On MariaDB 10.4.3 or later every query that carries a polygon starts with
  `SET STATEMENT optimizer_switch = 'rowid_filter=off' FOR SELECT`. Without it MariaDB refuses
  some mid-size areas with error 1207 outside a transaction (MDEV-26123). MariaDB is recognized
  by its name in `$wpdb->db_server_info()`. Queries without a polygon and all queries on MySQL
  are plain `SELECT`.
- The choice of key is left to the optimizer; there is no index hint.

### REST route

`web/app/plugins/mb-real-estate/src/Rest/PropertiesController.php`, class
`PropertiesController extends WP_REST_Controller`, registered on `rest_api_init`.

| | |
| --- | --- |
| Route | `GET /wp-json/mbre/v1/properties` (also `HEAD`; `OPTIONS` returns both schemas) |
| `permission_callback` | `__return_true`: public, read-only, no nonce |
| Arguments | From the URL only. A non-empty JSON body gets 400 `mbre_body_not_allowed` |
| Schema title | `mbre-property-search` |

**Arguments.** A value outside the schema is answered with 400 `rest_invalid_param` that names
the argument in `data.params`; it is never ignored or clamped (unlike the PHP criteria).

| Argument | Type | Default | Bounds | Notes |
| --- | --- | --- | --- | --- |
| `type`, `district` | integer | 0 | min 0 | Term ID of either language, replaced by its translation in the language of the request |
| `agency` | integer | 0 | min 0 | Term ID |
| `rooms` | integer | 0 | 0-4 | 4 means four or more |
| `price_min`, `price_max` | integer | 0 | 0-1,000,000,000 | US dollars |
| `area_min`, `area_max` | number | 0 | 0-100,000 | Square meters |
| `floor_min`, `floor_max` | integer | 0 | 0-200 | Any floor limit leaves houses out |
| `text` | string | `''` | at most 200 characters | |
| `polygon` | array of number | none | at most 200 numbers | See below |
| `sort` | string | `newest` | `newest`, `price-asc`, `price-desc`, `area-desc` | |
| `page` | integer | 1 | 1-100,000 | |
| `per_page` | integer | 12 | 1-100 | |
| `lang` | string | default language | enum of the Polylang languages, compared strictly | Registered only when Polylang has languages; otherwise ignored like any unknown argument |
| `_fields` | core | all but `card_html` | | Limits the fields; a field is computed only when asked for |

**`polygon`.** The latitude and the longitude of each vertex in turn, in degrees:
`polygon=lat1,lng1,lat2,lng2,...` (the order of Leaflet). A comma-separated string (a space may
surround an item) or a list (`polygon[]=`). The ring may be closed or not. An absent argument, an
empty string and an empty list mean no area. Checks, in this order, each answered with 400
`rest_invalid_param` and the listed code in `data.details.polygon.code`:

| Check | Limit | Code |
| --- | --- | --- |
| Length of a string | 4,000 bytes (`MAX_POLYGON_LENGTH`) | `mbre_polygon_too_long` |
| No empty item; a string or a list | | `mbre_polygon_empty_item` |
| Every item a number | | `rest_invalid_type` |
| Number of items | 200, that is 100 vertices (`MAX_POLYGON_VERTICES`), the repeated last vertex of a closed ring included | `rest_too_many_items` |
| Pairs | an even count, at least 3 vertices | `mbre_polygon_not_pairs` |
| Every vertex inside the box | latitude 49.9-50.9, longitude 29.8-31.3 (`POLYGON_BOUNDS`, Kyiv with a margin) | `mbre_polygon_out_of_bounds` |
| Simple ring | `SearchPolygon::from_vertices()` is not null | `mbre_polygon_not_simple` |

The sanitized value is one canonical string, so the page links keep one form. There is no limit
on the size of the area besides the box. The box is a constant, not a filter.

**Response, status 200.** A JSON list of properties in the order of the search. Without `_fields`
an item has every field below except `card_html`.

| Field | Type | Source |
| --- | --- | --- |
| `id` | integer | Post ID |
| `link` | string (URI) | Permalink |
| `title` | string | Title as plain text, entities decoded |
| `date_gmt` | string (date-time) | Publication date in GMT, such as `2026-01-01T00:00:00` |
| `price`, `previous_price` | integer | `mbre_price`, `mbre_previous_price` |
| `area` | number | `mbre_area` |
| `rooms`, `floor`, `floors_total` | integer | `mbre_rooms`, `mbre_floor`, `mbre_floors_total` |
| `latitude`, `longitude` | number | `mbre_latitude`, `mbre_longitude` |
| `address` | string | `mbre_address` |
| `card_html` | string | Only when `_fields` names it: the block `mbre/property-card` in its compact form (photo beside the text, title as a second-level heading), in the language of `lang` |

The meta fields are an explicit allow-list (`PropertiesController::META_FIELDS`): a meta key added
later stays private until it is listed. Values pass `MetaKey::sanitize()`. While cards are
rendered the route switches to the locale of the requested language and restores it afterwards,
also when a card throws. Card data rules are in [1000](1000-property-card.md).

A post of the page that is not a public property any more (unpublished, password, deleted,
another post type) is left out of the list, so a page can be shorter than `per_page`; the total
still counts its row.

**Headers.**

| Header | Value |
| --- | --- |
| `X-WP-Total` | Matches on all pages |
| `X-WP-TotalPages` | Number of pages |
| `Link` | `rel="prev"` and `rel="next"` with the other arguments kept and URL-encoded |
| `X-MBRE-Index-Incomplete` | `1` when the index may lack some properties (`INCOMPLETE_HEADER`) |
| `Cache-Control` | See "Caching" |
| `Retry-After` | `60` on a 503 |

**Errors.**

| Status | Code | When |
| --- | --- | --- |
| 400 | `rest_invalid_param` | An argument outside its schema, `lang` not a language of the site, a wrong `polygon` |
| 400 | `mbre_body_not_allowed` | A non-empty JSON body |
| 400 | `mbre_invalid_page_number` | `page` is past the last page and the total is above 0 |
| 503 | `mbre_search_unavailable` | The index is not filled, a search query failed, Polylang cannot read its languages, or the translation of the type or the district cannot be read. With `Retry-After: 60` and `Cache-Control: no-store` |

An empty result is 200 with `[]`, `X-WP-Total: 0` and no `Link`.

**Caching.**

- A 200 for a visitor without a login: `Cache-Control: public, max-age=60`
  (`CACHE_MAX_AGE`). An empty result is cached too. A real `HEAD` gets the same header.
- A logged-in user gets no such header (WordPress sends its no-cache headers).
- A request with the header `X-HTTP-Method-Override` or the argument `_method`:
  `Cache-Control: no-store`.
- A 503: `no-store`. A 400: no `Cache-Control` of the route.
- The answer depends only on the URL: not on the user, cookies, `Accept-Language` or the language
  Polylang chose for the request. The language comes from `lang` alone. Nothing but the URL varies
  the answer, so the route adds no `Vary` header of its own.

### Consumers

- **Property grid** ([1001](1001-property-grid.md)): `Grid\PropertyGrid`, `Grid\GridFilters` and
  `Grid\PropertyGridQuery` call `PropertySearch::search()` in PHP with the language of the page.
  The catalog shows an error for null; the grid without filters falls back to `WP_Query` when
  the result is null or not complete. `Grid\SimilarProperties` searches by type, district and a
  price range; `Grid\AgencyList` uses `count_by_agency()`.
- **Property map** ([1008](1008-property-map.md)): the view script calls the REST route with
  `polygon` (the visible part of the map or the drawn outline), `per_page=50`, `lang` and
  `_fields=id,link,title,price,latitude,longitude,card_html`, and reads `X-WP-Total`. It sends no
  other filter and no `sort`, so it gets the 50 newest properties of the area.
- **Property search form** ([1002](1002-property-search-form.md)): does not call the search. It
  opens the catalog with query string parameters named `mbre_` plus the criteria field; in the AI
  mode the fields come from the phrase parser ([0106](0106-ai-search-phrase-parser.md)), whose
  `filters` use the argument names of this route.
- **Others:** `Seo\CatalogAlternates` asks whether a catalog page has a property in another
  language. `Ai\QueryParser` reads the argument schema (`get_collection_params()`) to check the
  answer of the model. The load test, the benchmark scripts and the deployment check request the
  route.

---

## Extensibility

| Hook | Type | Arguments | Meaning |
| --- | --- | --- | --- |
| `mbre_search_cache_max_age` | filter | `int $max_age` (60) | Seconds of `max-age` of a cached answer; 0 or less sends no header |

The sort values, the argument names and the response field names are a public contract: saved
blocks, shared links and the phrase parser depend on them.

---

## Performance considerations

**Budget.** 20 ms for a search (the count and the page of IDs), judged by the median. The budget
comes from the plan; it has been checked on a development machine only.

**Measured** (median in ms; details and method in the benchmark documents):

| Scenario | Volume | Time |
| --- | --- | --- |
| No filters, any sort order | 97 thousand published | 6.6-6.9 |
| District, newest | 97 thousand | 0.4 |
| Apartments, 2 rooms, cheapest | 97 thousand | 2.6 |
| Apartments, district, 2 rooms, to 100,000, newest | 97 thousand | 13.4 |
| Floors 2-5 | 97 thousand | 16.4 |
| Text: one street | 97 thousand | 0.6 |
| Text: a word in most addresses | 97 thousand | 155-183 (miss) |
| Rare: house, district, 3 rooms, to 100,000 | 100 thousand | 80 (miss) |
| Polygon 1 x 1 km, count / newest | 19 thousand rows | 0.12 / 0.10 |
| Polygon around the whole city, count / cheapest | 19 thousand rows | 5.2 / 8.1 |
| Sweep of 200 areas with filters, whole search | 19 thousand rows | 2.9 median, 20 at p95, 54 at most |
| REST route, whole request, empty / filled object cache | 100 thousand | 24 / 17 |
| REST route under load, p50 / p95 | 9.7 thousand | 11 / 22 |
| 50 cards (`card_html`) added to an answer | test database | about 11 ms and 4 queries |

**Keys each query is expected to use** (the keys are defined in
[0100](0100-property-search-index.md); the plans are in `docs/benchmarks/property-index.md` and
`docs/benchmarks/polygon-search.md`):

| Query | Count | Page |
| --- | --- | --- |
| No filters | `district_newest` (index only) | `newest`, `by_price` or `by_area` by sort |
| District | `district_newest` | `district_newest` |
| Agency | `agency_newest` | `agency_newest` |
| Type and rooms | `type_rooms_price` | `type_rooms_price` for price sorts, `newest` otherwise |
| Upper price limit | `by_price` or `type_rooms_price` | By sort |
| Floor range alone | full scan of the table | `newest` or `by_price` |
| Text | `search_text` (FULLTEXT) | `search_text`, then a filesort |
| Small polygon | `location` (spatial) | `location` |
| Polygon from the size of a district | a key of the other filters or a scan | a key of the sort order |

No query of `PropertySearch` has a condition on the `lat` and `lng` columns, so the key `map` is
not used by this service.

**Load test.** `tests/load/catalog.js` sends 15% of its requests to the route with random
filters. Thresholds for the kind `api`: 95th percentile below 100 ms times `LIMIT_FACTOR`, failed
requests below 1%, content checks above 99%. The CI job sets `LIMIT_FACTOR=0.8` and scales it by
the speed of the runner; it is not a required check ([0006](0006-quality-gates-and-ci.md)).

**Other.**

- The number of queries of a REST answer does not grow with the number of properties: posts,
  meta and terms are primed at once (`_prime_post_caches()`, or `CardCache::prime()` with cards).
- The count is always run, also for a caller that does not need the total.
- `SearchPolygon::from_vertices()` runs twice on a valid REST request (validation, then the
  search): about 2.6 ms at 100 vertices.

---

## Security considerations

- **Trust boundary.** The route is public. Everything in the request is untrusted: each argument
  is validated against its schema (type, range, enum, length) before the callback runs, and the
  criteria object limits the values again.
- **SQL.** Values reach the database only as placeholders of `$wpdb->prepare()`. The sort is an
  enum with fixed `ORDER BY` strings. Text words hold only letters, marks and digits, so no
  FULLTEXT operator or regular expression of a visitor runs.
- **What a visitor can never read through it:** a draft, a private or a password-protected
  property (not indexed, and each post is checked with `Property::is_public()` before output); a
  sold property; any meta key outside the allow-list; a database error message.
- **Totals.** `X-WP-Total` counts index rows. Rows of non-public properties do not exist, so the
  total does not reveal them, except for a row the sync hooks missed until the next rebuild.
- **Output.** JSON values are typed and sanitized. `card_html` is rendered by the card block,
  which escapes everything it prints.
- **Expensive requests.** Limits: `per_page` 100, `page` 100,000, text 200 characters and 10
  words, polygon 100 vertices, 4,000 bytes and the box around Kyiv. There is no request rate
  limit in the plugin.
- **Cache poisoning.** The route refuses a JSON body (WordPress would read it before the query
  string, and a cache keyed by the URL would keep the answer to the body), marks a method
  override `no-store`, and never lets the language depend on anything but `lang`.
- **No state change**, so no nonce is needed. Decision (2026-12-11): a public GET without a nonce
  is accepted; for a request with a login cookie WordPress checks its own nonce.

---

## Known limits and open decisions

Accepted limits:

- **A very common word alone is slow** (155-183 ms at 100 thousand properties): the FULLTEXT
  search returns every match before the other conditions apply. Next to a rarer word a common
  word is only checked in the rows found.
- **A rare combination of filters gains nothing from the index** (80 ms at 100 thousand).
- **Deep pages** of "most expensive" and "largest" inside a district take 31-64 ms, and "largest"
  for two-room apartments 29 ms on the first page: a page read in the order of a key pays for the
  rows it skips, and no key holds type, rooms and area together. No new key is proposed.
- **A floor range is counted by a full scan** (16-19 ms at 97 thousand). A trial key on the floor
  was measured and removed.
- **The rule for "cheapest first" is a heuristic** tuned on one data volume. Text search with
  that sort was not measured.
- **Title and address share one column,** so a number of the phrase can match the number of rooms
  in a title.
- **Words after the tenth are dropped** without notice. In PHP an integer beyond `PHP_INT_MAX` is
  ignored, not limited.
- **The phrase rules mirror server defaults** (`innodb_ft_min_token_size` of 3 and the default
  InnoDB stopword list). A server with other settings was not tried.
- **Stale rows are counted.** A row whose property changed outside the sync hooks is skipped in
  the items and still counted in the total until the next rebuild.
- **`_envelope`:** WordPress moves the headers into the body, so such a response has no HTTP
  `Cache-Control` (stated in the README, no test).
- **MariaDB is recognized by its version string.** Behind a proxy that hides "MariaDB" the switch
  is not sent and the error 1207 can come back as a 503. The MariaDB bug was open when checked
  (#188); only 10.11.19 was run.
- **Same polygon twice:** the validation and the callback both build the polygon, because the
  sanitized value must stay a string for the `Link` header.
- **No rate limit** on the route; the README leaves it to the web server or a CDN.

Gaps against the plan, the prototype and earlier design:

- The plan says the load mix gets area searches once the map exists. `tests/load/catalog.js`
  sends no `polygon`. The plan also still says that no screen uses the route; the map block does.
- The filter arguments of the route (`type`, `rooms`, price, area, floor, `agency`, `text`,
  `sort`) have no caller on the site: the catalog calls the PHP service, and the map sends only
  `polygon`. They are used by the load test, the deployment check and outside clients.
- The index was designed with a markers query of up to 500 points in a visible rectangle, without
  an order, served by the key `map`; the benchmark still measures that query by hand. The map as
  built asks for an ordinary page: at most 100 per request, 50 as the block sends it, newest
  first. Nothing reads the key `map`.
- The plan asked for a limit on the area of a polygon. The box around Kyiv replaces it (plan
  updated in #188).
- The first design used `ST_Contains` and, before that, a bounding box step. Both were dropped
  for the reasons under "MariaDB and MySQL" (plan updated in #186).
- The prototype catalog offers text, type, district, a highest price and the sort. The search
  also has rooms, lowest price, area, floor and agency; which of them the panel shows is in
  [1001](1001-property-grid.md).

Not verified:

- The 20 ms budget on a server: all numbers come from one development machine.
- MySQL 8.4: no timing and no plan without a forced key; no parallel or large-volume run.
- A polygon search on 100 thousand rows, a cold cache, a polygon of hundreds of vertices.
- A request over HTTP through a web server with a 4,000 byte `polygon`; a real CDN in front of
  the route.
- Reported once and not re-checked: a title with invalid UTF-8 would make WordPress send a 500
  that still carries the public cache header (#54).

Open decisions:

- Confirm or change the 20 ms budget after a measurement on a server.
- Whether the load test should send area searches, as the plan says.
- Whether to keep or drop the key `map`, which no query uses (a change to the index, see
  [0100](0100-property-search-index.md)).
- Whether the route needs its own rate limit before production, or the web server keeps that job.

---

## Acceptance criteria

Test paths are relative to `web/app/plugins/mb-real-estate/` unless they start with `tests/load`
or `tests/e2e`.

- [x] Untrusted input always becomes valid criteria: numbers are limited, nonsense and arrays
  become "any", a phrase is normalized and cut to 200 characters
  (tests/Unit/Search/SearchCriteriaTest.php)
- [x] An unknown sort value means newest first (tests/Unit/Search/SearchSortTest.php)
- [x] Each filter and each sort order finds its rows in a stable order, with ties by post ID
  (tests/Integration/Search/PropertySearchTest.php)
- [x] Sold rows and rows of another language are never found
  (tests/Integration/Search/PropertySearchTest.php)
- [x] A price, an area or a floor of 0 is left out when that value has a limit, and a reversed
  range finds nothing (tests/Integration/Search/PropertySearchTest.php)
- [x] Four rooms means four or more (tests/Integration/Search/PropertySearchTest.php)
- [x] "Cheapest first" puts unknown prices after the known ones on every page, in the one-query
  form and in the two-step form (tests/Integration/Search/PropertySearchTest.php)
- [x] The total does not depend on the sort order
  (tests/Integration/Search/PropertySearchTest.php)
- [x] A phrase is split into FULLTEXT words and row-checked words by the documented rules
  (tests/Unit/Search/SearchPhraseTest.php)
- [x] Text finds by prefix, by a whole house number, by a short word, by the name and another
  name of a district, and runs no operator of the phrase
  (tests/Integration/Search/PropertySearchTest.php)
- [x] `search()` returns null for an index that is not filled or a failed query, and
  `is_complete = false` after a failed write (tests/Integration/Search/PropertySearchTest.php)
- [x] `SearchPolygon` accepts open and closed simple rings and refuses fewer than 3 different
  vertices, values out of range and rings that touch or cross themselves
  (tests/Unit/Search/SearchPolygonTest.php)
- [x] A polygon finds the properties inside it and on its border, with filters, sorts and pages,
  on MariaDB and MySQL (tests/Integration/Search/PolygonSearchTest.php)
- [x] The spatial key can answer the polygon condition
  (tests/Integration/Search/PolygonSearchTest.php)
- [x] On MariaDB every query with a polygon runs without the rowid filter and mid-size areas
  answer outside a transaction (tests/Integration/Search/PolygonPlanTest.php)
- [x] The route returns the documented fields with their types, and `OPTIONS` describes the
  arguments and the fields (tests/Integration/Rest/PropertiesControllerTest.php)
- [x] A wrong argument is a 400 that names it, never an ignored filter
  (tests/Integration/Rest/PropertiesControllerTest.php)
- [x] `X-WP-Total`, `X-WP-TotalPages` and encoded `prev` / `next` links describe the pages; a
  page past the last one is 400 `mbre_invalid_page_number`; an empty result is 200
  (tests/Integration/Rest/PropertiesControllerTest.php)
- [x] `_fields` limits the fields, and a field that is not asked for is not computed
  (tests/Integration/Rest/PropertiesControllerTest.php)
- [x] A password-protected property is neither returned nor counted, and a stale row is left out
  of the items (tests/Integration/Rest/PropertiesControllerTest.php)
- [x] The number of database queries does not depend on the number of properties or cards
  (tests/Integration/Rest/PropertiesControllerTest.php,
  tests/Integration/Rest/PropertiesCardFieldTest.php)
- [x] An index that is not filled or a failed query is 503 `mbre_search_unavailable` with
  `Retry-After: 60` and `no-store`; a failed write adds `X-MBRE-Index-Incomplete: 1`
  (tests/Integration/Rest/PropertiesControllerTest.php,
  tests/Integration/Search/BackgroundFillTest.php)
- [x] Only a 200 for a visitor has `Cache-Control: public, max-age=60`; the filter
  `mbre_search_cache_max_age` changes or removes it; a method override gets `no-store`; a JSON
  body gets 400 (tests/Integration/Rest/PropertiesControllerTest.php)
- [x] `polygon` works with every other argument, keeps one canonical form in the page links, and
  each kind of wrong value is a 400 with its code
  (tests/Integration/Rest/PropertiesPolygonTest.php)
- [x] 100 vertices and 4,000 bytes are accepted; one more of either is refused
  (tests/Integration/Rest/PropertiesPolygonTest.php)
- [x] `card_html` is returned only when `_fields` names it, is escaped, and is rendered in the
  language of `lang` with the locale restored afterwards
  (tests/Integration/Rest/PropertiesCardFieldTest.php, tests/Polylang/CardLanguageTest.php)
- [x] With Polylang `lang` chooses the language, an unknown one is 400, term IDs of either
  language work, and the language Polylang chose for the request is ignored
  (tests/Polylang/SiteLanguagesTest.php)
- [x] Lost languages of Polylang or an unreadable term translation give 503
  (tests/Polylang/SiteLanguagesTest.php)
- [x] The map block gets markers and cards from the real route (tests/e2e/map.spec.js,
  tests/e2e/journey.spec.js)
- [x] Under the load scenario the 95th percentile of the route stays under its threshold and
  every returned property matches the filters (tests/load/catalog.js)
- [ ] Each typical query uses the key listed under "Performance considerations" (no automated
  test; benchmark documents only, except the spatial key)
- [ ] A search stays within 20 ms at 100 thousand properties on a server (no automated test; not
  measured on a server)
- [ ] An `_envelope` response carries no HTTP `Cache-Control` (no automated test)
- [ ] The load mix includes searches by area (not implemented)
