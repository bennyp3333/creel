# creel: Overview
Last verified: 2026-12-14

A map, not documentation: where things are, not how features behave. Keep it under 25 KB. A task edits only its lines: a new file gets one line, a real surprise one gotcha; no feature write-ups or progress notes.

## What it does
creel is an open-source, self-hosted fishing journal built as a WordPress plugin. Each install belongs to one angler, who logs fishing sessions and catches, keeps a gear catalog, maps catches and publishes reports on their own site. It isn't multi-user or social, and needs no outside services.

## Where the truth lives
- **What to build:** the first-release spec, issue #36, which supersedes [`project-plan.md`](../../project-plan.md). It's split into self-contained build tickets, #37 to #77.
- **Words:** [`GLOSSARY.md`](../../GLOSSARY.md). Use its terms, and not the words it says to avoid.
- **Decisions:** [`docs/adr/`](../adr/).
- **Behaviour:** the code and its tests.
- **History:** git, the closed issues and [`CHANGELOG.md`](CHANGELOG.md).
- **[`OVERVIEW-ARCHIVE.md`](OVERVIEW-ARCHIVE.md):** this overview as of 2026-12-14, with a write-up per built ticket (#38 to #50) and the map's decisions (#1 to #35). Frozen: grep it, never add to it.

## Project facts
- **Repo:** GitHub `bennyp3333/creel`, branch `main`. Issues are in GitHub Issues ([`issue-tracker.md`](issue-tracker.md)).
- **License:** GPL-2.0-or-later. The "or later" goes in the plugin and file headers, not in `LICENSE`.
- **Platform:** creel requires WordPress 7.0+ and PHP 8.2+, and supports MariaDB 10.11+ and MySQL 8.0+. Its code must run on PHP 8.2 to 8.4, because the install script supports Debian 12 until June 2028.
- **Dev site:** made with Local (WP Engine), at `http://creel.local` (`%USERPROFILE%\Local Sites\creel`). It runs WordPress 7.2, PHP 8.4, MariaDB 10.11 and nginx.
  - Its `wp-content\plugins\creel` is a junction to this working copy.
  - Its `wp-config.php` defines `CREEL_FFMPEG` as `C:\Program Files\ffmpeg\bin\ffmpeg.exe`, since Local's PHP doesn't see ffmpeg on the PATH.
  - The home server (a Debian LXC from the install script) isn't built yet.
  - No Docker or WSL on the PC; GitHub Actions containers are fine.
- **Nextcloud:** the working copy syncs through Nextcloud, whose ignore list (`%APPDATA%\Nextcloud\sync-exclude.lst`) holds `node_modules/`, `vendor/` and this repo's `build/` path: update it if the working copy moves (read on restart).
- **PC tools:** PHP 8.4 (winget, with a hand-made `php.ini`), Composer 2 and Node 24, all on the user PATH.

## How it fits together
- **Storage** is WordPress-native, with no database tables ([ADR 0001](../adr/0001-wordpress-native-storage.md)).
  - Catches (`creel_catch`) and fishing sessions (`creel_session`) are public post types.
  - Gear (`creel_gear`) is a private post type.
  - Species (`creel_species`) and locations (`creel_location`) are taxonomies.
  - Photos and videos are attachments.
  - Meta keys are `_creel_*`.
- **Each type has its own data layer:** `Catches`, `Sessions`, `Gear`, `Species` and `Locations`. Every read and write goes through it, and nothing else touches its meta.
  - A post type saves in three steps: screens and routes call `declare_changes()`, `wp_insert_post_data` derives the post fields (date, address, title, status), and `save_post_<type>` writes the meta.
  - `get()` returns a read model for editors (`Catch_Fields`, `Session_Fields`, …).
- **Public code reads only through `Public_View`.** It applies the privacy rules (`Privacy_Rules`) and gives `Public_*` read models.
- **Every hook is added in `Plugin::boot()`.** Only the activation hook stays in `creel.php`.
- **wp-admin** uses classic edit screens, with no block editor, and one screen class each. Their scripts are in `src/`, registered in `Assets`.
- **REST: visitors get pages, not data.**
  - `Rest_Lockdown` gives every `creel_` type editors-only controllers.
  - creel's own `creel/v1` routes are for editors.
  - Shop links never reach feeds or REST (`Blocks::may_show_shop_links()`).
- **Public output** is PHP-only blocks (`blocks/<name>/`) placed in Site Editor layouts (`templates/`). A block, or a block attribute, is never renamed or removed once it may be saved in content.
- **The leak check** (`tests/integration/Leak_Check_Test.php`) seeds a journal with every kind of private data and requests every public output.
  - A ticket that adds a public output or a kind of private data extends `seed_journal()` and `public_outputs()`, plus `may_hold` for what an output may show.
  - A new REST route needs no entry: every GET route is crawled.
- **A change to stored data needs a numbered step** in `Upgrades::steps()`. A new kind of data also goes into the upgrade check's loader and checker (`tests/upgrade/`).
- **Tests** sit at two seams:
  - the journal seam: PHP integration tests on `Journal_Test_Case`;
  - unit tests for pure modules: PHP in `tests/unit/`, and JavaScript with Vitest beside the module.

## Structure
```text
creel.php              plugin header, CREEL_FILE/CREEL_DIR, autoloader, activation hook, Plugin::boot()
includes/              PHP classes in the Creel namespace, one per file (autoload.php: Creel\Foo_Bar is class-foo-bar.php)
  class-plugin.php       Plugin::boot(): every add_action/add_filter; release(), the Version in creel.php's header
  class-lifecycle.php, class-starting-content.php   activation: refuses network activation, grants Permissions, seeds Settings,
                         registers types, Upgrades::check(), then Starting_Content::make() (the gear types and the Gear page, made once)
  class-permissions.php  creel's four capabilities for Administrators and Editors; is_editor_of() a type, is_editor()
  class-rest-lockdown.php, class-editors-only-{posts,terms}-controller.php   editors-only REST for every creel_ type; is_answering_rest()
  class-settings.php     Settings › creel (one creel_settings option): units, privacy, the paid link label and disclosure, videos, the data version
  class-admin-notices.php, class-built-files.php   the missing-build/ and classic-theme notices
  -- catches
  class-catches.php      the catch data layer: create/update/publish/get/validate, species, position and cell, media, location,
                         session, gear and carry-over
  class-catch-fields.php, class-catch-gear.php   the editors' read model (never the private note or position) and its gear
  class-catch-edit-screen.php  the edit screen's boxes: Photos & videos, When, Details, Where, Gear, Notes, Private note, Featured
  class-catch-list-screen.php  the catch list: Feature, Quick Edit's title, the session and gear bulk actions, the Session column
  class-catch-rest.php   the catch REST fields and the publish check on REST saves
  class-publish-notice.php, class-local-time.php   the "Saved as a draft" notice; local time and its labels (catches and sessions)
  -- sessions
  class-sessions.php, class-session-fields.php   the session data layer (/sessions/<date>/, grouping catches, times) and read model
  class-session-edit-screen.php, class-session-rest.php   its edit screen (When, Where, Catches, Private note) and REST fields
  -- species
  class-species.php, class-species-fields.php   the species data layer (the duplicate rule, named(), last used) and read model
  class-species-list.php, class-species-routes.php   reads data/species-list.json; the editor routes creel/v1/species
  -- locations
  class-locations.php    the location data layer: level, by_distance(), suggestion(), merge(), the delete guard
  class-public-locations.php  WordPress's own outputs (addresses, feeds, term lists, sitemaps, REST) see only public locations
  class-location-screen.php, class-location-routes.php   Catches › Locations (level, Merge into); the suggest route
  -- gear
  class-gear.php, class-gear-fields.php   the gear data layer (kinds, bait and tackle types, named(), shops(), the delete guard) and read model
  class-shop-link.php    a shop name, its address and the affiliate tick
  class-gear-edit-screen.php, class-gear-list-screen.php   the gear edit screen; the Gear list (filters, Retire)
  class-gear-list.php, class-gear-used.php, class-public-gear.php   what the Gear list and Gear used blocks get from Public_View
  class-gear-html.php    an item's HTML, its shop links and the disclosure
  -- public reading and privacy
  class-public-view.php  the only public read path: catch(), session(), location(), gear_list(), gear_used()
  class-public-catch.php, class-public-session.php   its read models
  class-privacy-rules.php, class-privacy-settings.php, class-cell.php   levels and effective_level() (pure), the settings, the cell grid
                         (pure, ADR 0003)
  class-position.php     a latitude and longitude; distance_to()
  -- uploads and files
  class-media-pipeline.php  every image and video upload on the site: refused or stripped before it's moved, its facts kept as
                         attachment meta; HEIC converted to JPEG, videos rewrapped (Videos); the HEIC and Videos Site Health tests
  class-heic-converter.php  HEIC to JPEG through Imagick, with the EXIF block it held
  class-videos.php, class-ffmpeg.php   videos: refusals, size limit, rewrap, posters (a poster is the video's child); ffmpeg on PATH or CREEL_FFMPEG
  class-web-versions.php  web versions (a WP-Cron job), kept originals (uploads/creel-originals/), videos hidden until ready
  class-video-screens.php  their wp-admin side: Heartbeat, Download original, Remake and Delete kept originals
  class-video-format.php, class-video-quality.php   ffmpeg's report on a clip; a web version's limits and fits() (pure)
  class-image-file.php, class-video-file.php, class-file-facts.php, class-unreadable-image.php   format detection, stripping, facts (pure)
  class-uploads.php, class-upload-routes.php   creel's uploader's server side (16 MB pieces, resume, 24-hour clean-up); creel/v1/uploads
  class-video-routes.php creel/v1/videos/<id>/poster: "Use this frame"
  -- upgrades
  class-upgrades.php     the data version, steps(), background batches (WP-Cron), failure and try_again(), status()
  class-upgrade-step.php, class-catch-upgrade-step.php, class-upgrade-status.php, class-upgrade-notices.php
                         a step's interface, a step through every catch, the status, the wp-admin notice and Site Health test
  class-lock.php         the options-table lock that upgrade batches and web versions take
  -- output
  class-blocks.php, class-layouts.php   register blocks/ and templates/; is_editor_preview(), story_html(), may_show_shop_links()
  class-assets.php       registers build/'s scripts and styles (a new built entry gets its handle here)
  class-units.php, class-plain-text.php   imperial and metric display; notes to safe HTML
blocks/                PHP-only blocks (block.json + render.php, some with style.css): catch-facts, photos-and-videos, notes,
                       session-details, fishing-session, gear-list, gear-used, map
templates/             Site Editor layouts: single-creel_catch.html, single-creel_session.html, taxonomy-creel_location.html
data/species-list.json the species list: built by bin/species-list/, never edited by hand
src/                   JavaScript built by @wordpress/scripts into build/ (entries in package.json's build and start scripts);
                       a screen's script is src/<name>.js, its pure modules in src/<name>/ with *.test.js beside them
  map/                   the shared Leaflet map (base map, pin, Ctrl + scroll and two-finger gestures); catch-map.js draws the Map block
  catch-position.js      the Where box's pin map
  location-picker.js     the Where box's location field and suggestions
  species-picker.js      the Details box's species picker (species-picker/search.js ranks the list; photo import reuses it)
  catch-photos.js        the Photos & videos box, on creel's uploader (uploader/, tested against a fake server; photo import reuses it);
                         catch-photos/cover.js picks the cover tile; catch-photos/web-versions.js reads Heartbeat's word on web versions
  gear-edit.js, gear-picker.js   the gear edit screen (affiliate default); a catch's Gear box (gear-picker/combo-switch.js)
  upgrade-notice.js      keeps the upgrade notice counting through Heartbeat
tests/
  unit/                  PHPUnit without WordPress (composer test), a <Class>_Test.php per pure module
  support/Sample_Image.php  made-up JPEG, PNG, GIF and WebP samples with fake EXIF and GPS out at sea, and iphone_heic(): iphone.heic
                         (a real iPhone HEIC, MIT, no position: iphone.heic.txt) with the sample's EXIF and XMP written over its own
  support/Sample_Video.php  a made-up clip made by ffmpeg, and boxes-only skeletons, with fake GPS, phone tags and rotation
  support/imagick-reads-heic.php  prints what Imagick reads from that HEIC (CI runs it before the integration tests)
  integration/           WordPress's test suite on a real database (composer test:integration), <Area>_<Topic>_Test.php per feature
    bootstrap.php          /%postname%/ addresses, the creel-test-block theme, creel loaded and activated
    Journal_Test_Case.php  the base class and its helpers: forms, pages, feeds, sitemaps, REST, uploads, the catch list, notices
                           (read its method list before writing a new helper)
    Leak_Check_Test.php    the leak check
    fixtures/themes/       a classic and a block theme for the page tests
  upgrade/               the upgrade check: load-sample-journal.php (run at the last release's tag), check-journal.php, router.php
bin/                   install-wp-tests.sh, build-zip.sh (top-level folders and files listed), check-upgrade.sh, species-list/,
                       check-install.sh (the install check: Docker, so CI only)
install/install.sh     the install script: the site in /srv/creel/, `wp` (WP-CLI), CREEL_FFMPEG's ffmpeg wrapper
.github/workflows/ci.yml  lint, unit and integration tests (Debian 12 and 13, Ubuntu, WordPress nightly), the zip and its required
                       files, Plugin Check, the upgrade from the last release (skipped while there's none) and the install check
webpack.config.js      the build, plus each bundled package's licence into build/licenses/ (its BUNDLED list)
composer.json, package.json, .phpcs.xml.dist, phpunit*.xml.dist, vitest.config.mjs, .nvmrc   tools, scripts and settings
readme.txt             WordPress-format readme, shipped (its Stable tag must match the plugin Version)
README.md, LICENSE, project-plan.md, next-steps.md, CLAUDE.md, GLOSSARY.md
docs/agents/           this overview, OVERVIEW-ARCHIVE.md, CHANGELOG.md, issue-tracker.md, triage-labels.md, domain.md
docs/adr/              0001 WordPress-native storage, 0002 front-end toolchain, 0003 cell grid
```
Git ignores `vendor/`, `node_modules/`, `build/`, `languages/*.pot` and `creel.zip`. The translation template and the zip are made only in CI.

Research and prototypes live on unmerged `research/<name>` and `prototype/<name>` branches, linked from their tickets. A checked-out one is at `http://creel.local/wp-content/plugins/creel/prototype/<name>/`.

## Commands
Run these from the repo root after `composer install` and `npm install`.
- **Tests:** `composer test` runs the PHP unit tests. `npm test` runs the JavaScript ones with **Vitest 5**, not Jest.
- **Lint:** `composer lint` (PHPCS; `vendor/bin/phpcbf` fixes) and `npm run lint` (`npx wp-scripts lint-js --fix` fixes).
- **Licences:** `npm run check-licenses`.
- **Build:** `npm run build`, or `npm start` to rebuild while editing.
- **Integration tests:** `composer test:integration`, or add `-- --filter <Test>` for one file.
  - They use the `creel_tests` database on Local's MariaDB (port 10004 while the site runs, user `root`/`root`). Never use `local`: the tests empty their database on every run.
  - Setup, once, in Git Bash: `bin/install-wp-tests.sh creel_tests root root 127.0.0.1:10004 7.0`.
  - Set `WP_CORE_DIR` and `WP_TESTS_DIR` to `C:/...` paths if you move them.
  - With the site stopped, run Local's MariaDB 10.11 binaries (`mariadb-install-db`, `mariadbd`) on a spare port.
- **Species list:** `npm run species-list` rebuilds `data/species-list.json` yearly. Then delete `%TEMP%\creel-species-list` (1 GB).
- **WP-CLI** isn't installed. Run a hash-checked `wp-cli.phar` with `php -d mysqli.default_port=10004 -d mysqli.default_host=127.0.0.1 wp-cli.phar --path="C:/Users/benny/Local Sites/creel/app/public" …`.

## Dependencies
- **Runtime:**
  - WordPress core, including its `wp-i18n` and `wp-api-fetch` scripts (never bundled).
  - Leaflet 1.9.4 and ExifReader 4.58.0, bundled with their licences.
  - OpenStreetMap's tiles (readme.txt's "External services").
- **Planned:** the spec (#36) lists the planned dependencies. Data from an external service is saved with the record, and a failed call never blocks creating or reading one.
- **Build time only:** ITIS's SQLite download and Wikidata's query service, for the species list. A site never contacts them.
- **Tooling:**
  - `gh`, the mattpocock-skills plugin, Node 24 with `@wordpress/scripts` 37 and Vitest 5;
  - PHPUnit 9.6 with Yoast's PHPUnit Polyfills 4, WPCS 3.4 and PHPCompatibilityWP 2.1;
  - in CI: WP-CLI's `i18n make-pot`, ShellCheck and Plugin Check.

## Workflow
- **Pipeline:** the mattpocock-skills pipeline ([`next-steps.md`](../../next-steps.md)). Build tickets are implemented with `/implement`, one per session.
- **Next ticket:** the lowest-numbered open `ready-for-agent` ticket after #36: `gh issue list --state open --label ready-for-agent --search "sort:created-asc"`. Tickets are numbered in dependency order.
- **Commits:** name the ticket as "(#N)". Close the ticket by hand once CI is green. Don't record progress here.

## Gotchas
- **"Fix #N" (or Fixes, Closes, Resolves) in a commit closes issue N on push to `main`,** before CI runs. Write "(#N)".
- **Two `gh` accounts are logged in.** Run `gh auth status`, then `gh auth switch --user bennyp3333` if needed. A "not found" error usually means the wrong account.
- **CI lists the zip's required files** ("Check the zip's contents" in `ci.yml`). A new or renamed built entry or block file goes there. A newly bundled package also goes in `webpack.config.js`'s `BUNDLED` list, because minifying drops its licence notice.
- **Plugin Check's page checks are off in CI** (its demo catch can't be published), and not yet run by hand (wp-env, a published catch, `wp plugin check`).
- **Plugin Check fails when WordPress ships a new major version.** Test on it, then bump `Tested up to` in `readme.txt`.
- **Plugin Check forbids `proc_open()`,** so `Ffmpeg` uses `exec()` with ffmpeg's `-timelimit` (CPU time; none on Windows).
- **The PHP check is PHPCompatibility 9.3.5** (up to about PHP 7.4; CI's PHP 8.2 runs catch the rest). It reads a multi-condition `match` arm then a ternary as a chained ternary: use a helper. Move to PHPCompatibilityWP 3 with PHPCompatibility 10.
- **The newest PHP deprecates a class constant named `NAMESPACE`,** and the tests turn deprecations into errors.
- **Git Bash rewrites leading-slash arguments** to Windows programs: avoid them, or set `MSYS_NO_PATHCONV=1`. `bin/install-wp-tests.sh` writes Windows paths with `cygpath -w`.
- **The Local site sees `vendor/`, `node_modules/` and `tests/` through its junction.** It's no check of what the zip ships.
- **Local's PHP writes JSON floats with 17 digits** (`12.345678899999999`): tests match a shorter prefix.
- **Imagick isn't installed on the PC,** so HEIC cases skip there, as video cases do without ffmpeg (with libx264). CI's Debian runs set `CREEL_TESTS_NEED_HEIC` and `CREEL_TESTS_NEED_FFMPEG`, so they fail instead.
- **Debian 12's ImageMagick 6 reads no HEIC colour profile or XMP** (EXIF only), so a converted iPhone photo loses Display P3. `tests/support/imagick-reads-heic.php` prints what each CI job reads.
- **PHP-FPM often runs with an empty PATH,** so `Ffmpeg::path()` then searches `/usr/local/bin`, `/usr/bin` and `/bin`.
- **Upload pieces use a real PUT, not apiFetch,** which turns PUT into POST, and PHP drops a POST body over `post_max_size`. A proxy in front must allow 16 MB bodies.
- **`exif_read_data()` names `OffsetTimeOriginal` only from PHP 8.5;** before that it's `UndefinedTag:0x9011`. `File_Facts` reads both.
- **CI's integration jobs have no `build/`,** so wp-admin there shows creel's missing-build notice. A notice test looks for its own notice's ID, never for no notices.
- **WordPress newer than the PC's 7.0 escapes differently:** Settings section headings get an `id`, a notice link's `&` is `&#38;`. Match with patterns that allow attributes; decode entities first.
- **WordPress's test case quirks:**
  - It unregisters meta keys after each test, so nothing may depend on meta being registered.
  - It gives each test a new `$wp` without creel's query vars, which `Journal_Test_Case::set_up()` adds back.
  - It drops sitemaps; `request_sitemap()` loads them.
  - It keeps options across test classes; use `activate_fresh_journal()` for a fresh journal.
- **Requests in tests:**
  - Page tests need `wp_using_themes` true (`request_page()` sets it).
  - Feed tests load the feed template themselves (`request_feed()`).
  - Catch-list tests set and restore `REQUEST_URI` and `PHP_SELF` (`catch_list()`).
  - Admin screen tests remove the header actions from `admin_init` and set `pagenow`.
- **`go_to()` lets private query vars through** (`?post_type=creel_gear&p=ID`), where a visitor's request drops them. `Gear::refuse_front_end_addresses()` exists for that.
- **`wp_send_json()` ends PHP outside admin-ajax.** An admin-ajax test filters `wp_doing_ajax` and `wp_die_ajax_handler`.
- **`register_setting()`'s default hides a missing option in wp-admin.** `Settings::seed()` passes `false` to tell a fresh install apart.
- **WordPress doesn't fill defaults of properties in a REST list's objects,** so the route fills them.
- **Activation runs on activate, not on update.** A site with creel from before #49 gets the Gear page once creel is reactivated.
- **A block's Site Editor preview has no post.** Blocks check `Blocks::is_editor_preview()` and show what goes where.
- **The Site Editor's Reset** loads the layout with `?source=plugin` and saves it over the customised copy.
- **A trashed post's attachments keep the post's old status,** so `Catches::status_of_file()` trashes a catch's photos with it.
- **A video is hidden until its web version is ready; a catch's video has no page of its own** (`status_of_file()`). Tests run the job by `run_background_jobs()`. nginx must deny `uploads/creel-originals/`.
- **A video's poster is the video's attachment, not the catch's.** Whatever finds a record's files by `post_parent` (file status, the media route lockdown) looks a level up for posters.
- **The catch made on Add New is an `auto-draft`,** which isn't derived and is deleted after a week. `add_file()` makes it a draft.
- **`Catches::update()` doesn't change a trashed catch,** but returns true anyway. Merging uses `move_to_location()`.
- **WordPress applies `tax_input` before `save_post`.** `Species::refuse_names_in_use()` on `pre_insert_term` guards Quick Edit's species box.
- **Drafts' slugs aren't kept apart,** so a draft session gets no date address until it's published.
- **The location taxonomy is on catches and sessions,** so term lookups return both. `Catches::get()` gives null for a session.
- **A 404 query still says it's a feed.** `Public_Locations` refuses unseen locations in the `request` filter, before the query runs.
- **The Terms Query block skips the `get_terms` filter,** so `Public_Locations` filters `terms_clauses`. It leaves `get => 'all'` lookups and `object_ids` reads alone.
- **`edit-tags.php` fires `load-edit-tags.php` before its capability check,** so the handler checks `manage_terms` and the nonce itself.
- **Locations and gear in use can't be deleted by any route.** Whatever deletes a whole journal must delete its catches first.
- **A datalist offers only options that match the field's text,** so empty the field to see them all.
- **A password-protected or Private catch isn't kept private yet** (#78). Sessions share the gap except for the story.
- **The upgrade check runs the last release's own loader** (at its tag), so the loader keeps working with its release's data layer.
- **Species list build:** Wikidata needs `hint:Query hint:optimizer "None"` and answers 502 right after a heavy query (retried); ITIS's `hierarchy` has no index on TSN; `node:sqlite` needs `--disable-warning=ExperimentalWarning`.
- **Plugin skills carry a prefix:** `/mattpocock-skills:implement`.
- **The repo is public.** Test images and clips are made up (`Sample_Image`, `Sample_Video`), with fake GPS at sea, bar one freely licensed iPhone HEIC with no position. Never commit the owner's photos, a real position or personal data (locations, gear, species).
