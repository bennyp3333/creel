# Front-end toolchain options: build tools, interactivity and where photo metadata is read

Research for [#28](https://github.com/bennyp3333/creel/issues/28). It feeds the grilling [Front-end toolchain: which languages, build tools and libraries does creel use?](https://github.com/bennyp3333/creel/issues/29). Researched 2026-12-11 against WordPress 7.2.0 (core source pinned to the `7.2.0` tag of wordpress-develop, built files from the `7.2` tag of the WordPress mirror), Gutenberg's `wp/7.2` branch (source and Block Editor Handbook pages), `@wordpress/scripts` 37.3.0, Leaflet 1.9.4 and 2.0.0-beta.6, Leaflet.heat 1.0.1, ExifReader 4.58.0, exifr 7.1.3, PHP source at the `php-8.2.36`, `php-8.4.28` and `php-8.5.0` tags, Debian 12 and 13 package pages, MDN, caniuse and MDN's browser-compat data, and the FSF licence list. Prior art: Out of the Block: OpenStreetMap 2.13.1, Leaflet Map 3.4.8, Big File Uploads 2.2.3, WooCommerce 11.3.2's product filters, and core's Query and Navigation blocks. File sizes were measured by downloading each file and compressing it with `gzip -9`. Nothing was built or run in a browser; claims that need a real test are listed under Open questions.

This is research, not a decision. A later grilling ticket decides with the owner.

## Answer

**Bottom line.** creel needs PHP, JavaScript and CSS, and one build tool. Most of its blocks need no JavaScript at all: WordPress 7.0's PHP-only blocks get a settings panel and a preview drawn by the server. Two parts are small apps, and they are easier to keep working in React with WordPress's own components: the Map block's view in the editor (a live map, for "Use the map's current view") and photo import. Those two need a build. `@wordpress/scripts`, which creel already uses for JavaScript tests ([#5][creel-5]), is that build. Everything else is plain JavaScript added on top of HTML that PHP draws, so filters, Load more and the map's links still work without JavaScript. Photo metadata is read twice: in the browser before upload, to plan the groups and skip duplicates, and in PHP as each file arrives, which gives the values creel saves.

**Recommendation** (for the grilling to accept or reject):

1. **Languages:** PHP, JavaScript and CSS, plus HTML inside PHP templates and JSON in each block's `block.json`. JSX (HTML-like tags inside JavaScript, used by React) appears only in the two React parts. No TypeScript, Sass or second framework.
2. **One build tool: `@wordpress/scripts`** (`wp-scripts`), on Node 24 or 26 LTS. `npm start` (while editing) and `npm run build` turn `src/` into `build/`. The same tool runs the JavaScript tests, checks every library's licence (`check-licenses --prod --gpl2`) and can make the plugin zip. All of creel's JavaScript goes through it, even the plain parts, so there's one rule and WordPress's dependency lists are written automatically. GitHub Actions builds the release zip. `build/` and `node_modules/` aren't committed, and the Debian server never needs Node.
3. **Libraries creel bundles** (no CDN): **Leaflet 1.9.4** and **Leaflet.heat 1.0.1** (with simpleheat 1.0 inside), all BSD-2-Clause, for the maps; **ExifReader 4.x** (MPL-2.0) for reading photo metadata in the browser. That's the whole list. Uploading in pieces, swiping, hold-and-drag and "Use this frame" use the browser's own features, as the prototype did. React, `@wordpress/components`, `@wordpress/api-fetch` and `@wordpress/i18n` come from WordPress core and aren't bundled.
4. **Public pages:** plain JavaScript that improves pages PHP has already drawn (no Interactivity API, no React on the site). Every filter is a real form and every "Load more" a real link.
5. **Photo metadata:** a first look in the browser (ExifReader for photos, a small creel reader of the MP4 header for a video's start and end), then the stored values from PHP's `exif_read_data()` for photos and ffprobe for videos, on the server.

**Which part uses what**

| Part | Written as | Built by wp-scripts? | Bundled libraries | From WordPress core |
|---|---|---|---|---|
| Section blocks: Catch facts, Photos & videos, Notes, Gear used, Fishing session, Session details, Species details, Gear list | PHP-only blocks: `block.json` plus `render.php` (section 1) | No | none | colour, typography and spacing controls (block supports) |
| Catch list block, Catches page and Sessions list | PHP-only block. Plain JavaScript for Load more, the filter drop-downs, chips and Sort (section 3.2) | The JavaScript, yes | none | – |
| Map block, on the site | PHP draws the box, the filter panel, the legend and a "List them" link. Plain JavaScript draws the map, the shading and the popups | Yes | Leaflet, Leaflet.heat | – |
| Map block, in the post and Site Editors | React edit component with a live map, using the copy of Leaflet loaded inside the editor frame (section 2) | Yes | Leaflet, Leaflet.heat | block editor, components |
| Settings › creel › Maps (with live preview) | PHP Settings API form, plus the same plain-JavaScript map code for the preview | Yes | Leaflet, Leaflet.heat | – |
| Private exact map in wp-admin | PHP page plus the plain-JavaScript map code | Yes | Leaflet | api-fetch |
| Catch and session edit screens (classic screen, meta boxes) | PHP. Plain JavaScript for the Photos & videos box (creel's uploader) and "Use this frame" | Yes | none | api-fetch |
| Gear edit screen: shop links | PHP. Plain JavaScript ticks "Affiliate link" as the address is typed | Yes | none | – |
| Photo import: Upload, Groups, Fill in, Finish catches | React app with WordPress components. The uploader, the grouping and the metadata reader are plain modules with no screen of their own | Yes | ExifReader | element (React), components, api-fetch, i18n |
| Reading metadata on the server | PHP `exif_read_data()` for photos, ffprobe for videos ([#25][creel-25]) | – | – | PHP's `exif` extension |

**What it costs.** On the PC: Node and npm, which the tests already need, and `npm start` running while JavaScript is edited. On the site: a Map page loads about 48 KB of Leaflet, the heat layer and Leaflet's CSS (compressed), plus creel's own few KB. The Catches page loads only creel's few KB. In wp-admin, React and the components are WordPress's own copies, so creel adds only its own code (section 3.5).

**Alternatives the grilling can pick instead:**

- **No build at all.** Possible: PHP-only blocks, the Map block's editor code written without JSX (`wp.element.createElement` calls and a hand-written dependency file), and photo import in plain JavaScript like the prototype. It saves the build step but costs readable editor code and WordPress's ready-made components, and every script's dependency list is kept by hand (sections 1.4 and 4.2).
- **The Interactivity API on the public pages.** WordPress's own system for interactive blocks, and what WooCommerce's product filters use. It's a reasonable choice, but it brings a second way of writing front-end code, and Leaflet and "Load more" sit outside what it does for you (section 3.3).
- **Server-only metadata reading.** One reader instead of two, and no ExifReader. But a catch's group could only be known once every neighbouring file had uploaded, and duplicates would be uploaded before being skipped (section 5.6).

The rest of this file gives the evidence.

---

## Words used here

- **Block:** a piece of a page the owner places and arranges in the editor, such as creel's Map or Catch list. Each has a `block.json` file that describes it.
- **PHP-only block:** a block WordPress 7.0 can show in the editor with no JavaScript of its own (section 1).
- **Editor canvas, iframe:** the post editor and the Site Editor draw the page being edited inside an iframe, a page within the page, with its own `document` and `window`. The editor's toolbars and sidebars live outside it, in wp-admin's own window.
- **Build step:** a tool that turns source files into the files the browser loads: JSX into plain JavaScript, many files into one, minified. Here it's `wp-scripts`.
- **Bundle size:** how much JavaScript a page downloads. Sizes below are "raw / gzip" (gzip is how servers usually compress files on the way).
- **Progressive enhancement:** the page works as plain HTML forms and links, and JavaScript makes it nicer where it runs.
- **React:** the JavaScript library the WordPress editor is built with. **`@wordpress/components`:** WordPress's ready-made React controls (buttons, text fields, drop-downs).
- **Interactivity API:** WordPress's system for interactive blocks on the public site: `data-wp-…` attributes in the HTML plus a small JavaScript "store" (section 3.3).
- **EXIF:** the metadata block inside a photo file: capture time, GPS, camera.

## 1. Blocks without a build

### 1.1 What a PHP-only block is

- WordPress 7.0 lets a plugin register a block with `register_block_type()`, a render callback and `'supports' => array( 'autoRegister' => true )`. Such blocks "will automatically appear in the editor without requiring any JavaScript registration" ([dev note][mk-php-only]). The handbook adds that they "use `ServerSideRender`" ([block supports][hb-autoregister]).
- The dev note aims them at "blocks that only need server-side rendering and aren't meant to be highly interactive" ([dev note][mk-php-only]).
- How it works: core lists every block that has the flag and a render callback in `window.__unstableAutoRegisterBlocks` ([blocks.php][src-auto-register-enqueue]). The block library then registers each one with a ready-made edit function ([index.jsx][gb-auto-register-edit]).
- A `block.json` with `"autoRegister": true` works too, as Gutenberg's own test file shows ([fixture][gb-fixture-blockjson]). When `block.json` names a `render` file, WordPress turns it into the render callback ([blocks.php][src-render-file]). So each creel section block can be a folder with `block.json` and `render.php`, and no JavaScript.

### 1.2 Settings in the editor sidebar

- Attributes (a block's saved settings) of type `string`, `number`, `integer` or `boolean` get a control automatically. Other types are skipped, as are attributes read from the HTML (`source`) and internal ones (`role: local`) ([auto-register.php][src-auto-register]).
- The controls appear in a "Settings" panel, drawn with WordPress's DataForm ([auto-inspector-controls.tsx][gb-auto-controls]). A string becomes a text field, and a string with an `enum` (a fixed list of values) becomes a choice. Each attribute can carry a `label` ([dev note][mk-php-only]).
- **Limit:** a choice's options are labelled with their raw values: `label: String( value )` ([generate-fields-from-attributes.ts][gb-fields]). A Sort choice would read `newest`, `oldest`, `heaviest`, not "Newest first", and can't be translated. The same code is on Gutenberg's trunk today.
- **Block supports work.** Gutenberg's end-to-end test registers a PHP-only block with background-colour support, picks a colour in the sidebar and checks the preview changes ([test plugin][gb-ssr-e2e-plugin], [test][gb-ssr-e2e-spec]). So the colour, typography and spacing controls asked for in [#15][creel-15] are available without JavaScript.

### 1.3 Previews in the post and Site Editors

- Each change sends a request (slightly delayed, to batch typing) to `/wp/v2/block-renderer/<block>`. The block shows "Loading…" until the HTML comes back ([hook.ts][gb-ssr-hook], [index.jsx][gb-auto-register-edit]).
- Before showing that HTML, the editor removes every `<script>` element and every `on…` attribute ([safe-html.ts][gb-safe-html], [html-renderer.jsx][gb-html-renderer]). It also marks the preview inert, so links, buttons and fields in it can't be used ([use-disabled][gb-use-disabled], [index.jsx][gb-auto-register-edit]). A block's front-end scripts (`viewScript`) don't load in the editor at all ([block metadata][hb-block-metadata]).
- So a PHP-only block's preview is a still picture of its HTML. That's right for Catch facts or a Catch list. A map would be an empty box.
- The preview gets the post's ID on every render. A 2026 bug where only the first render got it is closed ([gutenberg#78619][gb-78619]), and the 7.2 code passes the ID each time ([index.jsx][gb-auto-register-edit]).

### 1.4 When a block still needs JavaScript, and whether that means a build

- **JavaScript is needed** for anything the preview must *do* (a map you can pan), for any control other than a text field, number, toggle or choice (a colour picker, a slider, a "Use the map's current view" button, a species picker), for toolbar buttons, and for blocks inside blocks. The dev note says inner blocks have "no clear vision" yet, and media and rich-text attributes aren't supported ([dev note][mk-php-only]).
- **JavaScript doesn't strictly need a build.** The handbook describes working "directly with WordPress's JavaScript APIs through the global `wp` object", on one condition: "you must manually manage script dependencies" ([handbook][hb-js-no-build]). Without a build there's no JSX either, so the editor code is nested `wp.element.createElement( … )` calls.
- **What the build adds:** JSX, a generated `index.asset.php` that lists each script's WordPress dependencies, minifying, and WordPress's own copies of React and its packages instead of bundled ones ([handbook][hb-js-no-build], [wp-scripts default config][hb-wp-scripts-config]).
- The usual no-build JSX substitute, `htm`, is Apache-2.0 ([repo][htm-repo]). The FSF says Apache-2.0 "is not compatible with GPL version 2" ([FSF][fsf-apache2]), so it would tie creel's combined code to GPLv3. Avoid it.

### 1.5 Which of creel's blocks fit

| Block | Settings it needs | PHP-only? |
|---|---|---|
| Catch facts, Photos & videos, Notes, Gear used, Fishing session, Session details, Species details, Gear list | few or none, plus colour, typography and spacing | Yes |
| Catch list | which catches (featured only, this session, species or location), how many, order, Photo cards or List, card shape | Yes, if raw-value choice labels such as `newest` or `3:4` are acceptable (Open question 2) |
| Map | base map, colours and water (each with "Site default"), shading colour (Classic or a custom colour), shading strength, height, starting view with "Use the map's current view", filter panel, buttons and zooming ([#26][creel-26]) | **No.** The custom colour wants a colour picker, strength a slider, and the starting view a live map and a button |

The Map block is still drawn by PHP on the site, as [#15][creel-15] decided. Only its editor view is JavaScript.

## 2. The Map block in the iframed editors

### 2.1 Both editors are iframes

- "The Site Editor always uses an iframe" ([enqueueing guide][hb-enqueue-editor]). Since 7.1, "the post editor is always iframed, regardless of the theme type" or any block's version ([7.1 dev note][mk-iframe-71]).
- "Editor scripts are loaded in the admin page", while the content is in the iframe, which has "a different `document` and `window`" ([iframe guide][hb-iframe-migration]).

### 2.2 Which scripts load inside the iframe

- WordPress collects what's enqueued on the `enqueue_block_assets` hook, without the editor's own scripts, and prints it into the iframe ([block-editor.php][src-iframe-assets]). Each block's `script` and `style` files are enqueued on that hook ([script-loader.php][src-block-assets], [default-filters.php][src-default-filters]).
- In `block.json`: `editorScript` loads "only… in the context of the editor"; `script` loads "both in the editor and when viewing the content"; `viewScript` and `viewScriptModule` load only on the site ([block metadata][hb-block-metadata]).
- The handbook's advice for a library that uses the global `window` or `document`: "you can use the script that is loaded inside the iframe… You can use `defaultView` to access the script", checking first that it has loaded. It adds that "ideally you shouldn't use scripts loaded in the iframe at all", and that the real fix is a library that takes `ownerDocument` and `defaultView` from the element it's given ([iframe guide][hb-iframe-migration]).

### 2.3 What goes wrong with Leaflet 1.9 run from wp-admin's window

Out of the Block: OpenStreetMap draws a Leaflet 1.9.4 map in the editor with react-leaflet, from the parent window. Its `IframeMouseFix` component documents three problems ([IframeMouseFix.js][ootb-iframe-fix]):

- every drag "jumped by the iframe's offset";
- `mouseup` isn't passed on, "so a drag never ended", and Leaflet then refused to start another;
- "the block wrapper is draggable, so pressing and moving inside the map also started an HTML5 block drag".

Its fix reaches into Leaflet's private `L.Draggable._dragging` and "silently stops" working if an upgrade renames it ([IframeMouseFix.js][ootb-iframe-fix]). It also turns dragging off in template parts ([LeafletMap.js][ootb-leafletmap]).

Leaflet 2.0 listens for pointer moves on the map's own document and uses pointer capture ([#10133][leaflet-10133], [#10150][leaflet-10150]), to "support dragging in maps opened in another window" ([2.0 beta 1][leaflet-2b1]). That may fix the first two problems. But 2.0 is still in beta: beta 6 came out on 2026-12-03 with more breaking changes, and 1.9.4 (2023-05-18) is the latest stable release ([beta 6][leaflet-2b6], [releases][leaflet-releases]).

### 2.4 Options for the Map block in the editor

| Option | How | Trade-off |
|---|---|---|
| **A. Live map from the iframe's own Leaflet** (recommended, to prototype) | List Leaflet, Leaflet.heat and their CSS in `block.json` `script` and `style`, so they load in the iframe and on the site. The React edit component takes `element.ownerDocument.defaultView.L` and builds the map with it. "Use the map's current view" copies the map's centre and zoom into the block's settings | That Leaflet's own `document` is the iframe's, so its drag listeners should be in the right place (reasoning, untested). The block-drag clash may remain. Turn off wheel zoom in the editor, so scrolling the page doesn't zoom |
| B. Live map from wp-admin's window, with OOTB's fixes | As OOTB does | Depends on Leaflet's private code |
| C. Placeholder in the canvas, plus a "Choose starting view" button | The button opens a modal window in wp-admin's own page with a map to pan and zoom, then Save | No iframe involved at all, so it's the safe fallback. The canvas shows a still image or the cells without panning |
| D. Placeholder only | A box saying "Map" | "A view I choose" would need typed coordinates. That contradicts [#26][creel-26] |

A or C both need the JavaScript edit component, so the Map block needs a build (or hand-written editor code, section 1.4).

## 3. Interactivity on the public pages

### 3.1 What the pages need

As decided in [#17][creel-17] and [#26][creel-26]:

- Filter drop-downs (species, location, year; each multi-select with counts), removable chips, "Clear all" and Sort. On the phone, a Filters button that opens a full-screen sheet with "Show N catches".
- Filters live in the address (`/catches/?species=walleye&year=2025`), carry over between the Map and Catches pages, and still work as plain links without JavaScript.
- Load more: underneath, a plain link to the next page, so Back returns to the same place.
- The Map page: Leaflet, Soft shading from cell centres, cell popups with the four newest catches, and "See all N in the list →".

### 3.2 Plain JavaScript (recommended)

- **No JavaScript:** PHP draws everything. The filters are a form that sends its choices in the address (`method="get"`). A drop-down with checkboxes can be a `<details>` element, which opens and closes without script ([MDN][mdn-details]). Both pages read the same address parameters, and PHP writes them into the "List them →" and "See these on the map →" links, so the filters carry over with no JavaScript at all (reasoning, from [#17][creel-17]'s decisions).
- **With JavaScript:** a change applies at once. The script fetches the new address, picks the list out of the returned HTML with `DOMParser` ([MDN][mdn-domparser]) and swaps it in. Load more appends the next page's cards the same way. So PHP stays the only place that draws a card. The map script fetches cells from creel's REST endpoint, redraws the heat layer and fetches a cell's four newest catches when it's clicked.
- **Loading:** on block themes, WordPress loads a block's scripts only on pages where the block appears ([theme.php][src-block-theme-defaults], [script-loader.php][src-on-demand]).
- **Cost:** no runtime library. creel's own code for these pages should be a few KB (an estimate; nothing is written yet). Map pages add Leaflet and the heat layer (section 3.5).

### 3.3 The Interactivity API

- **What it is:** "Preact combined with Preact Signals", HTML directives (`data-wp-…` attributes) "understood by both the client and server", and server-side processing of them ([FAQ][hb-iapi-faq]). It's been in core since 6.5 ([README][hb-iapi-readme]).
- **Fit for the filters:** its router "fetches the new page", replaces only "router regions" and updates history ([client-side navigation][hb-iapi-csn]). Core's Query block uses it for its paging ([query.php][src-query-block]), and WooCommerce's product filters call the router's `navigate()` when a filter changes ([frontend.ts][woo-filters]). That's the closest prior art to creel's filters.
- **Poor fits:** the router *replaces* a region, while Load more *appends* cards, so that part is custom code anyway (reasoning). Leaflet manages its own HTML, so it would sit in a `data-wp-init` callback, which runs once when the element is created ([directives][hb-iapi-directives]). WordPress's experimental full-page navigation needs "every interactive element on the page" to use the API, "not jQuery or other libraries" ([client-side navigation][hb-iapi-csn]).
- **Build:** a script module's dependencies come from its `.asset.php` file ([blocks.php][src-module-id]). Without a build, creel would write that file by hand. With wp-scripts, the build needs the `--experimental-modules` flag ([README][hb-iapi-readme]). Script modules also print in wp-admin ([class-wp-script-modules.php][src-script-modules-admin]).
- **Cost:** in WordPress 7.2 the runtime is 46 KB raw, 17 KB gzipped, and the router a further 29 KB / 13 KB, which is "only fetched when needed" ([client-side navigation][hb-iapi-csn]). The FAQ's "~10 KB" is out of date. The runtime is often on the page already: core's Navigation block uses it for a mobile menu or submenus ([navigation.php][src-nav-block]).
- **Learning cost:** directives, a store with state, actions and callbacks, state set from PHP, and router regions. It's a second way of writing front-end code alongside Leaflet's ordinary JavaScript.

### 3.4 React on the public pages

The Interactivity API's own FAQ argues against it: React "doesn't work smoothly with server rendering in PHP", and rendering a block in both "results in a poor developer experience because the logic has to be duplicated" ([FAQ][hb-iapi-faq]). It would also add React and ReactDOM, 47 KB gzipped, to every page with a creel block. Not recommended.

### 3.5 Sizes

| File | Raw | Gzip |
|---|---|---|
| Leaflet 1.9.4 `leaflet.js` | 148 KB | 42 KB |
| Leaflet 1.9.4 `leaflet.css` | 15 KB | 3.6 KB |
| Leaflet 2.0.0-beta.6 `leaflet-global.js` | 149 KB | 43 KB |
| Leaflet.heat 1.0.1 `leaflet-heat-global.js` (simpleheat inside) | 5.8 KB | 2.5 KB |
| Interactivity API runtime (WordPress 7.2) | 46 KB | 17 KB |
| Interactivity router (WordPress 7.2) | 29 KB | 13 KB |
| React + ReactDOM (WordPress 7.2) | 143 KB | 47 KB |
| `@wordpress/components` (WordPress 7.2, wp-admin only) | 1.8 MB | 369 KB |
| ExifReader 4.58.0, full browser build | 164 KB | 50 KB |
| exifr 7.1.3, "mini" build | 29 KB | 9 KB |
| SortableJS 1.15.7 (not needed) | 45 KB | 15 KB |

WordPress files come from the `7.2` tag of the WordPress mirror ([interactivity][built-iapi], [router][built-router], [React][built-react], [ReactDOM][built-react-dom], [components][built-components]). Libraries come from their npm packages through jsDelivr. ExifReader's own composable reader for "the date and the GPS position of JPEG files" is about 12 KiB Brotli-compressed ([README][exifreader-readme]).

### 3.6 Leaflet and the heat layer

- **Leaflet 1.9.4** is the stable release; 2.0 is in beta (section 2.3). Leaflet is BSD-2-Clause ([LICENSE][leaflet-license]).
- **Leaflet.heat** was rewritten as 1.0.0 on 2026-11-03: an ES module, "Requires Leaflet 1.9 or 2.0", much faster redraws, and a plain-script build `dist/leaflet-heat-global.js` that "sets `L.HeatLayer` (and `L.heatLayer` on Leaflet 1.x)" ([1.0.0][heat-100], [README][heat-readme]). 1.0.1 (2026-11-13) makes the heat move with the map during pinch zoom ([1.0.1][heat-101]). It depends on simpleheat 1.0 ([package.json][heat-pkg]). Both are BSD-2-Clause ([Leaflet.heat LICENSE][heat-license], [simpleheat][simpleheat-repo]).
- The prototypes used Leaflet.heat 0.2.0 from a CDN. 1.0.1 fits creel better: it's maintained again, it works with both Leaflet versions, and it has a plain-script build, so no module setup is needed.
- Leaflet stays one separate file (one script handle), used by the site, the editor frame and wp-admin, rather than being copied into each of creel's scripts. It's copied from npm into `build/` (OOTB copies it in a `postinstall` step, [package.json][ootb-package]).

## 4. wp-admin screens

### 4.1 What photo import needs, piece by piece

| Need ([#19][creel-19], [#27][creel-27]) | Browser feature | Library needed? |
|---|---|---|
| Pick files | `<input type="file" multiple>` | No |
| Send each file on its own, with a progress bar | `XMLHttpRequest`, whose `upload` object reports `progress` ([MDN][mdn-xhr-upload]). `fetch()` has no upload progress yet: the proposal for observing a fetch is still open ([whatwg/fetch#607][whatwg-fetch-607]) | No |
| Videos in 16 MB pieces, resumed after a failure | `Blob.slice()` cuts a piece out of a file ([MDN][mdn-blob-slice]). creel's REST route reports how many bytes it holds, and the uploader carries on from there | No. tus-js-client (MIT) exists, but needs a tus server on the PHP side |
| Prove each request to creel's REST routes comes from the logged-in owner | The `wp_rest` nonce in the `X-WP-Nonce` header. WordPress's api-fetch adds it by itself ([REST authentication][hb-rest-auth]) | From core |
| A live list with problem files first | Drawing from state | React or plain |
| Groups: a timeline with split, join, move and delete | Drawing from state | React or plain |
| Swiped 3:4 photo box | CSS scroll snap ([MDN][mdn-scroll-snap]), as in the prototype | No |
| Hold and drag to reorder | Pointer events with `setPointerCapture()` ([MDN][mdn-pointer-capture]), as in the prototype. It worked on the owner's phone ([#27][creel-27]) | No. SortableJS (MIT, 15 KB) if needed |
| Tab skips the species chips, Enter means Next | `tabindex="-1"` on the chips, a key handler, and `enterkeyhint="next"` for phone keyboards ([MDN][mdn-enterkeyhint]) | No |
| Species search box with suggestions | `ComboboxControl` in `@wordpress/components` ([index.ts][gb-components-index]), or a plain input | From core, if React |
| Video player for "Use this frame" | `<video controls>`. `currentTime` is "an approximation of the current playback position" ([MDN][mdn-currenttime]). `requestVideoFrameCallback()` gives the shown frame's exact `mediaTime` ([MDN][mdn-rvfc]) in Chrome 83+, Safari 15.4+ and Firefox 132+ ([browser data][bcd-rvfc]). The page sends that time, and ffmpeg grabs the frame on the server ([#25][creel-25]) | No |
| Read time and GPS before upload | Section 5 | ExifReader |

So photo import needs one library (for EXIF). The rest is about how the screens are drawn.

### 4.2 Plain JavaScript, React or the Interactivity API for photo import

- **The prototype** is one HTML file of plain JavaScript. It rebuilds each screen from text templates (`innerHTML`) and escapes every value by hand with an `esc()` helper ([prototype][proto-import]). It answered its question well. As a base for the real thing, though, each rebuild replaces the form, so code must put the cursor and focus back. And one missed `esc()` lets a file name inject HTML (reasoning).
- **React with `@wordpress/components`** is the handbook's way to build a plugin's admin page: "output an HTML element with a unique id", then enqueue the build with the dependencies listed in `build/index.asset.php`, so "you'll never have to update them" ([developer blog][devblog-react-admin]). The build uses WordPress's own React and packages rather than bundling them ([wp-scripts default config][hb-wp-scripts-config]). That's React 18.3.1 in WordPress 7.2 ([package.json][src-wp-package]). The components include `ComboboxControl`, `FormTokenField`, `Button`, `Notice`, `Modal`, `ProgressBar`, `DropZone` and `FormFileUpload` ([index.ts][gb-components-index]). React redraws only what changed, so focus and typing survive (reasoning). Nobody has yet checked how the components look at phone size (Open question 12).
- **The Interactivity API in wp-admin** is possible: its modules print there ([class-wp-script-modules.php][src-script-modules-admin]), and it's "not limited to blocks" ([FAQ][hb-iapi-faq]). But it's built to improve HTML the server already drew, while photo import's file list exists only in the browser until upload. It has no component library either. Not recommended.
- **Recommended:** React with WordPress's components for the screens. The uploader, the grouping rule and the metadata reader are plain JavaScript modules with no screen, so Vitest tests them ([#5][creel-5]) and the catch edit screen reuses the uploader.

### 4.3 Uploading in pieces: prior art

- Core's uploader is Plupload 2.1.9, which has a `chunk_size` option ([plupload.js][src-plupload]). Big File Uploads hooks it and adds its own piece receiver on admin-ajax ([source][bfu-src]).
- WordPress 7.2 sends Media Library uploads through a new browser pipeline in Chrome. It handles images only, one request per file, with no chunking ([7.2 media][mk-media-72], [7.1][mk-csmp-71]). Big File Uploads turns it off because "That skips our chunker, so anything over the host limit fails" ([source][bfu-src]).
- So creel's uploader is its own small plain-JavaScript module talking to its own REST route, as the videos research proposed ([#25][creel-25]).

### 4.4 Settings › creel › Maps and the private map

- Settings pages are usually built with WordPress's Settings API, a PHP form ([handbook][hb-settings-api]). The live preview is the same plain-JavaScript map code as the site, listening to the form's fields. No iframe is involved, so section 2's problems don't apply.
- The private exact map is a wp-admin page with the same map code and markers instead of shading. Leaflet.markercluster (MIT) is available if a few hundred markers prove too many (Open question 10).

### 4.5 The classic edit screens

- Meta boxes are PHP ([handbook][hb-meta-boxes]) and need no build themselves ([#14][creel-14]).
- **Affiliate link tick ([#23][creel-23]):** a small script listens to the address field's `input` event, which fires on every keystroke ([MDN][mdn-input-event]), and ticks the box for `tag=` or `amzn.to`. "The last link to this shop was ticked" comes from data PHP prints into the page. A tick the owner changes by hand is left alone.
- **Photos & videos box:** uses the same uploader module as photo import, since WordPress's own uploader stops at the server's 128 MB ([#25][creel-25]).
- **"Use this frame":** the same small player module as photo import.

## 5. Reading photo metadata

### 5.1 What's already decided

- Each file uploads on its own and goes into a draft catch the moment it arrives. Files within 5 minutes of the one before join the same catch, and a video counts from start to end ([#19][creel-19]).
- The owner can open Groups while files still upload ([#27][creel-27]).
- A file creel already has is skipped, by capture moment (to 1/100 s), the camera's `ImageUniqueID` or identical contents. A skipped copy with GPS fills an empty position ([#19][creel-19]).
- On every image upload, creel reads what it needs, then strips the metadata, "so no unstripped file is ever reachable, even briefly" ([#12][creel-12]). Photos added on a catch's edit screen also fill its empty date, time and position ([#16][creel-16]).
- Video metadata is read on the server with ffmpeg ([#25][creel-25]).

So the server must read every file anyway. The question is whether the browser also reads before upload.

### 5.2 In PHP

- **Installed on Debian:** `exif.so` ships in `php8.2-common` (Debian 12) and `php8.4-common` (Debian 13) ([12][deb12-common-files], [13][deb13-common-files]). `php8.2-fpm` and `php8.4-fpm` depend on exactly that package ([12][deb12-fpm], [13][deb13-fpm]). WordPress's Site Health lists `exif` as an optional module ([class-wp-site-health.php][src-site-health-exif]).
- **On the owner's PC:** the creel site's PHP settings in Local (`conf/php/php.ini.hbs`) load `php_exif.dll` (checked on 2026-12-11).
- **What `exif_read_data()` returns on PHP 8.2 and 8.4:** `DateTimeOriginal`, `SubSecTimeOriginal`, `ImageUniqueID` and the GPS tags (`GPSLatitude` and so on) ([8.2.36][php-8236-tags], [8.4.28][php-8428-tags]). It takes a file path or an open stream ([manual][php-exif-read-data]).
- **Gap 1, the UTC offset:** before PHP 8.5, `OffsetTimeOriginal` comes back under the key `UndefinedTag:0x9011` ([manual][php-exif-read-data], [8.4.28 source][php-8428-undef]). It's still readable, just under that name.
- **Gap 2, HEIC:** PHP 8.2 and 8.4 read EXIF from "JPEG, TIFF" only ([8.4.28][php-8428-types]). Support for HEIF files was added in PHP 8.5.0 (2025-11-20), along with names for the offset tags ([NEWS][php-news-850]). Neither Debian 12 nor 13 has PHP 8.5.
- **WordPress's own reader doesn't help:** `wp_read_image_metadata()` reads JPEG and TIFF, takes its time from `DateTimeDigitized` and ignores GPS ([image.php][src-read-image-meta]). creel calls `exif_read_data()` itself.

### 5.3 In the browser

| | ExifReader | exifr |
|---|---|---|
| Version, date | 4.58.0, 2026-12-09 ([releases][exifreader-release]) | 7.1.3, 2021-08-05, the last release ([releases][exifr-release]) |
| Licence | MPL-2.0 | MIT |
| Formats | "JPEG, JPEG XL, TIFF, PNG, HEIC, AVIF, WebP, and GIF" ([README][exifreader-readme]) | ".jpg, .tif, .png, .heic, .avif, .iiq" ([README][exifr-readme]) |
| Reads only what it needs | `length: 'auto'` "reads only the bytes that contain metadata" ([README][exifreader-readme]) | reads the start of the file in chunks ([README][exifr-readme]) |
| Knows `OffsetTimeOriginal`, `SubSecTimeOriginal`, `ImageUniqueID` | Yes ([tag names][exifreader-tags]) | Yes ([tag names][exifr-keys]) |
| Size | full build 164 KB / 50 KB gzip; composed date-and-GPS reader about 12 KiB ([README][exifreader-readme]) | mini build 29 KB / 9 KB gzip |

- ExifReader is recommended: it's maintained, it reads HEIC, and its licence is GPL-compatible (section 6). With wp-scripts, creel can use the small composed reader.
- **On the phone**, the browser removes GPS from picked photos ([#18][creel-18]), but capture times remain, so grouping and duplicate checks still work there.
- **Identical contents:** hashing a file in the browser needs `crypto.subtle.digest()`, which is "available only in secure contexts (HTTPS)" and needs the whole file in memory ([MDN][mdn-digest]). Plain `http://` addresses other than `localhost` aren't secure contexts ([MDN][mdn-secure-contexts]), so it wouldn't work on `http://creel.local` or on a home-network-only site without HTTPS. Hash on the server instead, after upload.

### 5.4 Videos in the browser, for grouping only

- Neither EXIF library reads MP4 or MOV: their format lists above have no video.
- Grouping needs a video's start and end. A phone video's movie header box (`mvhd`) holds its duration and a creation time. On the owner's phone that creation time is the *end* of recording, in UTC ([#18][creel-18]), so start = end − duration. A creel reader that finds that one box near the start or end of the file is small (reasoning: an estimate of tens of lines). Alternatives: mp4box.js (BSD-3-Clause, [repo][mp4box-repo]) or mediainfo.js (BSD-2-Clause, WebAssembly, 4.5 MB unpacked, [repo][mediainfo-repo]).
- The file name (`YYYYMMDD_HHMMSS.mp4`, local start time) is the fallback, as [#19][creel-19] decided. ffprobe on the server stays the source of the saved values ([#25][creel-25]).

### 5.5 HEIC

- In the browser, both libraries read HEIC metadata. Chrome, Edge, Firefox and Samsung Internet can't show HEIC images, while Safari can ([caniuse data][caniuse-heif]). So an HEIC file has no thumbnail in creel's import screen on the PC until the server makes one.
- On the server, PHP 8.2 and 8.4 can't read its EXIF (section 5.2). Debian 13's ImageMagick library links libheif ([package][deb13-magick]). WordPress makes sub-sizes from HEIC files since 6.7, when its image editor can ([image.php][src-heic-meta]).
- The owner's phone shoots JPEG ([#18][creel-18]). HEIC matters for other anglers' iPhones (Open question 5).

### 5.6 Recommendation: read in both places

| | Browser (before upload) | Server (as each file arrives) |
|---|---|---|
| Photos | ExifReader: time, sub-seconds, UTC offset, `ImageUniqueID`, GPS | `exif_read_data()`: the same fields, saved on the catch |
| Videos | creel's `mvhd` reader, or the file name: start and end | ffprobe: time, offset, position ([#25][creel-25]) |
| Used for | sorting, the 5-minute groups, the Groups timeline while files upload, asking the server "which of these do you already have?" so duplicates aren't sent | the saved date, time, offset and position; files from the edit screen and elsewhere; the identical-contents check |
| If they disagree | – | The server wins, and the group is checked again |

**Why both:** a catch's group depends on its neighbours' times. A file "goes into a draft catch the moment it arrives" ([#19][creel-19]), and Groups opens before uploads finish ([#27][creel-27]). Both need every file's time before the files themselves arrive. With server-only reading, drafts would be created and then merged as neighbours arrived, Groups would fill in gradually, and a re-imported year folder would send 2 GB before creel could say "already in creel".

**Why not browser-only:** [#12][creel-12] requires the server to read before stripping, and uploads from the edit screen and elsewhere don't pass through photo import.

## 6. Licences

creel is GPL-2.0-or-later, so everything it ships must be compatible with GPL version 2.

| Library | Version | Licence | Compatible with GPL-2.0-or-later? |
|---|---|---|---|
| Leaflet | 1.9.4 | BSD-2-Clause ([LICENSE][leaflet-license]) | Yes. The FSF calls the 2-clause BSD licence "compatible with the GNU GPL" ([FSF][fsf-freebsd]) |
| Leaflet.heat | 1.0.1 | BSD-2-Clause ([LICENSE][heat-license]) | Yes |
| simpleheat (inside Leaflet.heat) | 1.0.0 | BSD-2-Clause ([repo][simpleheat-repo]) | Yes |
| ExifReader | 4.58.0 | MPL-2.0 ([LICENSE][exifreader-license]) | Yes. MPL 2.0's section 3.3 "provides indirect compatibility" with GPL 2.0 and later, unless the code is marked "Incompatible With Secondary Licenses" ([FSF][fsf-mpl2], [MPL §3.3][exifreader-license]). A code search of ExifReader found that phrase only in its licence text, not as a notice on its files |
| exifr (alternative) | 7.1.3 | MIT | Yes. The FSF's "Expat" licence ([FSF][fsf-expat]) |
| mp4box.js (alternative) | 2.6.0 | BSD-3-Clause ([repo][mp4box-repo]) | Yes |
| mediainfo.js (alternative) | 0.3.9 | BSD-2-Clause ([repo][mediainfo-repo]) | Yes |
| Leaflet.markercluster (only if needed) | 2.0.0 | MIT ([repo][markercluster-repo]) | Yes |
| SortableJS, tus-js-client (not needed) | 1.15.7, 4.3.1 | MIT ([SortableJS][sortable-repo], [tus-js-client][tus-js-repo]) | Yes |
| htm (not to be used) | – | Apache-2.0 ([repo][htm-repo]) | **No** for GPL version 2 ([FSF][fsf-apache2]) |
| React, `@wordpress/*`, Preact | from core | MIT, GPL-2.0-or-later, MIT | Loaded from WordPress, not shipped by creel |

**Obligations:**

- **BSD:** "Redistributions in binary form must reproduce the above copyright notice" ([Leaflet.heat LICENSE][heat-license]). Ship each library's `LICENSE` file in the zip next to its code.
- **MPL:** a minified copy must come with a way to get ExifReader's source "by reasonable means" ([MPL §3.2][exifreader-license]). The tagged GitHub source covers this, and the GPL asks the same of creel's own code.
- **Checking:** `wp-scripts check-licenses --prod --gpl2` "validates that all dependencies of a project are compatible" ([wp-scripts][hb-wp-scripts]). Its list of GPL-2-compatible licences includes BSD-2-Clause, MIT and MPL-2.0 ([license.js][gb-license-list]). Run it in CI.

## 7. Prior art

| Plugin | Screens like creel's | Built with | Lesson |
|---|---|---|---|
| **Out of the Block: OpenStreetMap** 2.13.1 ([plugin][ootb-plugin]) | A Leaflet map block with a live map in the editor | `wp-scripts`, React and react-leaflet in the editor. Leaflet 1.9.4 is copied from npm and listed in `block.json` `script` ([package.json][ootb-package], [block.json][ootb-blockjson]) | A live Leaflet map in the iframed editor works, but run from wp-admin's window it needs a fix that depends on Leaflet's private code ([IframeMouseFix.js][ootb-iframe-fix]) |
| **Leaflet Map** 3.4.8 ([plugin][leaflet-map-plugin]) | Maps on the site, through shortcodes | Plain JavaScript, no build step (its `package.json` holds only Jest and Prettier). Leaflet comes from unpkg by default ([package.json][bozdoz-package], [settings][bozdoz-cdn]) | Plain JavaScript is enough for front-end maps. creel bundles Leaflet instead ([#6][creel-6]) |
| **Big File Uploads** 2.2.3 ([plugin][bfu-plugin]) | Large uploads in pieces | PHP plus core's Plupload, with its own piece receiver on admin-ajax ([source][bfu-src]) | It turns off WordPress 7.2's browser upload pipeline, which skips chunking |
| **WooCommerce** 11.3.2, product filters | Filters that change a list, kept in the address | Interactivity API with its router, written in TypeScript and built with webpack ([frontend.ts][woo-filters]) | The closest match to creel's filters, if the grilling picks the Interactivity API |
| **WordPress core**: Query block, Navigation block, media pipeline | Paging, menus, uploads | Interactivity API ([query.php][src-query-block], [navigation.php][src-nav-block]). The 7.1–7.2 upload pipeline runs wasm-vips in the browser, managed by the `@wordpress/upload-media` package ([7.1][mk-csmp-71]) | Core's interactive front-end blocks use the Interactivity API. Its upload pipeline is images only, with no pieces |

## 8. What the build costs to keep working

- **Node:** `@wordpress/scripts` 37.3.0 needs Node `^22.22.2 || ^24.15.0 || >=26.0.0` ([CHANGELOG][gb-scripts-changelog]).
- **Churn:** it had two breaking releases in four weeks this autumn. 36.0.0 (2026-09-23) switched the tests to Vitest, and 37.0.0 (2026-10-20) changed the development server ([CHANGELOG][gb-scripts-changelog]). Every major update is a small chore, though creel already carries it for the tests ([#5][creel-5]).
- **Where the build output goes:** `build/` goes into the release zip, which CI builds (`wp-scripts plugin-zip` can make it, [wp-scripts][hb-wp-scripts]). The install script installs the zip ([#21][creel-21]), so the server needs no Node.
- **Nextcloud:** keep `node_modules/` (tens of thousands of files) and `build/` (rewritten on every save while `npm start` runs) out of Nextcloud's sync, as the local-dev research advised ([local-dev research][research-local-dev]).
- **Minimum WordPress version:** PHP-only blocks need 7.0, and an always-iframed post editor arrived in 7.1 ([7.1 dev note][mk-iframe-71]). That's for the minimum-versions ticket.

---

## Open questions

These are for the grilling ([#29](https://github.com/bennyp3333/creel/issues/29)), or need a quick prototype or test.

1. **Map block in the editor: prototype option A.** With Leaflet taken from the editor frame (`ownerDocument.defaultView.L`), do drag, pinch and button zoom work in the post editor and the Site Editor, including inside a template part? Does pressing in the map start a block drag, as OOTB found? What should template thumbnails and pattern previews show? Gutenberg tracks "preview mode" under a private key, so a public way to detect it needs checking. If the answers are bad, use option C (a modal map).
2. **Raw choice labels on PHP-only blocks.** Is a Catch list sidebar that reads `newest` and `photo-cards` acceptable, or does the Catch list get a small JavaScript editor view too?
3. **Read metadata in both places (recommended), or on the server only?**
4. **Video start and end in the browser:** creel's own `mvhd` reader, mp4box.js, or the file name only? Test on the owner's Samsung clips and an iPhone clip.
5. **HEIC in the first release:** refuse it with a message, accept it through ImageMagick on the server (check `php-imagick` and libheif's HEVC decoder on Debian 12 and 13), or save the values the browser read? And what does WordPress keep of the original HEIC ([#12][creel-12]'s open point)?
6. **Identical-contents duplicates** found only after upload, on the server: acceptable? Capture moment and `ImageUniqueID` catch most of them before upload.
7. **Plain JavaScript or the Interactivity API on the public pages:** the owner's call.
8. **Resuming after the page was closed:** re-pick the same file and carry on from what the server holds (matched by name, size and capture moment), or start that file over?
9. **Leaflet 2.0:** move when it's stable? Does it alone fix the drag problems from wp-admin's window?
10. **Private exact map:** plain markers for 300+ catches, or Leaflet.markercluster?
11. **Folder layout:** do PHP-only blocks live in `src/` and get copied to `build/` (`wp-scripts build --webpack-copy-php`), or in a folder the build never touches?
12. **`@wordpress/components` at phone size:** try a Fill in mock-up on the Galaxy S23 before committing to it.

---

## Sources

creel decisions and earlier work

- `creel-5`: <https://github.com/bennyp3333/creel/issues/5>
- `creel-6`: <https://github.com/bennyp3333/creel/issues/6>
- `creel-12`: <https://github.com/bennyp3333/creel/issues/12>
- `creel-14`: <https://github.com/bennyp3333/creel/issues/14>
- `creel-15`: <https://github.com/bennyp3333/creel/issues/15>
- `creel-16`: <https://github.com/bennyp3333/creel/issues/16>
- `creel-17`: <https://github.com/bennyp3333/creel/issues/17>
- `creel-18`: <https://github.com/bennyp3333/creel/issues/18>
- `creel-19`: <https://github.com/bennyp3333/creel/issues/19>
- `creel-21`: <https://github.com/bennyp3333/creel/issues/21>
- `creel-23`: <https://github.com/bennyp3333/creel/issues/23>
- `creel-25`: <https://github.com/bennyp3333/creel/issues/25>
- `creel-26`: <https://github.com/bennyp3333/creel/issues/26>
- `creel-27`: <https://github.com/bennyp3333/creel/issues/27>
- `proto-import`: <https://github.com/bennyp3333/creel/blob/prototype/photo-import-screens/prototype/photo-import-screens/index.html>
- `research-local-dev`: <https://github.com/bennyp3333/creel/blob/research/local-dev-windows/docs/research/local-dev-windows.md>

WordPress core source (wordpress-develop, tag 7.2.0)

- `src-auto-register`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/block-supports/auto-register.php#L30-L61>
- `src-auto-register-enqueue`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks.php#L3444-L3469>
- `src-module-id`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks.php#L169-L231>
- `src-iframe-assets`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/block-editor.php#L302-L392>
- `src-block-assets`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/script-loader.php#L3104-L3150>
- `src-on-demand`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/script-loader.php#L3070-L3096>
- `src-default-filters`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/default-filters.php#L637-L660>
- `src-block-theme-defaults`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/theme.php#L4413-L4430>
- `src-script-modules-admin`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-script-modules.php#L459-L478>
- `src-render-file`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks.php#L618-L632>
- `src-read-image-meta`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L942-L1036>
- `src-heic-meta`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L573-L588>
- `src-site-health-exif`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-site-health.php#L947-L950>
- `src-query-block`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks/query.php#L20-L34>
- `src-nav-block`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks/navigation.php#L184-L191>
- `src-plupload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/_enqueues/vendor/plupload/plupload.js#L1-L8>
- `src-wp-package`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/package.json#L118-L119>

WordPress built files (WordPress mirror, tag 7.2)

- `built-iapi`: <https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/script-modules/interactivity/index.min.js>
- `built-router`: <https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/script-modules/interactivity-router/index.min.js>
- `built-react`: <https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/vendor/react.min.js>
- `built-react-dom`: <https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/vendor/react-dom.min.js>
- `built-components`: <https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/components.min.js>

Gutenberg source and Block Editor Handbook (branch wp/7.2 unless noted)

- `gb-auto-register-edit`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-library/src/index.jsx#L309-L372>
- `gb-html-renderer`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-library/src/utils/html-renderer.jsx>
- `gb-safe-html`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/dom/src/dom/safe-html.ts>
- `gb-use-disabled`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/compose/src/hooks/use-disabled/index.ts>
- `gb-ssr-hook`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/server-side-render/src/hook.ts#L151-L198>
- `gb-auto-controls`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-editor/src/hooks/auto-inspector-controls.tsx>
- `gb-fields`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-editor/src/hooks/generate-fields-from-attributes.ts#L49-L77>
- `gb-fixture-blockjson`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/phpunit/fixtures/block.json>
- `gb-ssr-e2e-plugin`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/e2e-tests/plugins/server-side-rendered-block.php>
- `gb-ssr-e2e-spec`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/test/e2e/specs/editor/plugins/server-side-rendered-block.spec.js#L184-L243>
- `gb-78619`: <https://github.com/WordPress/gutenberg/issues/78619>
- `gb-components-index`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/components/src/index.ts>
- `gb-license-list`: <https://github.com/WordPress/gutenberg/blob/trunk/packages/scripts/utils/license.js>
- `gb-scripts-changelog`: <https://github.com/WordPress/gutenberg/blob/trunk/packages/scripts/CHANGELOG.md>
- `hb-autoregister`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/block-api/block-supports.md#autoregister>
- `hb-block-metadata`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/block-api/block-metadata.md#editor-script>
- `hb-iframe-migration`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/block-api/block-api-versions/block-migration-for-iframe-editor-compatibility.md>
- `hb-js-no-build`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/getting-started/fundamentals/javascript-in-the-block-editor.md>
- `hb-enqueue-editor`: <https://developer.wordpress.org/block-editor/how-to-guides/enqueueing-assets-in-the-editor/>
- `hb-iapi-readme`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/README.md>
- `hb-iapi-faq`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/iapi-faq.md>
- `hb-iapi-directives`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/directives-and-store.md#wp-init>
- `hb-iapi-csn`: <https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/core-concepts/client-side-navigation.md>
- `hb-wp-scripts`: <https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/>
- `hb-wp-scripts-config`: <https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/#default-webpack-config>

WordPress developer docs and make.wordpress.org

- `mk-php-only`: <https://make.wordpress.org/core/2026/03/03/php-only-block-registration/>
- `mk-iframe-71`: <https://make.wordpress.org/core/2026/08/03/iframed-editor-changes-in-wordpress-7-1/>
- `mk-csmp-71`: <https://make.wordpress.org/core/2026/07/22/client-side-media-processing-in-wordpress-7-1/>
- `mk-media-72`: <https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/>
- `devblog-react-admin`: <https://developer.wordpress.org/news/2024/03/how-to-use-wordpress-react-components-for-plugin-pages/>
- `hb-rest-auth`: <https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/>
- `hb-settings-api`: <https://developer.wordpress.org/plugins/settings/settings-api/>
- `hb-meta-boxes`: <https://developer.wordpress.org/plugins/metadata/custom-meta-boxes/>

Libraries

- `leaflet-releases`: <https://github.com/Leaflet/Leaflet/releases>
- `leaflet-license`: <https://github.com/Leaflet/Leaflet/blob/v1.9.4/LICENSE>
- `leaflet-2b1`: <https://github.com/Leaflet/Leaflet/releases/tag/v2.0.0-beta.1>
- `leaflet-2b6`: <https://github.com/Leaflet/Leaflet/releases/tag/v2.0.0-beta.6>
- `leaflet-10133`: <https://github.com/Leaflet/Leaflet/pull/10133>
- `leaflet-10150`: <https://github.com/Leaflet/Leaflet/pull/10150>
- `heat-100`: <https://github.com/Leaflet/Leaflet.heat/releases/tag/v1.0.0>
- `heat-101`: <https://github.com/Leaflet/Leaflet.heat/releases/tag/v1.0.1>
- `heat-readme`: <https://github.com/Leaflet/Leaflet.heat/blob/v1.0.1/README.md#as-a-plain-script>
- `heat-pkg`: <https://github.com/Leaflet/Leaflet.heat/blob/v1.0.1/package.json>
- `heat-license`: <https://github.com/Leaflet/Leaflet.heat/blob/v1.0.1/LICENSE>
- `simpleheat-repo`: <https://github.com/mourner/simpleheat>
- `markercluster-repo`: <https://github.com/Leaflet/Leaflet.markercluster>
- `exifreader-readme`: <https://github.com/mattiasw/ExifReader/blob/v4.58.0/README.md>
- `exifreader-release`: <https://github.com/mattiasw/ExifReader/releases/tag/v4.58.0>
- `exifreader-tags`: <https://github.com/mattiasw/ExifReader/blob/v4.58.0/src/tag-names-exif-ifd.js#L74>
- `exifreader-license`: <https://github.com/mattiasw/ExifReader/blob/v4.58.0/LICENSE#L170-L196>
- `exifr-readme`: <https://github.com/MikeKovarik/exifr/blob/v7.1.3/README.md>
- `exifr-release`: <https://github.com/MikeKovarik/exifr/releases/tag/v7.1.3>
- `exifr-keys`: <https://github.com/MikeKovarik/exifr/blob/v7.1.3/src/dicts/tiff-exif-keys.mjs#L29>
- `mp4box-repo`: <https://github.com/gpac/mp4box.js>
- `mediainfo-repo`: <https://github.com/buzz/mediainfo.js>
- `sortable-repo`: <https://github.com/SortableJS/Sortable>
- `tus-js-repo`: <https://github.com/tus/tus-js-client>
- `htm-repo`: <https://github.com/developit/htm>

Prior-art plugins

- `ootb-plugin`: <https://wordpress.org/plugins/ootb-openstreetmap/>
- `ootb-package`: <https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/package.json>
- `ootb-blockjson`: <https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/src/block/block.json>
- `ootb-iframe-fix`: <https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/src/block/Elements/IframeMouseFix.js>
- `ootb-leafletmap`: <https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/src/block/Elements/LeafletMap.js>
- `leaflet-map-plugin`: <https://wordpress.org/plugins/leaflet-map/>
- `bozdoz-package`: <https://github.com/bozdoz/wp-plugin-leaflet-map/blob/v3.4.8/package.json>
- `bozdoz-cdn`: <https://github.com/bozdoz/wp-plugin-leaflet-map/blob/v3.4.8/class.plugin-settings.php#L311-L317>
- `bfu-plugin`: <https://wordpress.org/plugins/tuxedo-big-file-uploads/>
- `bfu-src`: <https://plugins.svn.wordpress.org/tuxedo-big-file-uploads/tags/2.2.3/tuxedo_big_file_uploads.php>
- `woo-filters`: <https://github.com/woocommerce/woocommerce/blob/11.3.2/plugins/woocommerce/client/blocks/assets/js/blocks/product-filters/frontend.ts#L279-L282>

PHP

- `php-exif-read-data`: <https://www.php.net/manual/en/function.exif-read-data.php>
- `php-8236-tags`: <https://github.com/php/php-src/blob/php-8.2.36/ext/exif/exif.c#L736-L785>
- `php-8428-tags`: <https://github.com/php/php-src/blob/php-8.4.28/ext/exif/exif.c#L724-L773>
- `php-8428-undef`: <https://github.com/php/php-src/blob/php-8.4.28/ext/exif/exif.c#L1374-L1381>
- `php-8428-types`: <https://github.com/php/php-src/blob/php-8.4.28/ext/exif/exif.c#L74>
- `php-news-850`: <https://github.com/php/php-src/blob/php-8.5.0/NEWS#L196-L199>

Debian

- `deb12-common-files`: <https://packages.debian.org/bookworm/amd64/php8.2-common/filelist>
- `deb13-common-files`: <https://packages.debian.org/trixie/amd64/php8.4-common/filelist>
- `deb12-fpm`: <https://packages.debian.org/bookworm/php8.2-fpm>
- `deb13-fpm`: <https://packages.debian.org/trixie/php8.4-fpm>
- `deb13-magick`: <https://packages.debian.org/trixie/libmagickcore-7.q16-10>

Browsers (MDN, caniuse, WHATWG)

- `mdn-xhr-upload`: <https://developer.mozilla.org/en-US/docs/Web/API/XMLHttpRequest/upload>
- `whatwg-fetch-607`: <https://github.com/whatwg/fetch/issues/607>
- `mdn-blob-slice`: <https://developer.mozilla.org/en-US/docs/Web/API/Blob/slice>
- `mdn-scroll-snap`: <https://developer.mozilla.org/en-US/docs/Web/CSS/Reference/Properties/scroll-snap-type>
- `mdn-pointer-capture`: <https://developer.mozilla.org/en-US/docs/Web/API/Element/setPointerCapture>
- `mdn-enterkeyhint`: <https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Global_attributes/enterkeyhint>
- `mdn-input-event`: <https://developer.mozilla.org/en-US/docs/Web/API/Element/input_event>
- `mdn-currenttime`: <https://developer.mozilla.org/en-US/docs/Web/API/HTMLMediaElement/currentTime>
- `mdn-rvfc`: <https://developer.mozilla.org/en-US/docs/Web/API/HTMLVideoElement/requestVideoFrameCallback>
- `bcd-rvfc`: <https://github.com/mdn/browser-compat-data/blob/main/api/HTMLVideoElement.json>
- `mdn-details`: <https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/details>
- `mdn-domparser`: <https://developer.mozilla.org/en-US/docs/Web/API/DOMParser>
- `mdn-digest`: <https://developer.mozilla.org/en-US/docs/Web/API/SubtleCrypto/digest>
- `mdn-secure-contexts`: <https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts>
- `caniuse-heif`: <https://github.com/Fyrd/caniuse/blob/main/features-json/heif.json>

Licences (FSF)

- `fsf-freebsd`: <https://www.gnu.org/licenses/license-list.html#FreeBSD>
- `fsf-expat`: <https://www.gnu.org/licenses/license-list.html#Expat>
- `fsf-mpl2`: <https://www.gnu.org/licenses/license-list.html#MPL-2.0>
- `fsf-apache2`: <https://www.gnu.org/licenses/license-list.html#apache2>

<!-- link definitions -->

[creel-5]: https://github.com/bennyp3333/creel/issues/5
[creel-6]: https://github.com/bennyp3333/creel/issues/6
[creel-12]: https://github.com/bennyp3333/creel/issues/12
[creel-14]: https://github.com/bennyp3333/creel/issues/14
[creel-15]: https://github.com/bennyp3333/creel/issues/15
[creel-16]: https://github.com/bennyp3333/creel/issues/16
[creel-17]: https://github.com/bennyp3333/creel/issues/17
[creel-18]: https://github.com/bennyp3333/creel/issues/18
[creel-19]: https://github.com/bennyp3333/creel/issues/19
[creel-21]: https://github.com/bennyp3333/creel/issues/21
[creel-23]: https://github.com/bennyp3333/creel/issues/23
[creel-25]: https://github.com/bennyp3333/creel/issues/25
[creel-26]: https://github.com/bennyp3333/creel/issues/26
[creel-27]: https://github.com/bennyp3333/creel/issues/27
[proto-import]: https://github.com/bennyp3333/creel/blob/prototype/photo-import-screens/prototype/photo-import-screens/index.html
[research-local-dev]: https://github.com/bennyp3333/creel/blob/research/local-dev-windows/docs/research/local-dev-windows.md
[src-auto-register]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/block-supports/auto-register.php#L30-L61
[src-auto-register-enqueue]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks.php#L3444-L3469
[src-module-id]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks.php#L169-L231
[src-iframe-assets]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/block-editor.php#L302-L392
[src-block-assets]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/script-loader.php#L3104-L3150
[src-on-demand]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/script-loader.php#L3070-L3096
[src-default-filters]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/default-filters.php#L637-L660
[src-block-theme-defaults]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/theme.php#L4413-L4430
[src-script-modules-admin]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-script-modules.php#L459-L478
[src-render-file]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks.php#L618-L632
[src-read-image-meta]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L942-L1036
[src-heic-meta]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L573-L588
[src-site-health-exif]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-site-health.php#L947-L950
[src-query-block]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks/query.php#L20-L34
[src-nav-block]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks/navigation.php#L184-L191
[src-plupload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/js/_enqueues/vendor/plupload/plupload.js#L1-L8
[src-wp-package]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/package.json#L118-L119
[built-iapi]: https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/script-modules/interactivity/index.min.js
[built-router]: https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/script-modules/interactivity-router/index.min.js
[built-react]: https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/vendor/react.min.js
[built-react-dom]: https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/vendor/react-dom.min.js
[built-components]: https://github.com/WordPress/WordPress/blob/7.2/wp-includes/js/dist/components.min.js
[gb-auto-register-edit]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-library/src/index.jsx#L309-L372
[gb-html-renderer]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-library/src/utils/html-renderer.jsx
[gb-safe-html]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/dom/src/dom/safe-html.ts
[gb-use-disabled]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/compose/src/hooks/use-disabled/index.ts
[gb-ssr-hook]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/server-side-render/src/hook.ts#L151-L198
[gb-auto-controls]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-editor/src/hooks/auto-inspector-controls.tsx
[gb-fields]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-editor/src/hooks/generate-fields-from-attributes.ts#L49-L77
[gb-fixture-blockjson]: https://github.com/WordPress/gutenberg/blob/wp/7.2/phpunit/fixtures/block.json
[gb-ssr-e2e-plugin]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/e2e-tests/plugins/server-side-rendered-block.php
[gb-ssr-e2e-spec]: https://github.com/WordPress/gutenberg/blob/wp/7.2/test/e2e/specs/editor/plugins/server-side-rendered-block.spec.js#L184-L243
[gb-78619]: https://github.com/WordPress/gutenberg/issues/78619
[gb-components-index]: https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/components/src/index.ts
[gb-license-list]: https://github.com/WordPress/gutenberg/blob/trunk/packages/scripts/utils/license.js
[gb-scripts-changelog]: https://github.com/WordPress/gutenberg/blob/trunk/packages/scripts/CHANGELOG.md
[hb-autoregister]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/block-api/block-supports.md#autoregister
[hb-block-metadata]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/block-api/block-metadata.md#editor-script
[hb-iframe-migration]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/block-api/block-api-versions/block-migration-for-iframe-editor-compatibility.md
[hb-js-no-build]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/getting-started/fundamentals/javascript-in-the-block-editor.md
[hb-enqueue-editor]: https://developer.wordpress.org/block-editor/how-to-guides/enqueueing-assets-in-the-editor/
[hb-iapi-readme]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/README.md
[hb-iapi-faq]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/iapi-faq.md
[hb-iapi-directives]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/directives-and-store.md#wp-init
[hb-iapi-csn]: https://github.com/WordPress/gutenberg/blob/wp/7.2/docs/reference-guides/interactivity-api/core-concepts/client-side-navigation.md
[hb-wp-scripts]: https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/
[hb-wp-scripts-config]: https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/#default-webpack-config
[mk-php-only]: https://make.wordpress.org/core/2026/03/03/php-only-block-registration/
[mk-iframe-71]: https://make.wordpress.org/core/2026/08/03/iframed-editor-changes-in-wordpress-7-1/
[mk-csmp-71]: https://make.wordpress.org/core/2026/07/22/client-side-media-processing-in-wordpress-7-1/
[mk-media-72]: https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/
[devblog-react-admin]: https://developer.wordpress.org/news/2024/03/how-to-use-wordpress-react-components-for-plugin-pages/
[hb-rest-auth]: https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/
[hb-settings-api]: https://developer.wordpress.org/plugins/settings/settings-api/
[hb-meta-boxes]: https://developer.wordpress.org/plugins/metadata/custom-meta-boxes/
[leaflet-releases]: https://github.com/Leaflet/Leaflet/releases
[leaflet-license]: https://github.com/Leaflet/Leaflet/blob/v1.9.4/LICENSE
[leaflet-2b1]: https://github.com/Leaflet/Leaflet/releases/tag/v2.0.0-beta.1
[leaflet-2b6]: https://github.com/Leaflet/Leaflet/releases/tag/v2.0.0-beta.6
[leaflet-10133]: https://github.com/Leaflet/Leaflet/pull/10133
[leaflet-10150]: https://github.com/Leaflet/Leaflet/pull/10150
[heat-100]: https://github.com/Leaflet/Leaflet.heat/releases/tag/v1.0.0
[heat-101]: https://github.com/Leaflet/Leaflet.heat/releases/tag/v1.0.1
[heat-readme]: https://github.com/Leaflet/Leaflet.heat/blob/v1.0.1/README.md#as-a-plain-script
[heat-pkg]: https://github.com/Leaflet/Leaflet.heat/blob/v1.0.1/package.json
[heat-license]: https://github.com/Leaflet/Leaflet.heat/blob/v1.0.1/LICENSE
[simpleheat-repo]: https://github.com/mourner/simpleheat
[markercluster-repo]: https://github.com/Leaflet/Leaflet.markercluster
[exifreader-readme]: https://github.com/mattiasw/ExifReader/blob/v4.58.0/README.md
[exifreader-release]: https://github.com/mattiasw/ExifReader/releases/tag/v4.58.0
[exifreader-tags]: https://github.com/mattiasw/ExifReader/blob/v4.58.0/src/tag-names-exif-ifd.js#L74
[exifreader-license]: https://github.com/mattiasw/ExifReader/blob/v4.58.0/LICENSE#L170-L196
[exifr-readme]: https://github.com/MikeKovarik/exifr/blob/v7.1.3/README.md
[exifr-release]: https://github.com/MikeKovarik/exifr/releases/tag/v7.1.3
[exifr-keys]: https://github.com/MikeKovarik/exifr/blob/v7.1.3/src/dicts/tiff-exif-keys.mjs#L29
[mp4box-repo]: https://github.com/gpac/mp4box.js
[mediainfo-repo]: https://github.com/buzz/mediainfo.js
[sortable-repo]: https://github.com/SortableJS/Sortable
[tus-js-repo]: https://github.com/tus/tus-js-client
[htm-repo]: https://github.com/developit/htm
[ootb-plugin]: https://wordpress.org/plugins/ootb-openstreetmap/
[ootb-package]: https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/package.json
[ootb-blockjson]: https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/src/block/block.json
[ootb-iframe-fix]: https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/src/block/Elements/IframeMouseFix.js
[ootb-leafletmap]: https://github.com/gsarig/ootb-openstreetmap/blob/2.13.1/src/block/Elements/LeafletMap.js
[leaflet-map-plugin]: https://wordpress.org/plugins/leaflet-map/
[bozdoz-package]: https://github.com/bozdoz/wp-plugin-leaflet-map/blob/v3.4.8/package.json
[bozdoz-cdn]: https://github.com/bozdoz/wp-plugin-leaflet-map/blob/v3.4.8/class.plugin-settings.php#L311-L317
[bfu-plugin]: https://wordpress.org/plugins/tuxedo-big-file-uploads/
[bfu-src]: https://plugins.svn.wordpress.org/tuxedo-big-file-uploads/tags/2.2.3/tuxedo_big_file_uploads.php
[woo-filters]: https://github.com/woocommerce/woocommerce/blob/11.3.2/plugins/woocommerce/client/blocks/assets/js/blocks/product-filters/frontend.ts#L279-L282
[php-exif-read-data]: https://www.php.net/manual/en/function.exif-read-data.php
[php-8236-tags]: https://github.com/php/php-src/blob/php-8.2.36/ext/exif/exif.c#L736-L785
[php-8428-tags]: https://github.com/php/php-src/blob/php-8.4.28/ext/exif/exif.c#L724-L773
[php-8428-undef]: https://github.com/php/php-src/blob/php-8.4.28/ext/exif/exif.c#L1374-L1381
[php-8428-types]: https://github.com/php/php-src/blob/php-8.4.28/ext/exif/exif.c#L74
[php-news-850]: https://github.com/php/php-src/blob/php-8.5.0/NEWS#L196-L199
[deb12-common-files]: https://packages.debian.org/bookworm/amd64/php8.2-common/filelist
[deb13-common-files]: https://packages.debian.org/trixie/amd64/php8.4-common/filelist
[deb12-fpm]: https://packages.debian.org/bookworm/php8.2-fpm
[deb13-fpm]: https://packages.debian.org/trixie/php8.4-fpm
[deb13-magick]: https://packages.debian.org/trixie/libmagickcore-7.q16-10
[mdn-xhr-upload]: https://developer.mozilla.org/en-US/docs/Web/API/XMLHttpRequest/upload
[whatwg-fetch-607]: https://github.com/whatwg/fetch/issues/607
[mdn-blob-slice]: https://developer.mozilla.org/en-US/docs/Web/API/Blob/slice
[mdn-scroll-snap]: https://developer.mozilla.org/en-US/docs/Web/CSS/Reference/Properties/scroll-snap-type
[mdn-pointer-capture]: https://developer.mozilla.org/en-US/docs/Web/API/Element/setPointerCapture
[mdn-enterkeyhint]: https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Global_attributes/enterkeyhint
[mdn-input-event]: https://developer.mozilla.org/en-US/docs/Web/API/Element/input_event
[mdn-currenttime]: https://developer.mozilla.org/en-US/docs/Web/API/HTMLMediaElement/currentTime
[mdn-rvfc]: https://developer.mozilla.org/en-US/docs/Web/API/HTMLVideoElement/requestVideoFrameCallback
[bcd-rvfc]: https://github.com/mdn/browser-compat-data/blob/main/api/HTMLVideoElement.json
[mdn-details]: https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/details
[mdn-domparser]: https://developer.mozilla.org/en-US/docs/Web/API/DOMParser
[mdn-digest]: https://developer.mozilla.org/en-US/docs/Web/API/SubtleCrypto/digest
[mdn-secure-contexts]: https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts
[caniuse-heif]: https://github.com/Fyrd/caniuse/blob/main/features-json/heif.json
[fsf-freebsd]: https://www.gnu.org/licenses/license-list.html#FreeBSD
[fsf-expat]: https://www.gnu.org/licenses/license-list.html#Expat
[fsf-mpl2]: https://www.gnu.org/licenses/license-list.html#MPL-2.0
[fsf-apache2]: https://www.gnu.org/licenses/license-list.html#apache2
