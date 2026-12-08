# Property index on 100 thousand properties

Measured on 2026-12-08 with index schema version 1.

## Method

- Apple M4 Pro, 24 GB; DDEV on OrbStack; MariaDB 10.11.19 with a 512 MB buffer pool.
- A separate database filled by `wp mbre generate --count=100000 --seed=42 --today=2026-12-01`:
  97,063 published properties with galleries, 1.2 million posts, 3.3 million meta rows (1.9 GB).
- English versions are not generated yet. The second language in the index is a copy of every
  row with another ID and language: 194,126 rows, 43 MB of data and 52 MB of indexes. `WP_Query`
  works without translations, which is in its favor.
- A catalog scenario is the number of matches plus the first 12 IDs; a map scenario is up to 500
  points with coordinates and price. Sold properties are hidden in both.
- Median of 9 runs after one warm-up run, measured from PHP. `WP_Query` uses `meta_query` and
  `tax_query`, returns IDs only and bypasses the object cache.
- Both sides found the same number of properties and the same 12 IDs in every catalog scenario.

## Results

| Scenario | Found | `WP_Query`, ms | Index, ms | Keys used: count, page |
| --- | ---: | ---: | ---: | --- |
| No filters, newest | 83,536 | 565 | 14.3 | table scan, `newest` |
| No filters, cheapest | 83,536 | 1,556 | 14.8 | table scan, `by_price` |
| No filters, most expensive | 83,536 | 1,555 | 16.4 | table scan, `by_price` |
| No filters, largest | 83,536 | 1,902 | 31.9 | table scan, `by_area` |
| Price to 150,000, largest | 66,873 | 2,168 | **63.5** | `by_price`, `by_area` |
| Price to 50,000, newest | 12,671 | 1,750 | 10.0 | `by_price`, `newest` |
| District, newest | 2,919 | 44 | 2.3 | `district_newest` |
| Apartments, 3 rooms, newest | 15,283 | 1,726 | 17.9 | `type_rooms_price`, `newest` |
| Apartments, 2 rooms, cheapest | 26,929 | 1,973 | 20.7 | table scan, `type_rooms_price` |
| Apartments, district, 2 rooms, to 100,000, newest | 1,175 | 235 | 16.7 | `type_rooms_price`, `newest` |
| Agency, newest | 17,924 | 291 | 16.2 | table scan, `agency_newest` |
| Text: one street (`васильк*`) | 170 | 579 | 1.2 | `search_text` |
| Text: a word in most addresses (`вулиця*`) | 62,915 | 599 | **319** | `search_text` |
| Map, 2 x 2 km | first 500 | 1,545 | **48.3** | `district_newest`, language only |
| Map, whole city | first 500 | 1,945 | 0.7 | `district_newest`, language only |

The target is 20 ms. An earlier run of the index side alone (median of 15) was faster in some
scenarios: "largest" took 14.7 ms, "price to 150,000" 46.7 ms, "2 rooms, cheapest" 18.3 ms. The
three results in bold miss the target in both runs.

Saving a property: the index row adds 0.25 ms (95th percentile 0.33 ms) to a save of 1.1 ms. The
target is 5 ms. Median of 101 saves of the excerpt and the price in one WP-CLI process.

Full rebuild: 97,063 properties in 23.5 s, peak memory 25 MB.

## Findings

- Every key is used by at least one scenario.
- Counting is the slow part: no key contains `is_sold`, so a count has to read the rows.
- A trial with two more keys, `(lang, is_sold, price, type_id, district_id, rooms, area)` and
  `(lang, is_sold, lat, lng, price)`, and without `type_rooms_price` brought "price to 150,000,
  largest" to 9.0 ms, the 2 x 2 km map to 0.8 ms and every other scenario except the common word
  under 17 ms (median of 15). Indexes took 58 MB, a save cost the same. Not applied.
- A full-text search for a word that most addresses contain is slow with any set of keys. With a
  second, rarer word the same query is fast, so this is a matter for the search query.

## Not measured

A cold cache, 10 and 50 thousand properties on the same setup, a VPS, parallel requests, the full
REST response.
