# 1000 Property card

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #22, #23, #25, #26, #29, #30, #107, #110, #121, #166; `docs/project-plan.md`, the
  paragraph on the property card in the design section and week 2, day 5; prototype
  `docs/prototype/Catalog.dc.html` and `docs/prototype/Main.dc.html` (the card of both screens)
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [0102 Property search API](0102-property-search-api.md)
  - [0104 Property media](0104-property-media.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1003 Property gallery](1003-property-gallery.md)
  - [1004 Property summary](1004-property-summary.md)
  - [1008 Property map](1008-property-map.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

The property card is the main repeating element of the site: a photo with a badge and a photo
counter, the price, three facts, the address, the agency and the age of the listing. The whole
card is one link to the property page.

The feature has two layers. The data layer in `web/app/plugins/mb-real-estate/src/Card/` turns a
published property into a read-only object of plain texts (`PropertyCard`) and loads the data of
many cards with a fixed number of database queries. The presentation layer is the dynamic block
`mbre/property-card` in `web/app/plugins/mb-real-estate/blocks/property-card/`, which prints one
card for the property of its block context.

The card never decides which properties are listed. The property grid, the REST search and the
map list choose the properties and render this block for each of them. Other parts of the site
(the property page blocks and the SEO tags) reuse the data layer without the block.

---

## Goals

- One set of rules for what a card says: badge, age, price, figures, district and agency. Every
  place that shows a property uses them.
- The card shows the same district and the same agency that the search index filters by, and the
  same number of photos that the gallery of the property shows.
- A list of cards costs a number of queries that does not depend on the number of cards.
- A property that is not public (not published, or protected by a password) has no card.
- The surrounding block, not the card, decides the heading level of the card title and the
  `sizes` of its photo.
- The markup follows the card of the prototype and takes every color, font size, spacing and
  radius from `theme.json` presets.

## Non-goals

- Choosing, sorting or paging properties: see [1001 Property grid](1001-property-grid.md) and
  [0102 Property search API](0102-property-search-api.md).
- A visible title. The prototype card has none, so the title is text for screen readers inside
  the only link of the card.
- Block attributes. The card has no settings of its own; the block around it sets them through
  block context.
- A language-specific price format. The price is written the same way in Ukrainian and English
  (see "Known limits and open decisions").
- A persistent cache of card data or of card markup.

---

## User-facing behavior

What a visitor sees on a card, from top to bottom:

| Part | Rule |
| --- | --- |
| Photo | The featured image of the property, size `medium_large`, in a 3:2 box. Without a usable image a camera icon is shown instead. |
| Badge | "Sold" for a sold property. Otherwise "Price reduced" when the property has a price and a higher previous price. Otherwise "New" for a property published today or yesterday. Otherwise none. One badge at most. |
| Photo counter | The number of photos in the gallery, shown when it is above 0. Screen readers hear "N photo(s)". |
| Price | `$118 000`: a dollar sign and the amount with no-break spaces between thousands. Left out when the price is unknown (0). |
| Price per m² | The price divided by the area, rounded to a whole dollar, as "$1 888 per m²". Left out when the price or the area is unknown. |
| Rooms | "2 rooms". The Ukrainian translation uses one abbreviated form for any number, as the prototype does. Left out for 0. |
| Area | "62 m²" or "62.5 m²": one decimal at most, no zero decimal, in the number format of the language. Left out for 0. |
| Floor | An apartment (floor above 0): "5/9 fl.", or "5 fl." when the number of floors is unknown. A house (floor 0): "2 floors". Left out when both are 0. |
| Address | The street address and the district, joined with a comma. A property without a district shows its city. Empty parts are left out. |
| Agency | The name of the agency. |
| Age | "Today", "Yesterday", "3 days ago", "A week ago", "2 weeks ago", "A month ago", "2 months ago", "A year ago", "2 years ago". |

- A part with nothing to show is not printed at all: no empty element is left in the markup.
- A property with an unknown price still has a card. Its price row is absent, and so is the
  "Price reduced" badge.
- A sold property has the class `mbre-property-card--sold`, the badge "Sold" in place of any
  other badge, and a dimmed photo (opacity 0.6). The price and the other texts stay.
- The whole card is clickable. Hover (on devices that hover) and keyboard focus give the card a
  small shadow and color the price with the link hover color. The focus outline is drawn around
  the whole card.
- In a row of a grid every card is as tall as the tallest one and the footers (agency and age)
  stand on one line.
- When the text column of a card is 245 px wide or less (a 320 px phone), the icons of the three
  facts are hidden so that the facts fit one line.
- Nothing in a card is smaller than 13 px.

---

## Data model

### `PropertyCard`

`web/app/plugins/mb-real-estate/src/Card/PropertyCard.php`. A final class with public read-only
properties. All texts are plain text (HTML entities decoded, no markup): the caller escapes them
on output. An empty string means "do not show". Nothing is stored: every field is derived.

| Field | Type | Source and rule |
| --- | --- | --- |
| `id` | int | Post ID. |
| `title` | string | `get_the_title()`, tags stripped, entities decoded. |
| `url` | string | `get_permalink()`. |
| `image_id` | int | Featured image attachment ID, 0 without one. |
| `image_alt` | string | "Photo: {title}". |
| `photo_count` | int | `PhotoCounter::count()`: the size of the gallery. |
| `badge` | `Badge` or null | `Badge::choose()`. Never the sold state. |
| `badge_label` | string | "New", "Price reduced" or empty. |
| `price` | string | `Figures::money( mbre_price )`, empty for 0. |
| `price_per_meter` | string | "{money} per m²", empty when `Figures::price_per_meter()` is 0. |
| `rooms` | string | `_n( '%d room', '%d rooms' )`, empty for 0. |
| `area` | string | "{number} m²" through `LocalNumber::format()`, empty for 0. |
| `floor` | string | See "Floor" above; `mbre_floor` 0 means a house. |
| `address` | string | `mbre_address` and the district name, joined with ", ". |
| `agency` | string | Name of the main agency term, entities decoded. |
| `age` | string | Label of `ListingAge`, empty when the post has no date. |
| `is_sold` | bool | `mbre_sold`. |

The meta keys and their types belong to [0002 Property data model](0002-property-data-model.md).

### Rules without WordPress

These classes make no WordPress call and are covered by the unit suite.

| Class | Contract |
| --- | --- |
| `Badge` (enum, `src/Card/Badge.php`) | Cases `Fresh = 'new'` and `PriceReduced = 'price-reduced'`; the values are CSS modifiers. `FRESH_DAYS = 2`. `choose( int $price, int $previous_price, ?int $age_days ): ?self`: `PriceReduced` when `$price > 0` and `$previous_price > $price`; otherwise `Fresh` when the age is known and below 2 days; otherwise null. A reduced price wins over a new listing. |
| `ListingAge` (`src/Card/ListingAge.php`) | `between( DateTimeImmutable $published, DateTimeImmutable $now ): self` counts calendar days in the time zone of `$now`; a future date counts as 0. Fields `days`, `unit`, `count`. Days below 7: unit `Day`, count = days. Below 30: `Week`, `intdiv( days, 7 )`. Below 365: `Month`, `intdiv( days, 30 )`. Otherwise `Year`, `intdiv( days, 365 )`. |
| `AgeUnit` (enum, `src/Card/AgeUnit.php`) | `Day`, `Week`, `Month`, `Year`. |
| `Figures` (`src/Card/Figures.php`) | `money( int ): string` returns `$` and the amount with U+00A0 between thousands, no decimals. `price_per_meter( int $price, float $area ): int` is the rounded quotient, 0 when the area is not above 0. `floor_of_total( int $floor, int $floors_total ): string` is `"5/9"`, or `"5"` when the total is 0. |
| `Initials` (`src/Card/Initials.php`) | `of( string $name ): string`: the first characters of the first two words, or the first two characters of a single word, in upper case; apostrophes are part of a word; empty for a name without letters and digits. Used where an agency has no logo: [1004](1004-property-summary.md) and [1006](1006-agencies-block.md). |

Age labels: a count of 0 or 1 has its own string ("Today", "Yesterday", "A week ago", "A month
ago", "A year ago"), because the singular form of a plural string also covers 21 and 31 in
Ukrainian. Larger counts use `_n()` ("%d days ago" and so on).

### District and agency

`web/app/plugins/mb-real-estate/src/Taxonomies/PropertyTerms.php` holds the rules, the same as
in the search index ([0100](0100-property-search-index.md)):

- District: `PropertyTerms::district()`. The district is the second level of the location
  taxonomy. Of several districts of one property the lowest term ID wins. A location below a
  district counts as its district. A property with only a city shows the first location by name
  (the city).
- Agency: `PropertyTerms::main()`. Of several agencies the lowest term ID wins.
- A term that is in the object cache of a property but not in the database is skipped.

---

## Server-side contract

### Building a card

`web/app/plugins/mb-real-estate/src/Card/PropertyCardFactory.php`:

| Method | Contract |
| --- | --- |
| `create( int $post_id, ?DateTimeImmutable $now = null ): ?PropertyCard` | Returns the card of a property that `Property::is_public()` accepts: post type `mbre_property`, status `publish`, no password. Returns null for ID 0 or below (never the current post of the loop), a missing post, another post type, an unpublished property and one with a password. The password check does not depend on the visitor: the card would reveal the price and the address that the password hides. |
| `build( WP_Post $post, ?DateTimeImmutable $now = null ): PropertyCard` | Builds the card without a visibility check. Only for a caller that has checked the visitor itself (the summary block on the property page). |

`$now` defaults to `current_datetime()`. The publication moment is read in GMT, so a change of
the site time zone does not move it.

### Loading many cards

`web/app/plugins/mb-real-estate/src/Card/CardCache.php`: `CardCache::prime( int[] $post_ids ):
void`. A caller that renders a list calls it once before the first card. It primes:

1. the posts, their meta and their terms (`_prime_post_caches()`);
2. the parents of the locations, all terms of one level with one query
   (`PropertyTerms::prime_parents()`), which the district rule reads;
3. the featured image attachments and their meta;
4. the photo counts (`PhotoCounter::count()`).

An empty list does nothing and runs no query.

Query budget, with an empty object cache, whatever the number of cards:

| Locations of the cards | Queries of `prime()` |
| --- | --- |
| No parents | 7 |
| Districts (one level below the city) | 8 |
| Two levels below the city | 9 |
| Three levels below the city | 10 |

After priming, building the cards, checking and printing their photos and building the links of
their locations run no query. `CardCacheTest` fixes these numbers.

### Photo count

`web/app/plugins/mb-real-estate/src/Card/PhotoCounter.php`: `count( int[] $post_ids ):
array<int, int>`.

- Counts what the gallery of the property shows ([1003](1003-property-gallery.md),
  [0104](0104-property-media.md)): image attachments whose parent is the property and that have
  a file, plus the featured image when it is an image attached to another post or to none.
- One query for all properties that are not cached.
- Cache: object cache group `mbre_photo_counts`, registered as non-persistent (it lives for one
  request). An entry is `{ count, last_changed }` by post ID and is valid only while the
  `last_changed` value of the `posts` group is the same, so a photo added in the same request is
  counted.

### The block

`web/app/plugins/mb-real-estate/blocks/property-card/block.json`:

| Field | Value |
| --- | --- |
| `name` | `mbre/property-card` |
| `apiVersion` | 3 |
| `title`, `category`, `icon` | "Property Card", `theme`, `admin-home` |
| `attributes` | none |
| `supports` | `html: false` |
| `usesContext` | `postId`, `postType`, `mbre/headingLevel`, `mbre/imageSizes`, `mbre/cardLayout` |
| `providesContext` | none |
| `example` | `{}` |
| `editorScript` | `file:./index.js` |
| `style` | `file:./style-index.css` (handle `mbre-property-card-style`) |
| `render` | `file:./render.php` |

The block has no view script. `save` returns null: nothing but the block comment is stored.
Registration: `MB\RealEstate\Blocks\BlockRegistrar` registers every directory of `build/` that
has a `block.json`, on `init` (`web/app/plugins/mb-real-estate/src/Blocks/`).

Block context read by `render.php`:

| Key | Accepted | Otherwise |
| --- | --- | --- |
| `postId` | ID of a public property | nothing is printed |
| `mbre/headingLevel` | integer 2 to 6 (strict type) | `h3` |
| `mbre/imageSizes` | non-empty string, used as the `sizes` attribute of the photo | WordPress default `sizes` |
| `mbre/cardLayout` | `'row'`: adds the class `mbre-property-card--row` (photo beside the text) | photo above the text |

`postType` is read only by the editor script.

Markup printed by `render.php` (the card template):

```
article.mbre-property-card[.mbre-property-card--sold][.mbre-property-card--row]
  h2..h6.mbre-property-card__title > a.mbre-property-card__link > span.screen-reader-text
  div.mbre-property-card__media
    img.mbre-property-card__image | svg.mbre-property-card__icon.mbre-property-card__placeholder
    span.mbre-property-card__badge.mbre-property-card__badge--{new|price-reduced|sold}
    span.mbre-property-card__photos (svg, visible number, screen reader text)
  div.mbre-property-card__body
    p.mbre-property-card__row > span.mbre-property-card__price, span.mbre-property-card__note
    ul.mbre-property-card__facts[role=list] > li (svg, text) x up to 3
    p.mbre-property-card__address
    p.mbre-property-card__row.mbre-property-card__footer > span, span.mbre-property-card__note
```

- The wrapper attributes come from `get_block_wrapper_attributes()`.
- The card has exactly one link.
- The photo is printed with `wp_get_attachment_image()` and no explicit `loading` or
  `fetchpriority`: WordPress decides them.
- Every text is escaped at output (`esc_html`, `esc_attr`, `esc_url`, `tag_escape`).
- The elements and attributes of this template are an interface: the map list accepts only the
  ones listed in `web/app/plugins/mb-real-estate/blocks/property-map/cards.mjs`. A new element
  or attribute in the template must be added there too ([1008](1008-property-map.md)).

### Consumers

| Consumer | How it uses the card | Spec |
| --- | --- | --- |
| `mbre/property-grid` (`src/Grid/PropertyGrid.php`) | Calls `CardCache::prime()` once, then renders the saved card block once per property with `postId`, `postType`, `mbre/headingLevel` and `mbre/imageSizes`. | [1001](1001-property-grid.md) |
| REST field `card_html` of `GET mbre/v1/properties` (`src/Rest/PropertiesController.php`) | Returned only when `_fields` names it. `CardCache::prime()`, then `CardMarkup::render()` per property, in the locale of the requested language. | [0102](0102-property-search-api.md) |
| Map list (`blocks/property-map/`) | Requests `card_html`, cleans it against an allow-list and inserts it. Enqueues the style handles of the card block itself. | [1008](1008-property-map.md) |
| `mbre/property-summary` | `PropertyCardFactory::build()`, `Initials`, `Figures::money()`. | [1004](1004-property-summary.md) |
| `mbre/property-gallery` | `PropertyCardFactory::create()` for the badge and the sold state. | [1003](1003-property-gallery.md) |
| `mbre/mortgage-calculator`, `mbre/agencies` | `Figures::money()`, `Initials::of()`. | [1005](1005-mortgage-calculator.md), [1006](1006-agencies-block.md) |
| SEO tags (`src/Seo/SearchEngineTags.php`, `SocialTags.php`, `PropertySchema.php`) | `PropertyCardFactory::create()` for the description, the link preview image and the structured data of a property page. | [0105](0105-seo.md) |
| Catalog filter lists (`src/Grid/GridFilters.php`) | `Figures::money()` for the price limits. | [1001](1001-property-grid.md) |

`web/app/plugins/mb-real-estate/src/Card/CardMarkup.php`: `CardMarkup::render( int $post_id ):
string` renders the card block outside a page with the fixed context `mbre/headingLevel` 2,
`mbre/imageSizes` `132px` and `mbre/cardLayout` `row`. It returns an empty string for a property
that is not public.

---

## Admin area/Editor contract

`web/app/plugins/mb-real-estate/blocks/property-card/edit.js` and `index.js`. The block has no
InspectorControls and no toolbar controls.

| Where the block stands | What the editor shows |
| --- | --- |
| Inside `mbre/property-grid` | An empty wrapper. The block is the hidden card template of the grid: its editing mode is `disabled`, so it cannot be selected, is left out of the List View and makes no preview request. The grid draws the preview of all cards itself. |
| In a property, or in a Query Loop of properties (context `postId` set and `postType` equal to `mbre_property`) | The real card through `ServerSideRender`, wrapped in `Disabled` so that the link cannot be followed. |
| The same, but the server returns nothing | A placeholder: "The card appears when the property is published without a password." |
| Anywhere else | A placeholder: "Place this block in a property or in a Query Loop that lists properties." |

- The preview request carries `post_id` and, when the saved property is loaded, its `modified`
  date as `mbre_modified`. The date changes when the property is saved, so the preview is
  requested again after a save and only then
  (`web/app/plugins/mb-real-estate/editor/server-preview/`). The shared preview mechanics belong
  to [1009 Property editor panels](1009-property-editor-panels.md).
- The block renderer endpoint of WordPress requires the right to edit the property, so a user
  without it sees the error placeholder of `ServerSideRender`.

---

## Frontend/runtime contract

- Assets: one stylesheet, `build/property-card/style-index.css` (with an RTL version), loaded
  with the block. No script on the front end.
- Styles hang on `.mbre-property-card`, not on the generated `.wp-block-mbre-property-card`
  class: in the editor the preview wrapper has that class too.
- All colors, font sizes, spacing, radii and the shadow are `theme.json` presets through
  WordPress CSS variables ([0004 Theme design system](0004-theme-design-system.md)). The only
  literal sizes are the row layout (photo 132 px wide, at least 104 px high) and the container
  query at 245 px.
- The row layout (`mbre-property-card--row`) puts the photo beside the text for a narrow list.
  `CardMarkup::IMAGE_SIZES` (`132px`) repeats the photo width of the stylesheet: change both.
- Accessibility:
  - the title is a heading whose level the surrounding block sets; its text is visually hidden;
  - the link covers the card through a pseudo-element, so the card has one tab stop;
  - icons are `aria-hidden`; the photo counter has a spoken text; the facts are a list with
    `role="list"`;
  - the photo has the alternative text "Photo: {title}".
- Without JavaScript the card is complete: it has none.

---

## Performance considerations

- Hot path: a catalog page of 20 cards and a REST answer with `card_html`. Both call
  `CardCache::prime()` once. See the query budget above.
- The photo count is computed in PHP from `ID => parent` rows of one attachment query, which goes
  through the query cache of WordPress. A persistent count cache was rejected: every post change
  would orphan its entries.
- The grid passes a `sizes` attribute that matches its columns, so a 300 px card does not
  download the largest image file ([1001](1001-property-grid.md)).

---

## Security considerations

- The card of a password-protected or unpublished property does not exist, for any visitor and
  any role. This is checked in the factory, not in the template.
- All stored values are treated as untrusted at output: the title, the address and term names
  are escaped by the template even when they were saved past their sanitize callbacks.
- `card_html` is server-rendered markup. The map still cleans it on the client before inserting
  it ([1008](1008-property-map.md)).

---

## Known limits and open decisions

Accepted limits:

- The price has the same format in both languages: "$38 000" in English too, not "$38,000". The
  owner postponed an English format on 2026-12-24.
- "New" means published today or yesterday (`Badge::FRESH_DAYS = 2`). The plan gives no number;
  the prototype shows the badge only on such cards.
- Age buckets are integer divisions: 360 to 364 days read "12 months ago", 365 to 729 days "A
  year ago".
- The first location by name is shown for a property that has no district (the city). Decision
  (2026-12-22): the district of the card follows the rule of the index, and one more query per
  page is allowed for it.
- The index keeps the district it was built with. After a location gets another parent, the card
  shows the new district at once and the search finds the property by the old one until the
  index row is rewritten ([0100](0100-property-search-index.md)).
- A missing parent term of a location (a damaged database) costs one more query per card,
  because WordPress does not cache a term that is not there.
- An apartment whose floor is not filled in (0) is labelled like a house.
- The alternative text of the card photo is built from the title, not read from the attachment.
- The photo counter is shown over the placeholder when a property has photos but no featured
  image.
- Text in a card cannot be selected with the mouse: the link covers the card.
- The grid renders the card with `new WP_Block( ... )->render()`, not `render_block()`, so the
  filters `pre_render_block`, `render_block_data` and `render_block_context` do not run for it.
  This is fine while the card has no style supports.
- The sold look ("Sold" badge, dimmed photo) is not in the prototype. The catalog, the home page
  and the map never list sold properties, so this look appears only where the card block is
  placed directly, for example in a Query Loop.

Gaps against the prototype:

- No card shadow at rest; the photo box is 3:2 instead of a fixed 200 px height; spacing is
  rounded to the `theme.json` scale; the hover state of the whole card is an addition.

Not verified:

- A real phone, a screen reader, Firefox.
- The editor preview of the card for a user who cannot edit the listed property.

---

## Acceptance criteria

- [x] `Figures::money()` writes `$118 000` with no-break spaces and no decimals
  (`web/app/plugins/mb-real-estate/tests/Unit/Card/CardRulesTest.php`)
- [x] The price per square meter is rounded and is 0 when the price or the area is unknown
  (`web/app/plugins/mb-real-estate/tests/Unit/Card/CardRulesTest.php`)
- [x] A reduced price wins over a new listing, and a listing is new only today and yesterday
  (`web/app/plugins/mb-real-estate/tests/Unit/Card/CardRulesTest.php`)
- [x] The age changes its unit at 7, 30 and 365 calendar days, and a future date counts as today
  (`web/app/plugins/mb-real-estate/tests/Unit/Card/CardRulesTest.php`)
- [x] The initials of a name are the first characters of its first two words
  (`web/app/plugins/mb-real-estate/tests/Unit/Card/InitialsTest.php`)
- [x] An apartment card carries every field: price, price per m², rooms, area, floor, address
  with the district, agency, age, badge, photo count and the sold flag
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/PropertyCardFactoryTest.php`)
- [x] A house shows the number of its floors
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/PropertyCardFactoryTest.php`)
- [x] A property without values gives a card with empty strings, not an error
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/PropertyCardFactoryTest.php`)
- [x] The age survives a change of the site time zone, and the site clock is the default
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/PropertyCardFactoryTest.php`)
- [x] The area has one decimal at most and no HTML entity in any locale
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/PropertyCardFactoryTest.php`)
- [x] There is no card for ID 0, a missing post, another post type, a draft and a property with
  a password (`web/app/plugins/mb-real-estate/tests/Integration/Card/PropertyCardFactoryTest.php`)
- [x] After `CardCache::prime()` cards and their photos are built without a query
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/CardCacheTest.php`)
- [x] Priming costs 7 queries for 1 and for 6 properties, and one more per level of location
  parents (`web/app/plugins/mb-real-estate/tests/Integration/Card/CardCacheTest.php`)
- [x] The photo count equals the size of the gallery in every case of the featured image
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/CardCacheTest.php`)
- [x] A cached photo count follows an added photo, a deleted photo and a changed featured image
  (`web/app/plugins/mb-real-estate/tests/Integration/Card/CardCacheTest.php`)
- [x] The card, the summary and the index row name the same agency; the card, the breadcrumbs
  and the index row name the same district
  (`web/app/plugins/mb-real-estate/tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] The block prints one link, the photo with its alternative text, the badge and every figure
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] A card without photos shows the placeholder and leaves no empty element
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] The heading level comes from the context; 1, 7 and a string fall back to `h3`
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] The `sizes` of the photo comes from the context; an unusable value leaves the default
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] Markup in a title or an address is printed as text
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] A sold property shows the "Sold" badge instead of any other
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] The block prints nothing without a published property
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] The loading attributes of the photo are left to WordPress
  (`web/app/plugins/mb-real-estate/tests/Integration/Blocks/PropertyCardBlockTest.php`)
- [x] `card_html` is the row card with a level 2 heading and `sizes` of `132px`, only when
  `_fields` names it, with a fixed number of queries
  (`web/app/plugins/mb-real-estate/tests/Integration/Rest/PropertiesCardFieldTest.php`)
- [x] The texts of `card_html` are in the language of the request
  (`web/app/plugins/mb-real-estate/tests/Polylang/CardLanguageTest.php`)
- [x] In a row of the catalog the footers of the cards line up, the facts take one line at
  320 px and no text is smaller than 13 px (`tests/e2e/cards.spec.js`)
- [x] The preview arguments change when the property is saved and only then
  (`web/app/plugins/mb-real-estate/editor/server-preview/query-args.test.js`)
- [ ] Inside a grid the card is a hidden, disabled template in the editor (no automated test)
- [ ] The editor placeholders appear outside a property and for a property that is not public
  (no automated test)
- [ ] Hover and keyboard focus give the card a shadow and color the price (no automated test)
