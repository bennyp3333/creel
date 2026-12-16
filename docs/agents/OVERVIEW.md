# creel: Overview
Last verified: 2026-12-15

A map, not documentation: where things are, not how features behave. Under 25 KB; a task edits only its lines (a new file one line, a real surprise one gotcha).

## What it does
creel is an open-source, self-hosted fishing journal: a WordPress plugin for one angler, who logs fishing sessions and catches, keeps a gear catalog and maps catches on their own site. Not multi-user or social.

## Where the truth lives
- **What to build:** issue #36, the first-release spec (it supersedes [`project-plan.md`](../../project-plan.md)), split into build tickets #37 to #77.
- **Words:** [`GLOSSARY.md`](../../GLOSSARY.md): its terms, not the words it avoids.
- **Decisions:** [`docs/adr/`](../adr/).
- **Behaviour:** the code and its tests.
- **History:** git, the closed issues and [`CHANGELOG.md`](CHANGELOG.md).
- **[`OVERVIEW-ARCHIVE.md`](OVERVIEW-ARCHIVE.md):** the 2026-12-14 overview (#38 to #50 write-ups, #1 to #35 decisions). Frozen: grep it.

## Project facts
- **Repo:** GitHub `bennyp3333/creel`, branch `main`. Issues are in GitHub Issues ([`issue-tracker.md`](issue-tracker.md)).
- **License:** GPL-2.0-or-later. The "or later" goes in the plugin and file headers, not in `LICENSE`.
- **Platform:** WordPress 7.0+, PHP 8.2+, MariaDB 10.11+ or MySQL 8.0+. Code must run on PHP 8.2 to 8.4: the install script supports Debian 12 until June 2028.
- **Dev site:** Local (WP Engine) at `http://creel.local` (`%USERPROFILE%\Local Sites\creel`): WordPress 7.2, PHP 8.4, MariaDB 10.11, nginx.
  - Its `wp-content\plugins\creel` is a junction to this working copy (the updater skips it: `.git`); its `wp-config.php` sets `CREEL_FFMPEG` (Local's PHP doesn't see the PATH).
  - No home server yet; no Docker or WSL on the PC (Docker checks run in CI).
- **Nextcloud** syncs the working copy; its ignore list (`%APPDATA%\Nextcloud\sync-exclude.lst`, read on restart) holds `node_modules/`, `vendor/`, `build/`.
- **PC tools:** PHP 8.4 (winget, with a hand-made `php.ini`), Composer 2 and Node 24, all on the user PATH.

## How it fits together
- **Storage** is WordPress-native, no database tables (ADR 0001): catches and fishing sessions are public post types, gear a private one, species and locations taxonomies (all `creel_*`), photos and videos attachments. Meta keys are `_creel_*`.
- **Each type has its own data layer:** `Catches`, `Sessions`, `Gear`, `Species` and `Locations`. Every read and write goes through it, and nothing else touches its meta.
  - A post type saves in three steps: screens and routes call `declare_changes()`, `wp_insert_post_data` derives the post fields, and `save_post_<type>` writes the meta.
  - `get()` returns a read model for editors (`Catch_Fields`, `Session_Fields`, …).
- **Public code reads only through `Public_View`.** It applies the privacy rules (`Privacy_Rules`) and gives `Public_*` read models.
- **Every hook is added in `Plugin::boot()`,** bar the activation hook in `creel.php`.
- **wp-admin** uses classic edit screens (no block editor), one screen class each.
- **REST: visitors get pages, not data.**
  - creel's own `creel/v1` routes are for editors.
  - Shop links never reach feeds or REST (`Blocks::may_show_shop_links()`).
- **Public output** is PHP-only blocks (`blocks/<name>/`) placed in Site Editor layouts (`templates/`) and patterns (`patterns/`). A block, or a block attribute, is never renamed or removed once it may be saved in content.
- **The leak check** (`tests/integration/Leak_Check_Test.php`) seeds a journal with every kind of private data and requests every public output.
  - A ticket that adds a public output or a kind of private data extends `seed_journal()` and `public_outputs()`, plus `may_hold` for what an output may show.
  - A new REST route needs no entry: every GET route is crawled.
- **A change to stored data needs a numbered step** in `Upgrades::steps()`. A new kind of data also goes into the upgrade check's loader and checker (`tests/upgrade/`).
- **Tests** sit at three seams: the journal (PHP integration tests on `Journal_Test_Case`); pure modules (PHP unit tests, Vitest beside a JS module); browser tests (Playwright).

## Structure
```text
creel.php              plugin header, CREEL_FILE/CREEL_DIR, autoloader, activation hook, Plugin::boot()
includes/              PHP classes in the Creel namespace, one per file (autoload.php: Creel\Foo_Bar is class-foo-bar.php)
  class-plugin.php       Plugin::boot(), every hook; release(), creel.php's Version
  class-lifecycle.php, class-starting-content.php   activation: Permissions, Settings, types, Upgrades::check(), and once
                         Starting_Content::make() (gear types, the Gear and Map pages); no network activation
  class-permissions.php  creel's four capabilities for Administrators and Editors; is_editor_of() a type, is_editor()
  class-rest-lockdown.php, class-editors-only-{posts,terms}-controller.php   editors-only REST for every creel_ type; is_answering_rest()
  class-settings.php     Settings › creel (one creel_settings option): units, privacy, paid links, videos, maps, the data version
  class-admin-notices.php, class-built-files.php   the missing-build/ and classic-theme notices
  -- catches
  class-catches.php      the catch data layer: saving, publishing, reading and checking a catch and all it holds; carry-over
  class-catch-fields.php, class-catch-gear.php   the editors' read model (never the private note or position) and its gear
  class-catch-edit-screen.php  the edit screen and its boxes
  class-catch-list-screen.php  wp-admin's catch list: Feature, Quick Edit, bulk actions, the Session column
  class-catch-rest.php   the catch REST fields and the publish check on REST saves
  class-publish-notice.php, class-local-time.php   the "Saved as a draft" notice; local time and its labels
  -- sessions
  class-sessions.php, class-session-fields.php   the session data layer (/sessions/<date>/, grouping catches, times) and read model
  class-session-edit-screen.php, class-session-rest.php   its edit screen and REST fields
  class-story-files.php  a story's placed photos and videos; taking one out (pure)
  class-story-media-window.php  the story's Add Media window, the session's and catches' files first
  -- species
  class-species{,-fields}.php   the species data layer (duplicates, named(), merge()) and read model
  class-species-list.php, class-species-routes.php   reads data/species-list.json; the editor routes creel/v1/species
  class-species-screen.php  Catches › Species (Add species, Merge into)
  class-species-visibility.php  as Public_Locations, for species (public once a catch is); merged addresses' redirects
  -- locations
  class-locations.php    the location data layer: level, by_distance(), suggestion(), merge(), the delete guard
  class-public-locations.php  WordPress's own outputs (addresses, feeds, term lists, sitemaps, REST) see only public locations
  class-location-screen.php, class-location-routes.php   Catches › Locations (level, Merge into); the suggest route
  -- gear
  class-gear{,-fields}.php   the gear data layer (kinds, types, named(), shops(), the delete guard) and read model
  class-shop-link.php    a shop name, its address and the affiliate tick
  class-gear-edit-screen.php, class-gear-list-screen.php   the gear edit screen; the Gear list (filters, Retire)
  class-gear-list.php, class-gear-used.php, class-public-gear.php   what the Gear list and Gear used blocks get from Public_View
  class-gear-html.php    an item's HTML, its shop links and the disclosure
  -- public reading and privacy
  class-public-view.php  the only public read path: each record, the catch lists, filtered_catches(), the gear lists
  class-public-{catch,session,species}.php   its read models
  class-privacy-rules.php, class-privacy-settings.php, class-cell.php, class-square.php   levels, effective_level(), the settings, cells, map squares (pure but the settings; ADR 0003)
  class-position.php     a latitude and longitude; distance_to()
  -- uploads and files
  class-media-pipeline.php  every upload refused or stripped before it's moved; HEIC to JPEG, videos rewrapped; Site Health
  class-heic-converter.php  HEIC to JPEG through Imagick, with the EXIF block it held
  class-videos.php, class-ffmpeg.php   videos: refusals, size limit, rewrap, posters; ffmpeg on PATH or CREEL_FFMPEG
  class-web-versions.php  web versions (a WP-Cron job), kept originals (uploads/creel-originals/)
  class-video-screens.php  their wp-admin side: Heartbeat, Download original, Remake and Delete kept originals
  class-video-format.php, class-video-quality.php   ffmpeg's report on a clip; a web version's limits and fits() (pure)
  class-{image,video}-file.php, class-file-facts.php, class-unreadable-image.php   format detection, stripping, facts (pure)
  class-uploads.php, class-upload-routes.php   creel's uploader's server side (16 MB pieces, resume, clean-up), its route
  class-photo-import-screen.php  Catches › Import photos, the page photo-import.js fills
  class-finish-catches-screen.php  Catches › Finish catches (count bubble), on photo import's app
  class-private-map-screen.php  Catches › Private map, for "see exact positions" only
  class-import-routes.php  creel/v1/import/: merge, split, move, delete, a day's sessions, Fill in's prefill
  class-video-routes.php creel/v1/videos/<id>/poster: "Use this frame"
  -- upgrades
  class-upgrades.php     the data version, steps(), background batches (WP-Cron), failure and try_again(), status()
  class-{,catch-}upgrade-step.php, class-upgrade-{status,notices}.php   a step, one through every catch; the status; the notice
  class-lock.php         the options-table lock that upgrade batches and web versions take
  class-updater.php      updates from GitHub releases
  -- output
  class-blocks.php, class-layouts.php, class-patterns.php   register blocks/, templates/, patterns/; is_editor_preview(),
                         story_html(), may_show_shop_links()
  class-catch-source.php  a Catch list's or Map's source: which catches, read through Public_View
  class-catch-list-html.php  the Catch list's cards and rows
  class-session-list-html.php, class-sessions-page.php   the Session list's cards; the Sessions page's Load more
  class-map-{data,html,picture}.php   a Map's printed cells and newest four; its frame and legend; its editor picture
  class-map-look.php     a map's look: class-map-settings.php's under a block's; class-base-map{,s}.php, class-base-map-filters.php
  class-catch-filters.php  the Catches and Map pages' filters: address, matching, sorts (pure); -html.php their forms, chips, Load more;
                         class-catches-page.php its request, the Map page, year= hook; class-catch-summary/filtered-catches.php
  class-assets.php       registers build/'s scripts and styles (a new built entry gets its handle here)
  class-units.php, class-plain-text.php   imperial and metric display; notes to safe HTML
blocks/                PHP-only blocks (block.json + render.php, some with style.css): catch-facts, photos-and-videos, notes,
                       session-details, fishing-session, gear-list, gear-used, map, species-details, catch-list, session-list
templates/             Site Editor layouts: single-creel_{catch,session}.html, taxonomy-creel_{species,location}.html,
                       archive-creel_{catch,session}.html (the Catches page, /catches/; the Sessions page, /sessions/)
patterns/journal-home.php  the Journal home pattern (read lazily, once a request)
data/species-list.json the species list: built by bin/species-list/, never edited by hand
src/                   JavaScript built by @wordpress/scripts into build/ (entries in package.json's build and start scripts);
                       a screen's script is src/<name>.js, its pure modules in src/<name>/ with *.test.js beside them
  map/                   the shared Leaflet map (buttons, pin, gestures), look.js base maps, overview.js heat, squares
                         (squares.js merges cells), popup.js a popup's catch; catch-map.js draws the Map block, map-block.js its sidebar
  map-settings.js        Settings › creel › Maps' preview (preview-look.js: Map_Look in JS)
  private-map.js         the private map's pins in numbered bubbles (Leaflet.markercluster)
  catch-position.js      the Where box's pin map
  location-picker.js     the Where box's location field and suggestions
  species-picker.js      the Details box's species picker (photo import reuses it)
  species-screen.js      Catches › Species: Add species, the photo
  catch-photos.js        the Photos & videos box, on creel's uploader (uploader/; photo import reuses it)
  gear-edit.js, gear-picker.js   the gear edit screen (affiliate default); a catch's Gear box (gear-picker/combo-switch.js)
  upgrade-notice.js      keeps the upgrade notice counting through Heartbeat
  catch-list.js, session-list.js   the Catch and Session lists' sidebars (catch-list/: picks, record-picker, sources)
  catch-filters.js       the Catches and Map pages' filters, a Session list's Load more: fetch and swap in (catch-filters/address.js)
  photo-import.js        photo import (React; photo-import/)
  story-media.js         keeps them first through wp.media's own re-sort (Attachments.comparator)
tests/
  unit/                  PHPUnit without WordPress (composer test), a <Class>_Test.php per pure module
  support/Sample_Image.php  made-up images with fake EXIF and GPS at sea; iphone_heic(): a real, MIT iPhone HEIC with no position
  support/Sample_Video.php  made-up clips (ffmpeg, boxes-only skeletons) with fake GPS
  support/imagick-reads-heic.php  prints what Imagick reads from that HEIC (CI runs it before the integration tests)
  integration/           WordPress's test suite on a real database (composer test:integration), <Area>_<Topic>_Test.php per feature
    bootstrap.php          /%postname%/ addresses, the creel-test-block theme, creel loaded and activated
    Journal_Test_Case.php  the base class and its helpers (check its methods first)
    fixtures/themes/       a classic and a block theme for the page tests
  upgrade/               the upgrade check: load-sample-journal.php, check-journal.php, router.php
  browser/               browser tests (*.spec.js): sample-journal.php (WP-CLI), global-setup.js, fixtures.js (test(), journal, press()…), layout.js;
                         map-look.spec.js: screenshots over saved tiles (tiles/)
  live/                  live tiles' water (composer test:live; Mondays in CI)
bin/                   install-wp-tests.sh, build-zip.sh (lists what ships), set-version.sh, check-upgrade.sh, species-list/,
                       check-install.sh and check-browser.sh (on debian-machine.sh's throwaway Debian machine: Docker, so CI only)
install/install.sh     the install script: the site in /srv/creel/, `wp` (WP-CLI), CREEL_FFMPEG's ffmpeg wrapper
.github/workflows/ci.yml  lint, unit and integration tests (Debian 12 and 13, Ubuntu, WordPress nightly), the zip, Plugin Check,
                       the upgrade from the last release, install and browser checks
.github/workflows/release.yml  Actions › Release (see README), with .github/release-checklist.md
.github/workflows/update-screenshots.yml  Actions › Update screenshots: retakes and commits the screenshots
webpack.config.js      the build, plus each bundled package's licence into build/licenses/
composer.json, package.json, .phpcs.xml.dist, phpunit*.xml.dist, *.config.mjs, .nvmrc   tools, scripts and settings
readme.txt             WordPress-format readme, shipped (its Stable tag matches the plugin Version)
README.md, LICENSE, project-plan.md, next-steps.md, CLAUDE.md, GLOSSARY.md
docs/agents/           this overview, OVERVIEW-ARCHIVE.md, CHANGELOG.md, issue-tracker.md, triage-labels.md, domain.md
docs/adr/              0001 WordPress-native storage, 0002 front-end toolchain, 0003 cell grid
```
Git ignores `vendor/`, `node_modules/`, `build/`, `languages/*.pot`, `creel.zip` and `test-results/` (CI makes the .pot and zip).

Research and prototypes: unmerged `research/<name>` and `prototype/<name>` branches, linked from their tickets.

## Commands
Run these from the repo root after `composer install` and `npm install`.
- **Tests:** `composer test` runs the PHP unit tests, `npm test` the JavaScript ones (**Vitest 5**, not Jest).
- **Lint:** `composer lint` (PHPCS; `vendor/bin/phpcbf` fixes) and `npm run lint` (`npx wp-scripts lint-js --fix` fixes).
- **Licences:** `npm run check-licenses`. **Build:** `npm run build` or `npm start` (watch).
- **Integration tests:** `composer test:integration` (`-- --filter <Test>` for one), on Local's MariaDB's `creel_tests` (port 10004 while the site runs, `root`/`root`). Never `local`: the tests empty it.
  - Setup, once, in Git Bash: `bin/install-wp-tests.sh creel_tests root root 127.0.0.1:10004 7.0`. Set `WP_CORE_DIR` and `WP_TESTS_DIR` to `C:/...` paths if you move them.
  - With the site stopped, run Local's MariaDB 10.11 binaries (`mariadb-install-db`, `mariadbd`) on a spare port.
- **Browser tests:** `bin/check-browser.sh 13 creel.zip` (CI only).
- **Species list:** `npm run species-list` rebuilds `data/species-list.json` yearly (Wikidata 502s after heavy queries); then delete `%TEMP%\creel-species-list` (1 GB).
- **WP-CLI** isn't installed. Run a hash-checked `wp-cli.phar` with `php -d mysqli.default_port=10004 -d mysqli.default_host=127.0.0.1 wp-cli.phar --path="C:/Users/benny/Local Sites/creel/app/public" …`.

## Dependencies
- **Runtime:**
  - WordPress core, including its `wp-i18n` and `wp-api-fetch` scripts (never bundled).
  - Leaflet 1.9.4, Leaflet.heat 1.0.1 (with simpleheat 1.0.0), Leaflet.markercluster 2.0.0 and ExifReader 4.58.0, bundled.
  - Map tiles (OpenStreetMap, OpenTopoMap, USGS), GitHub's releases (readme.txt's "External services").
- **Planned:** in the spec (#36). An outside service's data is saved with the record; a failed call never blocks one.
- **Build time only:** ITIS's SQLite download and Wikidata's query service, for the species list; sites never contact them.
- **Tooling:** `gh`, and what `package.json` and `composer.json` list (PHPUnit 9.6, Playwright); in CI, WP-CLI's `i18n make-pot`, ShellCheck and Plugin Check.

## Workflow
- **Pipeline:** the mattpocock-skills pipeline ([`next-steps.md`](../../next-steps.md)). Build tickets: `/mattpocock-skills:implement`, one per session.
- **Next ticket:** the lowest-numbered open `ready-for-agent` one after #36 (`gh issue list --state open --label ready-for-agent --search "sort:created-asc"`); tickets are in dependency order.
- **Commits:** name the ticket "(#N)", never "Fix #N" or "Closes #N" (they close it on push, before CI). Close it once CI is green.

## Gotchas
- **Two `gh` accounts are logged in:** "not found" usually means the wrong one (`gh auth switch --user bennyp3333`).
- **CI lists the zip's required files** (`ci.yml`): add each new built entry, block or layout file; a new top folder joins `bin/build-zip.sh`. A newly bundled package joins `webpack.config.js`'s `BUNDLED` (minifying drops its licence); one with none gets a copy in `licenses/`.
- **Plugin Check:** CI skips page checks (they need a published catch) and `plugin_updater`; each WordPress major fails it (bump `readme.txt`'s `Tested up to`); no `proc_open()`, so `Ffmpeg` uses `exec()` with `-timelimit`.
- **PHPCompatibility 9.3.5** checks to about PHP 7.4 and reads a multi-condition `match` arm then a ternary as a chained ternary (use a helper).
- **The newest PHP deprecates a class constant named `NAMESPACE`,** and the tests turn deprecations into errors.
- **Git Bash rewrites leading-slash arguments** for Windows programs (or set `MSYS_NO_PATHCONV=1`).
- **Local's PHP writes 17-digit JSON floats:** tests match a shorter prefix.
- **Git writes CRLF on the PC** (`core.autocrlf`, `git stash` too), which PHPCS and Prettier refuse: strip it (`sed -i 's/\r$//'`) from what you touch, always: Git Bash's grep doesn't see CRs.
- **`@wordpress/scripts` builds an imported `style.css` as `style-<entry>.css`:** name it otherwise.
- **`year` and `page` are WordPress query vars:** `Catches_Page` drops `year=` on the Catches page and singular pages; Load more uses `pages=`.
- **Imagick isn't on the PC,** so HEIC cases skip there, as video cases do without ffmpeg (with libx264); CI's Debian runs set `CREEL_TESTS_NEED_{HEIC,FFMPEG}` to fail instead.
- **Debian 12's ImageMagick 6 reads no HEIC colour profile or XMP,** so a converted iPhone photo loses Display P3.
- **PHP-FPM often has an empty PATH,** so `Ffmpeg::path()` also searches usual bin folders.
- **Upload pieces use a real PUT, not apiFetch** (its POST body PHP drops over `post_max_size`); a proxy must allow 16 MB bodies.
- **CI's integration jobs have no `build/`** (creel's missing-build notice shows): a notice test looks for its own notice's ID, never for none.
- **WordPress newer than the PC's 7.0 escapes differently** (heading `id`s, `&#38;`): match patterns allowing attributes, entities decoded.
- **WordPress's test case** unregisters meta keys after each test, drops creel's query vars (`set_up()` adds them) and sitemaps (`request_sitemap()`), keeps options and deletes posts across classes: a test needing the Gear or Map page calls `activate_fresh_journal()`.
- **Requests in tests** need what WordPress sets for real ones: use `request_page()`, `request_feed()`, `catch_list()`. Admin screen tests remove `admin_init`'s header actions, set `pagenow`.
- **`go_to()` lets private query vars through** (`?post_type=creel_gear&p=ID`), unlike a visitor's request, hence `Gear::refuse_front_end_addresses()`.
- **`wp_send_json()` ends PHP outside admin-ajax.** An admin-ajax test filters `wp_doing_ajax` and `wp_die_ajax_handler` (`admin_ajax()`).
- **WordPress's defaults hide gaps:** `register_setting()`'s a missing option (`Settings::seed()` passes `false`); a REST list's objects get none (the route fills them).
- **Activation runs on activate, not on update:** a site from before #49, #65 or #70 gets the Gear or Map page, or /sessions/, on reactivating.
- **A block's Site Editor preview has no post.** Blocks check `Blocks::is_editor_preview()` and show what goes where.
- **The Catch list, Session list and Map blocks aren't `autoRegister`** (their sidebars would clash): their `src/` scripts register them, on `wp.*` globals (`Assets::ALSO_NEEDS`).
- **The Site Editor's Reset** loads the layout with `?source=plugin` and saves it over the customised copy.
- **A trashed post's attachments keep its old status,** so `Catches::status_of_file()` trashes a catch's photos with it. A file with no parent is public.
- **A video is hidden until its web version is ready, and has no page of its own** (`status_of_file()`). Tests run the job by `run_background_jobs()`; nginx must deny `uploads/creel-originals/`.
- **A video's poster is the video's attachment, not the catch's.** Whatever finds a record's files by `post_parent` looks a level up for posters.
- **A session's `get_post_thumbnail_id()` is its cover after the fallbacks** (`Public_View`); `Sessions::get()->cover` is the picked one.
- **The catch made on Add New is an `auto-draft`,** which isn't derived and is deleted after a week. `add_file()` makes it a draft.
- **`Catches::update()` doesn't change a trashed catch,** but returns true anyway. Merging uses `move_to_location()`.
- **WordPress applies `tax_input` before `save_post`.** `Species::refuse_names_in_use()` on `pre_insert_term` guards Quick Edit's species box.
- **Drafts' slugs aren't kept apart,** so a draft session has no date address until published.
- **The location taxonomy is on catches and sessions,** so term lookups return both. `Catches::get()` gives null for a session.
- **A 404 query still says it's a feed, and the Terms Query block skips `get_terms`,** so `Public_Locations` and `Species_Visibility` refuse unseen terms in `request` and `terms_clauses`.
- **`edit-tags.php` fires `load-edit-tags.php` before its capability check,** so the handler checks `manage_terms` and the nonce itself.
- **Species, locations and gear in use can't be deleted by any route.** Whatever deletes a whole journal must delete its catches first.
- **A password-protected or Private catch isn't kept private yet** (#78). Sessions share the gap except for the story.
- **Browser tests:** Finish catches' run last (Publish all ready publishes every test's drafts); all sign in once (two at once can drop one); `@phone`/`@pc` tags or `testIgnore` pick a device.
- **The upgrade check runs the last release's own loader** (at its tag), so the loader keeps working with its release's data layer.
- **The repo is public.** Test images and clips are made up (`tests/support/`), bar one MIT iPhone HEIC with no position and credited lake tiles (`tests/browser/tiles/`). Never commit the owner's photos, a real position or personal data (locations, gear, species).
