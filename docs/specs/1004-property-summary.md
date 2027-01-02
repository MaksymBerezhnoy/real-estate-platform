# 1004 Property summary

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #70, #72, #81, #85, #94, #107, #121, #122, #165, #166, #173, #174; plan section
  on design (row of the property page) and the stage 1 definition of done; prototype
  `docs/prototype/Property.dc.html` (title block, facts, characteristics, price panel)
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0004 Theme design system](0004-theme-design-system.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [0100 Property search index](0100-property-search-index.md)
  - [1000 Property card](1000-property-card.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1003 Property gallery](1003-property-gallery.md)
  - [1005 Mortgage calculator](1005-mortgage-calculator.md)
  - [1006 Agencies block](1006-agencies-block.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

`mbre/property-summary` is a dynamic block that prints the data of one property. One block type
covers four places of the property page; the attribute `part` chooses which one, and each part is
a block variation in the editor:

| `part` | Variation title | What it prints |
| --- | --- | --- |
| `price` (default) | Property Price | "Sold" label, price, price per square metre, monthly mortgage payment, agency, phone button, link to the agency's properties |
| `address` | Property Address | Street address and district |
| `facts` | Property Facts | Rooms, area, floor (or number of floors of a house), property type |
| `features` | Property Features | Heading and the features of the property as chips |

The property comes from the block context (`postId`). The block has no script: it is plain
server markup. Figures and texts come from the same card object that the property card uses
(`MB\RealEstate\Card\PropertyCardFactory`, see [1000](1000-property-card.md)), so the page of a
property repeats its card.

Registration: the block is built from `web/app/plugins/mb-real-estate/blocks/property-summary`
into `build/property-summary`, and `MB\RealEstate\Blocks\BlockRegistrar` registers every built
directory with a `block.json` on `init` (see [0001](0001-platform-overview.md)).

---

## Goals

- Show the price, the address, the key facts and the features of a property from its meta and
  terms, with one rule for each value shared with the card and the search index.
- Let the template place each part separately, so that the price can stand right after the
  address at every width.
- Let a buyer call the agency and open the other properties of the agency.
- Lead from the monthly payment to the mortgage calculator on the same page, without JavaScript.
- Print nothing for a part without data and for a property the visitor may not see.

## Non-goals

- No field that is not in the data model: construction year, living and kitchen area, condition,
  heating, bathroom, parking as a table, a "Nearby" list, the city in the address. Adding any of
  them is a change of the data model (see [0002](0002-property-data-model.md)).
- No dates: the age of the listing ("3 days ago") is shown on the card only.
- No number of the agency's properties: that number is shown by the agencies block (see
  [1006](1006-agencies-block.md)).
- No contact form, no favourites. The only contact is the phone link.
- No JavaScript and no Interactivity API store.
- The layout of the page (columns, the price staying in view) belongs to the theme (see
  [0005](0005-site-pages-and-templates.md)).

---

## User-facing behavior

### Price part

In this order, each line only when it has data:

1. "Sold", a dark label, for a sold property.
2. The price, for example `$118 000`.
3. A note: the price per square metre, a middle dot, and "from $1 156 per month". The monthly
   payment is a link to the calculator when the block has a calculator anchor.
4. The agency: a square with its initials, its name and the line "Real estate agency".
5. A button that calls the agency and shows its phone number.
6. A button "All properties of the agency" that opens the catalog filtered by the agency.

Rules:

- A sold property keeps its price and its price per square metre, has no monthly payment and no
  phone button. The agency and the link to its properties stay.
- Without a price the part shows only the agency. Without a price, an agency and the sold state
  the part prints nothing.
- The phone button is absent when the agency has no phone or the stored value has no digit.

### Address part

One line with a pin icon: the street address, a comma and the district. Without a district the
city stands in its place; a property with a district does not show the city. The part prints
nothing when both are empty.

### Facts part

A definition list with an icon for each fact:

| Label | Value | Left out when |
| --- | --- | --- |
| Rooms | The number | It is 0 |
| Area | For example `62 m²` or `62.5 m²` | The area is 0 |
| Floor | `5 of 9`, or `5` when the number of floors is unknown | See below |
| Floors | The number of floors, for a house | It is 0 |
| Property type | The name of the type term | The property has no type |

A property whose floor is 0 counts as a house: the label is "Floors" and the value is the number
of floors of the building. The part prints nothing when no fact is left.

### Features part

A section with the heading "Features" (level 2) and the names of the feature terms as chips,
sorted by name. Without features there is no heading and no markup.

### Visibility

- Every part prints nothing when the context has no post, the post is not an `mbre_property`, is
  not published, or has a password that this visitor has not entered.
- After the password is entered all parts appear, but the monthly payment is plain text: the
  calculator stays hidden for such a property, so a link would lead nowhere.

### Place on the property page

The template `single-mbre_property.html` of the theme uses the block four times: the address
right under the title, then the price part with `calculatorAnchor: "mortgage"` and the class
`mbre-property__price`, then the facts, the description, the features and the calculator with the
anchor `mortgage`. The order in the document is the same at every width. From 960 px the theme
puts the price part into a right column of 360 px and keeps it in view while the page scrolls
(`position: sticky`, only when the screen is at least 400 px high). Below 600 px the gallery
shows one photo, so the price is on the first screen of a phone. These rules live in
`web/app/themes/mb-real-estate-theme/assets/css/property.css` and are specified in
[0005](0005-site-pages-and-templates.md).

---

## Data model

`block.json` (`web/app/plugins/mb-real-estate/blocks/property-summary/block.json`):

| Field | Value |
| --- | --- |
| `name` | `mbre/property-summary` |
| `apiVersion` | 3 |
| `category` | `theme` |
| `attributes.part` | string, enum `price`, `address`, `facts`, `features`, default `price` |
| `attributes.calculatorAnchor` | string, default `""`; used by the price part only |
| `variations` | `price` (default), `address`, `facts`, `features`; each sets `part`, is active by `part` and has the scopes `inserter` and `transform` |
| `usesContext` | `postId`, `postType` |
| `supports` | `html: false` |
| `example` | `{}` |
| `editorScript` | `file:./index.js` |
| `style` | `file:./style-index.css` |
| `render` | `file:./render.php` |

There is no `save` function; the post content keeps only the block comment with its attributes.
A `part` outside the enum is replaced by the default, `price`, by WordPress.

Sources of each value (all read, none written):

| Value | Source | Rule |
| --- | --- | --- |
| Price | meta `mbre_price` (integer) | `Figures::money()`: `$` and the number with no-break spaces between thousands; empty when 0 |
| Price per square metre | `mbre_price`, `mbre_area` | Rounded price divided by area, as "`$1 903` per m²"; empty when either is 0 |
| Monthly payment | `mbre_price` | `( new Mortgage( $price ) )->monthly_payment` with the default terms, as "from %s per month" (see [1005](1005-mortgage-calculator.md)) |
| Sold | meta `mbre_sold` (boolean) | |
| Agency | taxonomy `mbre_agency` | `PropertyTerms::main()`: of several agencies the one with the lowest term ID |
| Initials | Agency name | `Initials::of()`: first letters of the first two words, or the first two letters of one word, upper case; an apostrophe is part of a word; empty for a name without letters and digits |
| Phone | term meta `mbre_phone` of the agency | `TermMetaKey::Phone->of()`: only digits, `+`, brackets, spaces and hyphens, at most 100 characters |
| Agency link | Agency term | `CatalogTerms::url()`: the catalog of the current language with `mbre_agency_id={term ID}` |
| Address | meta `mbre_address` (string) | Joined with the district by ", " |
| District | taxonomy `mbre_location` | `PropertyTerms::district()`: the second level of the locations, of several the lowest term ID; otherwise the first location by name (the city) |
| Rooms | meta `mbre_rooms` (integer) | |
| Area | meta `mbre_area` (number) | Rounded to one decimal, no decimal for a whole number, formatted by `number_format_i18n()`, as "%s m²" |
| Floor, floors | meta `mbre_floor`, `mbre_floors_total` (integer) | "%1$d of %2$d", or the floor alone; floor 0 means a house |
| Property type | taxonomy `mbre_property_type` | `PropertyTerms::main()`: the lowest term ID |
| Features | taxonomy `mbre_feature` | `PropertyTerms::find()`: all terms, by name |

The agency and the district follow the rules of the index row (see
[0100](0100-property-search-index.md)), so the catalog filtered by the agency of this page
contains this property, and the district shown here is the one the search finds it by.

### Formatting by language

- Texts are English source strings translated through the `mb-real-estate` text domain.
- The price format is the same in both languages: `$118 000` with no-break spaces.
- The area uses the decimal separator of the locale (a comma in Ukrainian).
- The type, the district and the features are terms translated by Polylang; the agency is one
  term for both languages, and its name is not translated (see
  [0003](0003-languages-and-translations.md)).
- The heading "Features" has the translation context `property page heading`, because the
  taxonomy label has another Ukrainian translation than the heading of the prototype.

---

## Server-side contract

Source: `web/app/plugins/mb-real-estate/blocks/property-summary/render.php`.

- The post ID is `$block->context['postId']`. A missing or zero ID prints nothing; the current
  post of the loop never stands in for it.
- The post must pass `Property::is_viewable()`: an `mbre_property` that is published and whose
  password, if any, this visitor has entered.
- The price, address and facts parts take the card from `PropertyCardFactory::build()`, which
  does not check visibility again; the features part reads only the terms.
- Wrapper: `get_block_wrapper_attributes()` with the classes `mbre-property-summary` and
  `mbre-property-summary--{part}`. The features part is a `<section>` with `aria-labelledby` of
  its heading (ID from `wp_unique_prefixed_id( 'mbre-property-summary-' )`); the other parts are a
  `<div>`.

### Markup by part

| Part | Elements |
| --- | --- |
| `price` | `p.mbre-property-summary__sold`, `p.mbre-property-summary__price`, `p.mbre-property-summary__note` (with `a.mbre-property-summary__link` for the payment), `div.mbre-property-summary__agency` (`span.mbre-property-summary__initials`, `p.mbre-property-summary__name`, `p.mbre-property-summary__label`), `a.mbre-property-summary__button.mbre-property-summary__button--call`, `a.mbre-property-summary__button` |
| `address` | `p.mbre-property-summary__address` with an icon |
| `facts` | `dl.mbre-property-summary__facts` of `div.mbre-property-summary__fact`, each with `dt.mbre-property-summary__label` (the icon in `span.mbre-property-summary__plate` is inside the `dt`) and `dd.mbre-property-summary__value` |
| `features` | `h2.mbre-property-summary__title`, `ul.mbre-property-summary__features[role=list]` of `li.mbre-property-summary__feature` |

### Calculator link

- Printed only for a property that is not sold and passes `Property::is_public()` (no password at
  all).
- The address is `sanitize_url( '#' . trim( $calculatorAnchor, "# \t\n\r" ) )`. The values
  `mortgage`, `#mortgage` and ` # mortgage ` all give `#mortgage`. When nothing usable is left
  (an empty value, `#`, `<>`, `a:b`), the payment is plain text.

### Phone link

- `href` is `tel:` and the phone with everything but digits removed, a leading `+` kept:
  `+380 (44) 000-01-01` gives `tel:+380440000101`. It is escaped with `esc_url()` and the `tel`
  protocol.
- The link text is the phone as stored, after a screen-reader-only prefix "Call the agency".
- Not printed for a sold property.

### Queries

On a property page the four parts together add two database queries with a cold cache (the photo
count of the card and the phone of the agency), and one when the gallery block stands above them.
The number does not depend on the number of features.

---

## Admin area/Editor contract

Source: `blocks/property-summary/edit.js`, `blocks/property-summary/index.js`.

- `index.js` registers the block with `registerBlockType( metadata.name, { edit: Edit } )` and no
  `save`.
- The inserter lists the four variations as separate blocks. The part of an inserted block is
  changed with the variation switcher of the editor ("Transform to variation"); the block has no
  control of its own for it.
- The price part has one setting in the sidebar panel "Settings": "Calculator anchor", a text
  field for the HTML anchor of the mortgage calculator on the same page. The value is saved in
  `calculatorAnchor` as typed.
- Inside a property (`context.postType === 'mbre_property'` and a `postId`) the editor shows the
  server render through `ServerSideRender` with the attributes `part` and `calculatorAnchor`,
  wrapped in `Disabled`. The preview request carries `post_id` and `mbre_modified`, so it is
  requested again after the property is saved and shows the saved values, not unsaved edits (see
  [1009](1009-property-editor-panels.md)).
- When the server prints nothing, the placeholder has the title and icon of the variation and
  the text "Nothing to show: the property has no such data, is not published or has a password."
- Anywhere else (a template in the Site Editor, a page) the block is a placeholder with the
  title, icon and description of its variation.

---

## Frontend/runtime contract

- Assets: the style `style-index.css` on pages that render the block and in the editor; the
  editor script `index.js` in the block editor. No view script.
- The block has no `__js` classes and no data attributes for scripts.
- Colors, spacing, radii, shadows and font sizes come from `theme.json` through the WordPress CSS
  variables. The left padding of a fact is `spacing--80` plus `spacing--40` (56 px) for the 44 px
  plate with the icon; no spacing value is written in pixels.
- The facts are a grid: `repeat( auto-fit, minmax( 150px, 1fr ) )`.
- Buttons are at least 48 px high. The payment link has a tap area 44 px high that takes no
  space.
- Long words wrap anywhere (`overflow-wrap: anywhere`), so an agency name or an address of one
  long word does not widen the page.
- Accessibility: the initials and every icon are `aria-hidden`; the features list has
  `role="list"`; the facts are a `<dl>`, and the icon stands inside the `<dt>` because a group of
  a `<dl>` may hold only `<dt>` and `<dd>`; links and buttons have a visible focus outline.
- The page works the same without JavaScript.

---

## Security considerations

- Every value is escaped on output with `esc_html()`, `esc_attr()` or `esc_url()`. A term name or
  an address with markup is shown as text.
- The calculator anchor is an editor setting, but it is still cleaned: it cannot add an attribute
  or another protocol.
- The visibility rule is `Property::is_viewable()`. A property with a password shows nothing
  until the password is entered, and its price never reaches the calculator link.
- The phone passes `TermMetaKey::sanitize()` on every read, because an import may bypass the
  rules of a saved value.

---

## Known limits and open decisions

- Accepted limits:
  - A property is treated as a house when its floor is 0, not by its type term. An apartment
    with an unknown floor and a known number of floors is labelled "Floors".
  - The price is 36 px (`x-huge` of `theme.json`), the closest size to the 38 px of the
    prototype (#70).
  - With an entered password the monthly payment is plain text (#70).
  - The phones of the demo catalog are fictional: they begin with a zero after the city code,
    which no number in Kyiv does (#173).
  - The parts were never checked on a real phone or with a screen reader (#165, #174).
- Gaps against the prototype (`docs/prototype/Property.dc.html`). The stage 1 definition of done
  in the plan records the first two:
  - The fourth fact of the prototype is the construction year. The data model has no such field;
    the block shows the property type there.
  - The prototype has a table "Characteristics" (type, total, living and kitchen area, condition,
    heating, bathroom, parking). The data model has none of these fields except the type and the
    total area; the block shows the terms of `mbre_feature` as chips under that heading.
  - The prototype has a list "Nearby" (metro, school and so on). Nothing of the kind exists.
  - The prototype address ends with the city. The block shows the street and the district only.
  - The prototype puts the calculator under the price panel in the right column. The page has it
    last in the left column, and the price panel stays in view instead (#165).
- Open decisions:
  - Whether to add the construction year, the characteristics table and the "Nearby" list to the
    data model. Recorded as waiting for the owner after stage 1; not decided.
  - Agency names stay Ukrainian on English pages, because agencies are not translated. Noticed,
    not decided; transliteration was left out of the design fixes on purpose.
  - The price format of English pages (`$118 000` with spaces, not `$118,000`) was postponed by
    the owner (2026-12-24).
  - A sold property keeps the link "All properties of the agency". The catalog never lists sold
    properties, so the link opens an empty catalog when the agency has nothing else for sale.

---

## Acceptance criteria

- [x] The block has four parts, each one a variation that is active by `part`, and the block
  without attributes or with an unknown part is the price
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] The price part prints the price, the price per square metre, the monthly payment of the
  calculator defaults, the initials, the agency and one link to the catalog filtered by the agency
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] An agency name without letters and digits has no initials square
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] The phone button dials the digits of the agency phone with the leading plus, and is absent
  for a sold property and for a phone without digits
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] The monthly payment links to `#mortgage` for the anchors `mortgage`, `#mortgage` and the
  same with spaces, and is plain text when nothing usable is left of the anchor
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] An anchor cannot add an attribute to the link
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] A sold property shows "Sold", its price and its price per square metre, and no monthly
  payment (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] A sold property without a price shows only "Sold", and with an agency also the agency
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] Without a price only the agency is left, and without both the part prints nothing
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] An apartment shows "Floor: 5 of 9", a house "Floors: 2", an unknown total only the floor,
  and unknown facts are left out (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] The address part prints the street and the district and nothing without an address; the
  facts part never prints the address (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] Features are texts under a heading, and no features mean no heading
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] Markup in a term name or an address is shown as text
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] Nothing is printed for a property that visitors may not see
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] An entered password opens the data, and the payment is not a link then
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] The editor preview shows the price saved a moment ago
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`, `tests/e2e/editor.spec.js`)
- [x] The four parts add two queries to a property page, one after the gallery, for any number
  of features (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] A property with two agencies or two types shows the one with the lowest term ID, the same
  as the card and the index row (`tests/Integration/Taxonomies/PropertyTermsTest.php`)
- [x] On the property page the price comes right after the address in both languages, and the
  page order is the reading order (`tests/Integration/Theme/PropertyPageTest.php`,
  `tests/e2e/property.spec.js`)
- [x] The monthly payment of the price part equals the first payment of the calculator and leads
  to it, also without JavaScript (`tests/Integration/Theme/PropertyPageTest.php`,
  `tests/e2e/property.spec.js`)
- [x] On a wide screen the price stays in view while the page scrolls
  (`tests/e2e/property.spec.js`)
- [x] On a 375 px phone the price is on the first screen (`tests/e2e/mobile.spec.js`)
- [x] The parts keep their space when the description or the features are missing
  (`tests/e2e/property.spec.js`)
- [x] The links and buttons of the property page, the ones of the price part included, are large
  enough for a finger at 320, 375 and 768 px (`tests/e2e/touch.spec.js`)
- [ ] The "Calculator anchor" field of the editor saves `calculatorAnchor` (no automated test)
- [ ] The variation switcher changes the part of an inserted block (no automated test)
- [x] The area of an English and of a Ukrainian property page uses the decimal separator of its
  language (`tests/e2e/languages.spec.js`)
- [ ] The property page shows the construction year and a characteristics table as in the
  prototype (not implemented: no such fields in the data model)
