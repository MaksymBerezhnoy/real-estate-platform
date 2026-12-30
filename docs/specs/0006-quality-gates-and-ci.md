# 0006 Quality gates and CI

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #4, #8, #19, #20, #21, #27, #38, #64, #73, #74, #75, #77, #79, #80, #82, #84, #90, #91,
  #93, #101, #104, #111, #112, #115, #116, #123, #132, #140, #148, #153, #155, #180, #183, #195,
  #196; plan sections on technologies, on the plausibility of data and measurements (load, environment),
  on the Git process and on the definition of done; `CLAUDE.md` sections "PHP", "PHPStan", "JavaScript",
  "Git and pull requests", "CI"
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0007 Environments and deployment](0007-environments-and-deployment.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)

---

## Summary

This spec is the contract of how code is checked before it reaches `main`. It lists every
automated check, what it guards, its thresholds, where its configuration lives and how to run it
locally. It also fixes the Git and pull request rules that the checks rely on.

Two GitHub Actions workflows run the checks. `CI` (`.github/workflows/ci.yml`) has six jobs:
`PHPCS`, `PHPStan`, `Blocks`, `PHPUnit`, `PHPUnit (MySQL 8.4)` and `Playwright`. `Performance`
(`.github/workflows/performance.yml`) has two: `Lighthouse` and `k6`. Three composite actions in
`.github/actions/` start a database, build a site with generated data and install WP-CLI.

The scaling benchmark is not a gate. It is a set of scripts in `bin/` that is run by hand and
publishes its numbers in `docs/benchmarks/`. It is described here because it is the measured
basis of the performance limits and of the published numbers.

Deployment of the demo site (`.github/workflows/deploy.yml`) and the local environment belong to
[0007 Environments and deployment](0007-environments-and-deployment.md).

---

## Goals

- Every pull request is linted, analysed, unit tested, browser tested and measured before merge.
- The same commands run locally and in CI; the configuration of every check is in the repository.
- A check fails on a real regression and not on the weather of the runner: downloads have
  fallbacks, versions and checksums are pinned, performance limits follow the speed of the runner.
- No check needs a secret, a paid service or the real photo set.
- The published measurements can be repeated from the repository: seeded data, scripts, raw data.

## Non-goals

- Deployment and server setup: see [0007](0007-environments-and-deployment.md).
- Describing what each feature test asserts: that is in the acceptance criteria of the feature
  specs. This spec describes suites and gates.
- Absolute performance numbers of a production server. The limits catch regressions on the site
  that CI builds; the benchmark numbers come from a development machine.
- Test retries. A browser test that passes only the second time is treated as a defect
  (`retries: 0` in `tests/e2e/playwright.config.js`).
- Code coverage measurement. Every job sets `coverage: none`.
- Checking the Bedrock skeleton (`config/`, `web/index.php`, `web/wp-config.php`, the mu-plugin
  autoloader) with WPCS. It keeps its upstream PSR-12 style.

---

## User-facing behavior

The user of this contract is a contributor.

### Git and pull request rules

Source: `CLAUDE.md` ("Git and pull requests"), `docs/project-plan.md` (the section on the Git process).

| Rule | Contract |
| --- | --- |
| Branches | From `main`: `feature/...`, `fix/...`, `chore/...`. No direct pushes to `main` |
| Size | One task is one branch and one pull request of roughly 100-300 lines |
| Commit types | Full uppercase prefix: `FEAT:`, `FIX:`, `REFACTOR:`, `CHORE:`, `DOCS:`, `TEST:` |
| Titles | Written for a reviewer: no "wip", "fix", "update" |
| Description | What was done, why, how to verify; debatable places are flagged without being asked |
| Merge | Squash merge, only on green checks |
| Trailers | No `Co-Authored-By` trailer and no generated-by footer |
| Before merge | The author reads the diff and comments the debatable places |
| Plan | A deviation from the plan updates `docs/project-plan.md` in the same pull request |
| Specs | A pull request that changes behavior described in a spec updates the spec in the same PR |
| Language | English in every repository file, commit and pull request; the plan is in Russian |

### What runs on a pull request

| Check | Job id | Workflow | Runs on | Timeout | Required for merge |
| --- | --- | --- | --- | --- | --- |
| `PHPCS` | `phpcs` | `ci.yml` | pull request, push to `main` | default | yes |
| `PHPStan` | `phpstan` | `ci.yml` | pull request, push to `main` | default | yes |
| `Blocks` | `blocks` | `ci.yml` | pull request, push to `main` | default | yes |
| `PHPUnit` | `phpunit` | `ci.yml` | pull request, push to `main` | default | yes |
| `PHPUnit (MySQL 8.4)` | `phpunit-mysql` | `ci.yml` | pull request, push to `main` | default | no |
| `Playwright` | `playwright` | `ci.yml` | pull request, push to `main` | 20 min | yes |
| `Lighthouse` | `lighthouse` | `performance.yml` | pull request | 15 min | no |
| `k6` | `k6` | `performance.yml` | pull request | 25 min | no |

- "default" is the limit of GitHub Actions; the job sets none.
- The "Required" column is a setting of the repository on GitHub, not a file. It is given as last
  recorded by the project and was not read from GitHub for this spec. The workflow files only
  confirm that `Lighthouse` and `k6` are meant to be optional (comments in `performance.yml`).
- Both workflows cancel a running run of the same ref when a new one starts
  (`concurrency.cancel-in-progress: true`, groups `ci-<ref>` and `performance-<ref>`).
- A successful `CI` run caused by a push to `main` is what starts the deployment of the demo site.

### Local commands

| Command | Where | Does |
| --- | --- | --- |
| `composer lint` | root | PHPCS with the ruleset of `phpcs.xml.dist` |
| `composer lint:fix` | root | `phpcbf` |
| `composer analyse` | root | `phpstan analyse --memory-limit=1G --no-progress` |
| `composer test` | root | unit and integration suites, then `test:polylang`, then `test:multisite` |
| `composer test:unit` | root | unit suite, WordPress is not loaded, no database |
| `composer test:integration`, `test:polylang`, `test:multisite` | root | one suite each |
| `composer check` | root | `lint`, `analyse`, `test:unit`, `test` |
| `composer i18n` | root | regenerates the translation templates and files of the plugin and the theme |
| `composer audit --locked` | root and plugin | known vulnerabilities of the locked packages |
| `npm run lint:js` | plugin | ESLint for `admin`, `blocks`, `editor`, `webpack.config.js` and `tests/` |
| `npm run lint:css` | plugin | Stylelint for `{admin,blocks,editor}/**/*.{css,pcss,scss}` |
| `npm run test:js` | plugin | `node --test` for `{admin,blocks,editor}/**/*.test.{js,mjs}` |
| `npm run build` | plugin | `wp-scripts build` of blocks, editor and admin scripts |
| `npm test` | `tests/e2e` | Playwright, Chromium and WebKit |
| `npm test` | `tests/lighthouse` | `lhci autorun && node check-pages.mjs` |
| `tests/load/run.sh` | root | the k6 scenario with background saves |

"plugin" is `web/app/plugins/mb-real-estate`. With DDEV the composer commands are run as
`ddev composer ...`. The plugin `composer.json` has no scripts.

---

## Server-side contract

### Shared build blocks

All jobs run on `ubuntu-latest` with PHP 8.3 (`shivammathur/setup-php`, `coverage: none`) and
Node.js from `web/app/plugins/mb-real-estate/.nvmrc` (24). Third-party actions are pinned to a
full commit SHA with the version in a comment.

| Action | Contract |
| --- | --- |
| `.github/actions/database` | Starts a container named `database` on `127.0.0.1:3306` with an empty database, user `db`. Inputs: `name` (default `db`), `image` (default `mariadb:10.11`, the same major version as DDEV). Not a job service: the image is pulled from the first registry that answers, in the order `mirror.gcr.io`, `public.ecr.aws/docker`, `docker.io`, each pull limited to 60 s, three rounds with 10 s between them. Waits up to 90 s for the server (`healthcheck.sh` for MariaDB, a TCP connection as the new user for MySQL) and prints the container log on failure |
| `.github/actions/wp-cli` | Installs WP-CLI 2.12.0 as `wp` and verifies its SHA-512. The only place with the version |
| `.github/actions/site` | Needs the database action. Runs `composer install`, `npm ci && npm run build` in the plugin, writes an `.env` (`WP_ENV=production`, `DISABLE_WP_CRON=true`, random salts), installs WordPress at `http://127.0.0.1:8080` with a random admin password, activates the plugin, the theme and Polylang, runs `wp mbre languages setup` (three attempts, 10 s apart), `wp mbre languages status`, `wp mbre pages setup`, then `wp mbre generate --count=<count> --seed=1 --today=2026-12-01 --skip-photos`, gives the three newest published properties of each language three plain colored 1200x800 JPEG photos, and serves the site with `wp server` and `PHP_CLI_SERVER_WORKERS=4`. Input: `count`. Outputs: `url`, `admin-password` (masked in the log), `log` |

The generator options are those of [0103 Demo data generator](0103-demo-data-generator.md). The
real photo set is never downloaded in CI: it comes from a third party.

### Job `PHPCS`

`composer lint`. Ruleset `phpcs.xml.dist`:

| Setting | Value |
| --- | --- |
| Standard | `WordPress` (WPCS, `wp-coding-standards/wpcs` ^3.4) |
| Checked paths | `web/app/plugins/mb-real-estate`, `web/app/themes/mb-real-estate-theme`, `.php` files |
| Excluded | `*/vendor/*`, `*/node_modules/*`, `*/build/*`, both `languages/` directories (generated) |
| `minimum_wp_version` | `7.0` |
| Text domains | `mb-real-estate`, `mb-real-estate-theme` |
| Global prefixes | `mbre`, `MB\RealEstate` |
| `WordPress.Files.FileName` | off for `*/src/*` and `*/tests/*`: PSR-4 names a file after its class |
| `PrefixAllGlobals.NonPrefixedConstantFound` | off for `tests/bootstrap.php` and `tests/wp-tests-config.php`: the constants belong to the WordPress test library |
| Run options | `parallel=8`, cache file `.phpcs-cache`, `basepath=.` |

`MinimumWordPressVersionTest` (unit suite) fails when `minimum_wp_version`, the plugin header
`Requires at least` and the theme `Requires at least` differ. All three are `7.0`.

### Job `PHPStan`

Three steps: `composer analyse`, `composer audit --locked` at the root, and the same audit in the
plugin directory. The plugin audit is skipped while its lock file has no packages, because
`composer audit` fails on an empty lock file.

Configuration `phpstan.neon.dist`:

| Setting | Value |
| --- | --- |
| Level | 6. It is never lowered to pass (`CLAUDE.md`) |
| Analysed paths | `bin`, `tests/load`, `web/app/plugins/mb-real-estate`, `web/app/themes/mb-real-estate-theme` |
| Extension | `szepeviktor/phpstan-wordpress`, registered by `phpstan/extension-installer` |
| `scanDirectories` | `vendor/wp-phpunit/wp-phpunit/includes` (the test library is not autoloaded) |
| `scanFiles` | three WP-CLI stub files of `php-stubs/wp-cli-stubs`, `wpsyntex/polylang-stubs` |
| Excluded from analysis | `*/vendor/*`, `*/node_modules/*`, `*/build/*`, both `languages/` directories |
| Baseline, `ignoreErrors` | none. The code has no `@phpstan-ignore` comment |

An ignore or a baseline entry is allowed only with a comment that explains why there is no other
way. The plugin tests are analysed at the same level as the plugin.

### Job `Blocks`

Runs in `web/app/plugins/mb-real-estate`, in this order:

1. `npm ci`.
2. `npm run lint:js`. ESLint config `eslint.config.cjs` extends the `@wordpress/scripts` config;
   it requires the text domain `mb-real-estate` in translation calls and treats `@wordpress/*`
   imports as provided at run time. `tests/eslint.config.cjs` extends it for `tests/`: it ignores
   unresolved `@playwright/*` and `k6*` imports, turns off `react-hooks/rules-of-hooks`, allows the
   console in `tests/lighthouse` and `tests/load`, and allows bitwise operators and the `__ENV`
   global in `tests/load`.
3. `npm run lint:css` with the default Stylelint config of `@wordpress/scripts`.
4. `npm run test:js`: the Node.js test runner on 18 test files next to the sources.
5. `npm run build`, then a check that these files exist: `build/admin/index-page.asset.php`,
   `build/editor/property-panel.asset.php`, `build/property-grid/view.asset.php`,
   `build/property-map/view.js`, `build/property-map/view.css`. Without them PHP silently skips
   the index page, the property panel or the map assets.
6. Translation templates. The same `wp i18n make-pot` commands as `composer i18n` run on the fresh
   build for the plugin (`mb-real-estate`) and the theme (`mb-real-estate-theme`). The result is
   compared with the committed `.pot` files without `POT-Creation-Date`, `X-Generator` and line
   numbers. A difference fails the job. The step runs behind a proxy address that does not exist,
   so any command that needs the network fails. `bin/i18n-schema.php` gives `make-pot` the list of
   translated `block.json` fields from `bin/block-i18n.json`; `TranslationSchemaTest` fails when
   that copy differs from `web/wp/wp-includes/block-i18n.json`.

### Jobs `PHPUnit` and `PHPUnit (MySQL 8.4)`

Configuration `phpunit.xml.dist` (PHPUnit ^9.6: the WordPress test library does not run on
PHPUnit 10 or later, and Dependabot ignores PHPUnit major updates).

| Setting | Value |
| --- | --- |
| Bootstrap | `web/app/plugins/mb-real-estate/tests/bootstrap.php` |
| Strictness | `beStrictAboutOutputDuringTests`, `beStrictAboutTestsThatDoNotTestAnything`, `convertDeprecationsToExceptions`, `failOnRisky`, `failOnWarning` |
| Test file suffix | `Test.php` |
| Test namespace | `MB\RealEstate\Tests\` (root `composer.json`, `autoload-dev`) |

| Suite | Directory | Runs with | Size at `26a3a7b` |
| --- | --- | --- | --- |
| `unit` | `tests/Unit` | plain PHP, WordPress not loaded, no database | 35 files, 99 test methods |
| `integration` | `tests/Integration` | `WP_UnitTestCase`, WordPress from `web/wp/`, the plugin loaded, no Polylang | 87 files, 834 test methods |
| `polylang` | `tests/Polylang` | the same plus Polylang, in a process of its own | 6 files, 98 test methods |
| `multisite` | `tests/Multisite` | a network of sites (`WP_TESTS_MULTISITE`), in a process of its own | 2 files, 5 test methods |

Paths are relative to `web/app/plugins/mb-real-estate`. Data providers make the number of
executed tests larger than the number of methods.

Bootstrap contract (`tests/bootstrap.php`):

- It exits at once unless `PHP_SAPI` is `cli`: the file is inside the web root and the test
  library reinstalls the tables of the test database.
- It decides by the command line. `--testsuite unit` (or `--testsuite=unit`) loads only the two
  autoloaders and defines `ABSPATH`. `--testsuite polylang` also loads Polylang with `PLL_ADMIN`
  and stops with an error when Polylang is not installed. `--testsuite multisite` defines
  `WP_TESTS_MULTISITE`. Any other command line loads WordPress with the plugin on
  `muplugins_loaded`.
- A `polylang` or `multisite` test that runs in the wrong process skips itself with a message
  that names the right composer script.
- The test library path comes from the `WP_PHPUNIT__DIR` environment variable of
  `wp-phpunit/wp-phpunit`.

Test database (`tests/wp-tests-config.php`):

| Variable | Default | In CI |
| --- | --- | --- |
| `WP_TESTS_DB_NAME` | `db_tests` | `db_tests` (action input `name`) |
| `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` | `db` | default |
| `WP_TESTS_DB_HOST` | `db` (the DDEV container) | `127.0.0.1:3306` |

The table prefix is `wptests_`. Every run reinstalls the tables. The site `.env` and
`config/application.php` are not read. The object cache drop-in is switched off for the tests
through the `enable_loading_object_cache_dropin` filter, because every test flushes the cache.
Locally `ddev start` creates `db_tests` (`post-start` hook in `.ddev/config.yaml`).

`PHPUnit` runs on `mariadb:10.11`: first `composer test:unit`, so that a WordPress call in a pure
class fails, then `composer test`. `PHPUnit (MySQL 8.4)` runs `composer test` on `mysql:8.4`,
because the two servers differ in spatial columns, `FULLTEXT` and the query planner. It is a job
of its own and not a matrix, so that the name of the `PHPUnit` check stays stable.

Structural tests that guard the repository and not a feature:

| Test | Suite | Guards |
| --- | --- | --- |
| `Unit/DirectAccessTest.php` | unit | Every PHP file of the plugin and the theme (outside `build`, `languages`, `node_modules`, `tests`, `vendor`) starts with `defined( 'ABSPATH' ) \|\| exit;` (`WP_UNINSTALL_PLUGIN` in `uninstall.php`). The file is read with the PHP tokenizer (`PhpToken`); only `declare`, `namespace` and `use` may come first; a declared or imported function named `defined` fails it; the file list must contain the main plugin file, `uninstall.php` and a theme pattern |
| `Unit/MinimumWordPressVersionTest.php` | unit | One minimum WordPress version in the plugin, the theme and PHPCS |
| `Unit/TranslationSchemaTest.php` | unit | `bin/block-i18n.json` equals the file of the installed WordPress; `bin/i18n-schema.php` hands it to `make-pot` |
| `Unit/UkrainianApostropheTest.php` | unit | One typographic apostrophe in the Ukrainian translation files of the plugin and the theme |
| `Unit/PlaceholderSaltsTest.php` | unit | The site refuses placeholder salts outside development (contract in 0007) |
| `Unit/BenchmarkScalingTest.php`, `Unit/BenchmarkReportTest.php` | unit | The safety refusals and the report of the scaling benchmark |
| `Unit/MachineSpeedTest.php` | unit | The measure, the factor and the "Inconclusive" endings of `tests/load/machine-speed.php` |
| `Unit/DownloadPhotosTest.php` | unit | `bin/download-photos.sh` with a stand-in for `curl` |
| `Unit/Theme/ControlBorderTest.php` | unit | The border color of form controls has a contrast of 3:1 |
| `Integration/I18n/TranslationsTest.php` | integration | Every string is translated; the `.l10n.php` and JSON files match the `.po` file |
| `Integration/Theme/*Test.php` | integration | Theme templates, patterns, pages, site icon and theme translations, with the theme switched on by `Integration/Theme/ProjectTheme.php` |
| `Integration/ObjectCacheTest.php` | integration | The object cache drop-in of the site is not loaded in tests |

### Dependabot

`.github/dependabot.yml`, version updates only, weekly, commit prefix `CHORE`. Minor and patch
updates come as one group per ecosystem, major updates one by one.

| Ecosystem | Directories |
| --- | --- |
| `composer` | `/`, `/web/app/plugins/mb-real-estate`; major updates of `phpunit/phpunit` are ignored |
| `npm` | `/web/app/plugins/mb-real-estate`, `/tests/e2e`, `/tests/lighthouse` |
| `github-actions` | `/`, `/.github/actions/site`, `/.github/actions/wp-cli` |

---

## Frontend/runtime contract

### Playwright browser tests

Configuration `tests/e2e/playwright.config.js`, package `@playwright/test` ^1.66.

| Setting | Value |
| --- | --- |
| Projects | `chromium` (Desktop Chrome), `webkit` (Desktop Safari). Every spec runs in both unless it skips itself |
| Phone and tablet screens | Not projects. A spec sets `viewport`, `isMobile`, `hasTouch` with `test.use` or `setViewportSize` (for example 390x844 in `mobile.spec.js`) |
| `retries` | 0 |
| `forbidOnly` | in CI |
| Base URL | `E2E_BASE_URL`, default the DDEV site; `ignoreHTTPSErrors: true` |
| On failure | trace and screenshot kept |
| Reporter | CI: `github`, `list`, `html`; local: `list` |
| `captureGitInfo` | commit and diff off: the report is a public artifact |

`tests/e2e/fixtures.js` extends the test object for every spec: a test fails when a script of the
page throws an error, and every request to `/mbre/v1/search/parse` that the test has not answered
itself is aborted, so no test can reach the language model.

Spec files (22) by area. The journeys of each are listed in the README, "Browser tests".

| Area | Files |
| --- | --- |
| Home | `home.spec.js`, `home-layout.spec.js`, `story.spec.js` |
| Catalog and cards | `catalog.spec.js`, `filters.spec.js`, `cards.spec.js` |
| Property page | `property.spec.js`, `preview.spec.js` |
| Map search | `map.spec.js`, `map-area.spec.js` |
| AI search | `ai-search.spec.js` |
| Whole visit across AI search and map, both languages | `journey.spec.js` |
| Header, footer, menus, languages, 404 | `header.spec.js`, `footer.spec.js`, `menu.spec.js`, `languages.spec.js`, `not-found.spec.js` |
| Phone layout and touch targets | `mobile.spec.js`, `touch.spec.js` |
| Server answers to direct requests of PHP files | `server.spec.js` |
| Block editor (changes a property) | `editor.spec.js` |
| Index admin page (rebuilds the index) | `index.spec.js` |

Helper modules: `catalog-page.js`, `home-page.js`, `property-page.js`, `editor-page.js`,
`index-page.js`, `calculator.js`, `strings.js`.

Rules of the suite:

- Tests read only, except `editor.spec.js` and `index.spec.js`. Those two need
  `E2E_ADMIN_PASSWORD` (the password of the user `admin`) and a base URL at `127.0.0.1` or
  `localhost`, and run in Chromium only. Outside CI they are skipped without both. In CI a missing
  password or another host fails the test, so a skipped test cannot leave the check green.
- The AI mode is offered only on a site with a value in `ANTHROPIC_API_KEY`. The job writes a
  value that is not a key into `.env`. Outside CI the AI tests are skipped without the mode.
- Tests that need WebGL 2 are skipped in a browser without it. In CI a browser without WebGL 2
  fails them instead, so they cannot switch themselves off unnoticed.
- Map and parser answers and map tiles are given by the test; `journey.spec.js` uses the real
  search of the site and stubs only the parser and the tiles.

Data the site must have (README, "Browser tests"): more than 20 unsold two-room properties;
unsold houses with four rooms or more on both sides of $200,000; at least two agencies with
unsold properties; a property with photos on the first catalog page of each language.

Job `Playwright`: database action, site action with `count: 200`, the `ANTHROPIC_API_KEY`
placeholder, then the browsers. The system packages of the browsers are cached
(`actions/cache`, key by runner image and `tests/e2e/package-lock.json`). They are first only
downloaded: 60 s for the first mirror of the runner, then the first mirror is removed from the
list and the next one gets 180 s. The install step has a limit of 6 minutes. Then
`npx playwright install --only-shell chromium webkit` and `npm test` with `E2E_BASE_URL` and
`E2E_ADMIN_PASSWORD` from the site action. On failure the job uploads the artifact
`playwright-report` (HTML report with traces, and the web server log), kept 7 days.

### JavaScript unit tests

`*.test.js` and `*.test.mjs` files stand next to the module they test in `admin/`, `blocks/` and
`editor/` of the plugin and run with `node --test`, without a browser and without WordPress.

---

## Performance considerations

### Lighthouse CI

Configuration `tests/lighthouse/lighthouserc.cjs`, package `@lhci/cli` 0.18.0 (exact version).
Base URL from `LIGHTHOUSE_BASE_URL`, default the DDEV site. Job `Lighthouse`: database action,
site action with `count: 200`, `npm ci`, `npm test` with the Chrome of the runner. Reports go to
`tests/lighthouse/reports/` and are uploaded as the artifact `lighthouse-reports` for 7 days.

Pages: in Ukrainian and in English the home page, the catalog (`/properties/`), the first
property with a photo found in the catalog at run time (`property-url.mjs`), and the pages about
the project, agencies and mortgage. That is 12 addresses, 5 runs each (`numberOfRuns: 5`), default
phone emulation, the median against the limit (`aggregationMethod: 'median'`).

Limits that are the same for every page:

| Assertion | Limit | Level |
| --- | --- | --- |
| `cumulative-layout-shift` | at most 0.05 | error |
| `server-response-time` | at most 300 ms | error |
| `resource-summary:script:size` | at most 90 KB | error |
| `categories:accessibility` | score 1 | error |
| `categories:seo` | score 1 | error |
| `total-blocking-time` | at most 200 ms | warn |

Limits by page, both `error`:

| Page (both languages) | `largest-contentful-paint` | `resource-summary:image:size` |
| --- | --- | --- |
| Home | 4800 ms | 460 KB |
| Catalog | 2700 ms | 4 KB |
| Property | 2100 ms | 4 KB |
| About, agencies, mortgage | 1900 ms | 0 KB |

`check-pages.mjs` runs after `lhci autorun` and fails when a page redirects, when a checked page
matches no limit pattern, or when a limit pattern matched no page. Lighthouse CI alone passes
these cases silently.

The limits were measured on the CI site: PHP's built-in server sends files uncompressed and the
photos are plain colored pictures. They catch regressions and say little about a real server.

### k6 load test

Scenario `tests/load/catalog.js`, started by `tests/load/run.sh` (k6 2.x; CI installs v2.4.0 and
verifies its SHA-256).

| Part | Contract |
| --- | --- |
| Request mix | catalog page 60%, REST `mbre/v1/properties` 15%, property page 20%, home page 5% |
| Visit | 5 actions with pauses of 1 to 4 s; filters are random with weights and depend only on `SEED` and the number of the visit |
| Executor | `constant-arrival-rate` (`RATE` new visitors per second for `DURATION` seconds); with `CONCURRENCY` above 0, `shared-iterations` without pauses |
| Background saves | `tests/load/writer.php` through WP-CLI saves the price of one of the ten newest unsold properties every `WRITE_PAUSE` seconds, checks the index, and puts the old values back. The old values are kept in the option `mbre_load_test_backup` until then; `mbre_load_test_writer` and `mbre_load_test_stop` are names of database locks (`GET_LOCK`) |
| End of run | `run.sh` compares a checksum of the properties and the index with the one taken before; a difference fails the run. One run at a time (`/tmp/mbre-load-test.pid`) |

Variables: `BASE_URL`, `WP`, `SEED` (42), `RATE` (4), `DURATION` (60), `CONCURRENCY` (0),
`START_DELAY` (0), `LIMIT_FACTOR` (1), `WRITE_PAUSE` (1), `LOG_REQUESTS`. `BASE_URL` without `WP`
is refused unless `WRITE_PAUSE=0`.

Thresholds (`options.thresholds` in `tests/load/catalog.js`), per kind of request:

| Threshold | catalog | api | property | home |
| --- | --- | --- | --- | --- |
| `http_req_duration` p95, ms, times `LIMIT_FACTOR` | 150 | 100 | 150 | 150 |
| `http_req_failed` rate | below 0.01 | below 0.01 | below 0.01 | below 0.01 |
| `checks` rate (content checks) | above 0.99 | above 0.99 | above 0.99 | above 0.99 |
| `http_reqs` count | above 0 | above 0 | above 0 | above 0 |

Plus `dropped_iterations` must be 0.

Job `k6`: database action, site action with `count: 7000` (fewer properties hide a query that
grows with the data), no Redis, `RATE=2`, `LIMIT_FACTOR=0.8`, through
`tests/load/run-scaled.sh`. The summary and the output are the artifact `k6-report`, kept 7 days.

`run-scaled.sh` fits the limits to the runner with `tests/load/machine-speed.php`:

| Constant | Value | Meaning |
| --- | --- | --- |
| `MBRE_SPEED_REFERENCE` | 460 ms | Median time of WP-CLI starting WordPress without plugins and theme and rendering 300 paragraphs, 4 processes, 8 rounds; with it the limits stay as they are |
| `MBRE_SPEED_FLOOR` | 0.8 | The smallest factor that is applied |
| `MBRE_SPEED_LOWEST`, `MBRE_SPEED_HIGHEST` | 0.5, 1.3 | Outside this ratio (230 to 598 ms) the job ends with "Inconclusive: ... rerun the job" |
| `MBRE_SPEED_CHANGE` | 0.15 | A larger change of the measure during the test ends the job the same way |

In CI the p95 limit of a page is therefore 96 to 156 ms and of the endpoint 64 to 104 ms
(120 and 80 ms on a runner of reference speed). The measurements behind these numbers are in
`docs/benchmarks/object-cache.md`, sections "The limits", "The check in GitHub Actions" and "The
speed of the runner".

### Scaling benchmark and published numbers

Run by hand, never in CI. `bin/benchmark-scaling.sh [count ...]` (default 10000 50000 100000)
fills a database per volume, measures and writes `docs/benchmarks/data/scaling-<count>.json`,
`docs/benchmarks/scaling.md` (between the two "results" comments) and `docs/benchmarks/scaling.svg`.

| Script | Role |
| --- | --- |
| `bin/benchmark/fill.php` | Deletes old properties, generates (`--seed=42 --today=2026-12-01`), rebuilds the index, times both |
| `bin/benchmark-index.php` | Index table against `WP_Query`: 21 measured runs after one warm-up, median and p95; stops when the two sides return different totals or IDs |
| `bin/benchmark/listings.php` | The count query of a grid, the password condition in the feed and the sitemap |
| `bin/benchmark/pages.php`, `bin/benchmark/router.php` | Whole pages with an empty and a filled object cache; query counts from separate requests |
| `bin/benchmark/cleanup.php` | The last step of an index rebuild |
| `bin/benchmark/report.php` | Tables and chart from the data files; the same files give the same report |
| `bin/setup-benchmark-server.sh --throwaway-server` | Prepares an empty Ubuntu 24.04 server; steps in `docs/benchmarks/vps.md` |

Variables: `BENCH_DB`, `BENCH_REDIS_DATABASE` (1), `BENCH_URL`, `BENCH_PORT` (8099), `BENCH_RUNS`
(21), `BENCH_MACHINE`, `BENCH_OUT`, `BENCH_SKIP_PHOTOS`; for the index script `MBRE_BENCH_KEYS`,
`MBRE_BENCH_RUNS`, `MBRE_BENCH_WP_QUERY`, `MBRE_BENCH_VERBOSE`, `MBRE_BENCH_JSON`.

Isolation, checked before the first change and covered by `BenchmarkScalingTest`:

- the database name must contain "bench" (default `mbre_bench_<count>`), checked in the shell
  script and again in the PHP process that deletes properties;
- the database that WP-CLI would really use must be the named one; `--ssh=` and `--path=` on the
  command line win over a local WP-CLI configuration;
- `BENCH_REDIS_DATABASE` must be above 0 and must not be the Redis database of the site of the
  same checkout; the object cache prefix is the database name;
- the port must be free and `BENCH_URL`, when set, must answer and share the emptied Redis
  database;
- photos go to `web/app/uploads/<database>`, not to the directory of the site;
- the run is in the production environment with `DISABLE_WP_CRON`, and the query cache of the
  database server must be off.

Published reports:

| Report | Volume | Headline as published |
| --- | --- | --- |
| `docs/benchmarks/scaling.md`, `scaling.svg`, README "Measurement methodology" | 10, 50 and 100 thousand properties (97,063 published at the largest), no Polylang | Two-room apartments, cheapest first: `WP_Query` 1,997 ms, index 2.7 ms. No filters, cheapest first: 1,869 and 7.8 ms. Map area 2 x 2 km: 1,279 and 0.9 ms. A word in most addresses: 244 and 183 ms. Rare filter combination: 74 and 80 ms. Catalog page: 44 ms with an empty object cache, 39 ms with a filled one. Index rebuild: 37.8 s |
| `docs/benchmarks/property-index.md` | 97 thousand published properties | Every search scenario but one (a word that most addresses contain) is under 20 ms at the median; the key set of the index was chosen from this comparison |
| `docs/benchmarks/object-cache.md` | 9,698 published properties, k6 | p50 / p95 without Redis: home 25 / 36 ms, catalog 27 / 40, endpoint 11 / 22, property 24 / 32. Redis changes the median of any page by 1 ms at most |
| `docs/benchmarks/polygon-search.md` | 19,396 index rows | Every polygon scenario is under 20 ms, most under 5 ms |

All of these come from one development machine with a warm database. A run on a rented server is
prepared (`docs/benchmarks/vps.md`) and not done.

---

## Security considerations

- Both workflows have `permissions: contents: read` and use no secret. Salts and the admin
  password of the CI site are random per run; the password is masked in the log.
- The Playwright report is a public artifact and contains the admin password in its steps. That
  is accepted: the password is new in every run and its site listens on `127.0.0.1` of the runner.
  `captureGitInfo` is off so that the report has no author email and no diff.
- Third-party actions are pinned to a commit SHA. WP-CLI and k6 are downloaded from their releases
  and verified by checksum. `@lhci/cli` has an exact version.
- The `wp-packages` Composer repository is limited to `wp-plugin/*` and `wp-theme/*`;
  `minimum-stability` is `stable`.
- A known vulnerability in a locked Composer package fails the `PHPStan` job on every pull
  request until the package is updated.
- `tests/bootstrap.php` does nothing over HTTP, and no PHP file of the plugin or the theme does
  anything when opened by its address (`DirectAccessTest`, `tests/e2e/server.spec.js`).
- No browser test can call the language model: `fixtures.js` aborts unanswered parser requests,
  and the CI value of `ANTHROPIC_API_KEY` is not a key.
- The tests never load the object cache drop-in of the site and never read the site `.env`.
- The load test and the browser tests that write must run only against a local or a test site.
  The benchmark refuses a database whose name does not contain "bench".

---

## Known limits and open decisions

Accepted limits:

- `PHPUnit (MySQL 8.4)`, `Lighthouse` and `k6` are not required for merge. Making the MySQL job
  required is an open step for the owner (#180).
- The required checks are not "strict": a pull request can merge with green checks from before
  the latest `main`. The branch is updated by hand when a merged change could interact.
- `Lighthouse` and `k6` do not run on pushes to `main`, only on pull requests.
- `composer check` is described in `composer.json` as "every check that CI runs", but it runs
  only PHPCS, PHPStan and PHPUnit (the unit suite twice). The block linters, the JavaScript tests,
  the build, the translation template check, the audits, Playwright, Lighthouse and k6 are
  separate commands.
- `npm audit` is not run in CI. Dependabot proposes npm version updates only (#79).
- Not linted at all: the CSS of the theme (`style.css`, `assets/css/*.css`), shell scripts in
  `bin/` and `tests/load/`, and YAML. PHPCS does not check `bin/` or `tests/load/*.php`; PHPStan
  does.
- An outage of the advisory source, or a new advisory in an unrelated package, blocks every pull
  request (#79).
- Lighthouse does not check the map search page, has no assertion on the performance score, and
  its image limits cannot see a switch to a middle image size because the CI photos compress too
  well (#74). When a limit fails, `check-pages.mjs` does not run, so a redirect is not named.
- If a later Lighthouse drops the `server-response-time` audit, Lighthouse CI substitutes one whose
  value is 0 and the limit always passes. It must be checked at every upgrade of `@lhci/cli`.
- k6 in CI cannot see: a slowdown that keeps a page under its limit (about 20 to 40 ms on a
  runner of middle speed, more on slow runners), a slowdown of WordPress, PHP, mu-plugins,
  `config/application.php` or the Composer autoloader (the measure follows it), a query that is
  slow only above 7,000 properties, filters that the 600 requests of the seed do not ask for,
  Redis, many visitors at a time, and static files.
- After Polylang the p95 of the catalog grew by about 23% on the same runner. The cause was not
  investigated.
- WebKit of Playwright is not Safari, and phone screens are emulated. `editor.spec.js` and
  `index.spec.js` run in Chromium only; so do the touch tests that use the DevTools protocol and
  the forced colors test.
- The database image tag is not pinned by digest, so a registry cache may serve an older patch
  release for a while (#101).
- The benchmark runs without Polylang: the second language is a copy of the index rows, and
  `WP_Query` runs without a language condition, which is in its favor. "Empty cache" means only
  the object cache; OPcache and the buffer pool stay warm.

Flaky tests and thin margins:

- `tests/e2e/map.spec.js`, "the list ... is beside the map at 1024 px", step "a card in focus
  stays shown when the window gets too narrow for two columns": failed in WebKit on `main` on
  2026-12-30 on first attempts. Probably a race between the focus and the resize. Not fixed.
- The `Playwright` job has reached 16 min 49 s of its 20 minute limit.
- The Lighthouse LCP of the English property page was 2145 ms against its 2100 ms limit on a pull
  request that did not touch the page.
- The `k6` job takes up to 14 minutes of its 25 minute limit; most of it is the generator.

Gaps against the plan and `CLAUDE.md`:

- The plan lists four commit types (`FEAT`, `FIX`, `REFACTOR`, `CHORE`); `CLAUDE.md` adds `DOCS`
  and `TEST`, and both are in use. `CLAUDE.md` is the contract.
- The plan asks for cold and warm cache numbers; "cold" in the reports is an empty Redis, not a
  restarted server.
- The plan asks for one benchmark run on a rented server. The script and the instructions exist;
  the run was not done and the README table says "not measured".
- The thresholds of the plan for the index (20 ms for a search query, 5 ms for a save) are not
  confirmed as a general statement: one volume on one development machine
  (`docs/benchmarks/property-index.md`).

Open decisions for the owner:

- Raise PHPStan to level 8. Proposed after week 5 and not decided. Measured then: 58 errors
  outside the tests, 783 in the tests (test factories return `int|WP_Error`). Proposed order:
  level 8 for the plugin, the theme and `bin/` with the tests kept at level 6 in a second config,
  then wrappers for the factories and level 8 for the tests.
- Make `PHPUnit (MySQL 8.4)` a required check.
- Turn on Dependabot alerts and security updates in the repository settings. `dependabot.yml`
  cannot do it; the state of the setting was not verified.
- Fix the flaky map list test as a task of its own.
- Run the benchmark on a rented server and publish the numbers.
- Decide whether to investigate the 23% slowdown after Polylang.

Never verified:

- The registry and mirror fallbacks have run only locally, never in GitHub Actions (#101, #104).
- `composer audit` failing a pull request on a real new advisory in CI.
- The two "Inconclusive" endings of the k6 job on a real runner (#155); the slowest common
  runner type is in the data with one runner.
- Some tests were never seen failing on the code from before their fix.
- Never checked by any automated test: a real phone and real touch, a screen reader, Firefox,
  Safari itself, the WordPress admin and the block editor beyond the two editor specs (Polylang
  screens, Site Health, the Site Editor, inserting and saving a new map or search block), a real
  Redis under the integration tests, nginx with PHP-FPM, and a real network of sites beyond the
  `multisite` suite.

---

## Acceptance criteria

- [x] PHP of the plugin and the theme follows WPCS with the project ruleset
  (CI job `PHPCS`, `phpcs.xml.dist`)
- [x] PHPStan level 6 passes for `bin`, `tests/load`, the plugin and the theme without a baseline
  (CI job `PHPStan`, `phpstan.neon.dist`)
- [x] A locked Composer package with a known advisory fails the pull request
  (CI job `PHPStan`, steps "Audit the locked dependencies")
- [x] JavaScript and styles of `admin`, `blocks`, `editor` and the JavaScript of `tests/` pass the
  linters (CI job `Blocks`)
- [x] The JavaScript unit tests pass and the build produces the five required files
  (CI job `Blocks`)
- [x] The committed `.pot` files match the sources and are generated without a network
  (CI job `Blocks`, step "Check the translation templates")
- [x] `bin/block-i18n.json` equals the file of the installed WordPress
  (`web/app/plugins/mb-real-estate/tests/Unit/TranslationSchemaTest.php`)
- [x] The unit suite runs without WordPress and without a database
  (CI job `PHPUnit`, step "Run unit tests without WordPress")
- [x] The four PHPUnit suites pass on MariaDB 10.11 and on MySQL 8.4
  (CI jobs `PHPUnit` and `PHPUnit (MySQL 8.4)`)
- [x] The tests do not load the object cache drop-in of the site
  (`web/app/plugins/mb-real-estate/tests/Integration/ObjectCacheTest.php`)
- [x] Every PHP file of the plugin and the theme stops first without WordPress
  (`web/app/plugins/mb-real-estate/tests/Unit/DirectAccessTest.php`)
- [x] The PHPUnit bootstrap and the PHP files of the plugin and the theme answer 200 with an empty
  body over HTTP (`tests/e2e/server.spec.js`)
- [x] The plugin, the theme and PHPCS name the same minimum WordPress version
  (`web/app/plugins/mb-real-estate/tests/Unit/MinimumWordPressVersionTest.php`)
- [x] Every plugin and theme string has a Ukrainian translation and the generated files match the
  `.po` files (`web/app/plugins/mb-real-estate/tests/Integration/I18n/TranslationsTest.php`,
  `web/app/plugins/mb-real-estate/tests/Integration/Theme/TemplatesTest.php`)
- [x] The browser tests pass in Chromium and WebKit on a site of 200 generated properties in two
  languages (CI job `Playwright`)
- [x] A script error on a page fails the browser test, and no browser test reaches the phrase
  parser (`tests/e2e/fixtures.js`)
- [x] In CI the editor and index page tests fail, not skip, without the admin password or on
  another host (`tests/e2e/editor.spec.js`, `tests/e2e/index.spec.js`)
- [x] Twelve pages stay within their Lighthouse limits at the median of five runs
  (CI job `Lighthouse`, `tests/lighthouse/lighthouserc.cjs`)
- [x] A Lighthouse page that redirects or has no limits fails the check
  (`tests/lighthouse/check-pages.mjs`, run by `npm test` in the job; the script has no test of
  its own)
- [x] The p95 of each kind of request stays under its limit with background saves, and the data
  is the same afterwards (CI job `k6`, `tests/load/catalog.js`, `tests/load/run.sh`)
- [x] The k6 limits follow the speed of the runner and an unmeasured runner gives no result
  (`web/app/plugins/mb-real-estate/tests/Unit/MachineSpeedTest.php`)
- [x] The scaling benchmark refuses a database without "bench" in its name, the Redis database of
  the site and a busy port before any change
  (`web/app/plugins/mb-real-estate/tests/Unit/BenchmarkScalingTest.php`)
- [x] The benchmark report is reproducible from its data files
  (`web/app/plugins/mb-real-estate/tests/Unit/BenchmarkReportTest.php`)
- [ ] The database image comes from the next registry when one refuses, and the browser packages
  from the next mirror when one is slow (no automated test; tried locally only)
- [ ] Third-party actions are pinned to a commit SHA (no automated test)
- [ ] Branch names, commit prefixes, pull request size and description follow the rules above
  (no automated test; checked by review)
- [ ] `main` accepts only squash merges of pull requests with green required checks
  (no automated test; a repository setting)
- [ ] Theme CSS and shell scripts pass a linter (not implemented)
- [ ] `npm audit` fails a pull request on a vulnerable npm package (not implemented)
- [ ] PHPStan level 8 (not implemented; open decision)
- [ ] The benchmark was run on a rented server (not implemented; scripts and instructions exist)
