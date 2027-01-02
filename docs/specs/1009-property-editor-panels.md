# 1009 Property editor panels

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #27, #78, #85, #93, #94, #106, #113, #144; `docs/project-plan.md`, architecture
  section (tree entries `Editor/` and `editor/`, paragraph on the photos panel of the editor)
  and week 3 of stage 1; no prototype screen (the prototype shows only the front end)
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0006 Quality gates and CI](0006-quality-gates-and-ci.md)
  - [0104 Property media](0104-property-media.md)
  - [1000 Property card](1000-property-card.md)
  - [1001 Property grid](1001-property-grid.md)
  - [1003 Property gallery](1003-property-gallery.md)
  - [1004 Property summary](1004-property-summary.md)
  - [1005 Mortgage calculator](1005-mortgage-calculator.md)
  - [1006 Agencies block](1006-agencies-block.md)

---

## Summary

This spec covers the extensions of the block editor that are not blocks themselves:

- the "Property details" panel in the document sidebar of a property, which edits the typed meta
  of [0002](0002-property-data-model.md);
- the "Photos" panel next to it, which edits the gallery of [0104](0104-property-media.md);
- the shared code that makes the server-rendered previews of the property blocks follow a save;
- the PHP side in `MB\RealEstate\Editor` that loads the panel script and passes server settings
  to editor scripts.

Sources live in `web/app/plugins/mb-real-estate/editor/` (JavaScript, built by
`@wordpress/scripts`) and `web/app/plugins/mb-real-estate/src/Editor/` (PHP). Classic metaboxes
are not used anywhere.

---

## Goals

- An editor changes every field of a property and its photos in the sidebar and saves them with
  the normal Save button: one request, normal dirty state and undo.
- The panel never produces a value that the REST schema would refuse, because one refused value
  fails the whole save.
- Field types, limits, labels and help texts have one source, the PHP enum `MetaKey`. A new meta
  key appears in the panel without a JavaScript change.
- Limits and option lists that the server enforces reach the editor from PHP, so the two cannot
  disagree.
- After a save the previews of the blocks in the same window show the saved values without a
  page load.
- The photos panel is usable with the keyboard alone and announces changes to a screen reader.

## Non-goals

- Custom REST routes or `apiFetch` calls for saving. Everything goes through the entity store of
  WordPress.
- Editing terms (type, location, agency, features). The standard taxonomy panels of WordPress do
  that.
- A second control for the featured image. The first photo of the list is the featured image.
- Editing the alternative text or the file of a photo in the panel. The media library does that.
- Client-side cross-field validation (floor against floors of the building).
- Loading the panels in the site editor or on other post types.

---

## User-facing behavior

### Property details

- The panel "Property details" is in the document sidebar of the editor of an `mbre_property`.
- It shows one control per meta key, in the order of the enum: Price, Previous price, Area,
  Rooms, Floor, Floors in the building, Latitude, Longitude, Address, Sold. Each has a help text.
- Numbers: a number input with the minimum, maximum and step of the key. A typed value outside
  the range is corrected at once to the nearest allowed value and shown; a non-integer in an
  integer field is rounded; an empty or unreadable value becomes 0. There is no error message.
- While typing, an unfinished text such as `-` or `50.0` is kept as long as it means the stored
  number; leaving the field shows the stored number.
- Address: a text input limited to 200 characters. Sold: a toggle.
- A change marks the post as unsaved. Save writes all fields with the post. Undo works.

### Photos

- The panel "Photos" lists the photos of the property in gallery order, each with a thumbnail.
  The first row is labelled "Main photo", the others "Photo N".
- Each row has three icon buttons with labels that name the position: "Move photo N up", "Move
  photo N down", "Remove photo N". The first "up" and the last "down" are disabled but stay
  focusable.
- Rows can be reordered with the mouse by drag and drop. The dragged row and the row under the
  pointer are marked. A drop on the photo's own place changes nothing and announces nothing.
- After a keyboard move the focus returns to the same button of the moved photo, and a screen
  reader hears "Photo moved to position X of Y.". After a removal it hears "Photo removed.", and
  the focus goes to the Remove button of the photo that took the place, else of the photo before
  it, else to "Add photos".
- "Add photos" opens the media modal for images, with multiple selection. Chosen images are
  appended once each, up to 50 photos. Images that are attached to another post are left out
  with a snackbar ("1 image belongs to another post and was not added.", "N images belong to
  other posts and were not added."). Images over the limit are left out with "A property can
  have up to 50 photos. The rest were not added.". At 50 photos the button is disabled but
  stays focusable.
- A user without the right to upload files does not see "Add photos" but can reorder and remove.
- A help text says that the first photo is the main one, that a removed photo stays in the media
  library and what deleting the property does to its photos.
- The core "Featured image" panel is not shown on this screen.
- Nothing is written until Save. A save that the server refuses (see
  [0104](0104-property-media.md) for the errors) changes neither the photos nor the post.

### Block previews

- Blocks that render a property on the server (card, summary, gallery, mortgage calculator,
  similar properties) request their preview again after the property is saved. Typing in the
  panel sends no preview request; an autosave sends none.
- In the inserter every block of the plugin shows a preview or its own explanation (the
  `example` of each `block.json`; see the block specs).
- On a site with Polylang the previews are in the language of the edited post
  ([0003](0003-languages-and-translations.md)).

---

## Data model

The panels store nothing of their own. What a save of the property sends to
`/wp-json/wp/v2/properties/<id>`:

| Field of the request | Edited by | Stored as |
| --- | --- | --- |
| `meta` (object with the `mbre_*` keys) | Property details | post meta, see [0002](0002-property-data-model.md) |
| `mbre_photos` (array of attachment IDs) | Photos | attachment parents, `menu_order` and the featured image, see [0104](0104-property-media.md) |

Data passed from PHP to the editor as globals:

| Global | Printed before the script | Shape | Source |
| --- | --- | --- | --- |
| `window.mbrePropertyFields` | `mbre-property-panel` | `[ { key, label, help, schema } ]`, one entry per `MetaKey` case in enum order; `schema` is `MetaKey::schema()` (`type` with `minimum` and `maximum`, or `maxLength`, or only `boolean`) | `PropertyPanel::get_fields()` |
| `window.mbreMaxPhotos` | `mbre-property-panel` | integer, `PhotosField::MAX_PHOTOS` (50) | `PropertyPanel::enqueue()` |
| `window.mbreGridSettings` | editor script of `mbre/property-grid` | `{ maxCount, sortOptions: [ { value, label } ] }`: `PropertyGridQuery::MAX_COUNT` (24) and every `SearchSort` case with its translated label | `BlockSettings::print_settings()` |
| `window.mbreAgenciesSettings` | editor script of `mbre/agencies` | `{ maxCount }`: `AgencyList::MAX_COUNT` (24) | `BlockSettings::print_settings()` |

Labels in these globals are translated by PHP into the language of the user.

---

## Server-side contract

Sources: `web/app/plugins/mb-real-estate/src/Editor/PropertyPanel.php`,
`web/app/plugins/mb-real-estate/src/Editor/BlockSettings.php`. Both are services registered in
`boot()` of `web/app/plugins/mb-real-estate/mb-real-estate.php`.

### `PropertyPanel`

| Item | Value |
| --- | --- |
| Hook | `enqueue_block_editor_assets` (priority 10) |
| Condition | The current screen has the post type `mbre_property` and `build/editor/property-panel.asset.php` is readable. Otherwise nothing is enqueued (other post types, the site editor, no screen, a missing build) |
| Script handle | `mbre-property-panel` (`PropertyPanel::HANDLE`), file `build/editor/property-panel.js`, dependencies and version from the asset file, in the footer |
| Inline script | Before the script: `window.mbrePropertyFields = ...;` and `window.mbreMaxPhotos = ...;`, JSON encoded with `JSON_HEX_TAG` |
| Style handle | `mbre-property-panel`, file `build/editor/property-panel.css`, dependency `wp-components`, RTL data `replace` |
| Translations | `wp_set_script_translations()` with the domain `mb-real-estate` and the plugin directory `languages/` |

The constructor takes the absolute path of the directory of built editor scripts
(`build/editor`).

### `BlockSettings`

| Item | Value |
| --- | --- |
| Hook | `enqueue_block_editor_assets` (priority 10), in every block editor |
| Target handles | `generate_block_asset_handle( $block, 'editorScript' )` for `mbre/property-grid` and `mbre/agencies` |
| Output | `window.<name> = <JSON>;` added before the editor script, JSON encoded with `JSON_HEX_TAG` |

- Without a build the block has no editor script and nothing is printed.
- The editor scripts have no fallback copies of these values. Without the settings the sort
  list of the grid is not drawn and both sliders go up to 100 (the default of `RangeControl`);
  the server still applies its limits.

### Server previews

- The previews use the core route `GET /wp-json/wp/v2/block-renderer/<block>` with
  `context=edit`. The query argument `post_id` is the core argument that sets the post of the
  render. `mbre_modified` is not declared by any route and is ignored by the renderer; it exists
  only to change the address of the request.
- On a site with Polylang the service `PreviewLanguage` adds every `mbre/*` renderer route to
  the filter `pll_filtered_rest_routes`, so the editor script of Polylang adds `lang` to the
  preview requests ([0003](0003-languages-and-translations.md)).

### Permissions

| Action | Requirement |
| --- | --- |
| Open the editor of a property, save meta | `edit_post` on the property (`auth_callback` of the meta) |
| Save the photo list | `edit_post` on the property; `edit_post` on any image that is not yet attached to it |
| See "Add photos" | `upload_files` (`MediaUploadCheck`) |
| Request a server preview | the rule of the core block renderer for the post (`edit_post`) |

---

## Admin area/Editor contract

### Build

`web/app/plugins/mb-real-estate/webpack.config.js` adds the entry `editor/property-panel`
(`./editor/property-panel/index.js`) to the default entries of `@wordpress/scripts`. The build
writes `build/editor/property-panel.js`, `.asset.php` and `.css` (with an RTL version).
`editor/server-preview/` and `editor/heading-options.js` are not entries: block `edit.js` files
import them, so they are bundled into the editor scripts of the blocks.

### Files and components

| File | Export | Responsibility |
| --- | --- | --- |
| `editor/property-panel/index.js` | none (side effects) | `registerPlugin( 'mbre-property-panel', ... )`; removes the core panel `featured-image`; renders both panels only when the edited post type is `mbre_property` (the same screen can switch to the template of the property) |
| `editor/property-panel/field.js` | `Field` (default) | One control by `schema.type`: `ToggleControl` for `boolean`, `TextControl` with `maxLength` for `string`, a number `TextControl` otherwise |
| `editor/property-panel/number.js` | `toAllowedNumber( text, schema )` | Typed text to a number that the REST schema accepts, by the rules of `MetaKey::sanitize()` |
| `editor/property-panel/photos-panel.js` | `PhotosPanel` (default) | The photos list, its buttons, drag and drop, focus, announcements, notices |
| `editor/property-panel/photo-list.js` | `movePhoto`, `removePhoto`, `addPhotos`, `splitSelection` | Pure operations on the list of IDs; none changes its input |
| `editor/property-panel/photos-panel.scss` | | Styles, block class `mbre-photos` |
| `editor/server-preview/query-args.js` | `getPreviewQueryArgs( context, getEntityRecord )` | Builds the query arguments of a preview |
| `editor/server-preview/use-preview-query-args.js` | `usePreviewQueryArgs( context )` | The same as a hook on the `core` store |
| `editor/heading-options.js` | `HEADING_OPTIONS` | `[ { value: '2', label: 'H2' }, ... '6' ]` for the "Heading level" controls of the blocks; level 1 is the title of the page |

### Panels

| Panel | `PluginDocumentSettingPanel` name | Title |
| --- | --- | --- |
| Property details | `property-fields` | "Property details" |
| Photos | `property-photos` | "Photos" |

Both belong to the plugin `mbre-property-panel`. Each panel component is keyed by the post ID,
so its local state starts fresh for another post.

### State model

| Store | Selector or action | Used for |
| --- | --- | --- |
| `core/editor` | `getCurrentPostId()`, `getCurrentPostType()` | Which post is edited |
| `core/editor` | `removeEditorPanel( 'featured-image' )` | Hides the core panel, once, when the script loads |
| `core` | `useEntityProp( 'postType', 'mbre_property', 'meta', postId )` | Read and edit the meta object |
| `core` | `useEntityProp( 'postType', 'mbre_property', 'mbre_photos', postId )` | Read and edit the list of photo IDs |
| `core` | `getEntityRecords( 'postType', 'attachment', { include, per_page } )` | The photos the panel opens with, in one request |
| `core` | `getEntityRecord( 'postType', 'attachment', id )`, `hasFinishedResolution()` | One photo of a row; a photo added later is loaded by its row |
| `core` | `getEntityRecord( 'postType', 'mbre_property', postId )` | The saved record, without unsaved edits, for the previews |
| `core/notices` | `createWarningNotice( text, { type: 'snackbar' } )` | Images that were not added |
| `@wordpress/a11y` | `speak()` | Announcements of a move and a removal |

Local React state of the photos panel: the focus request (`{ id, button }` with `button` one of
`up`, `down`, `remove`, cleared once used), the drag state (`{ from, over }`), the IDs the panel
opened with. DOM nodes are reached through refs only.

### Serialization for save

- Property details: every change calls `setMeta( { ...meta, [ key ]: value } )`. The entity
  store keeps it as an edit of `meta`; the Save of the editor sends the whole edited `meta`
  object.
- Photos: every change calls `setPhotoIds( nextIds )` with a new array. The Save of the editor
  sends `mbre_photos`.
- The panels render nothing until the record has `meta` (details) or an array in `mbre_photos`
  (photos). `mbre_photos` exists only in `edit` context.

### Validation rules

| Rule | Where |
| --- | --- |
| `toAllowedNumber()`: `Number( text ) || 0`, limited to `minimum` and `maximum`, rounded for `integer` | `number.js` |
| Text length | `maxLength` of the input |
| `movePhoto( ids, from, to )`: returns the same array when nothing moves or a position is outside the list | `photo-list.js` |
| `addPhotos( ids, newIds, limit )`: appends new IDs once, up to the limit; returns `{ ids, skipped }` | `photo-list.js` |
| `splitSelection( media, ids, postId )`: leaves out images already listed (not counted) and images whose `uploadedTo` is another post (counted as `attachedElsewhere`) | `photo-list.js` |
| Everything else about photos (rights, not an image, another parent) | server, [0104](0104-property-media.md) |

### Preview refresh contract

`getPreviewQueryArgs( { postId, postType }, getEntityRecord )` returns:

- `{}` when there is no `postId` or `postType` is not `mbre_property`;
- `{ post_id }` when the record of the property is not loaded yet;
- `{ post_id, mbre_modified }` otherwise, with `modified` of the saved record.

The result is passed as `urlQueryArgs` to `ServerSideRender` (card, summary, gallery, mortgage
calculator) or `useServerSideRender` (similar properties). A new `modified` changes the address,
so the preview is requested again. The blocks import `ServerSideRender` by name from
`@wordpress/server-side-render`. The similar properties preview shows a placeholder instead of
a request when there is no `post_id`. A plain property grid does not depend on the edited
property and does not use the hook.

### Accessibility

- Icon buttons have text labels with the position of the photo.
- Disabled buttons keep the focus (`accessibleWhenDisabled`).
- Focus never falls to the document after a move or a removal.
- Moves and removals are announced with `speak()`.
- Thumbnails use the alternative text of the attachment, or an empty one.

---

## Security considerations

- Inline data is encoded with `JSON_HEX_TAG`: a translated label cannot close the script
  element.
- The panels add no route and no nonce of their own; saving uses the core REST API with its
  cookie nonce, and the server checks every value again
  ([0002](0002-property-data-model.md), [0104](0104-property-media.md)).
- The client-side rules (number limits, 50 photos, images of other posts) are for the editor's
  comfort only. The server enforces all of them.

---

## Known limits and open decisions

Accepted limits:

- **Empty means 0.** An empty number field is saved as 0, coordinates included, as the server
  sanitizer does (#27).
- **Silent correction.** A value outside the range is replaced without a message (#27).
- **Two saves within one second** give the same `modified`, so the second does not refresh the
  previews (#85).
- **Images the user may not edit.** The panel leaves out images attached to other posts, but
  another user's unattached image is appended and the whole save then fails with the message of
  the server. The arrows also let the user move down a featured image that cannot be attached;
  that save fails too (#78).
- **An upload in the media modal is attached to the property at once**, before Save, by
  WordPress. The panel shows it only after "Add photos" (#78).
- **Site editor.** The panels do not load there. With Polylang the previews in the site editor
  are in the default language, also for an English page (#144).
- **Build and PHP must match.** The editor scripts read the globals by name and have no
  fallback values, so `npm run build` has to follow a change of those names. A test compares
  the names in the `edit.js` sources with the printed settings; nothing checks the built files.
- **JavaScript unit tests run on the Node.js test runner** (`npm run test:js`), not through
  `wp-scripts test-unit-js`. The build itself stays within `@wordpress/scripts` (#27).
- **Previews of blocks that need a property.** Outside a property the card, the summary and the
  gallery show their explanation in the inserter; an `example` cannot name a property (#94).

Gaps against the plan:

- The plan placed the fields panel in week 3 and had no photos panel; it was added after week 4
  and the plan was updated. The folders `editor/` and `src/Editor/` were added to the plan with
  the first panel.

Open decisions for the owner:

- Whether the panel should check cross-field rules (floor against floors, previous price
  against price) or show a message when it corrects a number.
- Whether "Add photos" should leave out library images that the user may not edit (the media
  data has an edit link only for editable attachments).

Never verified:

- The photos panel in Firefox and Safari, and with a real screen reader. It was checked by hand
  in Chromium only.
- The panels on a real WordPress 7.0 (the minimum version); development ran on newer versions.
- The editor without the printed settings (described from the code of WordPress).
- No automated browser test covers the photos panel, the gallery preview or the similar
  properties preview after a save.

---

## Acceptance criteria

- [x] On the property edit screen the script `mbre-property-panel` is enqueued with the
  dependencies and version of its asset file, its translations and its style with RTL data
  (`tests/Integration/Editor/PropertyPanelTest.php`)
- [x] `window.mbrePropertyFields` has one entry per `MetaKey` case, in enum order, with key,
  label, help and schema (`tests/Integration/Editor/PropertyPanelTest.php`)
- [x] `window.mbreMaxPhotos` equals `PhotosField::MAX_PHOTOS`
  (`tests/Integration/Editor/PropertyPanelTest.php`)
- [x] Neither the script nor the style is enqueued without a screen, for a page, in the site
  editor or without a build (`tests/Integration/Editor/PropertyPanelTest.php`)
- [x] A translated label cannot break out of the inline scripts
  (`tests/Integration/Editor/PropertyPanelTest.php`,
  `tests/Integration/Editor/BlockSettingsTest.php`)
- [x] `PropertyPanel` and `BlockSettings` are registered on `enqueue_block_editor_assets` by the
  booted plugin (`tests/Integration/PluginLoadedTest.php`)
- [x] `window.mbreGridSettings` has the server limit and every sort order with the label of the
  filter panel; `window.mbreAgenciesSettings` has the server limit
  (`tests/Integration/Editor/BlockSettingsTest.php`)
- [x] The `edit.js` of the grid and of the agencies block reads exactly the printed setting
  names (`tests/Integration/Editor/BlockSettingsTest.php`)
- [x] The defaults in `block.json` of the grid and the agencies block are values that the
  server keeps (`tests/Integration/Editor/BlockSettingsTest.php`)
- [x] `toAllowedNumber()` limits and rounds typed text as `MetaKey::sanitize()` does
  (`editor/property-panel/number.test.js`)
- [x] `movePhoto()`, `removePhoto()` and `addPhotos()` keep their input unchanged, respect the
  bounds and the limit, and add an ID once (`editor/property-panel/photo-list.test.js`)
- [x] `splitSelection()` leaves out images of other posts and does not count images already in
  the list (`editor/property-panel/photo-list.test.js`)
- [x] The preview arguments change when the property is saved and only then; a block outside a
  property gets none (`editor/server-preview/query-args.test.js`)
- [x] A REST save of only the meta changes `modified`, and the block renderer answers 200 with
  the new price when it gets `mbre_modified`
  (`tests/Integration/Blocks/PropertySummaryBlockTest.php`)
- [x] In the editor a new price typed in "Property details" and saved reaches the previews of
  the card, the price part of the summary and the calculator without a page load, and is still
  in the panel after a reload (`tests/e2e/editor.spec.js`)
- [x] The preview of a grid on a new English page links to English properties
  (`tests/e2e/editor.spec.js`)
- [x] The renderer routes of the `mbre/*` blocks are among the routes that get the language
  (`tests/Polylang/SiteLanguagesTest.php`)
- [x] Every block of the plugin has an `example` (`tests/Integration/Blocks/BlockRegistrarTest.php`)
- [x] The build produces `build/editor/property-panel.asset.php` (CI job that builds the blocks,
  `.github/workflows/ci.yml`)
- [ ] The photos panel lists the photos with one media request, and reorders, removes and adds
  photos (no automated test)
- [ ] After a keyboard move or a removal the focus lands on the stated button and the change is
  announced (no automated test)
- [ ] The core "Featured image" panel is absent on the property screen (no automated test)
- [ ] The panels are not rendered while the template of the property is edited on the same
  screen (no automated test)
- [ ] The gallery and similar properties previews refresh after a save (no automated test)
- [ ] The panel checks that the floor is not above the floors of the building (not implemented)
