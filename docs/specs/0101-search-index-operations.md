# 0101 Search index operations

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #37, #45, #83, #105, #120, #127, #129, #130, #134, #138, #139, #142, #152;
  `docs/project-plan.md` (architecture paragraphs on the index rebuild and on the repeat of a
  failed write; week 3 day 3 for the WP-CLI command; week 5 day 3 for the admin page). The
  prototype in `docs/prototype/` has no screen for the admin page.
- Related:
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0007 Environments and deployment](0007-environments-and-deployment.md)

---

## Summary

The search index ([0100](0100-property-search-index.md)) fills and repairs itself, but an operator
has to be able to see its state and to rebuild it at once. This spec covers the four surfaces that
do it:

- WP-CLI: `wp mbre index rebuild` and `wp mbre index status`;
- REST: `GET /mbre/v1/index`, `POST /mbre/v1/index/rebuild`, `POST /mbre/v1/index/rebuild/step`;
- Site Health: the test "Property search index";
- the admin page "Tools > Property index", a React application that drives the REST routes.

All four are thin. They call the services of 0100 (`IndexRebuilder`, `IndexSchema`, `IndexStatus`,
`IndexState`) and add no rules of their own, so they cannot disagree about the state. Numbers come
from `IndexStatus::collect()`, words from `IndexHealth`.

Paths below are relative to `web/app/plugins/mb-real-estate/` unless they start with `tests/e2e/`
or `docs/`.

---

## Goals

- An administrator without shell access can see whether the search answers and rebuild the index
  from the browser, without WP-CLI and without WP-Cron.
- A deployment script can rebuild the index and read its state in a machine-readable form.
- Every surface tells the same state in the same words.
- A problem of the index reaches the administrator where they already look (Site Health), with the
  technical reason and its age.
- Only users with `manage_options` learn anything about the index or change it.
- A rebuild started here never interrupts the search: the old index answers until the last step.

## Non-goals

- No cancel action. A client may simply stop; the live index stays, and the unfinished rebuild
  counts as abandoned after 5 minutes.
- No polling of the state. Counting reads every property, so the page asks for the numbers only
  when it opens, on "Refresh" and after a rebuild.
- No row counting in Site Health.
- No settings: batch size, time slices and limits are constants in code.
- No network admin screen. On Multisite every surface works on the current site.
- `wp mbre generate` belongs to [0103](0103-demo-data-generator.md); the public search route to
  [0102](0102-property-search-api.md).

---

## User-facing behavior

What an administrator can do:

- Open Tools > Site Health and read whether the property search is available, outdated or fine.
- Open Tools > Property index and see the same text, the number of published properties, the
  number of rows in the index, the time of the last rebuild and, folded, the technical messages.
- Press "Rebuild". A progress bar moves while the browser sends short requests. The page must stay
  open until the end. The search works with the old index meanwhile, if there is one.
- If somebody else is rebuilding (WP-CLI or another window), the button is "Start over": it takes
  over, and the other rebuild ends with an error. A repair in the background gives way to the
  plain "Rebuild".
- Close the page in the middle: the rebuild stops and the live index stays as it was.

What an operator with a shell can do:

- `wp mbre index rebuild` rebuilds in one process with a progress bar and cancels the planned
  background runs.
- `wp mbre index status` prints versions, numbers, the last rebuild, the last problem and its age,
  a running rebuild and every problem as a warning; `--format=json` prints one JSON object.

On failure every surface shows a short message and the technical reason in English, and the PHP
error log gets the reason with the class, file and line of what was thrown.

---

## Server-side contract

### WP-CLI: `wp mbre index`

`Cli\IndexCommand` in `src/Cli/IndexCommand.php`, registered as `mbre index` by
`register_commands()` in `mb-real-estate.php`, only in a WP-CLI process.

#### `wp mbre index rebuild [--force]`

| Flag | Meaning |
| --- | --- |
| `--force` | take over from another rebuild that is still running |

1. `IndexSchema::ensure( 30 )`: create the table when it is missing or has another version,
   waiting up to 30 seconds for the table lock. On failure the command ends with the stored
   creation error or "The table of the index cannot be checked, or another process is changing
   it."
2. A progress bar "Rebuilding the index" with the number of public properties as its total.
3. `IndexRebuilder::run()`: start and every batch in this process.

| Outcome | Output | Exit status |
| --- | --- | --- |
| Rebuilt | `Success: Indexed <n> properties in <s> s, peak memory <m> MB.` | 0 |
| Rebuilt, some properties left out | before the success line: `Warning: Properties that could not be indexed: <IDs>. The reasons are in the PHP error log.` | 0 |
| Another rebuild is running | `Error: Another index rebuild is running. Use --force to take over.` | 1 |
| Any other `RuntimeException` | `Error: <message>`, for example "The next properties cannot be read." | 1 |
| An `Error` or another exception class | `Error: <message> (<class> in <file>:<line>)` | 1 |

On every error the progress bar is closed and the rebuild of this process is discarded, so the
next one can start at once. A command whose rebuild was taken over ends with "This index rebuild
is no longer running: it was finished or replaced."

#### `wp mbre index status [--format=<format>]`

| Flag | Values | Default |
| --- | --- | --- |
| `--format` | `list`, `json` | `list` |

Lines of the `list` format, in this order:

| Line | Values |
| --- | --- |
| `Schema version: <stored>, expected <code>` | integers |
| `Published properties without a password: <n>` | or `unknown` when they cannot be counted |
| `Index rows: <n>` | or `the table does not exist`, or `unknown` |
| `Filled: yes` | or `no, the search is unavailable` |
| `Last rebuild: <Y-m-d H:i:s> UTC` | or `never` |
| `Last problem: <Y-m-d H:i:s> UTC, <age> ago` | only when a problem with a time is stored |
| `Running rebuild: <processed> of <total>` | or `Abandoned rebuild: ...`; only with a rebuild |
| `Warning: <problem>` | one line per problem |

The `json` format is one object with exactly these keys: `schema_version`,
`expected_schema_version`, `published`, `has_table`, `rows`, `is_filled`, `is_complete`, `running`
(null or `processed`, `total`, `is_abandoned`), `last_rebuild`, `last_problem` (both
`Y-m-d H:i:s UTC` or null), `problems`. Their meaning is the one of `IndexStatus::collect()` in
0100; null stands for what does not exist or cannot be read.

- The command appends ` Run "wp mbre index rebuild".` to the problem "The index does not match the
  published properties without a password." when no rebuild is running. It gives no such advice
  when a number cannot be counted.
- The exit status is 0 also with problems: they are warnings.
- The command is not strictly read-only. Like any WP-CLI command right after a deployment with a
  new schema version, it creates the table and fills it before the process ends; the status shown
  is the one before the filling.

### REST: `mbre/v1/index`

`Rest\IndexController` in `src/Rest/IndexController.php` (extends `WP_REST_Controller`), routes
registered on `rest_api_init`.

Permission for all three routes: `check_permission()` returns `current_user_can( 'manage_options' )`.
A visitor gets 401 and any other user 403, both with the code `rest_forbidden` and no detail. With
a login cookie WordPress itself requires the REST nonce (action `wp_rest`, header `X-WP-Nonce`); a
cookie without it is a visitor (401). The plugin has no nonce check of its own.

#### `GET /wp-json/mbre/v1/index`

No parameters. Always 200 for an administrator. It counts all properties and all rows: do not call
it after every step. Schema title `mbre-index`.

| Field | Type | Meaning |
| --- | --- | --- |
| `summary.status` | `good`, `recommended` or `critical` | the Site Health status |
| `summary.label` | string | the Site Health label, translated, plain text |
| `summary.paragraphs` | string[] | the Site Health text without the WP-CLI advice, not escaped |
| `published` | integer or null | public properties; null when they cannot be counted |
| `rows` | integer or null | rows of the index; null without a table or when the count fails |
| `is_matching` | boolean or null | both numbers equal; false without a table; null when one is unknown |
| `last_rebuild` | string or null | RFC 3339 in UTC, such as `2026-12-22T21:05:00+00:00` |
| `running` | object or null | `processed`, `total`, `is_background`, `is_abandoned`; no token |
| `problems` | string[] | technical messages in English, empty when there are none |

The token of a running rebuild is not returned: a second page must ask to take over, not continue
it silently.

#### `POST /wp-json/mbre/v1/index/rebuild`

| Parameter | Type | Default | Meaning |
| --- | --- | --- | --- |
| `force` | boolean | `false` | take over from a rebuild that is still running |

Creates a missing table first (`IndexSchema::ensure( 5 )`, 5 seconds for the lock), then
`IndexRebuilder::start( force )`. The rebuild is not marked as a background one.

#### `POST /wp-json/mbre/v1/index/rebuild/step`

| Parameter | Type | Required | Meaning |
| --- | --- | --- | --- |
| `token` | string, format `uuid` | yes | the token from the start |

Runs batches for about 2 seconds (`IndexController::STEP_SECONDS`), at least one, and returns the
progress. The client repeats it until `is_done`. Nothing runs between two requests.

Response of both `POST` routes, status 200, schema title `mbre-index-rebuild`:

```json
{ "token": "<uuid>", "processed": 600, "total": 9698, "is_done": false }
```

Errors. The body is the usual WordPress error: `code`, `message` (translated, for the page) and
`data` with `status` and `details` (the technical message in English).

| HTTP | `code` | Route | When |
| --- | --- | --- | --- |
| 400 | `rest_invalid_param` | start, step | `force` is not a boolean; `token` is not a UUID |
| 400 | `rest_missing_callback_param` | step | no `token` |
| 401, 403 | `rest_forbidden` | all | not logged in; no `manage_options` |
| 409 | `mbre_index_rebuild_running` | start | `RebuildRunningException`: another rebuild that is not a background one and not abandoned runs, and `force` is false |
| 409 | `mbre_index_rebuild_replaced` | step | `RebuildReplacedException`: this rebuild was finished, removed or replaced |
| 500 | `mbre_index_rebuild_failed` | start, step | everything else, also a PHP `Error` |

- The answer follows the class of the exception; the controller does not guess from the progress.
- Before a 500 from a step the rebuild is discarded, so the next one can start at once. If it
  could not be discarded (the lock is held, or the database does not answer) it counts as running
  for up to 5 minutes, and only `force` starts sooner.
- Every 500 is written to the PHP error log as
  `MB Real Estate index, not rebuilt: <details> (<class> in <file>:<line>)`.
- A 500 from the last step can leave the new index in place, when only its state could not be
  saved. A client must read `GET /mbre/v1/index` again after any error.
- A repair in the background gives way to a rebuild started here without `force`. One from WP-CLI
  or another window does not: the answer is 409, and with `force` that one ends with an error.

### Site Health: test "Property search index"

`Search\IndexHealth` in `src/Search/IndexHealth.php` adds a direct test on the `site_status_tests`
filter:

| Property | Value |
| --- | --- |
| Test key | `mbre_property_index` (under `direct`) |
| Test label | "Property search index" |
| Badge | label "Property search", color `blue` |
| `actions` | empty |
| `description` | the paragraphs, each escaped with `esc_html()` inside `<p>` |

`check()` returns the Site Health result; `summary()` returns the same status, label and
paragraphs as plain texts without the WP-CLI advice (used by `GET /mbre/v1/index`). The first
matching row decides:

| Condition | Status | Label | What it tells the administrator |
| --- | --- | --- | --- |
| the database does not answer whether the table exists | `recommended` | "The property search index cannot be checked" | open the page again later; no advice to rebuild |
| no table, or the index was never filled | `critical` | "The property search is not available" | visitors cannot search; then one of the three sentences below; then the details |
| filled, a problem is stored | `recommended` | "Some properties in the search may be outdated" | the search works, some changes were not written; repaired within an hour if WP-Cron works, or the "keeps failing" sentence; then the details |
| complete, properties left out by the last rebuild still have no row | `recommended` | "Some properties are missing from the search" | the IDs; the reasons are in the PHP error log; save these properties again when the cause is removed |
| otherwise | `good` | "The property search index is up to date" | the search answers from an index of all published properties |

Second sentence of the critical state:

- the table cannot be created (`mbre_index_error` is set): "The index cannot be created and is
  tried again every few minutes. Check the database and the PHP error log.";
- the background rebuild gave up (`IndexState::has_given_up()`): "The automatic rebuild keeps
  failing and is tried again every hour. Check the database and the PHP error log.";
- otherwise: "It is filled automatically within a few minutes if WP-Cron works."

Details, in the critical and the outdated state:

- "Last problem, <age> ago: <message>", or "Last problem: <message>" when its time is not known.
  The table creation error comes before the stored problem and has no age.
- In Site Health only: `To rebuild the index at once, run "wp mbre index rebuild" in WP-CLI.`

All sentences are translatable (text domain `mb-real-estate`); the technical message stays in
English. The test does not count rows, so it can be `good` while the numbers differ; the admin page
and the status command show the difference.

Where problems are kept, so that none is lost (all owned by 0100):

| What | Where | Lifetime |
| --- | --- | --- |
| last problem, its time, "gave up" | option `mbre_index_incomplete` | until a rebuild that started after it ends well |
| "never filled" | option `mbre_index_filled` = 0 | until a rebuild ends well |
| table creation error | transient `mbre_index_error` | 5 minutes, renewed by each failed attempt |
| properties left out | option `mbre_index_skipped` | replaced by the next finished rebuild; shown only while they have no row |
| failed property IDs, causes with class, file and line | PHP error log, lines starting with `MB Real Estate index, ` | as the server keeps its log |

---

## Admin area/Editor contract

### Page

`Admin\IndexPage` in `src/Admin/IndexPage.php`.

| What | Value |
| --- | --- |
| Menu | Tools, title and menu title "Property index" (`add_management_page()`) |
| Capability | `manage_options` |
| Page slug | `mbre-property-index` (`IndexPage::SLUG`), URL `tools.php?page=mbre-property-index` |
| Script handle | `mbre-index-page` (`IndexPage::HANDLE`), in the footer |
| Script file | `build/admin/index-page.js`; dependencies and version from `build/admin/index-page.asset.php` |
| Style | the core handle `wp-components`; the page has no stylesheet of its own |
| Translations | `wp_set_script_translations()` with the domain `mb-real-estate` and the plugin's `languages/` |
| Mount element | `<div class="index_page__js"></div>` inside `<div class="wrap">` after the `<h1>` |

- The script and the style are enqueued only on the hook suffix `tools_page_mbre-property-index`.
- PHP passes no data to the script: no localized object and no inline script. Everything comes
  from the REST routes through `@wordpress/api-fetch`, which carries the REST root and nonce of
  WordPress.
- Without JavaScript a `<noscript>` text points to `wp mbre index rebuild`.
- When the build is missing, the page prints an error notice that tells to run `npm run build`,
  and enqueues nothing.

### Application

Sources in `admin/index-page/`, built with `@wordpress/scripts` (webpack entry
`admin/index-page`): `index.js` mounts the component, `index-page.js` is the component,
`numbers.js` the table, `rebuild.js` the request loop without React, `percent.js` and
`format-number.js` helpers.

State (three values, everything else is computed while rendering):

| State | Values |
| --- | --- |
| `status` | `null` while waiting for `GET /mbre/v1/index`, `false` when it failed, else the answer |
| `progress` | `null`, or the last answer of a rebuild started on this page |
| `error` | `null`, or the first error of the last action |

Derived values:

| Name | Rule |
| --- | --- |
| working | `progress` is set and not `is_done` |
| foreign rebuild | `status.running` exists and is not abandoned |
| forced | a foreign rebuild that is not a background one |
| different | `summary.status` is `good`, `is_matching` is `false`, no foreign rebuild |

What the page shows:

- an error notice with the message and, when `data.details` is a string, the technical reason;
- "The index is rebuilt." after a rebuild of this page;
- a spinner while `status` is `null`;
- the Site Health label and paragraphs as a notice (`good` success, `recommended` warning,
  `critical` error); when "different", instead a warning that the index and the site have
  different numbers of properties;
- a table: "Published properties", "Properties in the index", "Last rebuild" (site date format);
  "Could not be counted" for an unknown number, a dash without a table or without a rebuild;
- "Technical details", folded, with the list of `problems`;
- while working: a progress bar (percentage capped at 100, indeterminate without a total),
  "<processed> of <total> properties.", "Keep this page open until the end." and, unless the
  state is critical, that the search works with the old index;
- for a foreign rebuild: that the index is being repaired in the background, or that an unfinished
  rebuild was started in another window or in WP-CLI, with its count.

Actions:

| Control | Enabled | Effect |
| --- | --- | --- |
| "Rebuild" (primary); "Start over" when forced | not working and `status` loaded | `POST .../rebuild` with `force` = forced, then `POST .../rebuild/step` with the token until `is_done`; then `GET` again |
| "Refresh" (secondary) | not working and not loading | clears the three states and sends `GET` again |

Rules of the request loop (`rebuild.js`):

- One request at a time: each step waits for the answer to the last one.
- Three steps in a row without a higher `processed` end the rebuild with the client-side error
  code `mbre_index_rebuild_stalled`: the server answers 200 when it could not save its progress,
  and the loop would never end.
- The first error ends the loop. The page then reads the state again, because the new index may be
  in place all the same. The first error stays visible when that read fails too.
- Error texts: `mbre_index_rebuild_stalled` and `internal_server_error` (a fatal PHP error that
  WordPress answers in HTML) have texts of the page; any other code shows the `message` of the
  server. All texts are rendered as plain text, never as HTML.

Accessibility:

- Disabled buttons keep the focus (`accessibleWhenDisabled`), so the focus is not lost while a
  rebuild runs.
- Only the start ("The rebuild has started.", through `@wordpress/a11y` `speak()`), the end and an
  error are announced. The state notices are silent (`spokenMessage=""`): each announcement
  replaces the one before it and would cut off the result.
- The progress bar has the label "Rebuild of the index"; the table uses row headers.
- Numbers are grouped by the language of the admin (`document.documentElement.lang`).

---

## Security considerations

- One capability for everything: `manage_options`, checked by `add_management_page()` for the page
  and by `permission_callback` on every route. WP-CLI needs shell access.
- Cross-site request forgery: the routes change state only through `POST`, and a cookie session
  needs the REST nonce that WordPress checks before the permission callback.
- `details`, `problems` and the Site Health details may contain database error text. They are built
  after the permission check; answers with 401 and 403 carry only the status.
- Site Health escapes every paragraph. The page renders texts through React as text; a `details`
  value that is not a string (WordPress puts an object there for a wrong parameter) is not shown.
- The token of a rebuild is a random UUID and is given only to the client that started it. It is
  not a secret against administrators: `force` replaces any rebuild.
- A step is limited to about 2 seconds of batches, plus at most 30 seconds of waiting for the
  table lock; a start waits at most 5 seconds for the schema lock and 30 for the rebuild lock.

---

## Known limits and open decisions

Accepted limits:

- A start that waits too long for the lock while another rebuild runs answers 500, not 409 (#139).
- 409 for a step does not always mean another client: a client that repeats a step after its own
  500, or has lost the answer to its last step, gets it too.
- A browser tab that sleeps for more than 5 minutes and then continues may get 409: beside a
  complete index the regular check removes an abandoned rebuild.
- A client that stops in the middle leaves the build table until the next rebuild or, beside a
  complete index, until the regular check removes it.
- Site Health: when the schema version changes but the new state cannot be saved, the old table
  keeps answering and the test does not mention the error. A race can keep the "keeps failing"
  sentence until the next repair after a rebuild has already succeeded (#142).
- `wp mbre index status` can trigger the fill of a new table (see above).
- The JSON of the command and the REST answer are two shapes of the same status: the command has
  the versions, `has_table`, `is_filled` and `is_complete` and prints times as `Y-m-d H:i:s UTC`;
  REST has `summary` and `is_matching` and prints RFC 3339. Kept so that the output of the command
  did not change when the status was shared (#129).
- The time of `GET /mbre/v1/index` on a large catalog is not measured as a whole. Counting the
  public properties took 94 ms on 97 thousand; counting the rows was not measured. If both take
  noticeably longer than 0.5 s, the numbers should move to a separate request (#134).

Gaps and suspected defects:

- `IndexCommand::rebuild()` reads the flag with `isset( $assoc_args['force'] )`. WP-CLI passes
  `--no-force` as `force => false`, which is set, so `--no-force` would take over like `--force`.
  Not covered by a test.
- The code treats every `--format` value other than `json` as `list`; the two allowed values are
  declared only in the command synopsis.
- The plan counts the index page among the four pages of the product, but the prototype has no
  design for it. The page uses `@wordpress/components` as they are.

Never verified:

- A screen reader on the page.
- A rebuild of 50 or 100 thousand properties from a browser. The real rebuild in the browser test
  is one step; several steps with one token are proven only with stubbed answers.
- The exit status of the commands: the tests replace `WP_CLI` with a stub that records output and
  throws on `error()`.
- The Site Health screen in a browser by an automated test. The owner opened Site Health and the
  index page in the admin by hand on 2026-12-30 and found no defect.
- Really parallel clients (two browsers, or a browser and WP-CLI): the tests change the stored
  state between two calls of one process.

Decisions taken during implementation, not confirmed by the owner:

- No polling (#138): while a foreign rebuild runs, the page shows its count from the moment the
  page was opened until "Refresh" is pressed.
- No cancel action (#127): closing the page is the only way to stop, and the build table stays for
  a while.
- About two seconds of batches per step request (#127), from the measured 30 to 80 ms per batch.

---

## Acceptance criteria

PHPUnit and `node --test` paths are relative to `web/app/plugins/mb-real-estate/`; Playwright
paths are relative to the repository root.

- [x] `wp mbre index rebuild` creates a missing table, shows a progress bar with the number of
  public properties and ends with "Indexed <n> properties"
  (tests/Integration/Cli/IndexCommandTest.php)
- [x] While another rebuild runs, the command ends with an error that names `--force`, and the live
  index keeps its rows (tests/Integration/Cli/IndexCommandTest.php)
- [x] An error in code ends the command with the class and the place, closes the progress bar and
  leaves no rebuild behind (tests/Integration/Cli/IndexCommandTest.php)
- [x] The command stops with "The next properties cannot be read." and keeps the old index when a
  batch cannot be read (tests/Integration/Cli/IndexCommandTest.php)
- [x] Properties left out are named as a warning by `rebuild` and by `status`
  (tests/Integration/Cli/IndexCommandTest.php)
- [x] `wp mbre index status` prints the versions, both numbers, "Filled", the last rebuild, a
  running rebuild and every problem as a warning (tests/Integration/Cli/IndexCommandTest.php)
- [x] `--format=json` has exactly the documented keys, and `running` has `processed`, `total` and
  `is_abandoned` (tests/Integration/Cli/IndexCommandTest.php)
- [x] A failed count is "unknown" (null in JSON) and no reason to advise a rebuild, and the status
  shows the time of the last problem in UTC with its age
  (tests/Integration/Cli/IndexCommandTest.php)
- [x] The four commands `mbre generate`, `mbre index`, `mbre languages` and `mbre pages` are
  registered (tests/Integration/Cli/IndexCommandTest.php)
- [x] A visitor gets 401 and an editor 403 on all three routes, without details, and a running
  rebuild does not move (tests/Integration/Rest/IndexControllerTest.php)
- [x] A login cookie without the REST nonce gets 401
  (tests/Integration/Rest/IndexControllerTest.php)
- [x] `GET /mbre/v1/index` has exactly the fields of its published schema and is valid against it
  when the numbers differ, after a rebuild, during a rebuild and without a table
  (tests/Integration/Rest/IndexControllerTest.php)
- [x] `GET /mbre/v1/index` carries the Site Health summary and the stored problem of an index with
  outdated rows (tests/Integration/Rest/IndexControllerTest.php)
- [x] A rebuild over REST returns a token, keeps the old index until the last step and does
  several batches per step (tests/Integration/Rest/IndexControllerTest.php)
- [x] A running rebuild is replaced only with `force` (409 `mbre_index_rebuild_running`), its old
  token then gets 409 `mbre_index_rebuild_replaced`, and a background rebuild is replaced without
  `force` (tests/Integration/Rest/IndexControllerTest.php)
- [x] A failed read or write, an unreadable term, unreadable options, a lost build table and an
  unsaved end state answer 500 `mbre_index_rebuild_failed` with the reason in `data.details`, and
  the next rebuild can start (tests/Integration/Rest/IndexControllerTest.php)
- [x] Wrong parameters answer 400 with `rest_invalid_param` or `rest_missing_callback_param`
  (tests/Integration/Rest/IndexControllerTest.php)
- [x] The Site Health test is `good` for a complete index, `critical` without a table or for an
  unfilled one, and `recommended` for outdated rows, for properties left out and for an unknown
  state (tests/Integration/Search/IndexHealthTest.php)
- [x] Site Health names a repair that gave up, also after a later failed write, and a table that
  cannot be created with the database error (tests/Integration/Search/IndexHealthTest.php)
- [x] `IndexHealth::summary()` says the same as the test, without the WP-CLI advice and without
  HTML (tests/Integration/Search/IndexHealthTest.php)
- [x] The page "Property index" is in the Tools menu only for users with `manage_options`
  (tests/Integration/Admin/IndexPageTest.php)
- [x] The page prints the heading, the `index_page__js` element and a `<noscript>` text, or an
  error notice when the build is missing; the script `mbre-index-page` and the style
  `wp-components` load only on this page (tests/Integration/Admin/IndexPageTest.php)
- [x] The request loop sends the steps one after another with the token until `is_done`, sends
  `force` only on request, stops at the first error, and ends with `mbre_index_rebuild_stalled`
  after three steps without progress (admin/index-page/rebuild.test.js)
- [x] The percentage follows the processed properties, never exceeds 100 and is undefined without
  a total (admin/index-page/percent.test.js)
- [x] An administrator rebuilds the index from the page in a browser, the numbers match afterwards
  and the button keeps the focus (tests/e2e/index.spec.js)
- [x] "Start over" sends `force`, and an error with HTML in its details is shown as text
  (tests/e2e/index.spec.js)
- [x] The page never shows or announces an outdated state: old numbers and warnings disappear when
  a rebuild ends, and both buttons wait for the new state (tests/e2e/index.spec.js)
- [ ] The exit status of `wp mbre index rebuild` is 1 on an error and 0 on success (no automated
  test: the tests stub `WP_CLI`)
- [ ] `--no-force` does not take over a running rebuild (no automated test; suspected defect)
- [ ] The page is usable with a screen reader (no automated test; never verified by hand)
