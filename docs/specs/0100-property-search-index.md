# 0100 Property search index

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #33, #34, #35, #36, #38, #39, #45, #46, #55, #76, #83, #86, #102, #105, #117, #120,
  #125, #126, #129, #130, #131, #132, #142, #151, #152, #153, #154, #171, #182, #186;
  `docs/project-plan.md` (architecture paragraphs on the index table, the index synchronization,
  the repeat of a failed write, the index rebuild and the search by area; week 3 day 3; stage 2
  day 2); `docs/prototype/Catalog.dc.html` and `docs/prototype/Map.dc.html` (the filters and sort
  orders the table serves); `docs/benchmarks/property-index.md`, `docs/benchmarks/scaling.md`,
  `docs/benchmarks/polygon-search.md`
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0101 Search index operations](0101-search-index-operations.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)

---

## Summary

Post meta and taxonomies are the source of truth for a property. The search does not read them:
it reads `{$wpdb->prefix}mbre_property_index`, a derived table with one row per public property
(published, without a password). One indexed table replaces the join per filter that `meta_query`
and `tax_query` need. The table can always be dropped and built again from the properties.

This spec covers the table and everything that keeps it true: the schema and its version, the rule
that turns a property into a row, the synchronization with saves, the full rebuild, the background
fill and repair, and the state model that says whether the search may answer. All code is in
`web/app/plugins/mb-real-estate/src/Search/` (paths below are relative to
`web/app/plugins/mb-real-estate/` unless they start with `docs/` or `bin/`).

The queries that read the table belong to [0102](0102-property-search-api.md). The operator
surfaces (WP-CLI, REST, Site Health, the admin page) belong to
[0101](0101-search-index-operations.md).

---

## Goals

- One row per public property holds every value the catalog filters and sorts by, so a search is
  one or two queries on one table.
- The row follows every change made through the WordPress API within the same request, including
  block editor saves where meta and terms arrive after `save_post`.
- A partly filled or empty table is never served as the whole catalog.
- A schema change needs no data migration: the table is dropped, created and filled again.
- A full rebuild does not interrupt the search: the old rows answer until the new table is swapped
  in with one atomic statement.
- A failed write or read is never silent: it is logged, stored as a problem and repaired without
  an operator.
- A property that is not public any more leaves the search first, whatever else fails.

## Non-goals

- The table is not a source of truth. Nothing edits it directly, and no other code may depend on a
  row that the properties cannot reproduce.
- No `dbDelta` and no `ALTER TABLE` migrations (decision of 2026-12-08).
- No queue of failed property IDs. A failed write is repaired by a full rebuild (see "Known limits
  and open decisions").
- Not indexed: the previous price, the description, the photos, the features (`mbre_feature`;
  postponed by the owner on 2026-12-27), rentals.
- No network-wide table. Each site of a Multisite network has its own table; the shared table
  with `blog_id` is planned for stage 3.
- Changes that bypass WordPress hooks (direct SQL, `set_post_type()`,
  `delete_post_meta_by_key()`) are not followed.

---

## User-facing behavior

- A visitor finds a property in the catalog and on the map only when it has a row: it is
  published and has no password. Sold properties keep their rows with `is_sold = 1`; every query
  of the plugin asks for `is_sold = 0`.
- An editor who saves a property sees the change in the search after that request ends (plus the
  cache time of the search answer, see [0102](0102-property-search-api.md)).
- While the table is missing or was never filled, the search does not answer (503 in REST, see
  0102) instead of showing an empty catalog. It is filled without an operator: in the same WP-CLI
  process, otherwise by WP-Cron within minutes.
- While some rows may be outdated the search keeps answering, and a repair follows within about an
  hour. A property that was hidden leaves the search within five minutes at the latest.
- An administrator sees the state in Site Health and under Tools (0101).

---

## Data model

### Table `{$wpdb->prefix}mbre_property_index`, schema version 5

Created by `IndexTable::create()` in `src/Search/IndexTable.php`. Engine InnoDB. Charset and
collation come from `$wpdb->get_charset_collate()` (utf8mb4 on this project); only `lang` is ASCII.
`IndexSchema::set_table_charset()` answers the `pre_get_table_charset` filter with `$wpdb->charset`
for every table whose name starts with the index table name: next to one ASCII column WordPress
would take the table for ASCII and reject queries with Cyrillic text.

| Column | Type | Source | Value when the source is missing |
| --- | --- | --- | --- |
| `post_id` | `BIGINT UNSIGNED NOT NULL` | post ID | never missing |
| `lang` | `CHAR(2) CHARACTER SET ascii NOT NULL DEFAULT 'uk'` | Polylang language of the post | default language, then site language (see "Language") |
| `type_id` | `INT UNSIGNED NOT NULL DEFAULT 0` | `term_id` in `mbre_property_type` | 0 |
| `district_id` | `INT UNSIGNED NOT NULL DEFAULT 0` | `term_id` of the district in `mbre_location` | 0 (no location, or only a city) |
| `agency_id` | `INT UNSIGNED NOT NULL DEFAULT 0` | `term_id` in `mbre_agency` | 0 |
| `price` | `INT UNSIGNED NOT NULL DEFAULT 0` | meta `mbre_price`, whole US dollars | 0 = unknown price |
| `area` | `DECIMAL(8,2) UNSIGNED NOT NULL DEFAULT 0` | meta `mbre_area`, square meters | 0 = unknown |
| `rooms` | `TINYINT UNSIGNED NOT NULL DEFAULT 0` | meta `mbre_rooms` | 0 |
| `floor` | `TINYINT UNSIGNED NOT NULL DEFAULT 0` | meta `mbre_floor` | 0 (also every house) |
| `floors_total` | `TINYINT UNSIGNED NOT NULL DEFAULT 0` | meta `mbre_floors_total` | 0 |
| `is_sold` | `TINYINT(1) NOT NULL DEFAULT 0` | meta `mbre_sold` | 0 |
| `published_at` | `DATETIME NOT NULL` | `post_date_gmt` | never missing |
| `lat` | `DECIMAL(9,6) NOT NULL DEFAULT 0` | meta `mbre_latitude` | 0 |
| `lng` | `DECIMAL(9,6) NOT NULL DEFAULT 0` | meta `mbre_longitude` | 0 |
| `location` | `POINT NOT NULL`, with `SRID 0` on MySQL 8 | `POINT(lng, lat)` | point (0, 0) |
| `search_text` | `VARCHAR(255) NOT NULL DEFAULT ''` | title, address, district names | see "Search text" |

No column is nullable: "unknown" is 0, and the queries of 0102 treat 0 as unknown for `price`,
`area` and `floor`.

| Key | Columns in order | Query it serves |
| --- | --- | --- |
| `PRIMARY` | `post_id` | replace and delete of one row, joins with `wp_posts` |
| `newest` | `lang, is_sold, published_at, post_id` | a page in the default order "newest" |
| `by_price` | `lang, is_sold, price, post_id` | pages sorted by price, the count for a price limit |
| `by_area` | `lang, is_sold, area, post_id` | pages sorted by area |
| `district_newest` | `lang, is_sold, district_id, published_at` | district filter with "newest"; the count without filters reads this key alone |
| `type_rooms_price` | `lang, is_sold, type_id, rooms, price` | type with rooms and a price, counts and "cheapest" pages |
| `agency_newest` | `lang, is_sold, agency_id, published_at` | agency filter with "newest" |
| `map` | `lang, is_sold, lat, lng, price` | markers inside a bounding rectangle (no reader on `main`, see limits) |
| `location` (`SPATIAL`) | `location` | `ST_Intersects( polygon, location )` of the area search |
| `search_text` (`FULLTEXT`) | `search_text` | `MATCH (search_text) AGAINST (... IN BOOLEAN MODE)` |

Rules behind the key set (decisions of 2026-12-08 and 2026-12-09):

- Every B-tree key starts with `lang, is_sold`: every search has both conditions.
- Equality columns come first, the sort column after them. Each sort key ends with `post_id`, so
  properties with the same price or date keep their order between pages.
- A count whose filter columns are all in one key reads that key alone.
- The plans per scenario are recorded in `docs/benchmarks/property-index.md`.

### The point column

- `location` holds x = longitude, y = latitude as planar coordinates (SRID 0). At the size of a
  city a polygon on a plane selects the same properties as one on the globe.
- `IndexTable::write()` appends `POINT(lng, lat)` to every row from the same values that go to the
  `lng` and `lat` columns, so the two writers (synchronization and rebuild) cannot store different
  points. `RowBuilder` returns plain scalars and no point.
- A property without coordinates gets the point (0, 0): a spatial key does not accept `NULL`, and
  (0, 0) is far from any area over Kyiv.
- `IndexTable::point_type( string $server_info, string $version ): string` chooses the declaration:
  `POINT NOT NULL SRID 0` when the server description does not contain `MariaDB` and the version is
  8.0 or higher, otherwise `POINT NOT NULL`. MySQL 8 uses a spatial key only on a column with an
  SRID attribute; MariaDB and MySQL 5.7 reject the attribute.

### Search text

Built by `SearchText` in `src/Search/SearchText.php`. A search phrase must pass through the same
`SearchText::normalize()` (interface for 0102).

- `normalize()`: lower case; the apostrophe look-alikes U+0027, U+0060, U+2019, U+2018, U+00B4 and
  U+02BB become U+02BC; every run of white space and underscores becomes one space; trimmed.
  U+02BC counts as a letter for InnoDB FULLTEXT, the others would split a Ukrainian word in two.
  InnoDB takes the underscore for a letter, so it becomes a space.
- `for_property( title, address, district )`: the normalized title, then a space and the
  normalized address unless the address is empty or the title already contains it as whole words
  (bounded by anything that is not a letter, a mark or a digit).
- `for_district( name, other_names )`: `" | "` followed by the district name and, after a comma,
  the term meta `mbre_other_names`; HTML entities are decoded, `|` inside a name becomes a space,
  both parts are normalized. Cut to 120 characters. Empty when the property has no district.
- The title and address part is cut to 255 minus the length of the district part, so a long title
  can cut the address off but never the district.
- The description is not part of the text (decision of 2026-12-08). District names were added on
  2026-12-24 after the owner's audit: visitors type the colloquial name of a district.
- Words shorter than three characters are not in an InnoDB FULLTEXT index; 0102 checks them with a
  separate condition.

### Which properties have a row

`Property::is_public()` in `src/PostTypes/Property.php` (owned by
[0002](0002-property-data-model.md)): post type `mbre_property`, status `publish`, empty
`post_password`. In SQL the same rule is `Property::public_sql()`
(`LENGTH(post_password) = 0`). Drafts, scheduled, private and trashed properties and properties
with a password have no row. A property that gets a password loses its row; removing the password
brings it back. Reason: a password hides the price and the address, so a search must not find the
property by them.

### How a row is built

`RowBuilder` in `src/Search/RowBuilder.php`:
`build( WP_Post $post ): ?array` (null for a property that is not public) and
`build_many( int[] $post_ids ): array` (rows of the public ones; throws when data cannot be read).

- **Type and agency**: the term with the lowest `term_id` (`PropertyTerms::main()`).
- **District**: the second level of `mbre_location` (a child of a city). A location of the third
  level or deeper belongs to its second-level ancestor. Of several districts the lowest ID wins. A
  property with only a city has `district_id = 0` (`PropertyTerms::main_district_id()`).
- **Numbers**: every meta value passes `MetaKey::sanitize()` again, so a value written past the
  registered meta cannot overflow a column: price 0 to 1,000,000,000, area 0 to 100,000, rooms 0
  to 100, floor and floors 0 to 200, latitude -90 to 90, longitude -180 to 180.
- **`published_at`** is `post_date_gmt`.
- **Never zeros by mistake.** `build_many()` loads posts, meta, term relationships, terms, the
  parents of the locations and the term meta of the districts with one call each and checks
  `$wpdb->last_error` after each (after `$wpdb->flush()`). On a failure it deletes the cached
  posts, meta and relationships of the batch, resets the terms cache marker and throws a
  `RuntimeException`. WordPress itself would treat the failed read as "no data", and the row would
  get price 0 and no terms. Cache additions suspended by an import are allowed for the duration of
  the call.

### Language

`IndexLanguage` in `src/Search/IndexLanguage.php` names the language of a row and of a search by
one rule (see [0003](0003-languages-and-translations.md)):

1. the Polylang language of the post (`pll_get_post_language()`);
2. else the Polylang default language;
3. else, without Polylang, the site language from the option `WPLANG` (site option as fallback,
   `en_US` when empty), not the locale of `switch_to_locale()`;
4. the first two characters of that value are stored.

- A Polylang code longer than two letters triggers `_doing_it_wrong()` once per object: `pt-br` and
  `pt-pt` would become one language.
- When Polylang has a default language in its settings but returns an empty language list (a failed
  read that Polylang keeps until the end of the process), `of_property()` throws
  `LanguagesLostException`: every property would otherwise get the default language.
- Other methods used outside this module: `current()`, `requested( mixed $language )`,
  `locale( string $language )`, `is_list_lost()`.

### Options, transient and tables

| Name | Kind | Value | Owner |
| --- | --- | --- | --- |
| `mbre_index_schema_version` | option | version of the table in place (int) | `IndexSchema::VERSION_OPTION` |
| `mbre_index_checked_at` | option | Unix time of the last check that the table exists | `IndexSchema::CHECKED_OPTION` |
| `mbre_index_error` | transient, 5 minutes | text of the last failure to create the table | `IndexSchema::ERROR_TRANSIENT` |
| `mbre_index_filled` | option, autoloaded | 1 after a finished rebuild, 0 for a new table | `IndexState::FILLED_OPTION` |
| `mbre_index_incomplete` | option | `{reason: string, since: float, has_given_up: bool}`; absent while the index is complete | `IndexState::OPTION` |
| `mbre_index_skipped` | option, not autoloaded | IDs the last rebuild could not index | `IndexState::SKIPPED_OPTION` |
| `mbre_index_rebuild` | option, not autoloaded | the running rebuild (see "Full rebuild") | `IndexRebuilder::RUN_OPTION` |
| `mbre_index_rebuilt_at` | option, not autoloaded | Unix time of the last finished rebuild | `IndexRebuilder::REBUILT_OPTION` |
| `{prefix}mbre_property_index_build` | table | the table a running rebuild fills | `IndexTable::build_name()` |
| `{prefix}mbre_property_index_old` | table | the old table during the swap, dropped at once | `IndexTable::swap()` |

- `reason` is at most 500 characters with invalid UTF-8 removed: WordPress refuses to save invalid
  UTF-8, and the problem would be lost.
- `uninstall.php` drops the three tables, deletes every option above and the transient, and
  unschedules the cron hook. It waits up to 30 seconds for the table lock and works without
  `vendor/`. On Multisite only the current site is cleaned. Properties, terms and meta stay.

---

## Server-side contract

All services are created in `boot()` of `mb-real-estate.php` on `plugins_loaded` and implement
`Contracts\Service::register()`.

### Schema version and migration

`IndexSchema` in `src/Search/IndexSchema.php`. `IndexSchema::VERSION` is 5 and must be raised with
every change to `IndexTable::create()` or to the row rules. History of the versions: 2 new row
rules (no password-protected properties, address not repeated), 3 the key set with `is_sold`,
4 district names in the text, 5 the point and the spatial key.

`maybe_upgrade()` runs on `init` with priority 20, except while WordPress is installing:

1. Stored version equals the code and the table was checked less than 5 minutes ago: return
   without a query. This is the usual request.
2. A failure to create the table is remembered (`mbre_index_error`): return, so requests do not
   retry for 5 minutes.
3. `ensure()`: the table exists with the current version: store the check time. `SHOW TABLES`
   failed (the database does not answer): change nothing; a good table must not be replaced.
   Otherwise take the table lock without waiting, look again and recreate.
4. Recreate: set the state "not filled" first; if that cannot be saved, stop with the error "The
   state of the index cannot be saved." and keep the old table. Then drop the live table and the
   build table, delete `mbre_index_rebuild`, create the table, store the version and fire
   `mbre_index_recreated`.
5. The table is in place and the index is complete: fire `mbre_index_is_complete`.
6. The table is in place and the index is not complete: delete every row whose property is not
   public any more (`IndexTable::delete_all_unpublished()`: a plain `SELECT` finds the rows, then
   one `DELETE` joined with the posts removes them), then fire `mbre_index_needs_rebuild`.

So a version change and a missing table (for example after a database restore) end the same way:
an empty table of the current version with the state "not filled", and a planned fill. A missing
table is noticed within 5 minutes; a version change on the next request. A damaged
`mbre_index_incomplete` option does not drop the table: it reads as the problem "Unknown
problem.", so a repair follows.

Activation and deactivation (`activate()`, `deactivate()` in `mb-real-estate.php`):

- First activation: no table yet; the first request creates it and plans the fill.
- Every later activation: delete `mbre_index_checked_at`; discard a running rebuild (waits up to
  5 seconds for the lock); store the problem "The plugin was not active: changes made meanwhile
  are missing."; schedule `mbre_fill_index` with attempt 1 at once. The old rows keep answering.
- Deactivation unschedules `mbre_fill_index`. The table and the options stay.

### Synchronization

`IndexSync` in `src/Search/IndexSync.php`. Hooks only mark a property as changed; the row is
written once at the end of the request (decision of 2026-12-08: the block editor saves meta and
terms after `save_post`, so a row built in that hook would be stale).

| Hook | Marks the property when |
| --- | --- |
| `save_post_mbre_property` | always |
| `rest_after_insert_mbre_property` | always |
| `added_post_meta`, `updated_post_meta`, `deleted_post_meta` | the key starts with `mbre_` and the post is a property |
| `set_object_terms` | the taxonomy is `mbre_property_type`, `mbre_location`, `mbre_agency` or `language` (Polylang) and the object is a property |
| `deleted_term_relationships` | the same taxonomies; covers `wp_delete_term()` and `wp_remove_object_terms()` |
| `transition_post_status` | the post is a property |
| `deleted_post` | the post is a property |
| `shutdown`, priority `PHP_INT_MAX` | `flush()` writes the rows |

`LocationSync` in `src/Search/LocationSync.php` follows changes of the location tree, on which the
district of a property depends:

| Hook | Remembers the location when |
| --- | --- |
| `clean_term_cache` | the taxonomy is `mbre_location` and the third argument is true (false follows a count update on every save) |
| `added_term_meta`, `updated_term_meta`, `deleted_term_meta` | the key is `mbre_other_names` |
| `shutdown`, priority `PHP_INT_MAX - 1` | `flush()` finds the properties and passes them to `IndexSync::mark()` |

`LocationSync::flush()` compares rows with the present tree: for the changed locations and those
below them it selects the rows whose `district_id` differs from the present district or whose
`search_text` does not end with its present names. More than 5000 such properties, or a failed
read, mark the index as not complete instead ("A change of the locations concerns more than 5000
properties."). A change of the locations while a rebuild is running always marks the index as not
complete ("The locations have changed during a rebuild."): the new table may get rows from the old
tree.

The flush (`IndexSync::flush()`):

- **Dirty set** per site ID: `array<site_id, array<post_id, true>>`. When a site has 300 changed
  properties and another one arrives, the 300 are written at once, so a killed bulk process loses
  one batch per site at most.
- **Multisite**: a property marked after `switch_to_blog()` belongs to that site. At `shutdown`
  the flush switches to every other site with changes and writes to the table of that site.
- **Write**: one multi-row `REPLACE` per batch into the live table, and first into the build table
  when one exists. Properties without a row (not public, deleted) are deleted from both.
- **Failed read**: the whole batch is read a second time. After a second failure every property is
  built alone, so one broken property does not keep back the others. Any `Throwable` counts, also
  the `Error` WordPress throws when it cannot read a term.
- **Failed write**: a failed multi-row statement is repeated row by row; a failed delete once.
- **A property that could not be built keeps its old row**, unless it is not public any more: that
  row is deleted with one statement that reads the posts itself
  (`IndexTable::delete_unpublished()`). A missing post counts as failed.
- **An error in the build table does not spare the live table.** A failure there counts only if
  the build table still exists afterwards (the rebuild may be renaming it at that moment).
- **A save is never stopped.** Every error is caught inside the flush.
- **Report**: when at least one property could not be updated, the PHP error log gets the causes
  (class, message, file and line, each once) and `not updated: <IDs>`, and the index is marked as
  not complete with "Some changed properties could not be updated. Their IDs are in the PHP error
  log." plus `Cause: <message>`.

Log lines start with `MB Real Estate index, ` and, on Multisite, `site <ID>, `. The error log is
the only place that names the failed IDs; the stored problem (`mbre_index_incomplete`) holds the
last reason and its time.

### Full rebuild

`IndexRebuilder` in `src/Search/IndexRebuilder.php`.

| Method | Contract |
| --- | --- |
| `run( ?callable $tick = null, bool $force = false ): RebuildProgress` | start and all steps in one process; discards its rebuild on any error and rethrows |
| `start( bool $force = false, bool $is_background = false ): RebuildProgress` | throws `RebuildRunningException` when a rebuild that is not in the background and not abandoned is running, unless forced |
| `step( string $token ): RebuildProgress` | one batch; throws `RebuildReplacedException` when the stored token differs (finished, removed or replaced) |
| `discard( string $token ): bool` | removes this rebuild and its table; false when the lock is held (5 s) or the database fails |
| `discard_abandoned(): void` | removes an abandoned rebuild or a build table without a rebuild |
| `progress(): ?RebuildProgress` | null without a rebuild or when its state cannot be read |
| `is_running(): bool` | throws when the state cannot be read |
| `rebuilt_timestamp(): int` | 0 when there was none; read past the option cache |

`RebuildProgress` (`src/Search/RebuildProgress.php`): `token` (UUID v4), `started`, `processed`,
`total`, `is_background`, `is_abandoned`, `is_done`, `skipped` (IDs).

- **State**: the option `mbre_index_rebuild` holds `token`, `started`, `updated`, `is_background`,
  `is_direct`, `last_id`, `processed`, `total`, `skipped`. Every batch may run in another request.
  It is read past the option cache, and a failed read is a failure, not "no rebuild".
- **Lock**: every change of the tables holds the MySQL named lock
  `mbre_index_<md5( DB_NAME . '.' . table name )>` (`IndexTable::lock()`). A start and a step wait
  up to 30 seconds for it, then fail with "Another process is changing the index."; `discard()`
  waits 5 seconds; `discard_abandoned()` and the schema check of a request do not wait.
- **Batches**: 300 properties, read by ID with `ID > last_id ORDER BY ID LIMIT 300` (no `OFFSET`).
  The query takes every published property, also those with a password, so that their old rows
  are deleted. A failed query throws "The next properties cannot be read."; it is never taken for
  the end of the catalog.
- **Shadow table**: rows go to `..._build`, created at the start with the current schema. The last
  step (a batch shorter than 300) swaps with one statement:
  `RENAME TABLE live TO old, build TO live`, then drops `old`. Without a live table the build
  table is just renamed.
- **Direct fill**: when the index was never filled and the live table is known to be empty, the
  rebuild writes into the live table and needs no swap. A table that cannot be read is not empty.
- **Rows written meanwhile win**: a batch is written with
  `INSERT ... ON DUPLICATE KEY UPDATE post_id = post_id`, so a row that the synchronization wrote
  since the start stays. After each batch the rows of its properties that are not public any more
  are deleted.
- **A property that cannot be indexed** does not stop the rebuild. When a batch cannot be built
  for another reason than a failed read, or cannot be written, its properties are built and
  written one by one. One is left out when building it throws, or when its row is rejected while
  another new row of the batch is written. At most 10 per rebuild; each is logged as
  `property <ID> could not be indexed: <cause>`.
- **The rebuild fails and the old index stays** when: data cannot be read (`$wpdb->last_error` is
  set, or `LanguagesLostException`); a batch gets no new row written; more than 10 properties
  fail; no property at all could be indexed; the build table is lost; the position or the list of
  properties left out cannot be saved; the swap fails.
- **The rebuild fails with the new index already in place** when only its end state cannot be
  saved ("The index is rebuilt, but its state cannot be saved."). `mbre_index_rebuilt` does not
  fire then, so planned cron runs stay and try again.
- **End** (`finish()`): delete all rows of properties that are not public any more; save the list
  of properties left out (old and new IDs) before the swap; swap; delete `mbre_index_rebuild`;
  store the schema version; save the new list; `IndexState::mark_complete()`; store
  `mbre_index_rebuilt_at`; fire `mbre_index_rebuilt`.
- **Abandoned**: a rebuild without a step for 5 minutes (`IndexRebuilder::ABANDONED_AFTER`). The
  next start replaces it. Beside a complete index the 5-minute check removes it with its table,
  because every save would be written to that table too.
- **Memory**: `BatchMemory::release()` empties the runtime object cache at the start and after
  each batch; the start must not use locations read before another process moved them.

### Background fill and repair

`BackgroundFill` in `src/Search/BackgroundFill.php`.

| Trigger | Reaction |
| --- | --- |
| `mbre_index_recreated` | schedule `mbre_fill_index` (attempt 1) at once; under WP-CLI also run a full rebuild at `shutdown` of the same process |
| `mbre_index_needs_rebuild` | schedule attempt 1 at once unless a run is planned, a foreign rebuild is running, or the index is filled and the last rebuild ended less than an hour ago |
| `mbre_index_is_complete` | `IndexRebuilder::discard_abandoned()` |
| `mbre_index_rebuilt` | unschedule every `mbre_fill_index` event |
| cron hook `mbre_fill_index( int $attempt )` | continue the rebuild for up to 20 seconds |

- One cron run starts or continues a background rebuild, plans the next run 60 seconds later with
  the same attempt number, and steps until 20 seconds have passed or the index is in place.
- Before the work a run plans its successor as if it failed, so a killed process is followed up.
- A failed run plans attempt + 1 after 60 seconds. After attempt 5
  (`BackgroundFill::MAX_ATTEMPTS`) the rebuild is discarded, the problem
  "The background filling gave up: <message>" is stored (`has_given_up = true`) and attempt 1 is
  planned an hour later, with five new attempts, from the beginning.
- A run gives way to a rebuild that is not in the background and not abandoned: it looks again 60
  seconds later. "Gave up" is not stored next to a foreign rebuild; the run looks again 5 minutes
  later.
- `RebuildReplacedException` is no failure: another process finished or replaced the rebuild.
- A failure is logged as `MB Real Estate index, not rebuilt: <message> (<class> in <file>:<line>)`.
- Under WP-CLI a failed fill prints a warning with the advice to run `wp mbre index rebuild`; the
  cron runs stay planned.
- With `DISABLE_WP_CRON` this works as long as a system cron triggers WP-Cron. A site where
  nothing triggers cron needs a manual rebuild (0101).

### State model

`IndexState` in `src/Search/IndexState.php` is the single answer to "may the search rely on the
index". Two facts are stored apart on purpose: whether the table was ever filled
(`mbre_index_filled`) and the last problem (`mbre_index_incomplete`). A failed write reports a
problem without knowing what else is stored, so it must not be able to overwrite "not filled".

| Method | Meaning |
| --- | --- |
| `is_filled(): bool` | the table holds the whole catalog, possibly with outdated rows |
| `is_complete(): bool` | no problem is stored |
| `problem(): ?string` | the reason, null when complete; "Unknown problem." for a damaged option |
| `problem_timestamp(): ?int` | time of the last problem |
| `has_given_up(): bool` | the background rebuild gave up, also when a later problem replaced the text |
| `mark_not_filled()` | new table: problem `IndexState::NOT_FILLED`, flag 0 |
| `mark_incomplete( string $reason )` | store a problem; a filled table keeps answering |
| `mark_complete( float $rebuild_started ): bool` | flag 1; delete the problem only if it is not newer than the start of the rebuild |
| `skipped(): int[]`, `save_skipped( int[] )` | properties the last rebuild left out |

Guards that a partly filled index is never served:

- `is_filled()` is false whenever the problem is `NOT_FILLED`, whatever the flag says; a flag of 0
  without a stored problem is reported as `NOT_FILLED`. So `is_complete()` is never true for an
  index that is not filled.
- Only a finished rebuild sets the flag to 1. The flag is set to 0 before a table is dropped, and
  the table is not replaced when the flag cannot be saved.
- `mark_complete()` removes the problem with a compare-and-delete on the stored value, so a problem
  reported while the rebuild was ending survives and causes another repair. In that case only
  `has_given_up` is cleared.
- A site updated from a version without the flag gets it once from the stored problem
  (`save_missing_flag()`).

The states other modules and 0101 see:

| State | Condition | Search (0102) | What happens next |
| --- | --- | --- | --- |
| Unknown | `IndexTable::exists()` returns null | follows the stored flag | nothing is dropped or created |
| Not available | no table, or `is_filled()` is false | refuses to answer | fill at once (WP-CLI) or by cron |
| Outdated rows | filled, `is_complete()` is false | answers, `SearchResult::is_complete` is false | repair within about an hour; hidden properties leave at each 5-minute check |
| Properties left out | complete, some of `skipped()` still have no row | answers | none: saving the corrected property adds its row |
| Complete | complete, nothing left out | answers | none |

`IndexStatus::collect()` in `src/Search/IndexStatus.php` is the shared status for operator
surfaces. It counts all properties and all rows, so it is for an administrator, never for a page
of the site. Null stands for what does not exist or cannot be read.

| Key | Type | Meaning |
| --- | --- | --- |
| `schema_version`, `expected_schema_version` | int | stored and code version |
| `published` | int or null | public properties (`IndexTable::expected_count()`) |
| `has_table` | bool or null | null when the database does not answer |
| `rows` | int or null | null without a table or when the count fails |
| `is_matching` | bool or null | `rows === published`; false without a table; null when a number is unknown |
| `is_filled`, `is_complete` | bool | from `IndexState`; `is_complete` is false when not filled |
| `running` | object or null | `processed`, `total`, `is_background`, `is_abandoned` |
| `rebuilt_timestamp`, `last_rebuild` | int or null, string or null | Unix time and `Y-m-d H:i:s UTC` |
| `problem_timestamp`, `last_problem` | int or null, string or null | the same for the last problem |
| `problems` | string[] | technical messages in English |

`problems` holds, in this order: the table creation error, the stored problem,
`IndexStatus::skipped_text()` for properties left out, a failed count, and
`IndexStatus::NOT_MATCHING` ("The index does not match the published properties without a
password.", with " A rebuild is running." when one is). The mismatch is not reported when the
missing rows are exactly the properties left out.

### Read interface for other modules

- `PropertySearch` (`src/Search/PropertySearch.php`, spec 0102) is the only class that answers
  searches from the table: `search()` and `count_by_agency()`. Both return null when
  `IndexState::is_filled()` is false.
- `IndexLanguage` gives callers the `lang` value to search with.
- `SearchText::normalize()` must be applied to a search phrase.
- `RowBuilder::build()` is also used by `Grid\SimilarProperties` to compare a property by the
  values the index stores.
- `IndexTable` reads for this module and for 0101 only: `exists()`, `count()`, `is_empty()`,
  `expected_count()`, `missing( int[] )`. `LocationSync` reads `district_id` and `search_text`.

---

## Extensibility

Actions fired by this module. All are plain `do_action()` calls used inside the plugin; only
`mbre_index_rebuilt` is named in the plan as a public hook.

| Action | Arguments | When |
| --- | --- | --- |
| `mbre_index_rebuilt` | `int $rows`, `float $seconds` | a rebuilt index is in place and its state is saved |
| `mbre_index_recreated` | none | the table was created again, empty |
| `mbre_index_needs_rebuild` | none | 5-minute check: table in place, index not complete |
| `mbre_index_is_complete` | none | 5-minute check: table in place, index complete |

Cron hook: `mbre_fill_index` with one argument, the attempt number (1 to 5). Constructor
parameters, not filters, set the batch size (300), the cron time slice (20 s) and the location
limit (5000).

---

## Performance considerations

Budgets named in `docs/benchmarks/property-index.md`: 20 ms in the database for a search (count
plus a page of 12 IDs), 5 ms for the index share of a save.

Measured numbers (development machine, warm cache, MariaDB 10.11; not a server):

| What | Volume | Result |
| --- | --- | --- |
| Search scenarios, median | 97,063 public properties, 194,126 rows | 0.3 to 13.4 ms; 14 of 15 under 20 ms |
| A word that most addresses contain | same | 155 ms (the one miss) |
| Index share of a save, median (p95) | same | 0.33 ms (0.47 ms) |
| Full rebuild with `wp mbre index rebuild` | same | 9.7 to 9.9 s with fresh table statistics, about 24 s with stale ones |
| Counting the public properties | same | 94 ms median |
| Keys | same | 45 MB |
| Scaling run, index rebuilt | 10,000 / 50,000 / 100,000 | 1.5 s / 10.8 s / 37.8 s; table 9 / 40 / 75 MB |
| Rare filter combination (house, district, 3 rooms, to 100,000) | 100,000 | 80 ms, no better than `WP_Query` (74 ms) |
| Polygon search, count and pages | 19,396 rows | all scenarios under 20 ms |

- The usual request costs no query: the version, the flag and the problem are autoloaded options.
- The 5-minute check costs one `SHOW TABLES` and one option write; on an incomplete index also one
  `SELECT` joined with the posts.
- Rebuild time depends on the optimizer statistics of the core term tables. `wp mbre generate`
  runs `ANALYZE TABLE` on `posts`, `postmeta`, `term_relationships` and `term_taxonomy` when it
  finishes (approved on 2026-12-11, see [0103](0103-demo-data-generator.md)). The index table
  itself is not analyzed.
- With a persistent object cache a rebuild loads every public property into it, so the cache needs
  an eviction policy. The cache groups are not made non-persistent during a rebuild.

---

## Security considerations

- Every statement goes through `$wpdb->prepare()`; the index table names use `%i`. The only
  interpolated parts are the point type, the charset clause, core table names from `$wpdb`, the
  already prepared condition of `Property::public_sql()` and lists of `%d` placeholders.
- The table holds only what a visitor may see: properties with a password have no row.
- Stored problems and log lines may contain database error text. They are shown only to users
  with `manage_options` (0101).
- No request input reaches this module directly: it reacts to WordPress hooks and is driven by
  0101, which checks capabilities.

---

## Known limits and open decisions

Differences from the approved design (design of 2026-12-08, changes of 2026-12-09):

- The design says a version change drops, creates and rebuilds the table. The code defers the
  rebuild to the end of the WP-CLI process or to WP-Cron; until then the search refuses. Accepted
  by the owner on 2026-12-11.
- The design lists three taxonomies for the synchronization. The code also follows the Polylang
  taxonomy `language` (#125), the location tree and the term meta `mbre_other_names` (#154, #171).
- The design limits the text to title and address. District names were added on 2026-12-24.
- The design expects map markers to be read straight from `lat`, `lng` and `price` through the key
  `map`. On `main` no query of the plugin reads `lat`, `lng` or `floors_total`, and nothing uses
  the key `map` except `bin/benchmark-index.php`: the map takes its data from the search route
  (0102). The columns and the key stay by decision of 2026-12-27. Open decision: keep the key for
  a future marker query or drop it with the next schema version (it costs space and write time).
- The design names a single `ST_Contains`. The search uses `ST_Intersects`, which treats a point
  on the border the same on MariaDB and MySQL 8 (0102).
- `docs/benchmarks/property-index.md` attributes the 20 ms and 5 ms budgets to the plan;
  `docs/project-plan.md` does not state them.

Accepted limits:

- **Stale rows the hooks cannot see**: `set_post_type()`, `delete_post_meta_by_key()`, direct SQL,
  imports that skip the WordPress API or change locations under
  `wp_suspend_cache_invalidation()`, two concurrent saves of one property (the request that read
  first may write last), the last batch of a killed process. Repair: a rebuild.
- **Repair delay**: a row that could not be written may stay outdated for an hour, plus up to 5
  minutes until the check and the wait for cron; longer while repairs fail. A hidden property
  whose row could not be deleted may stay in the search for up to 5 minutes. All of it needs
  visits to the site or a system cron.
- If the mark "not complete" cannot be saved either, nothing starts a repair; only the log tells.
- A rejected row that is alone in its batch still stops the rebuild: nothing proves that the
  database works. If the database stops taking rows in the middle of a one-by-one pass, up to 10
  correct properties may be left out; they are named in the status.
- A rebuild during which a later step fails after a row was left out fails again at once and
  succeeds about an hour later (#152).
- A property with a city and a district, or with two districts, is written again when the location
  that is not in its row changes; the row is right, the work is extra.
- Every activation after the first one rebuilds the whole index, also one second after the
  deactivation: nothing tells what changed (#151).
- A lost database connection at the end of a request can return `false` with an empty error text;
  the read check does not see it (#105).
- With Redis or Memcached two requests that change options at the same time may bring an old flag
  back for a while; `wp cache flush` resolves it.
- A common word alone and rare filter combinations miss the 20 ms budget (see the table above);
  the key choice by the number of matches is on the roadmap.
- The sold flag is stored, but nothing can ask for sold properties: every query has `is_sold = 0`.

Decisions taken during implementation, not confirmed by the owner:

- Repair by a full rebuild at most once an hour instead of a queue of failed IDs (#117).
- At most 10 properties left out per rebuild, and only when another new row proves that the
  database works (#152).
- The limit of 5000 properties for a change of locations, from an estimate of 0.3 s and 70 MB
  (#154).

Never verified:

- A real database failure, really parallel processes and a persistent object cache: tests replace
  single queries and imitate the other process inside one.
- A real Multisite network (only the PHPUnit suite `multisite`), network activation, and the
  Polylang language of a property on another site of a network.
- The time of the location check and of the cleanup of hidden rows on 100 thousand rows.
- The budgets on a server: every number comes from a development machine.

---

## Acceptance criteria

PHPUnit paths are relative to `web/app/plugins/mb-real-estate/`.

- [x] The table has exactly the columns, types and keys of schema version 5, engine InnoDB and
  an ASCII `lang` column (tests/Integration/Search/IndexSchemaTest.php)
- [x] `location` is declared with `SRID 0` on MySQL 8.0 and later and without it on MariaDB and
  MySQL 5.7; a row stores `POINT(lng, lat)`, and (0, 0) for a property without coordinates
  (tests/Integration/Search/IndexPointTest.php)
- [x] A stored version other than `IndexSchema::VERSION` drops, recreates and refills the table
  (tests/Integration/Search/IndexSchemaTest.php)
- [x] A missing table is created again, a table that cannot be looked for is left alone, and a
  failed `CREATE TABLE` is not repeated before the error transient expires
  (tests/Integration/Search/IndexSchemaTest.php)
- [x] The usual request with a current, recently checked table makes no query for the index
  (tests/Integration/Search/BackgroundFillTest.php)
- [x] A row has the type, district, agency, numbers, sold flag, GMT date and text of its property
  and zeros for missing values; of several terms the lowest ID wins, and a third-level location
  gives its second-level district (tests/Integration/Search/RowBuilderTest.php)
- [x] Only published properties without a password have a row
  (tests/Integration/Search/RowBuilderTest.php, tests/Integration/Search/IndexRebuilderTest.php)
- [x] A failed read of posts, meta, terms or location parents gives no rows instead of zeros
  (tests/Integration/Search/RowBuilderTest.php)
- [x] The text is lower case with unified apostrophes, does not repeat an address the title
  contains, ends with the district names and fits 255 characters
  (tests/Unit/Search/SearchTextTest.php)
- [x] The language of a row comes from Polylang, else from the site language, and no row is
  written when Polylang cannot read its languages
  (tests/Integration/Search/IndexLanguageTest.php, tests/Polylang/LanguagesTest.php)
- [x] A block editor save where meta and terms arrive after `save_post` gives exactly one write at
  the end of the request (tests/Integration/Search/IndexSyncTest.php)
- [x] Each listened hook is needed, and a row follows the status, the password and the Polylang
  language of its property (tests/Integration/Search/IndexSyncTest.php)
- [x] Bulk changes are written every full batch (tests/Integration/Search/IndexSyncTest.php)
- [x] A read that fails twice keeps the old row, removes hidden properties, logs the IDs and marks
  the index as not complete, and the save is not stopped
  (tests/Integration/Search/IndexSyncTest.php)
- [x] A moved or deleted location and new district names rewrite the rows of the properties below
  it, and a change above the limit is left to the repair
  (tests/Integration/Search/LocationSyncTest.php)
- [x] On Multisite a changed property is written to the table of its own site
  (tests/Multisite/IndexSyncTest.php)
- [x] A rebuild keeps the old rows searchable until the last batch, then swaps the tables, and
  changes saved meanwhile are in the new index (tests/Integration/Search/IndexRebuilderTest.php)
- [x] Only one rebuild runs; an abandoned one is replaced
  (tests/Integration/Search/IndexRebuilderTest.php)
- [x] A failed read of the next properties stops the rebuild instead of ending it
  (tests/Integration/Search/IndexRebuilderTest.php)
- [x] A property that cannot be built or whose row is rejected is left out, at most 10 per rebuild,
  and an index without any property is a failure (tests/Integration/Search/IndexRebuilderTest.php)
- [x] A recreated table is filled by cron in several runs, and by WP-CLI before the process ends;
  after five failed runs the filling gives up and starts again an hour later
  (tests/Integration/Search/BackgroundFillTest.php)
- [x] The search refuses after the filling gave up and after a failed write during the filling
  (tests/Integration/Search/BackgroundFillTest.php, tests/Integration/Search/IndexStateTest.php)
- [x] A failed write is repaired by a planned rebuild, not earlier than an hour after the last one,
  and a hidden property leaves at the next check (tests/Integration/Search/BackgroundFillTest.php)
- [x] A problem reported while a rebuild ends is not lost
  (tests/Integration/Search/IndexStateTest.php)
- [x] An activation after the first one marks the index as not complete, discards an interrupted
  rebuild and plans a new one; deactivation cancels the runs
  (tests/Integration/Search/BackgroundFillTest.php)
- [x] The status compares rows with public properties and explains a difference by properties left
  out (tests/Integration/Search/IndexStatusTest.php)
- [x] Deleting the plugin removes the tables, the options and the cron event and keeps the
  properties (tests/Integration/UninstallTest.php, tests/Unit/UninstallTest.php)
- [x] During the load test a background writer saves properties, checks that the index row of
  each has the new price and compares a checksum of the properties and the index afterwards
  (`tests/load/writer.php` and `tests/load/run.sh` in the repository root; CI job `k6`, not a
  required check)
- [ ] The search budget of 20 ms and the save budget of 5 ms hold on a server (no automated test;
  measured by hand on a development machine only)
- [ ] A network-wide table with `blog_id` (not implemented; stage 3)
