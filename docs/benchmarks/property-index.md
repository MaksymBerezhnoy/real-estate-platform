# Property index on 97 thousand published properties

Measured on 2026-12-08 with index schema version 1 and `bin/benchmark-index.php`.

**The thresholds of the plan (20 ms for a search query, 5 ms for a save) are not confirmed yet.**
This is one data volume on a development machine with a warm cache, and three of the fifteen search
scenarios miss 20 ms.

## Method

- Apple M4 Pro, 24 GB; DDEV on OrbStack; MariaDB 10.11.19. The buffer pool was raised from 512 MB
  to 4 GB, more than the 2.7 GB of data, so neither side reads from the disk.
- A separate database filled by `wp mbre generate --count=100000 --seed=42 --today=2026-12-01`:
  97,063 of the 100,000 properties are published, and only they are in the index.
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
- `WP_Query` returns IDs only and bypasses the object cache. In every catalog scenario it found the
  same number of properties and the same 12 IDs as the index. The map results have no order, so
  they were not compared.

## Search, ms

| Scenario | Found | `WP_Query` median | `WP_Query` p95 | Index median | Index p95 | 20 ms |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| No filters, newest | 83,536 | 204 | 550 | 15.6 | 16.7 | pass |
| No filters, cheapest | 83,536 | 1,148 | 1,273 | 14.6 | 29.8 | pass |
| No filters, most expensive | 83,536 | 1,142 | 1,160 | 14.1 | 14.2 | pass |
| No filters, largest | 83,536 | 1,152 | 1,215 | 14.0 | 14.2 | pass |
| Price to 150,000, largest | 66,872 | 1,584 | 1,646 | 46.2 | 46.7 | **miss** |
| Price to 50,000, newest | 12,669 | 1,209 | 1,260 | 8.5 | 9.3 | pass |
| District, newest | 2,919 | 26 | 30 | 2.2 | 2.2 | pass |
| Apartments, 3 rooms, newest | 15,283 | 974 | 985 | 17.1 | 17.3 | pass |
| Apartments, 2 rooms, cheapest | 26,929 | 1,430 | 1,489 | 18.0 | 18.3 | pass |
| Apartments, district, 2 rooms, to 100,000, newest | 1,174 | 162 | 166 | 14.6 | 14.9 | pass |
| Agency, newest | 17,924 | 165 | 168 | 15.4 | 20.0 | pass |
| Text: one street | 170 | 199 | 200 | 0.6 | 0.7 | pass |
| Text: a word in most addresses | 62,915 | 212 | 217 | 153.1 | 154.0 | **miss** |
| Map, 2 x 2 km | first 500 | 1,121 | 1,182 | 46.6 | 47.9 | **miss** |
| Map, whole city | first 500 | 1,522 | 1,543 | 0.7 | 0.7 | pass |

## Saving and rebuilding

- **Save.** `wp_update_post()` with a new excerpt plus `update_post_meta()` with a new price, 301
  random properties in one WP-CLI process, no editor and no REST request. The index share is timed
  separately: it is the `flush()` call that a request makes at shutdown (read the property, write
  the row). The hooks that mark the property as changed count as part of the save. Save: median
  1.20 ms, p95 1.33 ms. Index row: median 0.30 ms, p95 0.39 ms, against the threshold of 5 ms: pass.
  The saves raise prices by 1, so the price counts differ slightly between the runs below.
- **Full rebuild** of the 97,063 rows of one language: 13.3 s, peak memory 25 MB. One run; 23.5 s
  with the 512 MB buffer pool.

## Plans

`ALL` reads the whole table, both languages. A plan with about 95 thousand rows reads half of the
table through a secondary key: only the language narrows it down. A page query with `LIMIT` stops
at the 12th match, so it reads fewer rows than the estimate.

| Query | Type | Key | Rows | Extra |
| --- | --- | --- | ---: | --- |
| No filters, newest, count | ALL | - | 189,478 | Using where |
| No filters, newest, page | range | `newest` | 94,739 | Using where |
| No filters, cheapest, count | ALL | - | 189,478 | Using where |
| No filters, cheapest, page | range | `by_price` | 94,739 | Using where |
| No filters, most expensive, count | ALL | - | 189,478 | Using where |
| No filters, most expensive, page | range | `by_price` | 94,739 | Using where |
| No filters, largest, count | ALL | - | 189,478 | Using where |
| No filters, largest, page | range | `by_area` | 94,739 | Using where |
| Price to 150,000, largest, count | ref | `by_price` | 94,739 | Using index condition; Using where |
| Price to 150,000, largest, page | ref | `by_area` | 94,739 | Using where |
| Price to 50,000, newest, count | range | `by_price` | 30,692 | Using index condition; Using where |
| Price to 50,000, newest, page | range | `newest` | 94,739 | Using where |
| District, newest, count | ref | `district_newest` | 3,432 | Using index condition; Using where |
| District, newest, page | ref | `district_newest` | 3,432 | Using where |
| Apartments, 3 rooms, newest, count | ALL | - | 189,478 | Using where |
| Apartments, 3 rooms, newest, page | range | `newest` | 94,739 | Using where |
| Apartments, 2 rooms, cheapest, count | ALL | - | 189,478 | Using where |
| Apartments, 2 rooms, cheapest, page | range | `type_rooms_price` | 63,308 | Using index condition; Using where |
| Apartments, district, 2 rooms, to 100,000, newest, count | ref | `type_rooms_price` | 45,772 | Using index condition; Using where |
| Apartments, district, 2 rooms, to 100,000, newest, page | range | `newest` | 94,739 | Using where |
| Agency, newest, count | ALL | - | 189,478 | Using where |
| Agency, newest, page | range | `agency_newest` | 90,592 | Using where |
| Text: one street, count | fulltext | `search_text` | 1 | Using where |
| Text: one street, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Text: a word in most addresses, count | fulltext | `search_text` | 1 | Using where |
| Text: a word in most addresses, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Map, 2 x 2 km, points | ref | `district_newest` | 94,739 | Using index condition; Using where |
| Map, whole city, points | ref | `district_newest` | 94,739 | Using index condition; Using where |

Every key is used by at least one scenario.

## Other sets of keys: a proposal, not applied

No key of the current set contains `is_sold`, so a count has to read the rows themselves. Three
other sets were measured the same way, without `WP_Query`. Median, ms; misses are in bold.

- **covering**: without `type_rooms_price`, plus
  `filters (lang, is_sold, price, type_id, district_id, rooms, area)` and
  `map (lang, is_sold, lat, lng, price)`.
- **sold**: `is_sold` second in every key, `agency_newest` starts with `lang, is_sold`, plus the
  same `map`.
- **sold-narrow**: sold plus `price_area (lang, is_sold, price, area)`.

| Scenario | current | covering | sold | sold-narrow |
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
| Index row of a save, median / p95 | 0.30 / 0.39 | 0.29 / 0.40 | 0.28 / 0.38 | 0.29 / 0.37 |

**sold** is the proposal: one more key than now, every scenario except the common word under 13 ms.
The narrow key gains little and slows "price to 50,000" down. The decision is the owner's.

A word that most addresses contain is slow with any set, because the full-text search returns every
match before the other conditions apply. That is a matter for the search query.

Plans with the **sold** set:

| Query | Type | Key | Rows | Extra |
| --- | --- | --- | ---: | --- |
| No filters, newest, count | ref | `district_newest` | 98,957 | Using where; Using index |
| No filters, newest, page | range | `newest` | 98,957 | Using where; Using index |
| No filters, cheapest, count | ref | `district_newest` | 98,957 | Using where; Using index |
| No filters, cheapest, page | range | `by_price` | 98,957 | Using where; Using index |
| No filters, most expensive, count | ref | `district_newest` | 98,957 | Using where; Using index |
| No filters, most expensive, page | range | `by_price` | 98,957 | Using where; Using index |
| No filters, largest, count | ref | `district_newest` | 98,957 | Using where; Using index |
| No filters, largest, page | ref | `by_area` | 98,957 | Using where; Using index |
| Price to 150,000, largest, count | ref | `type_rooms_price` | 98,957 | Using where; Using index |
| Price to 150,000, largest, page | ref | `by_area` | 98,957 | Using where |
| Price to 50,000, newest, count | range | `by_price` | 26,216 | Using where; Using index |
| Price to 50,000, newest, page | range | `newest` | 98,957 | Using where |
| District, newest, count | ref | `district_newest` | 2,919 | Using where; Using index |
| District, newest, page | ref | `district_newest` | 2,919 | Using where; Using index |
| Apartments, 3 rooms, newest, count | ref | `type_rooms_price` | 32,424 | Using where; Using index |
| Apartments, 3 rooms, newest, page | range | `newest` | 98,957 | Using where |
| Apartments, 2 rooms, cheapest, count | ref | `type_rooms_price` | 54,852 | Using where; Using index |
| Apartments, 2 rooms, cheapest, page | ref | `type_rooms_price` | 54,852 | Using where; Using index |
| Apartments, district, 2 rooms, to 100,000, newest, count | ref | `type_rooms_price` | 39,588 | Using index condition; Using where |
| Apartments, district, 2 rooms, to 100,000, newest, page | range | `newest` | 98,957 | Using where |
| Agency, newest, count | ref | `agency_newest` | 38,390 | Using where; Using index |
| Agency, newest, page | ref | `agency_newest` | 38,390 | Using where; Using index |
| Text: one street, count | fulltext | `search_text` | 1 | Using where |
| Text: one street, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Text: a word in most addresses, count | fulltext | `search_text` | 1 | Using where |
| Text: a word in most addresses, page | fulltext | `search_text` | 1 | Using where; Using filesort |
| Map, 2 x 2 km, points | range | `map` | 21,828 | Using where; Using index |
| Map, whole city, points | range | `map` | 98,957 | Using where; Using index |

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
