# Map options: Leaflet, tile providers and their usage rules

Research for issue #6. Sources were read on 2026-12-10. This page sets out the options and gives a recommendation. It doesn't make the decision. Location privacy is decided in #12, and the look and filters of the public map in #17.

## Answer

**Bottom line.** A distributed plugin can use Leaflet with OpenStreetMap-based tiles legally and sustainably, on three conditions. Leaflet must be bundled in the plugin. The tile source must be a setting, not hard-coded. Exact coordinates must be reduced on the server before anything public is built, because the browser can't be trusted to hide them.

- **Tiles.** The OSM tile usage policy doesn't forbid a plugin whose maps run in visitors' browsers. A browser at default settings meets its technical rules, and each site identifies itself through its own `Referer`. The policy is best-effort, though. It allows blocking without notice and asks you not to hard-code the URL. So the tile layer has to be switchable without a plugin update.
- **Leaflet.** Leaflet is BSD-2-Clause, which is GPL-compatible. WordPress.org's plugin guidelines require JavaScript and CSS that isn't tied to a service to be shipped locally, not loaded from a CDN. Leaflet 1.9.4 is the current stable release. 2.0 is in beta (2.0.0-beta.6, 2026-12-03).
- **Markers.** For a few thousand catches, send one compact list of public-only marker data, then filter it in the browser. Cluster with Leaflet.markercluster 2.0.0 (MIT), which supports both Leaflet 1.9 and 2.0. Its release notes report adding 50k markers in 72 ms.
- **Privacy.** Work out the public coordinate on the server when a catch is saved, by snapping it to a fixed grid. Keep the exact coordinate out of every public route. Don't use per-request or per-catch random jitter, and don't draw circles centred on the true point. Both can leak the point. Any server-side filtering, bounding-box query or clustering must also use the public coordinate.

**Recommendation (for the owner to decide):**

1. Bundle Leaflet 1.9.4 and Leaflet.markercluster 2.0.0 (its global build) in the plugin. Enqueue them only where a map is rendered. Write the map code with constructors (`new L.Marker(...)`), so the later move to Leaflet 2.0's `leaflet-global.js` stays small.
2. Make the tile layer a setting with presets and a custom URL field. The suggested default is OSM's standard tiles at exactly `https://tile.openstreetmap.org/{z}/{x}/{y}.png`, with visible attribution, `referrerPolicy: 'strict-origin-when-cross-origin'` set explicitly, and no prefetch or offline feature.
   - **Keyless presets:** OpenTopoMap and, in the US, USGS The National Map.
   - **Bring-your-own-key presets:** Stadia Maps, MapTiler, Thunderforest and CARTO. Never ship a key with the plugin.
   - **Later options:** a self-hosted PMTiles file, or OpenFreeMap through MapLibre.
3. Add one custom REST route that returns only public fields, such as id, public coordinates, species, date, location id, gear ids, title and permalink. Filter in the browser, and build popups with DOM and `textContent` around a link to the catch page.
4. Snap the public coordinate to a fixed grid, store it alongside the exact one, and use it everywhere in public: the map, the catch page, filters, clusters and structured data. Default to a conservative precision. Also strip GPS EXIF from photos. That one is outside this ticket but leaks the same thing.

---

## 1. Tiles

### 1.1 The OSM standard tile policy, as it applies to a distributed plugin

The policy covers only the standard raster tiles at `tile.openstreetmap.org`, not OSM data in general. Its framing: "OpenStreetMap (OSM) data is free for everyone to use. Our tile servers are not: they are funded by donations and sponsorship, and capacity is limited." [OSMF tile policy](https://operations.osmfoundation.org/policies/tiles/). The policy was refreshed on 2025-09-15 and last edited on 2026-10-21 ([policy source history](https://github.com/openstreetmap/owg-website/commits/main/policies/tiles.md)).

What it requires, and how creel would meet it (all quotes from the [policy](https://operations.osmfoundation.org/policies/tiles/)):

| Rule in the policy | What it means for creel |
|---|---|
| "Use the correct URL: `https://tile.openstreetmap.org/{z}/{x}/{y}.png`." "Other subdomains or hostnames may be slower or withdrawn without notice." Never use the `http://` URL. | Use exactly that URL. Some existing plugins still default to the old `a/b/c.tile.openstreetmap.org` subdomains (see section 5). |
| "Provide visible licence attribution." "Do not hide attribution beneath UI, behind toggles, or off-screen." | Keep Leaflet's attribution control on, showing "© OpenStreetMap contributors" linked to `https://www.openstreetmap.org/copyright`. The [attribution guidelines](https://osmfoundation.org/wiki/Licence/Attribution_Guidelines) allow it to collapse after interaction, but the tile policy says not to hide it. Keep it visible. |
| "From web pages, ensure a valid HTTP Referer header is sent." "Do not set a restrictive Referrer-Policy." | The browser sends this. Risk: a security plugin or host header of `no-referrer` or `same-origin` gets tiles blocked with "Referer is required" ([OSM wiki: Blocked tiles](https://wiki.openstreetmap.org/wiki/Blocked_tiles)). Set Leaflet's `referrerPolicy` option on the tile layer (section 2.3). |
| User-Agent: "Browsers will use the browser's default User-Agent." | Nothing to do for in-browser maps. This matters only if creel ever fetches tiles from PHP, and it shouldn't. |
| Caching: "Note: Modern browsers, with default settings, already satisfy these technical requirements." | Nothing to do. Don't add cache-busting query strings to tile URLs. |
| "Bulk download ('scrape') tiles or offer prefetch features" is forbidden. "Offline use is not permitted on tile.openstreetmap.org." | No "save area for offline" feature, and no server-side tile caching proxy built on OSM tiles. The policy says it "generally do[es] not recommend" proxies. If the phone-logging work (#7, #16) wants offline maps, it needs another source. |
| Recommended: "Avoid hard-coding the tile URL; allow switching without needing a software update." | The tile layer must be a setting (section 1.3). |
| Recommended: a "Report a map issue" link to `https://www.openstreetmap.org/fixthemap`, and a published contact email. | Cheap to add to the attribution string. The contact email belongs to each site owner, so the plugin can only suggest it. |
| "We may block access, without notice, if your usage degrades the service." "Availability is best-effort: there is no SLA." "Commercial services, or those that seek donations, should be especially aware that access may be withdrawn at any point." | Each creel site is a separate small user, identified by its own Referer. A block on one site doesn't affect the others. Owners who run a site commercially should pick another provider. |

**Reading for a distributed plugin.** The policy has no section on plugins. Its "Apps, Library defaults & Software Development Kits" section (3.4) is aimed at native apps and SDKs that send their own User-Agent. In creel, tiles are requested by each visitor's browser from each owner's site. That is the "web pages" case, which the policy treats as compliant by default. Its own wording again: "Note: Modern browsers, with default settings, already satisfy these technical requirements." This reading is mine; the policy doesn't say so outright. The remaining risks are operational, not legal: blocks without notice, the service being withdrawn, and a site's Referrer-Policy breaking tiles.

**Privacy of visitors.** Each tile request sends the visitor's IP address and the page's origin to the tile host. The OSMF privacy policy says "Map tiles are provided by a global network of cache servers" chosen by a CDN ([OSMF privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)). The OSM policy adds that OSMF publishes "summary data on tiles accessed and websites/apps using the service" ([tile policy §6](https://operations.osmfoundation.org/policies/tiles/)). The Plugin Handbook asks plugins that pass data to a third party to add suggested privacy-policy text with `wp_add_privacy_policy_content()` on `admin_init` ([Suggesting text for the site privacy policy](https://developer.wordpress.org/plugins/privacy/suggesting-text-for-the-site-privacy-policy/)).

**OSM vector tiles.** OSMF also runs `vector.openstreetmap.org` (Shortbread schema), under its own [vector tile policy](https://operations.osmfoundation.org/policies/vector/) with similar rules. Vector tiles need a client-side renderer such as MapLibre GL. Plain Leaflet can't draw them.

### 1.2 Alternative and self-hostable tile sources

Each row is taken from the provider's own terms. "Key in page" means the key ends up in the tile URL, so it is visible in the page source. That is normal for browser maps, and it is why the provider-side restrictions in the last column matter.

| Source | Type | Key? | Free-use terms | Attribution | Notes for creel |
|---|---|---|---|---|---|
| **OSM standard** (`tile.openstreetmap.org`) | Raster | No | Best-effort, policy above ([policy](https://operations.osmfoundation.org/policies/tiles/)) | "© OpenStreetMap contributors" | Works with plain Leaflet. No offline use. |
| **OpenTopoMap** (`{a,b,c}.tile.opentopomap.org`) | Raster, topographic with contours | No | Licensed CC-BY-SA, commercial use allowed. Embedding is welcome "sofern unser Server z.B. durch Massendownloads nicht zu stark beansprucht wird" ("as long as our server isn't overloaded, e.g. by mass downloads"). No availability guarantee. The project can't accept donations. ([about page](https://opentopomap.org/about)) | "Kartendaten: © OpenStreetMap-Mitwirkende, SRTM \| Kartendarstellung: © OpenTopoMap (CC-BY-SA)", required ([about page](https://opentopomap.org/about)) | Good fit for anglers (terrain, water). Small volunteer service, so it's an option rather than the default. |
| **USGS The National Map** (`basemap.nationalmap.gov`, e.g. USGSTopo, USGSImageryOnly) | Raster (ArcGIS tile cache, Web Mercator, `/tile/{z}/{y}/{x}`) | No | "Map services and data downloaded from The National Map are free and in the public domain. There are no restrictions" ([USGS FAQ](https://www.usgs.gov/faqs/what-are-terms-uselicensing-map-services-and-data-national-map)). US and territories only. | Requested credit: "Map services and data available from U.S. Geological Survey, National Geospatial Program." Each service also lists its own data sources ([USGSTopo service](https://basemap.nationalmap.gov/arcgis/rest/services/USGSTopo/MapServer)). | Public-domain imagery and hydrography: the only free, keyless aerial imagery found. Note the `{y}/{x}` order in the URL. |
| **OpenFreeMap** (`tiles.openfreemap.org`) | Vector only | No | "There's no registration, no user database, no API keys, and no cookies". No limits on map views. Self-hosting is possible. Funded by donations. The service may be discontinued at any time without notice ([openfreemap.org](https://openfreemap.org/), [ToS](https://openfreemap.org/tos/)). | OpenFreeMap, © OpenMapTiles, © OpenStreetMap ([quick start](https://openfreemap.org/quick_start/)) | Needs MapLibre GL JS plus the `maplibre-gl-leaflet` bridge (ISC). MapLibre's `dist/maplibre-gl.js` is about 950 KB at v5.9.0, against about 148 KB for Leaflet 1.9.4 (sizes from jsDelivr's package file listings). MapPress uses this as its default (section 5). |
| **Stadia Maps** (incl. Stamen styles) | Raster and vector | Account needed. In browsers, use **domain-based authentication** with no key in the page. | Free plan: 200,000 credits/month, "Commercial use not allowed". Hard 429 limit when the credits run out ([pricing](https://stadiamaps.com/pricing/), [limits](https://docs.stadiamaps.com/limits/)). | "© Stadia Maps © OpenMapTiles © OpenStreetMap", plus "© Stamen Design" for Stamen styles ([attribution](https://docs.stadiamaps.com/attribution/)) | The only provider here whose browser setup avoids putting a key in the page ([authentication](https://docs.stadiamaps.com/authentication/)). Each owner registers their own domain. `no-referrer` breaks it. |
| **MapTiler Cloud** | Raster and vector | Yes (key in page) | Free plan: "Suitable for testing, PoC, prototyping, personal, or non-commercial use". 100k API requests and 5k sessions a month. "On a FREE plan service will pause until the next month" ([pricing](https://www.maptiler.com/cloud/pricing/)) | MapTiler logo on the map on the free plan ([pricing](https://www.maptiler.com/cloud/pricing/)) | Keys can be restricted to allowed HTTP origins ([API key docs](https://docs.maptiler.com/cloud/api/authentication-key/)). |
| **Thunderforest** (OpenCycleMap, Outdoors, Landscape…) | Raster | Yes, registration required (key in page) | Hobby tier: 150,000 tiles/month. "We offer a free plan at our discretion". "Commercial use is permitted and encouraged". "Caching proxies or other redistribution methods are not permitted" ([pricing](https://www.thunderforest.com/pricing/), [terms](https://www.thunderforest.com/terms/)) | Must credit both "Thunderforest" and "OpenStreetMap contributors", with links ([terms](https://www.thunderforest.com/terms/)) | Outdoors and Landscape styles suit anglers. |
| **CARTO basemaps** (Positron, Voyager, Dark Matter) | Raster and vector | **Yes, now required**: "Requests without a key are served with an 'API key required' watermark." | "Keys are free for non-commercial use up to 5M tile requests a month and for commercial use up to 1M a month" ([basemap-styles README](https://github.com/CartoDB/basemap-styles)) | © OpenStreetMap, © CARTO ([README sample](https://github.com/CartoDB/basemap-styles)) | Older plugins and tutorials that use CARTO without a key now get the watermark. |
| **Self-hosted PMTiles** | Raster or vector, one file | No third party at runtime | The file is served from the owner's own server with HTTP Range requests: "PMTiles readers use HTTP Range Requests to fetch only the relevant tile or metadata" ([PMTiles docs](https://docs.protomaps.com/pmtiles/)). The Protomaps basemap is ODbL, "OpenStreetMap attribution required". A full planet is about 120 GB. Regional cut-outs come from `pmtiles extract` ([downloads](https://docs.protomaps.com/basemaps/downloads)). | © OpenStreetMap | Raster PMTiles: `leafletRasterLayer` in the `pmtiles` JS package, BSD-3 ([PMTiles JS README](https://github.com/protomaps/PMTiles/blob/main/js/README.md)). Vector in Leaflet: `protomaps-leaflet` (BSD-3), now "in maintenance mode… use is recommended only for legacy Leaflet-based systems" ([README](https://github.com/protomaps/protomaps-leaflet)). The most independent option, but heavy for owners. |
| **Esri World Imagery** and other proprietary basemaps | Raster | Account or terms apply | Esri requires attribution "in all applications that use Esri technology", under its Master Agreement and product terms ([Esri Leaflet legal](https://developers.arcgis.com/esri-leaflet/terms-of-use/)). | Esri and data providers | Against the plan's "avoid unnecessary dependencies on proprietary mapping services". Leave it to the custom-URL field at the owner's own risk. |

OSM keeps a community list of other OSM-derived raster providers, each with its own terms ([Raster tile providers](https://wiki.openstreetmap.org/wiki/Raster_tile_providers)). `leaflet-providers` (BSD-2, maintained) holds ready-made Leaflet configurations for many of them and marks which need registration ([repo](https://github.com/leaflet-extras/leaflet-providers)). It could seed creel's presets, but its README installs from a CDN, so it would have to be bundled.

### 1.3 What this means for creel

- **The tile layer is a setting, not code.** Store the URL template, attribution HTML, max zoom, subdomains and an optional key per preset. Offer a "Custom" preset. This meets the OSM recommendation not to hard-code, and it lets an owner react to a block or a provider change on their own.
- **Keys are always the owner's.** Bundling a creel-wide key would make every install share one quota and one set of terms. It would also break WordPress.org guideline 2, under which developers "must comply to the terms of use for all third party services and APIs utilized by their plugins" ([detailed plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)). Settings help text should tell owners to restrict keys by origin where the provider allows it.
- **Document the third party.** Guideline 6 asks that an external service be "clearly documented in the readme file… preferably with a link to the service's Terms of Use". Guideline 7 limits contacting external servers without consent, with an exception for services the user configures ([guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)). Tile loading is the plugin's core function, but the readme and the privacy-policy text should both name the active tile host.
- **Keep the basemap separate from catch data.** Tiles only draw the background. Catch markers come from the owner's site, so switching tile provider never touches records. This matches the plan's rule that records stay accessible without external APIs.

---

## 2. Leaflet

### 2.1 Licence

Leaflet is BSD 2-Clause ("Copyright (c) 2010-2026, Volodymyr Agafonkin; Copyright (c) 2010-2011, CloudMade"). The licence requires keeping the copyright notice in source and reproducing it in the documentation of binary redistributions ([LICENSE](https://github.com/Leaflet/Leaflet/blob/main/LICENSE)). The GNU licence list calls the FreeBSD (2-clause) licence "compatible with the GNU GPL". It says the same of Expat/MIT (markercluster), ISC (supercluster, maplibre-gl-leaflet) and 3-clause BSD (PMTiles, MapLibre) ([GNU license list](https://www.gnu.org/licenses/license-list.html)). WordPress.org requires all bundled code to be GPL-compatible (guideline 1, [guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)). creel is GPL-2.0-or-later, so all of these can be bundled with their licence files kept. Map data (ODbL) is a different matter: the same GNU page calls ODbL "incompatible with the GNU GPL". That is one more reason never to ship basemap data inside the plugin zip.

### 2.2 Version: 1.9.4 or 2.0

- **1.9.4** is the latest stable release (2023-05-18) and npm's `latest` tag ([releases](https://github.com/Leaflet/Leaflet/releases), npm registry dist-tags). It exposes the global `L`. Its TileLayer `referrerPolicy` option defaults to `false` ([1.9.4 reference](https://leafletjs.com/reference-1.9.4.html)).
- **2.0.0-beta.6** came out on 2026-12-03 after five betas since 2026-11-02 ([releases](https://github.com/Leaflet/Leaflet/releases)). The core is ESM-only: "The global `L` is no longer part of the core package". A `leaflet-global.js` build is kept for script-tag use. "All factory methods removed — use constructors directly." IE support is dropped ([2.0 alpha announcement](https://leafletjs.com/2025/05/18/leaflet-2.0.0-alpha.html)). The package ships `dist/leaflet.js` (ESM) and `dist/leaflet-global.js` (jsDelivr file listing for `leaflet@2.0.0-beta.6`). 2.0 also changes the TileLayer default to `strict-origin-when-cross-origin` ([PR #9897](https://github.com/Leaflet/Leaflet/pull/9897)). The live API reference now documents 2.0.0-beta.6 and warns "The API can still change before 2.0.0" ([reference](https://leafletjs.com/reference.html)).
- **Leaflet.markercluster 2.0.0** (2026-11-25) supports "Leaflet 2.0 alongside 1.9, from the same package and builds". It ships `dist/leaflet.markercluster-global.js` for a plain `<script>` tag, which sets `L.MarkerClusterGroup` ([release notes](https://github.com/Leaflet/Leaflet.markercluster/releases/tag/v2.0.0)).

Suggested path (my reasoning): build on 1.9.4 now. Use `new L.Map`, `new L.TileLayer` and `new L.Marker`, which exist in 1.9 and still work in 2.0's global build. Avoid the `L.marker()` factories that 2.0 removes. Then switch the bundled file to 2.0's `leaflet-global.js` once 2.0 is stable. WordPress has had native ES modules since 6.5 (`wp_register_script_module`, [reference](https://developer.wordpress.org/reference/functions/wp_register_script_module/)). But the block metadata docs warn that "WordPress scripts and script modules are not currently compatible" ([block metadata](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-metadata/)). That makes the global builds the simpler first step.

### 2.3 Bundling and loading in WordPress

- **Bundle it, no CDN.** Guideline 8 lists as not allowed: "Calling third party CDNs for reasons other than font inclusions; all non-service related JavaScript and CSS must be included locally" ([guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)). Leaflet isn't one of WordPress's default scripts, so guideline 13 (use core's copies of jQuery and others) doesn't apply. Put the files in something like `assets/vendor/leaflet/` with the licence file next to them. Guideline 4 asks for readable source or a link to it. Vendored upstream builds with their `@preserve` headers are the usual practice, as in MapPress and Open User Map (section 5).
- **Enqueue properly.** Register with `wp_register_script( $handle, plugins_url( 'assets/vendor/leaflet/leaflet.js', __FILE__ ), $deps, '1.9.4', array( 'in_footer' => true, 'strategy' => 'defer' ) )`. Do the same for the CSS with `wp_register_style`. The `$args` array with `strategy` dates from WordPress 6.3, and WordPress may change the strategy to keep dependency order ([Plugin Handbook: enqueuing](https://developer.wordpress.org/plugins/javascript/enqueuing/)).
- **Load only where a map renders.** For a block, list the handles in `block.json` `viewScript`/`viewStyle`, which "will be enqueued only when viewing the content on the front of the site" ([block metadata](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-metadata/)). For a shortcode or template, enqueue from the render callback.
- **Tile layer options.** Pass `referrerPolicy: 'strict-origin-when-cross-origin'` on 1.9.4. The 1.9.4 docs say this "may be needed if your map's rendering context has a strict default but your tile provider expects a valid referrer" ([1.9.4 reference](https://leafletjs.com/reference-1.9.4.html)). The OSM wiki's fix for "Referer is required" blocks is the same option ([Blocked tiles](https://wiki.openstreetmap.org/wiki/Blocked_tiles)).
- **Passing settings.** Tile preset, attribution, initial view and the REST URL can go in through `wp_localize_script` or `wp_add_inline_script` ([enqueuing](https://developer.wordpress.org/plugins/javascript/enqueuing/)). This data is public page source, so never put exact coordinates in it (section 4).

---

## 3. Markers

### 3.1 Clustering

- **Leaflet.markercluster 2.0.0** (MIT): "Fast, animated marker clustering for Leaflet (2.0 and 1.9), ready for hundreds of thousands of markers." It has `chunkedLoading` for slow devices. `removeOutsideVisibleBounds` (on by default) takes off-screen clusters off the map ([README](https://github.com/Leaflet/Leaflet.markercluster)). The 2.0.0 release adds keyboard and screen-reader access to clusters, including "12 markers" labels and spiderfy as a disclosure, and respects `prefers-reduced-motion` ([release notes](https://github.com/Leaflet/Leaflet.markercluster/releases/tag/v2.0.0)). Spiderfying matters for creel: many catches snapped to the same public grid point land on one spot, and spiderfy fans them out.
- **Supercluster** (ISC, Mapbox): a clustering index rather than a Leaflet layer. Its README demo clusters "6 million points in Leaflet" ([README](https://github.com/mapbox/supercluster)). It's only worth the extra glue code at far larger counts than creel expects.

### 3.2 Popups that link to the catch page

`bindPopup` accepts a string, an HTMLElement or a function that returns either. The 1.9.4 docs warn: "A String argument is rendered as HTML; if it may contain untrusted input, sanitize it (e.g. with DOMPurify) or pass an HTMLElement with safe textContent instead." A function is called with the layer, so content can be built lazily on open ([1.9.4 reference](https://leafletjs.com/reference-1.9.4.html)). For creel: build each popup in a function that creates elements, sets species, date and size with `textContent`, and adds an `<a href>` to the catch permalink. A thumbnail URL can be included and fetched only when the popup opens. Open User Map follows the same lazy pattern, loading popup HTML on demand via admin-ajax (section 5).

### 3.3 Filtering in the browser or through the REST API

| | Browser filtering (one payload) | Server filtering (query per change) |
|---|---|---|
| Requests | One fetch on load | One per filter change or pan |
| Filter speed | Instant: rebuild the cluster group from the filtered array | Network round-trip each time |
| Page cache / CDN | The whole payload is cacheable | Varied query strings cache poorly |
| Scale | Fine for thousands (3.4) | Needed for very large sets |
| Privacy | Safe if the payload holds only public coordinates | Bounding-box, radius or "nearest" queries run on exact coordinates become an **oracle**: shrinking the box reveals the point (section 4.3) |

**Core endpoints aren't a good fit for the map feed.** `per_page` "is capped at 100 records" ([REST pagination](https://developer.wordpress.org/rest-api/using-the-rest-api/pagination/)), so 3,000 catches would take 30 requests of full post objects. A custom route (`register_rest_route`) can return everything in one compact array or GeoJSON FeatureCollection. GeoJSON order is longitude then latitude ([RFC 7946 §3.1.1](https://www.rfc-editor.org/rfc/rfc7946#section-3.1.1)). The route would carry only public fields: id, public lon/lat, a precision flag, species id, date, location id, gear ids, title and permalink. Sending ids and resolving labels from a small lookup table keeps it small. Estimate (mine, not measured): about 70–120 bytes per catch, so roughly 0.2–0.4 MB uncompressed for 3,000 catches, much less gzipped.

Inline JSON in the page (`wp_add_inline_script`) saves a request, but it puts the whole dataset in every map page's HTML, and Open User Map does exactly this. A separate route keeps pages small and lets the data be cached on its own. Either way is fine for privacy if only public coordinates go out.

The filters named in the plan (species, date, location, gear) are all small id sets or date ranges. The browser can apply them with array filtering and then call `clearLayers()` and `addLayers()` on the cluster group. That is fast in markercluster 2.0 (next section).

### 3.4 Performance with a few thousand markers

- markercluster 2.0.0 timings: "`addLayers` of 200k markers takes 415 ms instead of 900 ms, 50k 72 ms instead of 172 ms". It uses "about 38% less memory per marker (600 → 370 bytes at 200k)" ([release notes](https://github.com/Leaflet/Leaflet.markercluster/releases/tag/v2.0.0)). These are desktop figures from the maintainers. A few thousand markers is two orders of magnitude below them.
- Without clustering, each `L.Marker` is a DOM element. For many unclustered points, the map option `preferCanvas` ("Whether Paths should be rendered on a Canvas renderer") draws `L.CircleMarker`s on one canvas ([1.9.4 reference](https://leafletjs.com/reference-1.9.4.html)). With clustering at creel's scale, this isn't needed.
- RFC 7946 notes that coordinate precision drives payload size. Six decimal places is "about 10 centimeters" ([RFC 7946 §11.2](https://www.rfc-editor.org/rfc/rfc7946#section-11.2)). Reduced-precision public coordinates also make the payload smaller.

---

## 4. Reduced precision and hidden locations

### 4.1 Principle: reduce on the server, when the catch is saved

Anything the browser receives can be read, so hiding must happen before data leaves the server. RFC 7946 puts the risk plainly: "GeoJSON does not provide privacy or integrity services", and locations in datasets that "are not adequately skewed or not sufficiently fuzzed" can identify what they describe ([RFC 7946 §10](https://www.rfc-editor.org/rfc/rfc7946#section-10)). Suggested model (the actual levels and defaults belong to #12):

- Store the **exact** coordinate, admin-only.
- Store a **public** coordinate next to it, plus a precision level (for example exact, about 100 m, about 1 km, about 10 km, or hidden). Compute it when the catch is saved, and recompute it when the precision setting changes.
- Precision can be set per site (default), per Location and per catch. The **most restrictive** one wins.
- Every public output reads only the public fields: the map feed, the catch page's mini-map, filters, statistics, feeds, structured data and exports.

### 4.2 Techniques compared

Grid sizes for rounding to a number of decimal places of a degree. Latitude spacing is about 111 km per degree. Longitude spacing shrinks with cos(latitude), to about 0.7 of that at 45°.

| Decimal places | Latitude step | Rough meaning |
|---|---|---|
| 1 | ~11 km | Region or large lake |
| 2 | ~1.1 km | Stretch of shore or river reach |
| 3 | ~110 m | Spot (rarely private enough) |
| 4+ | ≤ ~11 m | Effectively exact |

| Technique | How | Leaks? |
|---|---|---|
| **Snap to a fixed grid** (rounding is the same thing) | `public = (floor(v / s) + 0.5) * s` for lat and lon with cell size `s`. Display the cell centre, or the cell as an `L.Rectangle`. | No more than "it's in this cell". Deterministic, so repeated requests or repeated catches give nothing extra. **Recommended.** |
| **One fixed pseudo-random point per cell** | For each grid cell, derive one point inside it from a site secret and the cell id. Every catch in the cell uses it. | Same as grid snapping, without the visible grid pattern. iNaturalist's "obscured" mode works on a similar idea: coordinates are "replaced with a random point within" a 0.2 × 0.2° cell ([iNaturalist geoprivacy](https://help.inaturalist.org/en/support/solutions/articles/151000169938-what-is-geoprivacy-what-does-it-mean-for-an-observation-to-be-obscured-)). |
| **Random jitter around the true point** | Add random offset per request or per catch | **Leaks.** Per-request randomness averages out over repeated loads. Per-catch jitter averages out over the many catches at a favourite spot, and the mean of the jittered points converges on the true spot. This is standard statistics, my reasoning rather than a cited source. Not recommended. |
| **Circle centred on the true point** | `L.Circle(exact, r)` | **Leaks.** The centre is the point. The WPResidence theme hides a property's exact pin behind "a circle area" ([WPResidence help](https://help.wpresidence.net/article/how-to-increase-the-circle-on-map-when-the-property-location-on-map-is-hidden/)). If that circle is drawn from the real coordinate, which isn't verified here, the page still carries the point. |
| **Area instead of point** | Show the snapped cell, or a circle around the cell centre that covers the whole cell | Safe, as long as the shape is built from the public cell and not from the exact point. |
| **Hidden** | No coordinates in any public output. The catch is left off the map but can still appear in lists. | Safe. Like iNaturalist "private": "Latitude, Longitude, and Locality Notes are completely hidden from the public" ([iNaturalist](https://help.inaturalist.org/en/support/solutions/articles/151000169938-what-is-geoprivacy-what-does-it-mean-for-an-observation-to-be-obscured-)). |

**A fishing-specific catch (reasoning, not sourced):** catches happen on water. If a grid cell holds only one small pond or one short creek, the cell reveals the water body even at coarse precision. Precision that is safe in open country may not be safe there. Owners need coarse levels, "hidden", and a way to set them per Location.

### 4.3 Leak checklist (page source and API responses)

1. **Inline page data**: `wp_localize_script`, `wp_add_inline_script`, `data-lat` attributes, the catch page's own mini-map, microformats or schema.org `GeoCoordinates` from the theme or an SEO plugin.
2. **Core REST endpoints**: meta registered with `show_in_rest` (default `false`, per [Modifying responses](https://developer.wordpress.org/rest-api/extending-the-rest-api/modifying-responses/)), `register_rest_field`, `_embed` of related Location objects, and the **Location** entity's own endpoint if it carries coordinates (#10, #14).
3. **Query oracles**: any public endpoint that filters, sorts or measures distance on exact coordinates. Bounding-box, radius and "nearest" searches can be narrowed step by step until they pin the point. Run them on public coordinates only.
4. **Aggregates**: server-side cluster centroids, heatmaps or averages computed from exact coordinates. A cluster of one or two catches gives the point away.
5. **Randomness**: per-request or per-catch noise (4.2).
6. **Shapes centred on the true point** (4.2).
7. **Photos**: GPS in EXIF. WordPress strips metadata from resized sub-sizes. The `image_strip_meta` filter (default `true`) covers Imagick, and "GD always strips profiles by default" ([image_strip_meta](https://developer.wordpress.org/reference/hooks/image_strip_meta/)). But since 5.3, an original larger than the 2560 px threshold "is stored in the uploads directory" next to the scaled copy ([big images in 5.3](https://make.wordpress.org/core/2019/10/09/introducing-handling-of-big-images-in-wordpress-5-3/)). My reading, not checked in core: an upload below the threshold that isn't rotated becomes the full size unchanged, so its EXIF goes out with it. Simple Location's readme warns that photo location "could be extracted by any third-party downloading the picture unless removed" ([readme](https://plugins.svn.wordpress.org/simple-location/tags/6.6.0/readme.txt)).
8. **Text and enrichment fields**: location names, notes, and stored weather-station or USGS gauge ids (from the environmental-data plan) can each name the spot.
9. **Caches and archives**: lowering precision later doesn't take back what page caches, search engines or web archives already hold. That argues for a conservative default.

### 4.4 WordPress mechanics

- `register_post_meta(..., 'show_in_rest' => false)` is the default and keeps exact coordinates out of `/wp/v2` ([Modifying responses](https://developer.wordpress.org/rest-api/extending-the-rest-api/modifying-responses/)). Simple Location does this for `geo_latitude` and `geo_longitude`. It then exposes them through `register_rest_field` callbacks that return the coordinate only `if ( 'public' === $geodata['visibility'] )` ([class-geo-data.php](https://plugins.svn.wordpress.org/simple-location/tags/6.6.0/includes/class-geo-data.php), [class-geo-base.php](https://plugins.svn.wordpress.org/simple-location/tags/6.6.0/includes/class-geo-base.php)).
- The editor needs exact coordinates. Core already has an authenticated path: requests with `context=edit` require `edit_posts` (`'edit' === $request['context'] && ! current_user_can( $post_type->cap->edit_posts )` returns `rest_forbidden_context`, [posts controller](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php)). Core also filters nested response properties by their schema `context` (`rest_filter_response_by_context`, [rest-api.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/rest-api.php)), so meta whose schema `context` is `['edit']` should be left out of `view` responses. That depends on the schema being set correctly. A simpler and more auditable option is a creel-owned route with a `permission_callback` that checks capabilities for the exact coordinates, plus a public route that never selects them.

---

## 5. Existing WordPress map plugins worth learning from

Versions are the WordPress.org stable releases downloaded on 2026-12-10. Install counts are from the WordPress.org plugin API.

| Plugin (installs) | How Leaflet is loaded | Default tiles | Marker data | Lesson for creel |
|---|---|---|---|---|
| **MapPress** 2.98.2 (30k+) | Bundled locally (`lib/leaflet/leaflet.js` 1.9.4, plus `lib/maplibre/`) ([mappress.php](https://plugins.svn.wordpress.org/mappress-google-maps-for-wordpress/tags/2.98.2/mappress.php)) | **OpenFreeMap** vector tiles through MapLibre. Any unknown Leaflet tile setting "resolves to keyless OFM". Changelog: "Added: OpenFreeMap (OFM) GL maps, a better looking default instead of OpenStreetMaps (OSM) raster tiles" ([readme](https://plugins.svn.wordpress.org/mappress-google-maps-for-wordpress/tags/2.98.2/readme.txt)) | REST routes | A precedent for a keyless default that avoids OSM's servers. It also integrates with consent plugins (Complianz) for services that track ([mappress_compliance.php](https://plugins.svn.wordpress.org/mappress-google-maps-for-wordpress/tags/2.98.2/mappress_compliance.php)). |
| **Open User Map** 1.4.59 (10k+) | Bundled locally: Leaflet 1.9.3, leaflet-providers, markercluster ([Enqueue.php](https://plugins.svn.wordpress.org/open-user-map/tags/1.4.59/inc/Base/Enqueue.php)) | Selectable via leaflet-providers | **All locations inlined** as `var oum_all_locations = …` with `lat`/`lng`. Popup HTML is lazy-loaded through admin-ajax ([partial-map-render.php](https://plugins.svn.wordpress.org/open-user-map/tags/1.4.59/templates/partial-map-render.php)) | A good model for browser filtering and lazy popups. It also shows how exact coordinates end up in page source when nothing reduces them first. |
| **Leaflet Map** 3.4.8 (30k+) | **unpkg CDN** by default (`https://unpkg.com/leaflet@1.9.4/dist/leaflet.js`) ([class.plugin-settings.php](https://github.com/bozdoz/wp-plugin-leaflet-map/blob/master/class.plugin-settings.php)) | `https://tile.openstreetmap.org/{z}/{x}/{y}.png`, configurable, with editable default attribution | Shortcodes | Good: tile URL and attribution are settings. Not good: the CDN default, which guideline 8 now forbids for new plugins. |
| **WP Go Maps** 10.2.07 (300k+) | **unpkg CDN** for Leaflet, MapLibre and leaflet-draw ([class.leaflet-loader.php](https://plugins.svn.wordpress.org/wp-google-maps/tags/10.2.07/includes/leaflet/class.leaflet-loader.php)) | Legacy `https://{a-c}.tile.openstreetmap.org/...`, which the current OSM policy says to replace with the single host. Has an OpenFreeMap "zerocost" option ([class.admin-notices.php](https://plugins.svn.wordpress.org/wp-google-maps/tags/10.2.07/includes/class.admin-notices.php)) | REST API `wpgmza/v1/markers` ([class.rest-api.php](https://plugins.svn.wordpress.org/wp-google-maps/tags/10.2.07/includes/class.rest-api.php)) | Shows how established plugins lag behind the tile policy and the CDN rule. |
| **OSM – OpenStreetMap** 6.2.6 (10k+) | Bundles **OpenLayers** 10.x locally (`js/OL/`), not Leaflet | Legacy `a/b/c.tile.openstreetmap.org` constants ([osm-config.php](https://plugins.svn.wordpress.org/osm/tags/6.2.6/osm-config.php)) | Shortcodes | Same lag on the tile URL. |
| **Geo Mashup** 1.13.28 (1k+) | **cdnjs** Leaflet 1.6.0 ([geo-mashup-ui-managers.php](https://plugins.svn.wordpress.org/geo-mashup/tags/1.13.28/geo-mashup-ui-managers.php)) | OpenLayers or Leaflet options | JSON query through admin-ajax `geo_mashup_query` ([geo-mashup.php](https://plugins.svn.wordpress.org/geo-mashup/tags/1.13.28/geo-mashup.php)) | An old pattern. Avoid it. |
| **Simple Location** 6.6.0 (~200, IndieWeb) | n/a | n/a | Visibility per post: public, private, or "protected, which shows a textual description of the location but does not display a map or geographic coordinates". Meta not in REST. REST fields return coordinates only when public ([readme](https://plugins.svn.wordpress.org/simple-location/tags/6.6.0/readme.txt)) | **The closest privacy model to what creel needs.** Also builds on WordPress's `geo_*` meta convention. |

No WordPress plugin found offers grid-snapped public coordinates computed on the server. creel would be building that itself.

---

## Open questions

1. **Default tile source.** The choice is between OSM standard raster tiles (keyless, simplest, plain Leaflet, best-effort) and OpenFreeMap vector tiles (keyless, MapPress's choice, about 1 MB more JS through MapLibre). Should OpenTopoMap or USGS be offered as a first-run choice for anglers?
2. **Precision levels and default** (#12). Which levels, which default (the recommendation is conservative), and should "hidden" be the default for new Locations? Should cells be fixed in degrees, or adjusted for longitude shrinkage?
3. **Where public coordinates are stored** (#14). Meta beside the exact values, or a custom table? It affects how cheaply the map route can select public-only fields.
4. **Does the Location entity carry coordinates in public** (#10)? If Locations are public post types or taxonomies, their own REST endpoints and archive pages need the same reduction.
5. **Photo EXIF stripping.** Strip GPS from originals on upload, from all images or only catch photos, and what happens to images already uploaded? This is outside the map but leaks the same data, so it needs a ticket or a line in #12.
6. **Offline maps for phone logging** (#7, #16). OSM forbids offline use and prefetching. Any offline map in the logging flow needs a provider that allows it (OpenFreeMap allows small user-started downloads; Thunderforest allows on-device caching) or self-hosted PMTiles.
7. **Satellite or aerial imagery.** Is it wanted? Free and keyless sources found: USGS (US only). Elsewhere it means a keyed or proprietary provider through the custom-URL field.
8. **Leaflet 2.0 timing.** When 2.0 goes stable, move to `leaflet-global.js` or to script modules (`viewScriptModule`)? This depends on how creel builds its front-end JS (#15).
9. **Self-hosted PMTiles.** Is it worth supporting as an advanced preset? Owners would need to make a regional extract, upload a large file outside the Media Library, and have a host that serves Range requests.
10. **Nautical overlays** (for example OpenSeaMap seamarks). The tiles are CC-BY-SA per its FAQ, but no usage policy for its tile server was found. Check before offering it.
