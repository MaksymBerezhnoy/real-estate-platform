# 0003 Languages and translations

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #53, #84, #90, #99, #108, #125, #126, #137, #140, #143, #144, #157, #160, #176, #197,
  #200; plan sections "Technologies" (row "Translations") and "Week 5" (task 1); prototype
  `docs/prototype/Main.dc.html` (the UA / EN switcher of the header)
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0004 Theme design system](0004-theme-design-system.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)
  - [0105 SEO](0105-seo.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

The site has two languages: Ukrainian, the default one, and English. This spec is the contract of
everything that makes that work: how the free version of Polylang is set up, what is translated
and what the translations of a property share, how a term of one language is resolved in the
other, the language switcher, links that stay in the language of the page, and the translation
files of the plugin, the theme and WordPress itself.

Two layers are involved. Content (properties, terms, pages) is translated by Polylang: each
language version is a post or a term of its own, linked to the other one. Interface strings are
English source strings in translation functions, with a Ukrainian translation committed to the
repository. The locale of a page follows its address, so one request renders content and
interface in the same language.

The plugin and the theme must keep working without Polylang, in one language. Every Polylang call
is guarded, and the integration test suite runs without Polylang for that reason.

---

## Goals

- One command gives the same language setup locally, in CI and on a server, and can be repeated.
- A visitor of an English page sees English content, English interface texts and links that stay
  under `/en/`.
- A visitor can switch the language and land on the same page: the same property, the same page
  of the theme, the same filters of the catalog.
- The translations of a property never disagree on its numbers, and never leak what a password
  hides.
- Every interface string of the plugin and the theme has a Ukrainian translation, and CI fails
  when a translation template is stale.
- The site works in one language when Polylang is not active.

## Non-goals

- No third language. The access rules of translations are made and tested for two languages only.
- No translation of agencies: their names are proper names, and both languages share one term
  (decision recorded in the plan, 2026-12-22).
- No translation of media files. Polylang `media_support` is off; an English property has
  attachments of its own for the same files (see [0103](0103-demo-data-generator.md)).
- No language detection by the browser. The address alone decides the language.
- No WPML and no other multilingual plugin (see [0001](0001-platform-overview.md)).
- No language switcher of our own. The block of Polylang is used and adjusted.
- The status of a property is not shared between its translations.

---

## User-facing behavior

### Addresses

| Page | Ukrainian | English |
| --- | --- | --- |
| Home | `/` | `/en/` |
| Catalog | `/properties/` | `/en/properties/` |
| Property | `/property/<slug>/` | `/en/property/<slug>/` |
| About the project | `/about/` | `/en/about-the-project/` |
| Agencies | `/agencies/` | `/en/real-estate-agencies/` |
| Map search | `/map/` | `/en/map-search/` |
| Mortgage | `/mortgage/` | `/en/mortgage-calculator/` |

The default language has no prefix. The slugs of the theme pages come from `data/pages.json`
(see [0005](0005-site-pages-and-templates.md)). An English term has a slug of its own (the
generator uses `<slug>-en`, see [0103](0103-demo-data-generator.md)); Ukrainian slugs never change
because the theme and the plugin find terms by them.

### Language switcher

- It stands in the site header, after the menu, on every page.
- It shows two links, "UA" and "EN". "UA" is a label, not the language code (`uk`): a code in
  capitals would read as the United Kingdom. Any other language gets its code in capitals.
- The current language is marked with `aria-current="true"` and drawn dark.
- The accessible name of a link is the label followed by the full name of the language, for
  example "EN, English". It starts with the visible text so that voice control finds the link.
- The group has the accessible name "Language" (translated).
- It appears only when at least two languages have content. With one language, or without
  Polylang, the header has no switcher.
- On a property it leads to the same property in the other language. On a page of the theme it
  leads to the translation of that page. A page without a translation leads to the home page of
  the other language (the default of Polylang).
- In the catalog it keeps the filters, drops the page number, and follows the filters that change
  the list without a page load. A type or a district chosen in one language filters by its
  translation in the other. Unknown query parameters stay in the address (the default of
  Polylang) and are escaped.

### Links stay in the language of the page

The header, the footer, the home page sections, the breadcrumbs, the 404 page and the filter
panel of the catalog link to pages of the current language. A link whose target does not exist in
the current language is left out (a district without a translation, a page that is not
published), or falls back to a section of the home page when the pattern gives one.

### Formats

| What | Ukrainian page | English page | Source |
| --- | --- | --- | --- |
| Counters, areas, rates | `8 325`, `69,2` (no-break space, decimal comma) | `8,325`, `69.2` | `Support\LocalNumber::format()` over `number_format_i18n()` |
| Price | `$85 000` (no-break space) | `$85 000` (the same) | `Card\Figures`, fixed format |
| Dates | none printed; the age of a listing is a text of the plugin | the same | [1000](1000-property-card.md) |
| Numbers for programs (JSON-LD, REST, `min`/`max`/`step`/`value` of sliders) | decimal point | decimal point | not localized |
| Texts of WordPress (skip link, 404 title, router messages) | Ukrainian, needs the core translation on the disk | English | `I18n\CoreTranslations` |

---

## Data model

- **Language of a post or a term.** Stored by Polylang as a term of a taxonomy of its own. For
  posts it is `language`; the plugin names it in `Search\IndexLanguage::TAXONOMY`.
- **Translation groups.** Stored by Polylang, for posts in the taxonomy `post_translations`.
  The plugin reads them only through the API of Polylang
  (`pll_get_post()`, `pll_get_term()`, `pll_get_post_translations()`), except
  `I18n\TranslationAccess::unlink_replaced()`, which removes a stale `post_translations` term.
- **Polylang options** (option `polylang`), set by `I18n\LanguageSetup`:

  | Option | Value | Meaning |
  | --- | --- | --- |
  | `force_lang` | `1` | the language is a directory in the address |
  | `rewrite` | `true` | no `/language/` base in the address |
  | `hide_default` | `true` | the default language has no prefix |
  | `redirect_lang` | `false` | the address of a front page is left as Polylang builds it by default |
  | `browser` | `false` | the language of the browser is ignored |
  | `media_support` | `false` | media files are not translated |

- **Languages.** `uk` with the locale `uk` (default, `LanguageSetup::DEFAULT_LANGUAGE`) and `en`
  with the locale `en_US`. `Generator\EnglishVersions::LANGUAGE` is `en`.
- **Translated content.** Post type `mbre_property`; taxonomies `mbre_property_type`,
  `mbre_location`, `mbre_feature` (see [0002](0002-property-data-model.md) for their keys).
  `mbre_agency` is not translated. Posts, pages, categories and tags are translated by Polylang
  itself.
- **Shared and own values of a property.** Every meta key of `Meta\MetaKey` whose type is not
  `string` is copied between translations (prices, area, rooms, floors, coordinates, the sold
  flag). Keys of the type `string` (the address) belong to one language. The list is derived from
  `MetaKey::cases()`, so a new numeric key is shared without another change.
- **Password.** All translations of a property have the same `post_password`.
- **Index.** Every row of the search index has a two-letter language, and every search names one;
  see [0100](0100-property-search-index.md) and [0102](0102-property-search-api.md).
- **Core translation files.** Downloaded into `web/app/languages/`, which is not in Git.
- **Site language.** The option `WPLANG` is not changed by anything here: Polylang chooses the
  locale of a page by its address.

---

## Server-side contract

### Installation

Polylang is the Composer dependency `wp-plugin/polylang` (`^3.9`) of the root `composer.json`;
`wpsyntex/polylang-stubs` gives PHPStan its types. Polylang is activated by hand or by a script:
`wp plugin activate polylang`, then `wp mbre languages setup`.

### WP-CLI: `wp mbre languages`

Registered in `web/app/plugins/mb-real-estate/mb-real-estate.php`, implemented by
`Cli\LanguagesCommand` with `I18n\LanguageSetup` and `I18n\CoreTranslations`. Both subcommands
stop with the error `Polylang is not active: run "wp plugin activate polylang".` when the function
`PLL` does not exist.

**`wp mbre languages setup`** (no flags). In this order:

1. Checks the existing languages. It stops before any change when the code `uk` or `en` belongs
   to a language whose locale starts differently, or when the locale `uk` or `en_US` exists under
   another code. English of another country under the code `en` (for example `en_GB`) is kept.
2. Merges the options of the table above into the options of Polylang.
3. Creates the missing languages (`uk` first, then `en`) and sets `uk` as the default.
4. Gives every translated post and term without a language the default one
   (`set_language_in_mass()`, direct SQL, 1000 rows at a time, no post hooks), then deletes the
   cached language terms of those objects (cache groups `language_relationships` and
   `term_language_relationships`).
5. Saves the options, deletes the option `rewrite_rules` (the next request rebuilds them) and the
   transient `pll_activation_redirect` (no setup wizard).
6. Prints `Created languages: <codes|none>. Ukrainian assigned to <n> posts and <n> terms in
   <s> s.`
7. Warns that the catalog stays empty until `wp mbre index rebuild` when posts got a language and
   `WPLANG` does not start with `uk`. The command never rebuilds the index itself.
8. Downloads the translation of WordPress for every locale of the site that is not on the disk
   (see below) and prints `Success: Downloaded translations of WordPress: <locales|none>.`

A repeated run changes only what is missing, but always sets the default language and the address
options. Steps 6 and 7 are printed before the download because a second run would have nothing to
report. An error of Polylang or of the download ends the command with a WP-CLI error.

**`wp mbre languages status [--format=<list|json>]`**. `list` (default) prints one line per
language, `<code> (<locale>)[, default]: <home url>, <n> published properties`, and
`Without a language: <n> posts, <n> terms`. `json` prints
`{"languages":[{"code","locale","is_default","url","properties"}],"without_language":{"posts","terms"}}`.

### Translation of WordPress itself

`I18n\CoreTranslations::install( array $locales ): array` returns the downloaded locales.

- `en_US` is built in and never downloaded. A locale listed by `get_available_languages()` is
  not downloaded again, also when its files are incomplete.
- It first deletes the cached file list of `WP_LANG_DIR` (cache group `translation_files`), which
  WordPress keeps for an hour.
- It throws when the languages directory (or its parent, when it does not exist yet) is not
  writable or `wp_can_install_language_pack()` refuses.
- It tries every locale with `wp_download_language_pack()` and throws one `RuntimeException`
  naming the failed and the downloaded ones.
- For the time of the download it answers `true` to the filter `file_mod_allowed` for the
  contexts `can_install_language_pack` and `download_language_pack` only. Bedrock sets
  `DISALLOW_FILE_MODS` outside development; everything else stays forbidden.
- An installed translation is never updated by this command; `wp language core update` does that.

`I18n\CoreContextFallback` keeps one core string translated while the installed translation is
older than WordPress. It hooks `gettext_with_context_default`; for the text `Breadcrumbs` with
the context `aria label` it returns the translation without the context when the one with the
context is missing. Remove an entry of its list, and the class with the last entry, once the
core translation of every language of the site has the string with its context.

### Services of `MB\RealEstate\I18n`

All are registered in `boot()` of `mb-real-estate.php`. "Guard" says how the service behaves
without Polylang.

| Class | Hooks | Contract | Guard |
| --- | --- | --- | --- |
| `TextDomain` | `init` | `load_plugin_textdomain( 'mb-real-estate', false, '<plugin dir>/languages' )` | none needed |
| `TranslatedContent` | `pll_get_post_types`, `pll_get_taxonomies`, `pll_copy_post_metas` (10) | declares what is translated and which meta is shared; hides our types from the settings page of Polylang, where they could be turned off | hooks never fire |
| `TranslatedPassword` | `wp_insert_post_data`, `pre_post_update`, `pll_save_post` (20) | one password for all translations | returns early |
| `TranslationAccess` | `load-post-new.php` (5), `load-post.php` (5), `load-edit.php` (5), `add_term_relationship`, `edited_post_translations`, `pll_copy_post_metas` and `pll_copy_taxonomies` (`PHP_INT_MAX`) | only editable properties are translated, linked or moved to another language | returns early |
| `CatalogTranslations` | `pll_pre_translation_url`, `pll_translation_url` | address of the catalog in the other language without counting its properties | hooks never fire |
| `CoreContextFallback` | `gettext_with_context_default` | see above | none needed |
| `PreviewLanguage` | `pll_filtered_rest_routes` | block previews in the language of the edited post | hook never fires |
| `TranslatedTerms` (static) | none | translation of a term | returns the given ID |
| `LanguageSetup`, `CoreTranslations` | none | used by the command | `is_available()` |

### Shared meta (`TranslatedContent::share_meta`)

- Applies only when the source post is a property.
- Adds every non-string key of `MetaKey` to the keys that Polylang copies.
- On a synchronization of an existing translation (`$is_sync`) it removes the string keys, also
  when the Polylang setting "Custom fields" has added them. A new translation is filled with all
  keys, so it starts with the address of the original.
- During `pll_save_post` a key is skipped when the source has no value or the default and the
  target has a real one: an empty translation never erases a filled property.
- During `added_post_meta` a key is skipped when the target already has a row: Polylang would add
  a second one.
- Clearing a filled value is a change and is copied at the moment it is made.

### One password (`TranslatedPassword`)

- A new translation started with the "+" of Polylang gets the password of the original in
  `wp_insert_post_data`, before the editor publishes it.
- After a save (`pll_save_post`, priority 20, after Polylang has copied the meta) the password of
  the saved property is written to its other translations with `wp_update_post()`. Setting,
  changing and removing a password are all shared.
- A save that did not touch the password, while another translation has one, gives the saved
  property that password.
- Translations of another post type and private ones are skipped. A property that became private
  (WordPress removes its password) does not open its translations.
- A user who cannot edit every other translation cannot change or remove their password; the
  saved property gets the shared password back only when it had the same one before the save.
- WP-CLI and WP-Cron have no user and may do everything.

### Access to translations (`TranslationAccess`)

| Request | Rule | Refusal |
| --- | --- | --- |
| `post-new.php?from_post=<id>` (start a translation) | `edit_post` on the original | HTTP 403 |
| `post.php` with `post_tr_lang` that changes a link | `edit_post` on every property of the old and the new groups, the present translations of an added property included | HTTP 403 |
| The same, linking a property and a post of another type | never allowed, for anybody | HTTP 403 |
| Any write of a `language` term for a property that has translations (`add_term_relationship`: Quick Edit, bulk edit, editor, `pll_set_post_language()`) | `edit_post` on every translation | HTTP 403 |
| `edit.php` bulk edit with `inline_lang_choice` | checked as a whole before the first change | HTTP 403 |

- A form that changes no link passes. A property without translations changes its language
  freely.
- The refusal is `wp_die()` with status 403 and a translated message, before Polylang copies or
  links anything.
- `unlink_replaced()` removes the `post_translations` term from a post that Polylang dropped from
  the list of a group but left in the group. It runs for every post type.
- `keep_closed()` returns no keys to copy (meta and taxonomies) when the two posts are a property
  and another type, or when an existing translation would write to a property that has a
  password or is private and that the user cannot edit.

### Term translations

| Function | Returns | Used by |
| --- | --- | --- |
| `I18n\TranslatedTerms::find( int $term_id, string $language ): int` | the translation, or the given ID when there is none or it could not be read | `Grid\GridFilters` for the filters `type` and `district` of the catalog page |
| `I18n\TranslatedTerms::read( int $term_id, string $language ): ?int` | the same, but `null` when the database failed while the translation was read | `Rest\PropertiesController` |
| `Taxonomies\PropertyTerms::original_slug( WP_Term $term ): string` | the slug of the term in the default language | `Seo\CatalogTitle`, `Seo\PropertySchema` |
| `mbre_term_links( string $taxonomy, array $texts ): array` (theme) | links by Ukrainian slug to the terms of the current language | patterns of the theme |

`read()` flushes the query state of `$wpdb`, asks `pll_get_term()`, and treats an empty answer
together with a non-empty `$wpdb->last_error` as a failure. It then removes the cached empty
result (`clean_object_term_cache( $term_id, 'term' )`) so that a persistent object cache does not
keep it. Term ID `0` and a site without Polylang return the given ID.

**503 of the search route.** `GET /mbre/v1/properties` answers `503` with the code
`mbre_search_unavailable`, `Retry-After: 60` and `Cache-Control: no-store` when the translation of
the given `type` or `district` cannot be read, and when Polylang has lost its list of languages
(`Search\IndexLanguage::is_list_lost()`). The route is specified in
[0102](0102-property-search-api.md). The catalog page uses `find()` and does not answer 503 for
this failure.

### Language of the index and of a search

`Search\IndexLanguage` names the language of a row and of a search by one rule: Polylang,
otherwise the first two letters of `WPLANG` (`en` when empty). The index follows a change of the
language of a property without a save, because `Search\IndexSync` watches the `language`
taxonomy. The REST route takes `lang` as an enum of the Polylang languages. Details:
[0100](0100-property-search-index.md), [0102](0102-property-search-api.md).

### Catalog address in the other language (`CatalogTranslations`)

On the archive of `mbre_property`, `pll_pre_translation_url` returns the archive address of the
other language with the page parameter of the grid removed, and `pll_translation_url` drops the
address when that language has no published property. The check is one query for one ID
(`numberposts` 1, `orderby` none) instead of the count of all properties that Polylang would run.
The filter `pll_hide_archive_translation_url` of Polylang is therefore not consulted for this
archive.

### Language-aware links of the theme

All in `web/app/themes/mb-real-estate-theme/functions.php`. The theme names post types and
taxonomies as plain strings, so it does not fail while the plugin is inactive.

| Function | Contract |
| --- | --- |
| `mbre_catalog_url(): string` | `get_post_type_archive_link( 'mbre_property' )`, which Polylang gives the language prefix; the home page while the plugin is inactive |
| `mbre_find_terms( string $taxonomy, array $query ): array` | `get_terms()` in every language (`lang` empty), one query |
| `mbre_term_links( string $taxonomy, array $texts ): array` | finds terms by Ukrainian slug, replaces them with their translations when the page has a language, leaves out a term without one; a district links to `Grid\CatalogTerms::url()`, another term to `get_term_link()` |
| `mbre_main_districts(): array` | links to `podilskyi`, `pecherskyi`, `dniprovskyi` |
| `mbre_read_pages( array $query ): array` | pages in every language and status, one query |
| `mbre_find_pages(): array` | the pages `about`, `agencies`, `map`, `mortgage` (Ukrainian slugs, top level) in the language of the page, keyed by the Ukrainian slug; only published pages without a password |
| `mbre_page_links( array $links ): array` | text, permalink and page ID per slug; without the page the fallback address of the entry, or no entry |
| `mbre_map_url( mixed $url ): mixed` | callback of the filter `mbre_map_url`: the permalink of the map page in the language of the visitor, or the given value |

Rules for patterns and templates:

- A text lives in a PHP pattern, never in an HTML template or part, because an HTML file cannot
  call a translation function.
- An address is built by WordPress functions, never written from the root of the domain.
  `home_url( '/' )` gets the language prefix from Polylang; `home_url()` with a path does not,
  so section links are written as `home_url( '/' ) . '#agencies'`.
- A text is printed with `wp_kses( ..., array() )`, not `esc_html()`, so that WordPress can still
  make an apostrophe typographic.

The filter panel of the catalog reads the map address through
`apply_filters( 'mbre_map_url', '' )` (`Grid\GridPanel::map_url()`, see
[1001](1001-property-grid.md)); only a whole `http(s)` address with a host gives a link. The
header item "Map" and the footer link read the same pages through `mbre_page_links()`.

---

## Admin area/Editor contract

- **Polylang settings.** `mbre_property` and its translated taxonomies do not appear in the
  lists of the Polylang settings page, so they cannot be turned off there.
- **Translating a property.** The "+" of the Languages panel creates a translation filled with
  the numbers, flags, address and password of the original. After that each language keeps its
  own title, text and address.
- **Refusals.** The requests of the table "Access to translations" end with a 403 page. Quick
  Edit shows no reason: its spinner stays until "Cancel", and nothing is saved.
- **Block previews.** `PreviewLanguage` adds `wp/v2/block-renderer/<name>` for every registered
  block whose name starts with `mbre/` to the routes of `pll_filtered_rest_routes`. The editor
  script of Polylang then adds `lang` to the preview requests, so the previews show properties,
  types and districts in the language of the edited post. No block script takes part, and a new
  `mbre/` block is covered automatically. See [1009](1009-property-editor-panels.md).
- **Site editor.** The header pattern contains the switcher only when the block
  `polylang/language-switcher` is registered. In the site editor the switcher keeps its natural
  width (the rule of `languages.css` also matches the block wrapper), so the canvas does not
  scroll sideways. The site editor has no language field, so previews there use the default
  language.
- **Saved template parts.** A header, footer or template saved in the site editor is stored in
  the database as a copy: it is no longer translated, and its links stay as saved. Texts are
  changed in the patterns of the theme. Resetting the part returns to the file.

---

## Frontend/runtime contract

### Switcher markup

The header pattern (`patterns/header.php`) prints
`<!-- wp:polylang/language-switcher {"layout":"horizontal","className":"mbre-languages"} /-->`.
The theme changes the rendered block in `mbre_prepare_language_switcher()` (filter
`render_block_polylang/language-switcher`):

- When the rendered block has fewer than two `hreflang` attributes, the output is empty.
- The element with the class `pll-switcher` gets `aria-label` "Language" (text domain of the
  theme), `data-wp-interactive="mbre/languages"` and
  `data-wp-router-region="mbre-languages-<n>"` (`wp_unique_prefixed_id()`: the same on every page,
  different for a second switcher).
- In every link the text of the element `pll-switcher-label` becomes
  `mbre_language_label( <lang> )` and the link gets `aria-label="<label>, <full name>"`.
- `lang`, `hreflang`, `href` and `aria-current` stay as Polylang printed them (the English link
  has `lang="en-US"`).

`mbre_language_label( string $language ): string` returns `UA` for `uk` and the upper-cased part
before the hyphen for anything else.

The namespace `mbre/languages` has no store. It exists only to make the switcher a region of the
Interactivity API router, so a client-side navigation of the catalog replaces its links with the
ones the server rendered for the new filters.

### Styles

`assets/css/languages.css`, handle `mbre-languages`, registered with `wp_enqueue_block_style()`
for `polylang/language-switcher`: it loads only on a page with the switcher. Each link is at
least 44 by 44 px. Colors, radius, spacing and font size come from `theme.json` variables. The
place of the switcher in the header row belongs to `menu.css`
(see [0004](0004-theme-design-system.md)).

### Source strings and translation files

| | Plugin | Theme |
| --- | --- | --- |
| Text domain | `mb-real-estate` (`I18n\TextDomain::DOMAIN`, header `Domain Path: /languages`) | `mb-real-estate-theme` (header of `style.css`) |
| Loading | `load_plugin_textdomain()` on `init` | by WordPress itself, no `load_theme_textdomain()` call |
| Template | `languages/mb-real-estate.pot` | `languages/mb-real-estate-theme.pot` |
| Translation, edited by hand | `languages/mb-real-estate-uk.po` | `languages/uk.po` |
| PHP strings | `languages/mb-real-estate-uk.l10n.php` | `languages/uk.l10n.php` |
| Script strings | `languages/mb-real-estate-uk-<md5 of script path>.json` | none |

- Source strings are English. There are no `.mo` files: WordPress reads `.l10n.php`.
- The `.po` files are the only ones edited by hand. `composer i18n` regenerates everything else
  with `wp i18n` (`make-pot`, `update-po`, `make-php`, `make-json`) from a fresh `npm run build`.
- Nine JSON files exist, one per built script with strings: `build/admin/index-page.js`,
  `build/editor/property-panel.js` and the `index.js` of the blocks `agencies`,
  `mortgage-calculator`, `property-card`, `property-gallery`, `property-grid`, `property-map`,
  `property-summary`.
- Editor scripts of blocks get the domain from `"textdomain": "mb-real-estate"` in `block.json`
  and find their JSON in the languages directory that the text domain registered. The property
  panel (`Editor\PropertyPanel`) and the index page (`Admin\IndexPage`) call
  `wp_set_script_translations()` with the path.
- Front-end script modules (`view.js`) have no strings: their texts are rendered by the server
  or passed in the state. A module with strings would need
  `wp_set_script_module_translations()`.
- Ukrainian translations use the typographic apostrophe (U+2019) between letters, in the plugin
  and in the theme.
- `make-pot` needs no network: `bin/i18n-schema.php`, loaded with `--require`, gives the command
  the list of translated `block.json` fields from `bin/block-i18n.json`, a copy of the file of
  WordPress. The theme is extracted with `--skip-theme-json`: names in `theme.json` stay English.

---

## Extensibility

| Hook | Type | Arguments | Purpose |
| --- | --- | --- | --- |
| `mbre_map_url` | filter | `mixed $url` (starts as `''`) | address of the map search page in the language of the visitor; the theme answers it |

Polylang filters that the project relies on: `pll_get_post_types`, `pll_get_taxonomies`,
`pll_copy_post_metas`, `pll_copy_taxonomies`, `pll_save_post`, `pll_pre_translation_url`,
`pll_translation_url`, `pll_filtered_rest_routes`, `pll_rel_hreflang_attributes`
(the last one in [0105](0105-seo.md)). A Polylang upgrade must be checked against them.

---

## Performance considerations

- The catalog asks whether the other language has one property instead of counting all of them:
  one cheap query instead of 14-20 ms with 7000 properties and no object cache.
- `mbre_term_links()` and `mbre_find_pages()` read all their terms and pages in one query each
  and a second one for the translations; the footer reuses what the header has read. Tests hold
  the number of queries and check that it does not grow with the number of links.
- The language setup assigns languages with direct SQL: 9703 posts and 46 terms in 0.6 s on a
  site with 9700 properties.
- Pages became about 23 percent slower after Polylang was added (k6 in CI). The cause was not
  investigated.

---

## Security considerations

- A translation must not reveal what the password of a property hides. Hence the shared
  password, and the rule that a card, a description or structured data is never built for a
  property with a password.
- Polylang asks only for `read_post` to translate or link. The plugin asks for `edit_post` on
  every property of the groups involved, whatever their status, because a password set later
  goes to every translation.
- Request parameters read by `TranslationAccess` (`from_post`, `post_ID`, `post_tr_lang`,
  `inline_lang_choice`, `post`) are only used to refuse; they are cast with `absint()` or
  `sanitize_key()`, and the nonce is checked by Polylang.
- The download of a core translation lifts `DISALLOW_FILE_MODS` for two contexts only and only
  while the command runs.
- Switcher links keep unknown query parameters; they are escaped by Polylang, and a test checks
  that markup in a parameter is not printed.

---

## Known limits and open decisions

Accepted limits:

- **English price format.** An English page shows `$85 000` with a space, not `$85,000`. The
  owner postponed the change (2026-12-24).
- **Agency names stay Ukrainian on English pages.** Agencies are not translated, and no
  transliteration exists. Noticed, not decided.
- **Catalog page and a failed term translation.** When the database fails while the translation
  of a district is read, the catalog page may say that nothing is found with status 200; only
  the REST route answers 503 (#144).
- **Site editor previews** use the default language, also for an English page opened there.
- **Shared values are not fully protected.** A value cleared in a new translation before its
  first save stays in the original and comes back; two tabs with the two languages overwrite
  each other; two filled properties linked later differ until the second one is saved. A full
  solution needs a stored mark of the first synchronization, that is a new meta key (#90).
- **Links made by code are not checked** (`pll_save_post_translations()`, translations passed to
  `pll_insert_post()`): no request of the free Polylang leads there, and the generator uses it
  for pairs it has just created.
- **Polylang shows the title of a linked translation**, also of a draft, in the search field of
  its Languages panel to everybody who can open the editor.
- **"Featured image" synchronization of Polylang must stay off**: the main photo of one version
  would replace that of the other. The setup command does not touch the setting.
- **Language codes longer than two letters** are cut to two in the index; `IndexLanguage` reports
  it with `_doing_it_wrong()`.
- **A header saved in the site editor** before the switcher existed has none until it is reset.
- **The switcher in the site editor** shows full language names, underlined and without padding:
  only its width was corrected (#176).
- **`CoreContextFallback` is temporary.** It stays until the Ukrainian core translation has the
  string "Breadcrumbs" with its context.
- **The setup needs wordpress.org.** CI retries the command three times with a pause of ten
  seconds.
- **English street names.** About a hundred generated street names look clumsy in English; see
  [0103](0103-demo-data-generator.md).

Gaps against the plan and the prototype:

- The first switcher showed the full names of the languages; the labels "UA" and "EN" of the
  prototype were restored on the owner's request (#157). No gap remains.
- The plan says agencies are shared by both languages; the code agrees.

Open decisions for the owner (from #90, none confirmed yet):

1. Confirm the rule "one password for all language versions of a property".
2. Confirm the rule "translate and link only what you may edit" (authors and contributors
   translate only their own properties; a contributor cannot start the translation of an own
   published property).
3. For an open original, Polylang writes the numbers of a linked translation also when the
   author of that translation cannot edit the original. So a contributor can change the numbers
   of a published property through a translation, without a review. Close it or accept it.
4. Whether to add the stored mark of the first synchronization (see "Shared values" above).

Never verified:

- The admin screens of Polylang, Quick Edit after a 403, and creating a translation in the block
  editor, in a real browser.
- A real screen reader and voice control on the switcher.
- A real download of a core translation on a production server.
- A persistent object cache (Redis) for the cleanup after a failed term translation.
- The rules with three languages: a random check found links that change without the right to
  edit. They must be reviewed before a third language is added.

---

## Acceptance criteria

PHPUnit paths are relative to `web/app/plugins/mb-real-estate/`; `tests/e2e/` is at the
repository root.

- [x] `wp mbre languages setup` creates `uk` (default) and `en`, and gives existing properties
  and terms the default language (`tests/Polylang/LanguagesTest.php`)
- [x] Only English has a prefix in the address, and attachments are not translated
  (`tests/Polylang/LanguagesTest.php`)
- [x] A second run of the setup creates nothing and changes no option or language
  (`tests/Polylang/LanguagesTest.php`)
- [x] A language whose code and locale do not match stops the setup before any change
  (`tests/Polylang/LanguagesTest.php`)
- [x] The setup prints its results and the index warning before a failed download ends it
  (`tests/Polylang/LanguagesTest.php`)
- [x] `wp mbre languages status --format=json` lists the languages, their published properties
  and the content without a language (`tests/Polylang/LanguagesTest.php`)
- [x] Properties, types, locations and features are translated; agencies are not
  (`tests/Polylang/LanguagesTest.php`)
- [x] Numbers and flags changed in one language reach the other; the address does not
  (`tests/Polylang/LanguagesTest.php`)
- [x] An empty translation never erases a filled value of the original
  (`tests/Polylang/LanguagesTest.php`)
- [x] All translations of a property share one password, also a new translation and a linked one
  (`tests/Polylang/LanguagesTest.php`)
- [x] A user without `edit_post` on a property cannot translate it, link it or change the
  language of its group; the answer is 403 (`tests/Polylang/LanguagesTest.php`)
- [x] A property can only be linked to a property (`tests/Polylang/LanguagesTest.php`)
- [x] The catalog links to its other language only when that one has a property, without a
  count query (`tests/Polylang/LanguagesTest.php`)
- [x] Without Polylang the password and access services register no hooks
  (`tests/Integration/I18n/TranslatedPasswordTest.php`)
- [x] The switcher appears only when both languages have content, shows "UA" and "EN", marks the
  current one and is a router region (`tests/Polylang/SiteLanguagesTest.php`,
  `tests/e2e/languages.spec.js`)
- [x] A language other than Ukrainian gets its code in capitals as the label
  (`tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] In the catalog the switcher keeps the filters, drops the page number and escapes unknown
  parameters (`tests/Polylang/SiteLanguagesTest.php`)
- [x] The switcher follows filters chosen without a page load and leads from a property to the
  same property in the other language (`tests/e2e/languages.spec.js`)
- [x] A type or a district from the address of one language filters by its translation in the
  other; without a translation the given term stays (`tests/Polylang/SiteLanguagesTest.php`)
- [x] The search route answers 503 when a term translation or the list of languages cannot be
  read, and an earlier database error is not taken for one
  (`tests/Polylang/SiteLanguagesTest.php`)
- [x] Block previews of `mbre/` blocks are requested with the language of the edited post
  (`tests/Polylang/SiteLanguagesTest.php`, `tests/e2e/editor.spec.js`)
- [x] Links of the header, the footer and the catalog panel lead to pages of the language of the
  page, the map page included (`tests/Polylang/SiteLanguagesTest.php`, `tests/e2e/menu.spec.js`)
- [x] Every string of both `.po` files is translated, none is fuzzy, and the `.l10n.php` and
  JSON files match them (`tests/Integration/I18n/TranslationsTest.php`)
- [x] No file of the theme has Ukrainian text or an address from the root of the domain, and
  every text of the theme has a translation (`tests/Integration/Theme/TemplatesTest.php`)
- [x] A committed `.pot` that differs from the code fails CI, without a network (CI job
  "Blocks", step "Check the translation templates"; `tests/Unit/TranslationSchemaTest.php`)
- [x] The core translation is downloaded only when missing, every locale is tried, and file
  changes stay forbidden for everything else (`tests/Integration/I18n/CoreTranslationsTest.php`)
- [x] The breadcrumbs label of WordPress is translated with a translation older than WordPress
  (`tests/Integration/I18n/CoreContextFallbackTest.php`)
- [x] Ukrainian pages show core texts in Ukrainian and numbers with a comma; numbers for
  programs keep the point (`tests/e2e/languages.spec.js`)
- [x] The canvas of the site editor is not wider than its window (`tests/e2e/editor.spec.js`)
- [ ] An English page shows prices in the English format (not implemented; postponed by the
  owner)
- [ ] Agency names are shown in the language of the page (not implemented; no decision)
- [ ] The catalog page answers 503 when a term translation cannot be read (not implemented)
