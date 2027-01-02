# Real Estate Platform

A real estate sales catalog for Kyiv built on WordPress as an engineering platform: Bedrock,
a Composer plugin with PSR-4 autoloading, a block theme, Gutenberg blocks and a REST search
endpoint backed by an index table.

A visitor filters the catalog by district, price, rooms, floor and text without a page load, opens a property with a
gallery and a mortgage calculator, and reads all of it in Ukrainian or English. They can also describe a home in their
own words and get the catalog filtered for them, or draw an area on a map and see the properties inside it. An editor
changes prices and photos in the block editor, and an administrator rebuilds the search index with a button.

With 100,000 generated properties "two-room apartments, cheapest first" takes 2.7 ms from the index table and 2.0 s
with the usual `WP_Query`. This was measured on a laptop, not on a server: [how, and what it does not
show](#measurement-methodology).

- **Why it is built this way:** [Decisions](#decisions). **What comes next:** [Roadmap](#roadmap).
- **To run it:** [Getting started](#getting-started), [Demo data](#demo-data),
  [Pages of the theme](#pages-of-the-theme), [Deployment](#deployment).
- **How it works:** [Search index](#search-index), [AI search mode](#ai-search-mode), [Map search](#map-search),
  [Object cache](#object-cache), [Blocks](#blocks),
  [Languages](#languages), [Search engines](#search-engines), [Security](#security).
- **How it is checked:** [Code quality](#code-quality), [Tests](#tests), [Load test](#load-test).

The first of three stages, the catalog, is almost complete: a benchmark on a server is still to come. The second, the
map and the AI search, is done. The plan is in
[docs/project-plan.md](docs/project-plan.md) (in Russian), the design prototype in [docs/prototype/](docs/prototype/).
The agencies, properties and prices are fictional.

## Getting started

Requirements: [DDEV](https://ddev.com) with a Docker provider.

The plugin and the theme need WordPress 7.0 or later, the first version with the core breadcrumbs block, and
PHP 8.3. The project pins WordPress 7.2.

```bash
git clone https://github.com/MaksymBerezhnoy/real-estate-platform.git
cd real-estate-platform
cp .env.example .env
ddev start
ddev composer install
ddev wp core install --url="$(ddev exec printenv DDEV_PRIMARY_URL)" --title="Real Estate Platform" \
  --admin_user=admin --admin_email=admin@example.com --prompt=admin_password
```

Replace the `generateme` salts in `.env` with values from https://roots.io/salts.html: with any `WP_ENV`
except `development` the site refuses to start while one of them is left. The site opens at the URL
printed by `ddev start`; the admin is at `/wp/wp-admin/`.

WordPress core, third-party plugins and themes are Composer dependencies: they are installed
into `web/wp/` and `web/app/` and are not stored in Git. To add a plugin, run
`ddev composer require wp-plugin/<slug>`.

## Demo data

The catalog is filled by a WP-CLI generator. It needs the photo set, which is not stored in Git:

```bash
bin/download-photos.sh
ddev wp mbre generate --count=10000 --seed=42
```

The newest properties are from yesterday, so the catalog looks alive. The same `--seed`, `--count` and `--today` always
produce the same properties: for a comparison give the date too, such as `--today=2026-12-01`. In the list of the newest
properties of a type every photo of the set is a cover once before the first one repeats. Useful flags:

- `--reset` deletes every existing property with its gallery first (asks for confirmation;
  `--yes` skips the question). With `--count=0` the command only deletes. A photo that another post
  uses as its featured image is kept, as with any deletion of a property (see Blocks).
- `--skip-photos` creates properties without galleries and does not need the photo set.

When the site has both languages (see [Languages](#languages)), every property also gets an English version with the
same numbers, so `--count=10000` creates 20,000 posts. English versions need Ukrainian as the default language, as
`wp mbre languages setup` sets it. The types, districts and features get English versions too, once. Each
version has attachments of its own, with the alternative texts in its language, and both point to the same files.
Properties that exist already are not translated. The two versions are linked last: a run that stops in the middle
leaves complete properties, the last one perhaps without a part of its photos, its other language or the link.
The benchmark on 10, 50 and 100 thousand properties runs without Polylang, so it has no English versions.

Every generated photo gets an alternative text that says what it shows, such as "Kitchen", from
`data/photos.json`. Photos that exist already keep what they have: they get a text only when the properties are
generated again, or from an editor in the media library.

The smaller sizes of the photos are WebP, see [Blocks](#blocks). Properties generated before that keep their JPEG sizes, and
no command converts them. The next run makes new sizes once, so it needs the photo set again, and only new properties use
them. The old files stay in `uploads/mbre-photos/` for the properties that show them.

After a run that writes or deletes properties, failed runs included, the command runs
`ANALYZE TABLE` on the posts, post meta, term relationship and term taxonomy tables, so queries
that join them are fast right away. A failure there is only a warning.

The properties, agencies and descriptions are fictional. The sources and licenses of the
reference data are listed in [data/README.md](data/README.md).

## Pages of the theme

Four pages have an address of their own and a text from the theme. `/about/` says what the project is, how fast it
searches and what it does not have, `/agencies/` shows every agency that has properties, `/map/` is the map search
with the map block `mbre/property-map`, and `/mortgage/` has the calculator. One command creates them:

```bash
ddev wp mbre pages setup
```

On a site with both languages (see [Languages](#languages)) it creates an English page for each and links the two.
The command can be repeated: it creates only what is missing. It checks every page first and stops with an error,
before any change, when one of two linked pages is in the trash, a page is in another language, a file has taken the
address, or a translation would have to be added to a page with a text of its own. It only warns about a page that
is not published. When a pattern is not in the list of patterns that WordPress has kept for the theme, the
command reads the folder of the patterns again before it says that the theme has no such text.

The header and the footer link to the pages in the language of the visitor, and the header marks the open one. While a
page does not exist, is not published or has a password, "Agencies" and "Mortgage" lead to the sections of the home
page, and there is no link to the page about the project. The map search has a link in the header, "Map" right after
"Buy", and in the footer, "Map search" under "Buy"; without its page it has neither.

The header is one row at every width. Below 600 px the links are in the overlay of the core navigation block, opened
with a button: no script of our own, and `assets/css/menu.css` keeps the links on the page when scripts are off. From
600 to 767 px the site name gives its place to the links: only the sign is shown, and screen readers read the name.
From 600 to 959 px the five links stand 12 px apart instead of 16. From 768 px, where the whole name is back, the name
gives way to the links first and may take two lines; below 960 px that does not make the row higher, from 960 px it
adds a few pixels. One row is guaranteed only for text of the usual size. There is room for text about 3% wider at 600 px and 10%
wider at 768 px; past that, as with enlarged text at any width, the links that do not fit go to a second row whole. The page
does not scroll sideways for that, up to text twice as large.

- The text is a pattern of the theme, such as `patterns/about.php`, translated like its other texts. The page itself
  only names the pattern. The editor replaces it with its content when the page is saved there, and from then on the
  text lives in the database. When nothing is missing, the command only warns about such a page and leaves it as it
  is, so a step of a deployment can repeat it.
- The command looks for the pages by their addresses. The English one may be changed: the link between the languages
  leads to that page. The Ukrainian `about`, `agencies`, `map` and `mortgage` have to stay: the menus look for them, and
  without one its link is as if there were no page in either language. When both are changed or both pages are in the
  trash, or the only one of a site with one language, the command creates the pages again.
- The patterns, addresses, titles and descriptions for search engines are in `data/pages.json`. The English
  addresses are `/en/about-the-project/`, `/en/real-estate-agencies/`, `/en/map-search/` and
  `/en/mortgage-calculator/`: only the paid version of Polylang allows the same one in two languages.
- The page of agencies has no pagination: the block shows 24 agencies at most, and the demo catalog has 20. A
  catalog with more agencies needs it.
- The times on the page about the project are from [the report](docs/benchmarks/scaling.md): change them together.

## Decisions

| Decision | Why | What it costs |
| --- | --- | --- |
| Properties stay a post type with post meta; the search reads a derived table | The editor, revisions, REST and Polylang work as usual, and one row per property replaces a join per filter. Custom tables alone would lose the editor and the admin list | Two copies of the data: hooks keep the table current, and a rebuild repairs it |
| No answer is better than a wrong one: while the table is being filled, the search returns 503 | An empty catalog would look like "nothing for sale", also to search engines | An error page for as long as the filling takes |
| Meta fields are registered in code, without ACF | The schema is in Git, typed and checked by REST; one plugin less to depend on | The editor panels are our own React code |
| A block theme with the design in `theme.json` | Page content and layout can be changed without a developer, and blocks take colors and spacing from one place | Template changes saved in the editor live in the database, not in Git |
| Blocks are rendered in PHP; the Interactivity API updates the page | The catalog and its filters work without JavaScript, and a search is a link | Two rules, the mortgage formula and the check of a floor, exist in PHP and JavaScript; shared fixtures keep them equal |
| Bedrock and Composer | WordPress and plugins are pinned in the lock file and stay out of Git | Updates go through a pull request, not through the admin |
| Search results are not cached on the server | The index answers most searches in milliseconds, and any saved property would make a cache stale | A page still counts its matches on every view |
| Demo data comes from a generator with a seed | Anyone can repeat a measurement with the same data, and nothing is copied from real listings | The distributions are plausible, not real |

## Search index

Post meta and taxonomies are the source of truth. The catalog search reads a derived copy of
them: the table `{prefix}mbre_property_index` with one row per published property without a
password. One indexed table replaces the join per filter that `meta_query` and `tax_query` need.

- **Sold properties** stay published and keep their rows with a flag, so that the catalog and the
  map can hide them by default.
- **Text search** covers the title, the address and the names of the district with a `FULLTEXT` index. A
  district is found by its name and by its other names, the term meta `mbre_other_names`: people look for
  "Оболонь", not for "Оболонський район". The text is stored in lower case with every apostrophe as U+02BC,
  which MariaDB treats as a letter; the other apostrophes would split a Ukrainian word in two. The column
  holds 255 characters, so a very long title can cut the address off, but not the district. Words under three
  characters are not in a `FULLTEXT` index: the search query has to check house numbers with a separate
  condition.
- **Keys.** Every key starts with `lang, is_sold`, the columns of every search. A count whose filter
  columns are all in one key reads that key alone. There is one key per sort order, one each for the district, the type with rooms and the
  agency, and `map (lang, is_sold, lat, lng, price)` for map markers.
- **Point.** Since schema version 5 the column `location POINT NOT NULL` holds the place of a property for the
  search inside a drawn area, with `SPATIAL KEY location (location)`. X is the longitude and y the latitude,
  as planar coordinates (SRID 0): at the size of a city a polygon on a plane selects the same properties as
  one on the globe. `IndexTable::write()` builds the point from the same values that go to `lat` and `lng`,
  so the rebuild and the synchronization cannot store different ones. A property without coordinates gets
  the point (0, 0), far from any area drawn over Kyiv: a spatial index does not accept `NULL`. On MySQL 8 the
  column is declared as `POINT NOT NULL SRID 0`, because its optimizer ignores a spatial index on a column
  without an SRID attribute; MariaDB and MySQL 5.7 do not know the attribute and get the plain declaration.
  `IndexTable::point_type()` chooses between the two by the server.
- **Charset.** The table gets the charset and collation of the site from
  `$wpdb->get_charset_collate()`; only the `lang` column is ASCII.
- **Synchronization.** Hooks on saving, meta, terms, status and deletion only mark a property as
  changed; its row is written once, at the end of the request. The block editor saves meta and
  terms after `save_post`, so a row built in that hook would be stale. A bulk operation writes
  every 300 properties. After `switch_to_blog()` a changed property belongs to that site, and its row goes to
  the table of that site. A failed read is repeated once; if it fails again, the properties are read one
  by one, so that a broken one does not keep back the others. Its old row stays, unless the property is
  not public any more. Properties whose rows could not be updated are logged, and the
  index is marked as not complete.
- **Moved locations.** The district of a property depends on the tree of the locations. When a location gets
  another parent or is deleted, also as a translation that Polylang changes, `LocationSync` looks at the end
  of the request for the properties of this location and of those below it whose rows have another district,
  and passes them to the synchronization. A new name of a district, or new other names, finds all its
  properties, because their rows hold the names. A property with a city and a district, or with two districts,
  has the district of only one of them in its row, so a change of the other one, also of its name, finds it
  and writes the same row again. If more than 5000 properties are found, or they cannot be read, the index is
  marked as not complete, and the repair writes the rows within about an hour. The same mark follows every
  change of the locations during a rebuild, because the new table may get rows with the old districts: another
  repair comes about an hour later.
- **Known stale rows.** The hooks do not see these changes; repair the index with
  `wp mbre index rebuild` (after direct SQL run `wp cache flush` first, see "Object cache"):
  - `set_post_type()` and `delete_post_meta_by_key()`;
  - two concurrent saves of one property: the request that read it first may write last. The same goes for a save of a
    property while its location is moved, and for two moves of one location that overlap;
  - direct SQL and imports that skip the WordPress API, or change the locations under `wp_suspend_cache_invalidation()`;
  - the last batch of a killed process (Ctrl+C during the generator).
- **Migrations.** The option `mbre_index_schema_version` holds the schema version. When the code
  expects another one, the table is dropped and created again: the data is derived, so there is
  nothing to migrate. The same happens when the table is missing, for example after a database
  restore; that is checked every five minutes. After a failed `CREATE TABLE` requests wait five
  minutes before the next attempt.
- **Filling a new table.** A WP-CLI process that has created the table fills it before it ends.
  After a web request WP-Cron does it, 20 seconds per run; after five failed runs it gives up and
  starts again an hour later, with five new attempts. A lost cron event is planned again by the
  check that runs every five minutes. Until a rebuild has filled the table, the option
  `mbre_index_filled` is 0 and the search answers 503, also after the filling gave up or a save
  could not write its row. The reason for the status command is in another option,
  `mbre_index_incomplete`; on a filled index the same reason means that some rows are outdated, and
  the search keeps answering. Run `wp mbre index rebuild` after a deployment to avoid the wait; it
  also cancels the background work. With `DISABLE_WP_CRON` nothing changes as long as a system cron
  requests `wp-cron.php` or runs `wp cron event run --due-now`. Only a site where nothing triggers
  cron needs the manual rebuild. After an update from a version without `mbre_index_filled`, run it
  too if `wp mbre index status` shows a problem: the old options do not always tell a partly filled
  table from one with outdated rows. With Redis or Memcached, two requests that change options at
  the same time may bring an old flag back for a while, a known race of WordPress: if the status and
  the site disagree, run `wp cache flush`.
- **Repair.** When a row could not be written, the check that runs every five minutes plans a
  rebuild in WP-Cron, and the search answers from the old table meanwhile. Such a rebuild starts not
  earlier than an hour after the last one, however many saves fail. So a row may stay outdated for an
  hour, plus up to five minutes until the check and the wait for cron, and longer while the repairs
  fail. To repair it at once, run `wp mbre index rebuild`. A property that is not public any more
  does not wait for the repair: if its row could not be deleted, the next check deletes it, so it may
  stay in the search for up to five minutes. All this needs visits to the site or a system cron.
- **Properties that cannot be indexed.** When a batch of a rebuild fails, its properties are built and written one by one.
  One that causes an error in code, or whose row the database rejects while it takes another new row of the batch, is left
  out, up to ten in a rebuild. The index then counts as complete, and no repair is planned: it would fail with them again.
  Site Health and `wp mbre index status` name the IDs until the properties have rows, the PHP error log has the reasons,
  and saving a corrected property adds its row. The rebuild still fails, and the old index stays, when data cannot be
  read, when no new row of a batch can be written, when more than ten properties fail or when none could be indexed. So a
  rejected row that is alone in its batch, such as the last one, still stops the rebuild. If the database stops taking
  rows in the middle of a batch, after a new one, up to ten correct properties may be left out: they are named in the
  same places, and the next rebuild or a save adds them. If a batch with a rejected row is written, but the same step then
  fails for another reason, its next attempts fail too: the good rows are already there, so none of them is new. The
  old index stays, and the rebuild that starts from the beginning about an hour later succeeds.
- **Activation.** Nobody watches the properties while the plugin is not active, so every activation after
  the first one plans a rebuild from the beginning, also when another one was interrupted. Until it ends, the
  REST search answers from the old rows, without the properties that are not public any more, and the property
  grids do not use the index: they read the posts with `WP_Query`. On a site without cron this lasts until
  `wp mbre index rebuild`. A search at the very moment of the check that deletes the rows of hidden properties may
  still count one of them in `X-WP-Total`. If a step of an older rebuild runs at the moment of the
  activation, that rebuild goes on to its end, and the correct rows come with the repair about an hour later. When a
  background run that has outlived the activation cancels the planned rebuild, the wait is up to an hour after the last
  finished rebuild.
- **Site Health.** The test "Property search index" (Tools → Site Health) is critical when the search
  does not answer, a recommendation when some rows may be outdated, and names a repair that keeps
  failing, until a rebuild succeeds, also when a save fails after it gave up. While the table cannot
  be created, it says so and shows the error of the database. It shows the last problem and its age,
  like `wp mbre index status`; its JSON has the
  time as `last_problem` (`Y-m-d H:i:s` UTC, or null). The test does not count rows: that reads every
  property. When the database does not answer, neither of them advises a rebuild.
- **Language.** A row has the language of the property in Polylang. While Polylang is not active, it is the
  site language from the settings, not the one of `switch_to_locale()`: rebuild the index after
  changing it. A `WPLANG` constant without the option is ignored: the language is then `en`. Polylang
  language codes must have two letters: the column holds no more. When Polylang cannot read its languages, no
  row is written: every property would otherwise get the default one.

```bash
ddev wp mbre index rebuild   # rebuild the index; the search keeps the old one until the end
ddev wp mbre index status    # versions, rows, problems, running and last rebuild; --format=json
```

A rebuild goes in batches into a second table, which then replaces the live one with a single
`RENAME TABLE`. Properties saved meanwhile are written to both tables. A table that was just
created and is still empty is filled directly. Only one rebuild runs at a time; one that has made
no step for five minutes counts as abandoned and is replaced by the next; `--force` takes over earlier. Beside a
complete index the check that runs every five minutes removes an abandoned rebuild with its table: every save would
be written to that table too. The action `mbre_index_rebuilt` fires at the end with the number of rows and the
duration.

**Admin page.** "Tools → Property index" shows an administrator the text of Site Health, both numbers, the time
of the last rebuild and, folded, the technical messages. "Rebuild" does the same as `wp mbre index rebuild`, in
short requests from the browser, so it needs neither WP-CLI nor WP-Cron:

- the search works with the old index, if there is one, until the last request;
- a repair in the background gives way. While a rebuild from WP-CLI or another window is running, the button is
  "Start over": it stops that one, and the command ends with an error;
- closing the page does no harm: the rebuild stops, the live index stays. For five minutes the page shows it as
  unfinished and offers "Start over", then the button is "Rebuild" again;
- the page asks for the numbers when it opens and after a rebuild, not in between: counting reads every property;
- a rebuild whose progress stays the same for three requests ends with an error.

The page is a React component in `web/app/plugins/mb-real-estate/admin/index-page/`: `rebuild.js` sends the
requests, `index-page.js` shows the state.

**REST.** A user with `manage_options` can see the index and rebuild it over REST too. A visitor gets 401, any other
user 403, and a login cookie counts only with the REST nonce of WordPress (action `wp_rest`) in `X-WP-Nonce`.
WordPress checks it for every REST request with a cookie, so the plugin has no `wp_verify_nonce()` of its own.

- `GET /wp-json/mbre/v1/index` returns the state. It counts all properties: do not call it after every step.
  - `summary`: the text of Site Health, plain and translated: `status`, `label`, `paragraphs`;
  - `published`, `rows`: the numbers of properties and rows, null when they cannot be counted. `rows` is also
    null when there is no table;
  - `is_matching`: whether they are the same; false when there is no table, null when a number is unknown;
  - `last_rebuild`: an RFC 3339 date in UTC such as `2026-12-22T21:05:00+00:00`, unlike the `Y-m-d H:i:s UTC`
    of the command; null when there was none or it cannot be read;
  - `running`: null or `processed`, `total`, `is_background`, `is_abandoned`;
  - `problems`: technical messages in English, an empty list when there are none.
- `POST /wp-json/mbre/v1/index/rebuild` starts a rebuild and returns a `token`. `force` works like `--force`.
- `POST /wp-json/mbre/v1/index/rebuild/step` with the `token` does about two seconds of batches. The client
  repeats it until `is_done`. Between the requests nothing runs, so it does not need WP-Cron.
- A repair in the background gives way to a rebuild started here. One from WP-CLI does not: the answer is
  409, and with `force` the command ends with an error.
- A client that stops in the middle leaves the live index as it was. Five minutes later the rebuild counts as
  abandoned.
- After a failure (500) the next rebuild can start at once, unless the failed one could not be removed because
  another process was changing the tables or the database did not answer: then it counts as running for up to
  five minutes, and only `force` starts sooner. `data.details` holds the technical message, and the PHP error log
  gets it too. The last step can fail with the new index already in place, for example when its state could not
  be saved: read the state again after an error.
- 409 for a step means that this rebuild is not running any more: finished, replaced, or removed after a failure.

With a persistent object cache (Redis, Memcached) a rebuild loads every published property into
it, so the cache needs an eviction policy such as `allkeys-lru`. The plugin does not make these
cache groups non-persistent during a rebuild: WordPress cannot switch them back, and a post saved
later in the same process would keep its old copy in the shared cache.

[Benchmark on 97 thousand published properties](docs/benchmarks/property-index.md).
[10, 50 and 100 thousand properties](docs/benchmarks/scaling.md), the search and whole pages: measured in a container on
a laptop, not on a server. The run on a server is not done yet.

Deleting the plugin removes this derived data: the index tables, the plugin's options and its cron
event ([`uninstall.php`](web/app/plugins/mb-real-estate/uninstall.php)). Properties, terms, meta and
media stay. Bedrock forbids file changes from the admin (`DISALLOW_FILE_MODS`) everywhere except in the
`development` environment, so on a server only `wp plugin uninstall mb-real-estate --deactivate`
runs it; `--skip-delete` keeps the plugin files. It works without the plugin's `vendor/` directory
too. On Multisite only the current site is cleaned.

### Searching from PHP

```php
$result = $search->search( SearchCriteria::from_input( wp_unslash( $_GET ) ) );

// Only the properties inside an area of the map, with the same filters, sort orders and pages.
$polygon = SearchPolygon::from_vertices( array( array( 30.50, 50.40 ), array( 30.60, 50.40 ), array( 30.55, 50.50 ) ) );
$result  = $search->search( SearchCriteria::from_input( $input, $polygon ) );
```

- `SearchCriteria` is always valid: nonsense in the input is ignored and numbers are limited, so an
  old link still opens the catalog. `rooms` of 1-3 is exact, 4 means four or more.
- Only unsold properties of the current language are found. A price or area of 0 is unknown and a
  floor of 0 is a house: such a property is left out when that value has a limit. A sort order alone
  keeps it, so the total does not change: it comes last in every order by that value. A grid without the
  filter panel leaves it out when it is sorted by that value. For
  "cheapest" with a district, an agency, an area of the map or a text one query sorts the matches; otherwise they are
  read in the order of the price key, the known prices from the nearer end, then the unknown ones.
  The rule is a heuristic tuned on one data volume (`docs/benchmarks/property-index.md`). Deep
  pages of "most expensive" and "largest" inside a district still miss 20 ms: a page read in the
  order of a key pays for the rows it skips.
- **Text.** Every word must start a word of the title or the address; a number must
  match as a whole, so 12 finds houses 12, 12а and 12-а, but not 120. The title and the address share
  one column: "садова 2" also finds a "2-кімнатна" flat on that street. Words after the tenth are
  dropped. Short words and stopwords are not in the `FULLTEXT` index; they and numbers are checked by
  a regular expression in the rows found. A text of only such words checks every row of the
  language. Also checked this way are common words ("вулиця") next to a rarer
  one, because the index would return most of the table for them. A common word alone stays slow.
- **Area.** `SearchPolygon::from_vertices()` takes a ring of `[ longitude, latitude ]` pairs and closes it
  when the caller did not. It returns null, and the caller must not search then, unless the ring has at
  least 3 different vertices, every coordinate is a finite number in range (180 and 90 degrees), and no
  two edges touch, cross or overlap: MySQL and MariaDB give no defined answer for such a ring (MariaDB
  found the points of both halves of a "bow tie"), so it never reaches the database. Coordinates are
  rounded to 6 decimal places, as in the index; a vertex repeated in a row is one vertex; the direction of
  the ring does not matter. The check compares every pair of edges, so the caller limits the number of
  vertices (1,000 take about 0.1 s) before the call. The search adds one condition,
  `ST_Intersects( polygon, location )`, in planar coordinates
  (SRID 0): an edge is a straight line in degrees, which is what a map in the Mercator projection draws
  between two vertices. A property exactly on the border is found, on both servers: `ST_Contains` finds it
  on MariaDB and leaves it out on MySQL 8. One without coordinates has the
  point (0, 0) and is never in an area over Kyiv. There is no separate bounding box condition: with it
  MariaDB read the whole table. A small area is answered from the spatial key, a large one from the
  key of the other filters or of the sort order
  ([measured on 19 thousand rows](docs/benchmarks/polygon-search.md)). On MariaDB the query runs with the
  rowid filter of the optimizer switched off for that statement: with it the server refuses some areas
  with the error 1207 ([MDEV-26123](https://jira.mariadb.org/browse/MDEV-26123)).
- `search()` returns null when the index cannot answer: the table is missing or is being filled. Show
  an error then, not an empty catalog. After a failed write it still answers, with
  `is_complete = false`.
- **Check the posts.** After a change that the hooks do not see (see "Known stale rows") the IDs can
  include a property that is not published any more or has a password. The caller must skip it; the
  total still counts it.

### Search endpoint

```bash
curl -i 'https://real-estate-platform.ddev.site/wp-json/mbre/v1/properties?rooms=2&price_max=100000&sort=price-asc&_fields=id,title,price'
```

- The arguments are the fields of `SearchCriteria`: `type`, `district`, `agency` (term IDs), `rooms`,
  `price_min`, `price_max`, `area_min`, `area_max`, `floor_min`, `floor_max` (0-200), `text`, `sort`
  (`newest`, `price-asc`, `price-desc`, `area-desc`), `page`, `per_page` (up to 100). Unlike the
  PHP call, the endpoint answers a wrong value with 400. An `OPTIONS` request returns both schemas.
- **Map area.** `polygon` limits the search to an area drawn on the map and works with every other
  argument; the headers count only the properties inside it or on its border:

  ```bash
  curl -i 'https://real-estate-platform.ddev.site/wp-json/mbre/v1/properties?polygon=50.44,30.50,50.44,30.56,50.47,30.56,50.47,30.50&rooms=2&_fields=id,title,latitude,longitude'
  ```

  The value is the latitude and the longitude of each vertex in turn, in degrees, separated by
  commas: the order of Leaflet, not of GeoJSON. A space may follow a comma; an empty item
  (`50.44,,30.50`, a comma at either end) is refused. The ring may be closed or not. Limits: 3 to
  100 vertices, counting the repeated last vertex of a closed ring (the edges are compared pair by
  pair, 100 vertices take about 2 ms), 4,000 bytes,
  every vertex between 49.9 and 50.9 degrees of latitude and 29.8 and 31.3 of longitude (Kyiv with
  a margin of about 30 km), and edges that neither touch nor cross. Anything else is answered with
  400 `rest_invalid_param`; an empty value means no area. There is no limit on the size of the
  area besides the box: on 19 thousand rows a rectangle around the whole city is answered in 5 to 8
  milliseconds, and the slowest search of a sweep over 200 areas of every size and shape in 54
  ([measurement](docs/benchmarks/polygon-search.md)).
- `X-WP-Total`, `X-WP-TotalPages` and `Link` work as in the core endpoints; so does a page after the
  last one (400).
- **Cards.** `card_html` is the block `mbre/property-card` of the property as HTML, in its compact
  form (the photo beside the text, the title as a second-level heading) and in the language of
  `lang`: a request to the REST API runs in the locale of the site, so the endpoint switches to the
  locale of that language while it renders the cards. The field is in the schema but is returned
  only when `_fields` names it (`_fields=id,card_html`); an answer without `_fields`, or with other
  fields, renders no card and is as it was. The block escapes everything it prints. Inside PHP,
  on the test database, 50 cards with photos, a district and an agency add about 11 ms and 4
  queries to an answer (3 ms and 7 queries with the fields of a marker, 15 ms and 11 queries with
  the cards; the number of queries does not grow with the number of cards). On the development
  site with 19 thousand properties an answer with 50 real cards is 227 KB, 10 to 11 KB after gzip,
  and the whole request takes about 135 ms.
- **Access.** Anyone may read: the response has only what the catalog shows to a visitor. It changes
  nothing, so it needs no nonce; for requests with a login cookie WordPress checks its own.
- **Password-protected properties** are not in the index, so the endpoint neither returns nor counts
  them. The core routes follow, although WordPress itself hides only the content and the excerpt:
  - `/wp/v2/properties` returns such a property without its meta, terms, term classes and featured photo,
    and a filter by a term does not find it;
  - `/wp/v2/locations?post=<id>` and the other term routes find nothing for it;
  - `/wp/v2/media` neither returns nor counts its photos, and one photo by ID gives 401 or 403 with the same
    body as a photo of a draft. The response headers still tell the two apart;
  - oEmbed gives no featured photo for the property, and 404 for its photo; only the cookie opens it.

  The password (`?password=`, or the cookie after the form on the site) or the right to edit the property
  opens the rest; on `/wp/v2/properties` an editor has to ask for `context=edit`, as for the content.

  A password hides a property from casual visitors, nothing more. What stays public:
  - the title and the URL of the page. WordPress completes the beginning of an address (`/property/<first letters>`
    redirects to the whole one). `/property/<slug>/embed/` and the oEmbed data both give the title, oEmbed also
    the author. Properties take no comments, so the comment feeds do not name them;
  - every file under `uploads/`, for whoever knows or guesses its URL (`/?attachment_id=<id>` redirects to it);
  - the attachment page of a photo, its embed version (`&embed=1`) and its feed (`&feed=rss2&withoutcomments=1`),
    with the title and the picture, the feed also with the author, the date and the slug of the property: WordPress
    redirects only GET and HEAD requests to the file, so a POST request opens them;
  - the `count` of a term, which in WordPress includes protected properties. Compared with the number of
    properties that the filter by the term finds, it gives the number of protected ones; with a single
    protected property on the site, that names its terms. A feature that only protected properties have is
    in the sitemap of features;
  - for a logged-in user, a subscriber too, whether the text has a word: `/property/<slug>/?s=<word>` opens
    the page or answers 404. For a visitor too, when the password is only spaces: WordPress looks for an empty
    password then, and for most collations of MySQL the two are equal.

  A password covers every language of the property, see [Languages](#languages).

  Make a property that must really be closed `private`, each language on its own: that hides the page, the fields and the photos in the
  REST API. The number of its photos can still be found: `/wp/v2/media?parent=<id>` counts them in `X-WP-Total`,
  and with `search` that helps to guess their titles. The web server still serves the files.
- **Language.** With Polylang the argument `lang` (`uk` or `en`) chooses the language of the properties, and an
  unknown one gets 400. Without it the answer is in the default language. The IDs of a type and a district may come
  from either language: they are replaced with their translations, as in the catalog. Only the argument counts, not
  a cookie or the language that Polylang has chosen for the request, because a cache keeps the answer by its
  address. When Polylang cannot read its languages, or the translation of the type or the district, the answer is 503.
  Without Polylang there is no such argument: it is ignored, like any unknown one, and the answer is in
  the site language.
- **Caching.** A found page for a visitor has `Cache-Control: public, max-age=60`, so a browser or
  a CDN may reuse it: the index follows a save at once, and the price is that a change shows up to
  60 seconds later. The filter `mbre_search_cache_max_age` changes the seconds; 0 turns the header
  off. A `HEAD` request gets the same header. A 503 gets `no-store`, another error none, and a logged-in user
  gets the no-cache headers of WordPress instead (WordPress sends them after ours, so they would win
  anyway). A request with `X-HTTP-Method-Override` or `?_method=` gets `Cache-Control: no-store`:
  sent as `HEAD`, it has no body, and a cache must not keep that for the URL. An `_envelope` response carries no HTTP `Cache-Control`: WordPress
  moves the headers into the body.
- **The URL is the cache key.** The endpoint reads its arguments, `_fields` included, only from the
  URL: a GET with a JSON body, which WordPress would read first, gets 400. The body does not depend
  on the user, the cookies or `Accept-Language`. WordPress adds `Vary: Origin`, and nothing else is
  needed.
- 503 with `Retry-After` means that the index cannot answer. `X-MBRE-Index-Incomplete: 1` means that an index write has
  failed and some properties may be missing.

### Map cells endpoint

```bash
curl -i 'https://real-estate-platform.ddev.site/wp-json/mbre/v1/map/cells?z=11&x=1198&y=690&rooms=2'
```

The dots of one map tile: the properties of the tile, merged where their dots would lie on each
other. The map block does not use it yet: it still asks the [search endpoint](#search-endpoint)
for the 50 newest properties of the visible part, and moves to this route in the next pull request.

- **Arguments.** `z`, `x` and `y` are a tile of the standard Web Mercator map, numbered as in the
  address of an OpenStreetMap tile: the zoom, the column from the west and the row from the north.
  All three are required. **A map asks for the tiles two zoom levels below its own**: at the map
  zoom Z it asks for tiles of the zoom Z - 2, each 1,024 pixels wide on its screen. The map block
  shows the zooms 8 to 19 (at 8 the whole search box is about 270 pixels wide, less than any map
  element), so `z` is from 6 to 17. The rest are the filters of the search endpoint with the same
  rules: `type`, `district`, `agency`, `rooms`, `price_min`, `price_max`, `area_min`, `area_max`,
  `floor_min`, `floor_max`, `text`, `polygon` and `lang`. `sort`, `page` and `per_page` are not
  arguments of this route.
- **Grid.** A tile is divided into 32 x 32 cells, `MapTile::GRID`, so on the screen of a map two
  zooms above the tile a cell is 32 pixels. The published, unsold properties of the language that
  match the filters and lie in one cell are one item. The cell of a property is computed from its
  coordinates and the zoom alone, never from what the visitor sees, so a property is always in the
  same cell and in exactly one tile: neighbouring tiles never repeat it, and a pan of the map never
  regroups the dots. A cell of one zoom is four cells of the next, which is how a dot splits when
  the visitor zooms in. A property on the west or the north edge of a tile belongs to that tile,
  one on the east or the south edge to the next.
- **Why 32 pixels and large tiles.** With 16-pixel cells 48% of the dots of the densest view had a
  neighbour closer than 12 pixels and a 1440 x 900 view held up to 2,120 dots; with 32-pixel cells
  it is 5% and 1,026. And a view of that size touches up to 35 tiles of 256 pixels, each a request
  to WordPress, but at most 6 tiles of 1,024 pixels (3 x 2; 2 when the view is aligned with them).
- **Answer.** A JSON list with one item per cell that is not empty, at most 1,024, from the
  north-west: `lat` and `lng` of the dot, `count`, `price` (the lowest known price in the cell in
  US dollars, 0 when none is known) and `id`, only when `count` is 1:

  ```json
  [
    { "lat": 50.4571, "lng": 30.588333, "count": 3, "price": 100000 },
    { "lat": 50.43, "lng": 30.62, "count": 1, "price": 200000, "id": 1234 }
  ]
  ```

- **Where the dot stands.** At the mean latitude and longitude of the properties in the cell,
  rounded to 6 decimal places, not at the centre of the cell. A single property stands at its real
  place; a merged dot stays inside its cell, so inside its tile; and a map full of dots does not
  look like ruled paper. The position depends on the properties of the cell only, so a pan never
  moves it. A filter that removes some properties of a merged cell moves its dot, by less than the
  45 pixels of the diagonal of a cell; the dot of a single property never moves. Two dots of
  neighbouring cells may stand closer than 32 pixels, or on each other when two properties lie
  across a border of the grid: the price of a grid that does not depend on the view.
- **One query.** `PropertySearch::cells()` runs one grouped query with the conditions of the search
  and the box of the tile, widened by one unit of the stored coordinates (0.000001 degrees); the
  cell numbers, computed in SQL, decide what belongs to the tile. The plans, read with `EXPLAIN`
  on MariaDB 10.11: without other filters a `range` of the key
  `map (lang, is_sold, lat, lng, price)` with `Using index`, since the key holds every column the
  query needs (a test checks this plan on MariaDB and on MySQL 8.4). With a small `polygon` a
  `range` of the spatial key `location` (about 832 rows in the measured case), or a `range` of
  `map` for a tile of the zoom 14. With a polygon of 100 vertices around the city a `ref` of `map`
  at the tile zooms 6 and 11, or of `by_price` with `rooms` and `price_max`: every unsold row of
  the language is examined and tested against the polygon. Every variant groups through a
  temporary table and a filesort, over the cells of the answer only. On MariaDB a query with a
  polygon runs without the rowid filter, as in the search.
- **What is not on the map.** A property without coordinates, and one outside the box of the map
  (latitude 49.9 to 50.9, longitude 29.8 to 31.3): the meta accepts any coordinates, so such a
  property is in the catalog but not in a cell, as an area of the search cannot reach it either. A
  tile that has no common point with the box is answered with an empty list and no query to the
  index.
- **A row that outlived its property.** The answer comes from the index alone. The search endpoint
  loads every found post and drops one that is not public any more; an aggregate cannot. So if the
  index row of a property that was unpublished or got a password outlived a failed delete, this
  route shows it (its `id`, position and price) until the synchronization or the regular check of
  the index removes the row, while `mbre/v1/properties` leaves it out.
- **Limits.** Every argument is checked by the schema, and a value outside it gets 400; so do a
  column or a row that the zoom does not have (`mbre_invalid_tile`) and a GET with a JSON body.
  `polygon` has the limits of the search endpoint: 100 vertices, 4000 bytes, the box around Kyiv.
  The answer is at most 1,024 items, and the query reads at most the rows of one language.
- **Caching.** The rules of the search endpoint: the answer does not depend on the visitor, the
  URL is the cache key, and a found answer has `Cache-Control: public, max-age=60` (filter
  `mbre_search_cache_max_age`; an empty tile outside the box too). Nothing is kept on the server:
  every answer is computed from the index, which follows a save at the end of the same request,
  so a saved property is in the next answer, and a browser or a CDN shows the old cells for at
  most 60 seconds. 503 with `Retry-After` and `X-MBRE-Index-Incomplete: 1` mean the same as in the
  search.

Measured on 2027-01-02 on the development database (MariaDB 10.11, 19,396 index rows, 8,343
unsold properties per language, all in Kyiv). "Dots in a view" is the largest number of cells
that are not empty in any 1440 x 900 pixel window of a map at the map zoom, which is at most
46 x 30 = 1,380 cells; such a view needs 2 to 6 tiles. The tile is the one with the most
properties at its zoom. The time is the time of the query on the server (`SHOW PROFILES`, three
runs after a warm-up): with no filters, with `rooms=2&price_max=150000`, which makes the query
read the table rows as well as the key, and with a polygon of 100 vertices around the whole city.
The sizes are of the answer with no filters.

| Map zoom | Dots in a view | Tile zoom | Properties in the tile | Items | JSON, bytes | Gzip, bytes | No filters, ms | Filters, ms | Polygon, ms |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 8 | 12 | 6 | 8,343 | 12 | 724 | 255 | 5.2-8.1 | 6.0-9.3 | 37-42 |
| 9 | 30 | 7 | 8,343 | 30 | 1,786 | 489 | 5.0-6.5 | 7.4-8.0 | 42-46 |
| 10 | 91 | 8 | 8,343 | 91 | 5,400 | 1,260 | 5.1-5.2 | 6.7-7.3 | 36-37 |
| 11 | 260 | 9 | 8,308 | 254 | 14,974 | 3,263 | 5.3-5.4 | 7.1-7.9 | 35-36 |
| 12 | 723 | 10 | 4,654 | 447 | 26,251 | 5,352 | 3.6-4.1 | 6.1-6.9 | 24-30 |
| 13 | 1,026 | 11 | 2,635 | 715 | 42,842 | 8,303 | 3.7-4.6 | 7.3-7.6 | 15 |
| 14 | 653 | 12 | 988 | 485 | 30,337 | 5,795 | 1.3-1.5 | 1.9-2.9 | 8.8-9.3 |
| 15 | 385 | 13 | 282 | 205 | 13,414 | 2,617 | 0.6 | 0.6-0.8 | 1.7-1.8 |
| 16 | 203 | 14 | 129 | 116 | 7,818 | 1,549 | 0.4-0.7 | 0.3 | 0.9-1.0 |
| 17 | 88 | 15 | 64 | 61 | 4,158 | 867 | 0.2 | 0.2 | 0.6-1.4 |
| 18 | 34 | 16 | 25 | 25 | 1,717 | 403 | 0.2 | 0.1-0.2 | 0.3-0.5 |
| 19 | 13 | 17 | 9 | 9 | 623 | 201 | 0.1 | 0.1-0.2 | 0.2 |

A view never holds more than 1,026 dots on this data, at the map zoom 13, and the largest answer
is 43 KB of JSON, 8.3 KB with gzip; a full tile of 1,024 items would be about 61 KB and 12 KB.
The time grows with the rows of the tile. For 100,000 properties of one language, by a linear
extrapolation and not by a measurement: without a polygon the whole city in one tile (tile zooms
6 to 9) is expected to take 60-110 ms and the heaviest tile of the tile zooms 12 to 14 under
40 ms; with a polygon of 100 vertices over the whole city the same tile is expected to take
450-550 ms, because every row of the tile is tested against every edge. A view asks for up to 6
tiles at once, so the block must limit how many requests run together and cancel the requests of
a view that the visitor has already left.

### Language model provider

The phrase parser (`Ai\QueryParser`) talks to a language model through the interface
`Contracts\FilterModel`. `Ai\ClaudeModel` implements it for the
[Claude Messages API](https://platform.claude.com/docs/en/api/messages/create) with the WordPress
HTTP API, without an SDK: one `POST` per phrase, no retries, with a timeout of 8 seconds. With the
cURL transport that is the limit of the whole call; with the `fsockopen` fallback of WordPress it
is the limit of the connection and of each read.

- **Model.** `claude-haiku-5-5`, the small fast model meant for extraction, with thinking turned
  off and low effort: the answer is ten short fields. The filter `mbre_ai_model` changes the ID to
  another model with structured outputs. `thinking: disabled` and the effort are sent only to the
  default model: several larger models answer `thinking: disabled` with a 400 error, which would
  turn every phrase into a fallback. Another model gets only the fields that every such model
  accepts (`model`, `max_tokens`, `system`, `messages`, `output_config.format`), thinks as it does
  by default and has 4,096 tokens for that; whether it answers within the timeout is for whoever
  sets the filter to check.
- **Constrained answer.** The request carries the JSON Schema of the answer in
  `output_config.format`
  ([structured outputs](https://platform.claude.com/docs/en/build-with-claude/structured-outputs)),
  so the answer is held to the known fields, and a district or a type to the offered term IDs. In
  rare cases an answer may still not match the schema, so the parser checks every field again. The
  provider compiles a schema on its first use and keeps it for 24 hours since the last use; a new
  list of districts or types means a
  new schema, and the first phrase after that may be slower or end as a `timeout` fallback.
- **What is sent to the provider:** the visitor's phrase (at most 200 characters), the
  instructions of the plugin and the names and IDs of the property types and districts in the
  language of the request. The phrase is the only user message: it is data for the model, never
  part of the instructions.
- **What is not sent:** no cookies, IP address or user ID, nothing else about the visitor, and no
  address of the site (the request has its own `User-Agent`). The phrase is free text: what a
  visitor types into it is sent as it is.
- **The key** is a
  [Developer API key](https://platform.claude.com/docs/en/manage-claude/api-keys) created in the
  Claude Console, and its usage is billed to that Console organization: a claude.ai subscription
  is not such a key. It must be scoped to one workspace: a key scoped to the organization needs an
  `anthropic-workspace-id` header, which the client does not send, and gets a 400 error on every
  call. The key comes from `.env` (see the endpoint below), is given to the constructor on the server
  and goes only into the request header.
  It is never in a log, an exception message, a cache key, a REST response or the browser, and the
  object hides it from `var_dump()` and `print_r()` and refuses to be serialized. The phrase is
  not logged either. Without a key `is_configured()` is false and the plain search is used.
- **Failures.** A failed connection, a timeout, a status other than 200, a refusal, an answer cut
  off by the token limit or one that is not a JSON object all become `Ai\ModelFailure`, whose
  message names only the status and the provider's error type.

No test calls the provider: the HTTP layer is replaced with the `pre_http_request` filter.

### Phrase parser endpoint

`POST /wp-json/mbre/v1/search/parse` (`Rest\ParseController`) turns a phrase into the arguments of
the search endpoint. It is public like the search: it changes nothing and returns nothing private.
A nonce would add nothing: for logged-out visitors WordPress makes the same one for everybody and
prints it on every page. What the route protects is the bill of the provider, with the limits
below.

```bash
curl -X POST -H 'Content-Type: application/json' \
  -d '{"text":"two rooms in Podil up to 90000","lang":"en"}' \
  https://real-estate-platform.ddev.site/wp-json/mbre/v1/search/parse
```

- **Request.** `text`: required string of 1 to 200 characters. `lang`: a language of the site, as
  in the search; the default one when it is missing. Anything else is a 400.
- **Answer.** Always a 200 with `Cache-Control: no-store`:
  `{ "status": "parsed", "reason": null, "lang": "en", "filters": { "district": 34, "rooms": 2, "price_max": 90000 } }`.
  `filters` holds arguments of `GET /mbre/v1/properties` and can be sent there with `lang` as it
  is. When the phrase could not be read, `status` is `fallback`, `filters` is `{ "text": "..." }`
  (the phrase for the plain text search; plain text, not HTML) and `reason` says why:
  `not_configured` (no key), `provider_error`, `timeout`, `invalid_answer`, `nothing_recognised`
  (also a phrase without words, with empty `filters`) or `unavailable` (the districts could not be
  read).
- **Limits.** 10 requests a minute per client address, 60 a minute and 1,000 a day (UTC) for the
  whole site (`Ai\RequestLimits`), counted in fixed windows of the clock. Over a limit the answer
  is a 429 with `Retry-After` (seconds to the end of the window) and the model is not called.
  Every admitted request counts, also one answered from the cache. Without a key nothing is
  counted. The minute is counted before the day, so a request that the minute refuses does not
  use up the day. A request whose clock is still in the window before (a slow one, or a server
  with another clock) counts in the current window.
- **What the limits do not promise.** A window is fixed, so a client can send its limit at the
  end of one minute and again at the start of the next: twice the limit within a few seconds.
  The limits of the site are strict in one window. The limit of an address is not quite: the
  first request of a new minute deletes the address counters of earlier minutes, so an address
  whose late requests still carry the clock of the old minute can get a fresh 10 there (30
  instead of 20 across two minutes was observed). When a counter cannot be written, such as
  after a deadlock, the request is refused with a `Retry-After` of 5 seconds; under a flood
  without pauses (40 parallel processes were tried) InnoDB deadlocks refuse most requests this
  way: fewer are admitted than the limits allow, never more. A server clock that jumps far
  ahead leaves a window of the future in the counters, and the route then refuses every request
  until the real time catches up or the options `mbre_ai_limit_minute`, `mbre_ai_limit_day` and
  `mbre_ai_limit_address_*` are deleted. A distributed client can use up the daily limit and
  switch the AI search off for everybody until midnight UTC: that is accepted, the bill stays
  bounded and the plain search keeps working.
- **The address** is `REMOTE_ADDR` only: `X-Forwarded-For` and similar headers are
  written by the client. Behind a reverse proxy or a CDN that address is the proxy, so all
  visitors share one limit until the web server is set up to restore the real address. An IPv6
  client is counted by its /64 network.
- **Where the counters live.** In the options table, with or without an object cache, so that a
  flush of the cache cannot reset a limit. A counter is one row that is not autoloaded and never
  read through the options cache; one statement (`INSERT ... ON DUPLICATE KEY UPDATE` with
  `LAST_INSERT_ID( value )`) increments it and returns the new count, so requests that arrive
  together are each counted, on MariaDB and on MySQL. If the statement fails the request is
  refused. There are two rows for the site and one per address, named by a keyed hash of the
  address, never the address. A site that is over a limit is noticed with one read and writes
  nothing; a request refused for its address still increments the row of that address. The
  first request of a minute deletes the address rows of earlier minutes, so the table holds
  those of the last minute with requests: normally up to about 60, under a parallel flood
  several hundred until the next minute removes them. The growth stays bounded.
- **The limits bound the number of calls, not their cost or duration.** A call holds a PHP worker
  for up to 8 seconds: one address can hold 10 at once and the site 60, a minute. There is no
  cap on calls in flight; on a host with few workers lower `PER_MINUTE`. Set a spend limit for
  the workspace at the provider as the backstop: it holds even when this code is wrong.
- **Cache.** `Ai\CachedModel` keeps an answer of the model for 24 hours in a transient. Its key is
  a hash of the model ID, the instructions (they name the language, the types and the districts),
  the schema (their term IDs) and the phrase in lower case, so another language, a renamed or new
  district or another model asks again. The API key is not part of it. A failure of the provider
  is not kept; the kept answer is checked again on every request. At most one transient per
  admitted request, so up to 1,000 (2,000 rows) a day without an object cache. WordPress deletes
  an expired one when it is read and all of them with its daily event `delete_expired_transients`,
  which it schedules on the first load of an admin page; a site whose cron never runs keeps them.
- **The key** goes into `.env` as `ANTHROPIC_API_KEY`; `config/application.php` turns it into the
  constant `MBRE_AI_API_KEY`, which only the bootstrap of the plugin reads. Without it the route
  answers `not_configured`, calls nobody and writes nothing to the database.
- **What an administrator sees.** A visitor never sees a failure of the provider, only the plain
  search. So the last failure is kept in the option `mbre_ai_last_failure` (time, number of
  failures in a row and the message of `Ai\ModelFailure`: the HTTP status and the error type, no
  key and no phrase) and shown in Tools → Site Health. A status of 400, 401, 403 or 404 is
  critical, "The AI search cannot use its language model": a mistyped model ID, a key of the
  wrong kind or an account problem, which does not pass by itself. A timeout, 429 or 5xx is a
  recommendation, "The language model of the AI search failed lately". The next answer of the
  model removes the record; an answer from the cache does not, so after a repair it stays until
  a phrase that is not kept yet. Without a key the record is ignored and Site Health says that
  the AI search is off.
- Every answer of the route, also a 400 and a 429, has `Cache-Control: no-store`.
- Nothing is logged. Deleting the plugin removes the option, the counters and the kept answers
  from the database; answers kept in a persistent object cache stay there until they expire.

### AI search mode

The search form (`mbre/property-search`, on the home page and on the page that was not found) has
two modes when the site has an API key: "Classic", the fields it always had, and "AI search",
one field for a request in the visitor's own words, such as "two-room apartment in Podil up to
120,000". The button of the AI mode has a sparkles icon, drawn for this project. In either mode
the form is as tall as the taller of the two, title line included, so nothing below it moves when
the mode changes, a status line comes or the script shows the switch (a browser with scripts on
keeps the room of the switch from the first paint; one without them has no such room). The browser
tests check this every 12 px from 320 to 764 px and at 1024 and 1440 px, in both languages.

- **What is sent.** Only on "Find", once per request, the phrase and the language of the page go
  to the phrase parser endpoint above, and from there to the language model. Nothing is sent while
  typing, and nothing else about the visitor is sent.
- **What comes back.** The parser answers with catalog filters. The form opens the catalog with
  them in the address, the same address the filter panel would make, so it can be shared and Back
  returns to the form. The panel shows what was understood as its ordinary chosen values, with one
  line above it; on a phone the filters are opened. Any of them can be changed there.
- **When the phrase is not understood** or the model does not answer (an error, no answer in ten
  seconds, no connection), the phrase is searched as plain text and the catalog says so in one
  line. After too many requests the form says when to try again and offers the plain search in
  the place of the examples; the focus on an example goes to the phrase.
  While the parser reads, the mode cannot be switched and a second "Find" sends nothing.
- **Weight.** A site without a key loads no script for the form. With a key the page loads 1.7 KB
  (the switch and the handlers; the built `view.js` is 1,732 bytes), and 1.7 KB more with the first
  phrase sent (`request.js`, 1,773 bytes). Both are sizes of the built files before compression.
- **Without JavaScript, or without a key,** the form is the classic one. The block asks the filter
  `mbre_ai_search_offered`, which the plugin answers from the same check as the endpoint (is there
  a model to call); the page gets a yes or a no and nothing about the key.
- **The answer is not trusted** by the form either: it reads only the known filters, drops a value
  the catalog would refuse, and never prints a text from the answer as HTML. The catalog checks
  its address again, as it does for any visitor.
- A price or an area limit that is not in the lists of the panel ("up to 90,000") is accepted from
  the address and added to its list. Before, only the listed limits were.

### Map search

The second way to search of stage 2: the properties of a part of Kyiv on a map, and inside an area
that the visitor draws. It is one page with one block. The details of the block are under
[Blocks](#blocks); this part is the whole picture.

- **The page.** `/map/` and `/en/map-search/`, created with the other pages by `wp mbre pages setup`
  (see [Pages of the theme](#pages-of-the-theme)): the text is a pattern of the theme on the common
  wide template, and the page holds the block `mbre/property-map`. The footer links to it under
  "Buy", and the filter panel of the catalog has the link "Show on the map": beside the sort order from 900
  pixels, in a row of its own above the count and the order on narrower screens.
  The block of the catalog lives in the plugin and asks for the address through the filter
  `mbre_map_url`, which the theme answers with the page of the current language; there is no link
  without the page. The filters of the catalog are not carried over to the map.
- **Tiles.** The map is [Leaflet](https://leafletjs.com/) 1.9.4, bundled into the script of the
  block, with the tiles of OpenStreetMap, which the browser of the visitor requests while the map is
  moved. The corner of the map shows "© OpenStreetMap contributors" with a link, as the license
  asks. The licenses and the tile policy are in [data/README.md](data/README.md#map); a site with
  real traffic needs a tile provider of its own.
- **Markers.** They are to be rebuilt as dots merged on a fixed grid and loaded per tile from the
  [map cells endpoint](#map-cells-endpoint); until then the block works as follows. After the map has rested for 300 ms the script asks the
  [search endpoint](#search-endpoint) for the visible part as `polygon`, and gets the 50 newest
  properties there. Each is a link to its property, drawn as a price label where a label fits
  (over its point, above, below, left or right of it) and as a dot where none does: labels do not
  cover each other, the buttons or the dots of other properties. A dot becomes a label under the
  pointer, in focus and on the first tap of a finger. When the area has more than 50 properties,
  the text above the list gives the real number and asks to zoom in. There is no clustering.
- **List.** The same properties are listed as cards beside the map, or under it on a narrow screen,
  from the same answer as the markers. A card under the pointer or in focus selects its marker; a
  marker in focus, or one the pointer rests on, selects its card and scrolls the list to it. Under
  the map the list shows its first 10 cards and a "Show all" button. The text above the list says
  how many properties the area has, that there are none, or that the request failed, with a button
  to repeat it.
- **Drawing an area.** "Draw area" turns the map into a drawing surface. With a mouse every click
  marks a corner, and a drag does not move the map. With a finger every tap marks a corner, and one
  finger does not move the map or scroll the page. A pinch with two fingers is kept on purpose: one
  finger is taken by the corners, so besides the zoom buttons it is the only way to zoom on a
  phone. It zooms the map, not the page, marks no corner and sends no request. From the
  keyboard the arrow keys move the map and Enter marks its centre, which a cross shows (in forced
  colours too). "Done" or a press on the first corner searches inside the outline, "Clear area"
  goes back to the visible part, Escape drops a drawing. While an area is set, moving the map
  does not search again.
- **Limits.** An outline is sent with at most 99 corners and the first one again (a longer one is
  simplified), and one that crosses itself is not sent. Every corner stays inside the box that the
  endpoint accepts, 49.9 to 50.9 degrees of latitude and 29.8 to 31.3 of longitude, which the map
  cannot leave either. An area shows its 50 newest properties and says how many it has.

Known limits:

- The touch gestures are tested with emulated touches in Chromium and WebKit on a desktop (a swipe
  and a pinch in Chromium only), not on a phone.
- On a phone a dot may lie under a button of the map: only the labels keep clear of the buttons.
- The label of a property inside a drawn area may hang over the outline: the search decides by the
  point of the property, and the label stands where it has room.
- Under the map, on a narrow screen, a marker does not scroll the page to its card: the visitor is
  looking at the map.

## Object cache

The site works with and without a persistent object cache. With Redis, WordPress keeps posts, meta, terms
and options between requests. Search results are not cached: the index answers in milliseconds. What this
changes under load is in [the report](docs/benchmarks/object-cache.md): 26-34 fewer queries per page, which took
only 2-3 ms together, so the response time changes by 1 ms at most.

The Redis service comes from the [ddev-redis](https://github.com/ddev/ddev-redis) add-on (v3.1.0, files in
`.ddev/`) and starts with `ddev start`. WordPress uses it only after these steps:

```bash
printf "\nWP_REDIS_HOST='ddev-real-estate-platform-redis'\n" >> .env
ddev wp plugin activate redis-cache query-monitor
ddev wp redis enable     # flushes Redis and copies the drop-in to web/app/object-cache.php
ddev wp redis status     # "Status: Connected", "Drop-in: Valid"
```

Use the full container name, not `redis`. All DDEV projects share one network, where each Redis service also
answers to `redis`: while ours is stopped, a flush could empty the Redis of another project.

To check it, open any page as an administrator: the Object Cache panel of Query Monitor shows the hit
rate. `ddev redis-cli DBSIZE` shows the number of keys; each starts with `WP_REDIS_PREFIX`, `mbre:` by
default. The other variables are in `.env.example`.

To turn the cache off, run `ddev wp redis disable`, then remove `WP_REDIS_HOST` from `.env`. Without the
variable the drop-in does nothing, even if the file is still there.

- **Redis is down.** The site answers 500 and WP-CLI stops with an error: since version 3.1 the plugin has
  no fallback mode. Remove `WP_REDIS_HOST` and the site works again at once.
- **Before the variable is back** run `ddev redis-flush`, with the Redis container running: changes saved
  without the variable did not reach Redis. `wp cache flush` reports success then but leaves Redis as it
  is, and `wp redis enable` does not flush while the drop-in is in place.
- **After direct SQL, a database import or a snapshot restore** run `ddev wp cache flush` first, then
  `ddev wp mbre index rebuild`. The rebuild reads the properties from the database, not from the cache,
  but the terms themselves, such as the parent of a location, come from the cache.
- **Shared Redis.** A flush empties the whole Redis database, not only the keys with the prefix: give every
  site its own `WP_REDIS_DATABASE`.
- **After an update of the plugin** run `ddev wp redis update-dropin`.

Query Monitor is a development dependency. On activation it links `web/app/db.php` to its own file, which Git
ignores. Deactivate it before a load test: it collects data on every request.

## Blocks

Block sources live in `web/app/plugins/mb-real-estate/blocks/`, the property panels of the
block editor in `editor/` next to it. Both are built with `@wordpress/scripts` into `build/`, which
is not stored in Git. Node.js 24 is required:

```bash
cd web/app/plugins/mb-real-estate
npm ci
npm run build      # production build
npm run start      # development build, rebuilds on every change
npm run lint:js    # ESLint, also for the tests in tests/
npm run lint:css   # Stylelint
npm run test:js    # unit tests, Node.js test runner
```

The plugin registers every block it finds in `build/`. Without a build the site works, but the
project's blocks are not registered and the property panels are not shown.

The property editor has two panels of its own in the sidebar. "Property details" edits the meta fields.
"Photos" lists the images attached to the property in gallery order: drag a photo or use its arrow
buttons to move it, remove it from the gallery, or add images from the media library. Chosen images
that are attached to another post are left out with a notice, before the server would reject the list.
The first photo is the featured image, so the core "Featured image" panel is hidden on this screen.
Changes are saved with the post: the panel edits the REST field `mbre_photos` (edit context only, up to
50 IDs), and `GalleryWriter` sets `post_parent` and `menu_order` of the listed images, detaches the
removed ones without deleting them and sets the featured image. An image uploaded in the media modal is
attached to the property at once, as everywhere in WordPress, even if the post is not saved afterwards.

Before anything is saved, the whole list is checked against the featured image the request ends with
(`featured_media` of the request, or the stored one). The photos attached to the property need only the
right to edit the property, whoever uploaded them. Any other image is attached only if it is unattached
and the user can edit it; a missing ID and an image the user cannot edit get the same error. The one
exception is the featured image: core does not check the right to use it, so one that cannot be attached
(it belongs to another post or to another user) may stay in the list, but only as the first photo, and
keeps its parent. Being featured gives it no rights: moved down, it would drop out of the gallery, and
deleting the property does not delete it. A file that is not an image makes the request fail too.

`WebpSizes` makes the smaller sizes of a JPEG photo in WebP, for generated photos and for uploads, through the
`image_editor_output_format` filter of WordPress. The photo itself stays the JPEG file that it was: link previews need
one, and WordPress alone would convert it too. The quality is 82, not the 86 of WordPress: on the 151 photos of the set the
loss is about the one of the JPEG sizes, and all sizes together weigh 37 MB instead of 56. PHP needs Imagick or GD with
WebP. Without it the sizes stay JPEG, without an error; Tools > Site Health > Info > Media Handling lists the formats
of the server. The block editor may make the sizes of a photo in the browser. Those stay JPEG.
A photo gets another name when one with its name and another extension is there: `photo.jpg` and `photo.jpeg` would have the
same files as sizes. Pairs uploaded before that are not protected: `wp media regenerate` would write the same files for both.

When a property is deleted permanently, `GalleryCleanup` deletes its attached photos with their files,
except a photo that a post outside the gallery uses as its featured image: that one is detached and kept,
so the other post keeps its image. Links from the property itself and from its own attachments (a video
with a poster image) protect nothing. One query finds such photos for the whole gallery; `meta_value` has
no index, so it reads every `_thumbnail_id` row once, about 7 ms with 10,000 properties, while core
already reads them once per deleted photo. A photo used only inside the content of another post is not
looked for and is deleted with the property.

The filter panel keeps its choice in the query string (`mbre_type`, `mbre_district`, `mbre_price_min`,
`mbre_price_max`, `mbre_area_min`, `mbre_area_max`, `mbre_rooms`, `mbre_floor_min`, `mbre_floor_max`,
`mbre_agency_id`, `mbre_text`, `mbre_sort`, `mbre_page`), so a search is a link. A value the panel cannot show
is ignored. The prices and the areas are lists with the same limits for "from" and "to", so the most expensive
properties can be chosen on their own; a reversed range is put in order. A floor range from a higher floor to
a lower one finds the floors between them. The links and the fields show it in order, but the fields only when
the visitor has left both: the results come after a pause in typing, and "1" may be the beginning of "12". A
floor bound leaves out houses, which have no floor: the panel then says so under the fields. The agency has no
list of its own: the panel names the chosen one with a link that removes it. Its parameter is not
`mbre_agency`, the query var of the taxonomy.

With plain permalinks the page itself is in the query string, such as `?post_type=mbre_property`, so the links of
the grid repeat this part and the form sends it in hidden fields. `RouteParameters` takes only the query vars
that WordPress has read from the address to find the page: not `paged`, `preview` or an unknown parameter. When the
path leads to the page, there are none.

A floor that is not a whole number from 1 to 200 does not filter, and the panel says so next to the field, with
`aria-invalid` and a description. The script shows this message after a pause in typing or as soon as the
visitor leaves the field; the server prints the same one for such a floor in the address. While a mouse button is
held, the message waits for its release, one second at most: it moves the filters below it, and the click that
has left the field would miss them. In the panel a wrong
floor stops every filter until it is corrected: a change of another one leads to the field. The next page of
the results or Back takes the stopped changes back, so the panel shows what the results are filtered by. Changes
made while a page is loading stay: they are newer than its answer. The rule exists
twice, in `GridFilters` and in `blocks/property-grid/floor.mjs`, and their tests read the same
`tests/fixtures/floors.json`.

Below 600 pixels a button hides the filters, except the text and the chosen agency, so the first property is on
the first screen. The button names the number of the filters behind it, both floors as one; `GridFilters::count_hidden()`
counts them from the values in the address. The state of the button lives in the context of the block, so the filters stay
open while the results change. A wrong floor opens them and does not let them close. The button needs
a script, so the styles show it only under `(scripting: enabled)`; without JavaScript every filter is in sight.

The archives of a property type, a location and an agency redirect to the catalog with that filter, such as
`/agency/podil-estate/` to `/properties/?mbre_agency_id=23`; a city leads to the whole catalog and a part of
a district to its district, as in the index. The status is 302, because term IDs change when the data is
generated again, and the core sitemap leaves these archives out. `CatalogTerms::url()` returns the address
for a term. A term without properties gives an empty result.

What does not redirect - the archive of a feature, every feed, a search inside a term, `?post_type=` in the
address - lists only public properties, as the catalog and the sitemap do: published and without a password. A list by a term
would name the district or the agency of a property that its own page hides. `PublicListings` adds this condition
to the main query and to the sitemap for every visitor, so editors and those who know the password find such a property in the
admin or by its address. The feeds of the catalog and of a term do not count their properties: a feed has no use for
the total. For the feed of the catalog MariaDB would read every published property to get it. The feed of a term, and every
feed on a site with Polylang, still reads all of its matches to sort them: the condition on terms groups the list.

A property grid with the filter panel sets the status of its page: 503 with `Retry-After: 60` while
the search index cannot answer, and 404 for a page number after the last one. Both are sent with
no-cache headers, and only when the grid belongs to the requested page itself, not to a post listed in it.

A grid with the "Similar to the current property" setting shows the newest properties of the same type and
district for 70% to 130% of the price, never the current one. `SimilarProperties` compares the current
property by the values that `RowBuilder` would store for it and asks the search index, so a part of a
district counts as its district here too. The grid then prints its own heading and a link to the district,
because both must disappear together with the cards, and it prints nothing when there is nothing to
compare by, nothing is found or the index cannot answer. The filter panel and the sort order do not apply
in this mode.

Generated properties share a set of photos, so `SimilarProperties` takes three times as many properties as there are
cards and passes over one whose cover is there already. With too few covers a cover repeats, side by side only when
the rest of the properties have no other.

The property search block is a plain GET form that opens the catalog, the archive of the post type, with
these parameters. Its lists come from the same `GridFilters` class, and it has no front-end script.

The mortgage calculator takes the price of the property it is shown for and prints nothing for one that
is sold, unpublished, behind a password or without a price. Anywhere else the visitor enters the price.
The formula exists twice, in `src/Mortgage/Mortgage.php` for the first view and in
`blocks/mortgage-calculator/calculation.mjs` for the browser. Their tests read the same
`tests/fixtures/mortgage-examples.json`, so a new case belongs there. Without JavaScript the payment for the
default terms is there, and the fields and sliders are disabled: the script turns them on.

The property gallery shows up to five photos of the property as a mosaic, and all of them in a viewer, a
native `<dialog>`. Below 600 px only the first photo is on the page, with the number of all: five of them
pushed the price off the first screen. The photos are the images attached to the property, ordered by
`menu_order`, with the featured image first. The viewer loads only the current photo and its neighbours,
leaves the same space above and below a photo and never shows it wider than its file. Without JavaScript a
tile is a link to its full photo, so only the photos of the mosaic are reachable. The core Gallery block does
not fit: its attached media source has no `menu_order`, and it prints every photo on the page.

The property summary shows the data of the current property. The page has it in four places, so the attribute
`part` chooses one, and each part is a block variation: `price` is the panel with the price, the monthly
payment, the agency and its phone, `address` the address with the district, `facts` the key figures,
`features` the list of features. The monthly payment is the first result of the mortgage calculator, and links
to it when `calculatorAnchor` holds its HTML anchor. A part without data prints nothing. The figures come from
`PropertyCardFactory`, so they look the same as on a card; next to the gallery the four parts add one database
query, for the phone.

The phone is the term meta `mbre_phone` of the agency, with a field on its screen in the admin (`Meta\TermMeta`). A sold
property shows no phone. The numbers of the demo data begin with a zero after the city code, so nobody has such a number.

The property page is the template `single-mbre_property.html` of the theme. The price stands right after the
title and the address, before the facts, so on a phone it takes one short scroll. The calculator comes last,
after the features; the monthly payment links to it and moves the focus there. From 960 pixels the price and
the agency take the right column and stay in view while the visitor reads the left one. Two columns only put
the same blocks side by side; the order in the document, for the keyboard and screen readers, is the same on
every screen. Four similar properties, a grid in its similar mode, end the page. The breadcrumbs are the core
block. `PropertyBreadcrumbs` tells it to go through the city and the district, leads both straight to the
catalog, and hides them behind a password. The city has the address of the whole catalog.

`Seo\PropertySchema` repeats the page for machines as JSON-LD in the words of schema.org: a `RealEstateListing`
with the apartment or the house, its address, area and rooms, the price and the agency, and a `BreadcrumbList`
with the breadcrumbs the page shows. An empty field is left out, a sold property is `SoldOut`, and a property with
a password has no data at all. The coordinates join the data together with the map: until then the page does not
show them. The data takes no query of its own with the template of this theme, on an English page too: the gallery and the menu
with the types have already read what it needs. A template without them adds queries. Google has no special search result for a property, so the
price will not appear there because of it: Google uses the breadcrumbs, and other services can read the rest.

The card, the breadcrumbs and the search index name the same district: the second level of the locations,
also for a property that has only a part of a district, and the one with the lowest ID when there are
several. After a location is moved to another parent or deleted, the index gets the new district at the end of
the same request (see "Moved locations").

The map block, `mbre/property-map`, shows a map of Kyiv with the properties of the visible area as price labels, and
the list of the same properties as cards beside it. After the map has rested for 300 ms the
script asks the search endpoint for the four corners of what is visible as `polygon`, with `per_page=50`, the newest
first and only the fields of a marker and the card (`_fields=id,link,title,price,latitude,longitude,card_html`); a
newer request cancels the older one. The list is filled from that very answer, so it always shows the properties of
the markers, in the same order. A card comes as HTML from the server, which escapes it; the script does not put that
HTML on the page. It parses it in a document of its own and copies from it only what a card consists of
(`cards.mjs`): the elements of the card block, with `class`, `role`, `aria-hidden`, `aria-label` and the few
attributes each of them has there, an address in `href`, `src` and `srcset` only when it is an HTTP address or a
relative one, and of SVG only `svg`, `rect`, `circle` and `path` with their geometry. Everything else is left behind:
any other element with all it holds (a script, a frame, a form, an animation of SVG), any other attribute (a handler,
`style`), a `javascript:` or `data:` address, comments. A card that stays in the next answer keeps its element, and
the list of another area starts at its top. The pointer or the focus on a card selects its marker, and on a marker
its card. The focus on a marker or on a card, the first tap of a finger on a point and a pointer that moved onto a
marker and rests there for 300 ms scroll the list to the card, and never the page; a marker drawn under a pointer
at rest scrolls nothing. From 880 px of the block (a screen of about
1024 px) the list stands beside the map, 320 to 380 px wide and as tall as the map, and scrolls by itself. Narrower,
it is under the map, in as many columns of cards as fit, and shows its first 10 cards with a "Show all" button, so
the page stays short enough to reach the footer; there a marker in focus or under a finger shows its card with those
before it, a card in focus is never hidden, and nothing scrolls. The text at the top of the list is the only live region: it changes once per
answer, so a screen reader hears the new count after the map has come to rest, not on every move. Before the first
answer the list says that it is loading, while a later request runs it keeps the cards of the previous area, dimmed,
and without JavaScript it offers the catalog.
When the area has more properties than the 50 shown, the text above the list gives the real number from `X-WP-Total`,
says that 50 are shown on the map (the list under a narrow map starts with 10 of them) and asks to zoom in: there is no clustering, because a count of the 50 loaded properties would understate what the
area has, so points that are close still lie on each other when the map is zoomed out. A visitor can also search
inside an area of their own: "Draw area" turns clicks and taps on the map into the corners of an outline (from the
keyboard, the arrow keys move the map and Enter marks its centre; a press on a marker marks a corner too), "Done" or
a click on the first corner searches inside it, and "Clear area" goes back to what is visible. While an area is set,
moving the map does not change the result, and Escape drops a drawing in progress. The script sends at most 99
corners and the first one again, rounded to six decimal places and kept inside the box of the endpoint; an outline
that crosses itself is not sent, and the text above the list says so. While an area is drawn that text is also shown
over the map, under the buttons (a shorter one where the pointer is a finger), and so is the reason of a refusal
until the next action; the outline in progress is drawn above the markers; the map is not searched
while it is moved under a drawing, only once when the drawing ends. A drag marks no corner, and the second click of
a double click that closes an outline does nothing. "Draw area" is before the map in the Tab order and hands the
focus to the map when it is pressed from the keyboard; "Done" and "Clear area" come after the map. No price label
goes under these buttons or under the text. The map cannot leave the box
that the endpoint accepts: `render.php` passes `PropertiesController::POLYGON_BOUNDS` to the script, which uses it
as the bounds of the map and for its lowest zoom. The map is [Leaflet](https://leafletjs.com/) from npm, bundled by
`@wordpress/scripts` into the script module of the block, with tiles of OpenStreetMap: WordPress loads the module
and the stylesheet of the library only on a page that has the block, and the site makes no request to a CDN. Their
licenses and the tile policy are in [data/README.md](data/README.md#map).

The agencies block shows the agencies with the most properties for sale, three by default and 24 at most, each with
their number and a link from `CatalogTerms::url()` to them in the catalog. The number comes from the index, by the rules
of the catalog: the count of a term includes sold properties and both languages. While the index cannot answer, the
count of the term gives the order, and no number is printed. The home page shows four and links to the page with
all of them, when that page exists. The districts on the home page are a pattern of the theme, not a block, because
their photos belong to fixed districts. `mbre_main_districts()` names these districts once for the tiles and
the footer. The form in the hero has the list of all districts.

The hero of the home page is the photo story block. It keeps a photo behind its content, and while the visitor scrolls
it draws the lines of the city over the photo, drops a dot on ten roofs, builds the city back and brings the evening
with links to the districts on the picture. A screen that is wider than tall shows both districts. A phone and a tablet
held upright show a narrower part of the photo with one of them, and so does a phone on its side, where the second
point is too close to the top edge for its label. The links come after the texts in the markup, so Tab goes from the
search to them when the last picture is on the screen. The scene is drawn with WebGL 2 shaders, without a library. Its
data is made from the photo by `bin/build-hero-story.py` and loads only after the first action of the visitor, so the
first screen is the photo alone.

The block is the photo with the heading and the search without JavaScript, without WebGL 2, when a file of the scene
does not load, after the browser takes the WebGL context away and with `prefers-reduced-motion`. The scene follows
this setting while the page is open: it gives way to the photo and comes back. The roofs, the roads and the labels are
points of this photo, so another photo needs its own, and the scene has moments for three texts: one more would meet
the last picture. The block is not in the inserter, because it has no control for its photo: the pattern of the theme
adds it. The labels are placed from the left edge of the picture, so a language written from right to left would need
its own styles. The site has no such language.

The grid of properties has the block style "Row on a phone": below 600 px its cards are one line that scrolls sideways.
A few lines of script bring the card into view when the keyboard comes to it, because Chrome does not scroll to a card
that is partly in sight.

## Languages

The content is in Ukrainian, the default language without a prefix in the address, and in English under
`/en/`. The free version of [Polylang](https://wordpress.org/plugins/polylang/) links the translations; the
plugin works without it too, in one language. One command sets everything up:

```bash
ddev wp plugin activate polylang
ddev wp mbre languages setup    # languages, options, Ukrainian for content without a language, translation of WordPress
ddev wp mbre languages status   # languages, their properties, content without one; --format=json
```

The command can be repeated: it changes only what is missing, but it always sets the default language and
the options of the addresses.

Its last step downloads the Ukrainian translation of WordPress itself into `web/app/languages/`, which is not in Git, as
Polylang does when a language is added in the admin. Without it the Ukrainian pages get the English texts of
WordPress ("Skip to content", the title of the 404 page, the names of months) and English number formats: "8,325"
and "69.2 м²" instead of "8 325" and "69,2 м²". The step needs the network. When wordpress.org does not answer or
the directory cannot be written, the command ends with an error, after the languages are set up: run it again.
A translation that is on the disk is not downloaded again, not even an incomplete one, such as after a full disk: delete
the files `uk.*`, `uk-*.json`, `admin-uk.*`, `admin-network-uk.*` and `continents-cities-uk.*` in `web/app/languages/`, but not in
its subdirectories, and run the command. With `WP_ENV='production'` Bedrock forbids file changes
(`DISALLOW_FILE_MODS`); the command allows the download of a translation, and nothing else, for its own run. The
site language in the settings (`WPLANG`) stays as it is: Polylang chooses the locale of a page by its address.
Numbers that programs read do not follow the language: the JSON-LD, the REST answers and the values of the form
fields keep the point.

Polylang assigns the language 1,000 rows at a time with direct SQL, so the hooks
of the posts do not run. On a site whose language was not Ukrainian the index rows still have the old language,
and the catalog stays empty until `wp mbre index rebuild`. The same happens when Polylang is turned off on a site
without a language in its settings: the search then looks for English rows.

- **Translated:** properties, property types, locations and features, besides the posts, pages, categories
  and tags that Polylang always translates.
- **Not translated:** agencies, because their names are proper names and both languages share one term, and
  files of the media library. The count of an agency term therefore covers both languages; the agencies block
  asks the index for the number in one.
- **Shared by the translations of a property:** every number and flag, that is the prices, area, rooms, floors,
  coordinates and the sold flag. A change in one linked translation is copied to the other, with the limits
  below. A new translation starts with the address of the original, and after that each language keeps its own
  address, also with the setting "Custom fields" of Polylang on.
- **One password for all languages of a property.** Polylang does not copy it, so a translation of a protected
  property would show its price and address. A new translation gets the password at once. Setting, changing or
  removing it in one language does the same in the other, and linking an open property to a protected one
  protects both. Translations linked by code get it with the next save. The status is not shared: after making
  one language `private`, do the same with the other.
- **Only properties that a person can edit.** Starting a translation, changing the links between translations and
  changing the language of a property that has them need the right to edit every property among them, whatever their
  status is; otherwise the answer is 403, and a bulk edit changes nothing. A property without translations changes
  its language freely. So authors and contributors translate only their own properties, and a contributor cannot
  start the translation of an own property after it is published: an editor does it. Polylang checks less, and a
  password set later would reach the linked draft of a stranger. The translation of a property is always a property:
  a link to a post of another type gets 403 from everybody. Known limits:
  - links made by code are not checked: `pll_save_post_translations()`, and the translations given to
    `pll_insert_post()` and `pll_update_post()`. No request of the free version leads there. If code links a property
    to a post of another type and the synchronization is turned on in the settings of Polylang, it copies the date, the
    status of comments and pings, the order, the parent and the sticky flag, and may add a new term to the linked post.
    The password and the fields are never copied;
  - Quick Edit does not show the reason of a 403: WordPress leaves its spinner there until "Cancel";
  - the rules are made for two languages, the ones that the command creates. Before a third language is added, the
    rules must be checked again: with three, the links of a property can change without the right to edit it.
- **People who can edit one language only.** This happens when somebody who could edit both linked them. Such a
  person saves the translation as usual and knows the shared password. Their changes do not reach the other language
  while it has a password or is private. A password that they set closes only their own language; the other one stays
  open and still gets the numbers. Polylang also shows the title of a linked translation, even a draft, to everybody
  who can edit posts.
- **Language switcher:** the block of Polylang in the header, shown when both languages have content. The theme
  shortens its labels to "UA" and "EN"; the names for screen readers, such as "UA, Українська", have the languages
  in full, and the attributes keep the real codes. Another language gets its code. The full name is there only while
  the block shows names, which is its default setting, and not codes. In the catalog the switcher keeps the filters,
  also those changed without a page load, and starts from the first page; a district or a type from the address of
  one language is replaced with its translation. Known limit: when the database fails to read that translation, the
  catalog may say that nothing is found with the status 200, unlike the search endpoint. A page without a
  translation leads to the other home page. The theme finds districts and types by their Ukrainian slug and links to
  the translation, so a term without one has no link in the other language. A header that was saved in the site
  editor is a copy without the switcher until it is reset, as described in the section about the theme.
- **Previews in the editor.** The previews of the plugin's blocks show properties, types and districts in the
  language of the edited page: the editor script of Polylang adds it to their requests. The site editor has no
  field with the language of the page, so the script sends the default one: an English page opened there gets previews in
  Ukrainian too. Similar properties follow the language of the property.
- **Links between the languages of the catalog:** Polylang counts every property on each request to hide the
  link to an empty language. The plugin only checks that there is one, and the load test guards it.

A value that was already empty (0, or the sold flag turned off) never replaces a filled one. Otherwise an empty
translation, linked to a filled property, would erase its price and coordinates. Clearing a filled value is a
change and is copied to the other language. This rule and the way the editor saves leave some cases where the
languages differ or an old value comes back:

- **A new translation, before its first save.** It starts with the values of the original. A value cleared
  before the first save stays in the original, because the editor stores the fields before Polylang links the
  two. The next save of the original brings the value back. Clear it in the original, or after the first save
  of the translation.
- **Two filled properties linked later.** The values of the one saved first win, except its empty ones. Where it
  has an empty value and the other does not, the two differ until the other one is saved; if only one of them had
  a password, both are saved at once, and the filled value wins. The same save copies
  the values of a filled property to an empty translation: reload the tab of that translation before you
  edit it.
- **Two languages open in two tabs.** The editor sends all fields together, so a tab opened before the other
  language was saved writes its old numbers to both. WordPress does not warn: these are two different posts.
  After saving one language, reload the tab of the other.
- **Both languages saved at the same moment.** Each save copies its values to the other language, so the two may
  exchange their prices and then differ until the next save.
- **A value added outside the editor**, for example with `wp post meta update`, to a translation that was linked
  later and had no such value. If the other language has one, only the next save of this translation copies
  the new value, and a save of the other language replaces it.

## Translations

Strings in code are English and wrapped in translation functions, with the text domain `mb-real-estate`
in the plugin and `mb-real-estate-theme` in the theme. The Ukrainian translation of the plugin lives in
`web/app/plugins/mb-real-estate/languages/`:

- `mb-real-estate.pot`: the template, extracted from PHP, `block.json` and the built scripts;
- `mb-real-estate-uk.po`: the translation, the only file edited by hand;
- `mb-real-estate-uk.l10n.php`: the PHP strings, which WordPress reads instead of a `.mo` file;
- `mb-real-estate-uk-<md5>.json`: the strings of one editor script, named after the MD5 of its path,
  such as `build/property-grid/index.js`.

The theme has the same files without JSON in `web/app/themes/mb-real-estate-theme/languages/`. WordPress
names the files of a theme after the locale only, `uk.po` and `uk.l10n.php`, and finds the directory
itself. An HTML template cannot call a translation function, so a template or a part with text takes it
from a PHP pattern in `patterns/`. WordPress caches the list of patterns for half an hour, or until the `Version`
in `style.css` changes: raise it when you add a pattern, otherwise a live site may show nothing in its place at
first. Print a text in a pattern with `wp_kses( ..., array() )`, not `esc_html()`: that one turns `'` into an entity,
which WordPress does not make typographic. Tests fail on Ukrainian text and on links from the root of
the domain in the files of the theme, and on a text without a Ukrainian translation.
The names of colors and sizes in `theme.json` stay English, only the editor shows them.

Change the texts of the header, the footer and the templates in their patterns, not in the site editor. The
editor replaces a pattern with its content in the language of the administrator, so a part or a template saved
there goes to the database and is no longer translated. Its links stay as they were too. A header or a footer
saved before the pages of agencies and the mortgage had links leads to the sections of the home page until it is
reset. One saved since then links to the pages themselves, and WordPress drops such a link while its page is not
published, instead of leading to the section.

To return to the file of the theme, open Appearance → Editor, then Patterns → Template Parts for a part or
Templates for a template, and choose Reset in its menu. Or delete the copy, here of the header and of the home page:

```bash
ddev wp post list --post_type=wp_template_part --name=header --fields=ID,post_name,post_modified
ddev wp post list --post_type=wp_template --name=front-page --fields=ID,post_name,post_modified
ddev wp post delete <ID> --force
```

After changing strings, build the scripts and regenerate the files, then fill in the new empty
`msgstr` entries of the `.po` and run the last command again:

```bash
cd web/app/plugins/mb-real-estate && npm run build && cd -
ddev composer i18n   # template, .po update, .l10n.php and JSON with wp i18n
```

The editor scripts of the blocks get the domain from `block.json` and find their JSON in the
plugin's languages directory, which the plugin registers when it loads its text domain; the
property panel passes the path itself. The front-end script modules have no strings: their text comes
from the server. A script module with strings would need `wp_set_script_module_translations()`,
because WordPress registers block modules with the default domain.

CI builds the scripts, runs the same `make-pot` commands with wp-cli 2.12.0 and fails when a committed
template has other strings or files than the code. The commands need no network: the list of translated `block.json`
fields is a copy from WordPress, `bin/block-i18n.json`. The check ignores line numbers, the creation date and
the `X-Generator` header, so a moved line or another wp-cli version needs no regeneration; a new,
changed or removed string does. An integration test checks that every string of both `.po` files
is translated and that the `.l10n.php` and JSON files match them.

## Search engines

`Seo\SearchEngineTags` prints what search engines read in the head of a page. WordPress itself prints the
canonical address of a property and the sitemap, but none for the home page, which is a template without a page.

| Page of the catalog | In the index | Canonical address |
| --- | --- | --- |
| The whole catalog and its next pages | yes | its own, without `mbre_page=1` |
| One district and its next pages | yes | the catalog with the ID of the district in the language of the page |
| Any other parameter, known or not, alone or next to a district | `noindex, follow` | none |
| A district that is unknown, empty or without properties, and a page after the last one | `noindex, follow` | none |

- The district tiles of the home page and the footer lead to the districts, each with its own properties, so these pages
  are worth finding. The other filters and the sort order only show parts of the same list.
- A label of an advertising campaign, such as `utm_source`, is an unknown parameter: the address with it stays out of the
  index, the clean one stays in.
- The address of a district has the ID of its term. New demo data gives new IDs, and an old address gets `noindex`.
- `mbre_term_links()` of the theme gives the districts this address, without the redirect of the term archive. The ID is read when
  the page is rendered. The archive still redirects old links.
- `Seo\CatalogAlternates` corrects the `hreflang` links of Polylang in the catalog. They lead to the canonical address of the same
  page in the other language, and exist only when both pages are for the index: a filtered page, a catalog without its grid, a district without a
  translation or without properties in the other language, and a next page that the other language does not have get none. Apart
  from the first page of the whole catalog this takes a search in the other language. The language switcher keeps the filters of the visitor.
- While the search index cannot answer, the tags stay and the status is 503: search engines come again.
- The descriptions of the home page and the catalog are texts of the plugin. The one of a district has the number of its
  properties, and the one of a property its rooms, area, floor, price and address. A description is cut at 160 characters, so the
  address, the longest field, is the last one. The one of a page is its excerpt, a field that the plugin adds to the
  editor of pages. A property or a page with a password has none.
- `Seo\CatalogTitle` names the catalog by the chosen type and district, for the `h1` and the `<title>`: "Apartments for sale in Kyiv:
  Podilskyi District". Each type has a whole translated phrase, because Ukrainian changes the ending of the word. The name of the district
  follows a colon in its basic form, so no code has to decline it. The next pages have their number in the `<title>`.
- The heading is a region of the Interactivity router, so it follows the filters like the list does. The router changes the `<title>` itself.
- `Seo\SocialTags` prints Open Graph, which messengers and social networks read for the preview of a link: the title, the description,
  the address and the languages. It takes them from the tags above and formats the title as WordPress does for the `<title>`. A property shows its cover, 1536 px wide,
  or the original when that size is WebP, because not every messenger shows it. A photo uploaded in WebP has no JPEG file, so it goes as it is. Any other page has the photo of the theme, which comes through the `mbre_social_image` filter. A filtered page has no `og:url`, because
  that would take the filters away from a shared link.
- The theme gives the site an icon, the sign of its logo, through the `get_site_icon_url` filter, so a fresh clone has one. An icon chosen
  in the settings of WordPress wins. The browser of a phone gets the `primary` color of `theme.json` as `theme-color`.
- A block theme renders the page before its head. So the grid passes its answer on with the `mbre_grid_page_shown`
  action, and the tags take no query.

## Deployment

The project has a demo site on shared hosting; its address is not published yet. The site was made from a copy of the
local database, not with the commands below, and a merge into `main` updates it through
[a workflow](#automatic-deployment-of-the-demo). So **these commands of a clean installation have still never been run one after another
on a real server**. The first and the third come from `bin/setup-benchmark-server.sh`, which was tried in an Ubuntu
container, the others from the site that GitHub Actions builds for the browser tests, with the password asked for
instead of passed. The last two, the removal of the page and the rebuild, are in neither of them.

```bash
composer install --no-dev --no-interaction   # WordPress too
wp core install --url='https://example.com' --title='Real Estate Platform' \
  --admin_user='<name>' --admin_email='<email>' --prompt=admin_password
(cd web/app/plugins/mb-real-estate && npm ci && npm run build)
wp plugin activate mb-real-estate
wp theme activate mb-real-estate-theme
wp rewrite structure '/%postname%/'
wp plugin activate polylang
wp mbre languages setup                      # needs the network: downloads the Ukrainian translation of WordPress
wp mbre pages setup
wp post delete $(wp post list --post_type=page --name=sample-page --format=ids)
wp mbre index rebuild
```

- `--no-dev` leaves out PHPUnit, PHPStan, PHPCS and Query Monitor. The blocks can be built elsewhere: only `build/` is
  needed on the server, without Node.js and `node_modules/`.
- `.env` comes first: `WP_ENV='production'`, the address, the database and new salts. In this environment errors are
  not shown and nobody can change files from the admin.
- WordPress publishes a page of its own, "Sample Page". `wp post delete` puts it in the trash and fails when there is no
  such page any more.
- After an update of WordPress run `wp language core update`: `wp mbre languages setup` downloads a translation only
  when there is none, and Bedrock turns the automatic updates off.
- After every deployment run `wp mbre pages setup`: a new version may bring a page, and what is already there stays.
- After every deployment run `wp mbre index rebuild`: the search keeps answering from the old table meanwhile, unless
  the update has changed its structure.
- With `DISABLE_WP_CRON` a system cron has to run `wp cron event run --due-now` every few minutes: the repair of the
  index depends on it.
- With Redis see [Object cache](#object-cache). On a large site set `lazyfree-lazy-user-flush yes` in Redis 6.2 or
  newer: with 50,000 properties emptying it took 2.5 s, and the Redis plugin waits one second for an answer
  ([details](docs/benchmarks/scaling.md#emptying-redis-on-a-large-site)).

Then go through [Before going to production](#before-going-to-production).

### Automatic deployment of the demo

`.github/workflows/deploy.yml` updates the demo site after every merge into `main`. **It has not run against the server
yet**: the environment and the secrets below are created by the owner after the workflow is merged, and until the
variable `DEPLOY_ENABLED` is `true` every run is skipped.

- **When.** After a run of CI that a push to `main` started and that succeeded: CI also runs on pull requests, and this
  workflow has secrets. Or by hand, from `main` only. After CI it runs from the default branch, so a pull request from a
  fork can neither change it nor read the secrets. The job runs in the environment `demo`, which holds the secrets and
  lets only the branch `main` deploy: a branch pushed to this repository cannot read them by changing a workflow. Both
  kinds of run have the ref `main`, the one after CI too, so the rule lets them through.
- **Which commit.** The one that CI checked, not the head of `main` at that moment. A manual run takes the newest commit
  of `main` with a successful CI run. Running an old CI run of `main` again, or an old run of this workflow, deploys its commit again. That is the
  quickest way back, with two limits: GitHub runs a run again for 30 days only, and the deployment scripts are taken
  from the deployed commit, so a commit older than `bin/deploy-upload.sh` fails before the upload. A pull request that
  reverts the change has neither limit.
- **One at a time.** A started deployment is never cancelled, the next one waits. Of several waiting ones GitHub
  keeps the newest.
- **Build.** On the runner, because the host has neither Node.js nor a new enough default PHP:
  `composer install --no-dev` and `npm ci && npm run build`. The server gets a ready tree and never runs Git, Composer
  or npm.
- **Upload.** `bin/deploy-upload.sh` sends with rsync only `config/`, `vendor/`, `web/wp/`, `web/app/mu-plugins/`,
  `web/app/plugins/`, `web/app/themes/`, the two PHP files of `web/` and three files of the root, and deletes old files
  only inside those folders. `.env`, `web/.htaccess`, `web/app/uploads/`, `web/app/languages/` and
  `web/app/object-cache.php` are outside all of them. The `tests/` of the plugin are not sent. Folders get the mode
  755 and files 644. A plugin put on the server by hand would be deleted: plugins come from `composer.json`.
- **Commands.** `bin/deploy-remote.sh` runs on the server: `wp core update-db`, `wp language core update` when the
  version of WordPress has changed (the last one is kept in `.deployed-wordpress-version`), `wp mbre pages setup`,
  `wp mbre index rebuild`, `wp cache flush`.
- **Check.** The home page, `/properties/` and `/wp-json/mbre/v1/properties` must answer 200, or the run fails. The
  home page answers 200 with an empty index too, the other two do not.
- **Limits.** The files are replaced in place, not by switching a folder: for a few seconds a request can meet a mix of
  two versions. There is no automatic way back either: the failed run is red, and the site stays as the step left it.

Everything about the server is a secret, because the log of a public repository is public and GitHub masks only
secrets in it. The secrets belong to the environment `demo`, not to the repository: any branch of the repository can
read a repository secret from a workflow that it changes. So none of these names is created as a repository secret.

Set it up in this order, in the settings of the repository:

1. **Environments → New environment**, name `demo`. Create it before the first run: GitHub creates a missing
   environment by itself, without any rule.
2. **Deployment branches and tags → Selected branches and tags**, one rule of the type branch with the pattern
   `main`. No tag rule. GitHub matches the rule against the ref of the run.
3. **Environment secrets** of `demo`: every `DEPLOY_*` secret of the table.
4. **Secrets and variables → Actions → Variables → Repository variables**: `DEPLOY_ENABLED`. It cannot be a variable
   of the environment: the condition of the job is checked before the environment is attached, and would see nothing.

| Name | Where | What it holds |
| --- | --- | --- |
| `DEPLOY_ENABLED` | Repository variable | Not a secret. `true` turns the workflow on, anything else skips every run |
| `DEPLOY_SSH_HOST`, `DEPLOY_SSH_USER` | Secret of `demo` | Address of the SSH server and the account |
| `DEPLOY_SSH_PORT` | Secret of `demo` | Port, when it is not 22. Leave it out for 22: GitHub would mask every "22" in the log |
| `DEPLOY_SSH_KEY` | Secret of `demo` | Private key made for the deployment only, without a passphrase. Its public half is in `authorized_keys` of the account |
| `DEPLOY_SSH_KNOWN_HOSTS` | Secret of `demo` | Line of `known_hosts` with the host key of the server: the output of `ssh-keyscan`, compared with the fingerprint that the host publishes. The connection fails on any other key |
| `DEPLOY_PATH` | Secret of `demo` | Absolute path of the site folder on the server, the one with `.env` and `web/` |
| `DEPLOY_PHP` | Secret of `demo` | Path of the PHP 8.3 binary for the command line on the server |
| `DEPLOY_WP_CLI` | Secret of `demo` | Path of the WP-CLI phar on the server, run with that PHP |
| `DEPLOY_URL` | Secret of `demo` | Address of the site with the scheme and without the slash at the end |

## Security

The plugin and the theme follow the security chapter of the WordPress
[Plugin Handbook](https://developer.wordpress.org/plugins/security/):

- **Capabilities.** The search route is public and only reads. The routes of the search index and its admin page
  need `manage_options`. The fields and the photos of
  a property are saved through the core REST API and need the right to edit that property. To attach a photo
  from elsewhere, a user needs the right to edit that photo too. The main photo follows WordPress, which does not
  check this: an author can show any image of the media library as the main photo of their property.
- **Nonces.** Everything that the plugin itself changes from a browser goes through the REST API, the page of the index
  and the editor panels included. WordPress checks its nonce there for every request with a login cookie, so the plugin
  has none of its own. The filters are a public search in a link.
- **Input.** Every value from a request is checked against a type, a range or a list. The catalog ignores
  or limits a wrong one, the endpoint answers 400.
- **Output and SQL.** Output is escaped where it is printed, and values get into SQL through
  `$wpdb->prepare()`. PHPCS checks both, and every exception in the code says why it is safe.
- **Comments.** Properties take none. WordPress opens them for every attachment, so the plugin closes them for
  the photos attached to a property. A main photo that is not attached to a property keeps its own comment setting.
- **Removal.** Deleting the plugin removes its table, options and scheduled events; the properties stay.

What a password-protected property hides and what it does not is under [Search endpoint](#search-endpoint).

### Before going to production

The code does not cover the points below: they belong to the server, or are a decision of the site owner.

- **Request limits.** WordPress limits neither the search endpoint nor guesses of a property password or of a
  login, `xmlrpc.php` included. Set limits by address in the web server or the CDN.
- **PHP errors.** Set `display_errors = Off` in `php.ini`. `config/application.php` turns it off too, but only
  for requests that go through WordPress.
- **PHP files.** Let the web server run `index.php` and the files of `web/wp/`, and refuse direct requests to
  `.php` files under `web/app/`, `uploads/` first of all. Deploy the plugin without its `tests/` directory.
- **HTTPS and headers.** Redirect to HTTPS and send `Strict-Transport-Security`, `X-Content-Type-Options` and a
  `Content-Security-Policy` with `frame-ancestors`. Only a trusted proxy may set `X-Forwarded-Proto`: the
  configuration believes it.
- **Roles.** Properties use the capabilities of posts: a contributor writes drafts, an author publishes and
  edits their own properties, an editor changes all of them and the agencies. If agencies get accounts, give the
  post type its own `capability_type` first, so that access to properties does not come with access to the blog.
- **Shared caches.** Cache `/wp-json/mbre/v1/properties`, which says for how long. Do not cache `/wp-json/wp/v2/`: the answer
  for a visitor who has entered the password of a property is different, and WordPress sends no `Vary: Cookie`.
- **Closed properties.** A logged-in user, a subscriber too, can find out whether the text of a password-protected
  property has a word. Keep registration closed, or make such a property `private`. Its photo files stay open to
  whoever knows their address in both cases.
- **A known error of WordPress.** An array instead of a password gives a 500 in the core REST API: on the list of
  properties when it has a password-protected one, and on any single attachment. The core compares the array with
  a string. Nothing is disclosed; it only fills the error log. A single property answers 400.

## Code quality

Every pull request runs PHPCS, PHPStan, PHPUnit, Playwright, Lighthouse, k6 and the block linters, unit
tests and build in GitHub Actions. PHPUnit runs twice, on MariaDB 10.11 as in DDEV (the `PHPUnit` check) and on
MySQL 8.4 (`PHPUnit (MySQL 8.4)`): the two servers differ in spatial columns, in `FULLTEXT` and in the query
planner, and a site may be hosted on either. The PHP checks run locally with the same commands (for the blocks,
see above):

```bash
ddev composer lint      # PHPCS with WordPress Coding Standards
ddev composer analyse   # PHPStan level 6 with the WordPress extension
ddev composer test      # PHPUnit, see Tests below
ddev composer check     # all three
```

WordPress Coding Standards apply to the project's own plugin and theme in `web/app/`. The
Bedrock skeleton keeps its upstream PSR-12 style and is not checked.

The PHPStan job also runs `composer audit` on both lock files, so a known vulnerability in a Composer
dependency fails the pull request until the package is updated. Dependabot proposes updates of the Composer
and npm packages and of the GitHub Actions every week. The actions are pinned to a commit, because a tag can
be moved to other code.

## Tests

PHPUnit tests live in `web/app/plugins/mb-real-estate/tests/` in four suites:

- `unit`: plain PHP classes, WordPress is not loaded;
- `integration`: `WP_UnitTestCase` tests on a real WordPress from `web/wp/` with the plugin
  loaded, against a separate database;
- `polylang`: the same with Polylang. It runs in its own process, because a loaded plugin cannot be
  unloaded and the integration suite tests the site without it;
- `multisite`: tests on a network of two sites, in its own process too.

```bash
ddev composer test               # all suites
ddev composer test:unit          # unit suite only, no database
ddev composer test:integration   # integration suite only
ddev composer test:polylang      # polylang suite only
ddev composer test:multisite     # multisite suite only
```

The last three suites use the `db_tests` database, which `ddev start` creates next to the
site's database. Every run reinstalls the WordPress tables in it, so no cleanup is needed, and
the site's `.env` and database are never touched. Outside DDEV, point the tests at another
database with `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` and
`WP_TESTS_DB_HOST`, as the `PHPUnit` job in GitHub Actions does. The bootstrap file of the tests is inside the
web root, so it does nothing when it is opened over HTTP.

The tests never load `web/app/object-cache.php`: they flush the cache all the time, which would empty the
Redis of the site.

### Browser tests

Playwright tests live in `tests/e2e/` and run in Chromium and in WebKit, the engine of Safari:

- `home.spec.js`: a search on the home page opens the filtered catalog, a price limit narrows it, and a card
  opens its property; a district and the lowest price work together; the link of an agency becomes a filter that can be removed; the mortgage calculator
  shows an amount for any input.
- `ai-search.spec.js`: the AI mode of the search form with the answers of the parser given by the test, never by a
  model: a parsed phrase opens the catalog with its filters and a line about them; an answer with unknown or wrong
  fields is cut down to what the catalog takes; every kind of fallback, an error, no connection and a broken answer
  search the phrase as text; a refusal for too many requests says when to try again, and a page restored from the
  back-forward cache after it offers the plain search no longer; a second click sends nothing
  and the mode cannot be left while waiting; ten seconds without an answer end the wait (the test shortens that one
  timer); the English page asks in English; the modes and a phrase work from the keyboard and on a phone; without
  JavaScript the form is the classic one. One scenario adds up the scripts of the home page with the mode on and
  holds them to the budget of Lighthouse, whose own site has no key. `fixtures.js` stops, in every spec, a request
  to the parser that the test has not answered, so no test can reach the language model.
  The site needs any value in `ANTHROPIC_API_KEY` to offer the mode; outside CI the tests are skipped without it.
- `map.spec.js`: the map with the answers of the search and the tiles given by the test: the properties of the
  visible part are price labels or dots, and a crowd of them stays readable on a desktop and on a phone; the map stays inside
  the box of the search; the newest answer wins and a failed one can be repeated; the focus of a marker that leaves
  the map is kept; a finger first shows the price of a dot and then opens the property; the page of the map is in
  its language, and the search of the site itself accepts the request of the map. The list beside the map has a
  card for each marker from the same request and follows a new answer; a card and its marker select each other
  without moving the focus; the count is announced once after the map has come to rest; the list says that it is
  loading, empty or failed; a card that tries to run a script in five ways runs nothing; beside the map, at 1440
  and at 1024 px, the list scrolls to the card of a marker in focus or under a resting pointer and to a card in
  focus, starts at its top for another area, and the text of a failure with its button stays above the cards and
  takes a click; under the map, at 375 px, it shows ten cards, the card of a marker in focus and then all of them,
  and the page stays in place; a card of the real search is copied whole and is in the language of the page.
- `map-area.spec.js`: a drawn area limits the search until it is cleared, by mouse, from the keyboard and with a
  finger on a phone; an outline of many corners is sent with at most 100 vertices; a wrong or dropped drawing and a
  failed search leave the search as it was and say why; the text above the list names the area its count is about,
  an empty one and one with more properties than are shown too; no price label lies under a button; a double
  click that closes an outline does nothing more. In Chromium only: with a finger a swipe does not move the map
  under a drawing and a pinch zooms it, not the page (touches sent through the DevTools protocol), and the cross
  in the centre of the map is drawn in forced colours.
- `journey.spec.js`: one visit across stage 2 in each language, with the search of the site itself and only the
  parser and the tiles given by the test: a phrase in the AI mode opens the catalog with the filter read from it,
  Back returns the form without a second request, the footer leads to the map, an area is drawn and the text
  under the map gives the number the search has answered, a marker opens its property and Back returns to the map.
- `filters.spec.js`: on a phone the first property is on the first screen, and the button counts the filters, keeps
  them open while the results change and does not hide a wrong floor or take back a search under way; a wide
  screen has no button.
- `catalog.spec.js`: the filter, the second page and Back work without a page load; without JavaScript the
  same filter works through the button; the text search waits for a pause in typing and leaves no letters in
  the browser history; a wrong floor is explained and not searched for, and the panel does not keep what it has stopped; a reversed range of floors is put in order
  when the visitor leaves its fields, not while they type; the link to the map stays single after the filters
  change the panel, leads to the page of the language without the filters and opens from the keyboard; on a
  tablet and a phone it has a row of its own, and the count and the order share the next one.
- `cards.spec.js`: at six widths the footers of the cards in a row are on one line; on the narrowest phone so are the
  three facts of a card, and on wider screens the facts have their icons. No text in a card is smaller than 13 pixels.
- `touch.spec.js`: on a phone the links and controls of the main pages are at least 44 pixels high for a finger. The links
  of the footer are 34 pixels high on purpose. Breadcrumbs that take several lines and the links in the text of the page
  about the project are at least 24 pixels high, which level AA of WCAG asks for. The text of a button with a border is in
  the middle of its height.
- `home-layout.spec.js`: on a phone the home page, with only the first screen of the story of its hero, is shorter than
  4500 pixels, Tab and Shift+Tab bring each card of the row of new properties into view, a card has room for its facts,
  and a click on a card at the edge is not lost; on a wide screen the sections of districts, agencies and the mortgage
  have no empty places, with a scrollbar too.
- `story.spec.js`: the scene of the hero asks for its files only after the first action of a visitor, and at once on a
  page that opens scrolled; the first text waits in its place while the picture changes; a district on the last picture
  opens its catalog, both of them on a desktop and one on a phone, Tab goes from the search to them, and the text of a
  step is not clicked through; a place at the right edge of the picture has its name. The hero is the photo with the
  first text without JavaScript, without WebGL 2, when a file of the scene does not load, after the WebGL context is
  lost, in a browser that does not know the `scripting` media feature and for a visitor who asked for less motion,
  before the page was opened or on the way; the scene comes back when motion is allowed again. The tests that need the
  scene are skipped in a browser without WebGL 2, but fail in CI, where the browsers have it.
- `preview.spec.js`: the photo of a link preview and the icon of the site exist, and a property has its own photo.
- `property.spec.js`: the facts and the photos of a property, and the monthly payment that leads to the
  calculator; its sliders are off without JavaScript; on a phone the price comes right after the address, and on a wide
  screen it stays in view; the parts keep their space when some of them are missing; the photo of the viewer fits the
  screen, also after it turns or grows.
- `not-found.spec.js`: the page of a missing address leads to the catalog, and its search opens the results.
- `menu.spec.js`: every link of the header and the footer leads to an existing page in the language of the visitor,
  and `/en/` opens in English; the header of the home page, the catalog and a property leads to the map search of the
  same language, and marks it there.
- `footer.spec.js`: the lists of the footer stand side by side from 600 pixels and one under another on a phone.
- `header.spec.js`: the header is one row at ten widths, and with text one and a half times larger it takes more
  rows instead of making the page scroll sideways; on a phone the menu opens and closes with the keyboard,
  its links and its button are large enough, and without JavaScript the links are there without the button.
- `languages.spec.js`: the language switcher shows short labels, keeps the filters of the catalog, chosen without a
  page load too, and leads from a property to the same one in the other language; the same goes for the pages of
  agencies, the mortgage and the project, which the menus open and mark; an English property shows its photos with
  English texts.
- `mobile.spec.js`: on a screen 390 pixels wide nothing scrolls sideways, the filters work by a tap, and the
  price of a property comes before its description and the calculator after it.
- `server.spec.js`: the bootstrap of the PHPUnit tests and the PHP files of the plugin and the theme answer
  nothing over HTTP.
- `editor.spec.js`: a new price saved in the block editor is kept, and the previews of the blocks show it
  without a page load; on an English page the preview of the grid shows English properties; the canvas of the
  site editor does not scroll sideways.
- `index.spec.js`: an administrator rebuilds the search index on its page and the focus stays on the button; a
  rebuild of somebody else is stopped only by "Start over"; an error is shown as text.

That is 222 tests in each browser, 444 in all; 95 of them in each browser are the four specs of the map and the AI
search (30, 36, 27 and 2). Every test also fails when a script of the page throws an error. Node.js 24 is required:

```bash
cd tests/e2e
npm ci
npx playwright install --only-shell chromium webkit
npm test
```

By default the tests open the DDEV site. They expect no exact numbers, but the site needs
built blocks and this data:

- more than 20 unsold two-room properties;
- unsold houses with four rooms or more on both sides of $200,000;
- at least two agencies with unsold properties. The first agency on the home page must be one of them: the
  agencies are ordered by the number of their unsold properties;
- a property with photos on the first page of the catalog in each language.

`E2E_BASE_URL` points the tests at another site:

```bash
E2E_BASE_URL=http://127.0.0.1:8080 npm test
```

The tests of the editor change the oldest unsold property and add blocks to its text, and the test of the index
page rebuilds the index, so they need a site made for the tests, with the admin in English. They are skipped unless `E2E_ADMIN_PASSWORD` has the password
of the user `admin` and the address of the site is `127.0.0.1` or `localhost`. The other tests only read.

The `Playwright` job in GitHub Actions builds a site of its own with `.github/actions/site`: 200 generated
properties in two languages, three of them with drawn photos in each, on PHP's built-in web server. When a test fails, the job
uploads the report with the traces and the log of the web server: unpack the artifact and pass its
`tests/e2e/playwright-report` directory to `npx playwright show-report`.

### Lighthouse

`tests/lighthouse/` checks the home page, the catalog, a property with photos and the three pages of the theme in both
languages with Lighthouse CI: five runs of a simulated phone per page, and the median against the limits in
`lighthouserc.cjs`. The largest paint, the layout shift, the response time of the server, the weight of images and
scripts, accessibility and SEO fail the check; the blocking time only warns, because it depends on how busy the
machine is. The check also fails when one of the pages redirects or has no limits, which Lighthouse CI itself passes
silently.

The limits are measured on the site of the `Lighthouse` job in GitHub Actions, so they catch a regression and
do not describe a real server: PHP's built-in one compresses nothing, and the photos there are plain colored
pictures. The job keeps its reports as an artifact of the run for seven days and is not a required check.

Locally it needs Node.js 24 and Chrome:

```bash
cd tests/lighthouse
npm ci
LIGHTHOUSE_BASE_URL=http://127.0.0.1:8080 npm test
```

Without `LIGHTHOUSE_BASE_URL` it opens the DDEV site. There the photos are real and weigh more than the limits
allow, and the SEO score is low because a development site asks search engines not to index it. The numbers
are in the reports in `tests/lighthouse/reports/`.

### Load test

`tests/load/` holds a [k6](https://grafana.com/docs/k6/latest/set-up/install-k6/) scenario. Visitors search
the catalog with random filters, open properties and come to the home page, while a WP-CLI process saves
properties. One command runs it against the DDEV site for about a minute and a half; k6 2.x must be
installed on the host:

```bash
tests/load/run.sh
```

The command fails when the 95th percentile of a page is over its limit, a request or a content check fails,
the index misses a saved price, or the data is not the same afterwards. It changes the prices of the ten
newest unsold properties and puts them back, also after Ctrl+C. After `kill -9` the visitors finish
their run, and the saves go on for 1,000 seconds plus the `START_DELAY` and `DURATION` that were set; the next
run ends the saves and puts the prices back first. While another run is alive, a new one stops with an error.
Run it only against a local or a test site.

| Variable | Default | Meaning |
| --- | --- | --- |
| `SEED` | `42` | The same seed sends the same requests, as long as the data is the same |
| `RATE`, `DURATION` | `4`, `60` | New visitors per second, and for how many seconds they come |
| `CONCURRENCY` | `0` | Above 0: this many visitors at a time without pauses, to see the highest rate |
| `LIMIT_FACTOR` | `1` | Multiplies the limits, for another machine |
| `WRITE_PAUSE` | `1` | Seconds between two saves, 0 for no saves |
| `START_DELAY` | `0` | Seconds between reading the choices and the first visitor, to empty a cache |
| `LOG_REQUESTS` | | Any value prints every request |
| `BASE_URL`, `WP` | the DDEV site, `ddev exec wp` | Another site, and how to run WP-CLI there. With saves one needs the other |

Arguments go to `k6 run`: `tests/load/run.sh --summary-export=summary.json`.

The `k6` job in GitHub Actions runs the same scenario with saves on every pull request: 7,000 generated
properties in two languages, two new visitors per second for a minute, no Redis. The slowest runners need about
twice the time of the fastest, so `tests/load/run-scaled.sh` measures how long WordPress without the plugins and
the theme needs to start and multiplies the limits, 120 ms for a page and 80 ms for the endpoint, by 0.8 to 1.3.
When the start takes less than 230 or more than 598 ms (292 to 566 were measured), or changes by more than 15%
during the test, the job ends with "rerun the job" instead of a result. The job notices a search that became 60
ms slower per query, but not a small slowdown, and it is not a required check. The summary of k6 is an artifact
of the run for seven days. The numbers are in [The speed of the
runner](docs/benchmarks/object-cache.md#the-speed-of-the-runner).

With 9.7 thousand properties on a development machine, p50 / p95 in ms:

| Page | Without Redis | Warm Redis | Warm Redis, a save every second |
| --- | ---: | ---: | ---: |
| Home | 25 / 36 | 24 / 38 | 25 / 36 |
| Catalog | 27 / 40 | 26 / 40 | 27 / 40 |
| Search endpoint | 11 / 22 | 11 / 22 | 11 / 21 |
| Property | 24 / 32 | 24 / 33 | 24 / 34 |

Before its grid was read from the index table, the home page took 163 / 217 ms without Redis and 149 / 187 ms
while properties were saved.

Method, limits and the reasons: [The site under load, without and with Redis](docs/benchmarks/object-cache.md).

## Measurement methodology

The measurements can be repeated: the data comes from a generator with a seed, the scripts are in the repository,
and the reports on the volumes and on the load name the commit, the versions and the machine.

![Time of one search by the number of properties](docs/benchmarks/scaling.svg)

With 100,000 properties, 97,063 of them published, median of 21 runs in ms:

| Search | `WP_Query` | Index table |
| --- | ---: | ---: |
| Two-room apartments, cheapest first (the chart) | 1,997 | 2.7 |
| No filters, cheapest first | 1,869 | 7.8 |
| The query for the future map, 2 x 2 km | 1,279 | 0.9 |
| A word that most addresses have | 244 | 183 |
| Rare: a house, one district, 3 rooms, to $100,000 | 74 | 80 |

The last two rows are the limits of the index: it helps little with a very common word and not at all with a rare
combination of filters. The whole catalog page takes 44 ms with an empty object cache and 39 ms with a filled one.

**How it is measured**

- **Three volumes:** 10, 50 and 100 thousand properties, each in a database of its own, with 8 to 15 photo records
  per property, 11.5 on average. `bin/benchmark-scaling.sh` fills and measures them. All the numbers are in
  [the report](docs/benchmarks/scaling.md), the raw ones in [`docs/benchmarks/data/`](docs/benchmarks/data/).
- **The same work on both sides.** `WP_Query` and the index get the same filters, order and page size, and the script
  stops when they return different properties or totals. Only the map has no code yet: its query is a part of the
  script, and the results of the two sides are not compared.
- **One visitor at a time:** median and 95th percentile of 21 runs after one that does not count. Pages are
  requested with the object cache emptied before every request and with a filled one. OPcache and
  the memory of the database are warm in both cases.
- **The production environment** without debugging, and no other tests while the times are taken.
- **Many visitors at once** are a separate test: a [k6 scenario](#load-test) with a mix of pages, pauses and properties
  being saved. Its report: [with and without Redis](docs/benchmarks/object-cache.md).

**What it does not show**

- A server. All numbers come from one laptop, the table from a container on it, where the client, PHP, the database and
  Redis share the processor. The file synchronization of the development site ran next to it and took one to four of
  the 14 CPUs.
- An exact ratio. The query of the chart was about 735 times faster in this run and about 560 times in
  [an earlier one](docs/benchmarks/property-index.md): read it as "hundreds of times", and only for this query. The
  table above has others that gain little or nothing.
- Real traffic with its peaks and bots, third-party plugins, and a media library where every photo is a file of its own.
- Polylang: the benchmark runs without it. The index has twice the rows instead, as with a second language.
- A `WP_Query` with extra database keys for these filters: it has only the keys of WordPress.

**On a server: not measured yet.** The [instructions](docs/benchmarks/vps.md) are ready, and the numbers will be here:

| 100,000 properties on a rented server | `WP_Query`, ms | Index table, ms |
| --- | ---: | ---: |
| Two-room apartments, cheapest first | not measured | not measured |
| The whole catalog page, empty / filled object cache | - | not measured |

## Roadmap

**Stage 1, the catalog.** Still to come: the benchmark on a server.

**Stage 2, the map and the AI search.** Done: [the automatic deployment](#automatic-deployment-of-the-demo) of the demo
after a merge with green checks; a spatial key in the index table and [the search inside an area](#search-endpoint);
[the map search](#map-search) with a drawn area; [the phrase parser](#phrase-parser-endpoint) behind a limit of
requests, with the key on the server; [the AI mode](#ai-search-mode) of the search form; browser tests of all of it
with the model stubbed.

**Stage 3, a network of agencies.** WordPress Multisite with a site per agency and one index table for all of them, so
that the main site searches every agency with one query. `uninstall.php` then has to clean every site.

**Performance,** worth it only on a larger catalog. The numbers are from [the report](docs/benchmarks/scaling.md):

- **Skip the count on the home page,** from about 50 thousand properties on. Its grid shows no total, but the search counts
  all matches: 3.6 of 5.7 ms with 50 thousand, 7.4 of 9.4 ms with 100 thousand, a tenth to a fifth of the page with a
  filled object cache. With 10 thousand it is 0.7 ms.
- **Choose the key by the number of matches.** For a rare combination of filters MariaDB reads almost the whole catalog
  from the newest property on. The search knows the total before it asks for the page. In one check by hand another key
  took the query of the page alone from 50 ms to 1 ms. That was a table with ten copies of the index of 10 thousand
  properties, so do not compare it with the 80 ms above.
- **Remember the number of sitemap pages.** Leaving out properties with a password makes that query read every published
  row: 195 instead of 21 ms with 100 thousand.

**An SEO plugin.** The tags in `src/Seo/` are for a site without one. With Yoast SEO the head would have two descriptions and two
previews: our tags have to give way to those of the plugin, and `RealEstateListing` has to join its schema graph.

**Access for agencies.** Properties use the capabilities of posts. Accounts for agencies need a `capability_type` of their
own first, see [Before going to production](#before-going-to-production).

**Not planned:** rentals, visitor accounts, requests to an agency, favourites and payments.

## License

The code is licensed under [GPL-2.0-or-later](LICENSE). Third-party assets (photos,
OpenStreetMap data and map tiles, fonts, the map library) keep their own licenses and are listed with their sources as they
are added. The photo of the home page is listed in
[the images directory of the theme](web/app/themes/mb-real-estate-theme/assets/images/README.md).

The project skeleton (`config/`, `web/index.php`, `web/wp-config.php`, the mu-plugin autoloader)
comes from [Bedrock](https://roots.io/bedrock/) by Roots, MIT license:
[licenses/bedrock-LICENSE.md](licenses/bedrock-LICENSE.md).

`bin/block-i18n.json` comes from [WordPress](https://wordpress.org/), GPL-2.0-or-later.
