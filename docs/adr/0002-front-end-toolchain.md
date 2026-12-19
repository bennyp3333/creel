# One build tool, plain JavaScript by default, React only in the editors and photo import

All of creel's JavaScript is built by one tool, `@wordpress/scripts`, which creel already needs for its JavaScript tests. GitHub Actions builds the release zip, so `build/` and `node_modules/` are never committed and the server never needs Node. Most blocks are WordPress 7.0 PHP-only blocks, with no JavaScript. Public pages are plain JavaScript laid over forms and links that PHP draws, so they work without JavaScript. React is used only where WordPress already runs it (the block editor: the Catch list's sidebar and the Map block's pop-up "Choose starting view" map), in photo import, the one screen big enough to be an app, and in creel's wp-admin editors, which are photo import's Fill in screen. Its screens use WordPress's own components, with creel's own controls where those look wrong at phone size. The owner knows JavaScript, but not PHP or React, and maintains creel with Claude's help. So the aim is as few languages and styles of code as possible, while photo import's many steps still stay manageable.

Decided on [Front-end toolchain: which languages, build tools and libraries does creel use?](https://github.com/bennyp3333/creel/issues/29), from the [front-end toolchain research](https://github.com/bennyp3333/creel/blob/research/front-end-toolchain/docs/research/front-end-toolchain.md).

## Considered options

- **The Interactivity API on public pages**, WordPress's own system for interactive blocks, used by core's Query block and WooCommerce's filters. It was rejected because the pages are simple (filters that swap a list, Load more, map popups), it adds about 30 KB and a second style of front-end code, and Leaflet sits outside it anyway. Revisit it if many blocks on one page come to share live state. Moving to it means rewriting a few small scripts, not the pages.
- **No build at all.** It's possible: the editor code would be nested `wp.element.createElement` calls, and every script's dependency list would be kept by hand. It was rejected because photo import would lose JSX and WordPress's ready-made components, and the build is needed for the tests anyway.
- **Plain JavaScript for photo import**, like its prototype. It was rejected because keeping a multi-step screen in sync with its data by hand gets tangled, and creel would have to build its own search box, pop-ups and keyboard handling.
- **A live, pannable map inside the editor's iframe.** It was rejected for now, because Leaflet has known drag bugs there and a block drag can steal the map's drag. A pop-up map outside the iframe needs no workaround. The saved centre and zoom are the same either way, so a live map can be added later.

## Amended: the record editors

Amended on [Catch editor: Add New and Edit catch open the Fill in screen under a top bar](https://github.com/bennyp3333/creel/issues/133), from [Spec: creel's first release, round 2](https://github.com/bennyp3333/creel/issues/122).

React also runs creel's wp-admin editors for catches, fishing sessions and gear, which take over WordPress's edit screen through its `replace_editor` filter. They are photo import's Fill in screen, so a catch is edited on one screen wherever it's opened. One built entry, `src/record-editor.js`, mounts the editor its page names: the catch editor now, the session and gear editors as they're built. Catches › Species's Add species is the editor's species field too, so React draws that one field there (`src/species-screen.js`), over a PHP form that still adds a typed name without JavaScript. Public pages stay plain JavaScript over PHP-drawn HTML, and the Interactivity API stays rejected.

## Consequences

- Photo metadata is read twice: in the browser before upload (ExifReader for photos, a small creel reader of the MP4 header for videos), so groups form and duplicates are skipped before files are sent, and on the server, whose values are saved and win any disagreement.
- The bundled libraries are Leaflet 1.9.4, Leaflet.heat, ExifReader and Leaflet.markercluster (on the private map only). All are GPL-compatible, and CI runs `wp-scripts check-licenses --prod --gpl2`. Any new library must pass that check.
- HEIC photos need PHP's Imagick extension to be read and converted to JPEG, so the install script adds it. Servers without HEIC support refuse HEIC uploads, as servers without ffmpeg refuse videos.
