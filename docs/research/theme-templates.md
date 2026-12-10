# Public pages that work in both block and classic themes

Research for issue #4. Researched on 2026-12-10 against **WordPress 7.2 "Vince"**, released on 2026-12-08 ([release post](https://wordpress.org/news/2026/12/vince/); the [version-check API](https://api.wordpress.org/core/version-check/1.7/) reports `"current":"7.2"`). Core source is cited from the `7.2` branch of [wordpress-develop](https://github.com/WordPress/wordpress-develop/tree/7.2).

## Answer

**Bottom line.** WordPress has two theme types, and each one wants page layouts in a different form. A plugin that has to work with "any theme" therefore ships its layouts twice, as block templates for block themes and as PHP output for classic themes. It keeps the real rendering in one place so that it doesn't maintain two copies of the UI. Embeddable components should be **dynamic blocks**, each with a **shortcode wrapper** that calls the same PHP render function. Blocks give the best experience in the editor and the Site Editor. Shortcodes are the only route that works everywhere, including page builders like Elementor and sites running the Classic Editor plugin.

**What "latest" means today.** A fresh WordPress 7.2 install activates **Ipsum**, a block theme ([`WP_DEFAULT_THEME`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/default-constants.php#L437) is `'ipsum'`). Every bundled default since Twenty Twenty-Two has been a block theme. The owner's own site, a native install in a Proxmox LXC, will start on a block theme and customise through the Site Editor. That path is the easiest for them. However, several of the most-installed themes in the directory are classic: Hello Elementor and Astra (1M+ each), and Kadence and GeneratePress (500k+ each). Another angler installing creel could easily be on one of these.

**Recommendation (for the grilling ticket to decide):** "one renderer, two thin shells".

1. Build every public component as a **server-rendered (dynamic) block**: catch details, catch card or list, catch database with search and filter, map, statistics. Register a **shortcode** for each that calls the same render function.
2. **Block themes:** register default `single-`, `archive-` and taxonomy templates with `register_block_template()` (WordPress 6.7+). Build them from creel blocks and core blocks. Register them **only when `wp_is_block_theme()` is true**. Owners then customise in the Site Editor, and themes override by shipping a file with the same slug.
3. **Classic themes:** let the theme's own `single.php`/`archive.php` draw the page chrome and inject creel's output through `the_content`. Also offer a `template_include` loader that looks for `yourtheme/creel/…` override files first, following the convention used by WooCommerce and The Events Calendar.
4. Lean towards making catches a **custom post type**, even if relational or geographic data lives in custom tables. The block-theme machinery (template hierarchy, Query Loop, Site Editor "Add template", the `core/post-meta` binding) assumes posts. That decision belongs to the data-model ticket.

Don't go block-only: that breaks the plan's "must not require a particular theme". Don't go shortcode-only either: you lose Site Editor integration and design controls, and core now calls shortcodes "a legacy mechanism".

---

## 1. Block themes and classic themes, in plain terms

A **theme** is the design layer. It decides what surrounds your content on every page: the header, menu, sidebar, footer, fonts and colours. A plugin like creel supplies the *content* (a catch, a map). It has to cooperate with whatever theme the site owner chose.

- **Classic themes** (WordPress's original system) are built from **PHP files** such as `single.php`, `archive.php` and `header.php`. To change a layout you edit code, usually in a child theme, or use the theme's Customizer options. The Theme Handbook says classic themes "use a PHP-based templating system, which is still supported in WordPress today" ([What is a theme](https://developer.wordpress.org/themes/getting-started/what-is-a-theme/)).
- **Block themes** (the newer system) are built from **HTML files full of blocks**, such as `templates/single.html` and `parts/header.html`, plus a `theme.json` file for colours, fonts and spacing. The site owner edits headers, footers and page templates by dragging blocks around in the **Site Editor** (Appearance > Editor), using the same block editor they write posts with. Their changes are saved in the database. The handbook calls block themes "the modern method of building WordPress themes" and "the future of the WordPress project" ([What is a theme](https://developer.wordpress.org/themes/getting-started/what-is-a-theme/)).
- **Hybrid themes** are "merely classic themes that have adopted some modern block-related features, such as global settings and styles". In practice that usually means adding a `theme.json`. "At the end of the day, hybrids are still classic themes" (same page).

The **block editor** (for writing posts) is used in *both* theme types. The difference is only whether the *page layout around the post* is also made of blocks. Blocks therefore work inside post content in classic themes too. Only block themes let the owner edit full page templates visually.

What this means for creel: WordPress asks the *theme* for a layout. A plugin that wants its own page layout must provide one in the active theme's form, either a PHP file (classic) or block markup (block).

## 2. Defaults: what a fresh install uses and what sites run

**Fresh install.** WordPress 7.2 ships a new default theme, Ipsum: "Ipsum, the new default WordPress theme, embraces simplicity and creative freedom" ([7.2 release post](https://wordpress.org/news/2026/12/vince/)). Core sets [`define( 'WP_DEFAULT_THEME', 'ipsum' )`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/default-constants.php#L437). Ipsum has `templates/*.html`, `parts/` and `theme.json` ([bundled theme folder](https://github.com/WordPress/wordpress-develop/tree/7.2/src/wp-content/themes/ipsum)), and the directory tags it "Block themes" ([Themes API](https://api.wordpress.org/themes/info/1.2/?action=theme_information&request%5Bslug%5D=ipsum&request%5Bfields%5D%5Btags%5D=1)). The previous defaults, Twenty Twenty-Two to Twenty Twenty-Five, are all tagged as block themes too.

**What sites actually run.** No first-party data exists on themes chosen by *new* sites. The best primary proxy is the WordPress.org Themes API, which gives bucketed active-install counts for directory themes only. Commercial and host-supplied themes aren't counted. Queried on 2026-12-10 ([popular themes query](https://api.wordpress.org/themes/info/1.2/?action=query_themes&request%5Bbrowse%5D=popular&request%5Bper_page%5D=25&request%5Bfields%5D%5Bactive_installs%5D=1&request%5Bfields%5D%5Btags%5D=1)):

| Theme | Type | Active installs |
|---|---|---|
| Twenty Twenty-Five | block | 1,000,000+ |
| Hello Elementor | classic (page-builder base) | 1,000,000+ |
| Astra | classic | 1,000,000+ |
| Twenty Twenty-Four | block | 500,000+ |
| Kadence | classic | 500,000+ |
| GeneratePress | classic | 500,000+ |
| OceanWP | classic | 400,000+ |
| Blocksy | classic | 300,000+ |
| Ipsum (two days old) | block | 30,000+ |

Other signals from the same API: 2,055 directory themes are tagged as block themes ([tag query](https://api.wordpress.org/themes/info/1.2/?action=query_themes&request%5Btag%5D=full-site-editing&request%5Bper_page%5D=1)), and 55 of the 100 newest are block themes. Elementor has 10,000,000+ active installs and the Classic Editor plugin has 8,000,000+ ([Plugins API](https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=classic-editor&request%5Bfields%5D%5Bactive_installs%5D=1)). These are install counts, not "new sites", and the buckets are coarse. The direction is still clear: new themes and defaults are block themes, while a large installed base runs classic themes and page builders.

## 3. Templates

### 3.1 How WordPress chooses a template (both theme types)

The **template hierarchy** is the ordered list of template names WordPress tries for a request. For a custom post type `creel_catch`:

- Single catch: `single-creel_catch-{slug}` → `single-creel_catch` → `single` → `singular` → `index`
- Catch archive (needs `has_archive`): `archive-creel_catch` → `archive` → `index`
- Custom taxonomy, e.g. species: `taxonomy-{taxonomy}-{term}` → `taxonomy-{taxonomy}` → `taxonomy` → `archive` → `index`

Block themes use these names with `.html`, and classic themes use `.php` ([block theme hierarchy](https://developer.wordpress.org/themes/templates/template-hierarchy/), [classic theme hierarchy](https://developer.wordpress.org/themes/classic-themes/basics/template-hierarchy/), [Plugin Handbook: CPT templates](https://developer.wordpress.org/plugins/post-types/working-with-custom-post-types/), [`get_single_template()` source](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/template.php#L553)).

In core, both theme types go through the same function. [`get_query_template()`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/template.php#L23) runs these steps in order:

1. It applies the `{$type}_template_hierarchy` filter, for example `single_template_hierarchy`, so plugins can add or rename candidates.
2. It calls `locate_template()`, which looks for a PHP file in the child theme, then the parent theme.
3. It calls `locate_block_template()`, which looks for a block template from the database, theme files or the plugin registry.

[`template-loader.php`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/template-loader.php#L114) then applies the [`template_include`](https://developer.wordpress.org/reference/hooks/template_include/) filter (since 3.0) to the chosen path before including it.

[`locate_block_template()`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/block-template.php#L62) returns early unless `current_theme_supports( 'block-templates' )`. Core switches that support on in [`wp_enable_block_templates()`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/theme-templates.php#L138) when `wp_is_block_theme() || wp_theme_has_theme_json()`. In other words, it is on for block themes **and for hybrid classic themes that ship a `theme.json`**. When a block template wins, core renders it through `template-canvas.php`, which outputs `wp_head()`, the block markup and `wp_footer()`.

### 3.2 Classic themes: `template_include` and theme overrides

The long-standing convention works like this:

1. The plugin hooks `template_include`. On its own pages it calls `locate_template()` with names like `creel/single-catch.php`, which checks the child theme, then the parent theme.
2. If the theme has no override, the plugin falls back to a file in its own `templates/` folder.

[WooCommerce's `WC_Template_Loader::template_loader()`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/class-wc-template-loader.php) is the reference implementation. It searches `locate_template()` and falls back to `WC()->plugin_path() . '/templates/'`. WooCommerce's docs tell theme authors to copy templates "into a directory within your theme named /woocommerce, keeping the same file structure but removing the /templates/ subdirectory" ([template structure](https://developer.woocommerce.com/docs/theming/theme-development/template-structure/)). The Events Calendar uses `yourtheme/tribe/events/v2/…` ([TEC knowledgebase](https://theeventscalendar.com/knowledgebase/customizing-template-files/)). The `template_include` reference notes recommend checking `locate_template()` before forcing a plugin file, and falling back to the original value if your file is missing ([user notes](https://developer.wordpress.org/reference/hooks/template_include/)).

A gentler alternative inherits the theme's layout exactly. Let the theme's own `single.php` render, and replace the post body through the `the_content` filter. WooCommerce does this for themes that don't declare WooCommerce support. Its `unsupported_theme_product_content_filter()` returns `do_shortcode( '[product_page id="…" show_title=0 …]' )` inside the theme's normal template ([source](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/class-wc-template-loader.php)). This approach needs no template files, and it looks right in nearly any classic theme.

Cautions:

- **Overrides go stale.** A copied template no longer receives plugin updates. WooCommerce recommends hooks over overrides because hooks avoid "upgrade issues, as the template files can be left completely untouched", and it flags outdated overrides in its status report ([template structure](https://developer.woocommerce.com/docs/theming/theme-development/template-structure/)).
- **Don't serve a classic PHP template to a block theme.** A block theme has no `header.php`. In that case [`get_header()`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/general-template.php#L27) falls back to [`theme-compat/header.php`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/theme-compat/header.php), which raises `_deprecated_file()` and doesn't match the site's design. The classic path must apply only to classic themes.

### 3.3 Block themes: `register_block_template()` (WordPress 6.7+)

Before 6.7, plugins "had to resort to complex methods, including hooking into multiple filters, manually creating WP_Block_Template objects" ([dev note](https://make.wordpress.org/core/2024/10/20/new-plugin-template-registration-api-in-wordpress-6-7/)). The API that replaced them works as follows.

- **Signature:** `register_block_template( string $template_name, array $args )` returns `WP_Block_Template|WP_Error`. Arguments are `title`, `description`, `content` (block markup), `post_types` and `plugin`. There is also an `unregister_block_template()` ([reference](https://developer.wordpress.org/reference/functions/register_block_template/)).
- **Naming:** `plugin-namespace//template-slug`. The registry rejects uppercase letters and names without the `//` prefix, and re-registering a name fails ([registry source](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/class-wp-block-templates-registry.php)).
- **Joining the hierarchy:** use a standard slug, such as `creel//single-creel_catch` or `creel//archive-creel_catch`, and WordPress applies it automatically. Tadlock: "This is the standard template name for a single post of the `book` post type." For non-standard or virtual pages you need `template_include` with `locate_block_template()` ([Developer Blog tutorial](https://developer.wordpress.org/news/2024/08/registering-block-templates-via-plugins-in-wordpress-6-7/)). The Events Calendar uses the `single_template_hierarchy` and `archive_template_hierarchy` filters to map its post type onto its own slugs ([source](https://github.com/the-events-calendar/the-events-calendar/blob/master/src/Events/Block_Templates/Controller.php)).
- **Precedence:** *owner's Site Editor edit (database) > theme file > plugin registration.* The dev note says "Theme templates take priority over plugin-registered templates, allowing themes to override specific plugin templates just as they can with WordPress templates." In [`get_block_templates()`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/block-template-utils.php#L1211), database templates are found first ("those have priority over the theme-provided ones"). Then theme files are added. Then registry templates are added, "Filtering out the ones which have a theme file". WooCommerce documents the same order for merchants ([block template hierarchy](https://developer.woocommerce.com/docs/theming/block-theme-development/template-hierarchy/)).
- **Editing:** the registered template appears in the Site Editor under the plugin. The owner edits it visually, and the edited copy is saved as a `wp_template` post. A block theme overrides it by adding `templates/single-creel_catch.html`.
- **Limits:** templates only, "does not allow the registration of block template parts", and the API is "not meant to be used from within a theme at this time" ([dev note](https://make.wordpress.org/core/2024/10/20/new-plugin-template-registration-api-in-wordpress-6-7/); [tutorial](https://developer.wordpress.org/news/2024/08/registering-block-templates-via-plugins-in-wordpress-6-7/)). WordPress 7.2 has no newer template-registration API. A "template activation" feature (several templates per slug) was pulled from 6.9 ([6.9 Beta 4](https://make.wordpress.org/core/2025/11/07/wordpress-6-9-beta-4/)), and the 7.2 template code contains no activation logic.

**Without any plugin template**, the Site Editor's "Add template" menu already offers "Single item: %s" for every viewable post type and "Archive: %s" for post types with `has_archive` ([Gutenberg source](https://github.com/WordPress/gutenberg/blob/trunk/packages/edit-site/src/components/add-new-template/utils.ts)). An owner on a block theme can therefore build a catch page from scratch, as long as catches are a public post type.

**Gotcha found in the source, not tested:** the check in §3.1 is "supports block-templates", not "is a block theme". A plugin-registered `single-creel_catch` block template would therefore also win on a *hybrid classic theme with `theme.json`*, because it is more specific than the theme's `single.php`. It would render through the template canvas without the theme's PHP header and footer. WooCommerce registers its templates only when `wp_is_block_theme()` ([`BlockTemplateUtils::supports_block_templates()`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/src/Blocks/Utils/BlockTemplateUtils.php), used by [`BlockTemplatesRegistry::init()`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/src/Blocks/BlockTemplatesRegistry.php)). The Events Calendar's controller is "Only active during FS theme". creel should guard the same way.

### 3.4 Naming trap: the "template" argument of `register_post_type()`

`register_post_type( …, array( 'template' => … ) )` is **not** a front-end template. It is an "Array of blocks to use as the default initial state for an editor session" when someone creates a new post of that type ([`post.php` docblock](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/post.php#L1838)). It could still be useful for a catch-entry layout, but it does not affect public pages.

### 3.5 Getting catch data into block templates

- If catches are a CPT exposed to REST, core blocks work as they are. Post Title, Featured Image and Post Terms work, and the **Query Loop** lists any viewable REST post type except attachments ([Gutenberg `usePostTypes`](https://github.com/WordPress/gutenberg/blob/trunk/packages/block-library/src/query/utils.ts)).
- **Block Bindings** (WordPress 6.5+) connect core block attributes to data, for example a Paragraph showing a catch's weight. Supported out of the box: Image (`id`, `url`, `title`, `alt`, `caption`), Heading and Paragraph (`content`), Button (`url`, `text`, `linkTarget`, `rel`), Navigation Link and Submenu (`url`) and Post Date (`datetime`). The `core/post-meta` source needs meta registered with `show_in_rest => true` and no leading underscore. A plugin can register its own source with `register_block_bindings_source()`, which could serve custom-table data. A PHP-only source shows its label, not its value, in the editor ([Block Bindings reference](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-bindings/)).
- Otherwise creel's own dynamic blocks (`creel/catch-details` and similar) render the data in PHP.

## 4. Embedding: blocks compared with shortcodes

### 4.1 Where each one works

| Context | Dynamic block | Shortcode |
|---|---|---|
| Post or page content, block theme | Yes | Yes (`the_content` runs `do_shortcode` at priority 11) |
| Post or page content, classic theme | Yes (`the_content` runs `do_blocks` at priority 9) | Yes |
| Block theme templates (Site Editor) | Yes, natively | Yes, via the Shortcode block. Block templates are passed through `do_shortcode()` before `do_blocks()` |
| Classic PHP templates | `echo do_blocks( '<!-- wp:creel/map /-->' )` | `echo do_shortcode( '[creel_map]' )` |
| Elementor | Rendered but not editable (Elementor 3.26+) | Yes, via the Shortcode widget |
| Sites using the Classic Editor plugin | No block inserter | Yes |

Sources: [`default-filters.php`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/default-filters.php#L202) (lines 202 and 209); [`get_the_block_template_html()`](https://github.com/WordPress/wordpress-develop/blob/7.2/src/wp-includes/block-template.php#L249) (line 262); the [Shortcode block](https://wordpress.org/documentation/article/shortcode-block/); [Elementor 3.26 developer update](https://developers.elementor.com/elementor-3-26-developers-update/) ("Gutenberg Blocks will render properly in the Elementor Editor and on the frontend… they cannot be edited there"); Elementor's [Shortcode widget](https://elementor.com/help/shortcode-widget/) ("allows you to embed custom shortcodes into your pages or posts… It is rendered automatically").

### 4.2 Why blocks should be primary

- **Dynamic blocks** save only a comment delimiter with attributes, for example `<!-- wp:creel/map {"species":"pike"} /-->`. The HTML is generated by PHP (`render.php` or `render_callback`) on every request, so changes to the PHP are "applied immediately on all occurrences of that block across the site" ([static vs dynamic rendering](https://developer.wordpress.org/block-editor/getting-started/fundamentals/static-dynamic-rendering/)). That suits catch lists and maps that change as data is added.
- **Restyling without code:** declaring `supports` (colour, typography, spacing) in `block.json` "will register additional attributes on the block and provide the UI to manipulate that attribute". Server-rendered blocks apply them with `get_block_wrapper_attributes()` ([Block Supports](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-supports/)). Themes can style plugin blocks by name in `theme.json` (`styles.blocks["creel/catch-card"]`): "you can add styles for core WordPress blocks as well as third-party plugin blocks directly in `theme.json`" ([Applying styles](https://developer.wordpress.org/themes/global-settings-and-styles/styles/applying-styles/)).
- **PHP-only blocks (WordPress 7.0):** `register_block_type()` with `'supports' => array( 'autoRegister' => true )` and a `render_callback` puts a block in the editor "without requiring any JavaScript registration". Sidebar controls are generated automatically for `string`, `number`, `integer` and `boolean` attributes. There are no inner blocks and no save function ([dev note](https://make.wordpress.org/core/2026/03/03/php-only-block-registration/)). This could let creel ship simple blocks without a JS build step at first.
- **Interactivity on the front end:** the Interactivity API (in core since 6.5) "provides a standard way for developers to add interactions to the front end of their blocks", with directives written in `render.php` ([Interactivity API](https://developer.wordpress.org/block-editor/reference-guides/interactivity-api/)). This is a candidate for the catch-database filters. `wp_interactivity_process_directives()` exists for arbitrary HTML ([reference](https://developer.wordpress.org/reference/functions/wp_interactivity_process_directives/)), but its only documented caller is block rendering. Using it inside shortcodes is **unverified**.
- **The editor is now an iframe.** Since 7.1 the post editor is "always iframed… regardless of the theme type". Code that reaches for the global `document` or `window` "will be looking at the wrong document" ([7.1 dev note](https://make.wordpress.org/core/2026/08/03/iframed-editor-changes-in-wordpress-7-1/)). Assets for the editor canvas belong in `block.json` or `enqueue_block_assets` ([enqueueing assets](https://developer.wordpress.org/block-editor/how-to-guides/enqueueing-assets-in-the-editor/)). This matters for a Leaflet map preview in the editor.

### 4.3 Why shortcodes are still needed

Shortcodes are the only embed format that every context in §4.1 accepts, page builders and the 8M+ Classic Editor installs included. They should be thin wrappers: "Always return!" and prefix the names ([Shortcodes](https://developer.wordpress.org/plugins/shortcodes/)). Core's direction is clear but not urgent. A proposal posted on 2026-12-09 calls shortcodes "a legacy mechanism intended to serve as a system for HTML-generating macros" and proposes a stricter parser. It announces no deprecation and gives no target version ([make/core proposal](https://make.wordpress.org/core/2026/12/09/if-an-unregistered-shortcode-falls-in-a-forest-does-it-even-exist/)).

## 5. What a site owner can override in each theme type

| Want to… | Block theme | Classic theme |
|---|---|---|
| Rearrange a catch page | Site Editor: edit "Single item: Catch" (saved to the database) | Copy `creel/single-catch.php` into a child theme, or use hooks |
| Change colours and fonts of creel components | Global Styles or `theme.json` `styles.blocks` | CSS (Customizer "Additional CSS", child theme) |
| Theme author ships a design | `templates/single-creel_catch.html` in the theme | `yourtheme/creel/…` override files |
| Put a map in a post or page | Insert the creel Map block | Insert the block (block editor) or `[creel_map]` |
| Use a page builder (e.g. Elementor) | Shortcode widget, or a rendered but uneditable block | Same |

## 6. Examples of plugins that do this well

- **WooCommerce.** This is the most complete dual system.
  - Classic themes: a `template_include` loader with `yourtheme/woocommerce/` overrides, and a `the_content` fallback for themes without explicit support ([`class-wc-template-loader.php`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/class-wc-template-loader.php)).
  - Block themes: block templates registered with core `register_block_template()`, only when `wp_is_block_theme()` ([`BlockTemplatesRegistry.php`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/src/Blocks/BlockTemplatesRegistry.php)).
  - Clear documentation of database > theme > plugin precedence ([docs](https://developer.woocommerce.com/docs/theming/block-theme-development/template-hierarchy/)).
- **The Events Calendar.** Classic PHP "v2" views override from `yourtheme/tribe/events/v2/` ([knowledgebase](https://theeventscalendar.com/knowledgebase/customizing-template-files/)). For block themes it supplies single-event and archive block templates, but it still uses the pre-6.7 technique: it filters `get_block_templates` and saves its own `wp_template` posts, and it remaps the hierarchy with `single_template_hierarchy` ([controller](https://github.com/the-events-calendar/the-events-calendar/blob/master/src/Events/Block_Templates/Controller.php), [single template](https://github.com/the-events-calendar/the-events-calendar/blob/master/src/Events/Block_Templates/Single_Event/Single_Block_Template.php)). It shows the overall shape, but creel should use the 6.7 API instead.
- **Reference implementation:** Justin Tadlock's Developer Blog tutorial registers `single-book` and `archive-book` templates for a CPT, loading the markup from files in the plugin ([tutorial](https://developer.wordpress.org/news/2024/08/registering-block-templates-via-plugins-in-wordpress-6-7/)). It is the closest small-scale model for creel's catch pages.

## 7. Options considered

| Option | Strengths | Weaknesses |
|---|---|---|
| **A. Dual: blocks with shortcode wrappers, block templates for block themes, content injection or PHP overrides for classic** | Works with any theme and page builder; native Site Editor experience on the owner's own site; one render path | Two thin integration layers to test; more initial work |
| B. Block-only (blocks, `register_block_template`) | Least code; "latest"; fits Ipsum | Classic-theme sites get no catch pages; page builders get uneditable blocks; contradicts the plan |
| C. Shortcodes and classic PHP templates only | Simple, familiar, works in page builders | Breaks or looks wrong in block themes (§3.2 caution); no Site Editor or Global Styles integration; core calls shortcodes legacy |

Recommendation: **A**, built in this order: blocks and the block-theme templates first, because that is the owner's own setup, then shortcode wrappers and the classic content-injection path.

## Open questions

1. **CPT or custom tables for catches?** (data-model ticket). The template hierarchy, Query Loop, Site Editor "Add template" and `core/post-meta` bindings all assume a post type. Records only in custom tables would need custom rewrite rules, `template_include` or hierarchy filters, and a custom bindings source. A hybrid (a CPT for addressability plus tables for geo or relational data) keeps the theme machinery working.
2. **Minimum WordPress version.** `register_block_template()` needs 6.7, PHP-only blocks need 7.0, and the always-iframed editor arrived in 7.1. Which floor should creel declare?
3. **Leaflet in the iframed editor.** Does an interactive map preview work inside the editor iframe, or should the editor show a static or server-rendered placeholder? This needs a prototype.
4. **Front-end interactivity stack** for the catch database and map filters: the Interactivity API, plain JS, or React. Does the choice need to work inside shortcodes on classic themes (unverified, §4.2)?
5. **Template granularity.** Should a catch page be one monolithic "catch details" block, or many small field blocks and bindings that owners can rearrange in the Site Editor?
6. **Default classic-theme behaviour.** Should it be `the_content` injection only, or full PHP templates via `template_include`? And should classic sites get the catch archive as `archive-creel_catch.php`, or as an ordinary page containing the catch-database block or shortcode?
7. **Reusable pieces without template parts.** `register_block_template()` can't register template parts. Would block patterns (not researched here) fill that role, for example a "catch card" for Query Loops?
8. **Upgrades of customised templates.** Owners' Site Editor copies and theme overrides don't receive creel's template changes. Is a WooCommerce-style "outdated override" notice worth building?
9. **Native page-builder widgets** (for example Elementor widgets) beyond shortcodes: in scope at all?
