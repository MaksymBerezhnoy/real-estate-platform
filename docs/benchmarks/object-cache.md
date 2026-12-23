# The site under load, without and with Redis

Measured on 2026-12-17 at commit `f869638` with the scenario in `tests/load/` (see "Load test" in the
README): 9,698 published properties, the local DDEV site. The home page has changed since, in #76.

**Now, at commit `c2ea6c6`: the home page takes about 25 ms at the median without Redis, with a warm one, and
with a warm one and a save every second.** Redis changes the median of any page by 1 ms at most. The numbers
are in "The home page after the change". An empty Redis, saves without Redis and full speed were not measured
again.

**Before #76**, which the other sections describe:

- **Redis helped one page, the home page: 163 ms to 24 ms at the median.** Its grid of new properties ran a
  query of 120-130 ms, and Redis kept the result.
- **Any save of a property took that gain away.** With a save every second the home page took 149 ms with
  a warm Redis and 159 ms without Redis.
- **The catalog, the endpoint and the property page hardly changed: 1-2 ms.** The database takes about 3 ms
  of a catalog or a property page (5 ms with filters) and Redis removes 2 of them, out of 26-28 ms.
- The limits of the scenario are for regressions on this machine. They say nothing about a server.

## Method

- Apple M4 Pro, 24 GB; DDEV v1.25.5 on OrbStack (14 CPUs, 12 GB); nginx, PHP-FPM 8.3 with 8 processes;
  MariaDB 10.11.19 with a buffer pool of 512 MB, more than the 270 MB of the tables that are read; Redis
  8.12.2, PhpRedis 6.3.0, Redis Object Cache 3.1.1; k6 v2.4.0 on the same computer, over HTTPS.
- The site ran in the production environment of Bedrock, with Query Monitor deactivated: no `SAVEQUERIES`,
  no `WP_DEBUG`, no Xdebug. Before each series a request read these constants in PHP-FPM.
- One load for every run: `SEED=42 RATE=6 DURATION=90`, which is 540 visits and the same 2,700 requests.
  60% are catalog pages, 15% the endpoint, 20% property pages and 5% the home page.
- **Without Redis**: the drop-in is removed. **Cold**: Redis is emptied seconds before the first visitor.
  **Warm**: the same 2,700 requests ran before. A cold run is cold only at its start.
- **With saves**: a WP-CLI process saves one of ten properties about every second.
- Three runs each, the states in another order every time. The tables show the median of the three runs and
  in brackets the lowest and the highest.
- Two runs without Redis were thrown away and repeated: the computer went to sleep in the middle of them
  (system log), and they took 39 and 99 minutes instead of two.

## Response time, ms

Every run in this table answered 26 requests per second, the rate of the visitors. No request failed and no
content check failed in any of the 24 runs behind this report.

| Page | State | p50 | p95 | p50 with saves | p95 with saves |
| --- | --- | ---: | ---: | ---: | ---: |
| Home | Without Redis | 163 (163-180) | 217 (209-240) | 159 (156-174) | 213 (194-271) |
| Home | Cold | 25 (25-27) | 41 (41-43) | 155 (153-155) | 200 (198-238) |
| Home | Warm | **24** (24-24) | **37** (33-39) | 149 (149-150) | 187 (186-216) |
| Catalog | Without Redis | 28 (28-31) | 41 (40-47) | 28 (27-30) | 41 (40-47) |
| Catalog | Cold | 28 (28-29) | 44 (43-47) | 28 (28-29) | 44 (42-46) |
| Catalog | Warm | 27 (27-27) | 40 (40-41) | 27 (27-27) | 41 (39-41) |
| Endpoint | Without Redis | 12 (12-13) | 22 (22-25) | 12 (11-12) | 23 (20-26) |
| Endpoint | Cold | 12 (12-12) | 23 (23-24) | 12 (12-12) | 24 (22-24) |
| Endpoint | Warm | 11 (11-12) | 23 (21-23) | 11 (11-11) | 21 (21-23) |
| Property | Without Redis | 26 (25-28) | 36 (32-42) | 26 (24-27) | 34 (33-43) |
| Property | Cold | 26 (26-26) | 39 (38-40) | 26 (26-27) | 40 (34-40) |
| Property | Warm | 24 (24-25) | 35 (34-35) | 25 (25-25) | 35 (35-36) |

Requests per run: home 116, catalog 1,614, endpoint 446, property 524. The p95 of the home page therefore
rests on six requests.

**An empty Redis costs little.** In the first ten seconds after the flush the medians were 32-41 ms for the
home page, 30-35 for the catalog, 13-18 for the endpoint and 25-33 for a property.

**Saves and the index.** The nine runs with saves made 758 of them. After each one the index had the new
price, and at the end the endpoint found the last price of every property. The checksums of the posts, the
meta, the term relationships and the index were the same before and after every run.

### Full speed

Eight visitors at a time, as many as PHP-FPM has processes, without pauses, no saves.

| | Without Redis | Warm |
| --- | ---: | ---: |
| Requests per second | 190 (184-203) | 230 (220-235) |
| Home, p50 / p95 | 262 / 355 | 32 / 41 |
| Catalog, p50 / p95 | 30 / 49 | 35 / 49 |
| Endpoint, p50 / p95 | 13 / 32 | 15 / 30 |
| Property, p50 / p95 | 27 / 44 | 34 / 44 |

The site answers 21% more requests, and all of that comes from the home page. The other pages are slower at
the median with Redis. A likely reason: PHP no longer waits for the query of the home page, so more processes
compete for the CPU. That was not measured.

k6 and the site share one computer, so these numbers compare the two states and are not the capacity of
the site.

## Queries per page

Counted for one request in a process of its own, in the production environment with `SAVEQUERIES` switched
on for that process only. Number of queries and their time in ms, median of 11 requests.

| Page | Without Redis | Cold | Warm |
| --- | ---: | ---: | ---: |
| Home | 34, 135.4 | 33, 125.9 | 0, 0 |
| Catalog | 28, 3.3 | 27, 3.2 | 2, 1.0 |
| Catalog, 2 rooms, a district, to $100,000 | 28, 5.1 | 27, 4.9 | 2, 2.8 |
| Property with similar ones | 32, 2.8 | 33, 2.9 | 2, 0.9 |

The two queries that stay with a warm Redis are those of the search index: search results are not cached on
purpose. Redis removes 26 of the 28 queries of a catalog page, but together they took about 2 ms, and the
same values now have to be read from Redis.

## Two questions about queries

**(a) The districts of the search block on the home page.** They cost one extra query: 0.04-0.06 ms, none
with a warm Redis. All four queries behind the choices of the filters take about 0.2 ms. Nothing to do.

**(b) The grid of new properties on the home page.** `PropertyGridQuery` asks `WP_Query` for the four newest
unsold properties. Without Redis that query runs for every visitor. With Redis it runs again after a save of
any post, which makes the stored result invalid. The table shows the query itself, 21 runs, in ms:

| Way | Median | p95 | Entries read |
| --- | ---: | ---: | --- |
| Now: `WP_Query`, "no `mbre_sold` or not 1" | 124 | 126 | 250,783 |
| `WP_Query`, "`mbre_sold` is not 1" only | 21 | 23 | 26,958 |
| `WP_Query` with `NOT EXISTS ( ... mbre_sold = 1 )` | 11 | 12 | 10,013 |
| `PropertySearch`, the index table | 0.8 | 0.8 | 4 |
| Now, the result is in the cache | 0.05 | 0.05 | - |

All of them return the same four properties. The two `WP_Query` variants in the middle were measured in
another session, where the current query took 133 ms.

The slow part is the `OR` between "has no `mbre_sold`" and "is not 1". For it WordPress joins the meta table
twice, the second time without a condition on the key, so MariaDB reads every meta row of every property,
then groups and sorts them (`Using temporary; Using filesort`).

**Done in #76: this grid is read from the index table.** It is the only way that does not grow with the number
of properties. While the index is missing or incomplete, the `NOT EXISTS` variant answers instead.

## The home page after the change

Measured on 2026-12-17 at commit `c2ea6c6` with the same method and the same 2,700 requests, three runs each,
p50 and p95 in ms:

| State | p50 before | p95 before | p50 | p95 |
| --- | ---: | ---: | ---: | ---: |
| Without Redis | 163 | 217 | **25** (25-25) | **36** (35-38) |
| Warm | 24 | 37 | 24 (24-25) | 38 (34-39) |
| Warm, with saves | 149 | 187 | **25** (25-25) | **36** (36-41) |

The home page is as fast without Redis as with it, and a save no longer slows it down. Its queries take 4.1 ms
instead of 135.4 without Redis (36 queries) and 1.1 ms with a warm one: the two queries of the index, which
are not cached.

All pages in these nine runs. No request and no content check failed:

| Page | State | p50 | p95 |
| --- | --- | ---: | ---: |
| Home | Without Redis | 25 (25-25) | 36 (35-38) |
| Home | Warm | 24 (24-25) | 38 (34-39) |
| Home | Warm, with saves | 25 (25-25) | 36 (36-41) |
| Catalog | Without Redis | 27 (27-27) | 40 (40-40) |
| Catalog | Warm | 26 (26-26) | 40 (39-40) |
| Catalog | Warm, with saves | 27 (26-27) | 40 (40-41) |
| Endpoint | Without Redis | 11 (11-11) | 22 (21-22) |
| Endpoint | Warm | 11 (11-11) | 22 (20-22) |
| Endpoint | Warm, with saves | 11 (11-11) | 21 (21-23) |
| Property | Without Redis | 24 (24-24) | 32 (32-34) |
| Property | Warm | 24 (23-24) | 33 (33-33) |
| Property | Warm, with saves | 24 (24-25) | 34 (33-34) |

## The limits

`tests/load/run.sh` ends with an error when the 95th percentile of a kind of request is over its limit: 150 ms
for the catalog, a property and the home page, 100 ms for the endpoint. That is about four times the p95 in
the production environment above, and two and a half to four times the one of the usual run in the development
environment, so that only a real change trips them. Two usual runs with saves and Redis after #76:

| Run | Catalog | Endpoint | Property | Home | Result |
| --- | ---: | ---: | ---: | ---: | --- |
| First | 49 | 26 | 42 | 48 | pass |
| Second | 46 | 25 | 42 | 61 | pass |

Before #76 the home page had a limit of 500 ms. The same load at that time, also on a slower site:

| Run | Catalog | Endpoint | Property | Home | Result |
| --- | ---: | ---: | ---: | ---: | --- |
| As it is | 52 | 29 | 47 | 204 | pass |
| Every query of the index 60 ms slower | **216** | **183** | **179** | 186 | fail |
| Every query of the index 200 ms slower | **1,650** | **1,630** | **1,620** | **1,350** | fail |
| As it is again | 46 | 24 | 42 | 188 | pass |

With 60 ms only the pages that used the index failed; the home page is one of them now. With 200 ms all PHP
processes were busy, and the home page waited in the queue behind them. The slowdown was a temporary plugin
outside the repository.

## The check in GitHub Actions

The `k6` job runs the same scenario with saves, but two new visitors per second, on the site of
`.github/actions/site`: PHP's built-in server with four processes, no Redis. Measured on 2026-12-17 on
throwaway branches.

**The limits**, which are now multiplied by [the speed of the runner](#the-speed-of-the-runner). 28 runs of the unchanged site with 5,000 and 7,000 properties on 17 runners, p95 in ms. One
factor fits all four kinds. The runners differ almost by two, so a limit closer to the numbers would fail
without a reason. The home page gets only 22 requests in a run, so its p95 is close to the slowest one.

| | Catalog | Endpoint | Property | Home |
| --- | ---: | ---: | ---: | ---: |
| Lowest and highest p95 | 44-85 | 26-48 | 41-77 | 41-86 |
| Limit, `LIMIT_FACTOR=0.8`, before it is multiplied by the speed of the runner | 120 | 80 | 120 | 120 |

In the runs with the old query of the home page, below, the catalog reached 87 ms, the endpoint 53 and a
property 81: a little more than in this table and still under the limits.

**The number of properties.** The old query of the home page shows how many it takes to notice a query that
grows with the data:

| Properties | Building the site, s | p95 of the home page, old query | Over 120 ms |
| ---: | ---: | ---: | --- |
| 200 | 71 | 79-84 | 0 of 2 runs |
| 2,000 | 85 | 111-113 | 0 of 2 |
| 5,000 | 99-174 | 101-210 | 8 of 10 |
| **7,000** | 112-232 | 127-252 | 16 of 16 |
| 10,000 | 285 | 232-238 | 2 of 2 |

With 10,000 the job would take more than six minutes, with 7,000 it takes between three and a half and five
and a half.

**The proof.** The job itself failed on a site with every query of the index 60 ms slower (all four kinds),
with the old query of the home page (237 ms) and with the calculator removed from the property page (the
content check). On the unchanged site it passed.

**What it cannot see:**

- a slowdown that leaves a page under its limit, see the next section for how much that is;
- a slowdown of what the measure of the runner loads too: WordPress itself, PHP, the must-use plugins,
  `config/application.php` and the Composer autoloader of the project. The limits follow it;
- a query that becomes slow only with more than 7,000 properties;
- filters and deep pages that the 600 requests of this seed do not ask for;
- anything about Redis, about many visitors at a time, and about images, scripts and styles.

### The speed of the runner

Measured on 2026-12-23, when the site had Polylang and every property in two languages. By then the pages came
close to the limits on slow runners. Of the last 150 runs of the workflow, from 2026-12-22 20:34 UTC on, 115
finished the test, and two of them failed only because of the time. One of these commits was run again on
another runner and passed. The catalog of two runs on one runner differs by 10% at most, while the slowest
runners need about twice the time of the fastest. So a repeated test on the same runner would not help, and
higher limits would hide more on the fast ones.

Run 51090786172 is not among them, it is more than five hours older. The catalog took 124 ms there, on the unfinished
branch that added Polylang. The home and the property page took 83 and 91 ms and the build of the scripts 3.4
seconds, so the runner was not a slow one and the failure is no example of what this section is about.

`tests/load/run-scaled.sh` therefore measures the runner before the test and multiplies the limits. The measure is
the median time in which WP-CLI starts WordPress without the plugins and the theme and renders 300 paragraphs, with
four processes at once. 460 ms leave the limits as they are.

42 runs of the unchanged site on 21 runners with seven processor models, 292 to 566 ms:

| | Catalog | Endpoint | Property | Home |
| --- | ---: | ---: | ---: | ---: |
| Lowest and highest p95, ms | 56-122 | 32-68 | 58-116 | 49-125 |
| Correlation with the measure | 0.92 | 0.90 | 0.89 | 0.89 |
| Standard deviation of the p95 | 18% | 18% | 18% | 17% |
| The same after dividing by the measure | 7% | 8% | 9% | 8% |

How many of these 42 runs would fail if the pages were slower, in ms on a runner of middle speed, half of it for
the endpoint:

| Limits | +0 | +10 | +20 | +30 | +40 | +60 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 120 and 80 ms on every runner | 2 | 4 | 7 | 15 | 23 | 40 |
| Multiplied by the speed, at least by 0.8 | 0 | 0 | 7 | 38 | 40 | 42 |

This is a calculation with the measured times. Three more runs had every query of the index really 60 ms slower:
all three failed, with 292 to 296 ms for the catalog.

- **Other measures were worse.** A loop of PHP calculations fitted the AMD processors, but called two Intel models
  faster than they are with pages: the limit was 1% above the p95 there. The start of PHP alone, compiling code and
  calculations in the database fitted worse too.
- **The factor stays at 0.8 or more.** On one fast runner the measure changed between 318 and 357 ms, and without
  this floor its catalog page was 2% under the limit. Now the smallest distance is 12%.
- **On slow runners the check finds less than before.** Above 460 ms the limit of a page is higher than 120 ms:
  up to 148 ms in these runs, 156 ms at most. On AMD EPYC 7763, about 535 ms, it is 140 ms. A calculation with
  14 runs on this processor, in ms on a runner of middle speed as in the table: 20 ms more failed all 14 with
  the old limits and one with the new ones, 30 ms more failed all 14 with both. On the processor itself these
  are 27 and 40 ms. The 14 runs had another measure, so the 535 ms are from the one runner of this processor in
  the table.
- **The numbers were chosen with these 42 runs.** 18 of them were made to check the reference of 460 ms, before
  the floor was added.
- **The table depends on the mix of runners,** the column +20 most of all. AMD EPYC 7763, a common slow
  processor, is there with one runner only; with more of them the old limits would fail more often at +20 and
  the new ones hardly.

**Polylang made the pages slower.** On the same runner the p95 of the catalog grew by about 23% when Polylang came:
from 20.6 to 25.3 ms for every second that the build of the scripts takes in the same job. Method: 25 runs before
and 50 after, with the build time from the log as the speed of the runner, because these runs had no other measure.
English versions of all properties added nothing that can be seen (25.6). The cause was not looked for.

**The time of the job.** The generator now takes 230 to 716 seconds, the whole job up to 14 minutes. Its timeout is
25 minutes.

## Limits of these numbers

- A development machine: the client, PHP, MariaDB and Redis share the CPU, and the database hardly needs the disk.
  Other programs were running, among them the file synchronization of DDEV with about 40% of one core.
- The first runs were on battery power, the later ones on mains. The order of the states changed between the
  rounds, and no shift shows in the numbers.
- Only HTML and JSON were requested: no images, scripts or styles, and no logged-in visitors.
- A save once a second is far more than an agency does. It shows what a save costs, not a usual day.
- One volume, 9,698 properties.
- Redis ran next to PHP. Over a network every read costs more.

## Repeating it

The site has to run in the production environment. A temporary file does that without a change of `.env`:

```bash
echo 'WP_ENV=production' > .env.local
ddev mutagen sync
ddev wp plugin deactivate query-monitor
SEED=42 RATE=6 DURATION=90 LIMIT_FACTOR=100 tests/load/run.sh                             # with saves
SEED=42 RATE=6 DURATION=90 LIMIT_FACTOR=100 WRITE_PAUSE=0 tests/load/run.sh               # without
SEED=42 RATE=6 DURATION=90 LIMIT_FACTOR=100 WRITE_PAUSE=0 CONCURRENCY=8 tests/load/run.sh # full speed
rm .env.local
ddev mutagen sync
ddev wp plugin activate query-monitor
```

`ddev wp redis disable` before a series gives the state without Redis, `ddev wp redis enable` brings it back.
For the cold state run with `START_DELAY=15` and call `ddev redis-flush` after k6 has printed its scenario.
