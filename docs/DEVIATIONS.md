# Deviations from upstream Koken

This fork tracks [modufolio/Koken-App](https://github.com/modufolio/Koken-App) (Koken 1.3.3), which forked [simonspa/koken](https://github.com/simonspa/koken). As of 2026-12-20 the modufolio repository is deleted (last commit 3208f56, 2026-04-11) and simonspa/koken has been idle since 2023-01-30; both heads are in this history and no other fork in the network has security fixes we lack, so there is no live upstream to rebase on. "Upstream" below means 3208f56. Every change that is not in upstream is listed here, with the commit that made it and the files it touched, so the fork can be rebased, audited, or explained without digging through history.

**Keep this file current.** Any commit that changes behaviour, schema, config, or tooling relative to upstream gets a row here in the same commit. README-only and version-bump commits do not need a row, but a new fork tag should be added to the release table at the bottom.

Conventions:

- `KOKEN_VERSION` stays at upstream's `1.3.3`. Fork builds are `KOKEN_FORK_VERSION` in `app/application/config/koken.php`, tagged `1.3.3-sjp.N`. Builds 1 to 5 used the suffix `hdr`.
- Fork-only configuration goes in `storage/configuration/user_setup.php` as `define()` constants with a safe default when absent.
- Upstream files are edited in place rather than overridden, so each row names the files to diff against upstream.
- A row cannot name the commit that adds it. Put the fork tag it will ship in (for example `sjp.12`) in the Commit column, and swap in the hash in a later commit.

## Security

| Change | Why | Commit | Files |
|---|---|---|---|
| `a.php` validates the path (`/NNN/NNN/<timestamp>/<file>`, file part without a slash or leading dot) before anything else, and serves a cached zip only if its `realpath` is inside `storage/cache/albums/` | Unauthenticated arbitrary file read: `a.php?/../../configuration/database.php` returned the database credentials once `storage/cache/albums/` existed, which any album download creates | 4bca7cf (2026-12-20) | `a.php` |
| `a.php` refuses private albums, and the `koken:album_download` tag no longer offers a link for one | `a.php` fetches the album with the site's own key, so anyone could zip a private album's downloadable items by sequential ID without logging in | 4bca7cf (2026-12-20) | `a.php`, `app/site/tags/TagAlbumDownload.php` |
| Plugin image uploads reject a `plugin` or `basename` that is not a plain name (`[A-Za-z0-9_-][A-Za-z0-9._-]*`) | Both went into the save path unchecked, so a logged-in user could write image files outside `storage/plugins/<plugin>/storage/` | 4bca7cf (2026-12-20) | `app/application/controllers/contents.php` |
| Installer refuses to run once Koken is installed (the database config exists and its `users` table does) | The update instructions copy `install.php` back onto a live site, and `install_cleanup` deletes it only after the first install, so `api.php?/install/complete` sat open to anyone after every update. It failed today only because `createSchema()` crashes on the existing tables | 99a5f8b (2026-12-20) | `app/application/controllers/install.php` |
| Legacy `koken_session` cookie branch removed from `authenticate()` | It passed the cookie straight to `unserialize()` before any login (PHP object injection); nothing has set that cookie since the CI session took over | 99a5f8b (2026-12-20) | `app/application/core/Koken_Controller.php` |
| The site key is compared with `hash_equals()`, and a token must be a non-empty string before either comparison | `===` leaked timing on the master key; an array token reached the database lookup | 99a5f8b (2026-12-20) | `app/application/core/Koken_Controller.php` |
| `a.php` and `i.php` no longer turn on `display_errors` | PHP errors, with server paths, were printed to visitors; they still go to the log | 99a5f8b (2026-12-20) | `a.php`, `i.php` |
| phpzip's bundled examples and tests deleted (`legacy/`, `tests/`, `*.Example*.php`) | The web root is the repo root, so they ran by URL; `RelativePath.Example1.php` echoed POST input unescaped (reflected XSS) and the zip examples read and wrote files. Composer's autoloader never loads them | 99a5f8b (2026-12-20) | `app/application/libraries/phpzip/` |
| `Shutter::enable()` loads `KokenAPI.php` with `include_once` | With an empty plugin cache (a fresh install, or after clearing `storage/cache/plugins`) `a.php` died on a duplicate class declaration | 99a5f8b (2026-12-20) | `app/koken/Shutter/Shutter.php` |
| `content/<numeric id>` refuses private content to anonymous callers with 403 `Private content.`, as it already did by slug or internal id | The private check applied only when the id was not numeric, so any private item was readable anonymously by its sequential id, with its `internal_id` and file URLs | sjp.14 | `app/application/controllers/contents.php` |
| `content/<id>/context:<album>` ignores private albums for anonymous callers, and unlisted albums unless they are named by internal id (plain or `slug-<internal id>`, the forms the site's share links use), so the request answers 404 as for an album that does not exist | The context album was added to the response with no visibility check: a private album's title and `internal_id`, or an unlisted album's `internal_id` (its share link), were readable anonymously by numeric id or slug | sjp.14 | `app/application/controllers/contents.php` |
| An album's internal id no longer opens a private album or its content to anonymous callers (404 `Album not found.`, as by numeric id); for unlisted and public albums it still works as a share link, but anonymous `visibility:any` or `visibility:private` on a share link lists only what the link shows by default | The internal id skipped the visibility check for every visibility, and its content listing ran as authenticated, so a private album's private items came with original file URLs; the `visibility:` parameter also reached private items in an unlisted album | sjp.14 | `app/application/controllers/albums.php` |
| An authenticated request's API cache key always ends in `/\|token:<token>`, whatever the path holds; CodeIgniter refuses a URI segment that starts with `\|`, so no request path can produce such a key. API cache file names are hashed with an `sjp14:` prefix, so API answers cached by earlier builds are never read again. Rendered site pages (`storage/cache/site/`) have no such check and must be cleared once after updating | A path containing `/token:` skipped adding the token, so an answer made for a header-authenticated caller was cached under the bare path and served to anonymous callers of that path. A path token's entry stayed readable to anyone who sent the path after the token was revoked, or with a bogus session cookie, which skips the path-token check. Entries cached before the update kept serving leaked answers until the cache was cleared | sjp.14 | `app/application/core/Koken_Controller.php`, `app/plugins/cache/plugin.php` |
| `auth` caches only `auth/token/<nonce>`; its listing and `auth/grant` are no longer cached | `Auth` authenticates inside its actions, so its cache key never carried a token: after the console listed applications, any anonymous GET of `auth` was served every application token (and an anonymous first caller left the console a cached 401) | sjp.14 | `app/application/controllers/auth.php` |
| Anonymous callers get only public covers in album responses, a set's borrowed covers included | Covers had no visibility filter, so a cover set by hand on non-public content, or made non-public in the database, appeared to anonymous callers of a public album with its `internal_id` and URL | sjp.14 | `app/application/models/album.php` |
| Anonymous callers get an essay's or page's featured image only if it is public; otherwise `featured_image` is `false`, as for a text without one | The featured image was rendered with no visibility check, so a private or unlisted photo chosen as a featured image (or made non-public later, which does not clear it) appeared with its `internal_id` and URLs in `text` responses and listings to anyone | sjp.14 | `app/application/models/text.php` |
| `a.php` zips an unlisted album only when the requested file name ends in `-<internal id>.zip` (compared with `hash_equals()`), and every name must end in `.zip`. `koken:album_download` puts the internal id in an unlisted album's link, so the share-link page still offers the download | `a.php` checked neither the timestamp nor the file name, so any unlisted album with downloads on could be zipped by its sequential id, unlisted items and originals included, and any name (such as `evil.php`) was written into the web-served `storage/cache/albums/` | sjp.14 | `a.php`, `app/site/tags/TagAlbumDownload.php` |
| Sort, column and id-list parameters are checked before they reach SQL. `order_direction` and `context_order_direction` must be `ASC` or `DESC` (any case; stored upper case). `order_by`, `context_order`, `after_column`, `before_column`, `search_filter`, `content_column` and `limit_to` must name a column of the model's table (DataMapper's `$fields`) or a value the code maps (`manual`, `dimension`, `count`, `essay_count`, `tags`, `category`, ...). Anything else is dropped, so the listing uses its own default. Id lists in raw `IN()`/`FIELD()` SQL are cast to integers | These parameters were concatenated into `ORDER BY`, `WHERE`, `LIKE` and `SELECT` on routes that need no login; an unknown value also made the request fail with an empty 200 | sjp.14 | `app/application/core/Koken_Controller.php`, `app/application/models/content.php`, `app/application/models/album.php`, `app/application/models/text.php`, `app/application/models/category.php`, `app/application/models/tag.php`, `app/application/controllers/albums.php`, `app/application/controllers/contents.php`, `app/application/controllers/events.php`, `app/application/controllers/users.php`, `app/application/controllers/trashes.php` |

## Images

| Change | Why | Commit | Files |
|---|---|---|---|
| HDR (ISO 21496-1 / Ultra HDR gain-map) output at the larger presets via `ultrahdr_app`, controlled by `ULTRAHDR_PATH` and `KOKEN_HDR_PRESETS` | Koken's resize flattened gain-map JPEGs to SDR | 9dcf99f (2026-06-18) | `app/koken/GainMap.php` (new), `app/koken/Darkroom/DarkroomUltraHDR.php` (new), `app/application/models/content.php`, `i.php`, `storage/configuration/user_setup.php` |
| Strip base-image metadata except the ICC profile before muxing the gain map | Base images carrying Exif produced corrupt HDR output | 743f351 (2026-06-18) | `app/koken/Darkroom/DarkroomUltraHDR.php` |
| Renditions can be requested as `.webp`: the two URL regexes in `i.php` accept it, the Darkroom gets a `format()` setter and each driver encodes WebP on request, `WebPICC` wraps the extracted ICC profile into an `ICCP` chunk for GD output, the `.1600` midsize lookup uses the original's extension, HDR is skipped for WebP | Smaller thumbnails for the website; gain maps have no WebP container so the big presets stay JPEG | b3ef9e7 (2026-11-03) | `i.php`, `app/koken/WebPICC.php` (new), `app/koken/Darkroom/Darkroom.php`, `DarkroomGD2.php`, `DarkroomImagick.php`, `DarkroomImageMagick.php` |
| 2x quality floor in `adjustForRetina()` is 35 for WebP output (50 for everything else) | The admin sliders could not take a 2x WebP thumbnail below 50 | dd3af90 (2026-11-03) | `app/koken/Darkroom/Darkroom.php` |
| HDR driver speed-up: `-define jpeg:size` decode hint for the base AND the gain map (Adobe writes the gain map at full resolution), both resizes run in parallel, the gain map is scaled straight to the base's final size instead of being normalised to the original's resolution, `DARKROOM_MAGICK_*` limits passed to every convert call, metadata cache moved from the service's private /tmp to `storage/cache/uhdr/` | HDR renditions took 4–6 s each on hazel, dominated by decoding two 45-megapixel JPEGs at full size and a metadata decode that was repeated after every php-fpm restart | 31fec97 (2026-11-03) | `app/koken/Darkroom/DarkroomUltraHDR.php` |

## Video

| Change | Why | Commit | Files |
|---|---|---|---|
| `captured_on` for videos taken from the container `creation_time`, shifted from UTC into the site timezone | Videos had no capture date and sorted apart from photos shot alongside them | 52edadc (2026-09-23) | `app/koken/ffmpeg.php` (`creation_time()`), `app/application/models/content.php` (`utc_to_site_wallclock()`) |
| Videos shorter than 4 seconds take one poster frame from the midpoint instead of running `exec('')` (superseded by the single-frame poster in sjp.9) | `create_thumbs()` produced no sample points for short clips; `exec('')` is a fatal `ValueError` on PHP 8, giving a bare 500 on upload | 96905bd (2026-10-02) | `app/koken/ffmpeg.php` |
| `moov` atom moved to the front of uploaded videos with `qt-faststart`, located next to ffmpeg or on `PATH`, overridable with `QT_FASTSTART_PATH`; no-op when the tool is missing | Phones write `moov` at the end, so playback could not start until the whole file had downloaded. `qt-faststart` is used instead of an ffmpeg remux because ffmpeg drops Apple's `vexu` box (spatial video) and refuses phone metadata tracks | 8c0faa9 (2026-10-06) | `app/koken/ffmpeg.php` (`faststart()`), `app/application/models/content.php`, `app/application/config/koken.php`, `storage/configuration/user_setup.php` |
| Video poster is the first frame of the video, one file per upload, written with `-y` after clearing the `_previews` folder | Upstream wrote up to twelve full-size frames per video, used only one, and chose it from an unsorted `readdir()` listing, so posters were effectively random; stale frames were never overwritten on replace | 0133e39 (2026-11-03) | `app/koken/ffmpeg.php` (`create_thumbs()`) |

## Database and API

| Change | Why | Commit | Files |
|---|---|---|---|
| `content.filesize` widened to `BIGINT` (migration 0043) | Uploads over 2 GB failed on the `INT` column | 471b63d (2026-08-31) | `app/application/models/migrations/0043.php` (new), `app/koken/schema.php` |
| 500-item cap on `/content` listings removed; default page size still 100 | The front end needed full listings; API responses are cached per URL so a large page is built once per purge | fa9a425 (2026-09-23) | `app/application/models/content.php` |
| Searching or filtering by a tag that does not exist returns an empty result instead of a 500 | Broke admin search | e429683 (2026-10-02) | `app/application/models/koken.php` |
| `fork_version` returned by the `/system` API call and shown beside the version in the admin Settings and About panels | Tell at a glance which fork build a site runs | ea1a9b5 (2026-10-02), suffix renamed in dece5cd | `app/application/config/koken.php`, `app/application/controllers/system.php`, `admin/templates/app.tmpl.html`, `admin/templates/settings.tmpl.html` |

## Tooling (not part of the served app)

| Change | Why | Commit | Files |
|---|---|---|---|
| `tools/spatial2mp4.sh`: converts Apple spatial video (MV-HEVC `.MOV`) to a web-servable `.mp4`, `-spatial` suffix by default, source creation date carried through | Koken cannot serve the `.MOV` and Safari on Vision Pro needs the re-stamped spatial metadata | b162a48, 12cfac4, 84d8eab (2026-08-31) | `tools/spatial2mp4.sh` (new) |
| `spatial2mp4.sh` gains `-b <bitrate>` re-encode through `spatial make`, `-Y` side-by-side 3D output for YouTube, and `-N` to write only that file | Smaller uploads and a YouTube-recognised 3D file | 968b401, 8f4c5be (2026-09-23) | `tools/spatial2mp4.sh` |
| `tools/regen-video-posters.php`: redoes the poster for existing videos, deletes their unused frames, updates `lg_preview` and clears the image, API and site caches; runs from anywhere with `--root`, and `--dry-run` previews | Existing videos kept their random poster and up to twelve unused frames each | 0133e39 (2026-11-03) | `tools/regen-video-posters.php` (new) |
| `tools/.htaccess` denies every web request to the tools folder | The repo root is the web root, so the tools were reachable by URL | 0133e39 (2026-11-03) | `tools/.htaccess` (new) |

## Fork releases

| Tag | Date | Contents |
|---|---|---|
| 1.3.3-hdr.1 | 2026-06-18 | HDR gain-map output |
| 1.3.3-hdr.2 | 2026-06-18 | Corrupt HDR output fix |
| 1.3.3-hdr.3 | 2026-09-23 | Spatial video tool, BIGINT filesize, creation date through conversion, content listing cap removed |
| 1.3.3-hdr.4 | 2026-09-23 | Spatial tool `-b`, `-Y`, `-N`; video `captured_on` |
| 1.3.3-hdr.5 | 2026-10-02 | Fork build shown in the admin and returned by `/system` |
| 1.3.3-sjp.6 | 2026-10-02 | Short video upload fix; suffix renamed `hdr` to `sjp` |
| 1.3.3-sjp.7 | 2026-10-02 | Missing-tag filter 500 fix |
| 1.3.3-sjp.8 | 2026-10-06 | `qt-faststart` on upload |
| 1.3.3-sjp.9 | 2026-11-03 | Single-frame video posters, regen tool |
| 1.3.3-sjp.10 | 2026-11-03 | WebP renditions on request |
| 1.3.3-sjp.11 | 2026-11-03 | HDR render speed-up; WebP 2x quality floor |
| 1.3.3-sjp.12 | 2026-12-20 | Security: `a.php` path traversal and private-album zips, plugin upload path |
| 1.3.3-sjp.13 | 2026-12-20 | Security: installer locked after install, cookie `unserialize` removed, constant-time key check, errors not shown, phpzip examples removed |
| 1.3.3-sjp.14 | 2026-12-20 | Security: private content and albums no longer readable anonymously (numeric id, `context:`, internal id, covers, featured images), unlisted albums no longer exposed through `context:`, application tokens and authenticated answers no longer served from the API cache, old API cache entries retired, unlisted album zips need the share link, sort and id parameters validated |
