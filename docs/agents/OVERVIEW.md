# creel: Overview
Last verified: 2026-12-15

A map, not documentation: where things are, not how features behave. Keep it under 25 KB. A task edits only its lines: a new file gets one line, a real surprise one gotcha; no feature write-ups or progress notes.

## What it does
creel is an open-source, self-hosted fishing journal: a WordPress plugin for one angler, who logs fishing sessions and catches, keeps a gear catalog, maps catches and publishes reports on their own site. Not multi-user or social; no outside services.

## Where the truth lives
- **What to build:** the first-release spec, issue #36, which supersedes [`project-plan.md`](../../project-plan.md), split into self-contained build tickets (#37 to #77).
- **Words:** [`GLOSSARY.md`](../../GLOSSARY.md): its terms, not the words it avoids.
- **Decisions:** [`docs/adr/`](../adr/).
- **Behaviour:** the code and its tests.
- **History:** git, the closed issues and [`CHANGELOG.md`](CHANGELOG.md).
- **[`OVERVIEW-ARCHIVE.md`](OVERVIEW-ARCHIVE.md):** the 2026-12-14 overview, with write-ups of #38 to #50 and the map's decisions (#1 to #35). Frozen: grep it, never add to it.

## Project facts
- **Repo:** GitHub `bennyp3333/creel`, branch `main`. Issues are in GitHub Issues ([`issue-tracker.md`](issue-tracker.md)).
- **License:** GPL-2.0-or-later. The "or later" goes in the plugin and file headers, not in `LICENSE`.
- **Platform:** WordPress 7.0+, PHP 8.2+, MariaDB 10.11+ or MySQL 8.0+. Code must run on PHP 8.2 to 8.4: the install script supports Debian 12 until June 2028.
- **Dev site:** Local (WP Engine) at `http://creel.local` (`%USERPROFILE%\Local Sites\creel`): WordPress 7.2, PHP 8.4, MariaDB 10.11, nginx.
  - Its `wp-content\plugins\creel` is a junction to this working copy (the updater skips it for its `.git`). Its `wp-config.php` sets `CREEL_FFMPEG` (`C:\Program Files\ffmpeg\bin\ffmpeg.exe`): Local's PHP doesn't see the PATH.
  - No home server yet; no Docker or WSL on the PC (Docker checks run in CI).
- **Nextcloud** syncs the working copy. Its ignore list (`%APPDATA%\Nextcloud\sync-exclude.lst`, read on restart) holds `node_modules/`, `vendor/` and this repo's `build/`: update it if the copy moves.
- **PC tools:** PHP 8.4 (winget, with a hand-made `php.ini`), Composer 2 and Node 24, all on the user PATH.

## How it fits together
- **Storage** is WordPress-native, with no database tables (ADR 0001): catches (`creel_catch`) and fishing sessions (`creel_session`) are public post types, gear (`creel_gear`) a private one, species (`creel_species`) and locations (`creel_location`) taxonomies, and photos and videos attachments. Meta keys are `_creel_*`.
- **Each type has its own data layer:** `Catches`, `Sessions`, `Gear`, `Species` and `Locations`. Every read and write goes through it, and nothing else touches its meta.
  - A post type saves in three steps: screens and routes call `declare_changes()`, `wp_insert_post_data` derives the post fields (date, address, title, status), and `save_post_<type>` writes the meta.
  - `get()` returns a read model for editors (`Catch_Fields`, `Session_Fields`, …).
- **Public code reads only through `Public_View`.** It applies the privacy rules (`Privacy_Rules`) and gives `Public_*` read models.
- **Every hook is added in `Plugin::boot()`.** Only the activation hook stays in `creel.php`.
- **wp-admin** uses classic edit screens, with no block editor, and one screen class each.
- **REST: visitors get pages, not data.**
  - creel's own `creel/v1` routes are for editors.
  - Shop links never reach feeds or REST (`Blocks::may_show_shop_links()`).
- **Public output** is PHP-only blocks (`blocks/<name>/`) placed in Site Editor layouts (`templates/`). A block, or a block attribute, is never renamed or removed once it may be saved in content.
- **The leak check** (`tests/integration/Leak_Check_Test.php`) seeds a journal with every kind of private data and requests every public output.
  - A ticket that adds a public output or a kind of private data extends `seed_journal()` and `public_outputs()`, plus `may_hold` for what an output may show.
  - A new REST route needs no entry: every GET route is crawled.
- **A change to stored data needs a numbered step** in `Upgrades::steps()`. A new kind of data also goes into the upgrade check's loader and checker (`tests/upgrade/`).
- **Tests** sit at three seams: the journal (PHP integration tests on `Journal_Test_Case`); pure modules (PHP unit tests, Vitest beside a JS module); and browser tests (Playwright, with each UI ticket's tests and sample data).

## Structure
```text
creel.php              plugin header, CREEL_FILE/CREEL_DIR, autoloader, activation hook, Plugin::boot()
includes/              PHP classes in the Creel namespace, one per file (autoload.php: Creel\Foo_Bar is class-foo-bar.php)
  class-plugin.php       Plugin::boot(), every hook; release(), the Version in creel.php's header
  class-lifecycle.php, class-starting-content.php   activation: refuses network activation, grants Permissions, seeds Settings,
                         registers types, Upgrades::check(), then Starting_Content::make() (gear types, Gear page)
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
  class-species.php, class-species-fields.php   the species data layer (the duplicate rule, named(), last used, merge()) and read model
  class-species-list.php, class-species-routes.php   reads data/species-list.json; the editor routes creel/v1/species
  class-species-screen.php  Catches › Species (Add species, Merge into)
  class-species-visibility.php  as Public_Locations, for species (public once a catch is); merged addresses' redirects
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
  class-public-view.php  the only public read path: catch(), session(), species(), location(), the catch lists, filtered_catches(),
                         gear_list(), gear_used()
  class-public-{catch,session,species}.php   its read models
  class-privacy-rules.php, class-privacy-settings.php, class-cell.php   levels and effective_level() (pure), the settings, the cell grid
                         (pure, ADR 0003)
  class-position.php     a latitude and longitude; distance_to()
  -- uploads and files
  class-media-pipeline.php  every upload refused or stripped before it's moved, its facts kept; HEIC to JPEG, videos
                         rewrapped (Videos); the HEIC and Videos Site Health tests
  class-heic-converter.php  HEIC to JPEG through Imagick, with the EXIF block it held
  class-videos.php, class-ffmpeg.php   videos: refusals, size limit, rewrap, posters (a poster is the video's child); ffmpeg on PATH or CREEL_FFMPEG
  class-web-versions.php  web versions (a WP-Cron job), kept originals (uploads/creel-originals/), videos hidden until ready
  class-video-screens.php  their wp-admin side: Heartbeat, Download original, Remake and Delete kept originals
  class-video-format.php, class-video-quality.php   ffmpeg's report on a clip; a web version's limits and fits() (pure)
  class-image-file.php, class-video-file.php, class-file-facts.php, class-unreadable-image.php   format detection, stripping, facts (pure)
  class-uploads.php, class-upload-routes.php   creel's uploader's server side (16 MB pieces, resume, 24-hour clean-up); creel/v1/uploads
  class-photo-import-screen.php  Catches › Import photos, the page photo-import.js fills
  class-finish-catches-screen.php  Catches › Finish catches (count bubble), on photo import's app
  class-import-routes.php  creel/v1/import/: merge, split, move, delete, a day's sessions, Fill in's prefill
  class-video-routes.php creel/v1/videos/<id>/poster: "Use this frame"
  -- upgrades
  class-upgrades.php     the data version, steps(), background batches (WP-Cron), failure and try_again(), status()
  class-upgrade-step.php, class-catch-upgrade-step.php, class-upgrade-status.php, class-upgrade-notices.php
                         a step's interface, a step through every catch, the status, the wp-admin notice and Site Health test
  class-lock.php         the options-table lock that upgrade batches and web versions take
  class-updater.php      updates from GitHub releases
  -- output
  class-blocks.php, class-layouts.php   register blocks/ and templates/; is_editor_preview(), story_html(), may_show_shop_links()
  class-catch-list-html.php  the Catch list's cards and rows
  class-catch-filters.php  the Catches page's filters: address, matching, sorts (pure); -html.php its form, chips, Load more;
                         class-catches-page.php its request, Map link, year= hook; class-catch-summary/filtered-catches.php
  class-assets.php       registers build/'s scripts and styles (a new built entry gets its handle here)
  class-units.php, class-plain-text.php   imperial and metric display; notes to safe HTML
blocks/                PHP-only blocks (block.json + render.php, some with style.css): catch-facts, photos-and-videos, notes,
                       session-details, fishing-session, gear-list, gear-used, map, species-details, catch-list
templates/             Site Editor layouts: single-creel_{catch,session}.html, taxonomy-creel_{species,location}.html,
                       archive-creel_catch.html (the Catches page, /catches/)
data/species-list.json the species list: built by bin/species-list/, never edited by hand
src/                   JavaScript built by @wordpress/scripts into build/ (entries in package.json's build and start scripts);
                       a screen's script is src/<name>.js, its pure modules in src/<name>/ with *.test.js beside them
  map/                   the shared Leaflet map (base map, pin, Ctrl + scroll and two-finger gestures); catch-map.js draws the Map block
  catch-position.js      the Where box's pin map
  location-picker.js     the Where box's location field and suggestions
  species-picker.js      the Details box's species picker (species-picker/search.js ranks the list; photo import reuses it)
  species-screen.js      Catches › Species: Add species, the photo
  catch-photos.js        the Photos & videos box, on creel's uploader (uploader/, tested against a fake server; photo import reuses it);
                         catch-photos/cover.js picks the cover; catch-photos/web-versions.js reads Heartbeat on web versions
  gear-edit.js, gear-picker.js   the gear edit screen (affiliate default); a catch's Gear box (gear-picker/combo-switch.js)
  upgrade-notice.js      keeps the upgrade notice counting through Heartbeat
  catch-list.js          the Catch list's sidebar (catch-list/: picks, record-picker)
  catch-filters.js       the Catches page on the site: fetches each new address and swaps the list in (catch-filters/address.js)
  photo-import.js        photo import (React); photo-import/: metadata (+ mp4-header), grouping, importer, summary, app,
                         step-bar, groups (fixes; catches follow), sessions, timeline, routes, groups-screen, fill-in*, species-field, finish*
tests/
  unit/                  PHPUnit without WordPress (composer test), a <Class>_Test.php per pure module
  support/Sample_Image.php  made-up JPEG, PNG, GIF and WebP with fake EXIF and GPS at sea; iphone_heic(): a real iPhone HEIC
                         (MIT: iphone.heic.txt; no position) with the sample's EXIF and XMP over its own
  support/Sample_Video.php  a made-up clip made by ffmpeg, and boxes-only skeletons, with fake GPS, phone tags and rotation
  support/imagick-reads-heic.php  prints what Imagick reads from that HEIC (CI runs it before the integration tests)
  integration/           WordPress's test suite on a real database (composer test:integration), <Area>_<Topic>_Test.php per feature
    bootstrap.php          /%postname%/ addresses, the creel-test-block theme, creel loaded and activated
    Journal_Test_Case.php  the base class and its helpers: forms, pages, feeds, sitemaps, REST, uploads, the catch list, notices
                           (check its methods first)
    fixtures/themes/       a classic and a block theme for the page tests
  upgrade/               the upgrade check: load-sample-journal.php, check-journal.php, router.php
  browser/               browser tests (*.spec.js): sample-journal.php (WP-CLI), global-setup.js, fixtures.js (test(), journal, *Samples, press(), open*()), layout.js
bin/                   install-wp-tests.sh, build-zip.sh (lists what ships), set-version.sh, check-upgrade.sh, species-list/,
                       check-install.sh and check-browser.sh (on debian-machine.sh's throwaway Debian machine: Docker, so CI only)
install/install.sh     the install script: the site in /srv/creel/, `wp` (WP-CLI), CREEL_FFMPEG's ffmpeg wrapper
.github/workflows/ci.yml  lint, unit and integration tests (Debian 12 and 13, Ubuntu, WordPress nightly), the zip and its required
                       files, Plugin Check, the upgrade from the last release, the install check, browser tests
.github/workflows/release.yml  Actions › Release (see README), with .github/release-checklist.md
webpack.config.js      the build, plus each bundled package's licence into build/licenses/
composer.json, package.json, .phpcs.xml.dist, phpunit*.xml.dist, vitest.config.mjs, playwright.config.mjs,
                       eslint.config.mjs, .nvmrc   tools, scripts and settings
readme.txt             WordPress-format readme, shipped (its Stable tag must match the plugin Version)
README.md, LICENSE, project-plan.md, next-steps.md, CLAUDE.md, GLOSSARY.md
docs/agents/           this overview, OVERVIEW-ARCHIVE.md, CHANGELOG.md, issue-tracker.md, triage-labels.md, domain.md
docs/adr/              0001 WordPress-native storage, 0002 front-end toolchain, 0003 cell grid
```
Git ignores `vendor/`, `node_modules/`, `build/`, `languages/*.pot`, `creel.zip` and `test-results/`. The translation template and the zip are made only in CI.

Research and prototypes: unmerged `research/<name>` and `prototype/<name>` branches, linked from their tickets.

## Commands
Run these from the repo root after `composer install` and `npm install`.
- **Tests:** `composer test` runs the PHP unit tests, `npm test` the JavaScript ones (**Vitest 5**, not Jest).
- **Lint:** `composer lint` (PHPCS; `vendor/bin/phpcbf` fixes) and `npm run lint` (`npx wp-scripts lint-js --fix` fixes).
- **Licences:** `npm run check-licenses`. **Build:** `npm run build`, or `npm start` (watch).
- **Integration tests:** `composer test:integration` (`-- --filter <Test>` for one), on the `creel_tests` database on Local's MariaDB (port 10004 while the site runs, `root`/`root`). Never `local`: the tests empty their database.
  - Setup, once, in Git Bash: `bin/install-wp-tests.sh creel_tests root root 127.0.0.1:10004 7.0`. Set `WP_CORE_DIR` and `WP_TESTS_DIR` to `C:/...` paths if you move them.
  - With the site stopped, run Local's MariaDB 10.11 binaries (`mariadb-install-db`, `mariadbd`) on a spare port.
- **Browser tests:** `bin/check-browser.sh 13 creel.zip` (CI only).
- **Species list:** `npm run species-list` rebuilds `data/species-list.json` yearly; then delete `%TEMP%\creel-species-list` (1 GB).
- **WP-CLI** isn't installed. Run a hash-checked `wp-cli.phar` with `php -d mysqli.default_port=10004 -d mysqli.default_host=127.0.0.1 wp-cli.phar --path="C:/Users/benny/Local Sites/creel/app/public" …`.

## Dependencies
- **Runtime:**
  - WordPress core, including its `wp-i18n` and `wp-api-fetch` scripts (never bundled).
  - Leaflet 1.9.4 and ExifReader 4.58.0, bundled with their licences.
  - OpenStreetMap's tiles, GitHub's releases (readme.txt's "External services").
- **Planned:** in the spec (#36). An external service's data is saved with the record; a failed call never blocks creating or reading one.
- **Build time only:** ITIS's SQLite download and Wikidata's query service, for the species list. A site never contacts them.
- **Tooling:** `gh`, `@wordpress/scripts` 37; Playwright 1.66 with WordPress's `e2e-test-utils-playwright`; PHPUnit 9.6 with Yoast's PHPUnit Polyfills 4, WPCS 3.4 and PHPCompatibilityWP 2.1; in CI, WP-CLI's `i18n make-pot`, ShellCheck and Plugin Check.

## Workflow
- **Pipeline:** the mattpocock-skills pipeline ([`next-steps.md`](../../next-steps.md)). Build tickets are done with `/mattpocock-skills:implement`, one per session.
- **Next ticket:** the lowest-numbered open `ready-for-agent` one after #36 (`gh issue list --state open --label ready-for-agent --search "sort:created-asc"`); tickets are in dependency order.
- **Commits:** name the ticket "(#N)", never "Fix #N" or "Closes #N": they close it on push, before CI. Close it by hand once CI is green.

## Gotchas
- **Two `gh` accounts are logged in:** "not found" usually means the wrong one (`gh auth status`, `gh auth switch --user bennyp3333`).
- **CI lists the zip's required files** ("Check the zip's contents" in `ci.yml`): add a new or renamed built entry or block file. A newly bundled package also joins `webpack.config.js`'s `BUNDLED` list, as minifying drops its licence notice.
- **Plugin Check:** page checks (need a published catch) are off in CI; it fails on each new WordPress major (test, then bump `Tested up to` in `readme.txt`); it forbids `proc_open()`, so `Ffmpeg` uses `exec()` with `-timelimit`. CI skips `plugin_updater`.
- **PHPCompatibility 9.3.5** checks to about PHP 7.4 and reads a multi-condition `match` arm then a ternary as a chained ternary (use a helper). Move to PHPCompatibilityWP 3 with PHPCompatibility 10.
- **The newest PHP deprecates a class constant named `NAMESPACE`,** and the tests turn deprecations into errors.
- **Git Bash rewrites leading-slash arguments** to Windows programs: avoid them or set `MSYS_NO_PATHCONV=1`.
- **Local's PHP writes 17-digit JSON floats:** tests match a shorter prefix.
- **Git writes CRLF on the PC** (`core.autocrlf`, `git stash` too), which PHPCS and Prettier refuse: strip it (`sed -i 's/\r$//'`) from what you touch, always: Git Bash's grep doesn't see CRs.
- **`year` and `page` are WordPress query vars:** `Catches_Page` drops `year=` on the Catches page and singular pages; Load more uses `pages=`.
- **Imagick isn't on the PC,** so HEIC cases skip there, as video cases do without ffmpeg (with libx264); CI's Debian runs set `CREEL_TESTS_NEED_HEIC` and `CREEL_TESTS_NEED_FFMPEG` to fail instead.
- **Debian 12's ImageMagick 6 reads no HEIC colour profile or XMP,** so a converted iPhone photo loses Display P3.
- **PHP-FPM often runs with an empty PATH,** so `Ffmpeg::path()` then searches `/usr/local/bin`, `/usr/bin` and `/bin`.
- **Upload pieces use a real PUT, not apiFetch,** which turns PUT into POST, whose body PHP drops over `post_max_size`. A proxy in front must allow 16 MB bodies.
- **`exif_read_data()` names `OffsetTimeOriginal` only from PHP 8.5;** before that it's `UndefinedTag:0x9011`. `File_Facts` reads both.
- **CI's integration jobs have no `build/`,** so wp-admin there shows creel's missing-build notice: a notice test looks for its own notice's ID, never for none.
- **WordPress newer than the PC's 7.0 escapes differently** (Settings section headings get an `id`, a notice link's `&` is `&#38;`): match patterns that allow attributes, entities decoded.
- **WordPress's test case** unregisters meta keys after each test, gives each test a `$wp` without creel's query vars (`set_up()` adds them), drops sitemaps (`request_sitemap()` loads them) and keeps options across classes (`activate_fresh_journal()`).
- **Requests in tests** need what WordPress sets for real ones: use `request_page()`, `request_feed()` and `catch_list()`. Admin screen tests remove `admin_init`'s header actions and set `pagenow`.
- **`go_to()` lets private query vars through** (`?post_type=creel_gear&p=ID`), unlike a visitor's request, hence `Gear::refuse_front_end_addresses()`.
- **`wp_send_json()` ends PHP outside admin-ajax.** An admin-ajax test filters `wp_doing_ajax` and `wp_die_ajax_handler`.
- **`register_setting()`'s default hides a missing option;** `Settings::seed()` passes `false` to spot a fresh install.
- **WordPress doesn't fill defaults of properties in a REST list's objects,** so the route fills them.
- **Activation runs on activate, not on update:** a site from before #49 gets the Gear page on reactivation.
- **A block's Site Editor preview has no post.** Blocks check `Blocks::is_editor_preview()` and show what goes where.
- **The Catch list isn't `autoRegister`** (its sidebar would clash): `src/catch-list.js` registers it, on `wp.*` globals (`Assets::ALSO_NEEDS`).
- **The Site Editor's Reset** loads the layout with `?source=plugin` and saves it over the customised copy.
- **A trashed post's attachments keep its old status,** so `Catches::status_of_file()` trashes a catch's photos with it. A file with no parent is public.
- **A video is hidden until its web version is ready; a catch's video has no page of its own** (`status_of_file()`). Tests run the job by `run_background_jobs()`; nginx must deny `uploads/creel-originals/`.
- **A video's poster is the video's attachment, not the catch's.** Whatever finds a record's files by `post_parent` looks a level up for posters.
- **The catch made on Add New is an `auto-draft`,** which isn't derived and is deleted after a week. `add_file()` makes it a draft.
- **`Catches::update()` doesn't change a trashed catch,** but returns true anyway. Merging uses `move_to_location()`.
- **WordPress applies `tax_input` before `save_post`.** `Species::refuse_names_in_use()` on `pre_insert_term` guards Quick Edit's species box.
- **Drafts' slugs aren't kept apart,** so a draft session has no date address until published.
- **The location taxonomy is on catches and sessions,** so term lookups return both. `Catches::get()` gives null for a session.
- **A 404 query still says it's a feed, and the Terms Query block skips the `get_terms` filter,** so `Public_Locations` and `Species_Visibility` refuse unseen terms in the `request` and `terms_clauses` filters, leaving `get => 'all'`, `object_ids` and `EVERY_*` queries alone.
- **`edit-tags.php` fires `load-edit-tags.php` before its capability check,** so the handler checks `manage_terms` and the nonce itself.
- **Species, locations and gear in use can't be deleted by any route.** Whatever deletes a whole journal must delete its catches first.
- **A datalist offers only options matching the field's text.**
- **A password-protected or Private catch isn't kept private yet** (#78). Sessions share the gap except for the story.
- **Browser tests:** Finish catches' run last (Publish all ready publishes every test's ready drafts); all sign in once (two sign-ins at once can drop one); `@phone`/`@pc` tags pick a device.
- **The upgrade check runs the last release's own loader** (at its tag), so the loader keeps working with its release's data layer.
- **Species list build:** Wikidata needs `hint:Query hint:optimizer "None"` and 502s after a heavy query; ITIS's `hierarchy` lacks a TSN index.
- **The repo is public.** Test images and clips are made up (`tests/support/`), bar one freely licensed iPhone HEIC with no position. Never commit the owner's photos, a real position or personal data (locations, gear, species).
