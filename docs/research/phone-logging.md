# Logging a catch from a phone, including with no signal

Research for creel ticket #7. Researched 2026-12-10 against primary sources: WordPress core source and developer docs, the WordPress mobile apps' own repos, MDN and its browser-compat-data, WebKit and Chrome developer docs, and W3C/WHATWG specs. Fishbrain's flow comes only from its public website, blog and store listing. Each claim links its source. Where a point is my own reasoning rather than a sourced fact, it says so.

## Answer

**Bottom line.** WordPress itself has no way to log a catch with no signal. wp-admin in a phone browser works, but only online. The official WordPress app can't be relied on for creel's structured catch records. On iOS it edits custom post types only as block-editor content, and on Android custom post type support exists only in debug builds. The one way that works offline on both iPhone and Android is for creel to ship its own small, installable web app (a PWA). It would keep new catches and photos on the phone in IndexedDB and upload them to creel's REST endpoints when signal returns. Every building block is supported on current iOS Safari and Android Chrome. The one exception is the Background Sync API, which only Chromium browsers have. That means an iPhone uploads queued entries only while the app is open.

**Recommendation (for the owner to decide):**

1. **Phone, on the water:** build a narrow, plugin-provided "quick log" PWA. It should be installable, served from its own path on the site, and usable only when logged in. It does one job: create catches offline, with time, GPS, species, photos and a few optional fields, and sync them later. Keep editing of existing records out of it for v1.
2. **Phone with signal, and computer:** use wp-admin and the block editor for full editing. This costs almost nothing, because wp-admin has been responsive since WordPress 3.8.
3. **Don't build on the WordPress mobile app** for catch entry. It's fine for writing posts.
4. **Sign-in:** use the normal WordPress login cookie plus a REST nonce. The app fetches a fresh nonce before each sync. Application passwords are the fallback if re-logging-in every 14 days proves annoying.
5. **Location and photos:** take GPS from the Geolocation API when the catch is logged, not from photo EXIF. Browsers often strip GPS from photos taken through a web page. Resize and re-encode each photo in the browser before upload. That keeps uploads small on weak signal and removes the EXIF GPS. It matters because WordPress keeps the original upload file untouched.
6. **HTTPS with a publicly trusted certificate is required.** Service workers, geolocation, persistent storage and Background Sync all need a secure context. Application passwords are off by default without HTTPS.
7. **On iPhone, the owner must "Add to Home Screen" and sign in inside the installed app.** Installed web apps get their own storage. They escape Safari's 7-day storage wipe and are favoured for persistent storage.

**Complexity.** This is moderate and mostly plain JavaScript: a form, IndexedDB, `fetch`, a canvas resize, and geolocation. The new concept for someone coming from Lens Studio is the service worker's lifecycle and caching. Workbox and `idb` handle most of it. The main ongoing maintenance risk is serving a stale cached app after an update. That needs a deliberate versioning and update strategy.

## Options at a glance

| Option | Works with no signal | Handles creel's structured fields | Dev effort | Notes |
|---|---|---|---|---|
| wp-admin in a phone browser | No | Yes (whatever creel builds for desktop) | None extra | Responsive admin; block editor keeps only a `sessionStorage` backup |
| Official WordPress app | Not for custom post types (unverified) | Partly on iOS (block-editor content only); none on Android release builds | None extra | Good for posts, not catch records |
| Plugin front-end form (online only) | No: a plain form POST fails | Yes | Low | Only useful with signal |
| **Plugin PWA with offline outbox** | **Yes** | **Yes** | **Moderate** | iOS: syncs only while the app is open; needs install to the Home Screen |
| Native app (e.g. a wrapper) | Yes | Yes | High (app stores, builds) | Not investigated further; out of proportion for v1 |

---

## 1. Built-in options

### 1.1 wp-admin in a phone browser

- WordPress 3.8 (December 2013) introduced "Responsive interfaces throughout" in the admin, including a responsive toolbar, and aimed to make the dashboard "more usable on any size device" ([Version 3.8](https://wordpress.org/documentation/wordpress-version/version-3-8/)).
- A custom post type gets admin list and edit screens when `show_ui` is true. It defaults to the value of `public`. It uses the block editor only if `show_in_rest` is true: "Must be true to enable the Gutenberg editor" ([register_post_type](https://developer.wordpress.org/reference/functions/register_post_type/)).
- Classic PHP meta boxes still render in the block editor, in a meta-box area. The handbook recommends porting them to blocks, or to post meta registered with `show_in_rest`. The post type must also support `custom-fields` ([Meta Boxes, Block Editor Handbook](https://developer.wordpress.org/block-editor/how-to-guides/metabox/)). The REST posts controller only adds the `meta` field to a post type's schema when that type supports `custom-fields` ([class-wp-rest-posts-controller.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php)).
- **Offline behaviour:** wp-admin is server-rendered, so opening `post-new.php` needs a connection. The block editor's `LocalAutosaveMonitor` saves a copy of the open post to `sessionStorage` and offers to restore it ([README](https://github.com/WordPress/gutenberg/blob/trunk/packages/editor/src/components/local-autosave-monitor/README.md)). That protects against a dropped save, but it can't create entries offline. `sessionStorage` also doesn't outlive the tab.
- **Verdict:** this is the zero-cost path for editing with signal and at the computer. It isn't a no-signal solution.

### 1.2 The official WordPress mobile app

Checked against the apps' own release notes and source as of 2026-12-10.

**iOS (WordPress app 27.x)**
- Custom post types arrived as an experimental feature in 26.7 ([PR #25267](https://github.com/wordpress-mobile/WordPress-iOS/pull/25267), merged 2026-02-19). They became generally available in 27.2: "Custom Post Types: Make custom post types with REST API and editor support available in My Site" ([RELEASE-NOTES.txt](https://github.com/wordpress-mobile/WordPress-iOS/blob/trunk/RELEASE-NOTES.txt); [PR #25849](https://github.com/wordpress-mobile/WordPress-iOS/pull/25849), merged 2026-08-10).
- The app lists a post type only if it is `viewable`, has `show_ui`, supports `editor`, and is exposed over the core REST API. Types without `editor` are deliberately excluded, because the Rust client "requires the `content` field" ([CustomPostTypeService.swift](https://github.com/wordpress-mobile/WordPress-iOS/blob/trunk/WordPress/Classes/ViewRelated/CustomPostTypes/CustomPostTypeService.swift)).
- Editing happens in the app's web-based block editor (GutenbergKit), which needs an application password ([CoreRESTPostEditorRoute.swift](https://github.com/wordpress-mobile/WordPress-iOS/blob/trunk/WordPress/Classes/ViewRelated/CustomPostTypes/CoreRESTPostEditorRoute.swift)). GutenbergKit can load a site's plugin blocks and editor scripts "when connected" ([GutenbergKit plugins.md](https://github.com/wordpress-mobile/GutenbergKit/blob/trunk/docs/code/plugins.md)). The iOS "Use Third-Party Blocks (Beta)" toggle defaults to on as of 27.6 (release notes). **Unverified:** whether creel-specific fields, as blocks or sidebar panels, would work there, and whether a custom-post-type entry can be saved offline. The app's long-standing offline queue was described for regular posts (release notes 12.7 and 13.6).
- Since 26.9, all self-hosted sites sign in with application passwords. Since 26.7, XML-RPC is optional, though with "limited features" without it (release notes).
- **Plugin screens are not shown in the app.** "View Admin" opens wp-admin in the external browser (`UIApplication.shared.open`, in [BlogDetailsViewController+Swift.swift](https://github.com/wordpress-mobile/WordPress-iOS/blob/trunk/WordPress/Classes/ViewRelated/Blog/Blog%20Details/BlogDetailsViewController%2BSwift.swift)).
- The app's media settings can remove location from uploaded photos. 27.5 applies them in the new editor too, "including … location removal" (release notes).
- The app requires iOS 18 or later from 27.5 (release notes).

**Android**
- Custom post type support is an isolated "experimental" module ([libs/posttypes README](https://github.com/wordpress-mobile/WordPress-Android/blob/trunk/libs/posttypes/README.md)). Its toggle is shown "only … in debug builds" ([ExperimentalFeaturesViewModel.kt](https://github.com/wordpress-mobile/WordPress-Android/blob/trunk/WordPress/src/main/java/org/wordpress/android/ui/prefs/experimentalfeatures/ExperimentalFeaturesViewModel.kt); [PR #22405](https://github.com/wordpress-mobile/WordPress-Android/pull/22405)). Release builds don't offer custom post types.
- Application-password sign-in left its feature flag in March 2026 ([PR #22721](https://github.com/wordpress-mobile/WordPress-Android/pull/22721)).

**Verdict:** the app could be useful for writing posts. It isn't a dependable way to log structured catches on both platforms, and the project can't control it.

---

## 2. Plugin-provided options

### 2.1 Mobile-friendly front-end form

- WordPress form tooling renders an ordinary HTML form that the server processes on submit. For example, ACF's `acf_form()` "Displays a form to add or edit a post", can create a post of a given type with `post_id => 'new_post'`, and needs `acf_form_head()` to handle the submission server-side ([acf_form](https://www.advancedcustomfields.com/resources/acf_form/)).
- With no signal the submit simply fails. It's useful only as the "with signal" version of the PWA's form, which is my own observation.

### 2.2 An offline-capable PWA

**What it takes**
- **Service worker** to serve the app's page and scripts with no network. It works only in secure contexts: "served over HTTPS, although browsers also treat `http://localhost` as a secure context" ([MDN Service Worker API](https://developer.mozilla.org/en-US/docs/Web/API/Service_Worker_API)). Its default scope is the script's directory. A broader scope needs a `Service-Worker-Allowed` response header ([MDN register()](https://developer.mozilla.org/en-US/docs/Web/API/ServiceWorkerContainer/register)).
- **IndexedDB** to hold queued entries and photos. It stores "significant amounts of structured data, including files/blobs" and is available in workers ([MDN IndexedDB](https://developer.mozilla.org/en-US/docs/Web/API/IndexedDB_API)).
- **A sync trigger.** The Background Synchronization API lets the service worker "get alerted when the network is present again". It is "Limited availability", not Baseline ([MDN](https://developer.mozilla.org/en-US/docs/Web/API/Background_Synchronization_API)). It's supported in Chrome 49+ and Edge, but not in Firefox, Safari or iOS Safari ([browser-compat-data `api/SyncManager.json`](https://github.com/mdn/browser-compat-data/blob/main/api/SyncManager.json)). Periodic Background Sync and Background Fetch are also Chromium-only (same repo, `PeriodicSyncManager.json` and `BackgroundFetchManager.json`). Periodic sync also requires the app to be installed and launched as an app ([Chrome docs](https://developer.chrome.com/docs/capabilities/periodic-background-sync)).
- **A web app manifest** for installation. Chrome requires HTTPS, `name` or `short_name`, 192px and 512px icons, `start_url`, a `display` of `standalone` or a similar mode, and some user engagement ([web.dev install criteria](https://web.dev/articles/install-criteria)). On iOS 26, "every website added to the Home Screen opens as a web app" by default, and "there are now zero requirements for 'installability'" ([WebKit, Safari 26.0](https://webkit.org/blog/17333/webkit-features-in-safari-26-0/)).
- **Connectivity detection is a hint only.** `navigator.onLine` is "inherently unreliable"; a LAN connection without internet counts as online ([MDN](https://developer.mozilla.org/en-US/docs/Web/API/Navigator/onLine)). Sync logic must simply try, and retry on failure.

**What existing WordPress plugins do**
- The PWA feature plugin (`pwa`, from GoogleChromeLabs) supplies a manifest, a shared service worker, offline and error templates, and optional "Offline browsing" caching. It notes that plugins shouldn't each register their own service worker, because "only one service worker can win" ([GitHub README](https://github.com/GoogleChromeLabs/pwa-wp)). An offline form POST gets an error page, not a queued retry ([service-worker-offline-post-request-handling.js](https://github.com/GoogleChromeLabs/pwa-wp/blob/develop/wp-includes/js/service-worker-offline-post-request-handling.js)). Its directory listing shows v0.8.2 with a warning that it "hasn't been tested with the latest 3 major releases" ([wordpress.org/plugins/pwa](https://wordpress.org/plugins/pwa/)). It's built for reading a site offline, not for entering data offline, and I found no plugin that queues custom-record submissions. The queue is creel's to build.

**Libraries that help** (status checked 2026-12-10)
- **Workbox**, from the Chrome team, MIT licence, v7.4.1 (May 2026) ([repo](https://github.com/GoogleChrome/workbox)). `workbox-background-sync` stores failed requests in IndexedDB. Browsers without Background Sync "retry the queue every time the service worker is started up", which "requires the page … to be running" ([docs](https://developer.chrome.com/docs/workbox/modules/workbox-background-sync)). The same docs warn that Chrome DevTools' offline checkbox doesn't affect service-worker requests, so test with the network actually off.
- **idb**, a small promise wrapper for IndexedDB, ISC licence ([repo](https://github.com/jakearchibald/idb)).
- **EXIF readers:** `exifr` (MIT), whose last release was v7.1.3 on 2021-08-05 ([repo](https://github.com/MikeKovarik/exifr)), or `ExifReader` (MPL-2.0), actively released with v4.58.0 on 2026-12-09 ([repo](https://github.com/mattiasw/ExifReader)).

**A possible shape** (my reasoning, not sourced)
- creel registers a front-end route such as `/catch-log/`, served by PHP to logged-in users. A service worker script is served from the same path, so its scope stays inside the app and can't clash with any site-wide PWA plugin.
- Outbox records carry a client-generated UUID. The server ignores repeats, so a request that succeeded but whose reply was lost on a weak signal doesn't create a duplicate.
- The catch record (small JSON) is sent first and each photo separately, each with its own retries. Photos go to `POST /wp/v2/media`. Core accepts either a multipart `file` field or a raw body with a `Content-Disposition` header ([class-wp-rest-attachments-controller.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/rest-api/endpoints/class-wp-rest-attachments-controller.php)), plus a `post` parent ID ([REST reference: Media](https://developer.wordpress.org/rest-api/reference/media/)).
- Sync triggers: app open, the `online` event, a visible "Sync now" button, and Background Sync where present (Android).
- Pick lists (species, equipment, locations, the current session) are cached in IndexedDB on each online visit, so the form works with no signal.

### 2.3 Platform support: iOS Safari vs Android Chrome

| Capability | iOS / iPadOS (Safari and installed web apps) | Android Chrome |
|---|---|---|
| Engine | All iOS browsers must use WebKit, apart from EU/Japan entitlements ([App Review 2.5.6](https://developer.apple.com/app-store/review/guidelines/)) | Chromium |
| Service worker | Safari 11.1+ ([BCD](https://github.com/mdn/browser-compat-data/blob/main/api/ServiceWorkerRegistration.json)) | Chrome 40+ |
| Storage quota | iOS 17+: per-origin quota up to 60% of disk for browser apps. Home Screen web apps get the same; other apps' web views get 15% ([WebKit storage policy](https://webkit.org/blog/14403/updates-to-storage-policy/)) | Up to 60% of disk per origin ([MDN quotas](https://developer.mozilla.org/en-US/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria)) |
| Eviction | Least-recently-used under pressure or after a period without interaction. Origins in persistent mode or with an active page are excluded ([WebKit](https://webkit.org/blog/14403/updates-to-storage-policy/)) | Least-recently-used under storage pressure. Persistent origins are skipped ([MDN](https://developer.mozilla.org/en-US/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria)) |
| 7-day wipe | In Safari, script-written storage (including IndexedDB and service workers) is deleted after 7 days of Safari use without interacting with the site. Home Screen apps "have their own counter of days of use" ([WebKit 2020](https://webkit.org/blog/10218/full-third-party-cookie-blocking-and-more/); [MDN](https://developer.mozilla.org/en-US/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria)) | None |
| `navigator.storage.persist()` | Safari 15.2+. Granted by heuristics "like whether the website is opened as a Home Screen Web App" ([WebKit](https://webkit.org/blog/14403/updates-to-storage-policy/)) | Granted silently based on engagement, install or bookmark, and notification permission ([web.dev](https://web.dev/articles/persistent-storage)) |
| Background Sync / Periodic Sync / Background Fetch | Not supported ([BCD](https://github.com/mdn/browser-compat-data/blob/main/api/SyncManager.json)) | Supported (49+ / 80+ / 74+) |
| Home Screen app storage | Isolated from Safari "by design": "isolated entities without shared state with the browser" (WebKit engineer, [bug 181849](https://bugs.webkit.org/show_bug.cgi?id=181849)). Log in inside the installed app | Installed app shares the browser's origin storage (not separately sourced; verify) |
| Camera | `<input type="file" accept="image/*" capture="environment">`: `capture` supported in iOS Safari 10+ ([BCD `html/elements/input.json`](https://github.com/mdn/browser-compat-data/blob/main/html/elements/input.json); [MDN capture](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Attributes/capture)) | `capture` supported in Chrome Android 25+ |
| Geolocation | Supported, secure context required (Safari 10+) ([BCD `api/Geolocation.json`](https://github.com/mdn/browser-compat-data/blob/main/api/Geolocation.json)) | Supported, secure context required (Chrome 50+) |

**What this means for creel** (reasoning): on iPhone, queued catches upload only when the owner opens the app with signal, so the app should make unsynced items obvious. Installing to the Home Screen matters on iOS for three reasons: separate cookies, the 7-day counter, and the persistence heuristic. Storage quota isn't the constraint (a few resized photos are a few MB). Eviction is, so call `navigator.storage.persist()` and show whether it was granted.

---

## 3. Sign-in from a phone and the REST API

**Cookie and nonce** (what WordPress's own JS uses)
- REST requests with a logged-in cookie must also carry a nonce for the `wp_rest` action, normally in the `X-WP-Nonce` header. "If no nonce is provided the API will set the current user to 0" ([REST API Authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/)). An invalid nonce gets a 403 `rest_cookie_invalid_nonce` ([rest-api.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/rest-api.php)).
- Nonces last one day by default (`nonce_life`, 86,400 s) and verify for 0–12 h or 12–24 h after creation ([pluggable.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/pluggable.php), `wp_nonce_tick()` and `wp_verify_nonce()`). An app shell cached offline will therefore hold a stale nonce. Core has a GET admin-ajax action, `rest-nonce`, that returns a fresh `wp_rest` nonce for a logged-in user ([admin-ajax.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/admin-ajax.php), `wp_ajax_rest_nonce()` in [ajax-actions.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/includes/ajax-actions.php)). The sync step can call it first.
- Login cookie lifetime: with "Remember Me", 14 days (persistent). Without it, a session cookie valid for 2 days. Both are filterable through `auth_cookie_expiration` ([pluggable.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/pluggable.php), `wp_set_auth_cookie()`). If the cookie has expired when signal returns, the queue simply waits until the owner logs in again.

**Application passwords** (core since 5.6)
- Sent as HTTP Basic auth over HTTPS ([REST API Authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/)). They can't be used to log in to `wp-login.php`, and they are meant "for programmatic use … not by humans for interactive sessions" ([Integration Guide](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/)).
- Available by default only when `is_ssl()` is true or the environment type is `local` ([user.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/user.php), `wp_is_application_passwords_supported()`). Filters `wp_is_application_passwords_available` and `…_for_user` can change this.
- An app can request one through `/wp-admin/authorize-application.php` with `app_name`, `app_id` and `success_url`. An `http://` success URL is rejected ([Integration Guide](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/)).
- The server must pass the `Authorization` header through to PHP. Core's generated `.htaccess` rules include `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` ([class-wp-rewrite.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/class-wp-rewrite.php)). The iOS app added an error for "when the site's server blocks sign-in with application passwords" (27.5 release notes), so this does go wrong in practice.
- Trade-off: they never expire until revoked and need no nonce. But a PWA would have to keep the secret in JS-readable storage, and the guide recommends storing credentials encrypted, not in plaintext ([Integration Guide](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/)).

**Recommendation** (reasoning): cookie and nonce for v1. The owner logs in once inside the installed app with Remember Me, no secret sits in script storage, and the code follows WordPress conventions. Keep application passwords as the alternative if 14-day re-login is a nuisance, or extend the cookie lifetime with the `auth_cookie_expiration` filter.

## 4. HTTPS

- HTTPS is required for service workers ([MDN](https://developer.mozilla.org/en-US/docs/Web/API/Service_Worker_API)), Background Sync ([MDN](https://developer.mozilla.org/en-US/docs/Web/API/Background_Synchronization_API)) and Geolocation. Under the spec, insecure requests fail with `PERMISSION_DENIED` ([W3C Geolocation](https://www.w3.org/TR/geolocation/)). Application passwords also need it by default (above).
- A plain `http://` LAN address is not a secure context. Only `https`, `wss`, `file` and loopback or `localhost` hosts are ([MDN Secure contexts](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts)).
- **Reverse proxy gotcha** for a home server: `is_ssl()` only checks `$_SERVER['HTTPS']` and port 443 ([load.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/load.php)). Behind a proxy that terminates TLS, WordPress needs the documented `HTTP_X_FORWARDED_PROTO` → `$_SERVER['HTTPS'] = 'on'` snippet in `wp-config.php` ([HTTPS, Advanced Administration](https://developer.wordpress.org/advanced-administration/security/https/)). Otherwise application passwords stay off.
- Use a publicly trusted certificate, such as Let's Encrypt. A self-signed certificate would have to be trusted on each phone, and I haven't verified how browsers treat service workers on such origins.

## 5. Location and photos

### 5.1 GPS from the phone (Geolocation API)
- Needs a secure context and explicit user permission. The permission's lifetime "depends on the user agent" ([MDN Geolocation API](https://developer.mozilla.org/en-US/docs/Web/API/Geolocation_API)).
- `coords.accuracy` is the 68% confidence radius in metres. `enableHighAccuracy` is only a hint. `timeout` doesn't count time spent waiting for permission. `maximumAge` allows a cached fix. Requests from a hidden document wait until it becomes visible ([W3C Geolocation, CRD 18 Nov 2026](https://www.w3.org/TR/geolocation/)). The spec lists GPS and network signals as possible sources and gives "no guarantee" of the true location.
- Suggestion (reasoning): start `watchPosition` with `enableHighAccuracy: true` when the log form opens, and save the best fix with its accuracy and timestamp. Warn when accuracy is poor, for example when the user has granted only approximate location. The owner can drag the pin or pick a saved location later.

### 5.2 GPS and time from photo EXIF
- **Photos taken through the page's camera input usually have no GPS.** The HTML Media Capture spec tells implementers to avoid "embedding the user's location in the metadata of captured media (e.g. EXIF)" ([W3C](https://w3c.github.io/html-media-capture/)). On iOS 16.4+, GPS is stripped from camera captures uploaded via the file input ([WebKit bug 257534](https://bugs.webkit.org/show_bug.cgi?id=257534)).
- **Library photos on iOS:** from iOS 17 the photo picker has an "Options" menu that lets the user choose whether location is shared (WebKit engineer, [bug 257534 comment 3](https://bugs.webkit.org/show_bug.cgi?id=257534); [bug 207088](https://bugs.webkit.org/show_bug.cgi?id=207088)).
- **Library photos on Android:** under scoped storage "the system hides location information by default". An app needs the `ACCESS_MEDIA_LOCATION` permission to read unredacted EXIF ([Android: Access media files](https://developer.android.com/training/data-storage/shared/media)). Chrome's main Android manifest declares `ACCESS_FINE_LOCATION` and `READ_EXTERNAL_STORAGE` but not `ACCESS_MEDIA_LOCATION` ([AndroidManifest.xml](https://chromium.googlesource.com/chromium/src/+/main/chrome/android/java/AndroidManifest.xml)). Expect GPS to be missing, but test on a device.
- **Time:** WordPress's `wp_read_image_metadata()` reads `created_timestamp` from IPTC or EXIF `DateTimeDigitized`, plus camera, aperture, ISO and so on. **It does not read GPS** ([image.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/includes/image.php)). Without the offset tags Exif added in 2.31 (`OffsetTimeOriginal`), the EXIF time has no time zone ([CIPA Exif standards](https://www.cipa.jp/e/std/std-sec.html)).
- Conclusion (reasoning): the record's time and position come from the device clock and the Geolocation API when the catch is logged. EXIF is only a fallback, read on the phone with a JS EXIF library, for photos imported later from the camera roll.

### 5.3 Stripping GPS before photos are public
- WordPress keeps the uploaded original. For images over the `big_image_size_threshold` (default 2560 px), it creates a `-scaled` copy and records the untouched original in `original_image` ([image.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/includes/image.php)). Imagick strips metadata from the sizes it generates, through the `image_strip_meta` filter, default true ([class-wp-image-editor-imagick.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/class-wp-image-editor-imagick.php)). It doesn't touch the original. **So EXIF GPS stays in the original file on the server** unless it's removed before or at upload.
- Re-encoding in the browser removes it. A canvas `toBlob()` produces a file whose "pixel data must be the bitmap's pixel data" and only a color profile and resolution are specified ([HTML spec](https://html.spec.whatwg.org/multipage/canvas.html#serialising-bitmaps-to-a-file)). Drawing the photo to a canvas and exporting JPEG drops EXIF. It also shrinks the upload for weak signal. The original's GPS can be copied into the catch record first if wanted.
- Server-side safety net (reasoning): creel could also strip or replace originals on upload for its own attachments, in case photos arrive by other paths such as wp-admin.

### 5.4 Maps offline
- OpenStreetMap's tile servers forbid offline use: "Offline use is not permitted on `tile.openstreetmap.org`", including any "download for offline" feature or preloading regions ([OSMF tile policy](https://operations.osmfoundation.org/policies/tiles/)). The quick-log form shouldn't depend on a map. Store coordinates now and show a map once online.

## 6. Reference: Fishbrain's logging flow

From Fishbrain's public pages. Its help-centre pages (Helpshift) returned 404 to automated fetches, so they aren't used here.
- A catch captures species, photos, size, time and place, and "the bait/lure, line, depth and other gear". Conditions include "Time of day, weather, air pressure, and temperature". Fishbrain can "auto-fill the weather and location" ([Logbook](https://fishbrain.com/features/logbook); [Log a catch](https://fishbrain.com/log-a-catch)).
- Three location privacy levels per catch: public exact location, water name only, or private ([Logbook](https://fishbrain.com/features/logbook)).
- Since 2023 the flow asks for catch location and privacy level first, then stats such as weight and length, then "Bait and Gear Used". Location lets species suggestions be filtered by region ([What's new, 2023-04-12](https://fishbrain.com/blog/general/whats-new-on-fishbrain)). Photo-based Fish ID suggests species ([Logbook](https://fishbrain.com/features/logbook)).
- Trips group several catches into one post, with duration, spots and photos ([Fishing Trips, 2022](https://fishbrain.com/blog/fishbrain/new-feature-announcement-fishing-trips-is-here)).
- The App Store listing mentions logging "baits and weather" and privacy controls. It says nothing about offline logging ([App Store](https://apps.apple.com/us/app/fishbrain-fishing-app/id477967747)).

**What a quick on-the-water entry needs** (reasoning, based on the above and creel's plan): automatic time and GPS with accuracy, species (cached list, "unknown" allowed), one or more photos, released or kept, optional length and weight, optional lure or bait (cached equipment list), short notes, and the current fishing session (auto-selected or created offline). Weather and named-location matching can be filled in on the server after sync. That matches the project plan's rule that enrichment is optional and stored with the record.

---

## Open questions

1. **Can the iOS WordPress app save a creel custom-post-type entry offline**, and can its block editor show creel's fields (as blocks or panels) via "Third-Party Blocks"? Neither was verified.
2. **Does Chrome on Android keep GPS in EXIF** for library photos picked through `<input type="file">`? Test on the owner's phone.
3. **How good and how fast is a no-data GPS fix** on the owner's phones in the browser and in the installed app? Field-test.
4. **Can phone browsers decode HEIC to a canvas** for the resize step (an iPhone default)? Test on both platforms.
5. **Keep full-resolution originals?** If yes, where should they live so they're never public? WordPress keeps originals as uploaded, and upload URLs are served as static files.
6. **Login lifetime:** is re-logging-in every 14 days acceptable, or should creel extend `auth_cookie_expiration` or use an application password?
7. **Server setup:** is there a publicly trusted certificate, and does any reverse proxy send `X-Forwarded-Proto` and pass through `Authorization`?
8. **Scope of the offline app in v1:** create-only, or offline edits of already-synced catches too? The latter adds conflict handling.
9. **Session handling offline:** how does a phone entry attach to a fishing session (auto-start "current session", end it later)? This depends on the data-model ticket.
10. **Custom post types vs custom tables** (a separate ticket) decides whether the PWA talks to core `wp/v2` routes or creel's own `register_rest_route` endpoints. The PWA approach works either way.
11. **Library licences:** `exifr` (MIT, no release since 2021) vs `ExifReader` (MPL-2.0). Confirm MPL-2.0 is acceptable alongside GPL-2.0-or-later.
12. **Does Fishbrain log offline?** Not documented publicly. It's only a curiosity for creel's design.
