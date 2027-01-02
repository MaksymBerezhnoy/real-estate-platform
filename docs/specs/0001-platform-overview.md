# 0001 Platform overview

## Status

- State: Partially implemented (stages 1 and 2 are built, stage 3 "Multisite with an aggregator" is
  planned; one criterion of stage 1, the benchmark on a rented server, is still open)
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #2, #5, #9, #21, #86, #114, #115, #119, #156, #183; `docs/project-plan.md` (all
  sections); `README.md`; `CLAUDE.md`; `docs/prototype/Main.dc.html`, `Catalog.dc.html`,
  `Property.dc.html`, `Map.dc.html`
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0004 Theme design system](0004-theme-design-system.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0007 Environments and deployment](0007-environments-and-deployment.md)
  - every module spec (`0100`-`0106`) and block spec (`1000`-`1009`), see the module map below

---

## Summary

The product is a real estate sales catalog for Kyiv. It lists apartments and houses for sale, in
Ukrainian (default, no address prefix) and English (`/en/`). A visitor filters the catalog, opens
a property with a gallery and a mortgage calculator, describes a home in free words and gets the
catalog filtered, or draws an area on a map. An editor maintains properties in the block editor.
An administrator watches and rebuilds the search index. All agencies, phones, properties and
prices are fictional and come from a seeded generator.

It is built on WordPress as an engineering platform: a Bedrock project, one Composer plugin with
PSR-4 classes (`web/app/plugins/mb-real-estate`), one block theme
(`web/app/themes/mb-real-estate-theme`), nine dynamic Gutenberg blocks, a REST namespace
`mbre/v1`, and a derived index table that answers every search instead of `meta_query`.

This spec is the entry point. It fixes what is true for the whole project: stages, layout, the
plugin bootstrap, the names that are stored in the database, the decisions that are closed, the
rules every feature keeps, and the required versions. Details of each feature live in the spec
that owns it; this file links to them.

---

## Goals

- One catalog of properties for sale with a search that stays in the low milliseconds on 10 to
  100 thousand properties (numbers and method: [0006](0006-quality-gates-and-ci.md)).
- Everything a visitor needs works without JavaScript; scripts only remove page loads.
- The data model, the design tokens and the configuration are in Git, typed and reviewable.
- Every number shown about the project can be reproduced: seeded data, scripted benchmarks.
- Each stage ends in a working state, so the project can stop after any stage.

### Stages

| Stage | Contents | State on `main` |
| --- | --- | --- |
| 1. MVP | Catalog, filters, property page, home page, two languages, generator, index, tests, CI | Built. Open: the benchmark run on a rented server |
| 2. Map and AI search | Search inside a drawn area, free-text phrase turned into filters, automatic deployment of the demo site | Built. The deployment workflow is in the repository but is documented as never run |
| 3. Multisite | A site per agency, the main site searches the whole network through one shared index table | Planned, not started |

### Definition of done by stage

Stage 1, from the definition of done at the end of `docs/project-plan.md`; 19 of 20 are met:

| Criterion | State |
| --- | --- |
| Bedrock installation in Git with a feature-branch workflow | Met |
| Composer plugin with PSR-4 autoloading and PHP 8 classes | Met |
| Gutenberg blocks with dynamic render, InnerBlocks, InspectorControls | Met (nine blocks; the plan counts eight) |
| REST search route with a schema and `permission_callback` | Met |
| PHPCS (WPCS) and PHPStan on every pull request | Met, PHPStan level 6 |
| PHPUnit tests and a Playwright test in CI | Met |
| Index rebuild from WP-CLI and from an admin page | Met |
| k6 load test with thresholds and Lighthouse CI | Met |
| Block theme with the design system in `theme.json`, three screens after the prototype | Met, with the gaps listed in [0005](0005-site-pages-and-templates.md) |
| Filters on the Interactivity API | Met |
| Catalog in two languages through Polylang | Met |
| Generator with plausible distributions and a fixed seed | Met |
| Photo manifest with a download command, 350 descriptions | Met |
| Measurements on 10, 50 and 100 thousand properties | Met |
| Benchmark run on a rented server, numbers in the README | Open: script and instructions exist, the run was not done |
| k6 scenario with a request mix and background saves | Met |
| "Measurement methodology" in the README | Met |
| Photo licenses checked | Met (manifest fields; source pages were not opened one by one) |
| English README with decisions and roadmap | Met |
| 20+ merged pull requests with descriptions | Met |

Stage 2, from the plan. The plan still shows five of the six boxes unchecked; the code state is:

| Criterion | State |
| --- | --- |
| A merge into `main` with green checks updates the demo site; server address and key only in GitHub secrets | Workflow and scripts exist ([0007](0007-environments-and-deployment.md)); not verified by a run |
| Search inside a drawn area with a spatial index | Built ([0100](0100-property-search-index.md), [0102](0102-property-search-api.md)) |
| "Map search" page after the prototype | Built ([1008](1008-property-map.md), [0005](0005-site-pages-and-templates.md)) |
| AI search: model answer checked against the schema, request limit, fallback | Built ([0106](0106-ai-search-phrase-parser.md), [1002](1002-property-search-form.md)) |
| API key only on the server, model answer stubbed in CI | Built ([0106](0106-ai-search-phrase-parser.md)) |
| Playwright scenarios for the map and the AI search | Met (marked in the plan) |

Stage 3, from the plan, nothing is built:

| Criterion | State |
| --- | --- |
| A network of 2-3 agency sites with a shared plugin and theme | Not implemented |
| The aggregator searches one shared index table | Not implemented |

## Non-goals

Decisions already made. Changing any of them is a large deviation that needs the owner's
confirmation and an update of the plan in the same pull request.

- No rentals. Property types are apartment and house only.
- No visitor accounts, requests to an agency, favourites or payments.
- No ACF: meta is registered natively with `register_post_meta` and edited in a React sidebar.
- No custom tables as the primary storage: post meta is the source of truth, the index table is
  a derived copy.
- No Timber, Twig, Blade or Sage: a block theme needs no template engine.
- No Vite: the build is Webpack inside `@wordpress/scripts`.
- No WPML: the free Polylang is enough.
- No headless front end (WPGraphQL, Next.js).
- No SEO plugin and no image conversion plugin: the tags and the WebP sizes are own code
  (decision of the owner, 2026-12-24).
- No server-side cache of search results: the index answers in milliseconds and any saved
  property would make a cache stale.
- No stress test "to failure": CI runs a short load test as a regression guard.
- No real listings scraped from portals: data comes from the generator; OpenStreetMap reference
  data and the photo set keep their own licenses and recorded sources.

---

## User-facing behavior

Map of the screens. Each line names the owning spec; behavior is specified there.

| Screen | Address | Owner |
| --- | --- | --- |
| Home | `/`, `/en/` | [0005](0005-site-pages-and-templates.md); blocks [1007](1007-photo-story.md), [1002](1002-property-search-form.md), [1001](1001-property-grid.md), [1006](1006-agencies-block.md), [1005](1005-mortgage-calculator.md) |
| Catalog | `/properties/` (archive of `mbre_property`) | [0005](0005-site-pages-and-templates.md), [1001](1001-property-grid.md), [1000](1000-property-card.md) |
| Property page | `/property/<slug>/` | [0005](0005-site-pages-and-templates.md); blocks [1003](1003-property-gallery.md), [1004](1004-property-summary.md), [1005](1005-mortgage-calculator.md), [1001](1001-property-grid.md) (similar) |
| Map search | `/map/`, `/en/map-search/` | [1008](1008-property-map.md), [0005](0005-site-pages-and-templates.md) |
| Agencies | `/agencies/`, `/en/real-estate-agencies/` | [1006](1006-agencies-block.md), [0005](0005-site-pages-and-templates.md) |
| Mortgage | `/mortgage/`, `/en/mortgage-calculator/` | [1005](1005-mortgage-calculator.md), [0005](0005-site-pages-and-templates.md) |
| About the project | `/about/`, `/en/about-the-project/` | [0005](0005-site-pages-and-templates.md) |
| 404 | any unknown address | [0005](0005-site-pages-and-templates.md) |
| Header, footer, language switcher | every page | [0004](0004-theme-design-system.md), [0003](0003-languages-and-translations.md) |
| Property editor (fields and photos panels) | block editor of `mbre_property` | [1009](1009-property-editor-panels.md) |
| Tools - Property index | `tools.php?page=mbre-property-index` | [0101](0101-search-index-operations.md) |
| Site Health tests (index, language model) | Tools - Site Health | [0101](0101-search-index-operations.md), [0106](0106-ai-search-phrase-parser.md) |

Roles:

- Visitor: reads, searches, filters, draws an area, uses the calculator. Nothing a visitor does
  changes content; only the AI search stores data of its own (request counters, kept answers,
  the last failure of the provider).
- Editor (WordPress post capabilities): creates and edits properties, their fields and photos.
- Administrator (`manage_options`): index status and rebuild, Site Health.
- Operator (shell): WP-CLI commands `wp mbre generate`, `wp mbre index`, `wp mbre languages`,
  `wp mbre pages`; deployment ([0007](0007-environments-and-deployment.md)).

---

## Data model

### Frozen names

These identifiers are stored in the database or addressed by other code. Renaming one is a data
migration.

| What | Name | Source |
| --- | --- | --- |
| Plugin, text domain | `mb-real-estate` | `web/app/plugins/mb-real-estate/mb-real-estate.php` |
| Theme, text domain | `mb-real-estate-theme` | `web/app/themes/mb-real-estate-theme/style.css` |
| PHP namespace | `MB\RealEstate` (PSR-4 to `src/`) | `web/app/plugins/mb-real-estate/composer.json` |
| Post type | `mbre_property`, permalink base `/property/`, archive `/properties/` | `src/PostTypes/Property.php` |
| Taxonomies | `mbre_property_type`, `mbre_location`, `mbre_agency`, `mbre_feature` | `src/Taxonomies/` |
| Post meta keys | `mbre_price`, `mbre_previous_price`, `mbre_area`, `mbre_rooms`, `mbre_floor`, `mbre_floors_total`, `mbre_latitude`, `mbre_longitude`, `mbre_address`, `mbre_sold` | `src/Meta/MetaKey.php` |
| Term meta keys | `mbre_other_names`, `mbre_phone` | `src/Meta/TermMetaKey.php` |
| REST namespace | `mbre/v1` | `src/Rest/` |
| Index table | `{$wpdb->prefix}mbre_property_index` (build copy with the suffix `_build`) | `src/Search/IndexTable.php` |
| Blocks | `mbre/property-card`, `mbre/property-grid`, `mbre/property-search`, `mbre/property-gallery`, `mbre/property-summary`, `mbre/mortgage-calculator`, `mbre/agencies`, `mbre/photo-story`, `mbre/property-map` | `blocks/*/block.json` |
| Hooks, options, transients, cron hooks | `mbre_*` | owning specs |
| WP-CLI commands | `wp mbre generate`, `wp mbre index`, `wp mbre languages`, `wp mbre pages` | `mb-real-estate.php`, `register_commands()` |
| Constants | `MBRE_VERSION` (`0.1.0`), `MBRE_PLUGIN_FILE`, `MBRE_AI_API_KEY` | `mb-real-estate.php`, `config/application.php` |

Rules for new names:

- The `mbre` prefix goes only on identifiers in the global WordPress space. Inside the
  `MB\RealEstate` namespace classes and functions carry no prefix.
- The `mb_` prefix is never used: it belongs to PHP mbstring functions.
- PHPCS enforces the prefixes `mbre` and `MB\RealEstate` and the two text domains
  (`phpcs.xml.dist`).

### Storage principle

- Post meta registered with `register_post_meta` is the source of truth. The editor, REST,
  revisions and Polylang work on it ([0002](0002-property-data-model.md)).
- The index table is a derived copy for search. It can always be dropped and rebuilt; it has a
  schema version instead of migrations ([0100](0100-property-search-index.md)).
- A property is public when it is published and has no password. Only public properties are in
  the index, the catalog, the feeds and the sitemap ([0002](0002-property-data-model.md)).
- Prices are whole US dollars.

---

## Server-side contract

### Repository layout (Bedrock)

| Path | Contents |
| --- | --- |
| `composer.json`, `composer.lock` | WordPress core (`roots/wordpress`), Polylang, Redis Object Cache and dev tools as pinned dependencies |
| `config/` | Bedrock configuration by environment ([0007](0007-environments-and-deployment.md)) |
| `web/` | Document root: `index.php`, `wp-config.php`, `wp/` (core, not in Git), `app/` (content directory) |
| `web/app/plugins/mb-real-estate/` | The plugin |
| `web/app/themes/mb-real-estate-theme/` | The block theme |
| `web/app/mu-plugins/` | `bedrock-autoloader.php`; `roots/bedrock-disallow-indexing` is installed here by Composer |
| `data/` | Reference data of the generator, the photo manifest, `pages.json` |
| `bin/` | Scripts: photo download, OSM export, benchmarks, deployment, translation helpers |
| `tests/` | Playwright (`e2e/`), Lighthouse (`lighthouse/`), k6 (`load/`) |
| `docs/` | Plan (Russian), prototype, benchmarks, specs |
| `.ddev/`, `.github/` | Local environment and CI ([0007](0007-environments-and-deployment.md), [0006](0006-quality-gates-and-ci.md)) |

WordPress core, third-party plugins and `build/` output are never stored in Git. The Bedrock
skeleton (`config/`, `web/index.php`, `web/wp-config.php`,
`web/app/mu-plugins/bedrock-autoloader.php`) keeps its upstream PSR-12 style and is excluded from
WPCS.

### Plugin bootstrap

Source: `web/app/plugins/mb-real-estate/mb-real-estate.php`, `src/Plugin.php`,
`src/Contracts/Service.php`.

- The main file defines `MBRE_VERSION` and `MBRE_PLUGIN_FILE`. `MBRE_VERSION` equals the
  `Version` header.
- If `vendor/autoload.php` of the plugin is not readable, the plugin registers one admin notice
  ("run composer install") and does nothing else. The site keeps working without the plugin.
- `MB\RealEstate\boot()` runs on `plugins_loaded`. It builds every object by hand (no dependency
  injection library, no singleton, no `Plugin::instance()`), passes the services to
  `new Plugin( ...$services )` and calls `Plugin::boot()`.
- `Contracts\Service` has one method, `register(): void`. A service attaches its hooks only
  there. `Plugin::boot()` calls `register()` once on every service, in the order of the list in
  `boot()`. The constructor of `Plugin` registers nothing.
- A new feature is a class in `src/` that implements `Service` and one line in the list in
  `boot()`. Shared objects (`IndexTable`, `IndexState`, `RowBuilder`, `IndexRebuilder`,
  `PropertySearch`, `PasswordAccess`, the language model) are created once in `boot()` and
  injected through constructors.
- Under WP-CLI (`WP_CLI` defined and true) `boot()` also registers the four `wp mbre` commands.
  `wp mbre pages` reads `data/pages.json` from the project root, which it finds as
  `dirname( WP_CONTENT_DIR, 2 )`.
- The language model key reaches the plugin only as the constant `MBRE_AI_API_KEY`, which
  `config/application.php` sets from `ANTHROPIC_API_KEY`. With an empty key the plugin wires
  `Ai\NoModel` and the AI mode is not offered.

### Plugin lifecycle

| Event | What the plugin does | Source |
| --- | --- | --- |
| Activation | Registers the four taxonomies and the post type, deletes the option `mbre_index_checked_at` so the next request checks the index table, and flushes rewrite rules. If the option `mbre_index_schema_version` exists (not the first activation) it discards an interrupted rebuild and marks the index incomplete, because changes made while the plugin was off are missing. If the index is not complete it schedules one `mbre_fill_index` event | `activate()` in `mb-real-estate.php` |
| Deactivation | Unschedules `mbre_fill_index`, unregisters the post type and the taxonomies, flushes rewrite rules. Data, options and the index table stay | `deactivate()` |
| Deletion | Runs `uninstall.php`, see below | `uninstall.php` |

### Plugin deletion

`web/app/plugins/mb-real-estate/uninstall.php` removes derived data only. Properties, terms,
meta and media are content and stay.

- It runs only when WordPress defines `WP_UNINSTALL_PLUGIN`.
- It does not need the Composer autoloader: it registers a small PSR-4 loader of its own for
  `src/`, so it also works when `vendor/` is missing.
- Order: take the index lock with a 30 second timeout (lets a running rebuild step end; after
  the timeout the removal continues anyway), drop the tables, delete the options and transients,
  release the lock, unschedule the cron hook last.

| Removed | Names |
| --- | --- |
| Tables | `{prefix}mbre_property_index`, `{prefix}mbre_property_index_build`, `{prefix}mbre_property_index_old` |
| Options | `mbre_index_schema_version`, `mbre_index_checked_at`, `mbre_index_incomplete`, `mbre_index_filled`, `mbre_index_skipped`, `mbre_index_rebuilt_at`, `mbre_index_rebuild`, `mbre_photo_metadata`, `mbre_ai_last_failure` |
| Options by pattern | `mbre_ai_limit_*` (request counters of the AI search) |
| Transients | `mbre_index_error`; every `mbre_ai_*` transient with its timeout row |
| Cron | every `mbre_fill_index` event |

Not removed: `<taxonomy>_children` options that WordPress creates for hierarchical taxonomies,
and model answers kept in a persistent object cache (they expire there).

Bedrock sets `DISALLOW_FILE_MODS` everywhere except in the `development` environment, so on a
server the file runs only through `wp plugin uninstall mb-real-estate --deactivate`.

### Module map

One line per namespace under `web/app/plugins/mb-real-estate/src/`.

| Namespace | Responsibility | Owning spec |
| --- | --- | --- |
| `Plugin`, `Contracts\Service` | Service container and the service contract | this spec |
| `Contracts\FilterModel` | Interface that hides the language model provider | [0106](0106-ai-search-phrase-parser.md) |
| `Admin` | Tools - Property index page | [0101](0101-search-index-operations.md) |
| `Ai` | Phrase parser, Claude client, answer cache, request limits, failure log, AI mode offer | [0106](0106-ai-search-phrase-parser.md), [1002](1002-property-search-form.md) |
| `Blocks` | `BlockFinder`, `BlockRegistrar`: registration of built blocks (this spec); `PropertyBreadcrumbs` | this spec, [0005](0005-site-pages-and-templates.md) |
| `Card` | Data and markup of a property card | [1000](1000-property-card.md) |
| `Cli` | `GenerateCommand`, `IndexCommand`, `LanguagesCommand`, `PagesCommand` | [0103](0103-demo-data-generator.md), [0101](0101-search-index-operations.md), [0003](0003-languages-and-translations.md), [0005](0005-site-pages-and-templates.md) |
| `Editor` | Property sidebar script, settings passed to block editor scripts | [1009](1009-property-editor-panels.md) |
| `Generator` | Seeded demo data, reference files, photo library, purge | [0103](0103-demo-data-generator.md) |
| `Grid` | Property grid block data, filters and query; catalog archive, term redirects, public listings; agency list | [1001](1001-property-grid.md), [0005](0005-site-pages-and-templates.md), [1006](1006-agencies-block.md) |
| `I18n` | Text domain, Polylang integration, language setup, core translation fallback | [0003](0003-languages-and-translations.md) |
| `Media` | Property photos, gallery writer, REST field `mbre_photos`, WebP sizes, shared files, cleanup, closed comments | [0104](0104-property-media.md), [1009](1009-property-editor-panels.md) |
| `Meta` | Typed post meta and term meta | [0002](0002-property-data-model.md) |
| `Mortgage` | Mortgage formula | [1005](1005-mortgage-calculator.md) |
| `Pages` | Pages whose text is a theme pattern | [0005](0005-site-pages-and-templates.md) |
| `PostTypes` | `mbre_property` | [0002](0002-property-data-model.md) |
| `Rest` | `PropertiesController` ([0102](0102-property-search-api.md)), `IndexController` ([0101](0101-search-index-operations.md)), `ParseController` ([0106](0106-ai-search-phrase-parser.md)), `PasswordAccess` and `ProtectedTerms` ([0002](0002-property-data-model.md)) | see cell |
| `Search` | Index table, schema, state, row building, synchronization, rebuild, background fill ([0100](0100-property-search-index.md)); status and health ([0101](0101-search-index-operations.md)); `PropertySearch`, criteria, polygon, sort, text ([0102](0102-property-search-api.md)) | see cell |
| `Seo` | Robots rules, descriptions, canonical, alternates, schema.org, social tags | [0105](0105-seo.md) |
| `Support` | `BatchMemory` (frees memory in long batch runs), `LocalNumber` (number formatting) | this spec; used by the index rebuild, the generator, the card, the grid, the agencies block and the SEO tags |
| `Taxonomies` | Four taxonomies and the terms of a property | [0002](0002-property-data-model.md) |

### REST routes of the namespace `mbre/v1`

Every route declares a `permission_callback`. Parameters and responses are in the owning spec.

| Route | Method | Permission | Owner |
| --- | --- | --- | --- |
| `/mbre/v1/properties` | GET | public (`__return_true`), read only | [0102](0102-property-search-api.md) |
| `/mbre/v1/search/parse` | POST | public (`__return_true`), rate limited | [0106](0106-ai-search-phrase-parser.md) |
| `/mbre/v1/index` | GET | `manage_options` | [0101](0101-search-index-operations.md) |
| `/mbre/v1/index/rebuild` | POST | `manage_options` | [0101](0101-search-index-operations.md) |
| `/mbre/v1/index/rebuild/step` | POST | `manage_options` | [0101](0101-search-index-operations.md) |

The plugin also adds the REST field `mbre_photos` to the core route of the post type
([0104](0104-property-media.md)).

### Required versions

| Component | Required | Used | Declared in |
| --- | --- | --- | --- |
| PHP | 8.3 or later | 8.3 | root and plugin `composer.json` (`>=8.3`), plugin and theme headers (`Requires PHP: 8.3`), `.ddev/config.yaml`, CI |
| WordPress | 7.0 or later (first version with `core/breadcrumbs`) | 7.2 pinned | plugin header, theme header, `minimum_wp_version` in `phpcs.xml.dist`; `roots/wordpress` in `composer.json` |
| Database | not declared in code | MariaDB 10.11 (DDEV, CI), MySQL 8.4 (second PHPUnit job in CI) | `.ddev/config.yaml`, `.github/workflows/ci.yml` |
| Node.js | 24, build time only | 24 | `.nvmrc`, `engines` in `package.json`, `.ddev/config.yaml` |
| Polylang (free) | optional at run time; without it the site has one language | `^3.9` | `composer.json` |
| Redis Object Cache | optional | `^3.1` | `composer.json` |
| `@wordpress/scripts` | build time | `^38.0.1` | `package.json` |
| Leaflet | bundled with the map block | `1.9.4` | `package.json` |
| PHPUnit | dev | 9.6 (the WordPress test library does not run on 10+) | `composer.json`, `phpunit.xml.dist` |

The three WordPress minimums (plugin header, theme header, PHPCS) must be equal.

---

## Admin area/Editor contract

Editor and admin scripts are not blocks. They are extra Webpack entries and are enqueued by PHP
services.

| Script | Source entry | Built file | Handle | Loaded by | Owner |
| --- | --- | --- | --- | --- | --- |
| Property sidebar (fields and photos panels) | `editor/property-panel/index.js` | `build/editor/property-panel.js`, `.css`, `.asset.php` | `mbre-property-panel` | `Editor\PropertyPanel` on `enqueue_block_editor_assets`, only on the `mbre_property` screen | [1009](1009-property-editor-panels.md) |
| Tools - Property index | `admin/index-page/index.js` | `build/admin/index-page.js`, `.asset.php` | `mbre-index-page` | `Admin\IndexPage` on `admin_enqueue_scripts`; menu slug `mbre-property-index`, capability `manage_options` | [0101](0101-search-index-operations.md) |

- Both services skip silently when the built asset file is missing.
- Both call `wp_set_script_translations()` with the domain `mb-real-estate` and the plugin
  `languages/` directory.
- `editor/heading-options.js` and `editor/server-preview/` are shared modules imported by block
  editor scripts; they are not entries.
- `Editor\BlockSettings` passes server limits and sort orders to block editor scripts on
  `enqueue_block_editor_assets` ([1009](1009-property-editor-panels.md)).

---

## Frontend/runtime contract

### Block build and registration

Source: `web/app/plugins/mb-real-estate/package.json`, `webpack.config.js`,
`src/Blocks/BlockFinder.php`, `src/Blocks/BlockRegistrar.php`.

- `npm run build` runs `wp-scripts build --source-path=blocks --output-path=build
  --webpack-copy-php --experimental-modules`. `npm run start` is the watching variant.
- Each directory in `blocks/` with a `block.json` becomes `build/<directory>/`.
- `webpack.config.js` adds two script entries (`admin/index-page`, `editor/property-panel`) and
  one script module entry (`property-search/request`, loaded by the search form only when a
  phrase is sent in the AI mode).
- `BlockRegistrar` runs on `init`. It calls `register_block_type()` for every directory that
  matches `build/*/block.json`. A new block needs no PHP registration code. A checkout without a
  build keeps working, without the project's blocks.
- Blocks that need services get a render callback from PHP instead of `render` in `block.json`.
  Today that is `property-grid` (`Grid\PropertyGrid::render`), which also sets
  `skip_inner_blocks`.
- All nine blocks are dynamic: eight name `render.php` in `block.json`, `property-grid` uses the
  callback. Every block has `editorScript` and `style`; six have a `viewScriptModule`
  (`mortgage-calculator`, `photo-story`, `property-gallery`, `property-grid`, `property-map`,
  `property-search`).
- `@wordpress/*` packages are provided by WordPress and are not in `package.json`. ESLint
  requires the text domain `mb-real-estate` in every translation call
  (`eslint.config.cjs`).

### Rules for front-end code

- Blocks take colors, fonts and spacing only from `theme.json` through WordPress CSS variables
  (`--wp--preset--*`). The theme switches off custom colors, custom font sizes, custom spacing
  and the default palette ([0004](0004-theme-design-system.md)).
- A class used as a JavaScript hook is separate from styling classes and ends with `__js`
  (`snake_case`, for example `mbre_search_phrase__js`). A `__js` class is never styled; a styling
  class is never selected from JavaScript.
- Interactive blocks use the Interactivity API. Filter state lives in the URL; the same form
  works with a page load when scripts are off ([1001](1001-property-grid.md)).
- JavaScript uses `const` by default, `let` only for reassigned variables, never `var`. React
  components reach DOM nodes through refs.
- The build goes through `@wordpress/scripts` only.

---

## Extensibility

Project-level hooks that other code may rely on. Arguments and behavior are in the owning spec.

| Hook | Kind | Owner |
| --- | --- | --- |
| `mbre_search_cache_max_age` | filter | [0102](0102-property-search-api.md) |
| `mbre_index_rebuilt`, `mbre_index_recreated`, `mbre_index_needs_rebuild`, `mbre_index_is_complete` | actions | [0100](0100-property-search-index.md) |
| `mbre_fill_index` | cron hook | [0100](0100-property-search-index.md) |
| `mbre_ai_search_offered`, `mbre_ai_model` | filters | [0106](0106-ai-search-phrase-parser.md), [1002](1002-property-search-form.md) |
| `mbre_map_url` | filter, filled by the theme | [1001](1001-property-grid.md), [0005](0005-site-pages-and-templates.md) |
| `mbre_social_image` | filter, filled by the theme | [0105](0105-seo.md) |
| `mbre_grid_page_shown`, `mbre_page_described` | actions | [1001](1001-property-grid.md), [0105](0105-seo.md) |

---

## Performance considerations

- Search never uses `meta_query`. `PropertySearch` reads one row per property from the index
  table; the REST route and the server render of the grid call the same service.
- While the index is not filled, search answers 503 instead of an empty catalog. A grid without
  filters falls back to `WP_Query`.
- Block registration globs `build/` and parses each `block.json` on every request. Accepted for
  nine blocks.
- Budgets, load test thresholds and Lighthouse limits are in
  [0006](0006-quality-gates-and-ci.md).

---

## Security considerations

Rules every feature keeps:

- Sanitize on input, escape on output. Values reach SQL only through `$wpdb->prepare()`. PHPCS
  checks both; every exception in code carries a comment that says why it is safe.
- Every REST route has a `permission_callback`. Public routes only read (the phrase parser also
  counts requests). State-changing routes require a capability; the REST nonce is checked by
  WordPress core for cookie requests, the plugin adds none of its own.
- Every PHP file of the plugin and the theme starts with `defined( 'ABSPATH' ) || exit;` as the
  first executed statement, so it does nothing when opened by its address. `uninstall.php`
  checks `WP_UNINSTALL_PLUGIN` instead. Excluded by design: `build/`, `languages/`, `tests/`,
  `vendor/`, `node_modules/`.
- `tests/bootstrap.php` of the plugin exits unless PHP runs on the command line.
- User-facing strings are English source strings in translation functions with the domain
  `mb-real-estate` (plugin) or `mb-real-estate-theme` (theme). Repository files are English
  only; `docs/project-plan.md` is the one Russian file.
- The language model API key lives only in `.env` and the constant `MBRE_AI_API_KEY`. It never
  reaches code, logs or the browser.
- The repository is public: no secrets, no commercial code or data, no real personal data.
  `.env` is never committed. Every third-party asset has a recorded source and license
  (`data/README.md`, the theme's `assets/images/README.md`, `licenses/`).
- Properties use the capabilities of posts. Comments are closed on photos attached to a
  property ([0104](0104-property-media.md)).
- Points that belong to the server and are not covered by code (request limits, HTTPS headers,
  refusing `.php` under `web/app/`) are listed in the README, "Before going to production".

---

## Known limits and open decisions

Accepted limits:

- The service list in `boot()` is one long hand-written list. A dependency injection library was
  rejected on purpose: a plain list is easier to read.
- The plugin has its own `composer.json` and `vendor/`, installed by the root
  `post-install-cmd`. The cost is a second autoloader.
- Uninstall has one race: a cron process between two steps of the background fill can still
  leave an event, a build table or the run option after the removal. Content is not at risk
  (#86).
- On Multisite `uninstall.php` cleans only the current site. The loop over sites is a stage 3
  task.
- WordPress 7.0 is the declared minimum, but CI runs only the pinned 7.2. An API newer than 7.0
  is caught only by PHPCS deprecation checks and review (#119). The editor on 7.0 was never
  opened in a browser.
- Template changes saved in the Site Editor live in the database, not in Git.
- Two rules exist in both PHP and JavaScript (the mortgage formula, the floor check); shared
  fixtures keep them equal.

Gaps against the plan:

- The plan lists seven blocks in "what we build" and eight in the definition of done; `main` has
  nine (`mbre/photo-story` and `mbre/property-map` were added).
- The plan's architecture tree does not list the namespaces `Contracts`, `Generator`, `I18n`,
  `Media`, `Pages` and `Seo`, which exist in `src/`.
- The plan names an option `mbre_settings` as an example; no such option exists.
- The plan's technology table names PSR-12 for PHP. Own code follows WPCS; PSR-12 applies only
  to the Bedrock skeleton.
- The plan's stage 2 checklist is not updated: five of six boxes are unchecked although the
  features are merged.
- The home search form has no area and lowest-price filters; the catalog filter panel has both
  ([1001](1001-property-grid.md), [1002](1002-property-search-form.md)).
- The property page has less than the prototype (no construction year, no table of details):
  the data model has no such fields ([0005](0005-site-pages-and-templates.md)).

Open decisions for the owner:

- Run the benchmark on a rented server (`bin/setup-benchmark-server.sh`,
  `docs/benchmarks/vps.md`); the README keeps the place for the numbers.
- Create the GitHub environment, secrets and the enable variable so the deployment workflow can
  run for the first time ([0007](0007-environments-and-deployment.md)).
- Raise PHPStan above level 6. Proposal after stage 1: level 8 for production code first (a
  trial run found about 60 errors outside tests), tests later with typed factory wrappers
  ([0006](0006-quality-gates-and-ci.md)).
- Stage 3 scope, nothing started: Bedrock in Multisite mode with network activation, a `blog_id`
  column and one index table for the network, the aggregator on the main site, the agencies
  block reading from the network, `uninstall.php` over all sites. Only groundwork exists: the
  index synchronization queues changes by site ID and a `multisite` PHPUnit suite covers it.
- Agencies are taxonomy terms until stage 3, when each agency becomes a site. Accounts for
  agencies need a `capability_type` of their own first.
- Three Polylang rules wait for confirmation: one password for all language versions of a
  property, translating only what the user may edit, and a contributor changing numbers of a
  published property through a translation link ([0003](0003-languages-and-translations.md)).
- Agency names stay Ukrainian on English pages; noticed, not decided
  ([0003](0003-languages-and-translations.md)).
- Features (`mbre_feature`) are not part of the AI search; postponed by the owner on 2026-12-27
  ([0106](0106-ai-search-phrase-parser.md)).
- An SEO plugin would duplicate the tags of `src/Seo/`; giving way to it is a roadmap item
  ([0105](0105-seo.md)).

Never verified:

- A real phone with touch, a screen reader, Safari and Firefox by hand.
- Deleting the plugin on a real site (`wp plugin uninstall`); the test includes the same file.
- A real network of sites.
- The clean-install commands run one after another on a real server
  ([0007](0007-environments-and-deployment.md)).

---

## Acceptance criteria

- [x] `Plugin::boot()` calls `register()` once on every service, in the given order, and the
  constructor registers nothing (`web/app/plugins/mb-real-estate/tests/Unit/PluginTest.php`).
- [x] The plugin boots on `plugins_loaded` and registers its services once
  (`web/app/plugins/mb-real-estate/tests/Integration/PluginLoadedTest.php`).
- [x] `MBRE_VERSION` equals the `Version` header of the plugin
  (`web/app/plugins/mb-real-estate/tests/Integration/PluginLoadedTest.php`).
- [ ] Without the plugin's `vendor/autoload.php` the plugin shows an admin notice and registers
  nothing else (no automated test).
- [x] `BlockFinder` returns exactly the directories of `build/` that contain a `block.json` and
  nothing for a missing directory
  (`web/app/plugins/mb-real-estate/tests/Unit/Blocks/BlockFinderTest.php`).
- [x] `BlockRegistrar` registers every built block on `init`, passes the render callback of a
  block that needs services, and ignores a missing build directory
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/BlockRegistrarTest.php`).
- [x] Every PHP file of the plugin and the theme stops before any other code when WordPress is
  not loaded (`web/app/plugins/mb-real-estate/tests/Unit/DirectAccessTest.php`,
  `tests/e2e/server.spec.js`).
- [x] The test bootstrap does nothing when it is opened by its address
  (`tests/e2e/server.spec.js`).
- [x] The minimum WordPress version is the same in the plugin header, the theme header and
  `phpcs.xml.dist`
  (`web/app/plugins/mb-real-estate/tests/Unit/MinimumWordPressVersionTest.php`).
- [x] Deleting the plugin removes every index table, every option with the `mbre_` prefix, the
  error transient and the cron event, and keeps properties, meta, terms and attachments
  (`web/app/plugins/mb-real-estate/tests/Integration/UninstallTest.php`).
- [x] The removal takes the lock first, then tables, options, unlock, and the cron event last
  (`web/app/plugins/mb-real-estate/tests/Integration/UninstallTest.php`).
- [x] `uninstall.php` works without the Composer autoloader of the plugin
  (`web/app/plugins/mb-real-estate/tests/Unit/UninstallTest.php`).
- [x] Activation after a deactivation marks an existing index incomplete and schedules the
  background fill; deactivation unschedules it
  (`web/app/plugins/mb-real-estate/tests/Integration/Search/BackgroundFillTest.php`).
- [x] PHP code of the plugin and the theme passes WPCS with the prefixes `mbre` and
  `MB\RealEstate` and the two text domains (CI job `PHPCS`, `phpcs.xml.dist`).
- [x] PHP code passes PHPStan level 6 (CI job `PHPStan`, `phpstan.neon.dist`).
- [x] JavaScript translation calls use the text domain `mb-real-estate` (CI job `Blocks`,
  `web/app/plugins/mb-real-estate/eslint.config.cjs`).
- [ ] Every route of `mbre/v1` declares a `permission_callback` (no dedicated automated test;
  the routes are listed above from the code).
- [ ] No `__js` class is styled and no styling class is selected from JavaScript (no automated
  test).
- [ ] Blocks take colors, fonts and spacing only from `theme.json` presets (no automated test
  for the rule as a whole).
- [ ] The benchmark was run on a rented server and its numbers are in the README (not
  implemented: the run was not done).
- [ ] A network of 2-3 agency sites shares the plugin and the theme (not implemented).
- [ ] The main site searches every agency site through one shared index table (not
  implemented).
- [ ] `uninstall.php` cleans every site of a network (not implemented).
