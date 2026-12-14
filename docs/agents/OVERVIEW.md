# creel: Overview
Last verified: 2026-12-13

## What it does
creel is an open-source, self-hosted fishing journal built as a WordPress plugin. Each install belongs to one angler, who logs fishing sessions and catches, keeps an equipment catalog, maps their catches and publishes reports on their own WordPress site. It is not meant to be a multi-user or social platform. Everything an angler needs works without external services, and outside data such as weather is an optional extra.

**Status: building.** The design is settled in the first-release spec (#36) and split into build tickets #37 to #77. Built so far: the plugin skeleton, build and CI (#37), catches with a species and a date that get their own page (#38), catch details: sizes and units, kept or released, titles, notes, the private note and featured (#39), metadata stripped from every image upload (#40), privacy levels, positions and the catch page's map (#41), the REST lockdown with the leak check (#42), and catch photos with creel's uploader (#43). The original requirements are in [`project-plan.md`](../../project-plan.md), and the spec supersedes them wherever they differ; this overview doesn't repeat either.

## Project facts
- Repo: GitHub `bennyp3333/creel`, branch `main`. Issues are tracked in GitHub Issues (see [`issue-tracker.md`](issue-tracker.md)).
- License: GPL-2.0-or-later. [`LICENSE`](../../LICENSE) holds the GPL-2.0 text. The "or later" part goes in the plugin header (`License: GPL-2.0-or-later`) and in file headers, not in `LICENSE`.
- Target platform: WordPress with MySQL or MariaDB. creel's code must run on PHP 8.2 to 8.4 and MariaDB 10.11 to 11.8, because the install script supports Debian 12 until June 2028. creel requires WordPress 7.0+ and PHP 8.2+, and it supports MariaDB 10.11+ and MySQL 8.0+ (see "Build, test and release" below).
- Dev environment: a local WordPress site on the owner's Windows PC, made with Local (WP Engine) and kept outside the Nextcloud folder. It runs at `http://creel.local` from `%USERPROFILE%\Local Sites\creel`, on WordPress 7.2, PHP 8.4, MariaDB 10.11 and nginx. Its `wp-content\plugins\creel` is a directory junction to this working copy. Local's PHP doesn't see ffmpeg on the PATH (checked 2026-12-13), so its `wp-config.php` defines `CREEL_FFMPEG` as `C:\Program Files\ffmpeg\bin\ffmpeg.exe`, which Local's PHP can run. The home-server Proxmox LXC isn't built yet. It will be a fresh Debian machine set up by creel's own install script, behind a Cloudflare Tunnel and a reverse proxy on other machines (the script's "proxy or tunnel" route). Docker isn't used on the owner's PC; containers in GitHub Actions are fine.
- Local working copy: inside a Nextcloud-synced folder (sync root `D:/Nextcloud/`). Nextcloud's ignore list (`%APPDATA%\Nextcloud\sync-exclude.lst`) holds `node_modules/`, `vendor/` and the creel-only pattern `Projects/2026/Q4 (10-12)/Fishing Journal/creel/build/`, added 2026-12-13 before the first install. `.git/` was already ignored. Moving the working copy means updating the `build/` pattern, and the client must restart to read the list.
- PC tools (installed 2026-12-13): PHP 8.4 (winget `PHP.PHP.NTS.8.4`, in `%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.4_…`, with a hand-made `php.ini` enabling curl, exif, fileinfo, gd, intl, mbstring, mysqli, openssl, pdo_mysql, sodium and zip), Composer 2 (`%LOCALAPPDATA%\Programs\Composer`, with `composer.bat` and a `composer` shell wrapper), and Node 24 (replacing Node 20, which `@wordpress/scripts` 37 no longer supports). All three are on the user PATH, so shells opened before 2026-12-13 need restarting.

## Structure
```text
creel.php              main plugin file: header, CREEL_FILE/CREEL_DIR, autoloader, activation hook (it needs the main file's path), Plugin::boot()
includes/              PHP classes in the Creel namespace, one per file
  autoload.php           maps Creel\Foo_Bar to class-foo-bar.php (sub-namespaces to lower-case folders)
  class-plugin.php       Plugin::boot(): every add_action/add_filter lives here (only the activation hook stays in creel.php)
  class-lifecycle.php    activation: refuses network activation ("one journal per site"), grants Permissions, seeds Settings, registers the types and flushes addresses
  class-admin-notices.php  wp-admin notices: missing build/ (to activate_plugins users), classic theme (to switch_themes users)
  class-built-files.php  Built_Files::present(): build/ exists and isn't empty
  class-permissions.php  creel's four capabilities; grant() gives them to Administrators and Editors; is_editor_of() a type: has the creel
                         permission it's looked after with (a type looked after with anything else has no editors)
  class-rest-lockdown.php  Rest_Lockdown: every creel_ post type and taxonomy gets the editors-only REST controllers as it's registered,
                         is left out of /wp/v2/search except for its editors, and loses the REST link in its pages' heads (see "Leak check");
                         creel's files are left out of /wp/v2/media's list for everyone, and only their record's editors may read one
  class-catches.php      the catch data layer: the post type, the species taxonomy, create/update/publish/get/validate, the publish rule,
                         and the hooks that derive the WordPress date, address, title and notes and write the meta (see "Saving a catch");
                         position(), cell(), effective_level() and remake_cells() (see "Location privacy"); a catch's media: add_file(), fill_in(),
                         the order and cover, catch_of_file(), and the hooks that delete its files with it and trash them with it (see "Catch photos")
  class-catch-fields.php   Catch_Fields, the read model Catches::get() returns to editors (species term, local date and time, the offset in effect, whether it was given,
                         time zone, length and weight in metric, kept or released, title and whether it was given, notes, featured, its own privacy level,
                         media (attachment IDs in order); never the private note or the position)
  class-catch-edit-screen.php  the classic edit screen: no block editor; the Photos & videos (creel's uploader, order, cover, remove), When, Details,
                         Where (pin map, latitude, longitude, privacy level), Notes and Private note boxes, the Featured tick, the refused-publish notice
  class-catch-list-screen.php  the wp-admin catch list: the Feature / Stop featuring row action (through admin-post.php), the "Featured" state,
                         and the title typed in Quick Edit (declared on wp_ajax_inline-save before WordPress's handler)
  class-catch-rest.php   the catch REST fields (local_date, local_time, utc_offset, length_cm, weight_kg, kept_or_released, notes, featured,
                         privacy_level, media; private_note, latitude and longitude in the edit context only) and the publish check on REST saves
  class-settings.php     Settings › creel (Settings API, one `creel_settings` option): General (the unit system, seeded on activation from the
                         site language) and Privacy (default level, cell size, exact period, fade-to level, seeded on activation)
  class-privacy-rules.php    Privacy_Rules (pure): the four levels, effective_level() (most private of own, location or site default, and the fade;
                         today is an argument) and cell(); unit-tested on the PC
  class-privacy-settings.php Privacy_Settings: the site's privacy settings as Settings::privacy() gives them
  class-cell.php         Cell (pure): the fixed Web Mercator grid of cells (ADR 0003): a position's cell, its ID, bounds and the bigger cell holding it
  class-public-view.php  Public_View::catch(): the only way public code reads a catch; applies the effective level, gives the position only on
                         the catch's own page while Exact, the cell while Exact or Approximate
  class-public-catch.php Public_Catch, the read model Public_View gives (no private note; position and cell only as allowed; media as IDs)
  class-assets.php       registers creel's built scripts and styles from build/ (one handle each for script and style), with their translations
  class-units.php        Units: imperial and metric display ("17.25 in", "3 lb 5 oz", "43.82 cm", "1.5 kg"), typed values to metric and back
  class-plain-text.php   Plain_Text: notes to HTML (escaped, links made, brackets as entities, paragraphs); escapes catch content in the_content
                         at priority 0, before embeds, blocks and shortcodes, for feeds and other outputs
  class-media-pipeline.php   every image upload on the site: refuses what creel can't strip, reads the file's facts, strips it before
                         WordPress moves it into uploads, and saves the facts as attachment meta (see "Stripping uploads")
  class-image-file.php   Image_File (pure): tells an image's format from its first bytes, and strips JPEG, PNG, GIF and WebP losslessly,
                         keeping only rotation and colour profile
  class-file-facts.php   File_Facts (pure): what creel reads from a file before stripping it (capture moment, UTC offset, position,
                         camera's image ID, content hash)
  class-uploads.php      Uploads: files on their way onto a catch in 16 MB pieces, waiting in a private temporary folder; resume, give up,
                         the 24-hour clean-up (WP-Cron creel_clean_up_uploads), duplicates, and the file onto its catch (see "Catch photos")
  class-upload-routes.php  Upload_Routes: the editor routes creel/v1/uploads, uploads/check and uploads/<id> (PUT a piece, DELETE)
  class-position.php     Position: a latitude and longitude in decimal degrees; degrees() writes them to 7 decimals
  class-unreadable-image.php   Unreadable_Image, thrown for a damaged image or one creel can't strip
  class-editors-only-posts-controller.php, class-editors-only-terms-controller.php   REST controllers that refuse reads to non-editors
                         (Permissions::is_editor_of()); Rest_Lockdown sets them, so types don't name them
  class-blocks.php       registers blocks/*; is_editor_preview() is true while the block-renderer route draws a creel block
  class-layouts.php      registers templates/*.html as Site Editor layouts (block themes only)
blocks/                PHP-only blocks (block.json + render.php, no JavaScript), one folder each
  catch-facts/           Catch facts: species, length, weight, kept or released, date and time; a placeholder in editor previews without a catch
  photos-and-videos/     Photos & videos: the catch's photos in the angler's order, each linked to its full size; nothing when there are none
  notes/                 Notes: the catch's public notes as paragraphs with links; nothing when there are none
  map/                   Map: a `source` attribute says which catches. "catch" (the catch it sits on, as in the catch layout): on that
                         catch's own page its pin while Exact, its cell while Approximate, nothing below; elsewhere only the cell. "all"
                         is the default, so a saved block never changes meaning, and prints nothing until #65 makes it the overview map.
                         Prints the data and a caption, and loads the catch-map script and style only when it draws
templates/             Site Editor layouts creel registers: single-creel_catch.html (title, Catch facts, Photos & videos, Map set to "catch", Notes)
src/                   JavaScript sources, built by @wordpress/scripts into build/; the entries are listed in package.json's build and start scripts
  map/base-map.js, map/map.css   the shared Leaflet map code: createMap() on the base map (OpenStreetMap until #67), pinIcon(), map sizes;
                         a map never catches the page's scrolling: the wheel zooms it only with Ctrl (⌘ on a Mac) held, fingers move
                         it only two at a time (a tap and a movable pin still take one), and a plain scroll or swipe shows a hint
  catch-map.js           draws the Map block's pin or cell from its data-creel-map attribute
  catch-position.js      the Where box's pin map: click to place, drag to move, Remove pin; keeps the latitude and longitude fields in step
  catch-photos.js, catch-photos.css   the Photos & videos box: the uploader's rows (progress, Retry, Cancel), dropping and choosing files,
                         ordering by dragging or the Move button's arrow keys (saved at once through /wp/v2/catches), removing, and filling
                         the When and Where fields still empty
  catch-photos/fields-to-fill.js   which empty fields a photo fills on the form (pure, unit-tested): a time only beside the date the server holds
  uploader/              creel's uploader, plain JavaScript that photo import (#56) reuses, unit-tested against a fake server
    uploader.js            createUploader(): one file at a time, check, start or resume, 16 MB pieces, retries with backoff then Retry,
                           cancel, skipping files creel has; isUnderway() and mayCancel() name its state groups
    file-facts.js          readFacts() with ExifReader: capture moment, image ID and has_position from a JPEG, PNG or WebP, as File_Facts reads them
    rest-server.js         the uploader's server over the uploads routes: apiFetch for check, start and cancel, a real PUT through fetch for pieces
    test/                  fake-server.js (an uploads server in memory) and made-up-photos.js (JPEG, PNG and WebP with made-up EXIF)
tests/
  unit/                  PHPUnit tests without WordPress (composer test); files and classes named Foo_Bar_Test (Privacy_Rules_Test: the
                         effective-level matrix with the fade, and cells and their nesting)
  support/Sample_Image.php   builds made-up JPEG, PNG, GIF and WebP samples with fake EXIF (GPS out at sea), XMP, IPTC, comments
                           and trailers; GD draws the picture (red left, blue right) so tests can check it shows upright
  integration/           WordPress's PHPUnit test suite with a real database (composer test:integration); creel is loaded at muplugins_loaded
    bootstrap.php          sets /%postname%/ addresses and the creel-test-block theme, loads creel, then runs its activation
    Journal_Test_Case.php  base class: set_up() gives $wp the query vars of creel's types back (see Gotchas), tear_down() removes uploaded files,
                           sign_in_as(), rest(), publish_catch(), upload_file(), start_upload() and send_piece() (creel's uploads routes),
                           catch_photo() (a made-up phone photo),
                           submit_catch_form() (renders and posts the real edit form), request_page() (runs template-loader and returns status,
                           redirect and HTML), request_feed() (RSS 2.0, Atom, RSS 0.92 or RDF, posts or comments), request_sitemap() (what
                           render_sitemaps() sends, without its exit), section() (one creel block's HTML),
                           quick_edit_catch() (sends the catch list's Quick Edit through admin-ajax's handler), catch_edit_screen_boxes(),
                           set_privacy(), map_data() (a page's map data), run_background_jobs() (runs creel's due WP-Cron jobs as wp-cron.php does)
    Redirect_Exception.php thrown from wp_redirect so tests can read a redirect
    Catch_*_Test.php       the journal seam for catches: publishing, time, addresses, page and layout, access, sizes, titles, notes, featured,
                           position and privacy level (Catch_Position_Test), the catch page's map (Catch_Map_Test), photos (Catch_Photos_Test:
                           order, cover, filling empty fields, duplicates, deleting, the box, the block, the media route), embed cards, sitemaps
    Uploads_Test.php       creel's uploads routes: pieces, resume, the private folder, the 24-hour clean-up, who may upload, refusals
    Leak_Check_Test.php    the leak check (see "Leak check"): seeds a journal with every kind of private data and requests every public output;
                           no stored file may hold GPS
    Rest_Lockdown_Test.php REST routes of types added later, editors only and fail-closed; the search route; REST links in page heads
    Cell_Size_Test.php     changing the cell size remakes every catch's cell, in background batches for big journals
    Settings_Test.php      Settings › creel: the unit system's default, the screen and what it accepts
    Image_Upload_Test.php  uploads through REST, the Media Library and wp_upload_bits: every stored copy stripped, the facts kept, refusals,
                           and sideways photos upright with GD and Imagick (the Imagick cases skip where it isn't installed)
    fixtures/themes/       a classic and a block theme (creel-test-block, with header and footer parts, and home and search templates
                           that list their results with a query loop) for the theme and page tests
bin/
  install-wp-tests.sh    downloads WordPress and its matching test library (sparse git checkout of wordpress-develop) and writes wp-tests-config.php
  build-zip.sh           builds creel.zip from an explicit list of release files under a creel/ top folder
.github/workflows/ci.yml  every push, pull request, Monday 06:00 UTC and manual run (see "Build, test and release")
webpack.config.js      @wordpress/scripts' build plus copying each bundled package's licence into build/licenses/ (minifying drops the notices),
                       headed with where its source is
composer.json          PHP dev tools and scripts: test, test:integration, lint, lint:fix
package.json           JS dev tools and scripts: build, start, lint, test, check-licenses
.phpcs.xml.dist        WordPress coding standards + PHPCompatibilityWP (testVersion 8.2-, minimum_wp_version 7.0)
phpunit.xml.dist, phpunit-integration.xml.dist, vitest.config.mjs   test runner settings
readme.txt             WordPress-format readme (shipped in the zip; Stable tag must match the plugin Version)
.nvmrc                 Node 24, used by CI
.gitattributes         *.sh stay LF so Bash can run them from a Windows working copy
README.md              project description, installing from the release zip, development commands
LICENSE                GPL-2.0 text (project is GPL-2.0-or-later)
project-plan.md        original requirements (superseded by the spec, #36, where they differ)
next-steps.md          step-by-step route from plan to code using the mattpocock-skills workflow
CLAUDE.md              "Agent skills" section pointing at docs/agents/
GLOSSARY.md            domain language
docs/agents/
  OVERVIEW.md          this file
  CHANGELOG.md         one dated line per structural change
  issue-tracker.md     gh commands for issues, sub-issues, blocking and wayfinder maps
  triage-labels.md     the five triage labels (default names)
  domain.md            how skills read GLOSSARY.md and docs/adr/ (single-context)
docs/adr/
  0001-wordpress-native-storage.md   why there are no creel database tables
  0002-front-end-toolchain.md        one build tool, plain JavaScript by default, React only in the editor and photo import
  0003-cell-grid.md                  cells are one Web Mercator grid, sized true at 45° latitude, nesting 4 × 4 and 5 × 5
```
Research findings live on unmerged `research/<name>` branches under `docs/research/`, and throwaway prototypes on unmerged `prototype/<name>` branches under `prototype/`. Both are linked from their tickets, not kept on `main`. A prototype page is served by the local site at `http://creel.local/wp-content/plugins/creel/prototype/<name>/` while its branch is checked out.

Git ignores `vendor/`, `node_modules/`, `build/`, `languages/*.pot` and `creel.zip`. The translation template and the zip are made only in CI.

## Commands
Run from the repo root after `composer install` and `npm install`:
- `composer test`: PHP unit tests. `npm test`: JavaScript unit tests (`wp-scripts test-unit-js`, which runs **Vitest 5**, not Jest, since `@wordpress/scripts` 36).
- `composer lint` (PHPCS) and `npm run lint` (JS, CSS and `package.json`). `npm run check-licenses`.
- `npm run build`, or `npm start` to rebuild while editing.
- Integration tests on the PC: `bin/install-wp-tests.sh creel_tests root root 127.0.0.1:10004 7.0` (in Git Bash) puts WordPress and its test library under the temp folder, then `composer test:integration`. Use the `creel_tests` database on Local's MariaDB (port 10004 while the site runs, user `root`/`root`), never `local`, because the tests empty their database on every run. Set `WP_CORE_DIR` and `WP_TESTS_DIR` to `C:/...` paths if you move them, since PHP on Windows can't read `/tmp/...`. When the Local site isn't running, a throwaway server works too: `mariadb-install-db --datadir=<temp folder>` and `mariadbd` from Local's MariaDB 10.11 binaries (`%APPDATA%\Local\lightning-services\mariadb-10.11.*\bin\win32\bin`) on a spare port.
- WP-CLI isn't installed on the PC. A hash-checked `wp-cli.phar` can be run against the Local site with `php -d mysqli.default_port=10004 -d mysqli.default_host=127.0.0.1 wp-cli.phar --path="C:/Users/benny/Local Sites/creel/app/public" …`, because its `wp-config.php` says `localhost` without the port.

## Planned domain (from project-plan.md)
These are the plan's entity names. [`GLOSSARY.md`](../../GLOSSARY.md) is authoritative wherever it defines a term.
- **Fishing session**: one continuous stretch of fishing. It can have zero or more catches. ("Trip" is not a synonym, and trips are out of scope.) Decided 2026-12-11: it needs only a date, and it has its own notes and photos. Decided 2026-12-12: its notes are the **story** of that day, with its photos and videos placed inline (see "Posts and session stories" below).
- **Catch**: one fish, with species, size, time, coordinates, location, photos and videos, equipment and bait. Each catch is a record you can address and query on its own, not text inside a post. Decided 2026-12-11: a catch belongs to one fishing session or none, and it needs a date and a species to be published. Times are the local time at the water, units come from one imperial/metric setting, and there are no conditions fields until automatic lookups arrive. The angler can mark any catch as a featured catch for their home page.
- **Post**: writing that goes beyond one day's fishing, such as a season recap, a gear review or a guide (glossary). It can show catches, sessions and gear. Posts and catches are separate content types. Decided 2026-12-12: a day's story goes in its fishing session, not a post.
- **Location**: a named, reusable place such as a river or marina. Decided 2026-12-10: it has no coordinates or boundary of its own. A catch's exact GPS point is its **position**.
- **Gear** (the plan calls it equipment): a catalog of products the angler fishes with, not a stock list. It covers combos, rods, reels, lines, baits and terminal tackle, and each item can carry shop links (often affiliate). Decided 2026-12-11: a catch records a combo with its own copy of the parts, plus one bait and optional tackle. There's one public gear page and no page per item.
- **Species**: a reusable catalog with common and scientific names. Decided 2026-12-11: each species has a public page. Decided 2026-12-12: a species is picked from creel's built-in **species list** (glossary) or added under any name (see "Species catalog" below).
- **Owner profile**: a simple bio for the site. There's no multi-angler model. Decided 2026-12-12: it's a plain WordPress About page, and creel keeps no profile data.

**Saving a catch (built 2026-12-13, #38):** everything goes through `Catches`. Screens and routes call `Catches::declare_changes()` before WordPress writes the post. Then `wp_insert_post_data` works out the WordPress date (the catch moment in the site's time zone, with an unknown time counting as noon at the water), the address (`<species>-<date>`, keeping a `-2` it already has) and the status (publish falls back to draft if the species or date is missing), and `save_post_creel_catch` writes the meta and the one species. A catch without its species and date keeps the address it had, so a title WordPress turns into a slug never sticks. An offset is stored only when one is given; otherwise it comes from the site's time zone, which is stored the first time the catch is dated, so a corrected date follows daylight saving and a later change to the site's time zone doesn't move old catches. On the edit screen, Publish pressed (or Update with the status left at Published) on a catch that ends up a draft brings back a notice saying what's missing. WordPress's old-slug redirects cover corrected addresses. Meta keys are `_creel_local_date`, `_creel_local_time`, `_creel_utc_offset` and `_creel_time_zone`, registered but kept out of REST meta, and nothing outside `Catches` touches them.

**Catch details (built 2026-12-13, #39):** length and weight are typed and shown in the site's unit system (Settings › creel, Imperial when the site language is US English at activation, Metric otherwise) and stored in metric as text with up to 4 decimals (`_creel_length_cm`, `_creel_weight_kg`). The edit screen declares a size only when the typed value differs from the one it showed, so saving a form untouched never rounds a stored size. Kept or released is `_creel_kept_or_released` (`released`, `kept`, or absent for not recorded). The title is made from the species and size (`Smallmouth Bass · 17.25 in`; the weight when there's no length) and remade whenever they change; a title the angler types is kept, flagged by `_creel_title_given`, and emptying it brings the made one back. The edit screen and the catch list's Quick Edit count the title as typed only when it differs from the stored one (`Catch_Edit_Screen::title_change()`). Switching the unit system remakes every made title (`Catches::remake_titles()`), on the settings' first save (an `add_option`) as well as later ones. Public notes are plain text in post_content, so WordPress search finds them; they're stored as typed and escaped on every output (`Plain_Text`), so any new place that prints a catch's content must go through it. The private note is `_creel_private_note`, read only through `Catches::private_note()` and shown in REST only in the edit context. Like all catch meta it has no `auth_callback`, so WordPress refuses direct writes to it (XML-RPC's custom fields, for one) and every change goes through `Catches`. Featured is `_creel_featured`, set from the edit screen's Publish box or the catch list.

**Stripping uploads (built 2026-12-13, #40):** every image uploaded anywhere on the site goes through `Media_Pipeline`.
- **Refused first:** `wp_handle_upload_prefilter` and `wp_handle_sideload_prefilter` refuse TIFF, HEIC/HEIF, AVIF and JPEG XL (creel can't strip them yet; #51 converts HEIC) and damaged images, with a message saying why. Other files (PDFs, videos for now) pass untouched; videos are #52.
- **Stripped before the move:** `pre_move_uploaded_file` (priority 0), which every upload passes through whatever its action, reads the facts and rewrites the temporary file stripped, so the first copy in uploads is already clean and WordPress makes its `-scaled`/`-rotated` copies and sizes from it. An image it can't strip there (an upload path of another plugin's own, which skips the prefilters) has its temporary file deleted, so WordPress fails the move. Only the file's first 512 bytes are read to tell what it is; the whole file only for an image creel strips.
- **What's kept in the file:** JPEG keeps JFIF, the ICC profile, Adobe's colour transform and a minimal EXIF with only Orientation (when it isn't 1); PNG keeps a whitelist of chunks, with eXIf rebuilt the same way; GIF keeps its looping and colour profile extensions; WebP keeps VP8X (flags fixed), ICCP, animation, alpha and a rebuilt EXIF. Stray bytes between JPEG segments and anything after the end are dropped.
- **The facts:** `_creel_content_hash` (sha256 of the file as uploaded), `_creel_capture_moment` (`YYYY-MM-DD HH:MM:SS.hh`), `_creel_utc_offset`, `_creel_latitude`, `_creel_longitude` (7 decimals) and `_creel_image_id`, saved on `add_attachment` only for files received in that request; what a file didn't say isn't stored. They're registered but kept out of REST; read them with `Media_Pipeline::facts()`. The spec calls them "creel's notes on the file", but the code says facts, since **notes** (glossary) is the angler's writing. Without PHP's exif extension, files are still stripped but no time or position is read.
- **`wp_upload_bits`** (XML-RPC's media upload) can't change the bytes, so an image with metadata sent that way is refused, saying to use the Media Library.
- **Left alone:** images on the site before creel, and, for now, files the WordPress Importer downloads into uploads itself (#77 handles moving a journal).

**Location privacy (built 2026-12-13, #41):** a catch has an optional position (`_creel_latitude`, `_creel_longitude`, plain decimals to 7 places) and its own privacy level (`_creel_privacy_level`: Approximate, Location name only or Hidden, never Exact, since it can only make the catch more private). Both go through `Catches` like every field (`position` takes a `Position` or null). Editors read the position with `Catches::position()`, never through `Catches::get()`. REST carries it only in the edit context, and the Where box and REST show or change it only for users with "see exact positions" (`Permissions::SEE_EXACT_POSITIONS`); others get null, a 403, or a Where box without the pin. On save the catch also keeps the cell its position falls in, at the site's cell size, as `_creel_cell` (a `Cell` ID such as `1km-8321-11873`; the grid is ADR 0003). Changing the cell size runs `Catches::remake_cells()`: one batch of 100 in the request that saves the settings, then the WP-Cron job `creel_remake_cells` until none is left. Meanwhile `Public_View` shows a cell saved at a smaller size as the bigger cell holding it. The effective level is worked out when read (`Catches::effective_level()`, with today's date in the site's time zone; location levels join in #45). **Public code reads catches only through `Public_View::catch()`** (the Catch facts, Notes and Map blocks do). It returns nothing for a catch that isn't published unless it's that catch's own page (WordPress shows drafts there only to those who may preview them). It never depends on who's reading, so the logged-in owner gets what visitors get. The exact period ends once a catch is older than it: a catch of 1 November is 30 days old on 1 December, so a 30-day period fades it on 2 December. Settings › creel › Privacy seeds Approximate, about 1 km cells, no exact period and fade to Approximate; a site whose settings lack them goes by the same values.

**Leak check (built 2026-12-13, #42):** visitors get pages, not data.
- **REST lockdown:** `Rest_Lockdown` filters `register_post_type_args` and `register_taxonomy_args`, so every type named `creel_…` gets the editors-only controllers without asking. Those controllers let in only users with the creel permission the type is looked after with (`Permissions::is_editor_of()`), so a type registered with WordPress's own capabilities answers no one rather than Authors. creel's types are left out of `/wp/v2/search` for everyone but their editors (the post editor's link picker still finds catches), and `rest_queried_resource_route` drops the REST link from their pages' `<head>` and `Link` header. Embed cards (title, excerpt from the notes, the featured image once catches have covers) and sitemaps (published only, addresses only) are WordPress's own, checked by `Catch_Embed_Test` and `Catch_Sitemap_Test`.
- **`Leak_Check_Test`:** every later ticket that adds a public output or a kind of private data extends it, in two places. `seed_journal()` adds the private data and notes its **secrets** (patterns: positions as whole degrees plus three decimals without the sign, private notes, and an unpublished record's title, notes, species, `p=ID` address and REST route). `public_outputs()` lists the outputs (`page`, `feed`, `sitemaps` or `rest`), each with what it `shows` when the check reaches the journal. Every GET REST route is crawled by itself, with its path parts filled from the seeded records, creel's types, blocks and layouts, in the view and edit contexts and with links embedded. A new route needs no entry. Each output is requested logged out, and then as the signed-in owner if visitors got it (status 200), except an unpublished record's addresses (`preview`), where editors get a preview. Only the Exact catch's own page may hold its position (`may_hold`). WordPress's incorrect-usage notices are ignored on crawled routes only (`guessed`), since guessed path parts set some off (an unknown ability). Each seeded catch has a photo uploaded through creel's uploader, whose file name is a secret: a published catch's photo may show only on its page, its photo's page, its embed card and route, and the list page (and WordPress's pages route, which draws it). `assertNoStoredFileSaysWhereItWasTaken()` reads every stored copy for GPS. Not covered yet: positions written other than as decimal degrees (an output that writes them so adds that form to the secrets).

**Catch photos (built 2026-12-13, #43):** files reach a catch through creel's uploader, on its edit screen (and later photo import).
- **Routes:** `POST creel/v1/uploads/check` says, per file, which copy creel already has (by capture moment or image ID, the asked catch's first), whether the file would fill that catch's empty position, and which unfinished upload can resume and from where. `POST uploads` starts one for a catch (`record`) or a new draft catch (`new_catch`; the catch is made when the file arrives); sessions join in #48. `PUT uploads/<id>?offset=` takes one piece of up to 16 MB, and the server answers with how much it holds, so a lost answer or a 409 carries on from there. `DELETE uploads/<id>` gives up. They answer creel's editors with `upload_files` who may edit the target, and need the REST nonce. Only JPEG, PNG, GIF and WebP for now (HEIC is #51, videos #52).
- **Pieces:** they wait in `<temp dir>/creel-uploads/` (0700, with `index.php` and a deny-all `.htaccess`, outside uploads since they still hold GPS), as `<id>.part` and `<id>.json`. An upload not touched for 24 hours is deleted by `creel_clean_up_uploads`.
- **When the last piece arrives:** the file goes through `media_handle_sideload`, so the media pipeline (#40) strips it, then `Catches::add_file()` puts it after the catch's others and fills only what the catch lacks: its date, then its time and offset only on that date, and its position (`fill_from()`). A copy creel already has (by the facts or content hash) isn't stored again: on the same catch, or anywhere for a new catch, the existing file is kept, and the copy still fills empty fields. A photo added to two catches is stored twice. The answer's `filled` carries a position only to users who may see exact positions.
- **Media and cover:** a catch's order is `_creel_media` (attachment IDs; only files whose parent is the catch count), written through `Catches` like every field (REST `media`), and the first photo is kept as WordPress's featured image, which is the cover. Deleting a file takes it out of the order; deleting a catch for good deletes its files; a trashed catch's files count as trashed (`get_post_status` filter), so their pages stop showing.
- **The box:** `catch-photos.js` sends files through `uploader.js` with `rest-server.js`, shows a row per file, saves the order at once, deletes through `/wp/v2/media/<id>?force=true`, and fills the form's empty When and Where fields from `filled`, a time only beside the date the server holds (`fields-to-fill.js`), so saving the form keeps them.
- **In the browser:** ExifReader reads a file's capture moment, image ID and whether it has a position from its first 128 KB before the check. A WebP keeps its EXIF after the image, so a big one gives no facts until it arrives, and the server still finds the copy by its contents.

**Storage (decided 2026-12-11, [ADR 0001](../adr/0001-wordpress-native-storage.md)):** WordPress-native, with no creel database tables. Catches and sessions are public post types, edited on the classic edit screen. Species and locations are taxonomies with merge actions, gear is a private post type, and photos and videos are Media Library attachments owned by one record each. The project plan's call for custom tables is superseded. Uploaded videos joined the first release on the same day.

**Public pages (decided 2026-12-11, map ticket "Themes and public pages", #15):** creel supports block themes only and is embedded with blocks only. There are no shortcodes or classic-theme layouts, but every block renders in PHP, so either can be added later. creel registers Site Editor layouts for catch, session, species and location pages and for the `/catches/` and `/sessions/` lists. Each layout is built from section blocks the owner can rearrange. creel creates ordinary Map and Gear pages once, when it's activated, and ships a "Journal home" pattern. Addresses are `/catches/<species>-<date>/` and `/sessions/<date>/`, and never name a location. creel's blocks take the theme's look.

**Phone logging (decided 2026-12-11, map ticket "Phone logging", #16):** there's no app and no offline logging. The owner uploads at home after a fishing session, using wp-admin in the phone's browser with WordPress's normal 14-day login. **Photo import** is the one way to make catches from photos, from one fish on the phone to 300+ past catches on the PC, and all of it must work at phone size. Its design was settled on the map ticket "Photo import" (#19, formerly the back-filling ticket; see below). Photos added on a catch's edit screen fill only its empty date, time and position. The owner's phone is a Samsung Galaxy S23 (Android), with photos backed up to Nextcloud. A check on 2026-12-11 (map ticket "Check what your catch photos actually contain", #18) found that its browser removes GPS from picked photos, so photo imports that need positions run from the PC, where the Nextcloud-synced camera folder holds every past catch.

**Public map and catches list (decided 2026-12-11, map ticket "Public map and catch database", #17):** there are two pages. The Map page holds a full-page map with Soft heat shading only, coloured Classic (the default) or a custom colour. Clicking a cell opens a popup that links to catch pages and to the Catches page filtered to that cell. The Catches page shows photo cards (3:4 by default, a setting) with a Load more button, which the Sessions list also uses. Both pages filter by species, location and year only, and the filters carry over between them. Sorts are newest, oldest, heaviest and longest. The Catch list block offers Photo cards and List layouts, and the home page's featured catches use Photo cards.

**Map look (decided 2026-12-11, map ticket "Map look", #26):**
- **Where:** Settings › creel › Maps holds the site's **base map** (glossary), colours, water, visitors' switch and legend, with a live preview. Each Map block can override the base map, colours and water. Each block also holds its own shading colour and strength, height, starting view, filter panel, and buttons and zooming. Every creel map follows this rule, and the private map in wp-admin follows the site's settings.
- **Base maps:** free ones only. OpenStreetMap is the default, then OpenTopoMap, USGS Topo and USGS Imagery (both US only), and a custom tile address. There's no MapLibre and no preset for a provider that needs an account.
- **Colours:** full colour, muted or grey.
- **Water:** as drawn, bolder blue (only on presets whose water colour creel knows: OpenStreetMap, OpenTopoMap and USGS Topo) or outlined with USGS's rivers and lakes (US only).

**Photo import (decided 2026-12-11, map ticket "Photo import", #19):**
- **Upload:** the owner gathers a catch's files into a folder first, and creel has no picker of its own. Each file goes into a draft catch as it uploads, so there's no holding area.
- **Grouping:** files taken within 5 minutes of each other form one catch (the gap is adjustable before upload). A **still** joins its video's catch, and grouping never reaches beyond one upload.
- **Fixing:** groups are fixed with merge, split, move-to-neighbour and delete only.
- **Duplicates:** a file creel already has (by capture moment, the camera's unique image ID or identical contents) is skipped, but it fills in an empty position.
- **Time:** a catch's time is its earliest file's, with a date-and-time file name as the fallback, and otherwise blank.
- **Sessions:** one session is suggested per day, or adding to that day's existing session.
- **Fill-in:** one catch per screen, with recent-species chips and "Same as previous". "Finish catches" steps through every draft, and catches are published one at a time or with "Publish all ready".
- **Cover:** photos go in the order taken (the first is the **cover**), and a video is the cover only when there's no photo.
- **Layout:** see "Photo import screens" below.

**Photo import screens (decided 2026-12-11, map ticket "Photo import screens", #27):**
- **Steps:** three, under a step bar: Upload, Groups, Fill in. The Catches menu has "Import photos" and "Finish catches", with a count bubble of unpublished catches.
- **Upload:** files that need a look come first (failed with Retry, too big, already in creel), then files still uploading. The rest fold into one line, "283 added ✓ · Show". Groups can be opened while files upload.
- **Groups:** a timeline per day, with a session switch (add to an existing session, New or None) and "Second session starts here" between catches. "Split here" and "Join" sit on the gaps, and ⋯ moves, splits off or deletes one file. There's no Confirm, and tapping a catch opens it in Fill in.
- **Fill in:** one catch per screen. The top row holds the earlier steps as ✓ circles, "Fill in: catch 3 of 12" and Publish. The whole photo sits in a full-width 3:4 box, swiped, with a hold-and-drag strip for the order. On the phone it scrolls away with the page; on the PC it stays in a left column beside the form. The main fields are species, size, kept or released, location and gear, with the rest behind "More" (a missing date or position comes out). A bottom bar holds ‹, "Same as previous" and Next. On the PC, Tab skips the species chips and Enter means Next. The last Next opens Finish catches.
- **Finish catches:** a list of every unpublished catch, oldest first, with "Go through all" and "Publish all ready". It opens catches in the same fill-in screen, headed "‹ Finish catches · 3 of 14".
- **Prototype:** the `prototype/photo-import-screens` branch (throwaway).

**Front-end toolchain (decided 2026-12-12, map ticket "Front-end toolchain", #29, [ADR 0002](../adr/0002-front-end-toolchain.md)):**
- **Languages and build:** PHP, JavaScript and CSS only. `@wordpress/scripts` builds all of creel's JavaScript (`npm start` while editing) and runs the JavaScript tests and the licence check. GitHub Actions builds the release zip, so `build/` and `node_modules/` aren't committed and the server never needs Node.
- **Blocks:** the section blocks are WordPress 7.0 PHP-only blocks (`block.json` plus `render.php`, no JavaScript). The Catch list adds a small JavaScript sidebar with proper, translatable labels. The Map block is drawn by PHP on the site. In the editors it shows a still picture, with a "Choose starting view" button that opens a pan-and-zoom map in a pop-up window outside the editor's iframe.
- **Public pages:** plain JavaScript laid over forms and links that PHP draws. There's no Interactivity API and no React on the site.
- **wp-admin:** photo import is a React app with WordPress's components, using creel's own controls where those look wrong at phone size. Its uploader, grouping rule and metadata reader are plain JavaScript modules. Everything else is PHP with small plain-JavaScript additions: the Maps settings preview, the private map, the meta boxes' uploader and "Use this frame", and the affiliate tick. Uploads resume from the last 16 MB piece held on the server, which keeps unfinished uploads for 24 hours.
- **Photo metadata:** the browser takes a first look (ExifReader for photos, a small creel reader of the MP4 header for videos), so groups form and duplicates are skipped before files are sent. The server reads each file again (`exif_read_data()`, ffprobe), and its values are saved and win any disagreement. Files without a capture time or image ID are checked for identical contents on the server.
- **HEIC:** converted to JPEG through Imagick, and only the stripped JPEG is kept. Servers without HEIC support refuse HEIC uploads, and Site Health shows "HEIC photos: ready" or "off".
- **Libraries (bundled):** Leaflet 1.9.4 (moving to 2.0 once it's stable), Leaflet.heat 1.0.1, ExifReader 4.x, and Leaflet.markercluster on the private map only. All are GPL-compatible, and CI runs `wp-scripts check-licenses --prod --gpl2`.
- **Research:** the `research/front-end-toolchain` branch.

**Build, test and release (decided 2026-12-12, map ticket "Build, test and release", #31):**
- **Versions:** `Requires at least: 7.0` and `Requires PHP: 8.2`. The WordPress floor goes up only in a minor or major release, when a newer feature is needed. creel supports and tests PHP 8.2 to the newest release, on MariaDB 10.11+ and MySQL 8.0+.
- **Where tests run:** PHP and JavaScript unit tests and the code checks on the PC (PHP and Composer installed on Windows). GitHub Actions runs everything on every push and pull request, and again every Monday, with one extra run on WordPress's next version that's allowed to fail.
- **CI:**
  - **Code checks:** PHPCS with WordPress's coding standards and a PHP 8.2 compatibility check, `wp-scripts lint`, ShellCheck, the licence check, and Plugin Check on the built zip.
  - **Integration tests:** Debian 12 (PHP 8.2, MariaDB 10.11, WordPress 7.0), Debian 13 (PHP 8.4, MariaDB 11.8, newest WordPress) and Ubuntu (newest PHP, MySQL 8.4, newest WordPress).
  - **Browser tests:** Playwright runs once, against the site the install-script check builds on Debian 13 amd64. The script gains an option to install creel from a zip file. These tests include photo import at phone size.
- **Automatic checks:** they use sample files with fake GPS only, covering portrait videos staying upright and an iPhone HEIC converting on Debian 12. Map screenshot tests use tiles saved in the repo, and a weekly live check warns if a provider's water colour changes. Pages get layout checks, not screenshots. An "Update screenshots" button accepts intended changes.
- **Releases:** SemVer, v0.x while building and v1.0.0 when the map's spec is complete. A Release button in GitHub Actions sets the version, tags it, runs every check, builds `creel.zip` and makes a draft release with GitHub's generated notes. The owner tries the draft and publishes it. Minor and major releases get a "Release vX.Y.Z" checklist issue: walk the owner's own theme, and do a short pass on the real Galaxy S23. There's no hand-written CHANGELOG.md.
- **Updates:** creel's own small updater, an `Update URI` header plus an `update_plugins_github.com` filter in one file. It skips pre-releases, and "View details" links to the GitHub release. WordPress's auto-update link is left alone, off by default.
- **Git clones:** unsupported on sites. wp-admin shows a notice if `build/` is missing. The PC's junction into Local is the exception.
- **PC:** `node_modules/` and `vendor/` go on Nextcloud's global ignore list, and creel's `build/` gets a path-scoped pattern, falling back to a global `build/`. Both are set before the first `npm install`. A one-off setup step checks that Local's PHP finds ffmpeg.

**Species catalog (decided 2026-12-12, map ticket "Species catalog", #34):**
- **Species list (glossary):** the world's fish as suggestions, about 38,700 scientific names and 12,900 English names, from ITIS with gaps filled from Wikidata. It's used as ITIS has it, with no hand-made corrections. Each word of a name is capitalised, and there are no hybrids, no family and no other languages. Each entry carries its source's ID and a fame score (how many Wikipedia languages cover the fish). A build script in the repo makes it, and the built file is committed and refreshed by hand about once a year.
- **A species:** a name, an optional scientific name, other names (searched, and shown as "Also called"), a plain-text description and an uploaded photo. It quietly remembers the list fish it came from, and list updates never change it. Any name can be a species, such as a hybrid or "Unknown bass". A name or scientific name that's already in use is refused. Merging moves the catches, keeps the names and redirects the old address. The public page appears only once one of its catches is published.
- **Picker:** one picker serves the catch edit screen, photo import and the Species screen. It shows recent-species chips over a search that runs in the browser on the list file (about 0.5 MB, kept until creel's next version). The angler's own species come first, then by how well the name matches, and ties go to the better-known fish. "Add "…" as a new species" appears when nothing matches.
- **Research:** the `research/fish-species-lists` branch.

**Posts and session stories (decided 2026-12-12, map ticket "Posts", #32):**
- **Session story:** a session's public notes are its story, in WordPress's classic formatting box with its Add Media button. Photos and videos go inline in the story, which replaces the session's Photos & videos section. The media window lists the session's uploads and its catches' media first, and catch media is placed without uploading it again. Uploads there use WordPress's uploader, which stops at 128 MB. A Cover box picks the session's cover, falling back to the story's first photo and then the first catch's cover. Catch notes and private notes stay plain text.
- **Post blocks:**
  - **Catch list** gains a "Chosen catches" source, also offered as "Catch". It still uses one source at a time.
  - **Session list** (new) shows the latest sessions or chosen ones.
  - **Gear card** (new) holds one or more items, and a combo keeps its parts as they were when inserted.
  - **Map** gets Catch list's sources and shows cells everywhere except on a catch's own page.
  - Section blocks stay in the layouts.
  - Drafts can be picked, but visitors see only published records.
- **Links back:** catch and session pages have a Posts section listing posts that mention them by block or text link. A catch also lists posts that mention its session. Mentions are worked out when a post is saved.
- **Feeds and REST:** gear cards drop their shop links and disclosure, and maps become links. Sessions join the main feed, and catches don't.
- **Home:** the Journal home pattern gains a "Latest fishing sessions" row.
- **Comments and likes:** WordPress's own comments on posts, sessions and catches, with no spam filter from creel. creel adds its own Like block (anonymous, once per browser, count only) to catch and session pages.
- **About and post kinds:** About is a plain page, and kinds of post are WordPress categories.
- **Phone:** everything still works at phone size, but small rough edges are accepted, since the owner now mostly uploads and writes from the PC.

**Uninstall, upgrades and moving (decided 2026-12-12, map ticket "Uninstall and upgrades", #33):** the **journal** (glossary) is the whole record on the site, posts included.
- **Deactivating:** WordPress's normal behaviour. creel's pages show "Page not found", the Map and Gear pages stay but are empty, and creel's blocks print nothing. creel clears its addresses and pauses background jobs. All data is kept, and activating restores it.
- **Deleting:** everything is kept, settings included, unless "Delete all creel data when creel is deleted" (Settings › creel › Data, off by default, confirmed with counts) is ticked. Then catches, sessions (Trash included, with their comments and likes), gear, species, locations, settings, per-user preferences, customised creel layouts, mentions and creel's notes on each file are removed, and the Map and Gear pages go to the Trash. Photos, videos, posters and kept video originals stay as ordinary, unattached Media Library items. Posts and pages are never touched.
- **Upgrades:** a whole-number data version in creel's settings, with numbered steps that run by themselves on the first page load after any kind of update. Big steps run in background batches with a progress notice. Every site from v0.1.0 upgrades in one go. A failed step shows an error naming the record, with Try again, and later steps wait. Going back means restoring a backup and installing the older zip, and an older creel warns when the data is newer. Releases with a step say "Back up first."
- **Saved blocks and layouts:** blocks and block settings saved in posts or layouts are never renamed or removed. Customised layouts are never edited by an update, and layout changes go in the release notes.
- **Moving:** a whole-site copy (database plus uploads, with a WP-CLI recipe in the README), or WordPress's Tools › Export and Import with creel active on the new site first. creel then fixes the links WordPress's importer leaves, and the export file also carries creel's settings (applied if the new creel is fresh, otherwise it asks), exact positions and private notes (with a warning on the Export screen), kept video originals and the data version. Older exports are upgraded, and newer ones are refused.
- **Tests:** a test per upgrade step, an "upgrade from the last release" run and an export-then-import round trip, all in GitHub Actions.
- **Multisite:** out of scope. creel refuses network activation.

**REST API (decided 2026-12-13, map ticket "REST API", #35):**
- **Visitors get pages, not data.** WordPress's REST routes for catches, sessions, species, locations and gear answer only creel's editors. creel's photos and videos (posters and kept originals included) are left out of the public media list, and creel's types are left out of the public search route and the REST links in page heads. Pages, feeds, WordPress's embed cards and the Like routes stay public, and so does WordPress's posts route (with Gear cards and Maps as "Posts and session stories" says). A public data route can be added later. Closing one later would break whatever relies on it.
- **Editors:** Administrators and Editors. creel gives these two roles its own permissions on activation (edit catches, sessions and gear, and "see exact positions"). Other roles can't open creel's screens or routes. Editor routes check that permission and WordPress's REST nonce.
- **Map data:** each Map block, and the private map, prints its data into the page: cells with counts and each cell's four newest catches. Merged cells are worked out in the browser. Filters fetch the page's new address. Popups on maps of all catches, a species or a location end with "See all N in the list →", which opens the Catches page with an "In one map square ×" chip. Session, featured and chosen-catch maps show four, then "and N more".
- **Public routes (likes only):** `GET creel/v1/likes?ids=…` (counts, uncacheable), `POST` and `DELETE creel/v1/likes/<id>` (like and unlike). There's no sign-in and no nonce. They work on published catches, sessions and posts only. The install script's nginx caps likes per address, and creel stores nothing about who liked.
- **Editor routes (`creel/v1`):** `uploads/check`, `uploads` and `uploads/<id>` (16 MB pieces, resume, cancel), `import/merge`, `import/split` and `import/move`, `species/mine` and `POST species`, and `locations/suggest` (the 2 km nearest-catch rule). Everything else uses WordPress's own routes with creel's fields added for editors: catches and sessions (including picker search with drafts and the Finish catches list), gear (retired left out) and media (deleting).
- **No route:** map data, mentions (worked out on save), the session story's media window (WordPress's Add Media list, reordered), and Try again, export, import and deleting (ordinary wp-admin buttons). Video and upgrade status update by themselves through WordPress's Heartbeat.

**Affiliate links (decided 2026-12-11, map ticket "Affiliate disclosure", #23):** a shop link that earns a commission is an **affiliate link** (glossary), ticked per link. A new link starts unticked, unless its address looks like Amazon's (`tag=`, `amzn.to`) or the last link to the same shop was ticked. Affiliate links get a "(paid link)" label (editable, never off) and `rel="sponsored"`. All shop links open in a new tab, with no redirects, and the address is printed exactly as pasted. One editable **disclosure** is shown once per gear block that has an affiliate link: at the top of the Gear list, and at the bottom of Gear used and of gear cards in posts. Its default is "I earn a commission on purchases made through paid links here.", and the owner adds Amazon's sentence to it. Shop links appear only in creel's gear blocks, never in feeds, public REST or email.

**Videos (decided 2026-12-11, map ticket "Videos", #25):**
- **ffmpeg is required.** Without it, creel refuses every video upload on the site, so no location can leak. Site Health shows "Video: ready" or "Video: off". creel finds ffmpeg on the system path or through a `CREEL_FFMPEG` constant in `wp-config.php`. The owner's PC already has it (`C:\Program Files\ffmpeg\bin`, with libx264).
- **Upload:** every video upload on the site (catches, sessions, posts, pages) has its time and position read first. Then it's rewrapped as MP4 with all metadata dropped.
- **Web version:** a background job makes an H.264 web version, 1080p at about 6 Mbit/s by default, with 720p as a setting. It replaces the upload unless "Keep uploaded video originals" is on. Visitors see a video only once its web version is ready.
- **Limits:** creel's uploader sends 16 MB pieces, up to 500 MB a clip (a setting). WordPress's own uploader, used for videos in posts, stops at the server's 128 MB.
- **Showing:** videos play only on catch and session pages. Everywhere else the cover is a plain image, and a video-only catch's cover is its **poster** (glossary), which the owner can set with "Use this frame". creel doesn't trim or mute videos.

**Install script (decided 2026-12-11, map ticket "Install script", #21):**
- **Systems:** fresh machines running Debian 13 or 12, or 64-bit Raspberry Pi OS (accepted but untested), on amd64 or arm64. Debian 12 is supported until June 2028. Other systems are refused unless `--force` is given. Existing WordPress sites use the release zip plus a README checklist. Hardware limits only warn.
- **Stack:** Debian's own nginx, PHP-FPM, MariaDB, ffmpeg, PHP's Imagick extension (for HEIC photos, added 2026-12-12 by the front-end toolchain decision) and fail2ban. Files are owned by `www-data` under `/srv/creel/` (`wordpress/`, `tmp/`, `backups/`). WP-CLI is pinned and hash-checked. creel is the release zip for the checked-out tag.
- **Routes:** a proxy or tunnel on another machine (trusted by IP), its own Let's Encrypt certificate, or home network only. Running cloudflared or Tailscale on the same machine is a README recipe.
- **Running:** clone a release tag and run it as root. It asks 8 questions first, then one "Go ahead?". Answers are saved to `/etc/creel/install.conf`, and a re-run repairs the setup. `--url` moves the site, and `--yes` runs it unattended. There's no uninstall mode and no `curl | bash`.
- **Updates:** a question offers security fixes only (the default), everything, or off. creel is always updated by hand.
- **Backups and security:** nightly database dumps, wp-admin's code editor off, a login rate limit, a cap on likes per address (added 2026-12-13 by the REST API decision), `xmlrpc.php` blocked, and fail2ban blocks enforced in nginx, so they work behind proxies.
- **Email:** an optional FluentSMTP plugin, set up in wp-admin.
- **Home and tests:** one Bash script in `install/`, checked by ShellCheck and by full unattended installs on Debian 12 and 13 (amd64 and arm64) in GitHub Actions.

## Open design decisions
These are tracked on the wayfinder map, GitHub issue #1, "Map: creel first-release spec". The map's Destination, Notes, "Decisions so far", "Not yet specified" and "Out of scope" sections are the source of truth; this overview doesn't copy them.

Settled while charting (2026-12-10):
- The first release covers sessions, catches, locations, species, a basic equipment catalog, posts that reference them, the catch database, catch pages, the map, location privacy, phone logging, and back-filling the owner's 300+ past catches from camera-roll photos (date, time and GPS read from photo metadata). Importing from Fishbrain was dropped: scraping risks a ban, and the official export takes up to 30 days.
- It's distributed as a GitHub release zip, not through WordPress.org.
- An install script is in scope: it sets up WordPress and creel on a fresh Debian or Raspberry Pi OS machine and must not require Proxmox.

## Workflow / where things stand
The work runs on the mattpocock-skills pipeline described in [`next-steps.md`](../../next-steps.md): `/wayfinder` → `/to-spec` → `/to-tickets` → `/implement` → `/retro`.
- Done (2026-12-10): `/setup-matt-pocock-skills` (GitHub tracker, default labels, single-context domain docs), and the four missing triage labels were created on GitHub.
- Done (2026-12-10): the plan, next-steps, license and agent docs were committed and pushed (`93daea5`). That completes next-steps step 1.
- Done (2026-12-13): the wayfinder map (#1) was charted on 2026-12-10 with child tickets #2 to #21 (#22 to #35 were added as decisions raised them), linked with GitHub's native blocked-by dependencies. Every ticket is closed and nothing is left in "Not yet specified", so the way to the spec is clear. Issues use `wayfinder:map`, `wayfinder:research`, `wayfinder:grilling`, `wayfinder:task` and `wayfinder:prototype` labels.
- Done (2026-12-13): `/to-spec` posted the first-release spec as issue #36 ("Spec: creel's first release", `ready-for-agent`). Its test seams: a journal seam (PHP integration tests in CI that build a journal and check every public output, including a leak check), PC unit tests for the pure modules (privacy rules, photo import's grouping rule and metadata reader, the uploader, species search), Playwright browser tests, and install-script runs. It settles three small gaps as defaults (see its Further Notes).
- Done (2026-12-13): `/to-tickets` split #36 into 41 build tickets, #37 to #77, each a sub-issue of #36 labelled `ready-for-agent`, linked with GitHub's native blocked-by dependencies. They're posted in dependency order with the photo import path first (the owner's choice), so the first unblocked ticket in number order is the next to build. #37 (plugin skeleton, build and CI) blocks everything. Every ticket after the leak check (#42) extends that test for any new public output.
- Done (2026-12-13): #37, plugin skeleton, build and CI. creel activates on the Local site and shows only its two notices. Code checks, unit tests, integration tests on the three set-ups (plus WordPress nightly, allowed to fail), the zip build and Plugin Check run in GitHub Actions.
- Done (2026-12-13): #38, a catch with a species and a date gets its own page (pushed, CI green, closed).
- Done (2026-12-13): #39, catch details: sizes, units, kept or released, titles, notes and featured (committed to `main`).
- Done (2026-12-13): #40, metadata stripped from every image upload (pushed, CI green, closed).
- Done (2026-12-13): #41, privacy levels, positions, Settings › creel › Privacy and the catch page's Map block, with Ctrl + scroll and two-finger map gestures added after the owner tried it (pushed, CI green, closed).
- Done (2026-12-13): #42, the REST lockdown and the leak check (pushed, CI green on every set-up including WordPress nightly, closed). Follow-up: #78.
- Done (2026-12-13): #43, catch photos with creel's uploader (pushed, CI green on every set-up after a fix for PHP 8.2 and the newest PHP, closed). Sessions as an upload target aren't built; a comment on #48 lists what to add.
- Next: `/implement 44`, then one ticket per session, clearing between tickets.

## Dependencies
- Runtime: WordPress core (CMS, auth, media, REST, database access), including its `wp-i18n` and `wp-api-fetch` scripts (`@wordpress/i18n` and `@wordpress/api-fetch` 8.3.0 in package.json, never bundled). Leaflet 1.9.4 and ExifReader 4.58.0 (MPL-2.0, composed for JPEG, PNG and WebP and ten EXIF tags), both bundled into build/ with their licences in build/licenses/, with OpenStreetMap's tiles loaded by readers' browsers (readme.txt's "External services").
- Planned: Leaflet.heat for the map (plus Leaflet.markercluster on the private map), React and `@wordpress/components` from WordPress core for photo import, PHP's Imagick extension for HEIC photos, with base maps from OpenStreetMap, OpenTopoMap and USGS The National Map (USGS also supplies the optional water outline), ffmpeg with libx264 for videos (required for any video upload, and installed by the install script), ITIS and Wikidata as build-time sources of the species list (never contacted by a site), the install script's nginx, PHP-FPM, MariaDB, WP-CLI, fail2ban and certbot (certificate route only), FluentSMTP for email (optional), the WordPress Importer plugin (Tools › Import, for moving a journal by export), Open-Meteo for historical weather (optional), and USGS stream gauges (optional). Data from external services must be saved with the record, and a failed call must never block creating or reading a record.
- Tooling: the `gh` CLI, the mattpocock-skills Claude Code plugin, Node 24 with `@wordpress/scripts` 37 (build, lint, licence check) and `copy-webpack-plugin` (licences into build/) and Vitest 5 with Vite 8 (JavaScript tests), PHP and Composer on the PC (PHPUnit 9.6 with Yoast's PHPUnit Polyfills 4, since WordPress's test library still targets PHPUnit 9; WPCS 3.4; PHPCompatibilityWP 2.1), WP-CLI's `i18n make-pot`, ShellCheck, `WordPress/plugin-check-action` and, later, Playwright in GitHub Actions.

## Gotchas
- **A commit message starting "Fix #N" (or "Fixes", "Closes", "Resolves") closes issue N when pushed to `main`**, even before CI finishes (it closed #43). Name a ticket as "(#N)" instead, and close it by hand once CI is green.
- **Two `gh` accounts.** `bennyp3333` (the repo owner) and `benjamin-subtropic` are both logged in. Only one is active at a time, and gh doesn't switch between them on its own. Before working on issues, run `gh auth status`, then `gh auth switch --user bennyp3333` if needed. A "not found" or permission error usually means the wrong account is active.
- **The release zip's required files are listed in CI** ("Check the zip's contents" in `ci.yml`). Renaming or removing a script entry or block file means updating that list.
- **Plugin Check's page checks are switched off in CI** (`enqueued_scripts_size`, `enqueued_styles_size`, `enqueued_scripts_scope`, `enqueued_styles_scope`, `non_blocking_scripts`). They load a published post of each public post type, and Plugin Check's demo catch has no species or date, so creel keeps it a draft. creel ships front-end scripts and styles since #41 (the catch page's map, loaded only where it draws), so it's now due: run Plugin Check without the action (wp-env, publish a catch with `wp eval`, then `wp plugin check`) so those checks cover catch pages again. Not yet done.
- **Plugin Check fails when WordPress ships a new major version** (`outdated_tested_upto_header` is an error): run the integration tests on it, then bump `Tested up to` in `readme.txt`. The Monday run is meant to catch this.
- **The PHP compatibility check is PHPCompatibility 9.3.5** (the stable line; 10.0 is still alpha in December 2026), which knows nothing newer than about PHP 7.4. CI adds `php -l` over every file on PHP 8.2, which catches PHP 8.3+ syntax but not 8.3+ functions; only the PHP 8.2 test runs catch those. Move to PHPCompatibilityWP 3 once PHPCompatibility 10 is stable.
- **Git Bash rewrites leading-slash arguments** passed to Windows programs (`/tests/...` became `C:/Program Files/Git/tests/...` in a `git sparse-checkout` call). Avoid leading slashes in arguments, or set `MSYS_NO_PATHCONV=1`.
- **The Local site runs the working copy through a junction,** so it also sees `vendor/`, `node_modules/` and `tests/`. They're harmless there, but don't take that site as a check of what the zip ships.
- **Minifying drops bundled packages' copyright notices.** `webpack.config.js` copies each bundled package's licence into `build/licenses/`, so a package added to the bundle must be added to its `BUNDLED` list too, and to the zip's required files in `ci.yml`. It finds the licence beside the package's `package.json`, since a package's `exports` (ExifReader's) can hide `LICENSE` from `require.resolve`.
- **Pieces are sent with a real PUT, not through apiFetch.** apiFetch turns PUT and DELETE into POST with `X-HTTP-Method-Override`, and PHP drops a POST body bigger than `post_max_size` (8 MB by default), while pieces are 16 MB. A web server in front must let 16 MB bodies through (nginx's `client_max_body_size`); the install script will set it.
- **WordPress gives a trashed post's attachments the post's status from before the Trash** (`_wp_trash_meta_status`), so a published catch's photos would stay public after it's trashed. `Catches::status_of_file()` on `get_post_status` makes them trashed too.
- **PHP 8.2 keeps a file's cached size after writing to it** (PHP 8.4 doesn't), so `Uploads` calls `clearstatcache()` after each piece; without it WordPress took a photo sent in one piece for an empty file. CI's Debian 12 run caught it; the PC runs PHP 8.4.
- **The newest PHP deprecates a class constant named `NAMESPACE`,** and the tests turn deprecations into errors, so the class doesn't load. The routes' constant is `REST_NAMESPACE`.
- **WordPress doesn't fill the defaults of properties in a REST list's objects** (uploads/check's `files`), so the route fills them itself.
- **The catch wp-admin makes on Add New is an `auto-draft`,** which `Catches` doesn't derive fields for and WordPress deletes after a week, so `add_file()` makes it a draft once a photo arrives.
- **`bin/install-wp-tests.sh` writes Windows paths with `cygpath -w`** (`C:\...`), since WordPress's `path_is_absolute()` doesn't take `C:/...` as absolute and media tests would write under the wrong folder.
- **The Local site's PHP writes JSON floats with 17 digits** (`12.345678899999999` for 12.3456789), where the PC's CLI PHP writes the shortest form. Both decode to the same number; tests that look for a position's digits should look for a shorter prefix.
- **Plugin skill names carry a prefix.** For example, `/wayfinder` is typed as `/mattpocock-skills:wayfinder`.
- **WordPress's test case unregisters every registered meta key after each test,** so nothing in creel may depend on meta being registered: catch meta is registered only to declare it (ADR 0001), and REST carries it through `register_rest_field()`s. The test case doesn't reset post types or addresses in a plugin's tests, which is why the integration bootstrap runs creel's activation (rules flushed with the catch type known).
- **WordPress's test case gives each test a new `$wp`** without the query vars that registering creel's types added, so `url_to_postid()` (the oEmbed route uses it) can't read a catch's address until a page is requested. `Journal_Test_Case::set_up()` adds them back, as a real request has them. It also drops the sitemaps after each test, so `request_sitemap()` loads them before reading a sitemap's address.
- **A password-protected or Private catch isn't kept private yet** (found 2026-12-13, #78): `Public_View` checks only that a catch is published, and the catch layout has no post-content block, so WordPress never asks for the password and the page shows the notes and an Exact position. The leak check doesn't seed one yet.
- **Page tests need `wp_using_themes` filtered true;** otherwise `template-loader.php` prints nothing. `request_page()` does it.
- **The Site Editor's Reset (WordPress 7.0)** loads the layout with `GET /wp/v2/templates/<id>?source=plugin` and saves that content over the customised copy; it doesn't delete it. The test copies that.
- **A block's preview in the Site Editor has no post,** since the block-renderer route only gets a post ID from a post editor. creel's blocks check `Blocks::is_editor_preview()` and show what goes where.
- **Admin screen tests run outside wp-admin's request,** so a Settings screen test removes the `wp_admin_headers` and `send_frame_options_header` actions from `admin_init` (headers are already sent) and sets `$GLOBALS['pagenow']` and `$GLOBALS['plugin_page']` as `admin.php` would, or `get_admin_page_title()` warns.
- **WordPress newer than 7.0 gives Settings section headings an id** (`<h2 id="wp-settings-section-creel-privacy-702">`). The PC runs 7.0, so a screen test that matches bare markup passes there and fails on CI's newest WordPress (it did on 2026-12-13). Match markup that WordPress prints with a pattern that allows attributes.
- **Feed tests load `feed-rss2.php` themselves** (`request_feed()`), as WordPress's own feed tests do; `go_to()` only sets up the query.
- **`exif_read_data()` names `OffsetTimeOriginal` only from PHP 8.5;** before that it comes back as `UndefinedTag:0x9011`. `File_Facts` reads both, and the same goes for the other offset tags.
- **Imagick isn't installed on the PC,** so the Imagick cases in `Image_Upload_Test` skip there. CI runs them on Debian 12 and 13, which install `php-imagick`.
- **Test images are made up** (`tests/support/Sample_Image.php`), with fake GPS out at sea. Never commit the owner's photos or a real position: the repo is public.
- **Don't hardcode personal data** (locations, equipment, species). Other anglers have to be able to install the plugin as it ships.
