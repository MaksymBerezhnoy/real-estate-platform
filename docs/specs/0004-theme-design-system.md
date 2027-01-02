# 0004 Theme design system

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #9, #47, #65, #84, #89, #99, #122, #157, #159, #161, #163, #166, #167, #169, #176,
  #200; plan section on design (design system, header, filter panel); prototype
  `docs/prototype/Main.dc.html` (header, footer, colors, fonts)
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0105 SEO](0105-seo.md)
  - [1001 Property grid](1001-property-grid.md)

---

## Summary

The block theme `mb-real-estate-theme` (`web/app/themes/mb-real-estate-theme`, version 0.7.0) is
the design contract of the site. `theme.json` holds the design system: colors, fonts, font sizes,
spacing, radii and shadows. WordPress turns them into CSS variables, and every block of the plugin
and every stylesheet of the theme takes its values from those variables only.

This spec covers `theme.json` and the section style in `styles/`, `functions.php` with its hooks
and helpers, the five stylesheets in `assets/css`, the header and the footer (template parts and
their patterns), the shared responsive and accessibility rules, and the image and font assets.

The screens built from these parts (templates and the other patterns) are in
[0005](0005-site-pages-and-templates.md). The behavior of each block is in its own spec
(1000-1008).

---

## Goals

- One source for every color, font, font size, spacing step, radius and shadow: `theme.json`.
- Editors can pick only values of the design system, so a page cannot drift away from it.
- The header and the footer are the same on every page, in the language of the visitor, and their
  links never lead to a page that visitors cannot open.
- The header is one row at every screen width for text of the usual size.
- WCAG 2.2 AA for contrast, focus and target size, checked by tests where a test can check it.
- No request to a third party for fonts or styles.
- A stylesheet loads only on pages that need it.

## Non-goals

- No build step in the theme, no Sass, no JavaScript of its own. The phone menu is the overlay of
  the core navigation block.
- No Timber, Blade, Sage or Vite (project decision, see [0001](0001-platform-overview.md)).
- No dark color scheme and no styles for right-to-left languages.
- No style variations of the whole theme (`styles/*.json` at the top level). Only one section
  style exists.
- No pattern is offered in the inserter: every pattern has `Inserter: no`.
- `style.css` carries only the theme header and is not enqueued.

---

## User-facing behavior

### Header

One row on every page: the logo, the main menu, the language switcher.

| Item | Leads to | Without its page |
| --- | --- | --- |
| Logo (site name with the sign) | the home page | - |
| Buy | the catalog, the archive of `mbre_property` | the home page when the plugin is off |
| Map | the map search page | no item |
| Agencies | the agencies page | `#agencies` on the home page |
| Mortgage | the mortgage page | `#mortgage` on the home page |
| About the project | the page about the project | no item |

- "Its page" means a published page without a password, in the language of the visitor. A draft,
  a page in the trash, a page with a password and a page under another page do not count.
- The item of the open page is marked with `aria-current="page"` and a green line under it. "Buy"
  is marked on the catalog, with any filters and on any page of the results; the plugin service
  `MB\RealEstate\Grid\CatalogMenuLink` gives the link the full address that WordPress compares.
- The language switcher shows "UA" and "EN"; the current language is dark. A screen reader hears
  "UA, " and "EN, " followed by the full name of the language. With fewer than two languages the
  switcher is not printed. Its behavior is in [0003](0003-languages-and-translations.md).

Widths:

| Width | Header |
| --- | --- |
| below 600 px | logo on the left, then the languages and a menu button on the right; the button opens the links over the page |
| 600-767 px | only the sign of the logo (the name stays for screen readers), the five links, the languages |
| 768-959 px | logo with the name, the links 12 px apart, the languages |
| from 960 px | the same with wider gaps (links 32 px apart) |

With JavaScript off, a phone shows the links in rows of their own instead of a button that would
do nothing.

### Footer

A navy section at the end of every page:

| Part | Content |
| --- | --- |
| First column | site name (not a link) and one sentence about the platform |
| Buy | Apartments, Houses (the two property types), All properties (the catalog), Map search |
| Districts | Podilskyi, Pecherskyi, Dniprovskyi: the same three as the tiles of the home page |
| Project | About the project, Code on GitHub (the public repository), Agencies |
| Last line | "A demo project on WordPress. The property data is generated." |

- A link to a property type or a district that does not exist in the language of the page is left
  out. A list without links is left out together with its title.
- "Map search" and "About the project" follow the rule of the header: no link without the page.
  "Agencies" falls back to `#agencies` on the home page.
- Below 600 px the four parts stand one under another. From 600 px the three lists stand side by
  side; from 600 to 781 px the first column takes a row of its own above them.

---

## Data model

### theme.json: settings

File: `web/app/themes/mb-real-estate-theme/theme.json`. Schema version 3, `$schema` pinned to
`https://schemas.wp.org/wp/7.1/theme.json`.

| Setting | Value |
| --- | --- |
| `appearanceTools` | `true` |
| `useRootPaddingAwareAlignments` | `true` |
| `layout.contentSize` | `760px` |
| `layout.wideSize` | `1272px` |
| `spacing.units` | `px`, `em`, `rem`, `%`, `vh`, `vw` |
| `typography.fluid` | `true` |

Switched off for editors: `color.custom`, `color.customDuotone`, `color.customGradient`,
`color.defaultDuotone`, `color.defaultGradients`, `color.defaultPalette`,
`typography.customFontSize`, `typography.defaultFontSizes`, `typography.dropCap`,
`typography.writingMode`, `spacing.customSpacingSize`, `spacing.defaultSpacingSizes`,
`shadow.defaultPresets`. `color.duotone` and `color.gradients` are empty lists. There is no
`settings.custom` and no `settings.blocks`: no custom CSS properties and no per-block settings.

Color palette (`--wp--preset--color--{slug}`):

| Slug | Value | Role |
| --- | --- | --- |
| `base` | `#FFFFFF` | page and field background |
| `surface` | `#F5F7FA` | light panels |
| `line` | `#E3E8EE` | dividers |
| `silver` | `#C9D2DC` | strong line, text on navy |
| `control-border` | `#788899` | border of form fields and buttons |
| `muted` | `#4B5868` | secondary text |
| `contrast` | `#0F1B2D` | navy: text and footer |
| `contrast-line` | `#2A3A50` | line on navy |
| `primary` | `#087A4D` | green: brand and actions |
| `primary-hover` | `#065F3C` | dark green: hover |
| `primary-tint` | `#E6F4EE` | green tint |
| `accent` | `#FFD768` | yellow: labels, focus on navy |
| `on-accent` | `#2E2200` | text on yellow |
| `error` | `#B3261E` | form errors |

Font families (`--wp--preset--font-family--{slug}`):

| Slug | Stack | Files in `assets/fonts` | Weights |
| --- | --- | --- | --- |
| `body` | `Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif` | `inter/inter-latin.woff2`, `inter/inter-cyrillic.woff2`, `inter/inter-cyrillic-ext.woff2` | variable, 100-900 |
| `heading` | `Manrope, Inter, system-ui, sans-serif` | `manrope/manrope-latin.woff2`, `manrope/manrope-cyrillic.woff2`, `manrope/manrope-cyrillic-ext.woff2` | variable, 200-800 |

- Each file is one `fontFace` entry with `fontStyle: normal`, `fontDisplay: swap` and its own
  `unicodeRange`, so a browser loads only the subsets a page uses. There are no italic files.
- License: SIL Open Font License 1.1 for both; the text is `OFL.txt` next to the files. Source and
  download date are recorded in `data/README.md`, section "Fonts". The six files weigh about
  134 KB together.

Font sizes (`--wp--preset--font-size--{slug}`):

| Slug | Size | Fluid |
| --- | --- | --- |
| `xx-small` | 12px | no |
| `x-small` | 13px | no |
| `small` | 14px | no |
| `medium` | 15px | no |
| `large` | 18px | no |
| `x-large` | 20px | no |
| `xx-large` | 22px | no |
| `xxx-large` | 24px | 21px to 24px |
| `huge` | 30px | 24px to 30px |
| `x-huge` | 36px | 28px to 36px |
| `display` | 60px | 36px to 60px |

Spacing scale (`--wp--preset--spacing--{slug}`):

| Slug | Size | Slug | Size |
| --- | --- | --- | --- |
| `10` | 4px | `70` | 32px |
| `20` | 8px | `80` | 40px |
| `30` | 12px | `90` | 48px |
| `40` | 16px | `100` | `clamp(40px, 5vw, 64px)` |
| `50` | 20px | `110` | `clamp(56px, 7vw, 96px)` |
| `60` | 24px | | |

Radius presets (`--wp--preset--border-radius--{slug}`): `small` 6px, `medium` 10px, `large` 14px,
`x-large` 18px, `full` 9999px.

Shadow presets (`--wp--preset--shadow--{slug}`): `small` `0 2px 8px rgba(15, 27, 45, 0.18)`,
`large` `0 12px 32px rgba(15, 27, 45, 0.28)`.

### theme.json: styles

| Target | Style |
| --- | --- |
| Root | background `base`, text `contrast`, font `body`, size `medium`, weight 400, line height 1.5, block gap `60`, side padding `60` |
| Root `css` | `.wp-site-blocks` is a flex column at least `100vh` high and `main` grows, so the footer stays at the bottom of a short page |
| `link` | `primary`, underlined; hover `primary-hover`; `:focus-visible` outline 2px solid `primary`, offset 2px |
| `button` | background `primary`, text `base`, no border, radius `medium`, padding `30` and `60`, font `body`, size `medium`, weight 600, line height 1.6; hover `primary-hover`; the same focus outline |
| `heading` | text `contrast`, font `heading`, weight 800, letter spacing -0.01em, line height 1.15 |
| `h1` - `h6` | `x-huge` (letter spacing -0.02em, line height 1.12), `huge`, `xxx-large`, `x-large`, `large`, `medium` |
| `caption` | `muted`, `small` |
| `core/site-title` | font `heading`, `xx-large`, weight 800; link `contrast` without underline; `css` draws the logo: a 36px green tile (`primary`, radius `medium`) with a house icon in `base` as a CSS mask; the link is at least 44px high |
| `core/navigation` | weight 500; links `contrast` without underline; horizontal items have `padding-block: 11px` and a 3px bottom border that is `primary` on hover and for `[aria-current]`; vertical items have `padding-block: 6px` |
| `core/list` | `.mbre-link-list a` is `inline-block` |
| `core/paragraph` | `.mbre-more-link a` is `inline-block` with `padding-block` `30` |
| `core/post-date` | `muted`, `small` |

Declared in `theme.json`: custom template `wide-page` ("Wide page", post type `page`); template
parts `header` (area `header`) and `footer` (area `footer`).

### Section style

`styles/sections/section-contrast.json`: title "Navy section", slug `section-contrast`, block type
`core/group`, class `is-style-section-contrast`. Background `contrast`, text `silver`, headings
`base`, links `silver` without underline (hover `base`, underlined), focus outline `accent`. Site
title `base`; navigation weight 400 with the same link colors. The footer uses it.

### Assets

Images in `assets/images` (sources and licenses in `assets/images/README.md`):

| File | Used by | License |
| --- | --- | --- |
| `hero-kyiv-podil.webp` (1920 x 1280) | hero of the home page | Pexels License |
| `hero-kyiv-podil-map.webp`, `hero-kyiv-podil-lines.bin` | scene of the hero, made from the hero photo by `bin/build-hero-story.py` | Pexels License |
| `district-podilskyi.webp`, `district-pecherskyi.webp`, `district-dniprovskyi.webp` (1000 x 500) | district tiles | Pexels License |
| `social-kyiv-podil.jpg` (1200 x 630) | link previews | Pexels License |
| `site-icon.svg`, `site-icon.png` | icon of the site | GPL-2.0-or-later, drawn for the theme |

The photos keep their own license: the GPL of the theme does not cover them. The colors of
`site-icon.svg` repeat `primary` and `base` by value and must be changed together with the palette.

---

## Server-side contract

### Hooks of functions.php

File: `web/app/themes/mb-real-estate-theme/functions.php`. The functions are global, with the
`mbre_` prefix.

| Hook | Callback | What it does |
| --- | --- | --- |
| filter `mbre_map_url` | `mbre_map_url( mixed $url ): mixed` | returns the permalink of the map page in the language of the visitor, or the given value while there is no such page |
| filter `render_block_core/heading` | `mbre_update_catalog_title` | gives the heading with the class `mbre-catalog-title` the attributes `data-wp-interactive="mbre/catalog-title"` and `data-wp-router-region="mbre-catalog-title"` |
| filter `mbre_social_image` | `mbre_social_image(): array` | returns the address of `social-kyiv-podil.jpg`, 1200 and 630 |
| filter `get_site_icon_url` (10, 3 arguments) | `mbre_site_icon_url` | returns `site-icon.png` while the option `site_icon` of the site is empty |
| action `wp_head` | `mbre_print_theme_color` | prints `<meta name="theme-color">` with the `primary` color of the palette |
| filter `render_block_core/cover` | `mbre_delay_tile_photo` | gives the image of a cover with the class `mbre-tile` `width="1000"`, `height="500"` and `loading="lazy"` |
| filter `render_block_polylang/language-switcher` | `mbre_prepare_language_switcher` | names the switcher, shortens its labels, makes it a router region, prints nothing for fewer than two languages |
| action `init` | `mbre_add_cover_styles`, `mbre_add_language_styles`, `mbre_add_menu_styles`, `mbre_add_footer_styles` | register the block stylesheets below |
| action `enqueue_block_assets` | `mbre_add_property_styles` | enqueues the stylesheet of the property page |

The two router regions let the catalog update the heading and the switcher when a filter changes
the page without loading it (see [1001](1001-property-grid.md)). The theme defines no
Interactivity API store for the namespaces `mbre/catalog-title` and `mbre/languages`. The region
of the switcher is `mbre-languages-` followed by a counter from `wp_unique_prefixed_id()`.

The tags printed for search engines and link previews that use the icon, the color and the social
image are in [0105](0105-seo.md).

`functions.php` calls no `add_theme_support()`, registers no pattern category, no block style and
no menu location, and does not load a text domain: WordPress finds `languages/` of the active
theme itself.

### Helpers

| Function | Returns |
| --- | --- |
| `mbre_catalog_url(): string` | the archive link of `mbre_property`, or `home_url( '/' )` while the post type does not exist |
| `mbre_find_terms( string $taxonomy, array $query ): WP_Term[]` | terms in every language, read in one query |
| `mbre_term_links( string $taxonomy, array $texts ): array` | text and address by term slug, in the language of the page, without the terms that do not exist in it; a location gets the address of the filtered catalog (`CatalogTerms::url()`), another taxonomy its term link |
| `mbre_main_districts(): array` | the links of `podilskyi`, `pecherskyi`, `dniprovskyi`: one set for the tiles and the footer |
| `mbre_read_pages( array $query ): WP_Post[]` | pages in every language and status |
| `mbre_find_pages(): array` | the readable pages of the theme by the slug of the Ukrainian page: `about`, `agencies`, `map`, `mortgage`, top level only, translated with `pll_get_post()`, published and without a password |
| `mbre_page_links( array $links ): array` | text, address and page ID by slug; a link without a readable page keeps its fallback address or is left out |
| `mbre_menu( string $label, array $links, array $attributes ): string` | the markup of a `core/navigation` block with `core/navigation-link` items; `overlayMenu` defaults to `never`; a link with a page ID is of the kind `post-type`, so WordPress marks the open page |
| `mbre_language_label( string $language ): string` | `UA` for `uk`, else the language code in capitals |

The Ukrainian slugs `about`, `agencies`, `map` and `mortgage` are a contract between the theme and
`data/pages.json` (see [0005](0005-site-pages-and-templates.md)): the theme finds the pages by
them.

### Header and footer markup

`parts/header.html` and `parts/footer.html` each hold one pattern reference. The markup is built
in `patterns/header.php` (`mb-real-estate-theme/header`) and `patterns/footer.php`
(`mb-real-estate-theme/footer`), because an HTML part cannot call a translation function or build
an address.

Header: a full-width group (`base` background, 1px bottom border `line`, padding `30` top and
bottom) holding a wide flex group with the class `mbre-header`: `core/site-title` (level 0),
`core/navigation` (class `mbre-menu`, `overlayMenu: mobile`, `icon: menu`, label "Main
navigation", flex without wrap) and, when the block type `polylang/language-switcher` is
registered, that block with `layout: horizontal` and the class `mbre-languages`.

Footer: a full-width group with `is-style-section-contrast` (padding `90` top, `60` bottom)
holding `core/columns` with the class `mbre-footer-columns`: one column of 40% (site title without
a link, a paragraph at most 360px wide) and up to three columns of 20%, each an `h2` (`small`,
font `body`, weight 600) and a vertical `core/navigation` named after the heading. Below them a
group with a 1px top border `contrast-line` and the last line in `small`.

Every address comes from WordPress (`get_post_type_archive_link()`, `get_term_link()`,
`get_permalink()`, `home_url()`), so the links work in a subdirectory and with a language in the
address. Texts are printed with `wp_kses( ..., array() )`, not `esc_html()`, so WordPress can still
make an apostrophe typographic.

Translation of the theme strings and language-aware links are owned by
[0003](0003-languages-and-translations.md); the text domain is `mb-real-estate-theme`.

---

## Admin area/Editor contract

- Editors pick colors, font sizes, spacing and shadows only from the presets above. Custom values
  and the default presets of WordPress are switched off. `appearanceTools` stays on for borders,
  padding and block gap.
- The texts and links of the header, the footer and the templates are changed in their patterns,
  not in the Site Editor. The editor replaces a pattern with its content in the language of the
  administrator: the saved copy lives in the database, is no longer translated and no longer
  follows changes of the files. "Reset" in the Site Editor returns to the file.
- WordPress caches the list of pattern files per theme version. `Version` in `style.css` must be
  raised whenever a pattern is added, otherwise a running site may print nothing in its place.
- `assets/css/languages.css` also matches the wrapper of the switcher in the editor, so the canvas
  of the Site Editor does not scroll sideways.
- The names of colors and sizes in `theme.json` are English; only the editor shows them.

---

## Frontend/runtime contract

### Stylesheets

All have the theme `Version` as their version. Block stylesheets are registered with
`wp_enqueue_block_style()`, so WordPress loads each only on a page that has its block.

| Handle | File | Loads with |
| --- | --- | --- |
| `mbre-cover` | `assets/css/cover.css` | `core/cover` |
| `mbre-languages` | `assets/css/languages.css` | `polylang/language-switcher` |
| `mbre-menu` | `assets/css/menu.css` | `core/navigation` (styles `.mbre-header` and `.mbre-menu`) |
| `mbre-footer` | `assets/css/footer.css` | `core/columns` (styles `.mbre-footer-columns`) |
| `mbre-property` | `assets/css/property.css` | pages of a single `mbre_property`, and every admin request so that the Site Editor shows the template as the site does; registered with its `path`, so WordPress may print it into the page |

The theme has no script. The phone menu is driven by the script of the core navigation block.

### The variable rule

Blocks and theme stylesheets take colors, fonts, font sizes, spacing, radii and shadows only from
the WordPress variables of `theme.json`. In `blocks/*/style.scss` of the plugin there is no hex,
`rgb()` or `hsl()` color; a translucent color is made with `color-mix()` from a preset. The
variables the blocks rely on:

| Group | Slugs in use |
| --- | --- |
| `--wp--preset--color--*` | `base`, `surface`, `line`, `silver`, `control-border`, `muted`, `contrast`, `contrast-line`, `primary`, `primary-hover`, `primary-tint`, `accent`, `on-accent`, `error` |
| `--wp--preset--spacing--*` | `10`, `20`, `30`, `40`, `50`, `60`, `70`, `80`, `90` |
| `--wp--preset--font-size--*` | `x-small`, `small`, `medium`, `large`, `x-large`, `xxx-large`, `huge`, `x-huge` |
| `--wp--preset--font-family--*` | `heading`, `body` |
| `--wp--preset--border-radius--*` | `small`, `medium`, `large`, `x-large`, `full` |
| `--wp--preset--shadow--*` | `small`, `large` |
| other | `--wp--style--root--padding-left` |

Renaming or removing a slug in `theme.json` breaks the blocks that use it. Sizes of things (an
icon of 18px, a tile of 200px, a target of 44px, a column of 360px) are plain numbers. In the
block styles paddings, margins and gaps are presets, alone or inside `calc()`. The CSS of the
theme has a few plain numbers of its own: the 11px and 6px padding of menu items and the 10px gap
of the logo in `theme.json`, and the -10px margin of the menu button in `menu.css`.

### Classes

| Class | Kind | Set in | Styled in |
| --- | --- | --- | --- |
| `mbre-header`, `mbre-menu` | styling | `patterns/header.php` | `assets/css/menu.css` |
| `mbre-languages` | styling | `patterns/header.php` | `assets/css/languages.css`, `assets/css/menu.css` |
| `mbre-footer-columns` | styling | `patterns/footer.php` | `assets/css/footer.css` |
| `mbre-tile`, `mbre-more-tile`, `mbre-districts` | styling | `patterns/districts.php` | `assets/css/cover.css` |
| `mbre-more-link`, `mbre-link-list` | styling | patterns | `theme.json` |
| `mbre-property`, `mbre-property__price`, `mbre-property__description` | styling | `templates/single-mbre_property.html` | `assets/css/property.css` |
| `mbre-catalog-title` | marker for the filter of the heading | `patterns/catalog-title.php` | not styled |
| `property_description__js` | hook of the browser tests | `templates/single-mbre_property.html` | never styled |
| `photo_story_step__js` | hook of the photo story script | `patterns/hero.php` | never styled |

The header and the footer have no `__js` class and no script of the project.

### Breakpoints

| Width | Rule | File |
| --- | --- | --- |
| below 600 px | phone: menu button and overlay (fixed by the core navigation block), smaller tiles, last breadcrumb hidden | `menu.css`, `cover.css`, `property.css` |
| 600-767 px | only the sign of the logo; header gap `40` | `menu.css` |
| 600-781 px | footer lists in three columns, the first column above them | `footer.css` |
| 600-959 px | menu links `30` apart | `menu.css` |
| from 600 px | menu links that do not fit wrap as whole items | `menu.css` |
| from 768 px | the site name shrinks before the menu does (`flex-shrink: 1000000`) | `menu.css` |
| from 782 px | core columns stand side by side | WordPress |
| below 900 px | district tiles two by two | `cover.css` |
| below 960 px | header gap `60`, site name in `medium`, menu gap `40` | `menu.css` |
| from 960 px | header gap `80`, menu gap `70`; two columns on the property page | `menu.css`, `property.css` |

The blocks of the plugin use 600 px and 900 px, and container queries where a block measures its
own place. Media features in use besides width: `scripting`, `prefers-reduced-motion`,
`forced-colors`, `hover`.

### Accessibility

- Focus: every link and button has a visible `:focus-visible` outline, 2px solid `primary` with a
  2px offset. On navy the outline is `accent`, because green on navy is too close to 3:1. A
  district tile shows a 3px `accent` outline inside its edge. The current language shows `accent`.
- Form controls: a field border is `control-border`, at least 3:1 against `base`, `surface`,
  `primary-tint` and `contrast` (WCAG 1.4.11). A chosen chip and the current page may use
  `contrast`; a field with a wrong value uses `error`, which is at least 4.5:1 on `base` and
  `surface`.
- Targets for a finger at 375 px: links and controls of the header and of `main` are at least
  44 px high; the links of the footer are 34 px high (a 22.5 px line and 6 px above and below);
  breadcrumbs keep a 44 px area that takes no space, and at least 24 px where they take several
  lines.
- Links in running text stay underlined, so color alone does not mark them.
- The header keeps the tab order of the screen on a phone with `reading-flow: flex-visual`.
- The menu button and its dialog get their names from WordPress, in the language of the page.
- The header never makes a page scroll sideways at 320 to 1440 px; with text 1.5 times larger it
  takes more rows instead.

---

## Performance considerations

- Fonts are local, cut to three subsets each and loaded by `unicodeRange`.
- Block stylesheets load only with their block; `property.css` only on a property page. WordPress
  prints small stylesheets with a `path` into the page instead of requesting them.
- The district photos load lazily with fixed dimensions, so the page does not move when they
  arrive.
- The header and the footer read the four pages of the theme together (one query, and one more
  for the translations on an English page) and share the result in the request. The footer reads
  the terms of each taxonomy together: five term queries without an object cache, none with a warm
  one.

---

## Security considerations

- Every text of a pattern is escaped on output (`wp_kses( ..., array() )`, `esc_html()`,
  `esc_url()`, `esc_attr()`); block markup built by `mbre_menu()` is encoded by
  `get_comment_delimited_block_content()`.
- Every PHP file of the theme starts with `defined( 'ABSPATH' ) || exit;` (guarded by a test).
- `mbre_map_url()` accepts any type from an earlier callback and never throws.
- The theme makes no state-changing request and stores nothing.

---

## Known limits and open decisions

Accepted limits:

- **One row of the header is guaranteed only for text of the usual size.** There is room for text
  about 3% wider at 600 px and 10% wider at 768 px; beyond that the links wrap as whole items. A
  sixth menu item does not fit without another decision (#200).
- **The site name is hidden from 600 to 767 px**, because the breakpoint of the core overlay is
  fixed at 600 px and the name, five links and the switcher do not fit there (#161).
- **Tab order on a phone.** `reading-flow` works in Chromium only; in Safari and Firefox the
  languages and the menu button are visited in the order of the markup (#161).
- **Without JavaScript the phone header is several rows high** (#161).
- **Footer links are 34 px high, not 44.** Decision of the owner (2026-12-24): the footer is the
  end of the page and 44 px made it about 100 px longer on a phone. WCAG AA asks for 24 px (#167).
- **The switcher and the agency button keep a `silver` border** (1.53:1): their text identifies
  them, so WCAG 1.4.11 does not apply (#89).
- **The control border is darker than in the prototype**, which draws it with `silver` (#89).
- **Spacing and radii of the prototype are rounded to the scale** (a 28px gap is 32px, radii of 12
  and 16px are 14px) (#9).
- **The header differs from the prototype**, where the links wrap into more rows on a narrow
  screen. The plan records it.
- **A header, a footer or a template saved in the Site Editor** is a copy in the database: not
  translated, and its links stay as they were at the time of saving.
- **The icon of the theme cannot be removed in Settings**: "Remove Site Icon" leaves it. One file
  of 512 px serves every size (#163).
- **In the Site Editor the links of the switcher do not look as on the site** (full names,
  underlined) (#176).
- `property.css` is enqueued on every admin request, not only in the Site Editor.
- The stylesheets in `assets/css` are not checked by the style linter of the project, which covers
  only the plugin (see [0006](0006-quality-gates-and-ci.md)).
- Only the contrast of `control-border` and `error` is computed by a test. The other pairs of the
  palette were measured by hand when the palette was made.

Not verified:

- A real phone, a real screen reader, voice control, Firefox.
- The header, the footer and the templates in the Site Editor, apart from the side scroll of the
  canvas.
- `style.css` says `Requires at least: 7.0` while both JSON files pin the 7.1 schema. Which
  version is the real minimum was not checked.

---

## Acceptance criteria

- [x] No file of the theme has Ukrainian text or an address from the root of the domain, every PHP
  file has the `ABSPATH` guard, and every pattern slug that a file names is registered
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/TemplatesTest.php`)
- [x] Every string of the theme has a Ukrainian translation in the file that WordPress reads
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/TemplatesTest.php`)
- [x] `control-border` has a contrast of at least 3:1 on `base`, `surface`, `primary-tint` and
  `contrast` (`web/app/plugins/mb-real-estate/tests/Unit/Theme/ControlBorderTest.php`)
- [x] `error` has a contrast of at least 4.5:1 on `base` and `surface`
  (`web/app/plugins/mb-real-estate/tests/Unit/Theme/ControlBorderTest.php`)
- [x] The controls of the catalog filter, the home search and the calculator take their border
  color only from `control-border`, `contrast` or `error`
  (`web/app/plugins/mb-real-estate/tests/Unit/Theme/ControlBorderTest.php`)
- [x] The header and the footer print their texts in the language of the request
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] Every link of the header and the footer starts with the address of the site, also in a
  subdirectory (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] A link leads to its page only while the page is published and has no password; "Agencies"
  and "Mortgage" fall back to the sections of the home page, "Map" and "About the project" are
  left out (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] The link of the open page is the only one with `aria-current="page"`
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] The header keeps the order Buy, Map, Agencies, Mortgage, About the project when only some
  pages exist (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] A page with the right slug under another page is not a page of the menu
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] `mbre_map_url` returns the permalink of a readable map page, keeps the earlier value without
  it and survives an earlier callback that returns another type
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] A footer link to a missing term is left out, and a site without terms has no title above an
  empty list (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] The footer reads its terms with five queries
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] Without the plugin the catalog link leads to the home page
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`)
- [x] The switcher shows "UA" and "EN", and another language gets its code in capitals
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HeaderAndFooterTest.php`,
  `tests/e2e/languages.spec.js`)
- [x] The header is one row without side scroll at 320, 375, 599, 600, 767, 768, 960, 1024, 1280
  and 1440 px: at most 72 px high below 600 px and 73 px from 600 px (`tests/e2e/header.spec.js`)
- [x] With text 1.5 times larger the header takes more rows and the page does not scroll sideways
  (`tests/e2e/header.spec.js`)
- [x] On a phone the languages stand before the menu button, the menu opens and closes with the
  keyboard, and without JavaScript the links are on the page (`tests/e2e/header.spec.js`)
- [x] The lists of the footer stand side by side from 600 px (`tests/e2e/footer.spec.js`)
- [x] At 375 px the links and controls of the header and of `main` are at least 44 px high and the
  links of the footer are 34 px high (`tests/e2e/touch.spec.js`)
- [x] The links of the header and the footer lead to pages of the language of the page
  (`tests/e2e/menu.spec.js`)
- [x] A site without a chosen icon gets the icon of the theme, a chosen icon wins, and
  `theme-color` is the `primary` color
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/SiteIconTest.php`,
  `web/app/plugins/mb-real-estate/tests/Multisite/SiteIconTest.php`)
- [x] `mbre-property` is enqueued on a property page and in the admin, and not on the home page or
  the catalog (`web/app/plugins/mb-real-estate/tests/Integration/Theme/PropertyPageTest.php`)
- [x] The photo of a district tile has its width, its height and `loading="lazy"`
  (`web/app/plugins/mb-real-estate/tests/Integration/Theme/HomePageTest.php`)
- [x] The canvas of the Site Editor is not wider than its window (`tests/e2e/editor.spec.js`)
- [ ] No block style uses a color, a font or a spacing value that is not a preset of `theme.json`
  (no automated test; only the border colors of controls are checked)
- [ ] Every text and background pair of the palette in use meets WCAG AA (no automated test)
- [ ] The preset slugs listed under "The variable rule" exist in `theme.json` (no automated test)
