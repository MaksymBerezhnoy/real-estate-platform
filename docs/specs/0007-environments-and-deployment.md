# 0007 Environments and deployment

## Status

- State: Partially implemented (configuration, the local environment and the optional object
  cache are in use; the deployment workflow of the demo site is merged but documented as never
  run against the server; the benchmark server script was tried only in a container)
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #2, #59, #82, #112, #178, #179, #181; `docs/project-plan.md` (the technology table,
  the measurement environment, stage 2 day 1, the Git process); `README.md` ("Getting started",
  "Object cache", "Deployment", "Automatic deployment of the demo", "Before going to production")
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0101 Search index operations](0101-search-index-operations.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)
  - [0106 AI search phrase parser](0106-ai-search-phrase-parser.md)

---

## Summary

This spec covers how the project is configured and run: the Bedrock configuration in `config/`
and its `.env` variables, the DDEV local environment in `.ddev/`, the optional Redis object cache
and Query Monitor, the commands that bring a fresh installation up, the GitHub Actions workflow
that deploys the demo site after a green CI run on `main`, and the script that prepares a
throwaway server for the scaling benchmark.

There are three kinds of environment: local development (DDEV, `WP_ENV='development'`), the
temporary sites that CI builds for browser and load tests (`WP_ENV='production'`, described in
[0006](0006-quality-gates-and-ci.md)), and the demo site on shared hosting. Nothing about the demo
server (address, account, paths) is in the repository; the workflow reads all of it from secrets.

The CI checks themselves (linters, test suites, Lighthouse, k6) belong to
[0006](0006-quality-gates-and-ci.md). The deployment only depends on their result.

---

## Goals

- One `composer install` and one `npm run build` produce a complete site from Git: WordPress
  core, plugins and build output are never committed.
- Configuration comes from the environment (`.env`); no secret is in the repository.
- A site outside development refuses to start with the placeholder salts of `.env.example`.
- The local environment is described in the repository and starts the same way on any machine.
- The site works with and without a persistent object cache.
- A merge into `main` with green checks updates the demo site without manual steps, and a failed
  deployment is visible in GitHub Actions.
- The deployment never overwrites or deletes files that exist only on the server.
- Nothing about the server appears in the public log of the workflow.

## Non-goals

- No Git, Composer or npm on the server: the site is built on the runner and uploaded.
- No atomic releases (a folder switch) and no automatic rollback.
- No deployment from pull requests, forks or branches other than `main`.
- No provisioning of the demo server, its database, `.env`, web server rules or TLS.
- The deployment does not run the data generator and does not upload media.
- No production environment besides the demo exists; the README lists what a real production
  server must add ("Before going to production").
- No Docker image or other packaging of the site.

---

## User-facing behavior

For a developer:

- `cp .env.example .env`, `ddev start`, `ddev composer install`, `ddev wp core install ...` give
  a working WordPress at the address that `ddev start` prints; the admin is at `/wp/wp-admin/`.
- The values of `.env.example` work unchanged with DDEV.
- With any `WP_ENV` other than `development` and a salt left as `generateme`, WP-CLI stops with
  a message that names every such key, and a web request gets an empty 500 response.

For the owner of the repository:

- After a push to `main` and a successful CI run, the workflow "Deploy" starts by itself, when
  the repository variable `DEPLOY_ENABLED` is `true`. Otherwise the job is skipped.
- A run can also be started by hand from `main` (Actions, Deploy, Run workflow).
- A failed deployment is a red run. The site stays as the failed step left it.
- The summary of a successful run names the deployed commit.

For a visitor of the demo: during the upload a request can meet a mix of two versions for a few
seconds; the search keeps answering from the old index table while the rebuild runs, unless the
new version changed the structure of the table ([0100](0100-property-search-index.md)).

---

## Data model

### `.env` variables

Read by `config/application.php` through `Env\env()`. Values are converted (booleans, null,
integers) and quotes are stripped. `.env` is loaded only when the file exists; `.env.local`,
when present, is loaded with it as local overrides.

| Variable | Required | Default | Purpose |
| --- | --- | --- | --- |
| `WP_HOME` | yes | - | Site address. `.env.example` sets it to `${DDEV_PRIMARY_URL}` |
| `WP_SITEURL` | yes | - | Core address, `${WP_HOME}/wp` |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | yes, unless `DATABASE_URL` is set | - | Database access. `.env.example` holds the public DDEV defaults `db` |
| `DB_HOST` | no | `localhost` | Database host (`db` in DDEV) |
| `DB_PREFIX` | no | `wp_` | Table prefix |
| `DATABASE_URL` | no | - | DSN that replaces the four `DB_*` values |
| `DB_SSL` | no | off | Sets `MYSQL_CLIENT_FLAGS` to `MYSQLI_CLIENT_SSL` |
| `WP_ENV` | no | `production` | Selects `config/environments/<WP_ENV>.php` |
| `WP_ENVIRONMENT_TYPE` | no | `WP_ENV` when it is `production`, `staging`, `development` or `local` | WordPress environment type |
| `WP_DEVELOPMENT_MODE` | no | not defined | WordPress development mode |
| `AUTH_KEY`, `SECURE_AUTH_KEY`, `LOGGED_IN_KEY`, `NONCE_KEY`, `AUTH_SALT`, `SECURE_AUTH_SALT`, `LOGGED_IN_SALT`, `NONCE_SALT` | must not be `generateme` outside development | - | Keys and salts |
| `DISABLE_WP_CRON` | no | `false` | Turns the page-load cron off; a system cron must then run due events |
| `WP_POST_REVISIONS` | no | `true` | Revisions limit |
| `WP_DEBUG_LOG` | no | `true` in development, `false` elsewhere | Path of the debug log (development only) |
| `ANTHROPIC_API_KEY` | no | empty | Claude API key of the AI search. Becomes the constant `MBRE_AI_API_KEY`. Empty: the plain text search is used ([0106](0106-ai-search-phrase-parser.md)) |
| `WP_REDIS_HOST` | no | not set | Turns the persistent object cache on. In DDEV: the full container name `ddev-real-estate-platform-redis` |
| `WP_REDIS_PORT` | no | `6379` | Redis port |
| `WP_REDIS_DATABASE` | no | `0` | Redis database number |
| `WP_REDIS_PASSWORD` | no | empty | Redis password |
| `WP_REDIS_PREFIX` | no | `mbre:` | Key prefix |

### Constants set for every environment

Source: `config/application.php`.

| Constant | Value |
| --- | --- |
| `CONTENT_DIR`, `WP_CONTENT_DIR`, `WP_CONTENT_URL` | `/app`, `<root>/web/app`, `WP_HOME` + `/app` |
| `ABSPATH` | `<root>/web/wp/` |
| `DB_CHARSET`, `DB_COLLATE` | `utf8mb4`, empty |
| `AUTOMATIC_UPDATER_DISABLED` | `true` (updates come through Composer) |
| `DISALLOW_FILE_EDIT` | `true` |
| `DISALLOW_FILE_MODS` | `true` (`false` in development) |
| `CONCATENATE_SCRIPTS` | `false` |
| `WP_DEBUG_DISPLAY`, `WP_DEBUG_LOG`, `SCRIPT_DEBUG` | `false`; `display_errors` is set to `0` |
| `MBRE_AI_API_KEY` | value of `ANTHROPIC_API_KEY` or an empty string |
| `WP_REDIS_DISABLED` | `true` when `WP_REDIS_HOST` is not set, so a leftover drop-in does nothing |
| `WP_REDIS_DISABLE_BANNERS`, `WP_REDIS_DISABLE_COMMENT` | `true` |

`HTTP_X_FORWARDED_PROTO: https` from the request is trusted and sets `$_SERVER['HTTPS']`.

### Environment overrides

| File | Overrides |
| --- | --- |
| `config/environments/development.php` | `SAVEQUERIES`, `WP_DEBUG`, `WP_DEBUG_DISPLAY`, `SCRIPT_DEBUG`, `WP_DISABLE_FATAL_ERROR_HANDLER` true; `WP_DEBUG_LOG` from the environment or true; `DISALLOW_INDEXING` true; `DISALLOW_FILE_MODS` false; `display_errors` 1 |
| `config/environments/staging.php` | `DISALLOW_INDEXING` true |
| (none for `production`) | the base file is the production configuration |

`DISALLOW_INDEXING` is read by the must-use plugin `roots/bedrock-disallow-indexing`.

### Files that exist only on a server or a checkout

Not in Git (`.gitignore`): `.env`, `.env.*` except `.env.example`, `vendor/`, `web/wp/`,
`web/.htaccess`, third-party plugins and themes under `web/app/`, `web/app/uploads/`,
`web/app/languages/`, `web/app/object-cache.php`, `web/app/db.php`, `build/`, `node_modules/`,
`data/photos/`, DDEV local overrides.

The deployment adds one more server file: `.deployed-wordpress-version` in the site folder,
outside the document root, which holds the WordPress version of the last deployment.

---

## Server-side contract

### Placeholder salts check

Source: `config/application.php`.

- Applies when `WP_ENV` is anything but `development`. A missing `WP_ENV` means `production`.
- Any of the eight keys equal to `generateme` stops the site.
- On the command line a `RuntimeException` is thrown with the message `Replace the placeholder
  in <names>. Generate values at https://roots.io/salts.html`; the exit code is not 0.
- For a web request the message goes to the PHP error log, the response code is 500 and the body
  is empty. No exception is thrown, so no path, stack trace or key name can be shown to a
  visitor whatever `display_errors` is.
- An empty or missing key is not refused: WordPress then uses a random value from the database.

### DDEV local environment

Source: `.ddev/config.yaml`.

| Setting | Value |
| --- | --- |
| Project name | `real-estate-platform` |
| Type, document root | `wordpress`, `web` |
| PHP | 8.3 |
| Web server | `nginx-fpm` |
| Database | MariaDB 10.11 |
| Composer | 2 |
| Node.js | 24 |
| Xdebug | off by default |
| `disable_settings_management` | `true`: DDEV must not write its own `wp-config.php` next to the Bedrock one |
| `post-start` hook | creates the database `db_tests` and grants it to the user `db` (used by PHPUnit, [0006](0006-quality-gates-and-ci.md)) |

`wp-cli.yml` at the root points WP-CLI at `web/wp` with the document root `web`, so `ddev wp`
works from the project root.

### Redis object cache and Query Monitor

Source: `.ddev/docker-compose.redis.yaml`, `.ddev/redis/redis.conf`, `.ddev/commands/`,
`composer.json`, `config/application.php`.

- The Redis service is the `ddev-redis` add-on (v3.1.0), its files unchanged: image `redis:8`,
  container `ddev-real-estate-platform-redis`, port 6379 inside the DDEV network, `maxmemory
  2048mb`, policy `allkeys-lfu`. It starts with `ddev start`.
- Commands: `ddev redis-cli` (alias `ddev redis`), `ddev redis-flush` (`FLUSHALL ASYNC`),
  `ddev redis-backend`.
- `wp-plugin/redis-cache` (`^3.1`) is a production dependency; `wp-plugin/query-monitor`
  (`^4.2`) is a development dependency and is not installed with `--no-dev`.
- WordPress uses Redis only after: `WP_REDIS_HOST` in `.env`, `wp plugin activate redis-cache`,
  `wp redis enable` (copies the drop-in to `web/app/object-cache.php`). `wp redis status` must
  say "Connected" and "Valid".
- Turning it off: `wp redis disable`, then remove `WP_REDIS_HOST`. Without the variable the
  drop-in does nothing even if the file is still there.
- The host must be the full container name, not `redis`: all DDEV projects share one network,
  and the short name can lead to the Redis of another project, where a flush empties it.
- Search results are never cached; the object cache holds posts, meta, terms and options only.
- PHPUnit never loads `web/app/object-cache.php`, so tests cannot flush the Redis of the site.

Operating rules with Redis on:

| Situation | Rule |
| --- | --- |
| Redis is down | The site answers 500 and WP-CLI stops: the plugin has no fallback since 3.1. Remove `WP_REDIS_HOST` to restore the site |
| Before `WP_REDIS_HOST` is put back | Flush Redis first (`ddev redis-flush`): changes saved without the variable did not reach it |
| After direct SQL, a database import or a snapshot restore | `wp cache flush`, then `wp mbre index rebuild` |
| Several sites on one Redis | Give each its own `WP_REDIS_DATABASE`: a flush empties the whole database, not only the prefix |
| After an update of the Redis plugin | `wp redis update-dropin` |
| Load tests | Deactivate Query Monitor first: it collects data on every request |

### Bringing a fresh installation up

Local, in order. The first four commands are "Getting started" in the README; the rest are in
the sections named in the last column.

| Step | Command | README section |
| --- | --- | --- |
| 1 | `cp .env.example .env` | Getting started |
| 2 | `ddev start` | Getting started |
| 3 | `ddev composer install` (the root `post-install-cmd` also installs the plugin's autoloader) | Getting started |
| 4 | `ddev wp core install --url=... --title=... --admin_user=admin --admin_email=... --prompt=admin_password` | Getting started |
| 5 | In `web/app/plugins/mb-real-estate`: `npm ci && npm run build` | Blocks |
| 6 | `ddev wp plugin activate mb-real-estate`, `ddev wp theme activate mb-real-estate-theme`, `ddev wp rewrite structure '/%postname%/'` | Deployment |
| 7 | `ddev wp plugin activate polylang`, `ddev wp mbre languages setup` (needs the network: downloads the Ukrainian translation of WordPress) | Languages |
| 8 | `ddev wp mbre pages setup` | Pages of the theme |
| 9 | `bin/download-photos.sh`, `ddev wp mbre generate --count=10000 --seed=42` | Demo data |
| 10 | `ddev wp mbre index rebuild` | Search index |

Languages are set up before the generator: a new property gets the default language, and
English versions are created only when both languages exist
([0003](0003-languages-and-translations.md), [0103](0103-demo-data-generator.md)).

On a server the same list runs without `ddev`, with `composer install --no-dev
--no-interaction`, with `.env` written first (`WP_ENV='production'`, the address, the database,
new salts), and with the removal of the "Sample Page" of WordPress before the rebuild. Blocks
may be built elsewhere: the server needs only `build/`.

Rules after every deployment, by hand or automatic:

- `wp core update-db` when Composer replaced WordPress.
- `wp language core update` after an update of WordPress (Bedrock turns automatic updates off).
- `wp mbre pages setup`: a new version may bring a page; existing pages stay
  ([0005](0005-site-pages-and-templates.md)).
- `wp mbre index rebuild` ([0101](0101-search-index-operations.md)).
- With `DISABLE_WP_CRON`, a system cron runs `wp cron event run --due-now` every few minutes;
  the repair of the index depends on it.

### Deployment workflow of the demo site

Source: `.github/workflows/deploy.yml`, `bin/deploy-upload.sh`, `bin/deploy-remote.sh`.

Triggers and conditions:

| Item | Contract |
| --- | --- |
| Triggers | `workflow_run` of the workflow `CI`, type `completed`, branch `main`; `workflow_dispatch` |
| Enable switch | Repository variable `DEPLOY_ENABLED`. The job runs only when it is the string `true`. It cannot be an environment variable: the job condition is evaluated before the environment is attached |
| After CI | Runs only when the CI run was started by a `push`, concluded `success`, has the head branch `main` and comes from this repository (not a fork) |
| By hand | Runs only when dispatched from `refs/heads/main` |
| Environment | `demo`. It must allow only the branch `main` to deploy. All secrets are secrets of this environment, none is a repository secret |
| Permissions | `contents: read`, `actions: read` |
| Concurrency | Job-level group `deploy-demo`, `cancel-in-progress: false`: one deployment at a time, a started one is never cancelled |
| Timeout | 20 minutes |
| Runner | `ubuntu-latest`; third-party actions are pinned by commit SHA |

Secrets and variables, by name:

| Name | Kind | Holds |
| --- | --- | --- |
| `DEPLOY_ENABLED` | repository variable | `true` turns the workflow on |
| `DEPLOY_SSH_HOST`, `DEPLOY_SSH_USER` | secret of `demo` | SSH server and account |
| `DEPLOY_SSH_PORT` | secret of `demo` | Port, only when it is not 22 (default 22) |
| `DEPLOY_SSH_KEY` | secret of `demo` | Private key made for the deployment only |
| `DEPLOY_SSH_KNOWN_HOSTS` | secret of `demo` | `known_hosts` line(s) of the server; the connection fails on any other host key |
| `DEPLOY_PATH` | secret of `demo` | Absolute path of the site folder (the one with `.env` and `web/`) |
| `DEPLOY_PHP` | secret of `demo` | Path of the PHP 8.3 command line binary on the server |
| `DEPLOY_WP_CLI` | secret of `demo` | Path of the WP-CLI phar on the server |
| `DEPLOY_URL` | secret of `demo` | Address of the site with the scheme, without a trailing slash |

Steps, in order:

1. Choose the commit. After CI: the `head_sha` of the checked run, which may be older than the
   head of `main`. By hand: the newest commit of `main` with a successful push run of `ci.yml`,
   asked from the GitHub API. Anything that is not a 40-character SHA fails the run.
2. Check out that commit without persisted credentials.
3. Set up PHP 8.3 with Composer 2 and run `composer install --no-dev --no-interaction
   --no-progress --prefer-dist` with `COMPOSER_NO_DEV=1`, which also reaches the plugin's own
   install.
4. Set up Node.js from `web/app/plugins/mb-real-estate/.nvmrc` and run `npm ci && npm run build`
   in the plugin. All building happens before the first step that has a secret.
5. Configure SSH. The step fails when `DEPLOY_SSH_KEY`, `DEPLOY_SSH_KNOWN_HOSTS`,
   `DEPLOY_SSH_HOST` or `DEPLOY_SSH_USER` is empty or the host does not resolve. Every IP address
   of the host is masked in the log before the first connection. The SSH configuration uses
   strict host key checking, batch mode, only the given key, a 20 second connect timeout.
6. Upload with `bin/deploy-upload.sh`:
   - It first requires these files, else nothing is uploaded: `vendor/autoload.php`,
     `web/wp/wp-includes/version.php`, `web/app/plugins/polylang/polylang.php`, the plugin's
     `vendor/autoload.php`, `build/admin/index-page.asset.php`,
     `build/editor/property-panel.asset.php`, `build/property-grid/view.asset.php`.
   - It refuses to upload when `vendor/phpunit` exists (development packages installed).
   - One `rsync` sends only: `composer.json`, `composer.lock`, `wp-cli.yml`, `config/`,
     `vendor/`, `web/index.php`, `web/wp-config.php`, `web/wp/`, `web/app/mu-plugins/`,
     `web/app/plugins/`, `web/app/themes/`.
   - Options: `--delete-after --delete-excluded --delay-updates`, modes 755 for folders and 644
     for files, excludes `web/app/plugins/mb-real-estate/tests/` and every `node_modules/`.
     Files are deleted only inside the listed folders.
   - `DEPLOY_DRY_RUN` set to any value turns the upload into a dry run with itemized changes.
7. Run `bin/deploy-remote.sh` on the server over SSH (`bash -s`, the three paths passed as quoted
   arguments). In the site folder, with the given PHP and WP-CLI:
   1. `wp core update-db`;
   2. when `wp core version` differs from the content of `.deployed-wordpress-version`:
      `wp language core update`, then the file is rewritten;
   3. `wp mbre pages setup`, its output filtered so that every URL is replaced by `(address)`;
   4. `wp mbre index rebuild`;
   5. `wp cache flush`.
   The script stops at the first failing command (`set -euo pipefail`).
8. Check the site: `/`, `/properties/` and `/wp-json/mbre/v1/properties` under `DEPLOY_URL` must
   each answer 200 within three attempts (30 second limit per request, 5 seconds between
   attempts). The home page answers 200 with an unfilled index too; the other two do not. On
   success the deployed commit is written to the step summary.

What the workflow never does:

- It never runs Git, Composer or npm on the server.
- It never uploads, overwrites or deletes `.env`, `web/.htaccess`, `web/app/uploads/`,
  `web/app/languages/`, `web/app/object-cache.php`, or anything else outside the uploaded list.
- It never uploads the plugin's `tests/`, `node_modules/` or development packages.
- It never uploads `data/`, `bin/`, `docs/`, `.ddev/`, `.github/` or the root `tests/`.
- It never runs the data generator and never changes content, except creating missing pages.
- It never deploys a commit that CI has not passed, and never runs for pull requests or forks.
- It never cancels a started deployment and never rolls back.
- It never prints the address, the account or a path of the server; the workflow has no `url`
  for the environment.

Relation to CI: `ci.yml` cancels a running CI of `main` when the next push arrives
(`cancel-in-progress: true`). Two quick merges then reach the demo in one deployment, after the
CI of the second passes.

Going back: running an old CI run of `main` again, or an old run of this workflow, deploys that
run's commit again. Limits: GitHub re-runs a run for 30 days only, and the deployment scripts
come from the deployed commit, so a commit older than `bin/deploy-upload.sh` fails before the
upload. A pull request that reverts the change has neither limit.

### Setup of the GitHub environment (manual, once)

In this order, in the repository settings:

1. Create the environment `demo` before the first run. GitHub creates a missing environment by
   itself, without any rule.
2. Deployment branches and tags: selected, one branch rule `main`, no tag rule.
3. Add every `DEPLOY_*` secret to the environment `demo`. Create none of these names as a
   repository secret.
4. Create the repository variable `DEPLOY_ENABLED` last.

On the server, once: add the public half of the deployment key to the account, make sure
`.env`, `web/.htaccess`, `web/app/uploads/` and `web/app/languages/` exist, and check that
`<DEPLOY_PHP> <DEPLOY_WP_CLI> core version` works in the site folder.

### Benchmark server script

Source: `bin/setup-benchmark-server.sh`, instructions in `docs/benchmarks/vps.md`.

- Purpose: turn a new, empty Ubuntu 24.04 server into a site for `bin/benchmark-scaling.sh`
  ([0006](0006-quality-gates-and-ci.md)). The server is deleted after the run.
- Must run as root with the flag `--throwaway-server`; without it the script stops.
- Refuses a used system: an existing `/etc/{nginx,apache2,mysql,postgresql,redis}` or
  `/var/lib/{mysql,postgresql,redis}`, a listener on port 80, 443, 3306, 5432 or 6379, a checkout
  that already has `.env` or `.env.local`, or a checkout under `/root`. The marker file
  `/etc/mbre-benchmark-server` lets a second run skip these checks.
- Installs nginx (listening on `127.0.0.1:80` only), PHP 8.3 FPM with the needed extensions,
  MariaDB, Redis, Composer, WP-CLI (version and SHA-512 taken from
  `.github/actions/wp-cli/action.yml`) and Node.js 24.24.0 (checked against pinned SHA-256
  sums; it must match the major version in `.nvmrc`).
- Builds the site as `www-data`: `composer install --no-dev`, `npm ci && npm run build`,
  `bin/download-photos.sh`, and copies the Redis drop-in to `web/app/object-cache.php`.
- MariaDB gets half of the memory as buffer pool and `innodb_flush_log_at_trx_commit = 2`.
- Creates the database and user `mbre_bench` with a random password and writes `.env` with
  mode 600: `WP_ENV='production'`, `WP_HOME='http://127.0.0.1'`, `DISABLE_WP_CRON=true`, Redis
  database 1 with the prefix `mbre_bench:`, random salts.
- Nothing listens to the outside; the benchmark on the server is the only visitor.

### Other scripts in `bin/`

| Script | Owner |
| --- | --- |
| `download-photos.sh` | [0103](0103-demo-data-generator.md), [0104](0104-property-media.md) |
| `export-osm.php`, `check-descriptions.php` | [0103](0103-demo-data-generator.md) |
| `build-hero-story.py` | [1007](1007-photo-story.md) |
| `benchmark-index.php`, `benchmark-scaling.sh`, `benchmark/` | [0006](0006-quality-gates-and-ci.md) |
| `i18n-schema.php`, `block-i18n.json` | [0003](0003-languages-and-translations.md) |

---

## Security considerations

- `.env` is never committed; `.env.example` holds only public DDEV defaults and placeholders.
- The language model key is read on the server only and is never sent to the browser.
- The deployment secrets belong to an environment restricted to `main`: a workflow changed on
  another branch of the repository cannot read them. A `workflow_run` workflow runs from the
  default branch, so a pull request from a fork can neither change it nor read the secrets.
- The condition on the CI run (`push`, `success`, `main`, same repository) is needed because CI
  also runs on pull requests and a `workflow_run` workflow has secrets whatever started CI.
- Build scripts of dependencies run before any secret is in the environment of a step. They
  still run in the same job, as the same user.
- The deployment key is separate from any personal key, has no passphrase and is used only by
  the workflow. The host key is pinned through `DEPLOY_SSH_KNOWN_HOSTS`.
- The log of a public repository is public and only secrets are masked, so every server detail
  is a secret, IP addresses are masked explicitly, and page addresses printed by WP-CLI are
  replaced.
- A job with an environment creates public deployment records (name `demo`, commit, status),
  without the address.
- Outside development the admin cannot change files (`DISALLOW_FILE_MODS`), errors are not
  displayed, and the site does not start with placeholder salts.
- Uploaded files get the modes 755 and 644.
- Server-side points that no code covers are listed in the README, "Before going to
  production": request limits, `display_errors` in `php.ini`, refusing `.php` under `web/app/`,
  HTTPS and security headers, trust in `X-Forwarded-Proto` only from a known proxy, cache rules.

---

## Known limits and open decisions

Accepted limits:

- The upload is not atomic. Files are replaced in place; `--delay-updates` shortens the window.
  Releases with a folder switch would need a change of the document root on the host (#179).
- No automatic rollback. A failed check leaves the new files on the server and a red run.
- A plugin or theme put on the server by hand is deleted by the next deployment: plugins come
  from `composer.json`.
- The health check runs from the GitHub runner. If the host blocks such requests, the check
  fails although the site works.
- Redis is a point of failure when enabled: there is no fallback mode.
- The deployment does not refresh `web/app/object-cache.php`. After an update of the Redis
  plugin through Composer, `wp redis update-dropin` is a manual step on the server.
- `bin/deploy-remote.sh` runs `wp language core update` only when the WordPress version
  changed. A translation that ships later for the same version needs a manual run
  ([0003](0003-languages-and-translations.md)).
- The `.ddev/` files of the Redis add-on are kept identical to the add-on, including the unused
  `redis-backend` command; the add-on manifest is not committed, so `ddev add-on list` does not
  show it (#59).

Gaps and contradictions:

- `wp mbre pages setup` reads `data/pages.json` from the site folder, but `data/` is not in the
  list that `bin/deploy-upload.sh` uploads. A page added to `data/pages.json` does not reach the
  server through the workflow, and on a server without that file the command fails and stops
  the deployment. Suspected defect; not fixed here.
- The README says in one place that a merge into `main` updates the demo through the workflow
  and in another that the workflow has not run against the server yet. As far as the repository
  shows, the second is the current state.
- The plan's stage 2 checklist still shows the deployment criterion unchecked.
- The clean-installation commands of the README have never been run one after another on a real
  server: the demo was made from a copy of a local database.

Open decisions and steps for the owner:

- Create the environment `demo`, its branch rule and secrets, the deployment key, and set
  `DEPLOY_ENABLED`; then start the first run by hand. Until then the demo is updated by hand.
- Decide whether the address of the demo is published in the README.
- Decide whether the demo gets a language model key of its own with a spending limit at the
  provider.
- Run the scaling benchmark on a rented server with `bin/setup-benchmark-server.sh`.
- Decide whether atomic releases are worth a change of the document root on the host.

Never verified:

- The workflow itself: the `workflow_run` trigger and its condition, the environment rule for
  both kinds of run, the SSH step, the WP-CLI commands on the server, the HTTP check.
- Whether a job skipped by `if` stays out of the job-level concurrency group (the GitHub
  documentation does not say).
- `bin/setup-benchmark-server.sh` on a real server with systemd: it was tried in an Ubuntu 24.04
  container only; cloning from GitHub and the photo download were not tried there.
- The server recommendations of "Before going to production" on a production server.

---

## Acceptance criteria

- [x] Outside `development`, a key or salt left as `generateme` stops the site, and the message
  names every such key (`web/app/plugins/mb-real-estate/tests/Unit/PlaceholderSaltsTest.php`).
- [x] With real salts the site starts, and `development` accepts the placeholders
  (`web/app/plugins/mb-real-estate/tests/Unit/PlaceholderSaltsTest.php`).
- [x] The web response to a placeholder salt does not show the reason
  (`web/app/plugins/mb-real-estate/tests/Unit/PlaceholderSaltsTest.php`).
- [x] PHPUnit never loads the object cache drop-in of the site
  (`web/app/plugins/mb-real-estate/tests/Integration/ObjectCacheTest.php`).
- [ ] Without `WP_REDIS_HOST` the constant `WP_REDIS_DISABLED` is defined and a present drop-in
  does nothing (no automated test).
- [ ] With `WP_REDIS_HOST` the Redis constants take their defaults: port 6379, database 0,
  prefix `mbre:` (no automated test).
- [ ] An empty `ANTHROPIC_API_KEY` defines `MBRE_AI_API_KEY` as an empty string (no automated
  test of the configuration file; the plugin's behavior without a key is covered in
  [0106](0106-ai-search-phrase-parser.md)).
- [x] A site built from a clean checkout with `WP_ENV='production'`, random salts and the
  commands of the fresh installation serves the pages that the browser tests open (CI job
  `Playwright`, `.github/actions/site/action.yml`).
- [ ] `ddev start` creates the database `db_tests` (no automated test; CI creates its database
  through `.github/actions/database`).
- [ ] The deploy job runs only when `DEPLOY_ENABLED` is `true` (no automated test).
- [ ] After CI the deploy job runs only for a successful push run of `main` from this
  repository, and by hand only from `main` (no automated test).
- [ ] The deployed commit is the one CI checked, or for a manual run the newest commit of `main`
  with a successful CI run (no automated test).
- [ ] A started deployment is never cancelled by a later one (no automated test).
- [ ] `bin/deploy-upload.sh` uploads nothing when a required built file is missing or when
  development packages are installed (no automated test).
- [ ] The upload leaves `.env`, `web/.htaccess`, `web/app/uploads/`, `web/app/languages/` and
  `web/app/object-cache.php` on the server untouched (no automated test; checked by hand
  against a prepared folder in #179).
- [ ] The plugin's `tests/` directory and `node_modules/` are not on the server after a
  deployment (no automated test).
- [ ] `bin/deploy-remote.sh` runs `wp core update-db`, `wp mbre pages setup`,
  `wp mbre index rebuild` and `wp cache flush` in this order and stops at the first failure (no
  automated test).
- [ ] `wp language core update` runs only on the first deployment and after a change of the
  WordPress version (no automated test).
- [ ] The run fails unless `/`, `/properties/` and `/wp-json/mbre/v1/properties` answer 200 (no
  automated test).
- [ ] The log of a run contains no address, account, IP address or path of the server (no
  automated test).
- [ ] A merge into `main` with green checks has updated the demo site through the workflow at
  least once (not verified: the workflow is documented as never run).
- [ ] `bin/setup-benchmark-server.sh` stops without `--throwaway-server` and on a system that is
  already in use (no automated test; tried by hand in a container in #112).
- [ ] The deployment delivers `data/pages.json` to the server, so that a new page of the theme
  is created there (not implemented).
