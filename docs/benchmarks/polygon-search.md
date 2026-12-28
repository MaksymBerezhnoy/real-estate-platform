# Search inside a polygon on 19 thousand index rows

Measured on 2026-12-27 with index schema version 5 on the development database. Every scenario is
under 20 ms, most under 5 ms. **This is one small data volume on a development machine with a warm
cache**: it shows which key the optimizer takes, not how the query scales.

## Method

- Apple M4 Pro, 24 GB; DDEV on OrbStack; MariaDB 10.11.19 with its default settings.
- 19,396 index rows: 9,698 properties in two languages, all with coordinates in Kyiv. 8,343 rows of
  one language are not sold.
- The condition is `ST_Intersects( polygon, location )`, the one the search uses. The queries are
  the ones `PropertySearch` runs for a polygon, written by hand: the number of
  matches, the first 12 IDs of "newest", and the first 12 IDs of "cheapest", which with a polygon is
  one query sorted by `price = 0, price, post_id`.
- Each query is timed in PHP around `mysqli`, with the transfer of the result. 21 runs after one
  warm-up run; the median and the 95th percentile, in milliseconds.
- Three areas: a rectangle of about 1 x 1 km in the center, an area of 7 vertices about the size
  of a district, and a rectangle around the whole city.

## Results

Median / 95th percentile, ms. "Key" is the key of `EXPLAIN` for the count and for "newest".

| Area | Filters | Found | Count | Newest | Cheapest | Key: count | Key: newest |
| --- | --- | ---: | ---: | ---: | ---: | --- | --- |
| 1 x 1 km | none | 40 | 0.12 / 0.24 | 0.10 / 0.13 | 0.12 / 0.14 | `location` | `location` |
| 1 x 1 km | 2 rooms, to 100,000 | 0 | 0.10 / 0.18 | 0.11 / 0.14 | 0.13 / 0.22 | `location` | `location` |
| 1 x 1 km | apartments, 3 rooms | 8 | 0.08 / 0.09 | 0.10 / 0.16 | 0.10 / 0.25 | `location` | `location` |
| District | none | 1,406 | 3.80 / 4.08 | 0.10 / 0.11 | 3.14 / 3.79 | none (full scan) | `newest` |
| District | 2 rooms, to 100,000 | 158 | 3.18 / 3.57 | 0.49 / 0.99 | 4.46 / 12.95 | `by_price` | `newest` |
| District | apartments, 3 rooms | 274 | 1.30 / 2.33 | 0.25 / 0.28 | 1.77 / 2.05 | `type_rooms_price` | `newest` |
| Whole city | none | 8,343 | 5.16 / 6.14 | 0.06 / 0.07 | 8.13 / 8.91 | none (full scan) | `newest` |
| Whole city | 2 rooms, to 100,000 | 1,941 | 3.81 / 4.63 | 0.14 / 0.21 | 4.17 / 5.70 | `by_price` | `newest` |
| Whole city | apartments, 3 rooms | 1,493 | 1.30 / 1.64 | 0.08 / 0.09 | 1.47 / 1.74 | `type_rooms_price` | `newest` |

## What the optimizer does

- **A small area takes the spatial key**: `EXPLAIN` expects 66 rows for the 1 x 1 km rectangle,
  with or without other filters.
- **A large area does not.** From the size of a district the optimizer prefers a key of the other
  filters or of the sort order, or reads the whole table for the count, and checks the polygon row
  by row. "Newest" stops at the 12th match in the order of its key, so it is the fastest query of a
  large area.
- **Forcing the spatial key is slower for a large area.** With `FORCE INDEX (location)` the district
  takes 3-5 ms in every query, and the whole city 16-17 ms. For the small area it changes
  nothing. The search leaves the choice to the optimizer.
- `ST_Contains` in place of `ST_Intersects` gave the same plans, the same numbers of rows and the
  same times within the noise of the measurement (it was measured first, on the same day). It is
  not used because MySQL 8 leaves out a point on the border and MariaDB finds it.

## MariaDB refuses one plan, and the search switches it off

Found on 2026-12-28, after the measurement above. For an area between the two sizes of the table
(from about 0.03 degrees across) MariaDB 10.11 can read the spatial key and drop rows with a
**rowid filter** built from another key: `EXPLAIN` shows `range|filter`, the key
`location|district_newest` and "Using rowid filter". Outside a transaction, which is how WordPress
runs its queries, that statement fails:

```
ERROR 1207 (25000): Update locks cannot be acquired during a READ UNCOMMITTED transaction
```

This is [MDEV-26123](https://jira.mariadb.org/browse/MDEV-26123), not fixed in MariaDB 10.11.19. Inside a
transaction the same statement answers, which is why the test suite of WordPress, which wraps
every test in a transaction, did not see it. MySQL 8.4 has no rowid filter and answers.

- **The fix:** on MariaDB a query with a polygon runs as
  `SET STATEMENT optimizer_switch = 'rowid_filter=off' FOR SELECT ...`. The switch lasts for that
  one statement, leaves the spatial key and every other key to the optimizer, and is not sent to
  MySQL or with a query that has no polygon. `IGNORE INDEX (location)` would also answer, but takes
  the spatial key away from the small areas that it serves in 0.1 ms.
- **The nine scenarios of the table were measured again** with and without the switch, inside a
  transaction so that both answer: the same keys, and times within the noise of the measurement
  (for example the count of the whole city 4.95 and 4.80 ms, "cheapest" of the district 2.84 and
  2.85 ms). The table stays as it is.
- **A sweep of 200 areas** through `PropertySearch` itself, outside a transaction: 100 rectangles
  and 100 irregular rings of 5 to 40 vertices, from 0 to 6,034 matches (median 364), each with no
  filter, with the rooms, a highest price, a type, a district, a word of the address and three
  filters at once, in each of the four sort orders, pages 1 and 2. 11,200 searches, **no database
  error**, and every total without a filter equal to the total of a full scan. Without the switch
  1,064 of the 9,836 queries of the first pages would have used the refused plan. A search (the
  count and the page of IDs) took 2.9 ms at the median and 20 ms at the 95th percentile. With a word
  of the address it took 18 ms at the median, 31 ms at the 95th percentile and 54 ms at most, the
  slowest search of the sweep; without a word at most 49 ms (a ring of 40 vertices over a large
  part of the city, checked row by row).

## Query

```sql
SELECT COUNT(*) FROM wp_mbre_property_index
WHERE lang = 'en' AND is_sold = 0 AND price <= 100000 AND price >= 1 AND rooms = 2
  AND ST_Intersects( ST_GeomFromText( 'POLYGON((30.440000 50.420000,30.500000 50.405000,30.560000 50.425000,30.570000 50.470000,30.520000 50.495000,30.460000 50.490000,30.430000 50.455000,30.440000 50.420000))', 0 ), location );
```

The page queries select `post_id` with the same conditions, `ORDER BY published_at DESC, post_id DESC`
or `ORDER BY price = 0, price, post_id`, and `LIMIT 12 OFFSET 0`.

## Not measured

- **MySQL 8.4**: no time, and no plan without a forced key. The test `PolygonSearchTest::test_spatial_key_serves_the_condition`
  only shows, on both servers of CI, that the condition can be answered from the spatial key.
- 100 thousand properties, a cold cache, deep pages, a polygon of hundreds of vertices, the full
  REST response.
