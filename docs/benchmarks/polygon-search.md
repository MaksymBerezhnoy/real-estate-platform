# Search inside a polygon on 19 thousand index rows

Measured on 2026-12-27 with index schema version 5 on the development database. Every scenario is
under 20 ms, most under 5 ms. **This is one small data volume on a development machine with a warm
cache**: it shows which key the optimizer takes, not how the query scales.

## Method

- Apple M4 Pro, 24 GB; DDEV on OrbStack; MariaDB 10.11.19 with its default settings.
- 19,396 index rows: 9,698 properties in two languages, all with coordinates in Kyiv. 8,343 rows of
  one language are not sold.
- The queries are the ones `PropertySearch` runs for a polygon, written by hand: the number of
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
| 1 x 1 km | none | 40 | 0.13 / 0.16 | 0.15 / 0.18 | 0.15 / 0.17 | `location` | `location` |
| 1 x 1 km | 2 rooms, to 100,000 | 0 | 0.10 / 0.14 | 0.12 / 0.14 | 0.12 / 0.14 | `location` | `location` |
| 1 x 1 km | apartments, 3 rooms | 8 | 0.11 / 0.12 | 0.12 / 0.14 | 0.12 / 0.13 | `location` | `location` |
| District | none | 1,406 | 4.02 / 4.16 | 0.14 / 0.16 | 3.62 / 4.06 | none (full scan) | `newest` |
| District | 2 rooms, to 100,000 | 158 | 3.33 / 3.42 | 0.54 / 0.58 | 3.77 / 4.35 | `by_price` | `newest` |
| District | apartments, 3 rooms | 274 | 1.51 / 2.06 | 0.35 / 0.49 | 1.86 / 2.63 | `type_rooms_price` | `newest` |
| Whole city | none | 8,343 | 5.94 / 7.78 | 0.09 / 0.10 | 9.72 / 11.79 | none (full scan) | `newest` |
| Whole city | 2 rooms, to 100,000 | 1,941 | 4.04 / 4.61 | 0.09 / 0.21 | 4.58 / 5.49 | `by_price` | `newest` |
| Whole city | apartments, 3 rooms | 1,493 | 1.52 / 2.24 | 0.12 / 0.28 | 1.74 / 2.06 | `type_rooms_price` | `newest` |

## What the optimizer does

- **A small area takes the spatial key**: `EXPLAIN` expects 66 rows for the 1 x 1 km rectangle,
  with or without other filters.
- **A large area does not.** From the size of a district the optimizer prefers a key of the other
  filters or of the sort order, or reads the whole table for the count, and checks the polygon row
  by row. "Newest" stops at the 12th match in the order of its key, so it is the fastest query of a
  large area.
- **Forcing the spatial key is slower for a large area.** With `FORCE INDEX (location)` the district
  takes 3-4.5 ms in every query, and the whole city 13-19 ms. For the small area it changes
  nothing. The search leaves the choice to the optimizer.
- `ST_Intersects` in place of `ST_Contains` gave the same plans and the same times.

## Query

```sql
SELECT COUNT(*) FROM wp_mbre_property_index
WHERE lang = 'en' AND is_sold = 0 AND price <= 100000 AND price >= 1 AND rooms = 2
  AND ST_Contains( ST_GeomFromText( 'POLYGON((30.440000 50.420000,30.500000 50.405000,30.560000 50.425000,30.570000 50.470000,30.520000 50.495000,30.460000 50.490000,30.430000 50.455000,30.440000 50.420000))', 0 ), location );
```

The page queries select `post_id` with the same conditions, `ORDER BY published_at DESC, post_id DESC`
or `ORDER BY price = 0, price, post_id`, and `LIMIT 12 OFFSET 0`.

## Not measured

- **MySQL 8.4**: no plan and no time. The test `PolygonSearchTest::test_spatial_key_serves_the_condition`
  only shows, on both servers of CI, that the condition can be answered from the spatial key.
- 100 thousand properties, a cold cache, deep pages, a polygon of hundreds of vertices, the full
  REST response.
