# Property index on 97 thousand published properties

Measured on 2026-12-09 with index schema version 3 and `bin/benchmark-index.php`. The key set
`sold` was approved by the owner on 2026-12-09 on the basis of the comparison below; the numbers of
the key set `spec` (schema versions 1 and 2, measured on 2026-12-08) are kept as "before".

Every search scenario but one is under 20 ms: a full-text search for a word that most addresses
contain. **The thresholds of the plan (20 ms for a search query, 5 ms for a save) are still not
confirmed**: this is one data volume on a development machine with a warm cache.

## Method

- Apple M4 Pro, 24 GB; DDEV on OrbStack; MariaDB 10.11.19. The buffer pool was raised from 512 MB
  to 4 GB, more than the 2.7 GB of data, so neither side reads from the disk.
- A separate database filled by `wp mbre generate --count=100000 --seed=42 --today=2026-12-01`:
  97,063 of the 100,000 properties are published, and only they are in the index. None has a
  password or a price or area of 0. The term tables were analyzed before the search was measured
  (see "Rebuild time"); the index queries do not read them.
- English versions are not generated yet. The second language is a copy of every row with another
  ID and language and a neutral text (`property 123`), so the index has 194,126 rows, but a text
  search meets the words of one language only. `WP_Query` works without any second language,
  which is in its favor.
- A catalog scenario is two queries: the number of matches and the first 12 IDs. A map scenario is
  one query for up to 500 points **without `ORDER BY`**: it stops at the 500th match, so the whole
  city is faster than a small area. Sold properties are hidden everywhere.
- Each time is measured in PHP around the calls, so it includes `wpdb` and the transfer of the
  result. 21 runs after one warm-up run; median and 95th percentile. Pass or miss is the median
  against 20 ms.
- A save is timed with the plugin's own synchronization. Before 2026-12-09 the script registered a
  second one, so every row was written twice and the 300th save also wrote the batch of the
  plugin's synchronization; the save numbers of "before" include that.
- `WP_Query` returns IDs only and bypasses the object cache. In every catalog scenario it found the
  same number of properties and the same 12 IDs as the index. The map results have no order, so
  they were not compared.
- The queries are the script's, written by hand. `PropertySearch` adds `price >= 1` next to an upper
  price limit; with this data that changes no result and no plan (checked with `EXPLAIN`). "No
  filters, cheapest" is the price sort without a price limit, as `PropertySearch` runs it since the
  sort no longer drops a price of 0.

## Search, ms

| Scenario | Found | `WP_Query` median | `WP_Query` p95 | Index before, median | Index median | Index p95 | 20 ms |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| No filters, newest | 83,536 | 211 | 242 | 15.6 | 6.7 | 6.9 | pass |
| No filters, cheapest | 83,536 | 1,182 | 1,397 | 14.6 | 6.6 | 7.4 | pass |
| No filters, most expensive | 83,536 | 1,165 | 1,298 | 14.1 | 6.7 | 6.9 | pass |
| No filters, largest | 83,536 | 1,150 | 1,189 | 14.0 | 6.9 | 7.0 | pass |
| Price to 150,000, largest | 66,873 | 1,607 | 1,706 | **46.2** | 8.6 | 8.8 | pass |
| Price to 50,000, newest | 12,671 | 1,283 | 1,564 | 8.5 | 1.2 | 1.2 | pass |
| District, newest | 2,919 | 27 | 34 | 2.2 | 0.4 | 0.4 | pass |
| Apartments, 3 rooms, newest | 15,283 | 1,013 | 1,304 | 17.1 | 1.6 | 1.6 | pass |
| Apartments, 2 rooms, cheapest | 26,929 | 1,458 | 1,548 | 18.0 | 2.6 | 2.7 | pass |
| Apartments, district, 2 rooms, to 100,000, newest | 1,175 | 164 | 168 | 14.6 | 13.4 | 13.5 | pass |
| Agency, newest | 17,924 | 167 | 170 | 15.4 | 1.6 | 1.6 | pass |
| Text: one street | 170 | 208 | 209 | 0.6 | 0.6 | 0.7 | pass |
| Text: a word in most addresses | 62,915 | 221 | 223 | **153.1** | 155.2 | 159.4 | **miss** |
| Map, 2 x 2 km | first 500 | 1,133 | 1,187 | **46.6** | 0.8 | 0.8 | pass |
| Map, whole city | first 500 | 1,542 | 1,580 | 0.7 | 0.3 | 0.3 | pass |

Misses are in bold. Counts of the price scenarios differ by one or two from the earlier run: each
run raises 301 prices by 1 (see "Saving").

## Saving and rebuilding

- **Save.** `wp_update_post()` with a new excerpt plus `update_post_meta()` with a new price, 301
  random properties in one WP-CLI process, no editor and no REST request. The index share is timed
  separately: it is the `flush()` call that a request makes at shutdown (read the property, write
  the row). The hooks that mark the property as changed count as part of the save. Save: median
  1.68 ms, p95 2.32 ms. Index row: median 0.33 ms, p95 0.47 ms (before: 0.30 and 0.39), against the
  threshold of 5 ms: pass. One more key costs no measurable time.
- **Full rebuild** of the 97,063 rows of one language with `wp mbre index rebuild`, see below.

## Rebuild time

On 2026-12-09 a rebuild took 24.7 s against 13.3 s on 2026-12-08. The keys are not the cause:
five runs each, alternated, with the same data and pool, in seconds.

| Keys | Statistics of the term tables | Median | Range |
| --- | --- | ---: | --- |
| `spec` (schema version 2) | as left by the generator | 24.4 | 23.9-24.9 |
| `sold` (schema version 3) | as left by the generator | 24.5 | 23.8-24.6 |
| `sold` without `map` | as left by the generator | 24.2 | 23.9-24.5 |
| `spec` (schema version 2) | after `ANALYZE TABLE` | 9.7 | 9.6-10.5 |
| `sold` (schema version 3) | after `ANALYZE TABLE` | 9.9 | 9.7-10.1 |

The time goes to the query of WordPress core that loads the terms of a batch
(`update_object_term_cache()`). With the statistics left by the generator MariaDB starts from the
67 terms and reads every relationship of each: 48 ms per batch of 300, 15 of the 24 seconds. After
`ANALYZE TABLE wp_term_relationships, wp_term_taxonomy, wp_terms` it starts from the 300 post IDs:
4 ms per batch, 1 second in all. Which state the run of 2026-12-08 had was not recorded.

One rebuild with `sold`, split by query type, in seconds:

| Part | Before `ANALYZE` | After |
| --- | ---: | ---: |
| Terms | 15.0 | 1.0 |
| Building the rows in PHP | 5.6 | 5.6 |
| `INSERT` into the build table | 1.6 | 1.6 |
| Meta | 0.9 | 0.9 |
| Post IDs and posts | 0.6 | 0.6 |
| Deleting unpublished rows | 0.2 | 0.2 |
| `RENAME`, `CREATE`, `DROP` | 0.1 | 0.1 |
| Total | 23.9 | 9.9 |

With fresh statistics the batch size changes nothing (300: 9.9 s, 1,000: 10.0 s, 3,000: 11.2 s),
and building the secondary keys after the load could save at most a part of the 1.6 s of
`INSERT`. Neither is proposed. The `map` key on two `DECIMAL` columns costs no measurable time.
What would help is `ANALYZE TABLE` after a bulk load: the generator could run it at the end.

Counting the properties that belong in the index (`expected_count()`) reads every published
property: 94 ms median, 112 ms p95. It runs in WP-CLI and at the start of a background rebuild
in cron, never in a visitor's request.

## Plans

With `lang, is_sold` at the start of every key a count without other filters reads one key, and
every catalog count except a text search uses a key alone ("Using index") unless its filter
columns are spread over several keys. A plan with about 95 thousand rows reads the whole language
through a key; a page query with `LIMIT` stops at the 12th match, so it reads fewer rows than the
estimate.

The three former misses and the price sort without a limit:

| Query | Type | Key | Rows | Extra |
| --- | --- | --- | ---: | --- |
| No filters, cheapest, count | ref | `district_newest` | 95,108 | Using where; Using index |
| No filters, cheapest, page | range | `by_price` | 95,108 | Using where; Using index |
| Price to 150,000, largest, count | ref | `type_rooms_price` | 95,108 | Using where; Using index |
| Price to 150,000, largest, page | ref | `by_area` | 95,108 | Using where |
| Text: a word in most addresses, count | fulltext | `search_text` | 1 | Using where |
| Text: a word in most addresses, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Map, 2 x 2 km, points | range | `map` | 21,828 | Using where; Using index |

Before, with the key set `spec`:

| Query | Type | Key | Rows | Extra |
| --- | --- | --- | ---: | --- |
| No filters, cheapest, count | ALL | - | 189,478 | Using where |
| No filters, cheapest, page | range | `by_price` | 94,739 | Using where |
| Price to 150,000, largest, count | ref | `by_price` | 94,739 | Using index condition; Using where |
| Price to 150,000, largest, page | ref | `by_area` | 94,739 | Using where |
| Text: a word in most addresses, count | fulltext | `search_text` | 1 | Using where |
| Text: a word in most addresses, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Map, 2 x 2 km, points | ref | `district_newest` | 94,739 | Using index condition; Using where |

A word that most addresses contain is slow with any set of keys, because the full-text search returns
every match before the other conditions apply. `PropertySearch` checks such a word only in the rows
that a rarer word finds; alone it stays slow.

All plans with the current keys:

| Query | Type | Key | Rows | Extra |
| --- | --- | --- | ---: | --- |
| No filters, newest, count | ref | `district_newest` | 95,108 | Using where; Using index |
| No filters, newest, page | range | `newest` | 95,108 | Using where; Using index |
| No filters, cheapest, count | ref | `district_newest` | 95,108 | Using where; Using index |
| No filters, cheapest, page | range | `by_price` | 95,108 | Using where; Using index |
| No filters, most expensive, count | ref | `district_newest` | 95,108 | Using where; Using index |
| No filters, most expensive, page | range | `by_price` | 95,108 | Using where; Using index |
| No filters, largest, count | ref | `district_newest` | 95,108 | Using where; Using index |
| No filters, largest, page | ref | `by_area` | 95,108 | Using where; Using index |
| Price to 150,000, largest, count | ref | `type_rooms_price` | 95,108 | Using where; Using index |
| Price to 150,000, largest, page | ref | `by_area` | 95,108 | Using where |
| Price to 50,000, newest, count | range | `by_price` | 26,218 | Using where; Using index |
| Price to 50,000, newest, page | range | `newest` | 95,108 | Using where |
| District, newest, count | ref | `district_newest` | 2,919 | Using where; Using index |
| District, newest, page | ref | `district_newest` | 2,919 | Using where; Using index |
| Apartments, 3 rooms, newest, count | ref | `type_rooms_price` | 32,424 | Using where; Using index |
| Apartments, 3 rooms, newest, page | range | `newest` | 95,108 | Using where |
| Apartments, 2 rooms, cheapest, count | ref | `type_rooms_price` | 54,852 | Using where; Using index |
| Apartments, 2 rooms, cheapest, page | ref | `type_rooms_price` | 54,852 | Using where; Using index |
| Apartments, district, 2 rooms, to 100,000, newest, count | ref | `type_rooms_price` | 39,590 | Using index condition; Using where |
| Apartments, district, 2 rooms, to 100,000, newest, page | range | `newest` | 95,108 | Using where |
| Agency, newest, count | ref | `agency_newest` | 38,390 | Using where; Using index |
| Agency, newest, page | ref | `agency_newest` | 38,390 | Using where; Using index |
| Text: one street, count | fulltext | `search_text` | 1 | Using where |
| Text: one street, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Text: a word in most addresses, count | fulltext | `search_text` | 1 | Using where |
| Text: a word in most addresses, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Map, 2 x 2 km, points | range | `map` | 21,828 | Using where; Using index |
| Map, whole city, points | range | `map` | 95,108 | Using where; Using index |

Every key is used by at least one scenario.

## Unknown price last

Measured on 2026-12-09 through `PropertySearch::search()` (count and page), 21 runs, median (p95)
in ms. The generated data has no price or area of 0, so in the index of the bench database the
price was set to 0 for every 33rd post ID (2,891 rows of one language) and the area for every 41st
(2,344 rows). Every page was compared with `ORDER BY price = 0, price, post_id` (or the order of
the sort) and was the same. The boundary page holds the last known values and the first unknown
ones.

"Cheapest" without a price limit puts an unknown price last in one of two ways: up to
`PropertySearch::SORT_LIMIT` (30,000) matches one query sorts them (`ORDER BY price = 0, price,
post_id`, a filesort); more matches are read in the order of `by_price`: the known prices from the
nearer end of their range, then the unknown ones by ID. "Most expensive" and "largest" put 0 last
by themselves and did not change.

| Filter | Sort | Found | First page | Middle page | Boundary page |
| --- | --- | ---: | ---: | ---: | ---: |
| No filters | price-asc | 83,536 | 7.5 (8.0), p. 1 | 10.9 (11.4), p. 3,377 | 6.9 (7.1), p. 6,754 |
| No filters | price-desc | 83,536 | 6.6 (6.7), p. 1 | 11.7 (11.8), p. 3,377 | **21.9** (24.3), p. 6,754 |
| No filters | area-desc | 83,536 | 7.0 (7.3), p. 1 | 12.5 (12.8), p. 3,397 | 17.8 (18.8), p. 6,794 |
| District, 13k | price-asc | 13,162 | 12.5 (13.5), p. 1 | 14.2 (14.6), p. 532 | 16.4 (20.7), p. 1,063 |
| District, 13k | price-desc | 13,162 | 2.2 (2.7), p. 1 | **42.4** (46.3), p. 532 | **61.9** (64.0), p. 1,063 |
| District, 13k | area-desc | 13,162 | 1.3 (1.5), p. 1 | **31.4** (32.3), p. 535 | **63.6** (76.3), p. 1,070 |
| Smallest district | price-asc | 2,919 | 2.5 (2.8), p. 1 | 2.8 (3.3), p. 118 | 2.8 (3.2), p. 236 |
| Smallest district | price-desc | 2,919 | 0.3 (0.5), p. 1 | 8.6 (9.0), p. 118 | 2.7 (2.9), p. 236 |
| Smallest district | area-desc | 2,919 | 1.2 (1.3), p. 1 | **35.5** (36.3), p. 120 | 2.8 (3.1), p. 239 |
| Apartments, 2 rooms | price-asc | 26,929 | 6.7 (7.0), p. 1 | 7.6 (8.1), p. 1,090 | 8.6 (9.4), p. 2,180 |
| Apartments, 2 rooms | price-desc | 26,929 | 2.6 (2.9), p. 1 | 4.5 (4.6), p. 1,090 | 6.5 (7.6), p. 2,180 |
| Apartments, 2 rooms | area-desc | 26,929 | **28.8** (31.6), p. 1 | **41.5** (42.6), p. 1,097 | **67.9** (91.1), p. 2,193 |

Each way alone missed 20 ms somewhere: the sorting query took 18-23 ms on the 83 thousand matches
without filters, the ordered read took up to 57 ms in the middle of a district, where MariaDB
prefers `by_price` to the district key. The limit of 30,000 is a heuristic tuned on this one data
volume.

**Known limit, not changed:** a deep page read in the order of a key pays for the skipped rows.
Inside a district "most expensive" and "largest" take 31-64 ms in the middle and at the end, and
"cheapest" took 25-56 ms there before this change; without filters the last page of "most
expensive" takes 22 ms. "Largest" for 2-room flats misses on the first
page as well (29 ms): no key holds both the type and rooms and the area.

## Floor range

Measured on 2026-12-09 through `PropertySearch::search()`, 21 runs, newest first unless stated, in
ms. 12,702 of the 83,536 matches are houses (floor 0), which a floor limit leaves out. No key holds
`floor`: the index table was not changed.

| Scenario | Found | Median | p95 | 20 ms |
| --- | ---: | ---: | ---: | --- |
| Floors 2-5 | 26,934 | 16.3 | 16.9 | pass |
| Floor 10 or higher | 20,065 | 15.6 | 15.9 | pass |
| Up to floor 3, cheapest | 20,354 | 72.9 | 73.5 | **miss** |
| District, floors 2-5 | 3,987 | 8.3 | 9.4 | pass |
| District, floor 10 or higher | 3,013 | 8.2 | 8.6 | pass |
| Apartments, 2 rooms, floors 2-5 | 10,288 | 19.8 | 23.6 | pass |
| Apartments, 2 rooms, floors 2-5, cheapest | 10,288 | 39.7 | 42.4 | **miss** |
| Apartments, 3 rooms, floor 10 or higher | 4,348 | 10.0 | 10.1 | pass |

Both misses come from the unknown-price rule of "cheapest", not from the floor: with fewer than
`PropertySearch::SORT_LIMIT` matches one query sorts them, and without a key that narrows the
rows it reads the whole language. Read in the order of `by_price` instead, the same two scenarios
take 17.4 ms (p95 20.1) and 19.1 ms (p95 19.3). A key `(lang, is_sold, floor)`, tried and removed,
brings the counts of a floor range alone down from 16 to 2-3 ms but leaves 2-room flats on floors
2-5, cheapest, at 34 ms. The rule is not changed yet.

| Query | Type | Key | Rows | Extra |
| --- | --- | --- | ---: | --- |
| Floors 2-5, count | ALL | `-` | 190,217 | Using where |
| Floors 2-5, page | range | `newest` | 95,108 | Using where |
| Floor 10 or higher, count | ALL | `-` | 190,217 | Using where |
| Floor 10 or higher, page | range | `newest` | 95,108 | Using where |
| Up to floor 3, cheapest, count | ALL | `-` | 190,217 | Using where |
| Up to floor 3, cheapest, page | range | `district_newest` | 95,108 | Using index condition; Using where; Using filesort |
| District, floors 2-5, count | ref | `district_newest` | 27,734 | Using index condition; Using where |
| District, floors 2-5, page | ref | `district_newest` | 27,734 | Using where |
| District, floor 10 or higher, count | ref | `district_newest` | 27,734 | Using index condition; Using where |
| District, floor 10 or higher, page | ref | `district_newest` | 27,734 | Using where |
| Apartments, 2 rooms, floors 2-5, count | ALL | `-` | 190,217 | Using where |
| Apartments, 2 rooms, floors 2-5, page | range | `newest` | 95,108 | Using where |
| Apartments, 2 rooms, floors 2-5, cheapest, count | ALL | `-` | 190,217 | Using where |
| Apartments, 2 rooms, floors 2-5, cheapest, page | range | `type_rooms_price` | 58,226 | Using index condition; Using where; Using filesort |
| Apartments, 3 rooms, floor 10 or higher, count | ref | `type_rooms_price` | 32,254 | Using index condition; Using where |
| Apartments, 3 rooms, floor 10 or higher, page | range | `newest` | 95,108 | Using where |

## How the key set was chosen

Measured on 2026-12-08 with the same method, without `WP_Query`. Median, ms; misses are in bold.

- **spec**: the key set of schema versions 1 and 2, no key with `is_sold`.
- **covering**: `spec` without `type_rooms_price`, plus
  `filters (lang, is_sold, price, type_id, district_id, rooms, area)` and
  `map (lang, is_sold, lat, lng, price)`.
- **sold**: `is_sold` second in every key, `agency_newest` starts with `lang, is_sold`, plus the
  same `map`. Applied in schema version 3.
- **sold-narrow**: sold plus `price_area (lang, is_sold, price, area)`.

| Scenario | spec | covering | sold | sold-narrow |
| --- | ---: | ---: | ---: | ---: |
| No filters, newest | 15.6 | 7.4 | 6.7 | 6.7 |
| No filters, cheapest | 14.6 | 7.3 | 6.6 | 6.7 |
| No filters, most expensive | 14.1 | 7.3 | 6.7 | 6.9 |
| No filters, largest | 14.0 | 7.0 | 6.7 | 6.9 |
| Price to 150,000, largest | **46.2** | 9.0 | 8.6 | 7.5 |
| Price to 50,000, newest | 8.5 | 1.5 | 1.2 | 7.0 |
| District, newest | 2.2 | 2.1 | 0.3 | 0.3 |
| Apartments, 3 rooms, newest | 17.1 | 9.0 | 1.5 | 1.6 |
| Apartments, 2 rooms, cheapest | 18.0 | 11.6 | 2.5 | 2.6 |
| Apartments, district, 2 rooms, to 100,000, newest | 14.6 | 5.3 | 12.3 | 13.7 |
| Agency, newest | 15.4 | 15.5 | 1.6 | 1.6 |
| Text: one street | 0.6 | 0.6 | 0.6 | 0.6 |
| Text: a word in most addresses | **153.1** | **153.5** | **155.4** | **156.0** |
| Map, 2 x 2 km | **46.6** | 0.8 | 0.8 | 0.8 |
| Map, whole city | 0.7 | 0.3 | 0.3 | 0.3 |
| Size of the keys, MB | 37 | 46 | 45 | 51 |

The narrow key gained little and slowed "price to 50,000" down, so it was not taken.

## Queries

`i` is the index table. `WP_Query` also has `post_type`, `post_status=publish`, `fields=ids`,
`cache_results=false`, 12 posts per page unless stated, and the meta condition `mbre_sold != 1`.

```sql
-- No filters, newest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}}

-- No filters, cheapest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 ORDER BY price, post_id LIMIT 12;
-- WP_Query: {"meta_key": "mbre_price", "orderby": {"meta_value_num": "ASC", "ID": "ASC"}}

-- No filters, most expensive
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 ORDER BY price DESC, post_id DESC LIMIT 12;
-- WP_Query: {"meta_key": "mbre_price", "orderby": {"meta_value_num": "DESC", "ID": "DESC"}}

-- No filters, largest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 ORDER BY area DESC, post_id DESC LIMIT 12;
-- WP_Query: {"meta_key": "mbre_area", "orderby": {"meta_value_num": "DESC", "ID": "DESC"}}

-- Price to 150,000, largest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND price <= 150000;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND price <= 150000 ORDER BY area DESC, post_id DESC LIMIT 12;
-- WP_Query: {"meta_key": "mbre_area", "orderby": {"meta_value_num": "DESC", "ID": "DESC"}, "meta_query": [{"key": "mbre_price", "value": 150000, "compare": "<=", "type": "NUMERIC"}]}

-- Price to 50,000, newest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND price <= 50000;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND price <= 50000 ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "meta_query": [{"key": "mbre_price", "value": 50000, "compare": "<=", "type": "NUMERIC"}]}

-- District, newest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND district_id = 10;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND district_id = 10 ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "tax_query": [{"taxonomy": "mbre_location", "terms": 10, "include_children": false}]}

-- Apartments, 3 rooms, newest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND type_id = 3 AND rooms = 3;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND type_id = 3 AND rooms = 3 ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "meta_query": [{"key": "mbre_rooms", "value": 3, "compare": "=", "type": "NUMERIC"}], "tax_query": [{"taxonomy": "mbre_property_type", "terms": 3, "include_children": false}]}

-- Apartments, 2 rooms, cheapest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND type_id = 3 AND rooms = 2;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND type_id = 3 AND rooms = 2 ORDER BY price, post_id LIMIT 12;
-- WP_Query: {"meta_key": "mbre_price", "orderby": {"meta_value_num": "ASC", "ID": "ASC"}, "meta_query": [{"key": "mbre_rooms", "value": 2, "compare": "=", "type": "NUMERIC"}], "tax_query": [{"taxonomy": "mbre_property_type", "terms": 3, "include_children": false}]}

-- Apartments, district, 2 rooms, to 100,000, newest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND type_id = 3 AND district_id = 8 AND rooms = 2 AND price <= 100000;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND type_id = 3 AND district_id = 8 AND rooms = 2 AND price <= 100000 ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "meta_query": [{"key": "mbre_rooms", "value": 2, "compare": "=", "type": "NUMERIC"}, {"key": "mbre_price", "value": 100000, "compare": "<=", "type": "NUMERIC"}], "tax_query": [{"taxonomy": "mbre_property_type", "terms": 3, "include_children": false}, {"taxonomy": "mbre_location", "terms": 8, "include_children": false}]}

-- Agency, newest
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND agency_id = 15;
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND agency_id = 15 ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "tax_query": [{"taxonomy": "mbre_agency", "terms": 15, "include_children": false}]}

-- Text: one street
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND MATCH (search_text) AGAINST ('+васильк*' IN BOOLEAN MODE);
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND MATCH (search_text) AGAINST ('+васильк*' IN BOOLEAN MODE) ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "s": "Васильк", "search_columns": ["post_title"]}

-- Text: a word in most addresses
SELECT COUNT(*) FROM i WHERE lang = 'en' AND is_sold = 0 AND MATCH (search_text) AGAINST ('+вулиця*' IN BOOLEAN MODE);
SELECT post_id FROM i WHERE lang = 'en' AND is_sold = 0 AND MATCH (search_text) AGAINST ('+вулиця*' IN BOOLEAN MODE) ORDER BY published_at DESC, post_id DESC LIMIT 12;
-- WP_Query: {"orderby": {"date": "DESC", "ID": "DESC"}, "s": "вулиця", "search_columns": ["post_title"]}

-- Map, 2 x 2 km
SELECT post_id, lat, lng, price FROM i WHERE lang = 'en' AND is_sold = 0 AND lat BETWEEN 50.441 AND 50.459 AND lng BETWEEN 30.50587 AND 30.53413 LIMIT 500;
-- WP_Query: {"orderby": "none", "posts_per_page": 500, "no_found_rows": true, "meta_query": [{"key": "mbre_latitude", "value": [50.441, 50.459], "compare": "BETWEEN", "type": "DECIMAL(9,6)"}, {"key": "mbre_longitude", "value": [30.50587, 30.53413], "compare": "BETWEEN", "type": "DECIMAL(9,6)"}]}

-- Map, whole city
SELECT post_id, lat, lng, price FROM i WHERE lang = 'en' AND is_sold = 0 AND lat BETWEEN 50.15 AND 50.75 AND lng BETWEEN 30.049 AND 30.991 LIMIT 500;
-- WP_Query: {"orderby": "none", "posts_per_page": 500, "no_found_rows": true, "meta_query": [{"key": "mbre_latitude", "value": [50.15, 50.75], "compare": "BETWEEN", "type": "DECIMAL(9,6)"}, {"key": "mbre_longitude", "value": [30.049, 30.991], "compare": "BETWEEN", "type": "DECIMAL(9,6)"}]}
```

## Not measured

A cold cache, 10 and 50 thousand properties, a VPS, parallel requests, real English texts, the full
REST response.
