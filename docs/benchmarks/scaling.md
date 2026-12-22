# The search and the pages with 10, 50 and 100 thousand properties

How the time grows with the number of properties: the index table against `WP_Query` with `meta_query`, and
whole pages with an empty and with a filled object cache.

<!-- results -->

Not measured yet. `bin/benchmark-scaling.sh` replaces this text.

<!-- /results -->

## Method

- **A separate database** for every volume, `mbre_bench_<count>`, filled by
  `wp mbre generate --count=<count> --seed=42 --today=2026-12-01 --reset`. The script stops before any change when
  the name of the database does not contain "bench". It also uses its own Redis database.
- **The production environment** of Bedrock, without `SAVEQUERIES`, `WP_DEBUG` and Query Monitor.
- **Search.** `bin/benchmark-index.php`: 21 runs of every scenario after one warm-up run, median and 95th percentile,
  timed in PHP around the calls. A catalog scenario is two queries, the number of matches and the first 12 IDs. Both
  sides must return the same number and the same IDs, otherwise the script stops. The map scenarios have no order, so
  their results are not compared. `WP_Query` returns IDs only and does not use the object cache.
- **Pages.** One visitor, one request at a time, 21 after one warm-up request, from the same computer: HTML or JSON
  only, no images, scripts or styles. The number of queries and their time come from 11 separate requests with
  `SAVEQUERIES`, which does not touch the timed ones. The four filters are the type, the district, two rooms and a price
  up to 100,000.
- **"Empty object cache"** means that Redis is emptied before every request. The rest is warm: OPcache has the
  compiled PHP files, and the buffer pool of the database has the pages that the earlier runs have read. A server right
  after a restart is slower, and this is not measured. **"Filled"**: the same page was requested just before.
- **The buffer pool** is in the first table. When it is smaller than the tables, `WP_Query` also waits for the disk.
- **The second language.** English versions are not generated yet. The index gets a copy of every row with another
  language and a neutral text, as in [the report about the index](property-index.md), so it has twice the rows.
  `WP_Query` works without a second language, which is in its favor. Once the generator creates English versions, the
  script stops adding copies, and the same command measures them.
- **The grid of the home page** shows four properties and no pages, but `PropertySearch` counts all matches first. The
  two queries are timed together and apart.
- **The password condition** `LENGTH(post_password) = 0` of `PublicListings` is timed in the queries of the feed and of
  the sitemap, with the filter and with the filter removed, without the object cache.

## Limits of these numbers

- A development machine: the client, PHP, the database and Redis share the CPU. The ratio between two columns says more
  than a number alone. For numbers from a server see "The same on a server".
- One visitor at a time. Many visitors at once are in [the load test](object-cache.md).
- PHP's own web server instead of nginx with PHP-FPM, unless `BENCH_URL` was set.
- No third-party plugins, no unique photo files: every property uses files of one shared set.
- Generated data. The distributions are plausible, but they are not those of a real agency.

## The same on a server

Not done yet. The same script runs on a server with nginx, PHP-FPM, MariaDB and Redis.

## Repeating it

The three volumes should take 45 to 70 minutes on this kind of machine, most of it for the generator. That is an
estimate from runs with up to 4,000 properties and from the earlier measurements.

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
