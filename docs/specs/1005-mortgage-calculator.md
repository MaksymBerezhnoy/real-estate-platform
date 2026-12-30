# 1005 Mortgage calculator

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at `26a3a7b`
- Sources: #58, #72, #81, #85, #89, #94, #109, #158, #165, #167, #174; plan section on design
  (rows of the home page and of the property page); prototype `docs/prototype/Property.dc.html` (section
  `#calc`)
- Related:
  - [0001 Platform overview](0001-platform-overview.md)
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0005 Site pages and templates](0005-site-pages-and-templates.md)
  - [1004 Property summary](1004-property-summary.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

`mbre/mortgage-calculator` is a dynamic block that estimates the monthly payment of a mortgage
with equal payments. It has three sliders (down payment, loan term, annual interest rate) and
shows the monthly payment and the loan amount.

On a property page the price comes from the property in the block context and cannot be changed.
Anywhere else the visitor gets a price field, whose initial value is a block attribute. The site
uses the block in three places: the property page, the mortgage section of the home page and the
mortgage page (see [0005](0005-site-pages-and-templates.md)).

The formula exists twice and both copies must agree: `MB\RealEstate\Mortgage\Mortgage` in PHP
prints the first view, and `blocks/mortgage-calculator/calculation.mjs` recalculates in the
browser. One file of examples pins both. The price part of the property summary uses the PHP
class for its "from $X per month" line (see [1004](1004-property-summary.md)).

Registration: the block is built from `web/app/plugins/mb-real-estate/blocks/mortgage-calculator`
into `build/mortgage-calculator`, and `MB\RealEstate\Blocks\BlockRegistrar` registers every built
directory with a `block.json` on `init` (see [0001](0001-platform-overview.md)).

---

## Goals

- Give a buyer an estimate of the monthly payment for a property or for a price of their own.
- Show a correct first result without JavaScript, calculated on the server.
- Give the same figures on the server and in the browser for the same terms.
- Never show controls that do nothing: the controls work only when the script runs.
- Keep several calculators on one page independent.
- Tell a screen reader the result once the visitor has stopped changing the terms.

## Non-goals

- Not an offer of a bank: no fees, insurance, taxes, payment schedule or early repayment. A note
  under the result says that it is an estimate.
- No settings for the default down payment, term and rate, and none for the slider ranges. They
  are constants of the code.
- No other currency than US dollars and no currency conversion.
- No calculator for a property that is sold, has no price, is not published or has a password.
- No state in the address of the page: the chosen terms are not kept in the URL or in storage.

---

## User-facing behavior

### Controls

| Control | Shown | Range | Step | Start | Text next to the label |
| --- | --- | --- | --- | --- | --- |
| Property price, $ | Only outside a property | 0 to 1 000 000 000 | 1 | Attribute `price` | - |
| Down payment | Always | 10 to 70 % | 5 | 30 | `30% · $35 400` |
| Loan term | Always | 1 to 20 years | 1 | 15 | `15 years` |
| Annual interest rate | Always | 5 to 25 % | 0.5 | 15 | `15%`, `15,5%` in Ukrainian |

Below the controls: "Monthly payment" with the amount, "Loan amount:" with the amount, and the
note "This is an estimate. Check the terms with your bank."

### With JavaScript

- The script turns the controls on when it starts. Moving a slider or typing a price changes the
  texts and the result at once.
- The price field keeps what the visitor types, and the calculation uses a number that is always
  valid: an empty field counts as 0 (the payment is `$0`), a negative number as 0, a number above
  the limit as the limit, a fraction is rounded.
- An unfinished number that the browser cannot read, such as `12e`, changes nothing: the last
  valid price stays in use. When the visitor leaves the field, it shows the price that was used.
- A screen reader hears "Monthly payment: $1 156" one second after the last change, not on every
  step of a slider. An unfinished number is not announced.

### Without JavaScript

- The payment and the loan amount for the default terms are on the page.
- The sliders and the price field are disabled, so nothing looks adjustable.
- There is no `<noscript>` text.

### On a property page

- The price field is absent. The price is the `mbre_price` of the property.
- The block prints nothing when the property is sold, has no price, is not published or has a
  password, also when the visitor has entered the password: the calculator would reveal the
  price.
- The price part of the summary links to the calculator with the anchor `mortgage`. The link
  scrolls to the calculator and moves the focus to it, also without JavaScript. The first payment
  of the calculator equals the payment in that link.

---

## Data model

`block.json` (`web/app/plugins/mb-real-estate/blocks/mortgage-calculator/block.json`):

| Field | Value |
| --- | --- |
| `name` | `mbre/mortgage-calculator` |
| `apiVersion` | 3 |
| `category` | `theme` |
| `attributes.price` | integer, default `100000`: initial price outside a property |
| `attributes.headingLevel` | integer, default `2`: level of the title, 2 to 6 |
| `attributes.showTitle` | boolean, default `true`: false hides the title visually |
| `usesContext` | `postId`, `postType` |
| `supports` | `anchor: true`, `html: false`, `interactivity: true` |
| `example` | `{}` |
| `editorScript` | `file:./index.js` |
| `viewScriptModule` | `file:./view.js` |
| `style` | `file:./style-index.css` |
| `render` | `file:./render.php` |

There is no `save` function; the post content keeps only the block comment with its attributes.

Constants (`web/app/plugins/mb-real-estate/src/Mortgage/Mortgage.php`):

| Constant | Value |
| --- | --- |
| `Mortgage::DEFAULT_DOWN_PERCENT` | `30` |
| `Mortgage::DEFAULT_YEARS` | `15` |
| `Mortgage::DEFAULT_RATE` | `15.0` |

The slider ranges are written in `render.php` (table above). The price limit is the range of the
price meta, `MetaKey::Price->range()`: 0 to 1 000 000 000.

### Formula

Input: `price` (whole dollars), `down` (percent of the price), `years` (at least 1), `rate`
(annual percent).

```
down_payment    = round( price * down / 100 )
loan            = price - down_payment
months          = years * 12
monthly_rate    = rate / 100 / 12
payment         = loan / months                                              when monthly_rate is 0
payment         = loan * monthly_rate / ( 1 - ( 1 + monthly_rate ) ^ -months )   otherwise
monthly_payment = round( payment )
```

- All results are whole US dollars. Rounding is to the nearest whole number, a half goes up
  (`round()` in PHP and `Math.round()` in JavaScript agree for amounts that are not negative).
- The loan is the price minus the rounded down payment, so the two always add up to the price.
- A zero rate is handled apart, because the annuity formula would divide zero by zero. No slider
  position gives a zero rate (the lowest is 5), but the function accepts it.
- PHP: `new Mortgage( int $price, int $down_percent = 30, int $years = 15, float $rate = 15.0 )`
  with the read-only properties `down_payment`, `loan`, `monthly_payment`.
- JavaScript: `getMortgage( { price, down, years, rate } )` returns
  `{ downPayment, loan, monthlyPayment }` (`blocks/mortgage-calculator/calculation.mjs`).

Reference values, from `web/app/plugins/mb-real-estate/tests/fixtures/mortgage-examples.json`:

| Price | Down, % | Years | Rate, % | Down payment | Loan | Monthly payment |
| --- | --- | --- | --- | --- | --- | --- |
| 118 000 | 30 | 15 | 15 | 35 400 | 82 600 | 1 156 |
| 118 000 | 30 | 15 | 0 | 35 400 | 82 600 | 459 |
| 118 000 | 10 | 20 | 5.5 | 11 800 | 106 200 | 731 |
| 67 000 | 70 | 1 | 25 | 46 900 | 20 100 | 1 910 |
| 1 000 000 000 | 10 | 20 | 25 | 100 000 000 | 900 000 000 | 18 883 946 |
| 5 | 10 | 1 | 5 | 1 | 4 | 0 |
| 0 | 30 | 15 | 15 | 0 | 0 | 0 |

The same file pins the money format. `tests/Unit/Mortgage/MortgageTest.php` and
`blocks/mortgage-calculator/calculation.test.mjs` both read it, so a change of one copy of the
formula fails a test.

### Formatting

- Money: `$` and the whole number with no-break spaces (U+00A0) between thousands, for example
  `$35 400`. `Figures::money()` in PHP and `formatMoney()` in JavaScript give the same text. The
  format does not depend on the language.
- Rate: the number with the decimal point of the locale
  (`$wp_locale->number_format['decimal_point']`) and `%`.
- Term: one of 20 ready labels, "1 year" to "20 years", built on the server with `_n()`. The
  script only picks a label, because Ukrainian has three plural forms.
- Down payment: `{down}% · {money}`.

---

## Server-side contract

Source: `web/app/plugins/mb-real-estate/blocks/mortgage-calculator/render.php`.

### Where the price comes from

1. The post ID is `$block->context['postId']`; a missing ID means no post. The current post of
   the loop is not read directly.
2. When the post is an `mbre_property`: the price is its `mbre_price`. The block prints nothing
   unless `Property::is_public()` holds (published, no password at all), the price is above 0 and
   `mbre_sold` is not set.
3. Otherwise (no post, a page, any other post type): the price is the attribute `price` passed
   through `MetaKey::Price->sanitize()`, which brings it into 0 to 1 000 000 000. The price field
   is printed.

### Markup

```
<section class="mbre-mortgage-calculator" [id="{anchor}" tabindex="-1"]
         aria-labelledby="{id}-title" data-wp-interactive="mbre/mortgage-calculator"
         data-wp-init="callbacks.enable" data-wp-context="{...}">
  <h2 class="mbre-mortgage-calculator__title [screen-reader-text]" id="{id}-title">
  [<label for="{id}-price">
   <input class="mbre-mortgage-calculator__price" id="{id}-price" type="number">]
  3 x <label for="{id}-{key}"> <span> <input class="mbre-mortgage-calculator__slider"
       id="{id}-{key}" type="range" data-mbre-context="{key}">
  <div class="mbre-mortgage-calculator__result"> ...
    <span class="mbre-mortgage-calculator__payment">
  <p class="mbre-mortgage-calculator__note">
</section>
```

- `{id}` is `wp_unique_prefixed_id( 'mbre-mortgage-calculator-' )`; `{key}` is `down`, `years` or
  `rate`. Two calculators on one page share no ID, and every control has its own label.
- The title is "Mortgage calculator" in the element `h{headingLevel}`. A level that is not an
  integer from 2 to 6 gives `h2`. With `showTitle` false the title gets the class
  `screen-reader-text` and still names the section.
- With an HTML anchor the section has `tabindex="-1"`, so a link to the anchor moves the focus
  there; without an anchor it has no `tabindex`.
- The price field has `min="0"`, `max="1000000000"`, `step="1"`, `inputmode="numeric"` and
  `autocomplete="off"`.
- WordPress processes the directives on the server: every bound text, `value`,
  `aria-valuetext` and the `disabled` attribute are in the first HTML.

### Context

`wp_interactivity_data_wp_context()` prints this object on the `<section>`:

| Key | Type | Initial value |
| --- | --- | --- |
| `price` | int | The price in use |
| `priceText` | string | Text of the price field, equal to the price |
| `down` | int | `30` |
| `years` | int | `15` |
| `rate` | number | `15` |
| `yearLabels` | object | Labels by number of years, keys 1 to 20 |
| `decimalPoint` | string | Decimal point of the locale |
| `isLive` | bool | `false`; the script sets it to true |
| `announcement` | string | Translated "Monthly payment: %s" |
| `labels.down`, `labels.years`, `labels.rate`, `labels.monthlyPayment`, `labels.loan` | string | The texts for the default terms, the same ones `getLabels()` returns in the browser |

---

## Admin area/Editor contract

Source: `blocks/mortgage-calculator/edit.js`, `blocks/mortgage-calculator/index.js`.

- `index.js` registers the block with `registerBlockType( metadata.name, { edit: Edit } )` and no
  `save`.
- Sidebar panel "Settings":

| Control | Attribute | Rule |
| --- | --- | --- |
| "Initial price, $" | `price` | Shown only when the edited post is not an `mbre_property`. A number field limited to an integer from 0 to 1 000 000 000 (`Field` of `editor/property-panel`). |
| "Heading level" | `headingLevel` | A list from H2 to H6 (`editor/heading-options.js`). H1 is not offered: it is the title of the page. |
| "Show the title" | `showTitle` | A switch. Off under a heading that says the same; screen readers still read the title. |

- The HTML anchor is set in the "Advanced" panel of the editor (`supports.anchor`).
- The canvas shows the server render through `ServerSideRender` with the three attributes,
  wrapped in `Disabled`. Inside a property the request carries `post_id` and `mbre_modified`, so
  the preview follows the saved price (see [1009](1009-property-editor-panels.md)). In a template
  or a page the preview shows the version with the price field.
- The preview shows disabled controls, because no view script runs in the editor.
- When the server prints nothing, the placeholder says "The calculator appears when the property
  is published without a password, has a price and is not sold."

---

## Frontend/runtime contract

Source: `blocks/mortgage-calculator/view.js`, `blocks/mortgage-calculator/calculation.mjs`,
`blocks/mortgage-calculator/style.scss`.

### Assets

| Asset | Loaded |
| --- | --- |
| View script module `view.js` | On pages that render the block; depends on `@wordpress/interactivity`, and loads `@wordpress/a11y` on demand for the first announcement |
| Style `style-index.css` | On pages that render the block, and in the editor |
| Editor script `index.js` | In the block editor only |

`view.js` imports `toAllowedNumber()` from `editor/property-panel/number.js`, the same rule the
property fields of the editor use.

### Interactivity API store `mbre/mortgage-calculator`

The store has no state. Everything is in the local context of each `<section>`, so a calculator
changes only its own texts.

| Kind | Name | Bound to | Contract |
| --- | --- | --- | --- |
| Callback | `callbacks.enable` | `data-wp-init` on the section | Sets `context.isLive` to true; the controls have `data-wp-bind--disabled="!context.isLive"` |
| Action | `actions.moveSlider` | `input` of a slider | Writes `valueAsNumber` into the context key named by `data-mbre-context`, then recalculates |
| Action | `actions.typePrice` | `input` of the price field | On `validity.badInput`: cancels the pending announcement and changes nothing. Otherwise `priceText` is the typed text, `price` is `toAllowedNumber()` of it within the `min` and `max` of the field, then recalculates |
| Action | `actions.correctPrice` | `change` of the price field | `priceText` becomes the price in use; after a bad input the field value is also set directly |

- Recalculation: `context.labels = getLabels( context )`, then the announcement is scheduled.
- `getLabels( context )` returns `{ down, years, rate, monthlyPayment, loan }` as texts.
- Announcement: `speak()` of `@wordpress/a11y` with `context.announcement` and the payment, 1000
  ms after the last change. One timer serves the whole page: only the last change is announced.
- Bound attributes: `data-wp-text` on the five label texts, `data-wp-bind--value` on every
  control, `data-wp-bind--aria-valuetext` on every slider (for example "30% · $35 400").

### JavaScript hooks

The block has no `__js` classes. The script reaches its elements through the directives and reads
the context key of a slider from `data-mbre-context`. The `mbre-mortgage-calculator__*` classes
are for styling only.

### Styles and accessibility

- Colors, spacing, radii and font sizes come from `theme.json` through the WordPress CSS
  variables.
- The controls take two columns where each one can be at least 480 px wide, otherwise one. The
  title, the result and the note take the whole width.
- The section is a region named by its title. Sliders are 44 px high; the price field is 48 px
  high. Controls and the section (when it takes the focus from a link) have a visible focus
  outline.
- The result is not a live region; the announcement goes through the live region of WordPress.

---

## Security considerations

- The calculator never prints the price of a property with a password, also after the password
  is entered.
- The attribute `price` is clamped on the server; `headingLevel` is checked against the list of
  allowed levels and printed through `tag_escape()`.
- The context is encoded by `wp_interactivity_data_wp_context()`; a translated label with quotes
  or markup cannot leave the attribute.
- The block sends nothing to the server and has no REST route.

---

## Known limits and open decisions

- Accepted limits:
  - The defaults (30 %, 15 years, 15 %) and the slider ranges are constants of the code. The
    ranges are written only in `render.php`; the defaults are in `Mortgage`.
  - The limit of the price is written twice: `MetaKey::Price->range()` on the server and
    `PRICE_SCHEMA` in `edit.js`. No test compares them.
  - `Mortgage` and `getMortgage()` do not check their input. A term of 0 years divides by zero;
    no caller passes one.
  - The loan is the price minus the rounded down payment. The prototype rounds the two apart, so
    its numbers may differ by one dollar (#58).
  - The block reads the property from the block context, which WordPress fills from the current
    post. In a template of an archive that keeps its main query (a term archive, the site search)
    and outside a Query Loop, the block would take the price of the first listed property. Do not
    place it there (#58). The home page is safe: a test checks that its calculator keeps its own
    price.
  - Never tried with a real screen reader or on a real phone (#109, #165).
- Gaps:
  - The prototype marks the result as `aria-live="polite"`. The block announces through
    `speak()` after a pause instead, so a slider does not speak on every step.
  - The prototype shows the calculator under the price panel in the right column. The property
    page has it as the last part of the left column (#165).
- Open decisions:
  - The money format is the same in English and in Ukrainian (`$118 000` with spaces). A separate
    English format was postponed by the owner (2026-12-24).

---

## Acceptance criteria

- [x] `Mortgage` gives the figures of every shared example
  (`tests/Unit/Mortgage/MortgageTest.php`)
- [x] `getMortgage()` gives the figures of the same examples
  (`blocks/mortgage-calculator/calculation.test.mjs`)
- [x] A price alone is enough: the defaults are 30 %, 15 years and 15 %
  (`tests/Unit/Mortgage/MortgageTest.php`)
- [x] Money looks the same in PHP and in the script (`tests/Unit/Mortgage/MortgageTest.php`,
  `blocks/mortgage-calculator/calculation.test.mjs`)
- [x] The labels of the script use the year labels and the decimal point sent by the server
  (`blocks/mortgage-calculator/calculation.test.mjs`)
- [x] A property gives its price, has no price field, and the figures are in the first HTML
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] The sliders have the ranges 10-70 by 5, 1-20 by 1 and 5-25 by 0.5, the defaults 30, 15 and
  15, and an `aria-valuetext` with units
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] Every control is disabled in the server markup and `isLive` is false, while the payment is
  there (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] The title names the section (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] With `showTitle` false the title is only for screen readers
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] The title has the chosen level, the second one by default and instead of a wrong one
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] Nothing is printed for a property without a price, a sold one, a draft and one with a
  password (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] Without a property the price field starts with the attribute, 100 000 by default
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] A price attribute outside 0 to 1 000 000 000 is brought into the range
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] Two calculators on a page have their own IDs, labels and contexts
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] With an anchor the section has that ID and `tabindex="-1"`, and no `tabindex` without one
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] Translated labels follow the language and cannot leave the context attribute
  (`tests/Integration/Blocks/MortgageCalculatorBlockTest.php`)
- [x] An entered password does not open the calculator
  (`tests/Integration/Theme/PropertyPageTest.php`)
- [x] A sold property has neither the calculator nor its place
  (`tests/Integration/Theme/PropertyPageTest.php`)
- [x] The payment link of the price part leads to the calculator, which starts with the same
  number (`tests/Integration/Theme/PropertyPageTest.php`, `tests/e2e/property.spec.js`)
- [x] The calculator of the home page has a price field with its own price, not the price of a
  listed property (`tests/Integration/Theme/HomePageTest.php`)
- [x] The mortgage page has the calculator with a price field and a title only for screen
  readers (`tests/Integration/Theme/PagesTest.php`)
- [x] With the script the three sliders are enabled, and an arrow key on a slider changes the
  payment (`tests/e2e/property.spec.js`)
- [x] Without JavaScript the payment is shown, the sliders are disabled and the link to the
  calculator still moves the focus there (`tests/e2e/property.spec.js`)
- [x] Another price gives another payment, an unfinished number keeps the last payment and the
  field shows the price in use after the visitor leaves it, and an empty field gives `$0`
  (`tests/e2e/home.spec.js`)
- [x] The editor preview of the calculator follows the saved price of a property
  (`tests/e2e/editor.spec.js`)
- [ ] The payment is announced to a screen reader one second after the last change (no automated
  test)
- [ ] A price below 0 or above the limit typed by a visitor is brought into the range (no
  automated test of the block; the rule itself, `toAllowedNumber()`, is covered by
  `editor/property-panel/number.test.js`)
- [ ] The editor controls "Initial price", "Heading level" and "Show the title" save their
  attributes (no automated test)
