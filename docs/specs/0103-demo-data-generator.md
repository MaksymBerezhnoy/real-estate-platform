# 0103 Demo data generator

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #1, #3, #6, #11, #13, #14, #15, #16, #17, #18, #55, #60, #88, #103, #128, #137, #143,
  #175; `docs/project-plan.md`, the generator table of the section on plausible data and
  measurements and the tasks of week 2; `data/README.md`
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0007 Environments and deployment](0007-environments-and-deployment.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0101 Search index operations](0101-search-index-operations.md)
  - [0104 Property media](0104-property-media.md)

---

## Summary

The catalog has no real listings. One WP-CLI command, `wp mbre generate`, fills it with fictional
properties that behave like real ones: unequal districts, prices that follow the district and the
area, real Kyiv streets with coordinates, 350 different texts, photo galleries, a two-year listing
history and, on a site with two languages, an English version of every property.

This spec is the contract of that command (`src/Cli/GenerateCommand.php`, `src/Generator/` in the
plugin `web/app/plugins/mb-real-estate`) and of the reference data it reads (`data/` in the
repository root, with the scripts `bin/download-photos.sh`, `bin/export-osm.php` and
`bin/check-descriptions.php`).

The generator writes ordinary posts, meta, terms and attachments through the WordPress API. It
owns no table. What the meta keys and taxonomies mean is in 0002, how photos are stored and served
in 0104, how the search index follows the writes in 0100.

---

## Goals

- One command creates a catalog of any size from 1 to 1,000,000 properties.
- The data is plausible: filters cut off different shares, as in a real catalog, so indexes and
  measurements work under real conditions.
- A run can be repeated: the same seed, count, reference date, reference data and languages give
  the same properties.
- The database grows to a real size (hundreds of thousands of attachments) while the disk holds
  one copy of each photo.
- A wrong argument or wrong reference data stops the command before `--reset` deletes anything.
- Every third-party asset has a recorded source and license. Everything else is fictional and
  marked as such.

## Non-goals

- No import of real listings. Scraping property portals breaks their terms and touches personal
  data (plan decision).
- No market statistics. The weights and prices in `data/market.json` are rough estimates.
- No rentals and no property types other than apartment and house (project decision).
- No marker on generated properties and no selective cleanup: `--reset` deletes every property.
- No update of existing properties: a run only adds. Existing properties get no English version,
  no alternative texts and no new image sizes.
- No validation of the contents of the reference files beyond what is listed below.
- No rebuild of the search index and no page creation: see 0101 and 0005.

---

## User-facing behavior

The user is an operator with shell access. The command runs only under WP-CLI
(`mb-real-estate.php` registers it when `WP_CLI` is defined).

```bash
bin/download-photos.sh
wp mbre generate --count=10000 --seed=42
wp mbre generate --count=10000 --seed=42 --today=2026-12-01 --reset --yes
wp mbre generate --count=0 --reset
```

- A plain run adds `--count` properties to what exists. A second run with the same arguments
  creates the same properties again, as duplicates.
- With `--reset` the command first asks `Delete all N properties with their galleries?` (with
  ` in all languages` after "properties" when English versions are possible). `--yes` skips the
  question. Any answer but yes ends the process at the question and nothing is deleted or created.
  In an empty catalog there is no question.
- Progress bars: `Deleting properties` (one tick per deleted post) and `Generating properties`
  (one tick per property, a pair of language versions is one tick).
- On success:
  `Success: Created N properties[, each in Ukrainian and English,] with seed S in T s, peak memory M MB.`
  A run with `--count=0 --reset` prints no success line.
- After any run that wrote or deleted properties the command logs
  `Refreshed table statistics: X of 4 tables.`, with one warning
  `Could not analyze <table>: <error>` per failed table.
- Any error is printed by `WP_CLI::error()` and the process exits with code 1. A success exits
  with 0. When the error comes after a reset that deleted something, the message ends with
  ` The reset has already deleted the old properties; complete new ones: X of N.`

---

## Data model

### Reference data files

The default directory is `data/` in the project root (`dirname( WP_CONTENT_DIR, 2 ) . '/data'`);
`--data-dir` replaces it. The generator reads these files and these fields. Other fields are
documentation for people (`data/README.md` describes all of them).

| File | Read by | Fields the code reads |
| --- | --- | --- |
| `market.json` | `Generator\Reference` | `city.slug`, `city.name_<lang>`; `property_types[]`: `slug`, `name_<lang>`, `weight`, `title_format_<lang>`; `districts[]`: `slug`, `price_per_m2`, `apartment_weight`, `house_weight`, optional `other_names_<lang>`; `agencies[]`: `slug`, `name_<lang>`, `weight`, optional `phone` |
| `features.json` | `Generator\Reference` | `features[]`: `key`, `slug`, `name_<lang>` (33 features) |
| `osm/districts.geojson` | `Reference`, `Generator\StreetMap` | `properties.slug`, `properties.name_<lang>`, `geometry.coordinates` (MultiPolygon), 10 districts |
| `osm/water.geojson` | `StreetMap` | `geometry.coordinates` (MultiPolygon), 214 areas |
| `osm/streets.geojson` | `StreetMap` | `properties.district`, `name_uk`, `name_en`, `highway`; `geometry.coordinates` (MultiLineString), 2,811 features |
| `descriptions/descriptions.json` | `Generator\Descriptions` | `metadata.size_classes`; `descriptions[]`: `type`, `rooms`, `sizes`, `floor`, `storeys`, `features`, `uk`, `en` (350 records: 230 apartments, 120 houses) |
| `photos.json` | `Generator\PhotoLibrary` | `photos[]`: `file`, `category`, `sha256`; `categories.<category>.alt_<lang>` (151 photos) |
| `photos/*.jpg` | `PhotoLibrary` | The files of the manifest. Not in Git (`/data/photos/` is ignored), downloaded by `bin/download-photos.sh` |

`<lang>` is `uk` or `en`. All files are read by `Generator\JsonFile::read()`, which throws
`Reference file "<path>" is missing.` or `Reference file "<path>" is not valid JSON: <error>`.

Rules the files must keep:

- The property type slugs are exactly `apartment` and `house`: the room, area, floor and photo
  tables of the code are keyed by them (`PropertySampler::APARTMENT`, `PropertySampler::HOUSE`).
- Every type has a non-empty `title_format_<lang>` for each language in use, otherwise
  `Property type "<slug>" has no "title_format_<lang>" in market.json.` The format is a `sprintf`
  format with three arguments: rooms, address label, area. Current English formats:
  `%1$d-room apartment, %2$s` and `House %3$s m², %2$s`.
- Every district of `market.json` has a feature with the same `slug` in `districts.geojson`,
  otherwise `District "<slug>" has no boundary in districts.geojson.` The district name comes from
  the GeoJSON (`Darnytskyi District`), not from `market.json`.
- The feature keys of `features.json` cover every key used in `descriptions[].features`.
- GeoJSON coordinates are WGS 84, `[longitude, latitude]`.

Current market reference (`data/market.json`, currency USD):

| District slug | USD per m2 | Apartment weight | House weight | Other name (en) |
| --- | ---: | ---: | ---: | --- |
| `darnytskyi` | 1200 | 15 | 20 | Darnytsia |
| `desnianskyi` | 950 | 13 | 12 | |
| `dniprovskyi` | 1250 | 12 | 4 | |
| `holosiivskyi` | 1750 | 12 | 22 | Holosiievo |
| `obolonskyi` | 1500 | 10 | 8 | Obolon |
| `pecherskyi` | 2900 | 4 | 1 | |
| `podilskyi` | 1650 | 6 | 8 | |
| `shevchenkivskyi` | 2300 | 9 | 2 | |
| `solomianskyi` | 1400 | 9 | 7 | Solomianka |
| `sviatoshynskyi` | 1100 | 10 | 16 | |

Type weights: apartment 85, house 15. There are 20 fictional agencies with weights from 18 to 1
(four large ones hold 52 of 85). Their phones have the form `+380 44 000-NN-NN`: a Kyiv number
never starts with a zero after the code 44, so nobody can own one.

### Reference terms

`Generator::seed_terms()` creates the missing terms by slug before the first property. A term
that exists is not changed, and a term meta is written only when the term has none
(`metadata_exists`), so an editor's changes survive the next run.

| Taxonomy | Terms | Slug | Term meta |
| --- | --- | --- | --- |
| `mbre_location` | The city, then 10 districts as its children | `kyiv`, district slug | `mbre_other_names` on a district, when the file has one |
| `mbre_property_type` | 2 | `apartment`, `house` | |
| `mbre_agency` | 20 | agency slug | `mbre_phone` |
| `mbre_feature` | 33 | `slug` of `features.json` (hyphens; the `key` has underscores) | |

When English versions are possible (see "Languages"), every location, type and feature term gets
an English term once, with the slug `<slug>-en`, the English name, the English parent and its own
`mbre_other_names`, linked through Polylang. Agencies are shared by both languages.

### What one property is

`Generator::insert()` writes one post per language version with `wp_insert_post()`.

| Field | Value |
| --- | --- |
| `post_type` | `mbre_property` |
| `post_status` | `publish`, or `draft` for about 3% |
| `post_date` | The sampled listing date, in site time |
| `post_title` | The title format of the type with rooms, address label and area |
| `post_content` | One paragraph block with the escaped description text |
| `post_name` | `<type>-<district>-<number>`, the number is the index plus 1 in six digits; the English version adds `-en`. Example: `apartment-obolonskyi-000002` |
| Meta | All ten keys of `Meta\MetaKey`: `mbre_price`, `mbre_previous_price` (0 when there is none), `mbre_sold`, `mbre_area`, `mbre_rooms`, `mbre_floor`, `mbre_floors_total`, `mbre_address`, `mbre_latitude`, `mbre_longitude` |
| Terms | One `mbre_property_type`, one `mbre_location` (the district, not the city), one `mbre_agency`, and the `mbre_feature` terms of the chosen text (1 to 9) |
| Language | With English versions: set by `pll_set_post_language()` before the terms |

`post_modified` is the time of the run. Post, term and attachment IDs are not part of the contract.

### Parameters and their distributions

`Generator\PropertySampler::sample()` draws, in this order, from the `parameters` stream:

| Parameter | Rule |
| --- | --- |
| Type | By `weight` of `market.json` |
| District | By `apartment_weight` or `house_weight` |
| Rooms | Apartment: 1 (32), 2 (38), 3 (22), 4 (6), 5 (2). House: 3 (20), 4 (35), 5 (28), 6 (12), 7 (5) |
| Area, m2 | Mean of two uniform draws inside the range of the room count, rounded to 0.1. Apartment: 24-48, 44-75, 62-110, 85-150, 120-220. House: 85-190, 105-260, 130-330, 205-380, 300-450 |
| Price, USD | area x district price per m2 x 0.6 for a house x a factor (mean of two uniform draws in 0.75-1.3), rounded to 500 |
| Floors in the building | Apartment: 5 (18), 9 (26), 12 (8), 16 (20), 22 (10), 25 (12), 33 (6). House storeys by area: from 300 m2 2 (70) or 3 (30); from 200 m2 1 (10), 2 (75), 3 (15); from 120 m2 1 (30), 2 (70); below 1 (55), 2 (45) |
| Agency | By `weight` |
| Floor | Apartment: uniform from 1 to the floors of the building. House: 0 |

Numbers in brackets are weights. The floor never exceeds the height of the building.

### Addresses and coordinates

`Generator\StreetMap::locate()` uses the `address` stream:

1. It picks one line of a street of the district, weighted by its length in meters. For an
   apartment a street whose English name starts with a digit has weight 0 (numbered streets are
   garden plots). For a house only the classes `residential` and `living_street` have a weight.
2. It takes a uniform distance along the line, a side and a setback of 15 to 40 m, and computes
   the point (`Generator\Geometry::point_along()`, flat approximation with 111,320 m per degree).
3. The point must be inside the district polygon (holes excluded) and outside every water
   polygon. Otherwise it tries again, up to 50 times, then throws
   `No address found in district "<slug>".`
4. The house number is `2 * floor( distance / 50 ) + 1 + side`: it grows along the line, odd on
   one side and even on the other.

The address label is `<street name>, <number>`, stored in `mbre_address` in the language of the
version (`name_uk` or `name_en`). Coordinates are rounded to 5 decimal places. Both apostrophes of
the source become U+2019. The feature named `Viiskove mistechko 161` is skipped: it is tagged as
a street but is not an address.

### Descriptions and features

`Generator\Descriptions::pick()` uses the `description` stream and picks uniformly among the
records that fit:

- the same `type`, rooms inside `rooms`, the size class of the area in `sizes` (classes from
  `metadata.size_classes`: apartment `xs` below 35 m2, `s` 35-55, `m` 55-80, `l` 80-120, `xl`
  from 120; house `s` below 120, `m` 120-200, `l` 200-300, `xl` from 300);
- a house record (`storeys` not null): the storeys of the house inside `storeys`;
- an apartment record: `floor` `low` needs floor 3 or lower, `high` floor 6 or higher, `top` the
  last floor; a text with the feature `low_rise_building` needs a building of up to 5 floors,
  with `historic_building` up to 9.

When nothing fits: `No description for a <type> with <rooms> rooms and <area> m2.` The record
gives the Ukrainian text, the English text and the feature keys; the features become the
`mbre_feature` terms, so the text and the feature list never disagree.

Rules of the texts themselves (checked by `php bin/check-descriptions.php`, exit code 1 on a
failure; `--file=PATH` checks another file, `--phrases` lists repeated phrases): 300 to 500
records, unique ids, known tag values, 60 to 160 words per language, no digit, currency, area
unit, link, contact, district or neighbourhood name, no Cyrillic in English and no Latin words or
Russian letters in Ukrainian, no two texts that are equal, start with the same four words or
share more than 20% of their five-word phrases, at least ten texts for every room and size
combination of `metadata.combinations`.

The texts were written by a language model (Claude) for this repository and proofread
selectively. This is recorded in `metadata.generated` (`true`) and `metadata.generated_note` of
the file and in `data/README.md`. The pages do not show the mark next to a description.

### Listing history

`Generator\HistorySampler::sample()` uses the `history` stream and the reference date `--today`:

| What | Rule |
| --- | --- |
| Age | 1 to 729 days before the reference date; the number of listings falls linearly with the age, so the newest listing is from the day before and no day stands out |
| Time of day | Uniform between 08:00 and 21:00 |
| Draft | 3% |
| Sold | Never a draft. The share grows linearly with the age from 4% to 34% (`4 + 30 * age / 730`) |
| Previous price | 22% of the listings that are at least 14 days old. The price was reduced by 3% to 15%: previous = current / (1 - reduction), rounded to 500 USD and at least 500 above the current price. Otherwise 0 |

A sold property stays published and has no sale date. On the recorded runs with seed 42, 9,698 of
10,000, 48,536 of 50,000 and 97,063 of 100,000 properties are published
(`docs/benchmarks/scaling.md`).

### Galleries

Without `--skip-photos` every property gets a gallery of 8 to 15 photos
(`Generator\GalleryPlanner`, the `photos` stream):

- one photo of each of five categories: the facade of the type (`apartment-building` or
  `house-facade`), `living-room`, `kitchen`, `bedroom`, `bathroom`;
- then extra photos by weight until the target is reached: facade 1, living room 3, kitchen 2,
  bedroom 3, bathroom 2; never more bedrooms than rooms, never a photo twice, and a small photo
  set gives a shorter gallery;
- order: a house opens with its facade, an apartment with a living room and shows its facade
  second, then living rooms, kitchens, bedrooms, bathrooms.

The first photo of a published, unsold property is chosen by `Generator\CoverPlanner`: the
properties of each type are sorted from the newest, and the photos of the opening category are
handed out in turn (`place % photos`). So in the list of the newest properties of a type every
photo of the category (30 living rooms, 24 house facades) is a cover once before the first one
repeats. Drafts and sold properties get a random first photo.

`PhotoLibrary::attach()` writes one attachment per photo and language version:

| Field | Value |
| --- | --- |
| `post_parent` | The property |
| `menu_order` | Position in the gallery, from 0 |
| `post_title` | The title of the property |
| `post_name` | `<property slug>-photo-<NN>`, from 01 |
| `post_mime_type` | `image/jpeg` |
| Attached file | The shared file `mbre-photos/<file>` in the uploads directory |
| `_wp_attachment_image_alt` | `alt_<lang>` of the category, such as `Kitchen` (written with `add_post_meta()`) |
| Attachment metadata | The cached metadata of the shared file, with its sizes |

The first attachment becomes the featured image. Both language versions have the same photos in
the same order, each with attachments of its own, because the alternative text belongs to the
attachment. The four `city-panorama` photos of the manifest are imported with the set but never
enter a gallery.

### Shared photo files and the `mbre_photo_metadata` option

`PhotoLibrary::import()` copies each photo of the manifest once to
`<uploads>/mbre-photos/<file>` (`Media\SharedPhotos::DIRECTORY`) and creates the registered image
sizes once per file. The result is cached in the option `mbre_photo_metadata` (not autoloaded):

```json
{ "<file>": { "sha256": "<checksum of the manifest>", "type": "image/webp",
              "metadata": { "width": 1920, "height": 1280, "file": "mbre-photos/<file>",
                            "filesize": 0, "sizes": {} } } }
```

A photo is copied and resized again when its entry is missing, the checksum of the manifest
differs, the type of the sizes differs from what the server produces now
(`Media\WebpSizes::type()`), or the file is not in the uploads directory. The entry of a photo is
removed before the copy and saved after its sizes exist, so a stopped import leaves no entry that
describes another file. The option is a cache: deleting it only repeats the image work. The
plugin's uninstall deletes it; the files stay.

Formats of the sizes, the protection of shared files from deletion and the removal of a gallery
with its property are the contract of 0104.

### Languages

`Generator\EnglishVersions::are_possible()` is true when Polylang is active, its default language
is `uk` and `en` is among its languages. Then:

- every property gets an English post with the same numbers, flags and dates, an English title,
  address and text and English terms;
- `--count` counts properties, so there are twice as many posts and attachments;
- per property the order is: Ukrainian post with its terms, its gallery, English post, its
  gallery, then the link (`pll_save_post_translations()`, verified by reading it back). A run that
  stops in the middle leaves complete properties; the last one may lack photos, its other
  language or the link;
- the Ukrainian properties are the same as on a site without English.

With another default language, or without Polylang, no English version is created and the command
works in one language.

### Determinism

`Generator\Dice::stream( seed, index, aspect )` seeds a Mersenne Twister with
`crc32( "<seed>:<index>:<aspect>" )`. The aspects are `parameters`, `address`, `description`,
`history` and `photos`. Each property has its own stream per aspect, so a change in one aspect
does not move the values of another, and property number N is the same for any `--count`.

Decided by seed, index and the reference data: all parameters, the address, the text and
features, the age, status and previous price, the gallery plan.

Also decided by other inputs:

- `--today` shifts every date. Without it the current site date is used, so a run on another day
  gives other dates and nothing else.
- `--count` and `--today` decide the covers, because they are ranked among all properties.
- The photo set (the number of photos per category) decides galleries and covers.
- The languages of the site decide whether English versions exist.

Not reproducible: database IDs, `post_modified`, and slugs when the catalog already holds
properties with the same slugs.

### Licenses and sources

Recorded in `data/README.md`, in the files themselves and in the "License" section of the root
`README.md`.

| Asset | Source | License | Where recorded |
| --- | --- | --- | --- |
| 151 photos | Pexels | Pexels License (free use, no attribution required; authors are credited anyway) | Per photo in `data/photos.json`: `page_url`, `download_url`, `author`, `author_url`, `license`, `sha256`; credits table in `data/README.md` |
| Districts, water, streets | OpenStreetMap through the Overpass API, exported 2026-11-12 | ODbL 1.0, not the GPL of the code; credit `© OpenStreetMap contributors` | `metadata` of each GeoJSON file (`attribution`, `license`, `exported_at`), `data/README.md` |
| Descriptions | Written by a language model for this repository | The license of the repository (GPL-2.0-or-later) | `metadata.generated_note`, `data/README.md` |
| Market numbers, agencies, feature names | Written for this repository, estimates and fiction | The license of the repository | `metadata.note` of `market.json`, `data/README.md` |

---

## Server-side contract

### Command

`wp mbre generate`, class `MB\RealEstate\Cli\GenerateCommand`.

| Flag | Type | Default | Validation |
| --- | --- | --- | --- |
| `--count=<number>` | integer | 100 | A whole number (`FILTER_VALIDATE_INT`), 1 to 1,000,000; 0 is allowed only with `--reset` and means "only delete" |
| `--seed=<number>` | integer | 1 | A whole number, may be negative |
| `--data-dir=<path>` | path | `data` in the project root | The files are read before anything is deleted |
| `--today=<date>` | `YYYY-MM-DD` | The current site date | Must be an existing date in exactly this format and not later than the current site date |
| `--reset` | flag | off | Takes no value |
| `--yes` | flag | off | Takes no value; answers the question of `--reset` |
| `--skip-photos` | flag | off | Takes no value; no galleries, the photo set and `photos.json` are not read |

A flag given with a value (`--reset=no`, `--yes=no`) is an error, not a yes. A negated flag
(`--no-reset`) is off. A number given without a value, as a word, a fraction or `10k` is an error,
not 0.

### Order of a run

1. Arguments: numbers, flags, count range, date.
2. With a count above 0: the reference files are read (`Reference`, `StreetMap`,
   `Descriptions`, the English `Reference` when needed), then `PhotoLibrary::check()` runs.
3. With `--reset`: the properties are counted in every status; if there are any, the question,
   then `Generator\Purger::purge()`.
4. With a count of 0: the statistics are refreshed if something was deleted, and the command
   ends.
5. `Generator::run()`: reference terms, their English versions, photo import, cover plan, then
   the properties one by one.
6. Table statistics, then the success line.

Nothing is written or deleted before step 3. Steps 1 and 2 stop the command with these messages:

| Message | Cause |
| --- | --- |
| `The count must be a whole number.`, `The seed must be a whole number.` | Not an integer |
| `The --<flag> flag takes no value.` | A flag with a value |
| `The count must be between <min> and 1000000.` | Out of range; `<min>` is 0 with `--reset`, else 1 |
| `The date must exist and have the YYYY-MM-DD format.` | Wrong format or a date like 2026-02-31 |
| `The date must not be in the future.` | WordPress would schedule the listings |
| `Reference file ...`, `Property type ...`, `District ...` | See "Reference data files" |
| `Photo list "<path>" is wrong: ...` | No `photos` list, an empty one, or an item without a text `file`, `category` or `sha256` |
| `Wrong photo file name <name> in the photo list: ...` | The name does not match `^[A-Za-z0-9][A-Za-z0-9_-]*\.jpg$` |
| `Photo "<file>" has a wrong checksum in the photo list: ...` | Not 64 lowercase hexadecimal digits |
| `Photo "<file>" is in the photo list twice; ...` | The same name, compared without case |
| `Photo category <name> has no "alt_<lang>", ...` | No alternative text for a language in use |
| `Photo "<file>" is missing: run bin/download-photos.sh.` | No readable file in `photos/` |
| `Photo "<file>" is not the one in the photo list: run bin/download-photos.sh.` | SHA-256 differs |
| `Photo "<file>" is not a JPEG image.` | Under 12 bytes, another type, or no image size |
| `Photo "<file>" cannot be copied: "<path>" is not a writable file.` | The name in the uploads is a directory, a read-only file or a broken link |
| `The photos cannot be copied: "<directory>" is not a writable directory.` | The closest existing directory of `mbre-photos` cannot take the files |

The source file, checksum, type and target checks apply only to photos that are not imported yet;
an imported photo does not need its source file.

Errors that can still come after a reset: a damaged image with a right checksum, a failed copy
(`Photo "<file>" cannot be copied to the uploads directory.`), an error of `wp_insert_post()`,
`wp_insert_term()` or `wp_insert_attachment()` with its own text,
`The alternative text of photo "<file>" cannot be saved.`,
`The terms A and B cannot be linked.`, `The posts A and B cannot be linked.`, no address, no
description. The command catches `RuntimeException` only, refreshes the statistics and reports the
error with the number of complete properties. What was written stays.

### Reset

`Purger::purge()` deletes every post of the type `mbre_property`, in every status and language,
with `wp_delete_post( $id, true )`, so the hooks of other modules run: the gallery of each
property is deleted with it (0104), the index rows are removed (0100), Polylang drops the
translation groups. Before the first deletion it removes the featured image link of every
property, which keeps the per-attachment thumbnail lookup of WordPress fast.

Kept: the reference terms with their meta and translations, the shared files in
`<uploads>/mbre-photos/`, the option `mbre_photo_metadata`, pages and every other post type.

### Table statistics

`Generator\TableStatistics::refresh()` runs `ANALYZE TABLE` on `posts`, `postmeta`,
`term_relationships` and `term_taxonomy` (names from `$wpdb`) once at the end of every run that
deleted properties or reached the generation step, failed runs included. `terms`, `termmeta` and
the index table are not analyzed. A failure (query error, empty result, or a result row with
`Msg_type` `error`) is a warning and does not change the exit code.

### Search index

The generator does not call the index. The synchronization service of 0100
(`Search\IndexSync`) runs in the same process: it collects the changed properties through the
WordPress hooks and rewrites their rows in batches during the run and at shutdown. The command
neither suspends this nor rebuilds the index at the end. To rebuild, run `wp mbre index rebuild`
(0101).

### Scripts for the reference data

| Script | What it does | Exit code |
| --- | --- | --- |
| `bin/download-photos.sh` | Downloads the photos of `data/photos.json` to `data/photos/`, skips a file whose SHA-256 already matches, verifies each download. Needs `curl`, `jq` and `sha256sum` or `shasum` | 1 when the list is wrong or any file failed |
| `php bin/export-osm.php [--cache=DIR] [--check]` | Queries the Overpass API, writes the three files of `data/osm/` and checks them; `--check` only checks | 1 when a check fails |
| `php bin/check-descriptions.php [--file=PATH] [--phrases]` | Checks the descriptions file | 1 when a check fails |

The checks of the OSM export: exactly 10 districts, each with a name and streets, almost no
overlap or gap between districts, known streets in their districts, points of the Dnipro channel
are water and known land points (an island among them) are not.

---

## Performance considerations

- Term counting is deferred for the whole run and for the purge (`wp_defer_term_counting`).
- Every 500 created properties and every 200 deleted ones `Support\BatchMemory::release()`
  empties the runtime object cache (when the cache supports `flush_runtime`) and the query log
  that `SAVEQUERIES` fills.
- Slugs of posts and attachments are set explicitly, the alternative text is one `INSERT`, image
  sizes are created once per file, checksums are computed only for photos that are not imported.
- The process uses one CPU.

Recorded figures:

| Run | Result | Source |
| --- | --- | --- |
| 10,000 properties, one language, photos, local container | 101 s, peak 199 MB; purge 103 s; 114,931 attachments, 339,864 meta rows | #18, plan |
| 10,000 / 50,000 / 100,000, one language, photos, Redis object cache | 249 s / 1,524 s / 3,169 s | `docs/benchmarks/scaling.md` |
| 1,000 properties without photos | 6.5-7.7 ms per property in one language, 17.8-18.9 ms in two | #137 |
| First import of the 151 photos with their sizes | About 35 s, once; 907 files, 104 MB (JPEG sizes, before WebP) | #16 |
| 7,000 properties in two languages without photos, CI runner | 230 to 716 s | `docs/benchmarks/object-cache.md` |
| 10,000 properties in two languages with photos and a reset, local site, 2026-12-24 | 2,051 s, peak 723 MB | Owner's run, not in the repository benchmarks |

Without fresh statistics the index rebuild after a generation of 97,063 published properties took
24 s instead of about 10 s (`docs/benchmarks/property-index.md`); this is why the command
analyzes the tables.

---

## Security considerations

- The command needs shell access; there is no web entry point.
- `--reset` is destructive for the whole catalog. It asks first, and flags with a value are
  refused so that `--yes=no` cannot pass for a yes.
- The photo manifest decides which files are read and written, so its values are not trusted:
  file names are limited to one pattern (no directory part, one dot, `.jpg`), which keeps the copy
  inside `mbre-photos` and keeps names like `x.php.jpg` out of the uploads; checksums must be
  complete; a file must be a JPEG image.
- `bin/download-photos.sh` applies the same name and checksum rules, accepts only `https://`
  addresses without spaces or control characters, also after a redirect, turns off URL patterns
  and config input of `curl`, writes to a `.part` file first and never outside `data/photos/`.
- Error messages are plain text for a terminal (no HTML escaping). A wrong file name is printed
  JSON-encoded, because a terminal obeys control characters.
- All generated people-related data is fictional: agencies, phones, addresses of listings.

---

## Known limits and open decisions

Accepted limits:

- `--reset` deletes all properties, also those an editor created by hand: generated ones carry no
  marker. The question shows the count.
- The contents of the reference files are not validated. Valid JSON with wrong data, an image
  damaged after its header or a full disk is found only after the reset (#60, #88, #103). The
  final error then says that the old properties are gone.
- House numbers are synthetic and do not match real buildings. A point is only kept inside the
  district and off the water, so some properties stand in parks, industrial zones and on Dnipro
  islands (islands are land in the data). Fixing it needs new reference data and a new run.
- Texts can contradict the place or the photos: "metro nearby" far from a station, "needs repair"
  with a photo of a new kitchen. There is no metro, building age or photo condition data.
- The `condition` tag of a description is not used and not stored. `data/README.md` and the
  `metadata.description` of the file say that the condition takes part in the choice; the code of
  `Descriptions::fits()` does not read it.
- `metadata.combinations` lists two-room houses and some sizes that the sampler never produces
  (houses have 3 to 7 rooms).
- One alternative text per photo category, not per photo: two bedrooms of a gallery have the same
  text.
- 109 English street names have a transliterated ordinal (`9-ta Abrykosova Street`) and 5 keep
  the Ukrainian word for the street. English versions show them.
- 70 of the 151 photos are by one author, and few apartment buildings are from Kyiv.
- Covers differ only in the order "newest first" per type. Sorted another way, or with both types
  mixed, neighbours can share a cover.
- A sold property has no sale date; `post_modified` is the time of the run.
- The publishing hours are in site time. The project does not set the time zone of the site.
- A change of the format of the sizes (JPEG to WebP) is applied by the next run to new properties
  only; no command converts the attachments of existing ones.
- If "Featured image" is turned on in the synchronization settings of Polylang, the cover of one
  language version replaces that of the other. The project keeps it off.
- The command has no lock: two runs at once are not prevented.

Gaps against the plan and the documentation:

- The help text of `--seed` says that the same seed and count give the same properties; the
  reference date and the photo set matter too.
- The benchmark volumes run without Polylang, so no measured run of the repository has English
  versions with photos.

Open decisions for the owner:

- A regeneration of an existing site with `--reset` needs the owner's consent every time. The
  defects that only a new run removes (properties on islands and in parks) wait for it.
- Whether to use the `condition` tag (store it, show it, match photos to it) or to remove the
  claim from the data documentation.
- Whether the page of a property should show that its description was generated.

Not verified:

- The exit code of WP-CLI when the question of `--reset` is declined.
- `bin/export-osm.php` and `bin/check-descriptions.php` are not run by CI and were not run for
  this spec; their behavior is described from the code and `data/README.md`.
- The alternative texts with a real screen reader.

---

## Acceptance criteria

Test paths are relative to `web/app/plugins/mb-real-estate/`.

- [x] The same seed, index and aspect replay the same random values, and another seed, index or
  aspect gives an independent stream (`tests/Unit/Generator/DiceTest.php`)
- [x] Every sampled property refers to known terms, has an area inside the range of its room
  count and a floor not above its building (`tests/Unit/Generator/PropertySamplerTest.php`)
- [x] Districts get unequal shares and the price per square meter follows the district
  (`tests/Unit/Generator/PropertySamplerTest.php`)
- [x] Every address is inside its district and outside every water area
  (`tests/Unit/Generator/StreetMapTest.php`)
- [x] An address has a street, a positive house number and only the U+2019 apostrophe
  (`tests/Unit/Generator/StreetMapTest.php`)
- [x] Every property the sampler can produce gets a description with known features, and floor
  claims of a text agree with the floor (`tests/Unit/Generator/DescriptionsTest.php`)
- [x] Listings are dated from the day before the reference date back to two years, in daytime,
  more often recently (`tests/Unit/Generator/HistorySamplerTest.php`)
- [x] A sold property is published, sold ones are more common among old listings, and a previous
  price is higher, on the price step and only on a listing of 14 days or older
  (`tests/Unit/Generator/HistorySamplerTest.php`)
- [x] A gallery has 8 to 15 distinct photos, every room category and the facade first or second;
  a small photo set gives a shorter gallery (`tests/Unit/Generator/GalleryPlannerTest.php`)
- [x] Neighbours in the list of the newest properties of a type have different covers
  (`tests/Unit/Generator/CoverPlannerTest.php`)
- [x] Every photo category of `data/photos.json` has an alternative text in both languages
  (`tests/Unit/Generator/PhotoTextsTest.php`)
- [x] Reference terms are created once, and a term meta changed by an editor stays
  (`tests/Integration/Generator/GeneratorTest.php`)
- [x] Every property is saved with its meta, address, description, features and one term per
  taxonomy, and the saved values are the sampled ones
  (`tests/Integration/Generator/GeneratorTest.php`)
- [x] The same seed and date create the same properties, a reset replaces them and a plain run
  adds to them (`tests/Integration/Cli/GenerateCommandTest.php`)
- [x] A wrong count, seed, date or flag value stops the command with its message and no property
  is deleted or created (`tests/Integration/Cli/GenerateCommandTest.php`)
- [x] `--reset` without consent deletes nothing, and `--count=0 --reset` only deletes and needs
  no reference data (`tests/Integration/Cli/GenerateCommandTest.php`)
- [x] A missing data directory, a type without a title format, a wrong photo list, a missing,
  changed or non-JPEG photo and read-only uploads stop the command before a reset deletes
  anything (`tests/Integration/Cli/GenerateCommandTest.php`)
- [x] An error after a reset says that the old properties are gone and how many new ones are
  complete (`tests/Integration/Cli/GenerateCommandTest.php`)
- [x] The table statistics are refreshed after a run, a reset and a failure halfway, and a table
  that cannot be analyzed only warns (`tests/Integration/Cli/GenerateCommandTest.php`,
  `tests/Integration/Generator/TableStatisticsTest.php`)
- [x] The purge deletes properties in every status with their galleries and keeps terms and
  shared files; term counts are right after the run (`tests/Integration/Generator/PurgerTest.php`)
- [x] Attachments of many properties share one file with its sizes, the import is cached, and a
  stopped import leaves no wrong cache entry (`tests/Integration/Generator/PhotoLibraryTest.php`)
- [x] A gallery is ordered by `menu_order`, its first photo is the featured image, and every
  photo has the alternative text of its category
  (`tests/Integration/Generator/PhotoLibraryTest.php`)
- [x] A change of the format of the sizes makes the next run create new sizes
  (`tests/Integration/Generator/PhotoLibraryTest.php`)
- [x] With both languages every property has an English version with the same numbers, flags and
  dates and with texts and terms of its language, and the Ukrainian properties are the same as
  without English (`tests/Polylang/GeneratorTest.php`)
- [x] Both versions have the same gallery in the same order with attachments and texts of their
  own, and a failure leaves no half of a pair linked (`tests/Polylang/GeneratorTest.php`)
- [x] With English as the default language no English version is created
  (`tests/Polylang/GeneratorTest.php`)
- [x] The search index gets a row in the right language for every published version of a
  generated property (`tests/Polylang/GeneratorTest.php`)
- [x] The download script refuses wrong names, addresses and checksums and never reports success
  for a list it could not read (`tests/Unit/DownloadPhotosTest.php`)
- [ ] The reference files pass `php bin/check-descriptions.php` and
  `php bin/export-osm.php --check` (no automated test: CI does not run the scripts)
- [ ] Every description fits its `condition` tag to the property (not implemented: the tag is not
  read)
- [ ] No generated property stands on an island or in a park (not implemented: the reference data
  has no such areas)
- [ ] A run of 10,000 properties in two languages with the real photo set completes and its time
  is recorded in the repository (no automated test; the benchmarks run in one language)
