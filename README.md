# Real Estate Platform

A real estate sales catalog for Kyiv built on WordPress as an engineering platform: Bedrock,
a Composer plugin with PSR-4 autoloading, a block theme, Gutenberg blocks and a REST search
endpoint backed by an index table.

The project is at an early stage. The plan is in [docs/project-plan.md](docs/project-plan.md)
(in Russian), the design prototype is in [docs/prototype/](docs/prototype/).

## Getting started

Requirements: [DDEV](https://ddev.com) with a Docker provider.

```bash
git clone https://github.com/MaksymBerezhnoy/real-estate-platform.git
cd real-estate-platform
cp .env.example .env
ddev start
ddev composer install
ddev wp core install --url="$(ddev exec printenv DDEV_PRIMARY_URL)" --title="Real Estate Platform" \
  --admin_user=admin --admin_email=admin@example.com --prompt=admin_password
```

Replace the `generateme` salts in `.env` with values from https://roots.io/salts.html. The site
opens at the URL printed by `ddev start`; the admin is at `/wp/wp-admin/`.

WordPress core, third-party plugins and themes are Composer dependencies: they are installed
into `web/wp/` and `web/app/` and are not stored in Git. To add a plugin, run
`ddev composer require wp-plugin/<slug>`.

## Demo data

The catalog is filled by a WP-CLI generator. It needs the photo set, which is not stored in Git:

```bash
bin/download-photos.sh
ddev wp mbre generate --count=10000 --seed=42 --today=2026-12-01
```

The same `--seed`, `--count` and `--today` always produce the same properties. Useful flags:

- `--reset` deletes every existing property with its gallery first (asks for confirmation;
  `--yes` skips the question). With `--count=0` the command only deletes.
- `--skip-photos` creates properties without galleries and does not need the photo set.

The properties, agencies and descriptions are fictional. The sources and licenses of the
reference data are listed in [data/README.md](data/README.md).

## Search index

Post meta and taxonomies are the source of truth. The catalog search reads a derived copy of
them: the table `{prefix}mbre_property_index` with one row per published property. One indexed
table replaces the join per filter that `meta_query` and `tax_query` need.

- **Sold properties** stay published and keep their rows with a flag, so that the catalog and the
  map can hide them by default.
- **Text search** covers the title and the address with a `FULLTEXT` index. The text is stored in
  lower case with every apostrophe as U+02BC, which MariaDB treats as a letter; the other
  apostrophes would split a Ukrainian word in two.
- **Synchronization.** Hooks on saving, meta, terms, status and deletion only mark a property as
  changed; its row is written once, at the end of the request. The block editor saves meta and
  terms after `save_post`, so a row built in that hook would be stale. Rebuild
  the index after changes the hooks do not see: a deleted term, direct SQL, or a process killed
  before its end (Ctrl+C during the generator).
- **Migrations.** The option `mbre_index_schema_version` holds the schema version. When the code
  expects another one, the table is dropped and created again: the data is derived, so there is
  nothing to migrate. WP-Cron then refills it in the background; run the rebuild command right
  after a deployment to avoid the wait. Activating the plugin does the same.
- **Language.** Until Polylang is added every row has the site language. Rebuild the index after
  changing it.

```bash
ddev wp mbre index rebuild   # rebuild the index; the search keeps the old one until the end
ddev wp mbre index status    # number of properties, number of rows, last rebuild
```

A rebuild goes in batches into a second table, which then replaces the live one with a single
`RENAME TABLE`. Properties saved meanwhile are written to both tables. The action
`mbre_index_rebuilt` fires at the end.

## Blocks

Block sources live in `web/app/plugins/mb-real-estate/blocks/` and are built with
`@wordpress/scripts` into `build/`, which is not stored in Git. Node.js 24 is required:

```bash
cd web/app/plugins/mb-real-estate
npm ci
npm run build      # production build
npm run start      # development build, rebuilds on every change
npm run lint:js    # ESLint
npm run lint:css   # Stylelint
```

The plugin registers every block it finds in `build/`. Without a build the site works, but the
project's blocks are not registered.

## Code quality

Every pull request runs PHPCS, PHPStan, PHPUnit and the block linters and build in GitHub
Actions. The PHP checks run locally with the same commands (for the blocks, see above):

```bash
ddev composer lint      # PHPCS with WordPress Coding Standards
ddev composer analyse   # PHPStan level 5 with the WordPress extension
ddev composer test      # PHPUnit, see Tests below
ddev composer check     # all three
```

WordPress Coding Standards apply to the project's own plugin and theme in `web/app/`. The
Bedrock skeleton keeps its upstream PSR-12 style and is not checked.

## Tests

PHPUnit tests live in `web/app/plugins/mb-real-estate/tests/` in two suites:

- `unit`: plain PHP classes, WordPress is not loaded;
- `integration`: `WP_UnitTestCase` tests on a real WordPress from `web/wp/` with the plugin
  loaded, against a separate database.

```bash
ddev composer test               # both suites
ddev composer test:unit          # unit suite only, no database
ddev composer test:integration   # integration suite only
```

The integration suite uses the `db_tests` database, which `ddev start` creates next to the
site's database. Every run reinstalls the WordPress tables in it, so no cleanup is needed, and
the site's `.env` and database are never touched. Outside DDEV, point the tests at another
database with `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` and
`WP_TESTS_DB_HOST`, as the `PHPUnit` job in GitHub Actions does.

## License

The code is licensed under [GPL-2.0-or-later](LICENSE). Third-party assets (photos,
OpenStreetMap data, fonts) keep their own licenses and are listed with their sources as they
are added.

The project skeleton (`config/`, `web/index.php`, `web/wp-config.php`, the mu-plugin autoloader)
comes from [Bedrock](https://roots.io/bedrock/) by Roots, MIT license:
[licenses/bedrock-LICENSE.md](licenses/bedrock-LICENSE.md).
