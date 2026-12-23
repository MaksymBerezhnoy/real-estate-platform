# The search and the pages with 10, 50 and 100 thousand properties

How the time grows with the number of properties: the index table against `WP_Query` with `meta_query`, and
whole pages with an empty and with a filled object cache.

<!-- results -->

![Time of one search by the number of properties](scaling.svg)

### Runs

| Properties | Published | Photos | Meta rows | Old ones deleted, s | Generated, s | Index rebuilt, s | Posts and meta, MB | Index table, MB | Buffer pool, MB |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 10,000 | 9,698 | 114,931 | 339,864 | 0 | 249 | 1.5 | 274 | 9 | 4096 |
| 50,000 | 48,536 | 574,983 | 1,699,968 | 0 | 1,524 | 10.8 | 1341 | 40 | 4096 |
| 100,000 | 97,063 | 1,149,956 | 3,399,914 | 0 | 3,169 | 37.8 | 2666 | 75 | 4096 |

- 10,000: 2026-12-22, commit `90c1cd1`, Ubuntu 24.04 container on the laptop of the owner (Apple M4 Pro, 14 CPUs), not a server; MariaDB or MySQL 10.11.14-MariaDB-0ubuntu0.24.04.1, PHP 8.3.6, object cache: Redis, pages from the server at BENCH_URL.
- 50,000: 2026-12-22, commit `90c1cd1`, Ubuntu 24.04 container on the laptop of the owner (Apple M4 Pro, 14 CPUs), not a server; MariaDB or MySQL 10.11.14-MariaDB-0ubuntu0.24.04.1, PHP 8.3.6, object cache: Redis, pages from the server at BENCH_URL.
- 100,000: 2026-12-22, commit `90c1cd1`, Ubuntu 24.04 container on the laptop of the owner (Apple M4 Pro, 14 CPUs), not a server; MariaDB or MySQL 10.11.14-MariaDB-0ubuntu0.24.04.1, PHP 8.3.6, object cache: Redis, pages from the server at BENCH_URL.

### Search, ms: median (p95)

| Scenario | 10,000, found | 10,000, `WP_Query` | 10,000, index | 50,000, found | 50,000, `WP_Query` | 50,000, index | 100,000, found | 100,000, `WP_Query` | 100,000, index |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| No filters, newest | 8,325 | 90 (108) | 0.8 (0.8) | 41,802 | 105 (315) | 3.8 (4.6) | 83,536 | 449 (2030) | 8.5 (10.8) |
| No filters, cheapest | 8,325 | 146 (169) | 0.9 (1.0) | 41,802 | 801 (961) | 3.3 (3.4) | 83,536 | 1869 (2523) | 7.8 (8.5) |
| No filters, most expensive | 8,325 | 117 (176) | 0.8 (0.8) | 41,802 | 722 (921) | 3.9 (5.0) | 83,536 | 2953 (6235) | 7.8 (14.7) |
| No filters, largest | 8,325 | 117 (159) | 0.8 (0.8) | 41,802 | 1097 (1628) | 4.0 (6.9) | 83,536 | 1934 (3112) | 6.7 (7.0) |
| Price to 150,000, largest | 6,634 | 182 (216) | 1.0 (1.0) | 33,411 | 1052 (1495) | 5.7 (8.2) | 66,873 | 2432 (4443) | 8.9 (9.0) |
| Price to 50,000, newest | 1,290 | 107 (118) | 0.2 (0.3) | 6,407 | 672 (855) | 0.8 (1.3) | 12,671 | 1846 (2816) | 1.9 (3.1) |
| District, newest | 288 | 2.3 (2.3) | 0.1 (0.1) | 1,457 | 12 (20) | 0.2 (0.3) | 2,919 | 37 (46) | 0.4 (0.5) |
| Apartments, 3 rooms, newest | 1,496 | 94 (119) | 0.3 (0.3) | 7,550 | 572 (690) | 0.8 (0.9) | 15,283 | 1736 (2878) | 1.6 (1.7) |
| Apartments, 2 rooms, cheapest | 2,684 | 160 (191) | 0.4 (0.4) | 13,477 | 920 (1499) | 1.6 (1.6) | 26,929 | 1997 (2529) | 2.7 (2.8) |
| Apartments, district, 2 rooms, to 100,000, newest | 112 | 15 (16) | 1.5 (1.5) | 604 | 105 (116) | 11 (17) | 1,175 | 228 (407) | 16 (19) |
| Rare: house, district, 3 rooms, to 100,000 | 2 | 5.8 (6.4) | 0.7 (0.7) | 10 | 42 (61) | 32 (42) | 13 | 74 (96) | 80 (132) |
| Agency, newest | 1,757 | 13 (14) | 0.2 (0.3) | 9,120 | 111 (179) | 1.1 (1.8) | 17,924 | 241 (394) | 1.7 (1.9) |
| Text: one street | 18 | 15 (18) | 0.2 (0.2) | 93 | 144 (189) | 0.5 (0.6) | 170 | 224 (673) | 0.8 (1.9) |
| Text: a word in most addresses | 6,319 | 17 (21) | 13 (13) | 31,632 | 123 (158) | 80 (88) | 62,915 | 244 (510) | 183 (210) |
| Map, 2 x 2 km | 102 | 113 (114) | 0.2 (0.2) | 500 | 739 (921) | 0.8 (0.9) | 500 | 1279 (1635) | 0.9 (1.0) |
| Map, whole city | 500 | 156 (186) | 0.3 (0.3) | 500 | 1170 (1379) | 0.3 (0.4) | 500 | 1682 (2163) | 0.3 (0.3) |

### Whole pages, ms: median (p95), number of queries and their time

| Page, empty object cache | 10,000, time | 10,000, queries | 50,000, time | 50,000, queries | 100,000, time | 100,000, queries |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Home | 31 (35) | 36, 2.6 ms | 43 (45) | 36, 6.7 ms | 35 (50) | 36, 9.2 ms |
| Catalog | 29 (31) | 27, 4.4 ms | 32 (36) | 27, 5.9 ms | 44 (85) | 27, 16.9 ms |
| Catalog, 4 filters | 28 (50) | 27, 5.4 ms | 35 (36) | 27, 9.4 ms | 57 (61) | 27, 23.5 ms |
| Property | 30 (33) | 35, 3.2 ms | 40 (57) | 35, 8.2 ms | 47 (54) | 35, 25.1 ms |
| Endpoint | 14 (15) | 15, 1.5 ms | 16 (18) | 15, 5.1 ms | 24 (26) | 15, 8.7 ms |
| Endpoint, 4 filters | 11 (13) | 15, 2.2 ms | 24 (27) | 15, 10.9 ms | 31 (41) | 15, 21.0 ms |
| Feed of the catalog | 46 (56) | 33, 30.5 ms | 204 (246) | 33, 231.8 ms | 406 (446) | 33, 387.0 ms |
| Sitemap of properties, page 1 | 54 (71) | 13, 7.0 ms | 64 (73) | 13, 8.2 ms | 59 (68) | 13, 8.0 ms |

| Page, filled object cache | 10,000, time | 10,000, queries | 50,000, time | 50,000, queries | 100,000, time | 100,000, queries |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Home | 22 (23) | 2, 0.9 ms | 32 (52) | 2, 3.7 ms | 36 (52) | 2, 7.5 ms |
| Catalog | 23 (24) | 2, 0.8 ms | 25 (31) | 2, 3.4 ms | 39 (49) | 2, 8.1 ms |
| Catalog, 4 filters | 29 (31) | 2, 1.8 ms | 28 (30) | 2, 6.5 ms | 55 (66) | 2, 15.5 ms |
| Property | 27 (28) | 2, 1.2 ms | 30 (33) | 2, 5.1 ms | 59 (71) | 2, 30.5 ms |
| Endpoint | 7.5 (8.1) | 2, 0.8 ms | 14 (16) | 2, 3.8 ms | 17 (17) | 2, 7.3 ms |
| Endpoint, 4 filters | 8.5 (9.1) | 2, 1.5 ms | 14 (18) | 2, 5.9 ms | 28 (31) | 2, 12.9 ms |
| Feed of the catalog | 8.7 (9.4) | 0, 0.0 ms | 9.5 (10.8) | 0, 0.0 ms | 8.0 (8.4) | 0, 0.0 ms |
| Sitemap of properties, page 1 | 42 (47) | 0, 0.0 ms | 42 (50) | 0, 0.0 ms | 42 (50) | 0, 0.0 ms |

### The grid of the home page, ms: median (p95)

| Query | 10,000 | 50,000 | 100,000 |
| --- | ---: | ---: | ---: |
| Search, as it is | 0.8 (0.9) | 5.7 (7.1) | 9.4 (14.2) |
| COUNT(*) only | 0.7 (0.7) | 3.6 (4.3) | 7.4 (10.5) |
| Page only | 0.0 (0.1) | 0.1 (0.1) | 0.1 (0.1) |

### The password condition in the feed and in the sitemap, ms: median (p95)

| Query | 10,000, without | 10,000, with | 50,000, without | 50,000, with | 100,000, without | 100,000, with |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Feed, as it is | 2.7 (2.9) | 11 (18) | 12 (17) | 104 (127) | 24 (25) | 268 (335) |
| Feed, no_found_rows | 0.1 (0.2) | 0.2 (0.3) | 0.1 (0.1) | 0.2 (0.2) | 0.2 (0.2) | 0.4 (0.5) |
| Sitemap, number of pages | 3.3 (3.9) | 14 (16) | 11 (13) | 63 (83) | 21 (34) | 195 (381) |
| Sitemap, list of page 1 | 33 (55) | 37 (46) | 51 (78) | 30 (38) | 66 (94) | 53 (84) |

### Plans with 100,000 properties

| Query | Rows | Type | Key | Extra |
| --- | ---: | ---: | ---: | ---: |
| No filters, newest, count | 95,187 | ref | district_newest | Using where; Using index |
| No filters, newest, page | 95,187 | range | newest | Using where; Using index |
| No filters, cheapest, count | 95,187 | ref | district_newest | Using where; Using index |
| No filters, cheapest, count of unknown prices | 1 | ref | by_price | Using where; Using index |
| No filters, cheapest, page | 95,187 | range | by_price | Using where; Using index |
| No filters, most expensive, count | 95,187 | ref | district_newest | Using where; Using index |
| No filters, most expensive, page | 95,187 | range | by_price | Using where; Using index |
| No filters, largest, count | 95,187 | ref | district_newest | Using where; Using index |
| No filters, largest, page | 95,187 | ref | by_area | Using where; Using index |
| Price to 150,000, largest, count | 95,187 | ref | type_rooms_price | Using where; Using index |
| Price to 150,000, largest, page | 95,187 | ref | by_area | Using where |
| Price to 50,000, newest, count | 26,218 | range | by_price | Using where; Using index |
| Price to 50,000, newest, page | 95,187 | range | newest | Using where |
| District, newest, count | 2,919 | ref | district_newest | Using where; Using index |
| District, newest, page | 2,919 | ref | district_newest | Using where; Using index |
| Apartments, 3 rooms, newest, count | 32,424 | ref | type_rooms_price | Using where; Using index |
| Apartments, 3 rooms, newest, page | 95,187 | range | newest | Using where |
| Apartments, 2 rooms, cheapest, count | 54,852 | ref | type_rooms_price | Using where; Using index |
| Apartments, 2 rooms, cheapest, count of unknown prices | 1 | ref | type_rooms_price | Using where; Using index |
| Apartments, 2 rooms, cheapest, page | 54,852 | range | type_rooms_price | Using where; Using index |
| Apartments, district, 2 rooms, to 100,000, newest, count | 39,590 | ref | type_rooms_price | Using index condition; Using where |
| Apartments, district, 2 rooms, to 100,000, newest, page | 95,187 | range | newest | Using where |
| Rare: house, district, 3 rooms, to 100,000, count | 1,000 | range | type_rooms_price | Using index condition; Using where |
| Rare: house, district, 3 rooms, to 100,000, page | 95,187 | range | newest | Using where |
| Agency, newest, count | 38,390 | ref | agency_newest | Using where; Using index |
| Agency, newest, page | 38,390 | ref | agency_newest | Using where; Using index |
| Text: one street, count | 1 | fulltext | search_text | Using where |
| Text: one street, page | 1 | fulltext | search_text | Using where; Using filesort |
| Text: a word in most addresses, count | 1 | fulltext | search_text | Using where |
| Text: a word in most addresses, page | 1 | fulltext | search_text | Using where; Using filesort |
| Map, 2 x 2 km, points | 21,828 | range | map | Using where; Using index |
| Map, whole city, points | 95,187 | range | map | Using where; Using index |
| Feed, as it is, with the condition | 194,126 | ref | type_status_date | Using where |
| Feed, no_found_rows, with the condition | 194,126 | ref | type_status_date | Using where |
| Sitemap, number of pages, with the condition | 194,126 | ref | type_status_author | Using index condition; Using where; Using filesort |
| Sitemap, list of page 1, with the condition | 12,372 | index | PRIMARY | Using where |
| Feed, as it is, without the condition | 223,610 | ref | type_status_date | Using where; Using index |
| Feed, no_found_rows, without the condition | 223,610 | ref | type_status_date | Using where; Using index |
| Sitemap, number of pages, without the condition | 194,126 | ref | type_status_author | Using where; Using index; Using filesort |
| Sitemap, list of page 1, without the condition | 194,126 | ref | type_status_author | Using where; Using index; Using filesort |

<!-- /results -->

## What the numbers say

All of them come from a container on the laptop of the owner, **not from a server**.

**The index against `meta_query`.** The scenario of the chart takes 2.7 ms against 2.0 s with 100 thousand properties.
Without filters or with one or two of them the index needs 0.3 to 9 ms there. Three scenarios are slower:

- *A word in most addresses*, 183 ms: the full-text index returns 63 thousand rows, and each of them is read.
- *Rare: house, district, 3 rooms, to 100,000*, 80 ms, **no better than `WP_Query` with 74 ms**. The count is fast, the
  page is not: MariaDB walks the key `newest` from the newest property on, expecting to fill a page of 12 soon, and with
  13 matches it reads almost the whole catalog. *Apartments, district, 2 rooms, to 100,000*, 16 ms, is a milder case of
  the same. In a table with ten copies of the 10-thousand index the page of a similar query took 50 ms, with
  `FORCE INDEX (type_rooms_price)` 1.0 ms: [one check by hand](data/rare-page.txt). The search knows the number of
  matches before it asks for the page, so it could choose the key by it.

**The ratio is not stable.** [The earlier report](property-index.md) measured the same 100 thousand properties (seed 42)
in DDEV, median (p95) in ms:

| Scenario | `WP_Query`, then | `WP_Query`, now | Index, then | Index, now |
| --- | ---: | ---: | ---: | ---: |
| Apartments, 2 rooms, cheapest | 1,458 (1,548) | 1,997 (2,529) | 2.6 (2.7) | 2.7 (2.8) |
| No filters, most expensive | 1,165 (1,298) | 2,953 (6,235) | 6.7 (6.9) | 7.8 (14.7) |
| No filters, newest | 211 (242) | 449 (2,030) | 6.7 (6.9) | 8.5 (10.8) |

In the scenario of the chart the index is about 560 times faster in one run and about 735 times in the other. Read it as
"hundreds of times", not as an exact number. The cause of the slower `WP_Query` was not found. Two differences are known:
the file synchronization of DDEV ran next to this measurement (its load during the earlier one was not recorded), and
the database is another build of MariaDB 10.11 with other settings.

**`COUNT(*)` for the grid of the home page.** The grid shows no number of matches, yet the count takes about two thirds
to four fifths of its time: 3.6 of 5.7 ms with 50 thousand properties, 7.4 of 9.4 ms with 100 thousand. The four IDs
alone take 0.1 ms. The remaining 2 ms belong to neither query; the three rows were measured in separate series, and what
is in these 2 ms was not looked into. Skipping the count would save about a tenth to a fifth of the home page with a filled cache (32 and 36 ms), on every view:
search results are not cached. Worth doing from 50 thousand on, not urgent; with 10 thousand it is 0.7 ms.

**`LENGTH(post_password)` in the feed and the sitemap.** The condition itself is cheap, but the column is in no key, so
MariaDB reads every published row instead of the key alone. With 100 thousand properties the feed query takes 268 ms
instead of 24, the number of sitemap pages 195 ms instead of 21. The list of one sitemap page does not suffer.
`no_found_rows` solves it for the feed, which has no use for the total: 0.4 ms with the condition. The whole feed takes
406 ms with an empty object cache and 8 ms with a filled one, but every saved post makes the cached queries
stale. The feeds skip the total since this measurement. The 0.4 ms are for the catalog feed without a language condition: feeds of a term
and feeds on a site with Polylang no longer count, their list query was not measured. The number of sitemap pages needs it, so there only a cached number or a key would help.

**The property page** with 100 thousand properties takes 59 ms with a filled object cache and 47 ms with an empty one, and
its two remaining queries take 30.5 ms. That a filled cache is slower is not explained.

**The last step of a rebuild,** `IndexTable::delete_all_unpublished()`, compares the whole index with the posts. With
97,063 rows of one language, in five series, each after a restart of the database:

| Run | Time |
| --- | ---: |
| The very first, right after the rebuild and a restart | 4.2 s |
| The first after each of four more restarts | 0.6 to 0.8 s |
| The next 21, median of each series | 0.16 to 0.22 s |

After the first restart the disk cache outside the container was probably cold as well. This is the time of the search
for such rows, without deleting any: `wp mbre index rebuild` had written a new table with 97,063 rows just before the
first run, and as many were there after it. The script itself compared the numbers only from the second run on; now it
checks all of them. That rebuild took 15.3 s, the one of the benchmark right after the generator 37.8 s, and the step
is a plain `SELECT` that locks no rows: ranges of IDs are not needed at this size. A second language doubles the rows. The data:
[`cleanup-100000.json`](data/cleanup-100000.json), the script: `bin/benchmark/cleanup.php`.

**The plans:** every scenario of the catalog and the map uses a key, and no key is unused.

## Emptying Redis on a large site

The first attempt with 50 thousand properties stopped at `wp cache flush`: `FLUSHDB` took 2.48 s, and the Redis plugin
waits for an answer for one second. The numbers of this section come from checks by hand, not from the script; their
output is in [`redis-flush.txt`](data/redis-flush.txt). This concerns a real site too:

- **Who empties Redis:** `wp cache flush`, the button of the Redis plugin, and WordPress itself, before and after it
  updates its database for a new version. The property plugin and its commands never do: `wp mbre index rebuild` and the
  generator only free the memory of their own process.
- **What happens:** the command ends with an error although Redis carries on. Redis answers nobody meanwhile. In a test
  with 7 million small keys (2.5 s) five of ten visitors, one every 0.3 s, got a 500 after one second. An update of the
  WordPress database would probably stop at the same place; that was read in the code and not tried.
- **What helps:** `lazyfree-lazy-user-flush yes` in the configuration of Redis (6.2 or newer) frees the memory in the
  background. In the same test all ten visitors got a 200, the slowest in 0.12 s. A higher `WP_REDIS_READ_TIMEOUT` saves
  the command, but visitors would wait longer.

## Method

- **A separate database** for every volume, `mbre_bench_<count>`. The script first deletes what an earlier run left,
  `wp mbre generate --count=0 --reset`, and then fills it, `wp mbre generate --count=<count> --seed=42
  --today=2026-12-01`: the two are timed apart. It stops before any change when the name of the database does not
  contain "bench".
- **A separate Redis database,** number 1 or `BENCH_REDIS_DATABASE`: the script empties it again and again. It refuses the
  number that the site of the same checkout uses, but it cannot know about other sites with the same Redis.
- **What stays afterwards:** the databases, several gigabytes with 100 thousand properties, and about 100 MB of photos
  for each. Drop every `mbre_bench_<count>` with `DROP DATABASE` and delete the directories with the same names in
  `web/app/uploads`. Look at the names first: `mbre-photos` there belongs to the site.
- **The bench databases are made for this and start empty. Never use a copy of a real site:** the script deletes every
  property with its gallery.
- **The photos** go to a directory of their own, `web/app/uploads/<database>`, about 100 MB. The generator copies them
  when the database is new, and in the common directory it would write over the files of the site in the same checkout.
  A separate checkout is still better: nobody changes its code during the hours of a run.
- **Nothing else may use the database server meanwhile:** another load test, an import or a test suite would change the
  numbers. The query cache of the server must be off, otherwise the script stops.
- **The production environment** of Bedrock, without `SAVEQUERIES`, `WP_DEBUG` and Query Monitor.
- **Search.** `bin/benchmark-index.php`: 21 runs of every scenario after one warm-up run, median and 95th percentile,
  timed in PHP. The catalog scenarios call `PropertySearch`, as the site does: the number of matches and the first 12
  IDs, and for "cheapest" without a price limit also the number of unknown prices. Both sides must return the same number
  and the same IDs, otherwise the script stops, and with 10 thousand properties or more every scenario must find
  something. The map has no code yet: its query is written in the script and has no order, so its results are not
  compared. `WP_Query` returns IDs only and does not use the object cache. Its arguments are in the list `$scenarios` and
  in `$args` of the script: the same filters, order, page of 12 and count.
- **The order.** For every scenario first all runs of the index, then all runs of `WP_Query`. They do not alternate, so a
  burst of other load can hit one side only.
- **The keys of `wp_postmeta`** are those of WordPress: `post_id` and `meta_key`, none on the value. A key made for these
  queries could make `WP_Query` faster; that was not tried.
- **Pages.** One visitor, one request at a time, 21 after one warm-up request, from the same computer: HTML or JSON
  only, no images, scripts or styles. The number of queries and their time come from 11 separate requests with
  `SAVEQUERIES`, which does not touch the timed ones. They always go to PHP's own server, also when `BENCH_URL` names
  another one for the times. So the two numbers of a cell come from different requests to different servers, and the
  queries can take longer than the page: the feed with 50 thousand properties has 204 ms and 231.8 ms. The four filters are the type, the district, two rooms and a price
  up to 100,000.
- **"Empty object cache"** means that Redis is emptied before every request. The rest is warm: OPcache has the
  compiled PHP files, and the buffer pool of the database has the pages that the earlier runs have read. A server right
  after a restart is slower, and this is not measured. **"Filled"**: the same page was requested just before. The script
  first checks that the server reads the Redis database that is emptied.
- **The Redis timeout.** The script raises `WP_REDIS_READ_TIMEOUT` to 120 s for its own WP-CLI commands only, with
  `--exec`: emptying a full Redis takes seconds. The measured requests are answered by other processes, and nothing is
  written to a configuration file. Asked for the timeout of the Redis client, PHP-FPM behind nginx and PHP's own server
  both answered 1 s, the default of the plugin, and WP-CLI with the option 120 s.
- **The buffer pool** is in the first table. When it is smaller than the tables, `WP_Query` also waits for the disk.
- **The second language.** The benchmark runs without Polylang, so there are no English versions. The
  index gets a copy of every row with another language and a neutral text, as in
  [the report about the index](property-index.md), so it has twice the rows. `WP_Query` works without a second
  language, which is in its favor. If the benchmark moves to real English versions, the script no longer needs the
  copies, but `WP_Query` will need a condition on the language first: without it it would return both languages, and
  the comparison of the IDs would stop the script.
- **The grid of the home page** shows four properties and no pages, but `PropertySearch` counts all matches first. The
  two queries are timed together and apart.
- **The password condition** `LENGTH(post_password) = 0` of `PublicListings` is timed in the queries of the feed and of
  the sitemap, with the filter and with the filter removed, without the object cache.

## This run

- **The machine:** an Ubuntu 24.04 container prepared by `bin/setup-benchmark-server.sh`, limited to 7 GB of memory, with
  MariaDB, Redis, nginx and PHP-FPM of its own. The buffer pool was set to 4 GB by hand.
- **Versions:** WordPress 7.1.4, PHP 8.3.6, MariaDB 10.11.14, Redis 7.0.15, nginx 1.24.0.
- **The code:** commit `90c1cd1`, with the version of `bin/benchmark-scaling.sh` that came with these numbers.
- **Without Polylang:** the site has it now, but the script activates only the property plugin, so what Polylang adds to
  a page or to a query is not in these numbers.
- **The database** was dropped and created again before every volume, so there were no old properties to delete.
- **An earlier attempt was thrown away:** a long test suite ran on the development site next to it. All three volumes
  were measured again.
- **Other load.** The processes of the development site on the same laptop were listed every 20 seconds:

  | Properties | Time | Other tests while the database was filled | Other tests while it was measured |
  | --- | --- | --- | --- |
  | 50,000 | 23:05 to 23:35 | two short runs of unit tests | none |
  | 100,000 | 23:35 to 00:38 | two short runs of unit tests | none |
  | The last step of a rebuild | 00:38 to 00:39 | - | none |
  | 10,000 | 00:39 to 00:44 | none | none |

  The file synchronization of DDEV ran all the time and took one to four of the 14 CPUs. That may explain a part of
  the distance between a median and its 95th percentile.

## Limits of these numbers

- A development machine: the client, PHP, the database and Redis share the CPU. The ratio between two columns says more
  than a number alone. For numbers from a server see "The same on a server".
- One visitor at a time. Many visitors at once are in [the load test](object-cache.md).
- PHP's own web server instead of nginx with PHP-FPM, unless `BENCH_URL` was set.
- No third-party plugins, no unique photo files: every property uses files of one shared set.
- Generated data. The distributions are plausible, but they are not those of a real agency.

## The same on a server

Not done yet. The same script runs on a server with nginx, PHP-FPM, MariaDB and Redis:
[the instructions](vps.md).

## Repeating it

The three volumes took 1 hour 40 minutes on this machine, most of it for the generator. With one database for all of
them the script also has to delete the smaller volume before it writes the next one, about 4 minutes for 10 thousand
properties.

With DDEV the databases have to be created once, and the buffer pool should hold the largest one (about 3 GB with 100
thousand properties). The pool goes back to its old size when the database container restarts, or with the second
number below:

```bash
for count in 10000 50000 100000; do ddev mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS mbre_bench_$count; GRANT ALL ON mbre_bench_$count.* TO 'db'@'%'"; done
```

```bash
ddev mysql -uroot -proot -e 'SET GLOBAL innodb_buffer_pool_size = 4294967296'
```

```bash
ddev exec bin/benchmark-scaling.sh
```

```bash
ddev mysql -uroot -proot -e 'SET GLOBAL innodb_buffer_pool_size = 536870912'
```

The variables are described at the top of `bin/benchmark-scaling.sh`. `php bin/benchmark/report.php` writes the tables
and the chart again from the files in `data/` without measuring.
