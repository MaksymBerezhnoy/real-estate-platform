# 0104 Property media

## Status

- State: Implemented
- Last updated: 2026-12-30
- Verified against: `main` at 26a3a7b
- Sources: #16, #78, #87, #110, #114, #128, #143, #170; `docs/project-plan.md`, architecture
  section (paragraph on the photos panel of the editor) and the section on plausible data and
  measurements; prototype `docs/prototype/Property.dc.html` (gallery),
  `docs/prototype/Catalog.dc.html` (card photo counter)
- Related:
  - [0002 Property data model](0002-property-data-model.md)
  - [0003 Languages and translations](0003-languages-and-translations.md)
  - [0103 Demo data generator](0103-demo-data-generator.md)
  - [0105 SEO](0105-seo.md)
  - [1000 Property card](1000-property-card.md)
  - [1003 Property gallery](1003-property-gallery.md)
  - [1009 Property editor panels](1009-property-editor-panels.md)

---

## Summary

This spec covers the namespace `MB\RealEstate\Media`
(`web/app/plugins/mb-real-estate/src/Media/`): what a photo of a property is, how the list of
photos is read and written, what happens to photos when a property is deleted, the format of the
image sizes (WebP), the shared files behind generated photos, the comments on photos, and the
visibility of photos of password-protected properties in core routes.

The gallery has no storage of its own. A photo of a property is an image attachment whose
parent is the property. The order is `menu_order`. The main photo is the featured image of the
property. Blocks that print photos ([1000](1000-property-card.md),
[1003](1003-property-gallery.md)) and the editor panel that edits the list
([1009](1009-property-editor-panels.md)) rely on the rules stated here.

---

## Goals

- One definition of "the photos of a property", used by the gallery, the card counter, the REST
  field and the cleanup.
- An editor can reorder, add and remove photos with the normal save of the property, and an
  invalid list changes nothing.
- Photos weigh as little as the server allows: smaller sizes are WebP when PHP can make them.
- Hundreds of thousands of generated attachments without copying files.
- A visitor without the password of a property does not get its photos from core routes.
- No comment form for spam on the photos of the catalog.

## Non-goals

- A gallery meta key, a gallery table or a gallery block attribute. The model is attachments.
- Own image sizes. Only the default sizes of WordPress exist (`add_image_size()` is not called).
- Per-browser format negotiation (`<picture>`, `Accept` header). The format is chosen once, when
  the sizes are made.
- Protecting the photo files themselves. Files under `uploads/` are public to whoever knows the
  address. Decision of the owner: direct file addresses and attachment pages stay open; a
  property that must really be closed is made `private` (and its files are still public).
- Translated media. Polylang media support is off ([0003](0003-languages-and-translations.md)).
- Looking for photos used inside the content of other posts before deleting them.

---

## User-facing behavior

- The gallery of a property page and the counter on its card show the same photos in the same
  number.
- The first photo is the main one: the cover of the card, the first tile of the gallery, the
  featured image, the picture of a link preview.
- An editor manages the list in the "Photos" panel of the property editor
  ([1009](1009-property-editor-panels.md)). A removed photo stays in the media library,
  unattached.
- Deleting a property permanently deletes its attached photos and their files, except a photo
  that another post uses as its featured image. Moving a property to the trash keeps everything.
- A photo of a property takes no comments and no pingbacks.
- A JPEG upload keeps its original file; its smaller sizes are `.webp` files.

---

## Data model

### What a photo of a property is

| Fact | Storage |
| --- | --- |
| The photo belongs to the property | attachment `post_parent` = property ID, `post_mime_type` image |
| Order in the gallery | attachment `menu_order` ascending, then attachment ID ascending |
| Main photo | post meta `_thumbnail_id` of the property (the featured image) |
| Alternative text | post meta `_wp_attachment_image_alt` of the attachment (the standard field) |
| Files and sizes | `_wp_attached_file`, `_wp_attachment_metadata` (standard) |

`PropertyPhotos::find( int $post_id ): list<int>`
(`web/app/plugins/mb-real-estate/src/Media/PropertyPhotos.php`) is the definition of the list:

1. The featured image comes first, wherever it is attached (to this property, to another post or
   to nothing).
2. Then the image attachments of the property by `menu_order`, then ID. No ID repeats.
3. An ID stays only if `wp_attachment_is_image()` accepts it: an attachment without a file, a
   deleted featured image, a PDF are left out.
4. `$post_id <= 0` returns an empty list (a parent of 0 would match every unattached image).

The posts and their meta are in the cache after two queries, so a caller may print any number of
photos without more queries.

The card counter (`web/app/plugins/mb-real-estate/src/Card/PhotoCounter.php`) repeats this rule
for many properties in one query; a test keeps the two equal. Its contract is in
[1000 Property card](1000-property-card.md).

### Derived and cached data

| Name | Kind | Owner |
| --- | --- | --- |
| `mbre_photo_metadata` | option (not autoloaded): sizes of the shared photo files by file name, with checksum and format | generator, see [0103](0103-demo-data-generator.md) |
| `mbre_photo_counts` | non-persistent object cache group of the card counter | [1000](1000-property-card.md) |

### Image sizes in use

No size is registered by the plugin or the theme. The default sizes of WordPress are used:

| Where | Size |
| --- | --- |
| Card cover | `medium_large` (768 px wide) with `srcset` and a `sizes` value from the grid |
| Gallery tiles | `large` (1024 px) with `srcset` |
| Gallery viewer | `full` as `src`, with the `srcset` of all sizes |
| Link preview (`og:image`) | `1536x1536`; the original (`full`) when that size is WebP |
| Rows of the "Photos" editor panel | `thumbnail`, else the original |

---

## Server-side contract

All services are registered in `boot()` of `web/app/plugins/mb-real-estate/mb-real-estate.php`.

### REST field `mbre_photos`

Source: `web/app/plugins/mb-real-estate/src/Media/PhotosField.php`. Registered with
`register_rest_field( 'mbre_property', 'mbre_photos' )` on `rest_api_init`, so it is part of
`/wp-json/wp/v2/properties` and `/wp-json/wp/v2/properties/<id>`.

| Property | Value |
| --- | --- |
| Constant | `PhotosField::NAME = 'mbre_photos'`, `PhotosField::MAX_PHOTOS = 50` |
| Schema | `type: array`, `items: { type: integer, minimum: 1 }`, `uniqueItems: true`, `maxItems: 50` |
| Context | `edit` only: absent in `view` and `embed` responses |
| Read | exactly `PropertyPhotos::find()` of the property |
| Write | `GalleryWriter::save()` after WordPress has saved the property and its `featured_media` |

Validation runs twice:

- `PhotosField::validate()` on `rest_pre_insert_mbre_property`: after the permission check of the
  controller and before the post is written, for an update, a new property and an autosave. An
  invalid list fails the whole request: neither the post nor the photos change. The list is
  checked against the featured image that the request ends with: `featured_media` of the request
  when present, else the stored one.
- `GalleryWriter::save()` validates again before it writes.

Errors:

| Case | Code | Status |
| --- | --- | --- |
| More than 50 IDs, a repeated ID, an ID below 1 | `rest_invalid_param` | 400 |
| The user cannot edit the property (direct call of the writer) | `mbre_invalid_photos` | 403 |
| An ID that does not exist, or an attachment that is not attached to the property and that the user cannot edit (same message for both) | `mbre_invalid_photos` | 400 |
| The attachment is not an image | `mbre_invalid_photos` | 400 |
| A featured image that cannot be attached is not the first in the list | `mbre_invalid_photos` | 400 |
| The image is attached to another post | `mbre_invalid_photos` | 400 |
| Anonymous write | permission error of the core controller | 401 |
| Logged-in user without `edit_post` on the property | permission error of the core controller | 403 |

The checks run in this order for every ID: the right to use it, "is an image", the position of
a kept featured image, "may be attached".

### Who may use which photo

Source: `web/app/plugins/mb-real-estate/src/Media/GalleryWriter.php`
(`validate( int $post_id, array $ids, ?int $featured = null ): ?WP_Error`,
`save( int $post_id, array $ids ): ?WP_Error`).

- A photo already attached to the property needs only `edit_post` on the property, whoever
  uploaded it (generated attachments have no author).
- Any other image may join only if it is unattached (`post_parent` 0) and the user has
  `edit_post` on the attachment.
- The featured image is the one exception. Core does not check the right to use
  `featured_media`, so a featured image that cannot be attached (it belongs to another post, or
  to another user) may stay in the list, only as the first photo, and keeps its parent and
  order. Being featured gives it no other rights.

### What a save changes

For a valid list, after duplicates are removed:

1. Every photo that `PropertyPhotos::find()` returns, is not in the list and has the property as
   its parent is detached: `post_parent` 0, `menu_order` 0. It is never deleted.
2. Every listed photo that may be attached gets `post_parent` = the property and `menu_order` =
   its position (from 0).
3. Only attachments whose parent or order differs are written, with `wp_update_post()`.
4. The first ID becomes the featured image (`set_post_thumbnail()`) when it is not already; an
   empty list removes the featured image (`delete_post_thumbnail()`).

When `featured_media` and `mbre_photos` come in one request, the field wins: core stores
`featured_media` first, then the writer sets the first ID of the list.

An autosave never writes photos: the autosaves controller does not call the update callbacks of
additional fields. The list of an autosave request is still validated.

A `POST` that creates a property with the field attaches unattached images to the new property.

### Deleting a property

Source: `web/app/plugins/mb-real-estate/src/Media/GalleryCleanup.php`, hook `before_delete_post`
(10, 2 arguments), only for `mbre_property`.

- Every attachment of the property (any type, any status) is deleted with its files:
  `wp_delete_attachment( $id, true )`.
- Exception: an attachment that is the `_thumbnail_id` of a post outside the gallery. It is kept
  and detached with `wp_update_post()` (`post_parent` 0), so the object cache is cleared. Links
  from the property itself and from its own attachments (a video with a poster image) protect
  nothing.
- One query per deleted property finds the protected attachments.
- A featured image that is not attached to the property is not touched: it is not a child.
- Trashing a property and deleting posts of other types change nothing.

### WebP sizes

Source: `web/app/plugins/mb-real-estate/src/Media/WebpSizes.php`.

| Hook | Callback | Effect |
| --- | --- | --- |
| `image_editor_output_format` (10, 2) | `convert_sizes()` | A size of a JPEG photo (a call without a file name) is saved as `WebpSizes::type()`. A call with a file name is about the photo itself and is not changed |
| `wp_editor_set_quality` (10, 2) | `set_quality()` | Quality 82 for every `image/webp` file that WordPress makes; other types keep theirs |
| `wp_unique_filename` (10, 4) | `keep_names_apart()` | A new photo gets another name when a photo with the same base name and another photo extension, or one of its sizes, is in the directory |

- `WebpSizes::type(): string` returns `image/webp` when `wp_image_editor_supports()` reports
  WebP on this server, else `image/jpeg`. The generator uses it for the shared files and stores
  it next to the checksum, so a change of the format makes the sizes once more
  ([0103](0103-demo-data-generator.md)).
- The original stays the same JPEG file, byte for byte. A photo over the big-image threshold of
  WordPress (2560 px), which WordPress scales down, stays JPEG too (`-scaled.jpg`).
- A server without WebP in PHP makes JPEG sizes, without an error.
- Photo extensions for the name rule: `.jpg`, `.jpeg`, `.jpe`, `.webp`, `.heic`, `.heif`. Reason:
  `photo.jpg` and `photo.jpeg` would both write `photo-300x200.webp`, and deleting one photo
  would delete files of the other. A name chosen by a callback of the caller is left alone.
- Delivery: WordPress prints the WebP files in `src` and `srcset` of every size. The original
  JPEG is served only where the full size is asked for (gallery viewer `src`, link preview).

### Shared files of generated photos

Source: `web/app/plugins/mb-real-estate/src/Media/SharedPhotos.php`.

- `SharedPhotos::DIRECTORY = 'mbre-photos'`: a directory inside the uploads directory. Many
  generated attachments point to the same file and the same sizes there.
- Filter `wp_delete_file`: a path inside that directory is replaced by `''`, so deleting one
  attachment (also through `GalleryCleanup`) never deletes a shared file.
- Filling the directory, the attachment records and the option `mbre_photo_metadata` belong to
  [0103 Demo data generator](0103-demo-data-generator.md).

### Alternative texts

- The generator writes `_wp_attachment_image_alt` for every generated photo: one text per photo
  category ("Kitchen", "Bedroom"), from `alt_uk` and `alt_en` of the categories in
  `data/photos.json`. The Ukrainian version of a property gets the Ukrainian text; its English
  version has its own attachment records on the same files with the English text.
- It is the standard field: an editor can change it in the media library, and a later generator
  run does not touch an existing attachment.
- A category without a text of a language stops the generator before it deletes anything.
- Readers: the gallery names a photo "Photo N of M: <text>" and falls back to the title of the
  property when the text is empty ([1003](1003-property-gallery.md)). The card does not read the
  field: its cover is named "Photo: <title>" ([1000](1000-property-card.md)).

### Comments on photos

Source: `web/app/plugins/mb-real-estate/src/Media/PhotoComments.php`, filters `comments_open` and
`pings_open` (10, 2).

- Both return `false` for an attachment whose `post_parent` is a property. The stored
  `comment_status` of the attachment is not changed.
- It holds for everybody and every way in: the comment form, the REST API, pingbacks; editors
  too.
- Any other attachment keeps its setting, including a main photo that is attached to another
  post or to nothing. A photo that leaves the property is open again.

### Photos of password-protected properties

Source: `web/app/plugins/mb-real-estate/src/Media/ProtectedPhotos.php`. "Hidden" is
`PasswordAccess::is_hidden()` of [0002](0002-property-data-model.md): a property with a password
whose password the request has not supplied, that the user cannot edit and whose cookie does not
match.

| Hook | Effect |
| --- | --- |
| `rest_attachment_query` | `/wp/v2/media`, with or without `parent`, neither returns nor counts photos attached to hidden properties |
| `rest_request_before_callbacks` | On `/wp/v2/media/<id>` the `password` parameter is compared with the password of the property; when it matches it is remembered and removed from the request (core would compare it with the photo, which has none, and answer 403) |
| `rest_dispatch_request` | `/wp/v2/media/<id>` of a photo of a hidden property answers `rest_forbidden`: 401 to a visitor, 403 to a logged-in user, with the text of WordPress, as for a photo of a draft |
| `has_post_thumbnail` | `false` for a property while `post_password_required()`: no featured photo in oEmbed data and on the embed page |
| `is_post_embeddable` | `false` for a photo of a property while `post_password_required()`: its oEmbed data answers 404 |

- IDs from the request are made absolute before they are compared, so `?parent=-5` or a
  repeated, fractional or very large value cannot reach a hidden property.
- `featured_media` of a hidden property in `/wp/v2/properties` is 0
  ([0002](0002-property-data-model.md)).
- The gallery block prints nothing while the property asks for a password
  ([1003](1003-property-gallery.md)).

---

## Admin area/Editor contract

- The "Photos" panel of the property editor reads and writes `mbre_photos` and gets
  `PhotosField::MAX_PHOTOS` from PHP as `window.mbreMaxPhotos`. The core "Featured image" panel
  is removed on that screen. See [1009 Property editor panels](1009-property-editor-panels.md).
- The media library, the attachment edit screen and the alternative text field work as in
  WordPress.

---

## Performance considerations

- `PropertyPhotos::find()`: two queries per property, then no query per photo.
- `GalleryCleanup`: one extra query per deleted property over the `_thumbnail_id` rows
  (`meta_value` has no index); measured about 7 ms with 10,000 properties, while core already
  reads the same rows once per deleted photo.
- A media collection for a visitor needs the IDs of protected properties: one cached query. The
  exclusion changes the query plan from an index scan to a table scan with a sort; measured the
  same time (about 25 to 31 ms) on 115 thousand attachments.
- WebP against JPEG on the 151 photos of the set: all sizes together 37 MB instead of 56 MB; a
  768 px card photo 41 KB instead of 60 KB. Making the sizes takes about 40 percent longer, once.
- Shared files: a generated gallery has 8 to 15 photos, so 10,000 properties have over 100
  thousand attachment records, all on the files of the 151 photos of the set.

---

## Security considerations

- Writing the list needs `edit_post` on the property; attaching an image from elsewhere needs
  `edit_post` on that image too. Missing and forbidden IDs get the same message, so the field
  does not tell which attachment IDs exist.
- Validation is not a schema `validate_callback` on purpose: the REST server validates arguments
  before the permission check, and anonymous users could probe attachment IDs.
- The field is in `edit` context only, so a visitor never reads the list from REST.
- The refusal for a protected photo copies the status and body of WordPress for a photo of a
  draft.
- Comments and pingbacks on property photos are refused for every role.

---

## Known limits and open decisions

Accepted limits:

- **Photo files are public.** The file address, the attachment page (`/?attachment_id=<id>`
  redirects to the file) and a POST to the attachment page show a photo of a protected property.
  Decision of the owner: left open and described in the README (#87).
- **Headers still differ.** For a protected photo WordPress sends `Allow: GET`, for a photo of a
  draft none; `/wp/v2/comments?post=<photo>` answers 200 against 401 (#87).
- **`X-WP-Total` of `/wp/v2/media?parent=<id>`** counts the photos of a `private` property. That
  is WordPress.
- **An upload in the media modal attaches the file at once**, before the property is saved. If
  the editor leaves without saving, the image is already in the front-end gallery, right after
  the main photo (`menu_order` 0) (#78).
- **A featured image keeps a photo from deletion, whoever set it.** Any user who can create a
  post can make a photo of a property survive its deletion by featuring it in their own post.
  Nothing is lost; the image stays in the library (#78).
- **Core does not check `featured_media`.** An author can show any image of the media library as
  the main photo of their property (#114).
- **A photo inside the content of another post** is deleted with its property. Decision of the
  owner: not looked for (#78).
- **`context=edit` collections** call `PropertyPhotos::find()` once per property (two queries
  each). The editor makes no such request.
- **No fallback per browser.** A browser without WebP gets WebP sizes.
- **Sizes made in the browser stay JPEG.** The block editor may make the sizes of an upload on
  the client; it asks for the format with a file name, so the filter does not convert them
  (#170).
- **Only GD has WebP, Imagick has not:** the generator takes GD, but the sizes of an upload stay
  JPEG (#170).
- **Quality 82 applies to every WebP file**, also to the sizes of a photo uploaded as WebP.
- **Pairs like `photo.jpg` and `photo.jpeg` uploaded before the name rule** are not protected:
  `wp media regenerate` would write the same size files for both.
- **A site icon uploaded as JPEG gets WebP sizes**, `apple-touch-icon` included.
- **The link preview is the original JPEG**, about 311 KB on average and up to 846 KB in the
  photo set, because the 1536 px size is WebP.
- **One alternative text per category.** Two bedrooms of one property have the same text; the
  number in the label tells them apart. Photos do not follow the description text (#16, #128).
- **Properties generated before a format or text change keep their old sizes and texts** until
  they are generated again.
- **A photo may be undercounted on a card** when a persistent cache refuses a write; the number
  is right again after the next change of a post (#110).

Gaps against the plan and the prototype:

- The first plan had no editor for photos; the "Photos" panel and the REST field were added
  after week 4 and the plan was updated.

Open decisions for the owner:

- A separate light JPEG size of 1200x630 for link previews (one more file per photo).
- Whether the "Featured image" synchronization of Polylang stays off: turned on, the main photo
  of one language version would overwrite the other.
- Whether to leave out of the "Add photos" result the library images that the user may not edit
  (today the whole save fails with a message).

Never verified:

- A real pingback or trackback to a photo (the test asks `pings_open()`).
- How messengers show the link preview; how iOS shows a WebP `apple-touch-icon`.
- A server whose PHP really lacks WebP (the tests imitate it with an editor that refuses WebP).
- Alternative texts with a real screen reader.
- Requests with curl against a running site for the protected media routes (integration tests
  only).

---

## Acceptance criteria

- [x] `PropertyPhotos::find()` returns the featured image first, then the attached images by
  `menu_order` and ID (`tests/Integration/Media/PropertyPhotosTest.php`)
- [x] `PropertyPhotos::find()` skips what is not an image with a file
  (`tests/Integration/Media/PropertyPhotosTest.php`)
- [x] The number of photos on a card equals the size of the gallery in every combination of
  featured and attached images (`tests/Integration/Card/CardCacheTest.php`)
- [x] `mbre_photos` is in `edit` context only and equals the gallery order; a visitor, `view`
  context and a protected property do not show it (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] A new order of the list changes `menu_order` and the featured image
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] A photo removed from the list is detached and its attachment and file stay
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] An unattached image that the user may edit is attached
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] More than 50 IDs, a repeated ID or the ID 0 answer 400 `rest_invalid_param` and change
  nothing (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] An image of another post, a file that is not an image, a missing ID and an attachment the
  user cannot edit each answer 400 and change neither the photos nor the title
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] An empty list detaches every photo and removes the featured image
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] Another author gets 403 and a visitor 401, with nothing changed
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] With `featured_media` and `mbre_photos` in one request the first ID of the list is the
  featured image, and the list is checked against the requested featured image before anything
  is saved (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] An autosave does not write photos (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] A new property created with the field gets the photos
  (`tests/Integration/Media/PhotosFieldTest.php`)
- [x] Only attachments whose parent or order changes are updated
  (`tests/Integration/Media/GalleryWriterTest.php`)
- [x] A featured image of another post may stay first and may not move down
  (`tests/Integration/Media/GalleryWriterTest.php`)
- [x] Deleting a property permanently deletes its attachments; trashing keeps them; other post
  types are not affected (`tests/Integration/Media/GalleryCleanupTest.php`)
- [x] A photo that a post outside the gallery features survives the deletion, detached; one
  featured only inside the gallery does not (`tests/Integration/Media/GalleryCleanupTest.php`)
- [x] The sizes of a JPEG upload are WebP and the original file is unchanged, also for a photo
  that WordPress scales down (`tests/Integration/Media/WebpSizesTest.php`)
- [x] A server without WebP makes JPEG sizes (`tests/Integration/Media/WebpSizesTest.php`)
- [x] WebP files are saved with quality 82 (`tests/Integration/Media/WebpSizesTest.php`)
- [x] A new photo never shares size files with an existing photo of another photo extension; a
  name chosen by the caller stays (`tests/Integration/Media/WebpSizesTest.php`)
- [x] Deleting an attachment keeps its shared file
  (`tests/Integration/Generator/PhotoLibraryTest.php`)
- [x] Generated photos have an alternative text of their category, in the language of their
  property version (`tests/Integration/Generator/PhotoLibraryTest.php`,
  `tests/Polylang/GeneratorTest.php`)
- [x] Every photo category has a Ukrainian and an English text
  (`tests/Unit/Generator/PhotoTextsTest.php`)
- [x] A photo attached to a property takes no comments from any role, through the form or REST,
  and no pings; other attachments keep their setting
  (`tests/Integration/Media/PhotoCommentsTest.php`)
- [x] `/wp/v2/media` neither lists nor counts photos of a protected property for a visitor, with
  one query for the protected IDs (`tests/Integration/Media/ProtectedPhotosTest.php`)
- [x] `/wp/v2/media/<id>` of such a photo answers 401 or 403; the password of the property, its
  cookie or the right to edit the property opens it
  (`tests/Integration/Media/ProtectedPhotosTest.php`)
- [x] oEmbed data of a protected property has no featured photo, and its photo has no oEmbed
  data (`tests/Integration/Media/ProtectedPhotosTest.php`)
- [x] The link preview of a property is a JPEG address (`tests/Integration/Seo/SocialTagsTest.php`)
- [ ] The file of a photo of a protected property is not served to a visitor (not implemented,
  by decision)
- [ ] A browser without WebP support gets JPEG sizes (not implemented)
