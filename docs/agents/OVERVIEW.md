# creel: Overview
Last verified: 2026-12-19

A map, not documentation: where things are, not how they behave. Under 25 KB; a task edits only its lines (a new file a line, a real surprise a gotcha).

## What it does
creel is an open-source, self-hosted fishing journal: a WordPress plugin for one angler's sessions, catches, gear and catch maps. Not multi-user or social.

## Where the truth lives
- **What to build:** specs #36, #122 (map #86), #191: rounds 1 to 3.
- **Words:** [`GLOSSARY.md`](../../GLOSSARY.md): its terms, not those it avoids.
- **Decisions:** [`docs/adr/`](../adr/).
- **Behaviour and history:** the code, its tests; git, closed issues, [`CHANGELOG.md`](CHANGELOG.md).
- **[`OVERVIEW-ARCHIVE.md`](OVERVIEW-ARCHIVE.md):** the 2026-12-14 overview (#1 to #50). Frozen: grep it.

## Project facts
- **Repo:** GitHub `bennyp3333/creel`, branch `main`; issues: GitHub Issues ([`issue-tracker.md`](issue-tracker.md)).
- **License:** GPL-2.0-or-later. The "or later" goes in the plugin and file headers, not in `LICENSE`.
- **Platform:** WordPress 7.0+, PHP 8.2+, MariaDB 10.11+ or MySQL 8.0+. Code must run on PHP 8.2 to 8.4 (the install script's Debian 12, until June 2028).
- **Dev site:** Local, `http://creel.local` (`%USERPROFILE%\Local Sites\creel`): WordPress 7.2, PHP 8.4, MariaDB 10.11, nginx.
  - Its `wp-content\plugins\creel` is a junction to this working copy (the updater skips `.git` copies); `wp-config.php` sets `CREEL_FFMPEG` (Local's PHP lacks PATH).
- **Nextcloud** syncs the working copy, bar `node_modules/`, `vendor/`, `build/` (`%APPDATA%\Nextcloud\sync-exclude.lst`).
- **PC tools:** PHP 8.4 (winget), Composer 2, Node 24.

## How it fits together
- **Storage** is WordPress-native (ADR 0001): catches and sessions public post types, gear a private one, species and locations taxonomies (`creel_*`), files attachments; meta `_creel_*`, options and transients `creel_*`, the names uninstall deletes.
- **Each type has its own data layer:** `Catches`, `Sessions`, `Gear`, `Species`, `Locations`, `Mentions` for posts, `Likes` (counts only), `First_Published`, `Conditions`. All reads and writes use it; nothing else touches its meta, bar `Record_Files`.
  - A post type saves in three steps through `Declared_Changes`: screens and routes call `declare_changes()`, `wp_insert_post_data` derives post fields (not during an import), `save_post_<type>` writes meta.
  - `get()` returns a read model for editors (`Catch_Fields`, `Session_Fields`, …).
- **Public code reads only through `Public_View`.** It applies the privacy rules (`Privacy_Rules`) and gives `Public_*` read models.
- **Every hook is added in `Plugin::boot()`,** bar `creel.php`'s (de)activation hooks.
- **wp-admin** uses classic edit screens (a class each), bar creel's editors (`replace_editor`).
- **REST: visitors get pages, not data.**
  - `creel/v1` routes are for editors, bar the likes routes; each class says (`EDITORS_ONLY`).
  - Feeds and REST get no shop links, Maps as links (`Output_Context::is_feed_or_rest()`).
- **Public output** is PHP-only blocks (`blocks/<name>/`) in Site Editor layouts (`templates/`) and patterns (`patterns/`). A block or attribute that may be saved in content is never renamed or removed.
- **The leak check** (`tests/integration/Leak_Check_Test.php`) seeds a journal with every kind of private data and requests every public output.
  - A new public output or kind of private data extends `seed_journal()`, `public_outputs()` and `may_hold` (what each may show).
  - A new REST route needs an entry only for its params: every GET route is crawled bare.
- **A change to stored data needs a numbered step** in `Upgrades::steps()`. A new kind of data also joins the upgrade check's loader and checker (`tests/upgrade/`).
- **Tests** sit at three seams: the journal (PHP integration, `Journal_Test_Case`); pure modules (PHP unit, Vitest beside); browser (Playwright).

## Structure
```text
creel.php              plugin header, CREEL_FILE/CREEL_DIR, autoloader, (de)activation hooks, Plugin::boot()
uninstall.php          deleting creel; runs without creel loaded
includes/              PHP classes in the Creel namespace, one per file (autoload.php: Creel\Foo_Bar is class-foo-bar.php)
  class-plugin.php       Plugin::boot(); release(), creel.php's Version
  class-declared-changes.php  the three-step save's hand-off
  class-lifecycle.php, class-starting-content.php   (de)activate, uninstall; once Starting_Content::make()
  class-journal-pages.php  the Catches to Stats pages: as made, patterns, found by block
  class-journal-deletion.php  deleting creel's data (Settings › creel › Data ticked)
  class-journal-{export,import}.php, class-{imported-ids,block-choices}.php   moving a journal: export additions, import fixes
  class-permissions.php  creel's four capabilities for Administrators and Editors; is_editor_of() a type, is_editor()
  class-rest-lockdown.php, class-editors-only-{posts,terms}-controller.php   editors-only REST for every creel_ type
  class-settings{,-screen}.php   the settings (creel_settings) for every reader; Settings › creel, its sanitize, the import notice
  class-admin-notices.php, class-built-files.php   the missing-build/ and classic-theme notices
  -- catches
  class-{catches,gear-carry-over}.php  the catch data layer; carry-over, combo recall
  class-catch-{fields,gear}.php   the editors' read model (never the private note or position) and its gear
  class-{conditions{,-queue},sun-moon,weather{,-source},gauge-source}.php   conditions, corrections, lookups; sun, moon, sky (pure)
  class-record-editor-screen.php  the catch, session and gear editors (Add New, Edit, ?creel_session=), a session warning
  class-list-screens.php  what the lists share
  class-catch-list-screen.php  All Catches
  class-catch-rest.php   the catch REST fields, the publish check on REST saves
  class-publish-notice.php, class-local-time.php   the "Saved as a draft" notice; local time, its labels
  -- sessions
  class-session{s,-fields}.php   the session data layer (/sessions/<date>/, grouping catches, times) and read model
  class-session-{rest,list-screen}.php   its REST fields (the editor's too); All Sessions
  class-{story-files,story-html,long-story}.php  placed files, taking out (pure); galleries, viewer; Long story (pure)
  class-story-media-window.php  the story's Add Media window
  -- species
  class-species{,-fields}.php   the species data layer (duplicates, named(), merge()) and read model
  class-species-{list,routes}.php   reads data/species-list.json; creel/v1/species
  class-size-{estimates,formula}.php  size estimates: formulas, picks, rounding, sums (pure)
  class-species-screen.php  Catches › Species (Add species, Merge into)
  class-species-visibility.php  merged species' redirects; species photos' status
  -- locations
  class-locations.php    the location data layer: level, by_distance(), suggestion(), merge(), the delete guard
  class-public-locations.php  locations in records' terms and lists by location
  class-location-{screen,routes}.php   Catches › Locations (level, Merge into, Gauge); routes: suggest, gauges
  -- gear
  class-gear{,-fields}.php   the gear data layer (kinds, types, named(), shops(), the delete guard) and read model
  class-shop-link.php    a shop name, its address and the affiliate tick
  class-gear-list-screen.php  the Gear list
  class-gear-{list,used,card}.php, class-public-gear.php   what those gear blocks get from Public_View
  class-gear-rest.php    the gear route's fields (the gear editor's), its publish check, retired=
  class-gear-html.php    rows, tiles, Gear page cards, shop chips, disclosure
  -- public reading and privacy
  class-public-view.php  the only public read path: each record, catch lists, filtered_catches(), gear lists, posts
  class-public-{catch,session,species,post,conditions,stats}.php  read models
  class-privacy-{rules,settings}.php, class-cell.php, class-square.php   levels, effective_level(), the settings, cells, squares (pure; ADR 0003)
  class-public-terms.php  unseen locations and species: no address, not in term lists
  class-record-visibility.php  catches, sessions: draft or published, never password or Private; address slugs
  class-position.php     a latitude and longitude; distance_to()
  -- uploads and files
  class-record-files.php  a record's files: add, order, cover, status, deletion
  class-media-pipeline.php  every upload refused or stripped before it's moved; Site Health
  class-heic-converter.php  HEIC to JPEG through Imagick, EXIF kept
  class-videos.php, class-ffmpeg.php   videos: refusals, notices, size limit, rewrap or clean, posters; ffmpeg on PATH, usual bins or CREEL_FFMPEG
  class-video-cleaner.php  without ffmpeg: a clip's position blanked in place, or refused (pure)
  class-web-versions.php  web versions (a WP-Cron job) or played as uploaded, kept originals (uploads/creel-originals/)
  class-video-screens.php  their wp-admin side: Heartbeat, Download original, Remake, Delete originals
  class-video-{format,quality}.php   ffmpeg's report on a clip; a web version's limits and fits() (pure)
  class-{image,video}-file.php, class-file-facts.php, class-unreadable-image.php   format detection, stripping, facts (pure)
  class-upload{s,-routes}.php   creel's uploader's server side (16 MB pieces, resume, clean-up), its route
  class-photo-import-screen.php  Catches › Import photos (photo-import.js)
  class-finish-catches-screen.php  Catches › Finish catches (count bubble), on photo import's app
  class-private-map-screen.php  Catches › Private map, for "see exact positions" only
  class-import-routes.php  creel/v1/import/: merge, split, move, delete, sessions, Fill in's prefill
  class-video-routes.php creel/v1/videos/<id>/poster: "Use this frame" (a time; no ffmpeg: a JPEG)
  -- upgrades
  class-upgrades.php     the data version (creel_data_version), steps(), WP-Cron batches, failure, try_again(), status()
  class-{,catch-}upgrade-step.php, class-upgrade-{status,notices}.php   a step, one through every catch; the status; the notice
  class-lock.php         the options-table lock that upgrade batches and web versions take
  class-updater.php      updates from GitHub releases
  -- output
  class-{blocks,layouts,patterns,page-columns}.php   register blocks/, templates/, patterns/; columns
  class-{look,fact-tiles}.php, class-{,menu-,site-menu-}icons.php  card styles, chips, fact tiles, icon style, ribbon colour, gear rows (blocks/look.css); wp-admin's, the site's menu icons
  class-output-context.php  is_editor_preview(), is_feed_or_rest(), is_editors_only_rest()
  class-feeds.php, class-first-published.php  the main feed, its dates
  class-catch-source.php  a Catch list's or Map's source: which catches, read through Public_View
  class-mentions.php     a post's mentions, worked out on save; posts mentioning a record
  class-like{s,-routes,-allowance}.php  counts; public routes; 30/min/IP
  class-{catch-list,photos,stats}-html.php  Catch list cards, rows; cover, strip, viewer; best fish, graphs
  class-session-list-html.php, class-sessions-page.php   the Session list's cards; the Sessions page's Load more
  class-map-{data,html,picture}.php   a Map's printed cells and newest four; its frame and legend; its editor picture
  class-map-look.php     a map's look: class-map-settings.php's under a block's; class-base-map{,s}.php, class-base-map-filters.php
  class-catch-filters.php  Catches and Map pages' filters: address, matching, sorts (pure); -html.php their forms, chips, Load more;
                         class-catches-page.php its request, year= hook; class-catch-summary/filtered-catches.php
  class-assets.php       registers build/'s scripts and styles (a new built entry gets its handle here)
  class-units.php, class-plain-text.php   imperial and metric display; notes to safe HTML
blocks/                a folder each (block.json, render.php, some a style.css), in Blocks::BLOCKS
templates/             Site Editor layouts: single-creel_{catch,session}.html, taxonomy-creel_{species,location}.html,
                       creel-map-page.html (pages), creel-session-long-story.html
patterns/journal-home.php  the Journal home pattern (read lazily, once a request)
patterns/creel-credit.php  the creel credit pattern, a footer line
data/species-list.json the species list, built by bin/species-list/, never by hand
data/standard-weights.json  size estimates' formulas, by hand from FSA, checked yearly (README)
images/placeholder-poster.jpg  a clip's poster without ffmpeg until the browser draws one (a copy each)
src/                   JavaScript built by @wordpress/scripts into build/ (entries: package.json);
                       a screen's script is src/<name>.js, its pure modules in src/<name>/ with *.test.js beside them
  map/                   the shared Leaflet map (buttons, pin, gestures), look.js base maps, overview.js heat, squares
                         (squares.js merges cells), popup.js a popup's catch; legend.js the legend's (i) button; catch-map.js draws the Map block, map-block.js its sidebar
  map-settings.js        Settings › creel › Maps' preview (preview-look.js: Map_Look in JS)
  private-map.js         the private map's pins in numbered bubbles (Leaflet.markercluster)
  combobox/              the species, location and gear fields' list (React, ARIA; options.js pure)
  species-screen.js      Catches › Species: Add species is Fill in's species field
  upgrade-notice.js      keeps the upgrade notice counting through Heartbeat
  catch-list.js, session-list.js, gear-card.js, stats-block.js   their sidebars (catch-list/: picks, record-picker, sources, card-layout; gear-card/items.js; look/card-settings.js)
  catch-filters.js       Catches and Map pages' filters, a Session list's Load more: fetch and swap in (catch-filters/address.js)
  photo-import.js        photo import (React; uploader/ (poster-frame.js), catch-photos/, location-picker/, species-picker/; its own: poster-dialog.js, combo-line.js, new-session{,-form}.js, conditions{,-box}.js, personal-best.js)
  record-editor.js       the catch (record-editor/, on Fill in), session (session*.js; story-editor.js: wp.editor, wpautop on) and gear editors (gear*.js,
                         affiliate.js), all on photo-import/editor-page.js
  story-media.js         keeps them first through wp.media's own re-sort (Attachments.comparator)
  like.js, gear-folds.js, stats.js, photo-viewer.js, fact-tiles.js, page-columns.js   Like; Gear page folds; Stats' year; big photo, viewer, stories, can't-play line; fact values' fit; columns held
  data-settings.js, look-settings.js, location-screen.js, menu-icons.js   Settings › creel › Data's confirm, Ribbon colour; a location's Gauge field; menus' Icon(s) panels
tests/
  unit/                  PHPUnit without WordPress (composer test), a <Class>_Test.php per pure module
  support/Sample_Image.php  made-up images, fake EXIF and GPS at sea; iphone_heic(): a real MIT iPhone HEIC, no position
  support/Sample_Video.php  made-up clips (ffmpeg; skeletons: tracks, a frame each), fake GPS where cameras hide it
  support/imagick-reads-heic.php  what Imagick reads from that HEIC (CI runs it first)
  integration/           WordPress's test suite on a real database, <Area>_<Topic>_Test.php per feature
    bootstrap.php          /%postname%/ addresses, the creel-test-block theme, creel loaded and activated
    Journal_Test_Case.php, *_Reading.php  base class, helpers: read first
    fixtures/themes/       page tests' themes (the block one's index.html: a bare Post Content)
  upgrade/               the upgrade check: load-sample-journal.php, check-journal.php, router.php
  browser/               tests (*.spec.js): sample-journal.php (WP-CLI), global-setup.js, fixtures.js (test(), journal, press(), ffmpeg…), layout.js;
                         map-look.spec.js: screenshots over saved tiles (tiles/)
  live/                  tiles, Open-Meteo, USGS (composer test:live; Mondays in CI)
bin/                   install-wp-tests.sh (+ WordPress Importer), build-zip.sh (lists what ships), set-version.sh, check-upgrade.sh, species-list/,
                       check-install.sh and check-browser.sh (debian-machine.sh's throwaway Debian, in Docker),
                       check-quick.sh (.githooks/pre-push), wsl-setup.sh, wsl-check.sh
install/install.sh     the install script (/srv/creel/): `wp`, CREEL_FFMPEG's ffmpeg, nginx per way in, certbot, fail2ban (in nginx), unattended-upgrades, nightly dumps
.github/workflows/ci.yml  lint, unit, integration tests (Debian 12, 13, Ubuntu, WP nightly), the zip, Plugin Check, upgrade, install, browser
.github/workflows/release.yml  Actions › Release (README), .github/release-checklist.md
.github/workflows/update-screenshots.yml  Actions › Update screenshots: retakes, commits
webpack.config.js      the build, plus each bundled package's licence into build/licenses/
composer.json, package.json, .phpcs.xml.dist, phpunit*.xml.dist, *.config.mjs, .nvmrc   tools and settings
readme.txt             shipped; Stable tag = plugin Version
README.md (shots: docs/screenshots/), .github/FUNDING.yml, LICENSE, next-steps.md, CLAUDE.md, GLOSSARY.md
docs/agents/           this overview, its archive, CHANGELOG.md, {issue-tracker,triage-labels,domain}.md
docs/adr/              0001 WordPress-native storage, 0002 front-end toolchain, 0003 cell grid
research/, prototype/  unmerged branches, linked from tickets
```

## Commands
From the repo root, after `composer install` and `npm install`.
- **Tests:** `composer test` (PHP unit), `npm test` (**Vitest 5**, not Jest).
- **Lint:** `composer lint` (PHPCS; `vendor/bin/phpcbf` fixes) and `npm run lint` (`npx wp-scripts lint-js --fix` fixes).
- **Licences:** `npm run check-licenses`. **Build:** `npm run build`, `npm start` (watch).
- **Integration tests:** `composer test:integration` (`-- --filter 'A|B'` from Git Bash), on Local's MariaDB's `creel_tests` (port 10004 while the site runs, `root`/`root`). Never `local`: the tests empty it.
  - Setup, once, in Git Bash: `bin/install-wp-tests.sh creel_tests root root 127.0.0.1:10004 7.0`. Moved? Set `WP_CORE_DIR`, `WP_TESTS_DIR` to `C:/...` paths.
  - Site stopped: run Local's MariaDB 10.11 (`mariadb-install-db`, `mariadbd`) on a spare port.
- **Quick checks:** `bin/check-quick.sh` (CI's PHP and JS jobs; pre-push via `core.hooksPath .githooks`). **Docker's:** `bin/wsl-check.sh browser [args]|install|integration` (WSL).
- **Species list:** `npm run species-list` yearly, then delete `%TEMP%\creel-species-list` (1 GB).
- **WP-CLI** isn't installed: run a hash-checked `wp-cli.phar` as `php -d mysqli.default_port=10004 -d mysqli.default_host=127.0.0.1 wp-cli.phar --path="C:/Users/benny/Local Sites/creel/app/public" …`.

## Dependencies
- **Runtime:**
  - WordPress core, with its `wp-i18n` and `wp-api-fetch` scripts (never bundled).
  - Leaflet, Leaflet.heat (+ simpleheat), Leaflet.markercluster and ExifReader, bundled.
  - Map tiles (OpenStreetMap, OpenTopoMap, USGS), USGS gauges, GitHub's releases, Open-Meteo (readme.txt's "External services").
- **Planned:** in the specs. Outside data is kept with its record; no failed call blocks one.
- **Build time only:** ITIS's SQLite download and Wikidata's queries, for the species list; sites never reach them.
- **Tooling:** `gh`, `package.json`'s, `composer.json`'s (PHPUnit 9.6, Playwright); CI adds `wp i18n make-pot`, ShellCheck, Plugin Check.

## Workflow
- **Pipeline:** mattpocock-skills ([`next-steps.md`](../../next-steps.md)); `/dispatch <spec>` builds all, `/mattpocock-skills:implement` one.
- **Next ticket:** in dependency order, the lowest-numbered open `ready-for-agent` one.
- **Commits:** name the ticket "(#N)", never "Fix #N" or "Closes #N" (they close on push); close it on green CI.

## Gotchas
- **Two `gh` accounts:** "not found" often means the wrong one (`gh auth switch --user bennyp3333`).
- **CI lists the zip's required files** (`ci.yml`): add each new built entry, block, layout; a new top file or folder joins `bin/build-zip.sh`. A bundled package joins `webpack.config.js`'s `BUNDLED` (minifying drops licences), or `licenses/` if it has none.
- **Plugin Check:** CI skips page checks (no published catch), `plugin_updater`; each WordPress major fails it (bump `readme.txt`'s `Tested up to`); no `proc_open()`, so `Ffmpeg` uses `exec()` with `-timelimit`.
- **PHPCompatibility 9.3.5** misreads a multi-condition `match` arm then a ternary as chained (wrap it in parentheses).
- **Newest PHP deprecates a constant named `NAMESPACE`, and `getConstant()` of a missing one;** tests make deprecations errors.
- **Git Bash rewrites leading-slash arguments** for Windows programs (or set `MSYS_NO_PATHCONV=1`).
- **Local's PHP writes 17-digit JSON floats:** tests match a shorter prefix.
- **`@wordpress/scripts` builds an imported `style.css` as `style-<entry>.css`:** name it otherwise.
- **`year` and `page` are WordPress query vars:** `Catches_Page` drops `year=` on singular pages; Load more uses `pages=`.
- **Imagick isn't on the PC,** so HEIC cases skip there, as video cases do without ffmpeg; CI's Debian runs set `CREEL_TESTS_NEED_{HEIC,FFMPEG}` to fail instead.
- **Upload pieces are XHR PUTs** (PHP drops apiFetch's POST over `post_max_size`; fetch has no progress); proxies must allow 16 MB.
- **CI certifies with Pebble via `/etc/letsencrypt/cli.ini`,** not a script switch.
- **CI's integration jobs have no `build/`** (the build notice shows): a notice test looks for its notice's ID, never for none.
- **WordPress newer than the PC's 7.0 escapes differently** (heading `id`s, `&#38;`): match allowing attributes, entities decoded.
- **WordPress's test case** unregisters meta keys after a test, drops creel's query vars (`set_up()` re-adds) and sitemaps (`request_sitemap()`), deletes posts (not options) across classes: page tests call `activate_fresh_journal()`.
- **Requests in tests** need what real ones set: `request_page()`, `request_feed()`, `catch_list()`; admin screen tests drop `admin_init`'s header actions, set `pagenow`.
- **`go_to()` lets private query vars through,** unlike a visitor's request, hence `Gear::refuse_front_end_addresses()`.
- **`wp_send_json()` ends PHP outside admin-ajax:** use `admin_ajax()`.
- **WordPress's defaults hide gaps:** `register_setting()`'s a missing option (`Settings::seed()` passes `false`); a REST list's objects get none (the route fills them).
- **Activation runs on activate, not update:** older sites get new pages on reactivating; an update's first load rebuilds addresses (`Lifecycle`).
- **A rewrite build keeps permastructs' rules in `extra_rules_top` for the request,** so `deactivate()` deletes `rewrite_rules`.
- **A block's Site Editor preview has no post:** blocks show what goes where (`Output_Context::is_editor_preview()`).
- **The Catch list, Session list, Gear card, Map and Stats blocks aren't `autoRegister`** (theirs clash or can't hide): their `src/` scripts register them on `wp.*` globals (`Assets::ALSO_NEEDS`).
- **A Site Editor copy of a layout hides creel's changes to it;** Reset loads `?source=plugin`.
- **A trashed post's files keep its old status;** `Record_Files::status_of_file()` trashes them. A file with no parent is public.
- **A video is hidden until its web version is ready, and has no page of its own** (`status_of_file()`). Tests run it by `run_background_jobs()`; nginx denies `uploads/creel-originals/`. Without ffmpeg it plays as uploaded at once (`without_ffmpeg()`).
- **A poster is its video's attachment,** a level down (`Record_Files::record_of()`); Media Library lists hide it (`Videos::hide_posters()`).
- **A session's `get_post_thumbnail_id()` is its cover after fallbacks** (`Public_View`); `Sessions::get()->cover` is as picked.
- **Add New's catch is an `auto-draft`** (not derived, deleted in a week); `Record_Files::add()` drafts it.
- **`Catches::update()` doesn't change a trashed catch,** but returns true. Merging uses `move_to_location()`.
- **WordPress applies `tax_input` before `save_post`.** `Species::refuse_names_in_use()` on `pre_insert_term` guards names WP-CLI's `tax_input` gives.
- **WordPress's export declares functions as it runs:** `Moving_*` tests run one a process (`WP_TESTS_SKIP_INSTALL`).
- **In wp-admin, `creel_settings` writes pass the form's sanitize:** creel's own use `Settings::write()`.
- **Drafts' slugs aren't kept apart:** a draft gets only a free address.
- **The location taxonomy is on catches and sessions,** so term lookups return both. `Catches::get()` gives null for a session.
- **A 404 query still says it's a feed, and the Terms Query block skips `get_terms`,** so `Public_Terms` hooks `request` and `terms_clauses`.
- **`edit-tags.php` fires `load-edit-tags.php` before its capability check,** so the handler checks `manage_terms` and the nonce itself.
- **Species, locations and gear in use can't be deleted by any route.** Whatever deletes a whole journal must delete its catches first.
- **Browser tests:** Finish catches' (Publish all ready) and filters-offered's (filter off) run last; all sign in once (two at once can drop one); `@phone`/`@pc` or `testIgnore` pick a device.
- **The upgrade check runs the last release's own loader** (at its tag), so it keeps to that release's data layer.
- **The repo is public.** Test images and clips are made up (`tests/support/`), bar one MIT HEIC and credited lake tiles (`tests/browser/tiles/`). Never commit the owner's photos, a real position or personal data (locations, gear, species).
