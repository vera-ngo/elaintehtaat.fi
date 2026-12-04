# Plan: bulk upload of images and videos to an album

## Goal

An editor creates or edits an album, drops tens of photos and a few videos onto
the album form, and saves the album. Each file becomes a media item at the end
of the album's `field_album_media`. The goal is only to create the media: alt
texts, captions, authors and dates are written afterwards, per item.

Today the only route is the media library widget on the album form: one modal,
files sent in a single request, one item at a time. A video takes two steps:
create the video media in the modal, then open its upload page in a new tab and
choose the file.

## Approach

**Media is public only when a published album holds it.** A media item shows
on the site only if its own status is published *and* the album translation
it is shown under is published. Albums are the only place media is shown as
content (Canvas pages also reference one media item each, but only for their
share image), so this rule is well defined. Album pages and media pages follow it already; the
plan makes `recent_media` and the `browse` search index follow it too. Which
album *translation* counts is not yet the same everywhere (see "Known
inconsistency" under the visibility rule); this plan does not fix that. That
also closes an existing leak: media added through the media library modal is
published at once and shows in `recent_media` while its album is still a draft.

With that rule, **uploads are created published.** A drop zone on the album add
and edit forms sends each file to one upload endpoint, which creates a
published media item right away, with the file and every other field empty or
at its default, and returns its ID. The JS hands the IDs to the existing media
library widget the same way the media library modal does, so the new items
appear in the widget, can be reordered there, and are saved by the normal album
save. Nothing has to be published later: when the album is published, by any
route (the form, the "Publish content" bulk action or a revision revert),
its media becomes visible with it.

The media's own status keeps one meaning: an editor hid this item on purpose.

Videos take the same endpoint with one difference: the file never passes
through Drupal. The endpoint's video handler creates a published `video` media
item whose Bunny video is created on save (the module's existing "pending
upload" path), and the browser then sends the file straight to Bunny Stream
over TUS with the uploader that `bunny_stream` already uses on its upload page.
That uploader becomes a reusable JS API of the module; the album code only
calls it.

## Current state (what the plan builds on)

All module paths are relative to `web/modules/custom/elaintehtaat/`.

| Thing | Where | Matters because |
|---|---|---|
| `field_album_media`: unlimited media refs (image, video), `media_library_widget`, untranslatable, selection handler `default:media` | `config/sync/field.field.node.album.field_album_media.yml`, `config/sync/core.entity_form_display.node.album.default.yml` | The new media goes into this widget |
| `field_album_media` is the only *configured* field that references media; Canvas pages also have an `image` base field referencing media (`web/modules/contrib/canvas/src/Entity/Page.php`), used only for the page's share image (`og:image`, read straight from the file), so it is outside the visibility rule; a media item used only there drops out of `recent_media` and search, which is fine; no text format embeds media; `media.settings` `standalone_url: false`. Exceptions left for later: `simple_sitemap` lists album images, and `KeyNumbersBlock` counts all published media (see Further development) | `config/sync/field.storage.*.yml`, `config/sync/filter.format.*.yml`, `config/sync/simple_sitemap.*`, `src/Plugin/Block/KeyNumbersBlock.php` | Apart from Canvas share images, "held by a published album" is the only way media reaches visitors |
| `MediaSelection` accepts only published media unless the user has `administer media`, and reference validation uses the same query | `web/core/modules/media/src/Plugin/EntityReferenceSelection/MediaSelection.php`, `web/core/lib/Drupal/Core/Entity/Plugin/Validation/Constraint/ValidReferenceConstraintValidator.php` | A `content_editor` could not save an album holding unpublished uploads; one more reason to create them published |
| The widget's hand-off: a hidden input `[data-media-library-widget-value="<id>"]` and a hidden button `[data-media-library-widget-update="<id>"]`, as used by `MediaLibraryFieldWidgetOpener`; `validateItems()` checks the bundle, `addItems()` checks `view` access and appends in the order given, without removing duplicates | `web/core/modules/media_library/src/Plugin/Field/FieldWidget/MediaLibraryWidget.php` | The drop zone uses the same hand-off as the modal |
| `updateWidget()` moves focus to the widget's "Add media" button | same file | Hand off once, not every few files, so focus is not pulled from what the editor is doing |
| The widget posts two inputs per item (`target_id`, `weight`); PHP `max_input_vars` is not set, so the default 1000 applies | same file, `docker/php/php.ini` | The drop zone adds no inputs of its own; the limit only matters for albums of roughly 400+ items (Out of scope) |
| Each widget item links to its media edit form in a new tab | `src/Hook/MediaLibraryEditHooks.php` | This is how editors fill in alt texts and other details after upload |
| `media.image` source `field_media_image`: extensions `png gif jpg jpeg webp`, directory `[date:custom:Y]-[date:custom:m]`; `alt_field_required` is enforced only by `ImageWidget`, not by a constraint | `config/sync/field.field.media.image.field_media_image.yml`, `web/core/modules/image/src/Plugin/Field/FieldWidget/ImageWidget.php` | Media can be created with an empty alt; the media edit form still requires one when the editor saves it |
| `getUploadValidators()` gives size and extension only; `FileIsImage` is added by `ImageWidget` | `web/core/modules/image/src/Plugin/Field/FieldWidget/ImageWidget.php` | The image handler adds `FileIsImage` itself |
| Media fields `field_caption`, `field_date`, `field_author`, `field_licence` are all optional | `config/sync/field.field.media.image.*` | Media can be created with them empty |
| Media without a licence shows the album's: `$media->getLicence() ?? $album->getLicence()` | `src/Controller/MediaPageController.php` | No need to set the licence on media |
| The media page `/node/{node}/media/{media}` requires view access to both the album and the media; album pages show only the album's viewable, published media | `elaintehtaat.routing.yml`, `src/Controller/MediaPageController.php`, `src/Entity/Album.php` (`getViewableMedia()`) | These already follow the visibility rule |
| `recent_media` filters on media status only | `config/sync/views.view.recent_media.yml` | Has to follow the visibility rule |
| The `browse` view reads `search_api.index.media`, which filters on media status (`entity_status`); `AlbumData` adds the album only when the indexed translation's album is published, but keeps items without one | `config/sync/search_api.index.media.yml`, `src/Plugin/search_api/processor/AlbumData.php` | Has to leave out items without a published album |
| `AlbumIndexHooks` reindexes an album's media on every album insert, update and delete, including items removed from the album | `src/Hook/AlbumIndexHooks.php`, `src/Album/AlbumLookup.php` | Publishing or unpublishing an album already updates its media in the index |
| One-album-per-media rule: validation constraint plus a `node_presave` exception; a duplicate media ID in the album fails it | `src/Album/OneAlbumPerMedia.php`, `src/Hook/OneAlbumPerMediaHooks.php` | New media is in no album, so it passes; the JS removes duplicate IDs |
| `field_album_media` is optional, but an album must hold media while any of its translations is published (`PublishedAlbumHasMediaConstraint`, #46, #48) | `src/Hook/OneAlbumPerMediaHooks.php`, `src/Plugin/Validation/Constraint/` | The media exists before the album save, so a new album can be published in one go |
| Bundle classes `Album`, `Image`, `Video`, `AlbumMedia` | `src/Entity/` | Use them in the new code |
| Uploads capped at 64 MB per request (PHP `post_max_size`, nginx `client_max_body_size`) | `docker/php/php.ini`, `docker/nginx/default.conf` | Sending all files in one POST fails for a large batch, so upload one file per request |
| `public://` is on S3 (s3fs, RustFS locally) | `web/sites/default/settings.php` | Uploads go to the bucket; no local-disk assumptions. Files are reachable by URL whatever the media status, as today; see Further development |
| `content_editor` can create and edit image and video media, update any media, edit any album, publish content (#42) | `config/sync/user.role.content_editor.yml` | No new permission needed |
| Tests: kernel tests on `ContentModelKernelTestBase`; its video type uses `media_test_source`, and `bunny_stream`, `media_library`, `language` and `content_translation` are not installed; CI runs `unit,kernel` only | `tests/src/Kernel/`, `.github/workflows/ci.yml` | See Tests |

`bunny_stream` is our fork, checked out at `../bunny_stream` next to this
repository and installed at `web/modules/contrib/bunny_stream`; it is to be
published as a contrib module. Paths below are relative to the module.

| Thing | Where | Matters because |
|---|---|---|
| `media.video` uses the `bunny_stream` source, source field `field_media_bunny_stream`; library `763178` has `allow_upload: true` | site `config/sync/media.type.video.yml`, `bunny_stream.bunny_stream_library.763178.yml` | Videos can be created for upload from Drupal |
| Saving a media item whose source field is `BunnyStreamSourceInterface::PENDING_UPLOAD` creates the Bunny video in `media_presave` and stores its GUID; a failure throws `EntityStorageException` | `src/BunnyStreamSourceInterface.php`, `src/Hook/BunnyStreamEntityHooks.php` | The video handler creates media this way, with no new server API |
| `POST /media/{media}/upload/signature` (`bunny_stream.media_upload_signature`) returns the TUS endpoint, library and video IDs, expiry and signature; needs `media.update` access, an upload-enabled library and the `X-CSRF-Token` header | `bunny_stream.routing.yml`, `src/Controller/UploadController.php` | The browser asks it for a signature per video |
| The TUS upload (CSRF token, signature, retries, resume by fingerprint, progress) lives inside the `bunnyStreamUpload` behaviour, tied to its markup | `js/bunny-stream-upload.js` | Has to become a callable API to be reused |
| `/media/{media}/upload` resumes an interrupted upload of the same file | `src/Controller/UploadController.php` | Recovering interrupted uploads is out of scope, but this page still works by hand |
| Bunny `Finished` webhook refreshes metadata and the thumbnail | `src/EventSubscriber/WebhookMediaSyncSubscriber.php` | Thumbnails of new videos appear without our code |
| Deleting the media does **not** delete its Bunny video: the module has no delete hook and `VideoManager` no `deleteVideo()`; only a comment in `src/Plugin/Field/FieldWidget/BunnyStreamWidget.php` says otherwise | `src/Hook/BunnyStreamEntityHooks.php`, `src/Bunny/VideoManager.php` | Abandoned or failed video uploads stay in Bunny; fixed in a separate task (Out of scope) |
| `content_editor` lists `upload bunny_stream videos`, which the module does not define | site `config/sync/user.role.content_editor.yml` | Open question 3 |

## User flow

1. On the album add or edit form, below the media widget, the editor sees an
   **Add images and videos** drop zone / file picker (multiple).
2. Files upload in the background, with progress per file. Wrong type or size
   is rejected per file, not for the whole batch. Videos upload one at a time,
   with progress in percent, while images keep uploading alongside. Videos are
   accepted only if the editor can create video media and the Bunny library
   allows uploads; otherwise they are rejected like any other wrong type.
3. When the uploads finish, the new images and videos **appear in the media
   widget** at the end, in the order the files were picked, where they can be
   reordered or removed like any other item. **The album cannot be saved while
   any upload is running**, image or video, so every item in the widget has its
   file when the album is saved. A file whose upload fails shows its error and
   is not added.
4. **Save** on the album form saves the album as usual. If the album is
   published, its new media is visible at once; if it is a draft, the media
   becomes visible whenever the album is published.
5. Bunny encodes the videos after the upload. Until the `Finished` webhook
   arrives they show the default thumbnail, and the player shows Bunny's
   "processing" state.
6. The editor fills in **alt texts, captions, authors and dates** afterwards,
   through the edit link on each item in the widget.

## Design

### Visibility rule

A media item is shown to visitors only when it is published and the album
translation it is shown under is published. Where that is enforced:

- **Album page and media page**: already (album view access, plus
  `getViewableMedia()` and media view access).
- **`recent_media`**: add the reverse relationship from media to the album
  node through `field_album_media`, required, and filter on the album's
  **default translation** (`default_langcode = 1`, `status = 1`), the same
  translation the media tiles check (see "Known inconsistency" below). Turn on
  aggregation (`group_by`): the one-album rule has exceptions (legacy data,
  concurrent saves, revision reverts), and a media item in two albums would
  otherwise show twice. `distinct` is not enough: for entity rows Views also
  selects the ID of each relationship's entity, so two albums still give two
  rows; with aggregation it takes `MIN()` of that ID and groups by the media.
  Media in no album drops out.
- **`browse` (`search_api.index.media`)**: leave out items whose indexed
  translation has no published album. `AlbumData` already resolves that album;
  give it an `alter_items` stage that drops such items (or a small processor of
  its own next to it). Media status stays filtered by `entity_status`.
  `AlbumIndexHooks` already reindexes the media when an album is saved,
  published, unpublished or deleted, or when items leave it.
- **No `hook_media_access`**: media has no page of its own
  (`standalone_url: false`), and every public listing is covered above,
  except the sitemap's images and the key-numbers count (see Further
  development).
  Editors keep seeing all media in the admin lists and the media library.

**Known inconsistency: which album translation counts.** Album status is
translatable, and the places that check it today disagree on which translation
decides:

| Where | Which album translation's status decides | Code |
|---|---|---|
| Media tile, when not rendered from an album (e.g. in `recent_media`, `browse`) | The album's default (original) translation | `src/Hook/MediaTileHooks.php` (`albumOf($media)` without a langcode) |
| Search index (`AlbumData`) | The indexed media translation's language, or the default translation when the album has none in that language | `src/Plugin/search_api/processor/AlbumData.php`, `src/Album/AlbumLookup.php` (`albumOf($media, $langcode)`) |
| Album page and media page | The translation from the page's context (route upcasting, `getTranslationFromContext()`) | `src/Controller/MediaPageController.php` |

Also, the index uses `language_with_fallback`, so a Finnish item is served on
English and Swedish pages with an album status computed for Finnish. The
result: when an album's translations differ in status, a listing can link to an
album or media page that returns 403, or leave out media that page shows.

Fixing this is **out of scope** for this plan, but should be done: define the
rule once (e.g. `AlbumLookup::publishedAlbumOf($media, $langcode)`), use it in
the tile, the index and `recent_media`, and test an album whose translations
differ in status. Until then the new `recent_media` filter must not use the
page's content language (`ViewsLanguageFallbackTest` forbids
`***LANGUAGE_language_content***` there, and it would hide the media of
Finnish-only albums on English and Swedish pages).

Behaviour change: published media that is in no album, or only in a draft
album, disappears from `recent_media` and search. That is the point; check the
current data for anything that relied on it before deploying.

### Upload endpoint

One route and one generic controller for every media type. The controller does
everything the types share and hands the rest to a per-type handler.

- Route `elaintehtaat.album_upload`: `POST /album/upload/{bundle}`, requirement
  `bundle: 'image|video'` (phase 2: `image` only), controller
  `AlbumUploadController::upload`, `methods: [POST]`. The method is required:
  `_csrf_request_header_token` lets GET, HEAD, OPTIONS and TRACE through
  without a token (`CsrfRequestHeaderAccessCheck`), so without it a cross-site
  GET could create media in a logged-in editor's name.
- Access, all required:
  - `_entity_create_access: 'media:{bundle}'`; core fills in `{bundle}` from
    the route (`EntityCreateAccessCheck`)
  - `_custom_access: AlbumUploadController::access`, which asks the type's
    handler (videos: the Bunny library allows uploads)
  - `_csrf_request_header_token: 'TRUE'`: the JS sends `X-CSRF-Token` from
    `/session/token`, as `bunny_stream.media_upload_signature` does, so no
    token goes into `drupalSettings`
- The controller, for every type:
  - picks the handler for `{bundle}`
  - calls `$handler->create($request)`
  - returns `{mid, name, thumbnailUrl}` merged with
    `$handler->response($media)`
  - turns an `AlbumUploadException` into a JSON error with its user-facing
    reason (HTTP 422); logs any other exception and returns a generic JSON
    error (HTTP 500), so the drop zone always gets JSON with one shape
  - errors carry `retryable: true|false`; only the name collision below is
    retryable (HTTP 409)
- Raising the 64 MB limit is not needed and not part of this plan.

### Upload handlers

```php
interface AlbumUploadHandlerInterface {
  /** Type-specific access on top of media create access. */
  public function access(AccountInterface $account): AccessResultInterface;

  /**
   * Creates one media item from the request.
   *
   * @throws \Drupal\elaintehtaat\Album\AlbumUploadException
   *   With a reason to show the editor; no media or file is left behind.
   *   (A Bunny video created in presave stays in Bunny if the save fails
   *   after it; see Out of scope.)
   */
  public function create(Request $request): AlbumMedia;

  /** Extra keys for the JSON response. */
  public function response(AlbumMedia $media): array;
}
```

Handlers are services, picked with a `match` in `AlbumUploadHandlers`:

```php
public function get(string $bundle): AlbumUploadHandlerInterface {
  return match ($bundle) {
    'image' => $this->image,
    'video' => $this->video,
  };
}
```

The same service tells the form which types the user can upload (each
handler's `access()` plus media create access), so the drop zone and the route
agree. Two types do not need tagged services; switch to a service collector if
a third type comes.

`ImageUploadHandler`:

- `access()`: allowed
- `create()`:
  - no file in the request (over `post_max_size`): exception
  - creates the field's upload directory (`prepareDirectory(...,
    CREATE_DIRECTORY)`); `file.upload_handler` does not
  - validates and saves the file with core's `file.upload_handler`, using
    **the field's own upload validators and upload location** from
    `field_media_image`, plus `FileIsImage`; validation errors become the
    exception's reason
  - passes **`FileExists::Rename`** explicitly. The handler's default is
    `Replace`, which would overwrite another media item's file and reuse its
    file entity, since camera names like `DSC_0042.jpg` repeat within a month's
    directory. `Rename` is what the media library modal uses
    (`_file_save_upload_from_form()`), so a second `DSC_0042.jpg` is stored as
    `DSC_0042_0.jpg` and file names otherwise stay as uploaded
  - the drop zone sends several files at once, and `FileUploadHandler` picks
    the renamed destination before it takes the per-file lock, so two
    same-named files sent together can collide. `LockAcquiringException` and
    `FileExistsException` become a **retryable** `AlbumUploadException` (HTTP
    409); by the retry the first file exists and the name is renamed
  - calls `AlbumUploads::createImage()`
- `response()`: nothing extra

`VideoUploadHandler`:

- `access()`: the video type's Bunny library allows uploads
  (`BunnyStreamLibraryInterface::isUploadAllowed()`)
- `create()`: no file is posted; the request carries the file name. Calls
  `AlbumUploads::createVideo()`. If Bunny refuses to create the video
  (`EntityStorageException` from the presave), throws, and no media exists.
- `response()`: `signatureUrl`, the `bunny_stream.media_upload_signature` URL
  for the new media
- The browser then uploads the file with `Drupal.bunnyStream.upload()` (see
  the `bunny_stream` changes). The signature route checks `media.update` on the
  new media, which the editor owns.

### The `AlbumUploads` service

Media creation, shared by the handlers and tests:

```php
final readonly class AlbumUploads {
  /** Creates one published image media item from an uploaded file. */
  public function createImage(FileInterface $file): Image;

  /** Creates one published video media item whose Bunny video awaits its file. */
  public function createVideo(string $name): Video;
}
```

`createImage()`:

- `name` = the file name as the browser sent it, without its extension
  (`DSC_0042.jpg` → `DSC_0042`), cut to the field's 255 characters; the file
  name itself if that leaves nothing (`.jpg`). One helper,
  `AlbumUploads::nameFromFileName()`, used for images and videos.
- `langcode` is not set: album and media both use `site_default` with
  `language_alterable: false` (`config/sync/language.content_settings.*`), so
  new media gets the same language as the album, as from the media library
  modal; `uid` = the current user
- `status` = published; visibility comes from the album (above)
- `field_media_image` = the file with an **empty alt**; the media save makes
  the file permanent
- every other field empty or at its default
- `$media->validate()` before `save()`; violations become the per-file error,
  and the file is deleted

`createVideo()`:

- `name` from the posted file name, as for images; it also becomes the Bunny
  video's title
- `uid`, `status` as for images, `langcode` left to its default; every other
  field empty
- the source field = `BunnyStreamSourceInterface::PENDING_UPLOAD`; the save
  creates the Bunny video and stores its GUID (`bunny_stream`'s presave)
- `$media->validate()` before `save()`

### The drop zone (JS library `elaintehtaat/album_upload`)

No framework; a small script attached by the album form alter.

- Uploads two or three images at a time, each in its own request. Shows the
  error per file, including nginx's HTML 413 page for a file over the limit.
- **Retries a file once** when the endpoint answers with `retryable: true`
  (a name collision between parallel uploads), after the other requests in
  flight have settled. A second failure shows its error like any other.
- Both queues post to the same endpoint, `POST /album/upload/{bundle}`, and
  share one response and error handling path.
- Collects the returned media IDs, sorts them by the order the files were
  picked, and removes duplicates.
- **Hands them to the widget once, when the queue is empty**: writes the IDs,
  comma-separated, to `[data-media-library-widget-value="<id>"]` and triggers
  `mousedown` on `[data-media-library-widget-update="<id>"]`, exactly as core's
  media library modal does. Files dropped during a hand-off wait for the next
  one. Focus goes back to the drop zone afterwards.
- **Keeps the IDs until the hand-off succeeds.** If the hand-off fails (an
  expired form cache, a network error or a 5xx on the widget's AJAX request),
  the drop zone keeps the media IDs, shows an error, and offers **Add to album
  again**, which repeats the hand-off with the same IDs. Without this the
  uploaded media would become orphans with no sign to the editor. Saving stays
  blocked while IDs wait to be handed off, so they are not lost by saving.
- **Blocks saving the album while any upload or a hand-off is running**: the
  form's submit buttons are disabled, and a `submit` listener on the form
  cancels a submit that gets through anyway (Enter in a text field, a button
  enabled by other JS), with a message saying uploads are still running. The
  block covers the whole upload: for a video, until Bunny has the whole file,
  not only until its media item exists. It also warns on `beforeunload`.
- A failed upload shows its error in the file's row and is **not handed to the
  widget**. For a video the media item already exists; it stays out of the
  album like any other orphan (below).
- Sorts dropped files by MIME type: `image/*` to the image queue, `video/*` to
  the video queue (only if the video URL is in `drupalSettings`), anything else
  rejected. In phase 2, before videos exist, videos are rejected with a clear
  message.
- The video queue runs **one video at a time**: `POST /album/upload/video`,
  then `Drupal.bunnyStream.upload(file, {signatureUrl, onProgress})`, with
  progress and errors in the file's row. Only a video whose upload finished
  joins the hand-off.
- The video path depends on the `bunny_stream/uploader` library.

### The album form (`AlbumUploadHooks`)

`hook_form_node_album_form_alter` and `hook_form_node_album_edit_form_alter`
add the **Add images and videos** drop zone, shown only to users who can upload
at least one type and **not on translation forms** (the media field is shared
between translations), with
the upload URL of each type the user may upload in `drupalSettings` (from
`AlbumUploadHandlers`). The drop zone's text and `accept` attribute follow what
is enabled.

No submit handler: the album save needs nothing extra.

### Changes to `bunny_stream` (contrib-ready)

Everything here is general Bunny Stream functionality, with no knowledge of
albums, drop zones or this site. Each change gets the module's own tests,
phpcs and phpstan, and a README section, and can be released on its own.

1. **A reusable TUS upload API in JS.** Move the upload logic out of
   `js/bunny-stream-upload.js` into `js/bunny-stream-uploader.js`, library
   `bunny_stream/uploader` (depends on `core/drupal` and
   `bunny_stream/tus-js-client`, attaches no behaviour):

   ```js
   /**
    * Uploads a file to the Bunny video of a media item.
    *
    * @return {{promise: Promise<void>, abort: function(): void}}
    *   The promise settles when the upload ends; abort() pauses it and keeps
    *   the partial upload for resuming.
    */
   Drupal.bunnyStream.upload(file, {signatureUrl, onProgress, onRetry});
   Drupal.bunnyStream.isSupported(); // tus.isSupported
   ```

   It fetches the CSRF token (once per page) and the signature, resumes a
   previous upload of the same file to the same video, retries, and reports
   progress as bytes sent and total. No DOM, no strings shown to users. The
   existing `bunnyStreamUpload` behaviour and its `bunny_stream/upload` library
   become a thin UI over it, with no change in behaviour (its kernel tests keep
   passing; the page is checked by hand).
2. **Document creating videos for upload from code** as public API in the
   README: set the source field to `PENDING_UPLOAD`, save, catch
   `EntityStorageException`; then send the browser to the upload page or use
   `bunny_stream.media_upload_signature` with `Drupal.bunnyStream.upload()`.
   Add a kernel test for the programmatic path (saving such media calls
   `createVideo` with the media name and stores the GUID; a Bunny error throws
   and stores nothing), since the existing tests cover it only through the
   widget and the media library form.

Not added to `bunny_stream`: a multi-file element or a bulk endpoint. A
generic bulk uploader would need its own design (where media go, which type,
what name); the JS API above is the piece other sites can build that on.

Order: `bunny_stream` first (release or a pinned commit of the fork), then the
site's video path requires it in `composer.json`. Settle open question 3 before
the `bunny_stream` merge request, since it may change the video handler's
access check.

## Files to add or change

| File                                                                                                                   | Change                                                          |
|------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------|
| `config/sync/views.view.recent_media.yml`                                                                              | Album relationship and status filter                            |
| `src/Plugin/search_api/processor/AlbumData.php` (or a new processor), `config/sync/search_api.index.media.yml`         | Leave out media without a published album                       |
| `src/Controller/AlbumUploadController.php`                                                                             | New: the generic upload endpoint                                |
| `src/Album/AlbumUploadHandlerInterface.php`, `src/Album/AlbumUploadHandlers.php`, `src/Album/AlbumUploadException.php` | New: handler contract, the `match`, the user-facing error       |
| `src/Album/ImageUploadHandler.php`                                                                                     | New: image upload                                               |
| `src/Album/AlbumUploads.php`                                                                                           | New: media creation                                             |
| `src/Hook/AlbumUploadHooks.php`                                                                                        | New: album form alter                                           |
| `elaintehtaat.routing.yml`                                                                                             | The upload route                                                |
| `elaintehtaat.libraries.yml`                                                                                           | New: `album_upload` JS and CSS                                  |
| `js/album-upload.js`, `css/album-upload.css`                                                                           | New: drop zone, queues, widget hand-off                         |
| `elaintehtaat.services.yml`                                                                                            | Register `AlbumUploads`, `AlbumUploadHandlers` and the handlers |
| `src/Album/VideoUploadHandler.php`                                                                                     | New: video upload; `video` added to the route requirement       |
| `composer.json`                                                                                                        | Require the `bunny_stream` version with the uploader API        |

In `bunny_stream`:

| File | Change |
|---|---|
| `js/bunny-stream-uploader.js` | New: `Drupal.bunnyStream.upload()` and `isSupported()` |
| `js/bunny-stream-upload.js` | Uses the uploader; UI only |
| `bunny_stream.libraries.yml` | New `uploader` library; `upload` depends on it |
| `README.md` | Creating videos for upload from code; the JS API |
| `tests/src/Kernel/` | Programmatic pending upload |

## Tests

Kernel tests on `ContentModelKernelTestBase`, unless noted:

- `MediaVisibilityTest`
  - `recent_media` lists media in a published album; leaves out media in a
    draft album, in no album, and unpublished media in a published album
  - media of a Finnish-only published album shows on English and Swedish
    pages (needs `language` and `content_translation` in the test), and
    `ViewsLanguageFallbackTest` keeps passing
  - media in two albums, both published, is listed once
  - the media index leaves out media without a published album, and picks it
    up when the album is published, as another user, through a plain
    `$album->setPublished()->save()` (not the form)
- `AlbumUploadsTest`
  - `createImage()` creates published image media with an empty alt, empty
    details, the site's default language and the owner
  - `nameFromFileName()`: `DSC_0042.jpg` → `DSC_0042`, `archive.tar.gz` →
    `archive.tar`, `.jpg` → `.jpg`, an over-long name is cut to 255 characters
  - **an album holding a fresh upload validates as a `content_editor`-like
    user** (no `administer media`), on the first save and on a later one
- `AlbumUploadControllerTest` (generic part, with a test handler)
  - access: denied without media create access for `{bundle}`, without the
    CSRF header, or when the handler denies; an unknown bundle is a 404
  - a GET request gets a 405 and creates nothing
  - an `AlbumUploadException` becomes a 422 JSON error with its reason; any
    other exception becomes a generic 500 JSON error and is logged
  - the response merges the handler's extra keys
- `ImageUploadHandlerTest` (a real uploaded file in the request, test mode)
  - an upload creates a published media item owned by the user, with the file
    permanent
  - a missing file, a disallowed extension, and a non-image renamed to `.jpg`
    throw and leave no media or file
  - **uploading the same file name twice keeps both**: two files
    (`DSC_0042.jpg`, `DSC_0042_0.jpg`) and the first media item's file is
    untouched
  - a held lock on the destination (acquire it in the test) throws a
    retryable exception; the controller turns it into a 409 with
    `retryable: true`
- `VideoUploadHandlerTest`, on a separate base that installs `bunny_stream`
  with a real `bunny_stream` media type and library (the shared base stands
  `media_test_source` in for Bunny), using bunny_stream's
  `HttpClientMockTrait` fixtures
  - `createVideo()` creates published video media with the Bunny GUID, and
    nothing when Bunny fails
  - access follows the library's upload setting
  - returns the signature URL; a Bunny error throws and leaves no media
- `AlbumUploadFormTest`
  - the drop zone is on the add and edit forms for editors, with the URLs of
    the types they may upload, and not on a translation form

A FunctionalJavascript test of the drop zone and the widget hand-off, run
locally (CI runs unit and kernel only): drop two images, check they appear in
the widget and are saved with the album. The hand-off relies on core
internals of `MediaLibraryWidget`, so this is the test that catches a core
update breaking it.

By hand in the browser (`make up`), as a `content_editor` and not only as
admin, on both the add and the edit form, including a validation error on the
album form after uploading, and a failed hand-off (e.g. stop the server
during it) followed by **Add to album again**. For videos: a mixed drop of images and videos,
Save blocked (button and Enter) until the last video has reached Bunny, a
failed upload left out of the widget, and the webhook updating the thumbnail (needs a public URL for
Bunny, e.g. a tunnel, or a test library).

In `bunny_stream`: a kernel test for the programmatic pending upload; the
existing `UploadControllerTest` and form tests keep passing.

## Implementation notes

Where the implementation differs from or adds to the design above:

- `recent_media` uses aggregation instead of `distinct` (see the visibility
  rule).
- A deploy hook, `elaintehtaat_deploy_reindex_media_without_album()`, queues
  the media index for re-indexing, so items already indexed without a
  published album are dropped on deploy.
- `AlbumUploadException` carries a `TranslatableMarkup` reason for the editor
  (`getReason()`); its message is the untranslated reason, for logs. Exception
  messages are not translated (DrupalPractice `ExceptionT`).
- `AlbumUploads::createImage(FileInterface $file, string $file_name)` takes
  the file name as the browser sent it, since a same-named upload is stored
  renamed (`DSC_0042_0.jpg`) but should still be named `DSC_0042`.
- `AlbumUploadHandlers` takes its handlers as `AlbumUploadHandlerInterface`,
  wired by name in `elaintehtaat.services.yml`, so `AlbumUploadControllerTest`
  can swap in a test handler (`tests/src/Kernel/Support/TestUploadHandler.php`).
- `VideoUploadHandler::access()` also requires the `bunny_stream/uploader`
  library. Until `composer.lock` pins a `bunny_stream` with it, videos are
  simply not offered, so the site side can merge before the fork is released.
- The drop zone is left out of translation forms with
  `ContentEntityForm::isDefaultFormLangcode()`.
- The hand-off is confirmed by checking that the widget's selection inputs
  hold every handed ID once core has fired `ajaxComplete` for the widget's
  request (after its commands have run). A request that fails, or a widget
  that does not take the IDs within 60 seconds, counts as a failed hand-off.
- The shared kernel test base enables `file`: the module's upload handler
  service needs `file.upload_handler`. `ImageUploadHandlerTest` swaps core's
  handler for `TestFileUploadHandler`, since `move_uploaded_file()` refuses
  files a test made, and uses a database lock, since kernel tests lock nothing.
- `VideoUploadHandlerTest` runs on the plain kernel base with `bunny_stream`'s
  own `BunnyMediaTestTrait`, rather than a separate content-model base.
- The FunctionalJavascript test (`tests/src/FunctionalJavascript/`) documents
  how to run it against a Selenium container; it needs to run as `www-data`.

## Phases

1. **Visibility rule**, its own merge request: `recent_media` and the media
   index follow the album's status; tests. Closes today's leak on its own.
2. **Image upload into the widget**: `AlbumUploads::createImage()`, the
   generic endpoint with the image handler, the drop zone and the widget
   hand-off, tests.
3. **Videos**: first the `bunny_stream` changes (uploader API, README, tests)
   as their own merge request in the fork; then `createVideo()`, the video
   handler and the video queue.

## Further development

Known issues and nice-to-haves this plan leaves for later.

- **Mark images without an alt text in the widget**, so editors see which ones
  still need one.
- **A retry button for failed files** (beyond the single automatic retry of a
  name collision).
- **Capture dates from EXIF.**
- **A Bunny collection per album** (`VideoManager::createCollection()`
  exists).
- **A count or cron cleanup of old uploads that never reached an album.**
  It must skip media used as a Canvas page's `image`, which is in no album
  by design.
- **The sitemap lists images of unpublished media.**
  `config/sync/simple_sitemap.bundle_settings.default.node.album.yml` has
  `include_images: true`, so `simple_sitemap` follows `field_album_media` and
  lists the image file URLs and alt texts of every published album's media,
  with no status check (`EntityUrlGeneratorBase`). Media an editor hid on
  purpose is still listed, which breaks "the media's own status means hidden".
  Fix: set `include_images: false`, or alter the sitemap output to skip
  unpublished media; add a test.
- **The key-numbers block counts media visitors cannot see.**
  `src/Plugin/Block/KeyNumbersBlock.php` counts every published media item, so
  the public figure goes up with each upload before its album is published,
  and orphaned uploads stay in it. Fix: count media held by a published album,
  and cover it in `MediaVisibilityTest`.

- **Files in draft albums can be found by guessing their URLs.** `public://`
  is an S3 bucket served directly (`web/sites/default/settings.php`), so a
  file's URL works whatever the status of its media or album. Bulk upload
  keeps camera file names in month directories, e.g.
  `public://2026-12/DSC_0042.jpg`, so the originals of a draft album can be
  found by counting up the number, together with any EXIF data they carry
  (open question 4). The visibility rule hides media from listings and pages,
  not its files. Ways to close it, roughly from cheapest:
  - store uploads under a random file name and keep the original as the file
    entity's label (this drops the "file names stay as uploaded" choice made
    for same-name uploads);
  - check that the bucket policy denies anonymous listing (not verified);
  - serve files of unpublished media through Drupal (private files or signed
    URLs), which is a larger change for every media item, not only uploads.

## Out of scope

- Filling in alt texts, captions, authors, dates or licences at upload; editors
  write them per item afterwards. Media without a licence shows the album's.
- Uploading video through Drupal: video files go only to Bunny, over TUS.
- Waiting for Bunny's encoding: an uploaded video is visible with its album
  and shows Bunny's processing state until encoded.
- Resumable or chunked upload of single image files larger than 64 MB.
- Interrupted uploads: closing the tab, navigating away or a network error
  mid-upload. The `beforeunload` warning is the only guard; there is no retry
  or resume on the album form, and a video media item left without its file is
  an orphan (below). The media's own upload page can still take the file.
- Raising PHP `max_input_vars`: the album form posts two inputs per media
  item, so the default 1000 holds roughly 400 items. The current limit has
  been enough; raise it when an album gets near that size.
- Cleaning up orphans: media uploaded but never saved into an album (the
  editor leaves the form, or removes the item from the widget) stays as the
  editor's media, invisible to visitors because no album holds it. It can be
  deleted from the media library, but deleting a video media item leaves its
  Bunny video in Bunny, so abandoned videos keep costing Bunny storage. An admin
  filter for "media in no album", to find orphans, is also left for later.
- Deleting Bunny videos when their media is deleted, including a video left
  behind when the media save fails after the presave created it in Bunny.
  This is a separate task in `bunny_stream`.
- Making the visibility rule consistent across album translations (see "Known
  inconsistency" under the visibility rule). To be fixed separately.
- Other contrib bulk uploaders (DropzoneJS, media bulk upload modules): none
  covers deferred alt texts, the one-album rule or TUS uploads to Bunny, so
  the custom route is the smaller one.

## Open questions

1. **Empty alt texts on a published album**: images without alt render as
   decorative (`alt=""`). Is it acceptable that an album is published before
   its alt texts are written, or should publishing wait for them?
2. **Limit**: cap one form at e.g. 300 uploads, to keep the widget usable?
3. **Stray permission**: `content_editor` lists `upload bunny_stream videos`,
   which `bunny_stream` does not define. Remove it from the role, or should
   `bunny_stream` define an upload permission (checked by the upload page, the
   signature route and the video handler)? The latter is a sensible contrib
   feature on its own.
4. **EXIF metadata**: camera originals can carry GPS positions and serial
   numbers, and bulk upload sends many of them to a public bucket. Strip
   metadata on upload (branch `add-exiftool` is unmerged), or accept it? The
   files of draft albums can also be found by URL; see Further development.
