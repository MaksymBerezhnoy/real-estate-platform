# 0002 Property data model

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #7, #10, #45, #48, #81, #87, #95, #107, #121, #125, #145, #149, #154, #171, #173;
  `docs/project-plan.md`, architecture section (paragraphs on the data model, on names and
  prefixes, and on storage in meta plus an index); prototype `docs/prototype/Property.dc.html`
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)
  - [0104 Property media](0104-property-media.md)
  - [0105 SEO](0105-seo.md)
  - [1000 Property card](1000-property-card.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

This spec is the source-of-truth data contract of the catalog. A property is a post of the type
`mbre_property`. Its numbers and its address are typed post meta registered in code. Its type,
location, agency and features are terms of four taxonomies. Two taxonomies carry term meta.
Everything else in the plugin (the search index, the REST search, the cards, the blocks, the
generator) reads this model and must not store a second truth.

The spec also defines which properties are public, in one rule with three forms, and lists every
core WordPress surface where the plugin enforces that rule: the core REST routes, archives, feeds
and the sitemap.

Photos of a property are part of the model but are described in
[0104 Property media](0104-property-media.md).

---

## Goals

- One typed, validated definition of every stored field, kept in Git, without ACF.
- Stored names (post type key, taxonomy keys, meta keys) that never change after the first commit.
- A value outside its range can never be stored, whichever way it is written (REST, WP-CLI, PHP).
- One rule for "this property is public", used by every reader.
- A visitor without the password of a protected property learns nothing about it from core
  routes beyond what WordPress shows for any protected post (title, date, link).
- The same main type, agency and district of a property everywhere: card, page, search index.

## Non-goals

- Rentals. The catalog is sales only; property types are apartment and house.
- A currency field. The price is an integer in US dollars, so price filters and sorting use one
  indexed column.
- Custom tables as the storage of a property. The index table is a derived copy
  ([0100](0100-property-search-index.md)).
- Own capabilities for the post type. Properties use the capabilities of posts (see "Known
  limits").
- A post type for agencies. Until the Multisite stage an agency is a term of `mbre_agency`.
- Cross-field validation on the server (for example floor not above the floors of the building).

---

## Data model

### What is stored where

| Data | Storage | Role |
| --- | --- | --- |
| Title, description, excerpt, status, password, dates | `wp_posts` | Source of truth |
| Price, area, rooms, floors, coordinates, address, sold flag | post meta, keys `mbre_*` | Source of truth |
| Type, location, agency, features | term relationships | Source of truth |
| Other names of a district, phone of an agency | term meta, keys `mbre_*` | Source of truth |
| Photos | attachments with `post_parent`, `menu_order`, `_thumbnail_id` | Source of truth, see 0104 |
| Language of a property and of a term | Polylang taxonomies | Source of truth, see 0003 |
| One search row per public property | `{$wpdb->prefix}mbre_property_index` | Derived, can always be rebuilt, see 0100 |

Deleting the plugin removes only derived data (`web/app/plugins/mb-real-estate/uninstall.php`):
properties, terms, meta and media stay.

### Stored names are frozen

The post type key, the taxonomy keys, the meta keys and the term meta keys are written to the
database. Renaming one is a data migration and a large deviation from the plan. The `mbre` prefix
is used for everything in the global WordPress space; `mb_` is never used. Adding a key is
allowed; a new `MetaKey` case appears in the REST schema and in the editor panel without other
changes ([1009](1009-property-editor-panels.md)), but not in the index table
([0100](0100-property-search-index.md)).

### Post type `mbre_property`

Source: `web/app/plugins/mb-real-estate/src/PostTypes/Property.php` (`Property::POST_TYPE`).

| Argument | Value | Consequence |
| --- | --- | --- |
| `public` | `true` | Front end, admin menu, search and sitemap |
| `show_in_rest` | `true` | Block editor and the core route |
| `rest_base` | `properties` | `/wp-json/wp/v2/properties` |
| `has_archive` | `properties` | Catalog address `/properties/` |
| `rewrite` | `slug: property`, `with_front: false` | Property page `/property/<slug>/` |
| `supports` | `title`, `editor`, `excerpt`, `thumbnail`, `revisions`, `custom-fields` | See below |
| `menu_icon` | `dashicons-admin-home` | |
| `capability_type` | not set (WordPress default `post`) | Roles of posts apply |
| `template` | not set | A new property starts empty |
| `hierarchical` | not set (`false`) | |

- `custom-fields` is required: without it the REST API does not save registered meta.
- `comments` and `author` are not supported: a property takes no comments and has no author
  control in the editor.
- The main query of `/properties/` is left empty on purpose; the property grid reads the index
  ([1001](1001-property-grid.md)). `/properties/page/2/` answers 404.
- Labels are English source strings in the text domain `mb-real-estate`.

### Taxonomies

Sources: `web/app/plugins/mb-real-estate/src/Taxonomies/`. All four are attached only to
`mbre_property`, are `public`, have `show_in_rest: true` and `with_front: false`. None sets its
own capabilities.

| Key | Class | Hierarchical | `rest_base` | Rewrite slug | Admin column | Meaning |
| --- | --- | --- | --- | --- | --- | --- |
| `mbre_property_type` | `PropertyType` | yes | `property-types` | `property-type` | yes | Apartment or house |
| `mbre_location` | `Location` | yes | `locations` | `location`, hierarchical links | yes | City, then district, then parts of a district |
| `mbre_agency` | `Agency` | yes | `agencies` | `agency` | yes | The agency that lists the property |
| `mbre_feature` | `Feature` | no | `features` | `feature` | no | Balcony, parking, shelter and other amenities |

- Terms are not created by the plugin on activation. The generator creates types, locations,
  agencies and features ([0103](0103-demo-data-generator.md)).
- The front-end archives of a type, a location and an agency redirect to the catalog with the
  matching filter and are left out of the sitemap; a feature keeps its own archive
  ([1001](1001-property-grid.md)).
- Types, locations and features are translated by Polylang; agencies are not, their names are
  proper names ([0003](0003-languages-and-translations.md)).
- Features are not copied into the index table and are not a search filter.

### Location levels and the district of a property

| Level | Definition | Code |
| --- | --- | --- |
| City | A location without a parent | |
| District | A location whose parent is a city: exactly one ancestor | `Location::is_district( WP_Term ): bool` |
| Part of a district | Any deeper location | |

A property may have any number of locations of any level. Its district is derived, never stored
in the model (`web/app/plugins/mb-real-estate/src/Taxonomies/PropertyTerms.php`):

| Method | Contract |
| --- | --- |
| `PropertyTerms::find( int $post_id, string $taxonomy ): list<WP_Term>` | Terms sorted by name; missing terms removed |
| `PropertyTerms::main( int $post_id, string $taxonomy ): ?WP_Term` | Of several terms the one with the lowest `term_id` wins. Used for the type and the agency |
| `PropertyTerms::district_id( WP_Term $location ): int` | The second level of the path from the city down to the location; `0` for a city |
| `PropertyTerms::main_district_id( int $post_id ): int` | The lowest district ID over all locations of the property; `0` without a location or with only a city |
| `PropertyTerms::district( int $post_id ): ?WP_Term` | The term of `main_district_id()`, `null` when there is none or it cannot be read |
| `PropertyTerms::prime_parents( int[] $post_ids ): bool` | Loads the parents of the locations, one query per level; `false` when a level could not be read |
| `PropertyTerms::original_slug( WP_Term $term ): string` | The slug of the term in the default language (see 0003) |

Rules that follow:

- A property with a part of a district shows the district above it. A property with two
  districts shows the one with the lower ID. A property with only a city has no district.
- The card, the breadcrumbs, the summary and the index row all call these methods; none has a
  copy of the rule.
- A failed read of the parents must not be taken for "this location is a district". Batch
  builders of index rows stop on `prime_parents() === false` ([0100](0100-property-search-index.md));
  cards still render.
- When a location is moved or deleted the index follows in the same request
  ([0100](0100-property-search-index.md)); the model itself needs nothing.

### Post meta of a property

Sources: `web/app/plugins/mb-real-estate/src/Meta/MetaKey.php` (backed enum) and
`web/app/plugins/mb-real-estate/src/Meta/PropertyMeta.php`.

| Key | Enum case | Type | Unit and meaning | Allowed | Default |
| --- | --- | --- | --- | --- | --- |
| `mbre_price` | `Price` | integer | Asking price, US dollars | 0 to 1,000,000,000 | `0` |
| `mbre_previous_price` | `PreviousPrice` | integer | Price before the last reduction, US dollars; 0 if none | 0 to 1,000,000,000 | `0` |
| `mbre_area` | `Area` | number | Total area, square meters | 0 to 100,000 | `0.0` |
| `mbre_rooms` | `Rooms` | integer | Number of rooms | 0 to 100 | `0` |
| `mbre_floor` | `Floor` | integer | Floor of the apartment; 0 for a house | 0 to 200 | `0` |
| `mbre_floors_total` | `FloorsTotal` | integer | Floors in the building | 0 to 200 | `0` |
| `mbre_latitude` | `Latitude` | number | Decimal degrees | -90 to 90 | `0.0` |
| `mbre_longitude` | `Longitude` | number | Decimal degrees | -180 to 180 | `0.0` |
| `mbre_address` | `Address` | string | Street and house number | up to 200 characters (`MetaKey::MAX_LENGTH`) | `''` |
| `mbre_sold` | `Sold` | boolean | The property is sold; it stays published | `true`, `false` | `false` |

Every key is registered with `register_post_meta( 'mbre_property', ... )` and the same arguments:

| Argument | Value |
| --- | --- |
| `type` | `MetaKey::type()` |
| `description` | `MetaKey::description()` (translatable) |
| `single` | `true` |
| `default` | `MetaKey::default()` |
| `sanitize_callback` | `MetaKey::sanitize()` of the case |
| `auth_callback` | `PropertyMeta::can_edit()`: `current_user_can( 'edit_post', $post_id )` |
| `show_in_rest` | `array( 'schema' => MetaKey::schema() )` |
| `revisions_enabled` | not set: revisions do not hold meta |

`MetaKey` is the only description of a field. Its methods are a contract for other modules:
`type()`, `label()`, `description()`, `range()` (inclusive, `null` for text and boolean),
`default()`, `schema()`, `sanitize()`.

REST schema by type (`MetaKey::schema()`): numeric keys get `type`, `minimum`, `maximum`; the
address gets `type: string`, `maxLength: 200`; the sold flag gets `type: boolean`.

### Term meta

Sources: `web/app/plugins/mb-real-estate/src/Meta/TermMetaKey.php`,
`web/app/plugins/mb-real-estate/src/Meta/TermMeta.php`.

| Key | Enum case | Taxonomy | Meaning | Rules |
| --- | --- | --- | --- | --- |
| `mbre_other_names` | `OtherNames` | `mbre_location` | What else people call the district, separated by commas; the text search finds its properties by these names | Text, up to 100 characters |
| `mbre_phone` | `Phone` | `mbre_agency` | Phone for buyers, shown on the page of every property of the agency that is for sale | Only digits, `+`, `(`, `)`, space and `-` are kept; up to 100 characters |

Both are registered with `register_term_meta()`: `type: string`, `single: true`, `default: ''`,
`show_in_rest: true`, `sanitize_callback: TermMetaKey::sanitize()`, `auth_callback`:
`current_user_can( 'edit_term', $term_id )`.

`TermMetaKey::of( int $term_id ): string` is the reader for other modules. It applies the
sanitizer again on read, because a direct import can bypass the rules of a saved value. It
returns `''` when there is no value.

---

## Server-side contract

### Registration

All classes are services (`MB\RealEstate\Contracts\Service`) built in `boot()` of
`web/app/plugins/mb-real-estate/mb-real-estate.php` and registered on `plugins_loaded`.

| Hook | Callback | Purpose |
| --- | --- | --- |
| `init` | `PropertyType`, `Location`, `Agency`, `Feature::register_taxonomy()` | Taxonomies |
| `init` | `Property::register_post_type()` | Post type |
| `init` | `PropertyMeta::register_meta()`, `TermMeta::register_meta()` | Meta |
| `get_the_terms` (10, 3 args) | `PropertyTerms::remove_missing()` | Drops `null` entries from term lists of the four taxonomies |
| `pre_term_link` (10, 2 args) | `PropertyTerms::skip_missing_parents()` | A location with a missing parent gets the plain link `?mbre_location=<slug>` |
| `{taxonomy}_add_form_fields`, `{taxonomy}_edit_form_fields` | `TermMeta` | Field of the term meta on the term screens |
| `created_{taxonomy}`, `edited_{taxonomy}` | `TermMeta` | Saves the submitted field |
| activation hook | `activate()` | Registers the types and flushes the rewrite rules |

### Sanitization and validation

Two layers with different jobs:

- The REST schema rejects. A value outside the range or of a wrong type makes the request fail
  with status 400 and nothing is saved.
- `MetaKey::sanitize()` corrects. It runs on every write, also past REST (WP-CLI generator,
  `update_post_meta()`):
  - numeric keys: a non-numeric value becomes 0; the value is limited to the range; an integer
    key is rounded to the nearest integer;
  - the address: a non-scalar value becomes `''`; `sanitize_text_field()`; cut to 200 characters;
  - the sold flag: `filter_var( $value, FILTER_VALIDATE_BOOLEAN )`.
- "Not filled in" and 0 are the same value for every numeric key, coordinates included.

Term meta on the admin screens: the field is `<input name="{key}">` with the nonce field
`{key}_nonce` (action `{key}`). A save needs the field, a valid nonce and `edit_term`. An empty
value deletes the meta. Code that saves a term without the form (Quick Edit, other plugins)
changes nothing.

### Permissions

| Action | Requirement |
| --- | --- |
| Read meta of a public property through `/wp/v2/properties` | none |
| Write meta | `edit_post` on the property; a logged-in user without it gets 403 |
| Read term meta through `/wp/v2/locations`, `/wp/v2/agencies` | none (both keys are public) |
| Write term meta (REST or term screen) | `edit_term` on the term |

### Which properties are public

Source: `web/app/plugins/mb-real-estate/src/PostTypes/Property.php`. This is the only place
that may define the rule.

| Form | Rule | For |
| --- | --- | --- |
| `Property::is_public( WP_Post ): bool` | type `mbre_property`, status `publish`, empty password | Lists and anything shared by all visitors or cached |
| `Property::is_viewable( WP_Post ): bool` | type `mbre_property`, status `publish`, and `post_password_required()` is false | Parts of the single page of this visitor |
| `Property::public_sql( string $table ): string` | `is_public()` as a prepared SQL condition for a posts table name or alias | Queries |

- `public_sql()` compares `LENGTH(post_password) = 0`, not equality: in most collations a
  password of spaces equals an empty string. `has_password` of `WP_Query` has the same flaw and
  must not be used for this rule.
- A sold property (`mbre_sold`) is public. Hiding sold properties from lists is a search
  default, not a visibility rule ([0102](0102-property-search-api.md)).
- A `private` or draft property is neither public nor viewable.
- The rule is the same for everybody: an editor, or a visitor who entered the password, still
  does not see a protected property in any list. They open it by its address.

Readers of the rule outside this spec (each owns the details):

| Surface | Form | Spec |
| --- | --- | --- |
| Index rows, expected row count, cleanup | `is_public()`, `public_sql()` | [0100](0100-property-search-index.md) |
| REST search list | `is_public()` | [0102](0102-property-search-api.md) |
| Card data (no card for a hidden property), link preview image | `is_public()` | [1000](1000-property-card.md), [0105](0105-seo.md) |
| Gallery and summary on the property page | `is_viewable()` | [1003](1003-property-gallery.md), [1004](1004-property-summary.md) |
| Mortgage calculator and the link to it | `is_public()`: an entered password does not open it | [1005](1005-mortgage-calculator.md) |

### Core surfaces that respect the rule

**Core REST, property routes** (`PropertyMeta::hide_protected_fields()` on
`rest_prepare_mbre_property`). When the posts controller hides the content of a protected
property for the request (`! can_access_password_content() && post_password_required()`), the
response is changed, only in the fields that the request asked for:

| Field | Value |
| --- | --- |
| `meta` | empty object (all keys, also the `footnotes` meta of WordPress) |
| every taxonomy field (`property-types`, `locations`, `agencies`, `features`, and any other taxonomy of the type by its `rest_base`) | `[]` |
| `class_list` | `[]` |
| `featured_media` | `0`, and the link `https://api.w.org/featuredmedia` is removed |

The fields are shown to a request with the right `password` parameter, to a visitor with the
password cookie, and to a user who may edit the property in `context=edit`. An editor in `view`
context without the password gets the hidden form, as core does with the content. Without a
posts controller for the type the fields are hidden.

**Core REST, access rule for the other routes**
(`web/app/plugins/mb-real-estate/src/Rest/PasswordAccess.php`). `is_hidden( WP_Post,
WP_REST_Request )` is true for a property with a password unless one of these holds: the same
HTTP request has supplied its password (also in an outer request of an embed), the request has
the right `password`, the user has `edit_post`, or the password cookie matches. The IDs of
published protected properties are cached in the object cache: key
`mbre_protected_ids:<last_changed of posts>`, group `post-queries`, one day.

**Core REST, terms** (`web/app/plugins/mb-real-estate/src/Rest/ProtectedTerms.php`):

| Hook | Effect |
| --- | --- |
| `rest_{taxonomy}_query` for every taxonomy of the type | `?post=<id>` of a hidden property finds no terms, also through `_embed` |
| `rest_mbre_property_query` | A collection filtered by any term leaves hidden properties out, so totals are right too |
| `post_class_taxonomies` | No term classes in the HTML post classes while the property asks for a password |

**Core REST, media** and oEmbed: see [0104 Property media](0104-property-media.md).

**Archives, feeds and the sitemap** (`web/app/plugins/mb-real-estate/src/Grid/PublicListings.php`):

| Hook | Effect |
| --- | --- |
| `posts_where` | Adds `( post_type <> 'mbre_property' OR public_sql() )` to every main query of the front end that is a list. A single property page is not a list; its feed is |
| `wp_sitemaps_posts_query_args` | Marks the sitemap query of properties with the private argument `mbre_only_public => true`, so the same condition applies to its list and its number of pages |
| `pre_get_posts` | A feed of the catalog or of a term of the four taxonomies sets `no_found_rows`: the total is not counted |

- The condition covers any way to ask for properties in the main query: a term, a date, a post
  type in the query string, a search inside a term.
- Posts of other types, secondary queries without the argument and the admin are not changed.
- `mbre_only_public` is not a public query variable and cannot be set from the address.
- The feed of a protected property answers 200 with an empty list.
- `found_posts` of such a feed is 0. The feed of a search still counts, because it may list
  other post types.

**Breadcrumbs** of a property page leave out the links to the city and the district while the
page shows the password form (`web/app/plugins/mb-real-estate/src/Blocks/PropertyBreadcrumbs.php`,
see [0005](0005-site-pages-and-templates.md)).

---

## Extensibility

- This module fires no hook of its own and reads no option. The registrations go through the
  WordPress functions, so the core filters of those functions apply as usual.
- `MetaKey`, `TermMetaKey`, `Property::POST_TYPE`, the `TAXONOMY` constants of the four taxonomy
  classes and the methods of `PropertyTerms` are the stable PHP interface for the rest of the
  plugin.
- `PropertyTerms::find()` removes missing terms itself, so it stays correct when another plugin
  removes the `get_the_terms` filter.

---

## Performance considerations

- `PropertyTerms::district()` needs the parents of the locations. List builders call
  `prime_parents()` once per page: one query per level of the tree with a cold cache, none after.
- A location whose parent is missing in the database costs one query per read: WordPress does
  not cache a missing term. This happens only with a damaged database.
- `LENGTH(post_password)` is in no index. A list with the public condition that also counts its
  total reads every published property. Feeds therefore skip the total; the sitemap still counts
  (it needs the number of pages).
- A request to a core media or property collection by a visitor with a password cookie costs one
  password hash check per different password on the site; only refusals are remembered.

---

## Security considerations

- Every meta write goes through `auth_callback` (`edit_post`, `edit_term`) and the sanitizer.
- The term screens verify a nonce and the capability before saving.
- A password hides, in core REST: content and excerpt (WordPress), meta, terms, post classes,
  the featured photo and the photos. It does not hide the title, the date and the link.
- Term meta is public in REST by design: the phone is printed on public pages, and the other
  names feed the public search.
- The 401 and 403 answers for hidden items reuse the texts of WordPress, so the body does not
  mark an item as protected.

---

## Known limits and open decisions

Accepted limits:

- **Capabilities of posts.** A contributor writes property drafts, an author publishes and edits
  their own, an editor changes all and the agencies. Own capabilities would change who may do
  what on an existing site. If agencies get accounts, the post type needs its own
  `capability_type` first (#114).
- **What a password still shows.** The term `count` includes protected properties; a feature
  that only protected properties have is in the sitemap of features; `/embed/` and oEmbed give
  the title (oEmbed also the author); a logged-in user can learn through
  `/property/<slug>/?s=<word>` whether the text has a word; WordPress guesses a whole address
  from its first letters. All of this is WordPress behavior, listed in the README. A property
  that must really be closed should be `private` (#87, #95).
- **An array as `password`** gives a 500 in the core REST collection of properties when it has a
  protected one. Core compares the array with a string; nothing is disclosed.
- **Forged password cookie.** A request with a made-up `wp-postpass_*` cookie costs one hash
  check per different password on the site. Acceptable with a few protected properties (#87).
- **Editor in `view` context** sees the public form of a protected property in
  `/wp/v2/properties`; the term and media routes check only the right to edit (#87).
- **Agencies are hierarchical** in registration although no code uses agency parents.
- **Several terms.** Nothing prevents two types or two agencies on one property; the lowest ID
  wins silently (#107). A property with a city and a district, or two districts, causes extra
  index writes when the other location changes (#154).
- **No cross-field rules.** The server accepts a floor above the floors of the building or a
  previous price below the price. The generator keeps them plausible; the editor panel does not
  check them.
- **0 means "not set"** for every number. A property at latitude 0, longitude 0 cannot be told
  from one without coordinates.
- **Meta is not in revisions.** Restoring a revision does not restore the price.
- **A catalog feed still reads rows.** Feeds of a term, and every feed with the Polylang
  language condition, still read and sort all matches; only the count is gone (#145).

Gaps against the plan and the prototype:

- The model has two fields more than the first plan (`mbre_previous_price`,
  `mbre_floors_total`) and later got `mbre_address` and `mbre_sold`; the plan was updated each
  time and now matches the code.
- The prototype of the property page shows fields the model does not have: year of
  construction, living area, kitchen area, heating, bathroom, condition. The property page
  prints only what the model has.
- Agency names stay Ukrainian on English pages (the taxonomy is not translated).

Open decisions for the owner:

- Whether to add the prototype fields above to the model (new meta keys; the index and the
  generator would follow).
- Whether properties get their own `capability_type` before agencies get accounts.
- Three Polylang rules that touch this model (one password for all language versions, who may
  translate, a contributor changing numbers of a published property through a translation) are
  recorded in [0003](0003-languages-and-translations.md).

Never verified:

- The term screens and the REST answers were checked by integration tests, not by requests to a
  production server behind a shared cache.

---

## Acceptance criteria

- [x] The post type `mbre_property` is public, in REST under `properties`, with the archive
  `properties` (`tests/Integration/PostTypes/PropertyTest.php`)
- [x] The post type supports `custom-fields` (`tests/Integration/PostTypes/PropertyTest.php`)
- [x] The four taxonomies are attached to the post type and are in REST
  (`tests/Integration/PostTypes/PropertyTest.php`)
- [x] A location can have a parent location (`tests/Integration/PostTypes/PropertyTest.php`)
- [x] Every `MetaKey` value starts with `mbre_` and is unique (`tests/Unit/Meta/MetaKeyTest.php`)
- [x] Every `MetaKey` case is registered for `mbre_property`
  (`tests/Integration/Meta/PropertyMetaTest.php`)
- [x] A new property reads typed defaults: `0`, `0.0`, `''`, `false`
  (`tests/Integration/Meta/PropertyMetaTest.php`)
- [x] `MetaKey::sanitize()` casts to the type and limits to the range for every key
  (`tests/Unit/Meta/MetaKeyTest.php`)
- [x] A direct `update_post_meta()` with a value outside the range stores the limited value, and
  an address is cut to 200 characters (`tests/Integration/Meta/PropertyMetaTest.php`)
- [x] A REST save keeps the types of the values (`tests/Integration/Meta/PropertyMetaTest.php`)
- [x] A REST save with a value outside the range answers 400 and stores nothing
  (`tests/Integration/Meta/PropertyMetaTest.php`)
- [x] A user without the right to edit the property cannot write its meta: 403
  (`tests/Integration/Meta/PropertyMetaTest.php`)
- [x] Term meta is sanitized on save and on read; a phone keeps only phone characters; a value
  is at most 100 characters (`tests/Integration/Meta/TermMetaTest.php`)
- [x] The phone of an agency is readable in REST and writable only with `edit_term`
  (`tests/Integration/Meta/TermMetaTest.php`)
- [x] The term screens print the field of their taxonomy only, and save it with a valid nonce
  and capability; an empty field deletes the value (`tests/Integration/Meta/TermMetaTest.php`)
- [x] `is_public()` and `is_viewable()` hold only for a published property without a password;
  an entered password makes a protected one viewable but not public
  (`tests/Integration/PostTypes/PropertyTest.php`)
- [x] `public_sql()` selects exactly the posts that `is_public()` accepts, also with a password
  of spaces (`tests/Integration/PostTypes/PropertyTest.php`)
- [x] A property with two agencies or two types shows the one with the lowest ID on the card, in
  the summary and in the index row (`tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] A property with several locations has the same district on the card, in the breadcrumbs
  and in the index row (`tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] A term that is in the cache but not in the database is skipped without an error
  (`tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] A location with a missing parent gets a working plain link
  (`tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] Term lists of other taxonomies and errors pass the filter unchanged
  (`tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] A visitor without the password gets an empty `meta` object in `/wp/v2/properties`, also
  embedded, and no footnotes (`tests/Integration/Meta/ProtectedMetaTest.php`)
- [x] The password parameter, the password cookie and an editor in `edit` context get the meta
  (`tests/Integration/Meta/ProtectedMetaTest.php`)
- [x] A visitor without the password gets no terms of the property from the property routes,
  the term routes, embeds, a collection filtered by a term, or the post classes
  (`tests/Integration/Rest/ProtectedTermsTest.php`)
- [x] Archives, feeds and the sitemap list only public properties, for a visitor, a subscriber
  and an administrator (`tests/Integration/Grid/PublicListingsTest.php`)
- [x] A feed of properties does not count its total, and its pages still work
  (`tests/Integration/Grid/PublicListingsTest.php`)
- [x] The page of a protected property, posts of other types and secondary queries are not
  changed by the public condition (`tests/Integration/Grid/PublicListingsTest.php`)
- [x] Deleting the plugin removes only derived data (`tests/Integration/UninstallTest.php`)
- [ ] A `MetaKey` or `TermMetaKey` value is never renamed (no automated test; a rename passes
  every test)
- [ ] Meta values take part in revisions (not implemented)
