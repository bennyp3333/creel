# Media Library: keeping creel's photos and videos organised

Research for [#97](https://github.com/bennyp3333/creel/issues/97). It feeds the grilling [Media Library: how should creel's files be organised?](https://github.com/bennyp3333/creel/issues/98). Researched 2026-12-16 against WordPress 7.2.0 (core links pinned to the `7.2.0` tag of wordpress-develop), the WordPress Importer 0.9.7, the wordpress.org plugin directory (plugin facts as the directory's API gave them that day) and each plugin's released source, the Gutenberg repository, and creel's own code at `ab7f3da` on `main`. Nothing was installed or run on a site. Claims that need a look at the owner's site are under Open questions.

This is research, not a decision. The grilling ticket decides with the owner.

## Answer

**Bottom line.** WordPress's Media Library has no folders. It is one flat list of files, with filters for type, month and "Unattached", plus search. Folders on the server's disk are a different thing: they never show in the Library. So "folders like gear, catches, sessions" can only mean one of three things, and each has a different cost:

1. **Filters in the Library** that pick out creel's files by what they belong to (a catch, a fishing session, a gear item, a species). Core gives the hooks for this. creel already knows which record each file belongs to (the file's parent), so nothing new has to be stored. In the list view, this is PHP only, like the kind and type filters creel already puts on the gear list. The grid view needs JavaScript written against WordPress's older Backbone media code, which has no documented way in.
2. **Virtual folders from a plugin** (FileBird, Real Media Library and others). These add a folder tree beside the Library, kept in the plugin's own database tables or in a taxonomy. Files never move on disk, and removing the plugin leaves the Library as it was. They know nothing of catches or sessions, though. Every file creel uploads lands in "Uncategorized" until the owner drags it into a folder, unless creel is coupled to that one plugin's API.
3. **Real folders on disk**, either through creel's own `upload_dir` filter or a plugin that moves files (Media Library Folders). These change file paths and addresses, which nobody sees in the Library. They are also lost when a journal is moved with the WordPress Importer, because the Importer only keeps `YYYY/MM` folder names.

**What already happens today** (from reading the code; check on the dev site, Open question 5):

- "Organize my uploads into month- and year-based folders" is on by default, and the dev site uses it (its uploads folder has month folders under `2026/`).
- A file uploaded onto a catch or fishing session goes into the folder of that **record's date**, not the upload date, because core's `media_handle_sideload()` uses the parent post's date. A catch's post date is the moment it was caught. On disk, catch photos are already sorted by the year and month of the catch, except the first photo of a new catch from photo import, which goes into the upload month.
- In the Library, though, the "All dates" filter goes by each file's own date, which is **when it was uploaded**. Back-filled catches from photo import therefore all show under the month of the import.

**Recommendation for the grilling** (section 6 has the reasoning):

1. **Don't add custom folders on disk.** Nobody sees them in the Library, they break on a journal move, and core's year/month folders already follow the catch date.
2. **If creel builds anything, build a "creel" filter for the list view** (All files · Catches · Fishing sessions · Gear · Species · Not creel's), worked out from each file's parent, plus a "See these files in the Media Library" link on each record. This is small and PHP only, needs no new stored data and no upgrade step, and follows a pattern creel already has. Possibly also **date each file by its record**, so the Library's own month filter means "month caught" (section 4.2 has the trade-offs).
3. **If the owner wants a folder tree to file things by hand,** that's the owner's choice of plugin, not part of creel. FileBird's free version has unlimited nested virtual folders and can be removed without harm. creel should not integrate with it in the first release.
4. **Watch core.** Gutenberg is prototyping media folders as a hierarchical `wp_media_folder` taxonomy on attachments (issue #79779, a draft PR). If that ships, creel could file its uploads into folders with the plain `wp_set_object_terms()`, which is the conventional route. It isn't in 7.2.

The rest of this file gives the evidence.

---

## Words used here

- **Attachment**: WordPress's record of an uploaded file, a post of type `attachment`. Every photo, video, poster and species photo in creel is one. Kept originals aren't (section 1).
- **Parent** ("Uploaded to" in the Library): the post an attachment belongs to (`post_parent`). For creel's photos and videos, that's their catch or fishing session. A video's poster has the video as its parent.
- **Grid view / list view**: the Media Library's two layouts (Media › Library). The grid is a JavaScript (Backbone) app. The list is a classic PHP table.
- **Media window**: the pop-up for picking files (the "media modal"), used by the story's Add Media button, the gear photo box and the species screen. It is the grid view's code in a dialog.
- **Virtual folder**: a label that groups files in the Library's interface, kept in the database. The file stays where it is on disk, with the same address.
- **Physical folder**: a real directory under `wp-content/uploads`. Moving a file between them changes its address.
- **Taxonomy**: WordPress's built-in way to label posts (like Categories). Taxonomies can be registered for attachments.

## 1. Where creel's files are today

- **Photos and videos** reach WordPress through creel's uploader, which calls `media_handle_sideload( $file, $record )` with the catch or fishing session as the parent ([creel: class-uploads.php][creel-sideload]). Photo import sends each file to its group's catch, or asks for a new draft catch for the first file of a group (`{ new_catch: true }`). The new catch is made only after the file has been stored, so that file has no parent yet when it's saved ([creel: groups.js][creel-import-target], [creel: class-uploads.php][creel-new-catch]).
- **A catch's post date is the moment it was caught,** set from its local date and time whenever it has one ([creel: class-catches.php][creel-catch-date]). A fishing session's post date is its start ([creel: class-sessions.php][creel-session-date]).
- **Posters** are written next to their video's file and saved as attachments whose parent is the video ([creel: class-videos.php][creel-poster]). So a poster's folder is its video's.
- **Gear photos** are the gear item's featured image, through the classic Featured image box ([creel: class-gear.php][creel-gear-thumb]). An upload made from that box is attached to the gear item.
- **Species photos** are picked in a media window on the Species screen ([creel: species-screen.js][creel-species-media]) and marked with `_creel_species_photo` post meta ([creel: class-species.php][creel-species-photo]). They aren't uploaded onto a post, so they normally have no parent.
- **Kept originals** are plain files in `uploads/creel-originals/`, not attachments. They are never in the Library while creel is active ([creel: class-web-versions.php][creel-originals]).
- **creel already filters the media window's query** (`ajax_query_attachments_args`) to put a session's files first in its story's Add Media window ([creel: class-plugin.php][creel-plugin-hooks]). It already adds list filters with `restrict_manage_posts` and `pre_get_posts` on the gear list ([creel: class-gear-list-screen.php][creel-gear-filters]).

## 2. What core WordPress offers

### 2.1 Year- and month-based folders (Settings › Media)

- The setting is the checkbox **"Organize my uploads into month- and year-based folders"**, stored as the `uploads_use_yearmonth_folders` option ([options-media.php][src-options-media]). It is on (`1`) in a new install ([schema.php][src-schema]).
- When it's on, `_wp_upload_dir( $time )` adds `/YYYY/MM` to the uploads path, taken from the `$time` it's given, or from the current time if none is given ([functions.php][src-wp-upload-dir-subdir]).
- **Uploads onto a post use the post's date.** `media_handle_upload()` (core's own upload screens) passes the parent post's `post_date` as `$time`, except for pages ([media.php][src-media-handle-upload]). `media_handle_sideload()` (creel's uploader) uses `$post_data['post_date']` if the caller gives one, then the parent post's date, then the current time ([media.php][src-media-handle-sideload]). Both hand that time to `wp_upload_dir( $time )` ([file.php][src-handle-upload-dir]).
- **The attachment's own date is the upload time.** `media_handle_sideload()` builds the attachment from the file's type, address, parent, title and content, merged with any `$post_data` the caller passes. With no `post_date` in it, the attachment is dated "now" ([media.php][src-media-handle-sideload]).
- **Ticking or unticking the setting moves nothing.** Each attachment stores its path relative to the uploads folder (`_wp_attached_file`, written by `update_attached_file()`), and its address is built from that stored path ([post.php][src-update-attached-file], [post.php][src-attachment-url]). The setting only decides the folder of later uploads.

**For creel:** with the setting on, a photo uploaded onto a dated catch already lands in `uploads/<year caught>/<month caught>/`. A poster follows its video. The exceptions are the first file of a new catch in photo import (the upload month) and species photos (the upload month).

### 2.2 The Library's filters, search and columns

- **Grid view** has a type dropdown ("All media items", Images, Audio, Video, …, "Unattached", "Mine", and "Trash" when media trash is on), a date dropdown ("All dates" and one entry per month) and search ([attachment-filters/all.js][src-js-filter-all], [attachment-filters/date.js][src-js-filter-date], [WordPress.org: Media Library screen][doc-media-library]). Since WordPress 7.1, the grid loads more files as you scroll by default ([WordPress.org: Media Library screen][doc-media-library]).
- **The media window**, opened from a post, also offers "Uploaded to this post" ([attachment-filters/uploaded.js][src-js-filter-uploaded]).
- **List view** has the same type and date dropdowns, then fires `restrict_manage_posts`, the hook for adding more dropdowns, before its Filter button ([class-wp-media-list-table.php][src-media-list-tablenav]). Its "Uploaded to" column shows each file's parent post and date, and can be sorted, which groups each record's files together ([class-wp-media-list-table.php][src-media-list-parent], [WordPress.org: Media Library screen][doc-media-library]).
- **The month lists come from the attachments' own `post_date`,** in both views ([media.php][src-months-grid], [class-wp-list-table.php][src-months-list]). So the "All dates" filter means "uploaded in", not "the catch's date".
- **List view can be narrowed to one parent from the address bar.** `upload.php?mode=list&post_parent=123` should work (read from the code, not tried), because the list passes the whole request (`$_REQUEST`) to its query as extra query variables, and `post_parent` is one of WordPress's private query variables, which extra query variables may set ([class-wp-media-list-table.php][src-media-list-query], [post.php][src-edit-attachments-query], [class-wp.php][src-private-query-vars], [class-wp.php][src-parse-request-private]). Nothing in the interface links there. It's a free "show this catch's files" link creel could add.
- **The grid's query** (`wp_ajax_query_attachments`) accepts only `s`, `order`, `orderby`, `posts_per_page`, `paged`, `post_mime_type`, `post_parent`, `author`, `post__in`, `post__not_in`, `year` and `monthnum`, plus the query variable of any taxonomy registered for attachments. It then passes the query through the `ajax_query_attachments_args` filter ([ajax-actions.php][src-ajax-query-attachments]).
- **Adding a dropdown to the grid** means extending the Backbone views. The browser's toolbar picks its filters from a fixed option ("uploaded" or "all"), and builds `AttachmentFilters.All` or `AttachmentFilters.Uploaded` plus a `DateFilter` ([attachments/browser.js][src-js-browser]). There's no PHP hook or documented JavaScript extension point for a new grid dropdown. A WordPress contributor wrote in October 2026 that the blocker for better media organisation is the "lack of good hooks for adding UI elements to media library" ([Gutenberg #79779][gb-79779]).

### 2.3 Taxonomies on attachments

- Any taxonomy can be registered for `attachment`. Core then lists it with `get_taxonomies_for_attachments()` ([media.php][src-tax-for-attachments]).
- **List view** shows a column for each attachment taxonomy registered with `show_admin_column`, filtered by `manage_taxonomies_for_attachment_columns` ([class-wp-media-list-table.php][src-media-list-tax-columns]).
- **Attachment details** (in the grid and the media window) show each public taxonomy that has `show_ui` as a text box of comma-separated term slugs ([media.php][src-attachment-fields-tax]). There's no checkbox tree.
- **The grid's query accepts the taxonomy's query variable** (section 2.2), but core draws no dropdown for it. Plugins such as Enhanced Media Library and Media Library Assistant add those dropdowns (section 3).
- **Term counts:** by default, a taxonomy registered only for post types counts objects with `_update_post_term_count()` ([taxonomy.php][src-register-taxonomy-count], [taxonomy.php][src-update-term-count]). For attachments, that counts a file only if its parent is published ([taxonomy.php][src-post-term-count-attachments]). So unattached files and files on draft catches aren't counted unless the taxonomy uses `_update_generic_term_count`.

### 2.4 Is core adding folders?

- **Not in 7.2.** The 7.2.0 source registers no folder taxonomy ([taxonomy.php][src-create-initial-taxonomies]). The Roadmap to 7.2 mentions the media inserter's redesign "for sites with large media libraries" and tracking cropped images, but not folders ([Make/Core: Roadmap to 7.2][make-72]).
- **In progress in Gutenberg:** issue #79779, "Media Library: folder/organization support", is open and assigned. It was last updated 2026-12-02 ([Gutenberg #79779][gb-79779]). Its draft prototype PR #86414 registers "a custom `wp_media_folder` taxonomy for attachments" behind an experiment and adds folder browsing to the block editor's media inserter. Its author says the code is unreviewed and "just a prototype" ([Gutenberg PR #86414][gb-86414]). The issue links core Trac ticket #47839, "Extended file management in Media Library". Trac refuses automated reads, so that ticket wasn't opened for this research.
- **What this means:** the direction core is exploring is virtual folders as an attachment taxonomy, not directories on disk. A creel feature built on attachment taxonomies or plain filters would sit well with it. One built on a plugin's private tables wouldn't.

## 3. Folder plugins

Facts from each plugin's wordpress.org page (via the plugin directory's API on 2026-12-16) and its released source.

| Plugin (version) | Active installs | Last updated · tested up to | How folders are stored | Moves files on disk? | Nested folders in the free version? | Licence | Can another plugin assign folders? |
|---|---|---|---|---|---|---|---|
| **FileBird** (6.6.0, Ninja Team) | 200,000+ | 2026-12-09 · 7.2 | Own tables `wp_fbv` (folders) and `wp_fbv_attachment_folder` (file ↔ folder) | No | Yes: "unlimited main folders and subfolders" | GPLv2 or later | REST API with a site API key (`filebird/public/v1/folder/set-attachment`), or its internal PHP classes |
| **Real Media Library Lite** (4.23.16, devowl.io) | 100,000+ | 2026-12-03 · 7.2 | Own tables `wp_realmedialibrary`, `…_posts`, `…_meta` | No (a paid add-on, Real Physical Media, does) | No: subfolders are Pro only | GPLv2 or later | PHP functions such as `wp_rml_create()`, `wp_rml_move()` (marked `@internal`), plus JS and REST APIs |
| **Folders** (3.3.1, Premio) | 90,000+ | 2026-12-10 · 7.2 | A taxonomy (`media_folder` for the Library) | No | Limited: "Upgrade to pro to get unlimited sub-folders" | GPLv3 | Yes, with core's `wp_set_object_terms()`, as it's a taxonomy |
| **Media Library Assistant** (3.46) | 70,000+ | 2026-12-17 · 7.2 | Taxonomies: its own Att. Categories and Att. Tags, or any registered for attachments | No | Categories are hierarchical | GPLv2 or later | Yes, through taxonomies, plus many hooks |
| **Enhanced Media Library** (2.9.4) | 60,000+ | **2024-07-15 · 6.5** | Taxonomies (`media_category` or any other), with filters in the grid | No | Categories are hierarchical | GPLv2 or later | Yes, through taxonomies |
| **Media Library Folders** (8.4.5, Max Foundry) | 10,000+ | 2026-12-09 · 7.2 | Real directories, mirrored as `mgmlp_media_folder` posts and a `mgmlp_folders` table | **Yes** | Yes (they're directories) | GPLv2 or later | None documented on its plugin page |
| **CatFolders** (2.5.8) | 6,000+ | 2026-12-14 · 7.2 | Own tables `catfolders`, `catfolders_posts` | No | No: subfolders are Pro | GPLv2 or later | REST API |

Sources: plugin pages [FileBird][wporg-filebird], [Real Media Library][wporg-rml], [Folders][wporg-folders], [Media Library Assistant][wporg-mla], [Enhanced Media Library][wporg-eml], [Media Library Folders][wporg-mlf], [CatFolders][wporg-catfolders]. Source links are given per claim below.

### 3.1 FileBird

- **Storage:** two custom tables, `{prefix}fbv` (id, name, parent, type, order, created_by) and `{prefix}fbv_attachment_folder` (folder_id, attachment_id) ([source: Install.php][fb-install]). Files and their addresses stay as they are: "Every file permalink/URL remains unchanged", and after uninstalling, "all your files can be found in the default WordPress media library" ([plugin page][wporg-filebird]).
- **Free version:** "unlimited main folders and subfolders" for the Media Library, working "inside the core Media Library, Elementor free version and block editor". Extra sort options, folder colours and tree themes, folders for custom post types and page-builder integrations are Pro ([plugin page][wporg-filebird]).
- **Where new uploads go:** FileBird files an upload into a folder only when the upload request carries its `fbv` parameter. FileBird's own uploader sends it, and it can even be a path such as `0/Catches/2024`, whose missing folders are created ([source: Core.php][fb-add-attachment]). creel's uploader doesn't send it, so creel's files arrive in "Uncategorized".
- **API for other plugins:** six documented REST endpoints under `/wp-json/filebird/public/v1/`: list, read and create folders; list and count a folder's files; and `POST /folder/set-attachment` with `folder` and `ids` ([FileBird docs: APIs][fb-docs-api]). They need a Bearer token equal to a 40-character key stored in the `fbv_rest_api_key` option, which the site's admin generates ([source: PublicApi.php][fb-public-api]). They're made for outside tools. A plugin on the same site would have to fetch that key or call FileBird's internal PHP classes, which have no compatibility promise.

### 3.2 Real Media Library Lite

- **Storage:** tables `{prefix}realmedialibrary` (folders), `{prefix}realmedialibrary_posts` (file ↔ folder, with shortcuts) and `{prefix}realmedialibrary_meta` ([source: Activator.php][rml-activator]). It is "only a virtual folder structure". Physically moving files needs the paid add-on Real Physical Media ([plugin page][wporg-rml]).
- **Free version:** "unlimited main folders", but subfolders are Pro. The PHP docs say `wp_rml_create()` "ignores the `$parent` parameter in Lite version as creating subfolders is no longer supported" ([plugin page][wporg-rml], [source: api/folders.php][rml-api-create]). "Catches › 2024 › 06" can't be built in the free version.
- **API:** global PHP functions (`wp_rml_create()`, `wp_rml_move()`, `wp_attachment_folder()`, …), but each is tagged `@internal` in its docblock ([source: api/folders.php][rml-api-create], [source: api/attachment.php][rml-api-move]).

### 3.3 Folders (Premio)

- **Storage:** an ordinary WordPress taxonomy per content type, registered with `register_taxonomy()` ([source: Init.php][folders-taxonomy]). It's `media_folder` for the Media Library ([source: Menu.php][folders-media-folder]). "It doesn't create actual folders in your server", and URLs don't change ([plugin page][wporg-folders]).
- **Free version:** unlimited folders, with "Upgrade to pro to get unlimited sub-folders" ([plugin page][wporg-folders]).
- **API:** none needed. Since it's a taxonomy, `wp_set_object_terms( $file_id, $folder_term_id, 'media_folder' )` files a file. It can import folders from FileBird, Enhanced Media Library, Real Media Library and others ([plugin page][wporg-folders]).

### 3.4 Media Library Assistant and Enhanced Media Library (taxonomy-based)

- **Media Library Assistant** supports "ALL taxonomies", "including … your custom taxonomies". It adds taxonomy columns and filters to its own Media › Assistant list screen, and taxonomy fields to the grid's Attachment details. "Any custom taxonomy you register with the Attachment post type will appear in the Assistant UI" ([plugin page][wporg-mla]).
- **Enhanced Media Library** adds taxonomy filters to the grid ("Per taxonomy filters") for its own and third-party taxonomies, and says "Deactivation makes no harm to data" ([plugin page][wporg-eml]). Its last update was 2024-07-15, tested up to 6.5, so it isn't being kept up with WordPress 7.

These two matter for one reason: if creel ever labels its files with a taxonomy (section 4.5), they'd offer the owner grid dropdowns for it with no creel JavaScript.

### 3.5 Media Library Folders (moves files)

- **What it does:** it "creates actual folders" in the uploads folder. Moving a file moves it on disk: "Links in post and pages and feature image links are automatically updated when files are moved" ([plugin page][wporg-mlf]). The source updates the attachment's `_wp_attached_file` and runs a SQL `REPLACE` of the old address with the new one across every post's content ([source: media-library-plus.php][mlf-move], [source][mlf-replace]).
- **Limits:** folders can't be renamed or moved, "in order to prevent breaking these links". Moving many files at once can hit PHP's time limit ([plugin page][wporg-mlf]). Inserting from its own folder view is Pro.
- **Storage:** folders are also posts of type `mgmlp_media_folder` with a `{prefix}mgmlp_folders` table ([source: media-library-plus.php][mlf-storage]).

### 3.6 CatFolders

- Own tables `{prefix}catfolders` and `{prefix}catfolders_posts` ([source: Install.php][catfolders-install]). Main folders are unlimited. Subfolders are Pro. It has a REST API "for external plugins" ([plugin page][wporg-catfolders]).

### 3.7 What any folder plugin means for creel

- **None of them knows a file's catch or session.** They file whatever the owner drags. With 600 files and growing, every new upload adds to "Uncategorized" until it's filed by hand.
- **Making creel file its uploads automatically** would tie creel to one plugin's API: FileBird's key-guarded REST API, RML's `@internal` functions, or Folders' taxonomy name. Each would be a plugin-specific code path, needing tests against a third-party plugin that creel's CI doesn't install, and following that plugin's changes for ever.
- **Plugins that move files on disk are a risk for creel's videos.** creel's web-version job checks that the video's file is still where it was before it swaps in the web version. If not, that try fails, and a video that wasn't ready yet is marked failed until the owner remakes it ([creel: class-web-versions.php][creel-replace-check], [the job][creel-replace]). A poster is written into its video's folder at the time it's taken, so a video and its poster can end up apart. None of this is tested with a file-moving plugin.

## 4. What creel could do itself

### 4.1 Its own upload folders (the `upload_dir` filter)

- **How:** the `upload_dir` filter changes the `path`, `url` and `subdir` that `wp_upload_dir()` returns ([developer.wordpress.org: upload_dir][dev-upload-dir], [functions.php][src-wp-upload-dir]). creel would add it just before its `media_handle_sideload()` call and remove it right after, giving for example `uploads/creel/catches/2024/06/`. The filter runs on every `wp_upload_dir()` call, for every plugin, so it must be added only around creel's own uploads ([functions.php][src-wp-upload-dir]).
- **What it changes:** only where files sit on disk, and their addresses. The Library shows exactly what it shows now (section 2.2). The owner's complaint is about the Library, so this doesn't answer it.
- **Moving a journal loses it.** The WordPress Importer puts each imported file in the folder named by the start of its `_wp_attached_file`, but only if that starts with `YYYY/MM`. Otherwise it uses the attachment's date, the upload date ([Importer source: class-wp-import.php][imp-upload-date], [Importer source][imp-upload-dir]). A file stored as `creel/catches/2024/06/x.jpg` would arrive as `2026/12/x.jpg`, unless creel also filtered the Importer's uploads. That's hard: a file can arrive before its parent, whose new ID the Importer only fills in later ([Importer source][imp-orphans]).
- **Other costs:** a second place to decide where files go (beside posters and kept originals); tests; and files uploaded through core's screens (the gear photo box, the species screen) would still follow core's folders unless also filtered. Existing files stay where they are, because the path is stored per file (section 2.1). Nothing breaks if creel is removed, since addresses come from the stored path.
- **Verdict from the evidence:** a lot of care for a change nobody sees, and core already sorts catch files by the catch's year and month (section 2.1).

### 4.2 Dating each file by its record

- **How:** pass `array( 'post_date' => <the record's post date> )` as `media_handle_sideload()`'s fourth argument. Core then uses it for both the folder and the attachment's own date ([media.php][src-media-handle-sideload]).
- **What it changes:** the Library's "All dates" filter and its newest-first order would follow the catch's or session's date. "June 2024" would then show the photos of fish caught in June 2024, even when they were imported in December 2026. The first photo of a new imported catch could also get its catch's date once it's known.
- **Costs:**
  - Attachment details would show the catch date as "Uploaded on", which is then wrong.
  - Files that move to another record (photo import's Groups merge, split and move) or whose catch date is edited would keep their old date, unless creel re-dates them. That means more code wherever files change hands.
  - Existing files need a numbered upgrade step to re-date them, as every change to stored data does in creel ([OVERVIEW: How it fits together][creel-overview]).
  - The story's Add Media window lists files newest first, so session files would sort by session date. It already pins the session's own files first, so the effect is small ([creel: class-story-media-window.php][creel-story-window]).
- **Verdict:** a cheap way to make "within the catches … sorted by year and month" work in core's own interface, at the price of one label being misleading.

### 4.3 A "creel" filter in the list view

- **How:** a dropdown printed on `restrict_manage_posts` and applied on `pre_get_posts` for `upload.php`, the same pattern as the gear list's kind and type filters ([creel: class-gear-list-screen.php][creel-gear-filters], [class-wp-media-list-table.php][src-media-list-tablenav]). The options would be All files · Catches · Fishing sessions · Gear · Species · Not creel's. Each one selects files by their parent's post type (`post_parent__in` with that type's IDs, or a JOIN in `posts_clauses`). Posters, whose parent is a video, go with their video's record. Species photos go by their `_creel_species_photo` meta.
- **What it gives:** combined with core's type and month dropdowns, search and the sortable "Uploaded to" column, the owner can list "catch videos from June". With 4.2 that would be June caught; without it, June uploaded.
- **Costs:** about one class and its tests. It stores nothing, so it needs no upgrade step, no uninstall clean-up and nothing to keep in sync when files move. It's admin-only, so the leak check isn't involved. It shows only in the list view, not the grid or the media window.

### 4.4 The same filter in the grid and the media window

- **How:** the PHP side is easy: the grid's AJAX query goes through `ajax_query_attachments_args`, which creel already hooks ([ajax-actions.php][src-ajax-query-attachments], [creel: class-plugin.php][creel-plugin-hooks]). The dropdown needs JavaScript that extends `wp.media.view.AttachmentsBrowser` or `AttachmentFilters`, Backbone views with no documented extension point (section 2.2). This is how Enhanced Media Library and Media Library Assistant do it.
- **Costs:** code written against WordPress's older media JavaScript, which core is slowly replacing (sections 2.2 and 2.4). It's harder to test (Playwright) and the most likely part to break when core changes the Library. For an owner new to WordPress, this is the most expensive option to keep alive.

### 4.5 A creel taxonomy on files

- **How:** register a hierarchical taxonomy for `attachment` (for example "creel kind": Catches, Fishing sessions, Gear, Species) and set its term whenever creel stores or moves a file.
- **What it gives:** a list-view column (with `show_admin_column`), `upload.php?<query var>=catches` addresses, grid queries by term ([ajax-actions.php][src-ajax-query-attachments]), and dropdowns in the grid from taxonomy plugins such as Media Library Assistant (section 3.4). Core's own grid shows only a slug text box (section 2.3).
- **Costs:** it duplicates what each file's parent already says, so it must be kept in step everywhere files change hands (uploads, photo import's merge, split and move, posters, species photos). It needs an upgrade step to label existing files, clean-up on uninstall, and care to keep it non-public so it makes no public archive pages. Its term counts skip unattached files and files on draft catches unless a generic counter is used (section 2.3).
- **Verdict:** worth it only if core settles on `wp_media_folder`. Then the conventional move is to file creel's uploads into core's folders rather than invent a creel taxonomy.

### 4.6 Links from each record to its files

- **How:** a "See these files in the Media Library" link on each catch, fishing session and gear item, pointing at `upload.php?mode=list&post_parent=<ID>` (section 2.2). It needs no query code at all.
- **Costs:** almost none. It relies on core passing `post_parent` through from the address bar, which isn't documented as a feature. A test would catch a change.

### 4.7 Keeping creel's files out of the Library

- **How:** leave creel's files out of the Library's queries (`pre_get_posts` on `upload.php`, `ajax_query_attachments_args` for the grid), or stop making them attachments.
- **Costs:** the files would vanish from the places that need them: the story's Add Media window ([creel: class-story-media-window.php][creel-story-window]), the gear photo box, the species screen, and the block editor's media picker for posts. ADR 0001 keeps files as attachments ([ADR 0001][creel-adr-0001]). Kept originals are the only files creel already keeps out of the Library, and they're never shown.
- **Verdict:** not a fit. It hides the files the owner is trying to organise.

## 5. Cost of each, for an owner new to WordPress

| Option | Changes what the owner sees in the Library? | Build | Upkeep | Survives moving a journal? | Notes |
|---|---|---|---|---|---|
| Core as is: list view, sort by "Uploaded to", month filter, search | Already there | None | None | Yes | The month is the upload month |
| 4.6 Links from records to their files | Yes, per record | Very small | Very low | Yes | Relies on an address core doesn't document |
| 4.3 creel filter in the list view | Yes, in list view | Small (PHP, like the gear list) | Low: nothing stored | Yes (works from parents) | Doesn't show in the grid or media window |
| 4.2 Date files by their record | Yes: the month filter means "month caught" | Small, plus an upgrade step | Medium: re-date when files move or a date changes | Yes: the Importer keeps each item's `post_date` ([Importer source][imp-post-date]) | "Uploaded on" then shows the catch date |
| 4.4 creel filter in the grid | Yes, everywhere | Medium (Backbone JS) | High: the old media JS, no extension points | Yes | Hardest to test and to keep working |
| 4.5 creel taxonomy | Column; grid only with a taxonomy plugin | Medium | Medium-high: kept in sync, upgrade step, uninstall | Yes: Tools › Export writes each item's terms ([export.php][src-export-terms]) | Better to wait for core's `wp_media_folder` |
| Virtual-folder plugin (e.g. FileBird free) | Yes: a folder tree | None in creel | The owner files each upload by hand | Folders kept in a plugin's own tables (FileBird, Real Media Library, CatFolders) aren't in a Tools › Export file. Taxonomy-based ones (Folders, Media Library Assistant) are, as terms ([export.php][src-export-terms]). FileBird has its own tools to "export, backup, and restore your folder structure" ([FileBird docs][fb-docs-export]) | creel stays independent of it |
| Virtual-folder plugin plus creel integration | Yes, filed automatically | Medium | High: follows a third party's API | As above | Ties creel to one plugin |
| 4.1 creel's own disk folders (`upload_dir`) | No | Small to medium | Medium | No: the Importer falls back to year/month | Answers a question the owner didn't ask |
| Plugin that moves files (Media Library Folders) | Its own folder screen | None in creel | Risky for creel's videos and posters | Not as filed | Changes file addresses |
| 4.7 Files out of the Library | Hides them | Small | Breaks other screens | n/a | Not a fit |

## 6. Recommendation (for the grilling, #98)

The owner maintains creel with Claude's help and is new to WordPress. That favours the options that lean on WordPress's own screens and hooks, store nothing new, and have no third-party dependency:

1. **Leave the files where core puts them.** Keep "Organize my uploads into month- and year-based folders" on. It already sorts catch files by the year and month of the catch. Don't add creel folders on disk (4.1) or use a plugin that moves files (3.5).
2. **First release, if anything: the list-view "creel" filter (4.3) plus links from records (4.6).** Both are small, PHP only, follow patterns creel already has, store nothing and survive a journal move. They answer "folders like gear, catches, sessions" as filters, which is what core itself is moving towards (virtual, not on disk).
3. **Decide whether "by year and month" means caught or uploaded.** If it means caught, dating files by their record (4.2) is the cheapest way to make core's own month filter do it. Its costs are the re-dating code and one misleading "Uploaded on" label. If uploaded, core already does it.
4. **A folder tree is the owner's choice of plugin, not a creel feature.** If the owner wants to drag files into folders by hand, FileBird's free version gives nested folders without touching files on disk, and leaves nothing behind if removed. creel shouldn't integrate with it now (3.7).
5. **Later, not now:** a grid-view filter (4.4) only if the list view turns out not to be enough. Filing into core's folders only if Gutenberg's `wp_media_folder` lands in core (2.4).

## Open questions

These are for the grilling ([#98](https://github.com/bennyp3333/creel/issues/98)) or a quick look on the dev site.

1. **Which view does the owner use?** Grid, list, or mostly the media window in posts and stories? A list-view filter helps only if the owner will switch to the list view.
2. **"Sorted by year and month": the month caught or the month uploaded?** It decides whether 4.2 is worth its costs.
3. **Which kinds does the owner want?** Catches, fishing sessions, gear, species? Should a video's poster be listed with its catch, or kept out of the way? Posters are attachments today and fill the Library beside their videos.
4. **Files that aren't creel's** (images in posts, the site logo): one "Not creel's" option, or no creel filter for them at all?
5. **Check on the dev site** where photo import puts files. From the code, a new catch's first photo should land in the upload month's folder and later photos in the catch month's. Look at the File URL in the Attachment details of a back-filled catch's files.
6. **Is a folder plugin acceptable** as something the owner installs for himself? If so, should the README or the help mention it, or stay silent?
7. **Should the grilling also cover the media window** (the story's Add Media window and the gear photo box)? A list-view filter doesn't reach them, but the story window already pins the session's own files first.

---

## Sources

WordPress core source (wordpress-develop, tag 7.2.0)

- `src-options-media`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/options-media.php#L144-L150>
- `src-schema`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L470>
- `src-wp-upload-dir`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L2446-L2471>
- `src-wp-upload-dir-subdir`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L2597-L2606>
- `src-media-handle-upload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L296-L307>
- `src-media-handle-sideload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L465-L538>
- `src-handle-upload-dir`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L983>
- `src-update-attached-file`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/post.php#L893-L908>
- `src-attachment-url`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/post.php#L7428-L7459>
- `src-js-filter-all`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachment-filters/all.js#L35-L101>
- `src-js-filter-date`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachment-filters/date.js#L20-L35>
- `src-js-filter-uploaded`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachment-filters/uploaded.js#L26-L66>
- `src-js-browser`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachments/browser.js#L177-L270>
- `src-media-list-tablenav`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L231-L245>
- `src-media-list-parent`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L398-L433>
- `src-media-list-tax-columns`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L371-L382>
- `src-months-grid`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L5046-L5056>
- `src-months-list`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-list-table.php#L738-L780>
- `src-media-list-query`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L122>
- `src-edit-attachments-query`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/post.php#L1343-L1438>
- `src-private-query-vars`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp.php#L29>
- `src-parse-request-private`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp.php#L391-L393>
- `src-ajax-query-attachments`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/ajax-actions.php#L3028-L3087>
- `src-tax-for-attachments`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L4230-L4243>
- `src-attachment-fields-tax`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L1496-L1525>
- `src-register-taxonomy-count`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L505-L509>
- `src-update-term-count`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L3760-L3780>
- `src-post-term-count-attachments`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L4335-L4363>
- `src-create-initial-taxonomies`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L25>
- `src-export-terms`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/export.php#L473-L480>

WordPress documentation and project

- `dev-upload-dir`: <https://developer.wordpress.org/reference/hooks/upload_dir/>
- `doc-media-library`: <https://wordpress.org/documentation/article/media-library-screen/> (last updated 2026-12-08)
- `make-72`: <https://make.wordpress.org/core/2026/09/18/roadmap-to-7-2/>
- `gb-79779`: <https://github.com/WordPress/gutenberg/issues/79779> (open; updated 2026-12-02)
- `gb-86414`: <https://github.com/WordPress/gutenberg/pull/86414> (draft; updated 2026-12-03)

WordPress Importer (tag 0.9.7)

- `imp-upload-date`: <https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L938-L953>
- `imp-upload-dir`: <https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L1497>
- `imp-orphans`: <https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L876-L884>
- `imp-post-date`: <https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L899>

Plugin pages (wordpress.org)

- `wporg-filebird`: <https://wordpress.org/plugins/filebird/>
- `wporg-rml`: <https://wordpress.org/plugins/real-media-library-lite/>
- `wporg-folders`: <https://wordpress.org/plugins/folders/>
- `wporg-mla`: <https://wordpress.org/plugins/media-library-assistant/>
- `wporg-eml`: <https://wordpress.org/plugins/enhanced-media-library/>
- `wporg-mlf`: <https://wordpress.org/plugins/media-library-plus/>
- `wporg-catfolders`: <https://wordpress.org/plugins/catfolders/>

Plugin source and docs (tags as released)

- `fb-install`: <https://plugins.trac.wordpress.org/browser/filebird/tags/6.6.0/includes/Install.php#L14>
- `fb-add-attachment`: <https://plugins.trac.wordpress.org/browser/filebird/tags/6.6.0/includes/Classes/Core.php#L210>
- `fb-public-api`: <https://plugins.trac.wordpress.org/browser/filebird/tags/6.6.0/includes/Rest/PublicApi.php#L194>
- `fb-docs-api`: <https://ninjateam.gitbook.io/filebird/integrations/developer-zone/apis>
- `fb-docs-export`: <https://ninjateam.gitbook.io/filebird/settings/import-and-export-folder-structure>
- `rml-activator`: <https://plugins.trac.wordpress.org/browser/real-media-library-lite/tags/4.23.16/inc/Activator.php#L60>
- `rml-api-create`: <https://plugins.trac.wordpress.org/browser/real-media-library-lite/tags/4.23.16/inc/api/folders.php#L95>
- `rml-api-move`: <https://plugins.trac.wordpress.org/browser/real-media-library-lite/tags/4.23.16/inc/api/attachment.php#L120>
- `folders-taxonomy`: <https://plugins.trac.wordpress.org/browser/folders/tags/3.3.1/includes/Folders/Init.php#L146>
- `folders-media-folder`: <https://plugins.trac.wordpress.org/browser/folders/tags/3.3.1/includes/Admin/Menu.php#L189>
- `mlf-storage`: <https://plugins.trac.wordpress.org/browser/media-library-plus/tags/8.4.5/media-library-plus.php#L1001>
- `mlf-move`: <https://plugins.trac.wordpress.org/browser/media-library-plus/tags/8.4.5/media-library-plus.php#L1269>
- `mlf-replace`: <https://plugins.trac.wordpress.org/browser/media-library-plus/tags/8.4.5/media-library-plus.php#L3904>
- `catfolders-install`: <https://plugins.trac.wordpress.org/browser/catfolders/tags/2.5.8/includes/Install.php#L33>

creel (commit `ab7f3da` on `main`)

- `creel-sideload`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-uploads.php#L358-L364>
- `creel-new-catch`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-uploads.php#L379>
- `creel-import-target`: <https://github.com/bennyp3333/creel/blob/ab7f3da/src/photo-import/groups.js#L380-L385>
- `creel-catch-date`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-catches.php#L954-L958>
- `creel-session-date`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-sessions.php#L863-L864>
- `creel-poster`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-videos.php#L189-L216>
- `creel-gear-thumb`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-gear.php#L139-L140>
- `creel-species-media`: <https://github.com/bennyp3333/creel/blob/ab7f3da/src/species-screen.js#L77>
- `creel-species-photo`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-species.php#L50-L58>
- `creel-originals`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-web-versions.php#L520-L528>
- `creel-replace-check`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-web-versions.php#L564-L566>
- `creel-replace`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-web-versions.php#L400-L409>
- `creel-plugin-hooks`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-plugin.php#L122-L151>
- `creel-gear-filters`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-gear-list-screen.php#L38-L105>
- `creel-story-window`: <https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-story-media-window.php#L45-L66>
- `creel-overview`: <https://github.com/bennyp3333/creel/blob/ab7f3da/docs/agents/OVERVIEW.md#how-it-fits-together>
- `creel-adr-0001`: <https://github.com/bennyp3333/creel/blob/ab7f3da/docs/adr/0001-wordpress-native-storage.md>

[src-options-media]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/options-media.php#L144-L150
[src-schema]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L470
[src-wp-upload-dir]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L2446-L2471
[src-wp-upload-dir-subdir]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L2597-L2606
[src-media-handle-upload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L296-L307
[src-media-handle-sideload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L465-L538
[src-handle-upload-dir]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L983
[src-update-attached-file]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/post.php#L893-L908
[src-attachment-url]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/post.php#L7428-L7459
[src-js-filter-all]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachment-filters/all.js#L35-L101
[src-js-filter-date]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachment-filters/date.js#L20-L35
[src-js-filter-uploaded]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachment-filters/uploaded.js#L26-L66
[src-js-browser]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/media/views/attachments/browser.js#L177-L270
[src-media-list-tablenav]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L231-L245
[src-media-list-parent]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L398-L433
[src-media-list-tax-columns]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L371-L382
[src-months-grid]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L5046-L5056
[src-months-list]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-list-table.php#L738-L780
[src-media-list-query]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-media-list-table.php#L122
[src-edit-attachments-query]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/post.php#L1343-L1438
[src-private-query-vars]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp.php#L29
[src-parse-request-private]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp.php#L391-L393
[src-ajax-query-attachments]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/ajax-actions.php#L3028-L3087
[src-tax-for-attachments]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L4230-L4243
[src-attachment-fields-tax]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L1496-L1525
[src-register-taxonomy-count]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L505-L509
[src-update-term-count]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L3760-L3780
[src-post-term-count-attachments]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L4335-L4363
[src-create-initial-taxonomies]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/taxonomy.php#L25
[src-export-terms]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/export.php#L473-L480
[dev-upload-dir]: https://developer.wordpress.org/reference/hooks/upload_dir/
[doc-media-library]: https://wordpress.org/documentation/article/media-library-screen/
[make-72]: https://make.wordpress.org/core/2026/09/18/roadmap-to-7-2/
[gb-79779]: https://github.com/WordPress/gutenberg/issues/79779
[gb-86414]: https://github.com/WordPress/gutenberg/pull/86414
[imp-upload-date]: https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L938-L953
[imp-upload-dir]: https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L1497
[imp-orphans]: https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L876-L884
[imp-post-date]: https://github.com/WordPress/wordpress-importer/blob/0.9.7/src/class-wp-import.php#L899
[wporg-filebird]: https://wordpress.org/plugins/filebird/
[wporg-rml]: https://wordpress.org/plugins/real-media-library-lite/
[wporg-folders]: https://wordpress.org/plugins/folders/
[wporg-mla]: https://wordpress.org/plugins/media-library-assistant/
[wporg-eml]: https://wordpress.org/plugins/enhanced-media-library/
[wporg-mlf]: https://wordpress.org/plugins/media-library-plus/
[wporg-catfolders]: https://wordpress.org/plugins/catfolders/
[fb-install]: https://plugins.trac.wordpress.org/browser/filebird/tags/6.6.0/includes/Install.php#L14
[fb-add-attachment]: https://plugins.trac.wordpress.org/browser/filebird/tags/6.6.0/includes/Classes/Core.php#L210
[fb-public-api]: https://plugins.trac.wordpress.org/browser/filebird/tags/6.6.0/includes/Rest/PublicApi.php#L194
[fb-docs-api]: https://ninjateam.gitbook.io/filebird/integrations/developer-zone/apis
[fb-docs-export]: https://ninjateam.gitbook.io/filebird/settings/import-and-export-folder-structure
[rml-activator]: https://plugins.trac.wordpress.org/browser/real-media-library-lite/tags/4.23.16/inc/Activator.php#L60
[rml-api-create]: https://plugins.trac.wordpress.org/browser/real-media-library-lite/tags/4.23.16/inc/api/folders.php#L95
[rml-api-move]: https://plugins.trac.wordpress.org/browser/real-media-library-lite/tags/4.23.16/inc/api/attachment.php#L120
[folders-taxonomy]: https://plugins.trac.wordpress.org/browser/folders/tags/3.3.1/includes/Folders/Init.php#L146
[folders-media-folder]: https://plugins.trac.wordpress.org/browser/folders/tags/3.3.1/includes/Admin/Menu.php#L189
[mlf-storage]: https://plugins.trac.wordpress.org/browser/media-library-plus/tags/8.4.5/media-library-plus.php#L1001
[mlf-move]: https://plugins.trac.wordpress.org/browser/media-library-plus/tags/8.4.5/media-library-plus.php#L1269
[mlf-replace]: https://plugins.trac.wordpress.org/browser/media-library-plus/tags/8.4.5/media-library-plus.php#L3904
[catfolders-install]: https://plugins.trac.wordpress.org/browser/catfolders/tags/2.5.8/includes/Install.php#L33
[creel-sideload]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-uploads.php#L358-L364
[creel-new-catch]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-uploads.php#L379
[creel-import-target]: https://github.com/bennyp3333/creel/blob/ab7f3da/src/photo-import/groups.js#L380-L385
[creel-catch-date]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-catches.php#L954-L958
[creel-session-date]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-sessions.php#L863-L864
[creel-poster]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-videos.php#L189-L216
[creel-gear-thumb]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-gear.php#L139-L140
[creel-species-media]: https://github.com/bennyp3333/creel/blob/ab7f3da/src/species-screen.js#L77
[creel-species-photo]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-species.php#L50-L58
[creel-originals]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-web-versions.php#L520-L528
[creel-replace-check]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-web-versions.php#L564-L566
[creel-replace]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-web-versions.php#L400-L409
[creel-plugin-hooks]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-plugin.php#L122-L151
[creel-gear-filters]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-gear-list-screen.php#L38-L105
[creel-story-window]: https://github.com/bennyp3333/creel/blob/ab7f3da/includes/class-story-media-window.php#L45-L66
[creel-overview]: https://github.com/bennyp3333/creel/blob/ab7f3da/docs/agents/OVERVIEW.md#how-it-fits-together
[creel-adr-0001]: https://github.com/bennyp3333/creel/blob/ab7f3da/docs/adr/0001-wordpress-native-storage.md
