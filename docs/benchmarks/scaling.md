# The search and the pages with 10, 50 and 100 thousand properties

How the time grows with the number of properties: the index table against `WP_Query` with `meta_query`, and
whole pages with an empty and with a filled object cache.

<!-- results -->

Not measured yet. `bin/benchmark-scaling.sh` replaces this text.

<!-- /results -->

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
  compared. `WP_Query` returns IDs only and does not use the object cache.
- **Pages.** One visitor, one request at a time, 21 after one warm-up request, from the same computer: HTML or JSON
  only, no images, scripts or styles. The number of queries and their time come from 11 separate requests with
  `SAVEQUERIES`, which does not touch the timed ones. The four filters are the type, the district, two rooms and a price
  up to 100,000.
- **"Empty object cache"** means that Redis is emptied before every request. The rest is warm: OPcache has the
  compiled PHP files, and the buffer pool of the database has the pages that the earlier runs have read. A server right
  after a restart is slower, and this is not measured. **"Filled"**: the same page was requested just before. The script
  first checks that the server reads the Redis database that is emptied.
- **The buffer pool** is in the first table. When it is smaller than the tables, `WP_Query` also waits for the disk.
- **The second language.** English versions are not generated yet. The index gets a copy of every row with another
  language and a neutral text, as in [the report about the index](property-index.md), so it has twice the rows.
  `WP_Query` works without a second language, which is in its favor. Once the generator creates English versions, the
  script stops adding copies, but `WP_Query` will need a condition on the language first: without it it would return both
  languages, and the comparison of the IDs would stop the script.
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

Not done yet. The same script runs on a server with nginx, PHP-FPM, MariaDB and Redis:
[the instructions](vps.md).

## Repeating it

The three volumes should take 45 to 80 minutes on this kind of machine, most of it for the generator. That is an
estimate from runs with up to 10,000 properties and from the earlier measurements.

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
