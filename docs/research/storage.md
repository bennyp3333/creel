# Storage: custom post types, custom tables, or both?

Research for ticket #3. Researched 2026-12-10 against WordPress 7.2.0 (the latest release tag), the MySQL 8.4 and MariaDB docs, and the docs or source of WooCommerce, The Events Calendar, GeoDirectory, Geo Mashup, WP Store Locator and Pods. Core source links are pinned to the `7.2.0` tag so the line numbers stay valid.

This is research, not a decision. A later grilling ticket decides with the owner.

## Answer

**Bottom line.** At creel's scale (a few thousand catches), the database doesn't force custom tables. The deciding factors are how much WordPress gives for free and how much code the owner has to maintain. The recommended model is **WordPress-native**:

- **Custom post types** for records that need their own page and editor (catches, sessions).
- **Taxonomies** for the reusable catalogs that catches link to (species, locations, equipment). Taxonomies are WordPress's own many-to-many link, a `term_relationships` table keyed on (object, term) ([schema source][src-schema-termrel]), so the relational data stays out of post meta, as the plan asks.
- **Registered post meta** only for a catch's or session's scalar facts (weight, length, time, coordinates, conditions).

All reads and writes go through one small data-access class. If the map or statistics queries outgrow post meta later, a **derived "catch index" table** can then be added behind that class without touching templates or the REST API. That table would be rebuilt from the posts, the same pattern as WooCommerce's product lookup table.

What to avoid in release 1:

- **Custom tables as the source of truth** for any record. Each such table costs an admin UI, public pages, SEO, revisions, export and visibility rules that the owner would have to build and maintain.
- **Spatial column types.** Plain decimal latitude and longitude are enough at this scale, and they behave the same on MySQL and MariaDB.

**Recommended storage per record type**

| Record | Recommended storage | Main alternative to weigh in the grilling |
|---|---|---|
| Catch | Public custom post type (for example `creel_catch`) with `show_in_rest`, editor (notes), featured image (cover photo), custom fields and revisions. Weight, length, time, latitude, longitude and conditions are registered post meta. Species, location and equipment are taxonomy terms. | The same post type plus a custom table that holds the typed facts (the hybrid in section 5). |
| Fishing session | Custom post type (for example `creel_session`). Start and end times and conditions are post meta. Each catch stores its session's ID in post meta. Whether sessions get public pages is open. | Sessions as a custom table row. Not recommended, because a session needs notes, an editor and possibly a page. |
| Species | Taxonomy (for example `creel_species`). Scientific name in term meta. | None worth it: a taxonomy fits a reusable catalog well. |
| Location | Hierarchical taxonomy (for example region, then water, then spot). Coordinates and default public precision in term meta. | A custom post type, if location pages need rich content (future "location directories"). |
| Equipment | Hierarchical taxonomy (rods, reels, line, lures and so on, by type). Brand and model in term meta. Can also be attached to ordinary posts, so reviews and catches share one equipment page. | A custom post type, if each item needs a rich page, a gallery or its own editor. |
| Photos | Media library attachments. The catch keeps an ordered list of attachment IDs in meta, and the featured image is the cover. | Attaching photos through `post_parent`, a single column, so each photo has only one parent ([schema source][src-schema-posts]). Core's `get_attached_media` reads that link ([get_attached_media][dev-attached-media]). |
| Posts (reports, stories, reviews) | Core `post`, registered for the same species, location and equipment taxonomies. Links to specific catches and sessions use block attributes or post meta (for the REST and blocks ticket). | None. |
| Map, filter and statistics queries | Release 1: WP_Query with tax and meta queries over the above. Later, if needed: a derived `{prefix}creel_catch_index` table keyed by post ID, with typed columns, rebuilt from post data. | Building the index table from day one. |
| Coordinates | Two decimal numbers (latitude and longitude) with 6 decimal places, about 11 cm. They are post meta now and become `DECIMAL(9,6)` columns if the index table is built. No `POINT` or spatial index. | MySQL/MariaDB spatial types (section 2.4). Not worth it here. |

The rest of this file gives the evidence.

---

## 1. What each approach gives for free and what it costs

| Capability | Custom post type + meta + taxonomies | Plugin's own tables |
|---|---|---|
| **Admin screens** | Registering a post type gives it "a new top-level administrative screen" for listing and editing ([Registering custom post types][dev-reg-cpt]). Taxonomies add their own screens and, with `show_admin_column`, a column on the list screen ([register_taxonomy][dev-reg-tax]). | You build the list, edit and delete screens yourself. Core's list-table class, `WP_List_Table`, "is marked as private, developers should use this only at their own risk … as this class is subject to change in future WordPress releases" ([WP_List_Table][dev-list-table]). |
| **Block editor** | Available when `show_in_rest` is true: "Must be true to enable the Gutenberg editor" ([register_post_type][dev-reg-pt]). Meta fields are edited in classic meta boxes, which "the block editor does support", or in a sidebar or block bound to the registered meta via `useEntityProp`. The handbook recommends porting older meta boxes to the second approach ([Meta boxes guide][dev-metabox]). | None for the record itself. Notes would be a plain textarea, or you embed an editor yourself. |
| **REST API** | A full CRUD route at `/wp/v2/<rest_base>` through `WP_REST_Posts_Controller` ([register_post_type][dev-reg-pt]). Every taxonomy with `show_in_rest` becomes a filter parameter on that route ([source][src-rest-tax]). `after` and `before` filter on the post date ([source][src-rest-after]). Registered meta appears in responses if `show_in_rest` is set and the post type supports `custom-fields` ([register_meta][dev-reg-meta]). Core has **no meta-value filter parameter** ([REST posts reference][dev-rest-posts]), so map-bounds filtering needs the `rest_{post_type}_query` filter ([source][src-rest-query-filter]) or a custom route. | You write a controller: "The controller pattern is a best practice for working with complex endpoints" ([Adding custom endpoints][dev-rest-custom]). Without a `permission_callback`, the REST API "will issue a `_doing_it_wrong` notice" (same source). You also write the schema, validation and sanitising. |
| **Revisions** | The `revisions` supports flag ([register_post_type][dev-reg-pt]). Since 6.4, registered meta can be revisioned with `revisions_enabled` ([register_meta][dev-reg-meta]). | None, unless you build history tables. |
| **Permalinks and public pages** | `rewrite`, `has_archive` and the template hierarchy: `single-{post-type}.php`, `archive-{post_type}.php` and `taxonomy-{taxonomy}.php`. "In block themes, HTML files are used instead, but the template hierarchy is the same" ([Template hierarchy][dev-template-hierarchy]). Themes can override any of these templates. | You add rewrite rules ([add_rewrite_rule][dev-add-rewrite]), query variables, template loading and pagination yourself. Pods, which offers both models, warns that its table-based types need "Pods Pages for detail pages" ([Pods tutorial][pods-act-tutorial]). |
| **Sitemaps and SEO** | Core sitemaps include every public, viewable post type automatically ([source][src-sitemaps]). SEO plugins are built around post types. | Pods: "You may also have issues integrating many popular WordPress plugins that only support Post Types" ([Pods tutorial][pods-act-tutorial]). Sitemaps need a custom provider ([wp_register_sitemap_provider][dev-sitemap-provider]). |
| **Search** | Core search covers `post_title`, `post_excerpt` and `post_content` (`search_columns` since 6.2), but **not meta** ([source][src-search]). Catch notes in the post content are searchable for free. Weight and species are not searched as text, but they are filters anyway. | You write your own search. |
| **Visibility** | `post_status` (draft, private, publish, trash) is enforced by WP_Query and the REST permission checks. | You add a status column and check it in every query and endpoint. |
| **Export and import** | Tools → Export (WXR) exports post types with `can_export`, together with their post meta, terms, term meta and comments ([source][src-export]). The WordPress Importer plugin reads back posts, custom post types, post meta, terms and term meta ([WordPress Importer][wp-importer]). | Not included in WXR. Core's exporter reads only posts and terms, with their meta, term relationships and comments ([source][src-export-file]). The plan's CSV import/export is needed either way. |
| **Other plugins and themes** | Anything that works on posts also works here: SEO, caching, translation, page builders, the Query Loop block ([core blocks][dev-core-blocks]), and Block Bindings. Since 6.5, Block Bindings can show registered meta (`show_in_rest`, no leading underscore) in core Paragraph, Heading, Image and Button blocks without a custom block ([Block Bindings][dev-block-bindings]). | Other plugins can't see the data unless you integrate it yourself. |
| **Data typing and integrity** | `meta_value` is `longtext`, with no per-key type and no uniqueness on (post, key) ([schema source][src-schema-postmeta]). The REST layer casts types back because "some native types cannot be stored correctly in the database, such as booleans" ([source][src-rest-meta]). | Typed columns, `NOT NULL` and unique keys. See section 4 for foreign keys. |
| **Schema changes** | None: meta keys are registered in PHP. | Migrations through `dbDelta` plus a version option (section 4). |

**Takeaway.** Most of the plan's public-site requirements come free with post types: individual catch pages, theme overrides, sitemaps and SEO, an editor for notes, revisions, the REST API and per-record visibility. With custom tables, the owner has to rebuild each of them.

## 2. Querying a few thousand catches

### 2.1 How post meta is stored and queried

- **Storage.** `wp_postmeta` has four columns: `meta_id`, `post_id`, `meta_key varchar(255)` and `meta_value longtext`. It is indexed on `post_id` and on the first 191 characters of `meta_key`. **`meta_value` has no index** ([schema source][src-schema-postmeta]).
- **Joins.** Each `meta_query` clause joined by `AND` adds another `INNER JOIN` on `wp_postmeta` ([join source][src-mq-join]). Only clauses joined by `OR` can share a join ([alias source][src-mq-alias]). A bounding-box filter (latitude between A and B, and longitude between C and D) therefore needs two joins, and a minimum-weight filter adds a third.
- **Numeric comparisons.** Comparing numbers means wrapping the value in a cast, `CAST(meta_value AS DECIMAL(…))` ([source][src-mq-cast-where]). The `type` argument allows `NUMERIC`, `DECIMAL(p,s)`, `DATE`, `DATETIME` and others ([source][src-mq-cast]). A cast of an unindexed column can't use an index, so MySQL scans every row for that meta key.
- **Real example.** WP Store Locator, a post-type-based store locator on wordpress.org, writes its radius search as raw SQL against `wp_postmeta`. It joins latitude and longitude separately and adds anti-joins because "WordPress allows more than one row per meta key and an importer can create a second set". Without them, "the joins pair a latitude from one set with a longitude from another". The comment mentions measurements "on a 2.5k store dataset" ([WP Store Locator 3.1.2 source][wpsl-search]). This shows two things: post-meta geo queries do work in production at this scale, and you end up hand-writing SQL that guards against meta's lack of constraints.

### 2.2 How taxonomies and post columns query

- **Taxonomy filters.** Species, location and equipment as taxonomies give indexed joins through `term_relationships`. Core REST offers them as filters with no custom code ([source][src-rest-tax]), and archive pages come free.
- **Date filters.** `wp_posts` has the composite index `type_status_date (post_type, post_status, post_date, ID)` ([schema source][src-schema-posts]). If the catch time is also written to `post_date`, date-range filters and "newest first" lists use that index. The core REST `after`/`before` parameters filter on it ([source][src-rest-after]), and date archives work. One catch: `post_date` is in the site's timezone (see Open questions).

With this layout, only the numeric filters (weight, length, map bounds) remain as meta queries.

### 2.3 Does scale force custom tables? Not at a few thousand catches

- **WooCommerce's benchmark.** The benchmark behind WooCommerce's move to custom order tables used about 400,000 orders, with `wp_postmeta` at "about 2GB (1.4 million rows)". At that size, custom tables made order creation about 5× faster, metadata search about 10× faster and filtering by customer about 40× faster ([HPOS benchmark][wc-hpos-bench]).
- **Creel's size.** A few thousand catches with about 10 meta keys each comes to tens of thousands of meta rows, about two orders of magnitude smaller.
- **Production evidence.** WP Store Locator runs its geo search on post meta for datasets of a similar size ([source][wpsl-search]).

The real costs of post meta at this scale are about writing queries, not speed:

- casts and multiple joins
- awkward aggregation for statistics (largest fish per species, catches per month)
- no type or uniqueness guarantees

Those costs are what a derived index table removes (section 5).

### 2.4 Spatial types versus plain latitude/longitude columns

**What spatial indexes need**

- **MySQL.** MySQL builds R-tree `SPATIAL` indexes on InnoDB and MyISAM, and "columns in spatial indexes must be declared `NOT NULL`" ([Creating spatial indexes][mysql-spatial-create]). In MySQL 8.4, "the optimizer ignores `SPATIAL` indexes on columns that have no `SRID` attribute", so the column must be declared with an SRID, for example `GEOMETRY NOT NULL SRID 4326` ([Spatial index optimization][mysql-spatial-opt]). Index use applies to functions "such as `MBRContains()` or `MBRWithin()`" ([Using spatial indexes][mysql-spatial-use]).
- **MySQL axis order.** SRID 4326 (WGS 84) has the axis order `AXIS["Lat",NORTH],AXIS["Long",EAST]` ([Spatial reference systems][mysql-srs]). MySQL's WKT parser follows the SRS's order by default (`axis-order=srid-defined`) ([WKT functions][mysql-wkt]). In MySQL, `POINT(lat lng)` is therefore the right way round for 4326.
- **MariaDB.** MariaDB also has spatial indexes on InnoDB, MyISAM and Aria ([MariaDB SPATIAL INDEX][mariadb-spatial-index]). However, "in MariaDB, the SRID value is just an integer associated with the geometry value. All calculations are done assuming Euclidean (planar) geometry" ([MariaDB ST_SRID][mariadb-st-srid]). Porting MySQL 8's geographic functions to MariaDB was only marked fixed in 12.0.1 ([MDEV-17398][mariadb-mdev-17398]).

**Why it's not worth it for creel**

1. **Portability.** The plugin has to run on whatever MySQL or MariaDB the host offers. WordPress recommends MySQL 8.4+ or MariaDB 10.11+, but "also works with … MySQL 5.5.5+" ([requirements][wp-requirements]), and core still declares `$required_mysql_version = '5.5.5'` ([source][src-version]). Spatial behaviour (SRID handling, axis order, geographic versus planar maths) differs between the two engines, so the same SQL could return different results.
2. **Scale.** A plain B-tree index already narrows a bounding box well enough for a few thousand rows. In a composite `(lat, lng)` index, a range on `lat` uses the index, but "the optimizer uses it but considers no more key parts" ([Range optimization][mysql-range]), so `lng` is then filtered row by row. That costs nothing noticeable at this size.
3. **Tooling.** `dbDelta` does recognise `SPATIAL KEY` lines ([source][src-dbdelta-keys]), but spatial columns still mean extra SQL (`ST_GeomFromText`, `MBRContains`) that the owner would have to learn and maintain.
4. **Precedent.** Mature geo plugins use plain columns. Geo Mashup stores `lat FLOAT(11,7)` and `lng FLOAT(11,7)` with ordinary `KEY lat` and `KEY lng` indexes ([Geo Mashup source][geomashup-db]). GeoDirectory stores `latitude` and `longitude` as `VARCHAR(22)` in its detail table and indexes country, region and city instead ([GeoDirectory source][geodir-cols]).

**Recommendation:** store coordinates as plain decimal values, `DECIMAL(9,6)` if they become columns. `DECIMAL` stores "exact numeric data values", and the scale is the number of digits after the decimal point ([MySQL fixed-point types][mysql-decimal]); 6 decimal places is about 11 cm of latitude. Reconsider spatial types only if creel later needs polygon queries (for example, "catches inside this lake's outline").

**Privacy note.** Registered meta with `show_in_rest` is returned to anyone who can read the post. Precise coordinates for a published catch would therefore leak through `/wp/v2/...` unless hidden. Core strips nested meta properties whose schema `context` doesn't include the request's context ([rest_filter_response_by_context source][src-rest-context]), so a schema of `'context' => ['edit']` keeps them out of public responses. Requesting `context=edit` requires the edit capability for the post type ([source][src-rest-edit-perm]). Any other route, such as a map endpoint, must apply the public-precision rounding on the server. The same care is needed with custom tables, but there the plugin writes every endpoint itself.

## 3. What mature plugins learned

**WooCommerce product lookup tables (3.6, 2019): the derived-index hybrid**

- Products stayed a post type. WooCommerce added `wc_product_meta_lookup`, keyed by product (post) ID, which holds the fields used for searching, sorting and filtering: SKU, price range, stock, rating and sales. The stated reason: "Post meta is super flexible, but not that efficient when we need to sort or filter by many meta values at once." The table is refreshed when a product is saved, and there is a "regenerate" tool, also available from WP-CLI ([WooCommerce 3.6 performance post][wc-36-lookup]).
- **Lesson: derived tables drift.** As recently as October 2026, an issue showed that three code paths refreshed the lookup row through the generic data store instead of the product type's own store. That overwrote `max_price` and "skew[ed] price filtering and sorting until the product is saved again" ([issue #69970][wc-issue-69970], closed 2026-11-06). Every write path has to update the index, and a "rebuild index" button is essential.

**WooCommerce HPOS (custom order tables): the full move to custom tables**

- Orders moved from `wp_posts`/`wp_postmeta` to `wc_orders`, `wc_order_addresses`, `wc_order_operational_data` and `wc_orders_meta`. HPOS became the default for new stores in 8.2 ([HPOS docs][wc-hpos-docs]). Before, each new order needed "one INSERT for the record in the `posts` table + almost 40 INSERTs" for meta, and searches had "to join the `postmeta` table multiple times" ([HPOS schema post][wc-hpos-schema]). The main table holds the old posts columns plus "columns for meta values that are used most frequently". A meta table remains for extensions' data (same source).
- **Lesson: an abstraction layer made the move possible.** For plugins that read orders through the `WC_Order` class, part of "the CRUD layer introduced in WooCommerce 3.0 in 2017", "the transition should be seamless" ([HPOS roadmap][wc-hpos-roadmap]). Code that touched posts directly became unreliable: "directly reading from these WordPress tables may mean reading an outdated order, … directly writing to these tables may mean updating an order that will not be read" ([HPOS recipe book][wc-hpos-recipes]). Extensions now have to declare compatibility with `FeaturesUtil::declare_compatibility( 'custom_order_tables', … )` (same source).
- **Lesson: even after leaving posts, WordPress still wants a post row.** With sync off, HPOS writes a placeholder `shop_order_placehold` post for each order to "ensure the invariant post.ID == order.id will always be true" ([HPOS roadmap][wc-hpos-roadmap]). The rollout was opt-in at first. A compatibility mode synchronises the two stores and settles conflicts by comparing update times (same source).

**The Events Calendar (6.0 "Custom Tables V1"): CPT kept, custom tables added for queries**

- Events stay a `tribe_events` post type ("there will always be a single post entry in the `posts` table"), but queries that "used to JOIN on postmeta" now go to `tec_events` and `tec_occurrences`. The tables also model recurring-event occurrences and series. The docs note that the old `post_parent` link between related events "would be broken" once a single occurrence was edited ([TEC custom tables docs][tec-ct1]).
- **Lesson: custom tables add an operational failure mode.** After a site is moved to a new host, the custom tables can go missing and the calendar shows empty. The documented fix deletes the `tec_ct1_..._schema_version` options so the schema code recreates the tables ([TEC knowledgebase][tec-empty]). Data in core tables doesn't have this failure mode on its own: a migration that lost `wp_posts` would lose the whole site, so it gets noticed and fixed.

**GeoDirectory: CPT plus a per-post-type detail table as the source of truth**

- Each listing type is a post type, plus a `{post_type}_detail` table with `post_id` as its primary key. The table duplicates `post_title`, `post_status`, categories and tags, and adds location columns ([source][geodir-tables], [columns][geodir-cols]). GeoDirectory also has its own attachments table for listing images, with file path, post ID, order and a featured flag (same source).
- **Lesson:** this is the "CPT shell + custom table" hybrid at full strength. It works, but it means copying post fields into a second table and keeping them in step.

**Geo Mashup: posts plus a location table and a relationship table**

- `geo_mashup_locations` holds `lat`/`lng` floats (B-tree indexed, unique on the pair), and `geo_mashup_location_relationships` links any object (post, user, comment) to a location. The schema is created with `dbDelta` and tracked with a `geo_mashup_db_version` option ([source][geomashup-db]).
- **Lesson:** it's a clean example of keeping posts for content and a small custom table only for geographic data, with plain lat/lng columns.

**WP Store Locator: CPT + post meta all the way**

- It runs a geo search on post meta with hand-written SQL, as described in section 2.1 ([source][wpsl-search]).
- **Lesson:** post meta is viable at a few thousand records, at the cost of defensive SQL.

**Pods: a framework that offers both storage models**

- Pods "strongly advise[s] that you stick to Custom Post Types" unless you specifically need separate tables. It names three such cases: data shared with other software, queries over roughly 15+ fields at once, and data that is reset periodically ([What are ACTs][pods-act]).
- With table-based types, "most WordPress functions for handling posts, such as the_post() and get_post_meta() will not be available", detail pages need Pods Pages, and SEO plugins may not work ([Pods tutorial][pods-act-tutorial]). Its comparison table marks revisions as unavailable for table-based types ([Compare content types][pods-compare]).

**What the cases add up to**

1. None of these plugins dropped the post type for records that have public pages. HPOS orders aren't public pages, and even they keep a placeholder post.
2. Custom tables arrive when post meta can't support the **queries**. The usual shape is a table keyed by post ID next to the post type.
3. The thing that makes a later storage change survivable is a **data-access layer** that the rest of the code goes through (WooCommerce CRUD, TEC's ORM).
4. Derived tables drift, and custom tables can go missing. Both need tooling: rebuild and recreate.

## 4. Running custom tables

**Creating and upgrading**

- **The basic recipe** ([Creating tables with plugins][dev-tables]):
  - Load `wp-admin/includes/upgrade.php`, then call `dbDelta()` with a `CREATE TABLE` statement that uses `$wpdb->prefix` and `$wpdb->get_charset_collate()`.
  - Store a schema version in an option.
  - On a later hook such as `plugins_loaded`, compare it with the code's version and re-run `dbDelta`, because "the activation function registered with register_activation_hook() is not called when a plugin is updated".
- **Formatting rules.** `dbDelta` is strict about formatting (same source):
  - each field on its own line
  - "two spaces between the words PRIMARY KEY and the definition"
  - `KEY` rather than `INDEX`
  - lowercase field types
  - no backticks around field names
  - lengths on all fields that accept one
- **What dbDelta can't do.** It only creates tables, adds columns, changes column definitions and defaults, and adds indexes ([source][src-dbdelta-alter], [index adds][src-dbdelta-addindex]). A column that exists in the table but not in the new definition is left alone, the "This field exists in the table, but not in the creation queries?" branch, which does nothing ([source][src-dbdelta-nodrop]). **Renaming or dropping a column or index needs a hand-written `ALTER TABLE` migration**, which is what core's own upgrade routines do.
- **Foreign keys.** `dbDelta` treats only lines starting with `PRIMARY`, `KEY`, `INDEX`, `UNIQUE`, `FULLTEXT` or `SPATIAL` as indexes. Every other line is treated as a column ([source][src-dbdelta-keys]). Reading the code, a `FOREIGN KEY` or `CONSTRAINT` line would be retried later as `ADD COLUMN`. In practice, then, referential integrity (deleting a session's catches, and so on) is enforced in PHP, not by the database. With post types, the same is true. `wp_delete_post` re-parents only children of the same hierarchical type and attachments, and leaves other posts that point at the deleted one untouched ([source][src-delete-post]).
- **Uninstall.** Dropping the tables in `uninstall.php` is the plugin's job ([Uninstall methods][dev-uninstall]).

**Working with the REST API**

- Register routes on `rest_api_init`, preferably as a `WP_REST_Controller` subclass. Each route needs a `permission_callback`, args with validate and sanitize callbacks, and a schema ([Adding custom endpoints][dev-rest-custom]).
- All SQL goes through `$wpdb->prepare`.
- `WP_REST_Controller` provides only helpers, such as the standard `context`, `page`, `per_page` and `search` collection parameters ([source][src-rest-controller]). The posts controller's built-in behaviour has to be rewritten as needed: taxonomy and date filters, per-record permission and status checks, pagination headers, and links to terms and media.

**The maintenance bill for a new-to-WordPress owner**

Compared with post types, custom tables add:

- schema migrations, plus testing upgrades from every older version
- raw SQL
- a REST controller per table
- a hand-built admin UI (on a private core class or React)
- rewrite rules and template loading for public pages
- a sitemap provider
- export handling
- visibility checks in every query

Each is a place for a security bug, for example a missing capability check or unescaped SQL. None of them is needed with the post-type model.

## 5. Hybrids

There are three useful hybrid shapes, with different risk profiles.

**A. Post type as the source of truth, plus a derived index table** (WooCommerce product lookup)

- Catches stay a post type with registered meta. A table `{prefix}creel_catch_index (post_id PRIMARY KEY, session_id, species_term_id, caught_at DATETIME, weight_g, length_mm, lat DECIMAL(9,6), lng DECIMAL(9,6), status)` is rewritten on every save, trash, untrash and delete.
- Map bounds, filters and statistics read the table. Everything else reads posts.
- **Pros:**
  - Export, import, revisions, REST and the editor all keep working, because the table holds nothing that isn't also in posts.
  - The table can be dropped and rebuilt at any time ("Rebuild catch index" button or WP-CLI command).
  - Losing the table after a migration costs a rebuild, not data.
- **Cons:**
  - Sync code on every write path. WooCommerce still had bugs there in 2026 ([#69970][wc-issue-69970]).
  - A second representation to keep in mind.

**B. Post type as a shell, custom table as the source of truth** (GeoDirectory, and in part TEC and HPOS placeholders)

- The post holds the title, slug, content and status. The typed fields live only in the table.
- **Pros:** the cleanest typed schema, and no duplicated numbers.
- **Cons:**
  - WXR export and import lose the typed fields ([export source][src-export-file]).
  - Revisions don't cover them.
  - Core REST responses need `register_rest_field` or a custom controller to include them.
  - Every write path, including REST, quick edit, bulk edit and imports, must write both stores.
  - Missing-table failures lose real data.

**C. Taxonomies as the relational layer** (core WordPress)

- Species, locations and equipment as taxonomies, shared by catches and ordinary posts ([register_taxonomy accepts several object types][dev-reg-tax]).
- This gives indexed many-to-many links, archive pages, REST filters and admin UI with no custom tables at all. It is what the recommendation in the Answer is built on.

**Recommended order:** start with C plus post meta. Hide data access behind a repository class (the WooCommerce CRUD lesson). Add A only when a concrete query proves awkward or slow. Avoid B unless a later requirement can't be met any other way.

## 6. Maintainability summary

| | WordPress-native (C + meta) | + derived index (A) | Custom tables as truth (B, or all tables) |
|---|---|---|---|
| New concepts for the owner | Post types, taxonomies, registered meta, meta boxes, WP_Query, template hierarchy | The above + one table, `dbDelta`, sync hooks, a rebuild tool | The above + migrations, raw SQL, REST controllers, admin UI, rewrites, sitemaps, export |
| Documentation coverage | Core handbook topics, with examples throughout developer.wordpress.org | Mostly core, plus one well-trodden pattern | Fragmented. Several pieces rely on private or low-level APIs |
| Failure modes | Meta typing and duplicates (handled by registering meta and saving only through the data layer) | Index drift (fixed by a rebuild) | Lost or missing tables, failed migrations, data missing from exports |
| Effort to reverse later | Low: add A behind the data layer | Low: drop the table | High: moving data back into posts |

The WordPress-native model is the one an owner new to PHP can read, debug and extend from the official handbooks. It also keeps the door open: everything that would justify custom tables later can be added behind the data-access layer.

## Open questions

These are for the grilling ticket, or could become their own tickets.

1. **Locations and equipment: taxonomy or post type?** Taxonomies give many-to-many links and archive pages for free. Post types give each item an editor, gallery and rich page. That matters for future "public fishing location directories" and equipment pages.
2. **Secret spots.** A taxonomy's `public` flag applies to the whole taxonomy, not to individual terms. Per-location privacy, per-catch coordinate precision, and how both reach the map, the REST API, feeds and WXR exports need a design. Coarsening must happen on the server.
3. **Catch time and `post_date`.** Mirroring the catch time into `post_date` gives indexed date filters, REST `after`/`before` and date archives. However, `post_date` is in the site's timezone, while a catch on a trip may be in another. Should creel store a separate UTC time plus the timezone where it happened?
4. **Do sessions get public pages**, or are they private records that reports point to?
5. **Bait versus lure.** Is bait (for example live worms) part of the equipment taxonomy or a separate taxonomy?
6. **Photos.** Ordered attachment-ID list in meta, or attachments parented to the catch? Can one photo belong to two catches (a double hook-up)?
7. **How posts reference catches and sessions.** Block attributes, post meta, or both? This belongs to the REST and blocks ticket.
8. **Map loading strategy (Leaflet ticket).** With a few thousand points, sending all filtered markers once and clustering them in the browser may make server-side bounds queries unnecessary. That would weaken the case for an index table.
9. **Statistics.** Computed live from WP_Query results, cached (transients), or read from the derived index table? This decides whether table A is needed in release 1.
10. **Conditions and weather data.** Many fields per catch and session (temperature, wind, pressure, moon phase, gauge readings). Store them as one structured meta object or as separate keys? Statistics such as "catches by pressure" would push toward typed index columns.
11. **Units.** Store weight and length in metric (grams, millimetres) and convert for display? This affects meta types and any future index columns.
12. **Minimum database and PHP versions.** These aren't decided yet. They matter only if spatial types or newer SQL features are reconsidered.

---

## Sources

WordPress handbooks and reference (developer.wordpress.org, wordpress.org)

- `dev-reg-pt`: <https://developer.wordpress.org/reference/functions/register_post_type/>
- `dev-reg-cpt`: <https://developer.wordpress.org/plugins/post-types/registering-custom-post-types/>
- `dev-reg-meta`: <https://developer.wordpress.org/reference/functions/register_meta/>
- `dev-reg-tax`: <https://developer.wordpress.org/reference/functions/register_taxonomy/>
- `dev-list-table`: <https://developer.wordpress.org/reference/classes/wp_list_table/>
- `dev-metabox`: <https://developer.wordpress.org/block-editor/how-to-guides/metabox/>
- `dev-rest-custom`: <https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/>
- `dev-rest-posts`: <https://developer.wordpress.org/rest-api/reference/posts/>
- `dev-template-hierarchy`: <https://developer.wordpress.org/themes/basics/template-hierarchy/>
- `dev-add-rewrite`: <https://developer.wordpress.org/reference/functions/add_rewrite_rule/>
- `dev-sitemap-provider`: <https://developer.wordpress.org/reference/functions/wp_register_sitemap_provider/>
- `dev-core-blocks`: <https://developer.wordpress.org/block-editor/reference-guides/core-blocks/>
- `dev-block-bindings`: <https://developer.wordpress.org/block-editor/reference-guides/block-api/block-bindings/>
- `dev-tables`: <https://developer.wordpress.org/plugins/creating-tables-with-plugins/>
- `dev-uninstall`: <https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/>
- `wp-requirements`: <https://wordpress.org/about/requirements/>
- `wp-importer`: <https://wordpress.org/plugins/wordpress-importer/>
- `dev-attached-media`: <https://developer.wordpress.org/reference/functions/get_attached_media/>

WordPress core source (wordpress-develop, tag 7.2.0)

- `src-schema-postmeta`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L150-L158>
- `src-schema-posts`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L159-L189>
- `src-schema-termrel`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L85-L91>
- `src-mq-join`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L619-L646>
- `src-mq-alias`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L862-L906>
- `src-mq-cast`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L350-L366>
- `src-mq-cast-where`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L808-L814>
- `src-rest-meta`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/fields/class-wp-rest-meta-fields.php#L79-L130>
- `src-rest-context`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api.php#L3213-L3300>
- `src-rest-tax`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L3360-L3375>
- `src-rest-after`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L3027-L3031>
- `src-rest-query-filter`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L430-L444>
- `src-search`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-query.php#L1488-L1511>
- `src-export`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/export.php#L102-L108>
- `src-export-file`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/export.php>
- `src-rest-controller`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-controller.php#L341-L368>
- `src-rest-edit-perm`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L164-L170>
- `src-sitemaps`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/sitemaps/providers/class-wp-sitemaps-posts.php#L36-L50>
- `src-dbdelta-keys`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3082-L3092>
- `src-dbdelta-alter`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3284-L3313>
- `src-dbdelta-nodrop`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3302-L3304>
- `src-dbdelta-addindex`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3385-L3390>
- `src-delete-post`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/post.php#L4085-L4114>
- `src-version`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/version.php#L40-L57>

MySQL and MariaDB

- `mysql-spatial-create`: <https://dev.mysql.com/doc/refman/8.4/en/creating-spatial-indexes.html>
- `mysql-spatial-opt`: <https://dev.mysql.com/doc/refman/8.4/en/spatial-index-optimization.html>
- `mysql-spatial-use`: <https://dev.mysql.com/doc/refman/8.4/en/using-spatial-indexes.html>
- `mysql-srs`: <https://dev.mysql.com/doc/refman/8.4/en/spatial-reference-systems.html>
- `mysql-wkt`: <https://dev.mysql.com/doc/refman/8.4/en/gis-wkt-functions.html>
- `mysql-range`: <https://dev.mysql.com/doc/refman/8.4/en/range-optimization.html>
- `mysql-decimal`: <https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html>
- `mariadb-spatial-index`: <https://mariadb.com/kb/en/spatial-index/>
- `mariadb-st-srid`: <https://mariadb.com/docs/server/reference/sql-statements/geometry-constructors/geometry-properties/st_srid>
- `mariadb-mdev-17398`: <https://jira.mariadb.org/browse/MDEV-17398>

Plugin docs and source

- `wc-hpos-docs`: <https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/>
- `wc-hpos-schema`: <https://developer.woocommerce.com/2022/09/15/high-performance-order-storage-database-schema/>
- `wc-hpos-roadmap`: <https://developer.woocommerce.com/roadmap/high-performance-order-storage/>
- `wc-hpos-recipes`: <https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/>
- `wc-hpos-bench`: <https://developer.woocommerce.com/2023/03/17/performance-benchmarking-for-woocommerce-hpos/>
- `wc-36-lookup`: <https://developer.woocommerce.com/2019/04/01/performance-improvements-in-3-6/>
- `wc-issue-69970`: <https://github.com/woocommerce/woocommerce/issues/69970>
- `tec-ct1`: <https://docs.theeventscalendar.com/apis/custom-tables/events/>
- `tec-empty`: <https://dev.theeventscalendar.com/knowledgebase/how-to-troubleshoot-if-the-calendar-is-showing-empty-with-published-events-on-it/>
- `geodir-tables`: <https://github.com/AyeCode/geodirectory/blob/16ecb09da5b9b78c215799652f4ac67ee119d98e/includes/admin/class-geodir-admin-install.php#L697-L735>
- `geodir-cols`: <https://github.com/AyeCode/geodirectory/blob/16ecb09da5b9b78c215799652f4ac67ee119d98e/includes/admin/class-geodir-admin-install.php#L1137-L1194>
- `geomashup-db`: <https://github.com/cyberhobo/wordpress-geo-mashup/blob/439c5d933e327980d01478d5091411fd341d7b43/geo-mashup-db.php#L668-L720>
- `wpsl-search`: <https://plugins.svn.wordpress.org/wp-store-locator/tags/3.1.2/includes/frontend/search/class-search.php>
- `pods-act`: <https://docs.pods.io/learn/what-are-advanced-content-types/>
- `pods-act-tutorial`: <https://docs.pods.io/tutorials/choosing-pods-advanced-content-types-and-pods-pages/>
- `pods-compare`: <https://docs.pods.io/creating-editing-pods/compare-content-types/>

[dev-reg-pt]: https://developer.wordpress.org/reference/functions/register_post_type/
[dev-reg-cpt]: https://developer.wordpress.org/plugins/post-types/registering-custom-post-types/
[dev-reg-meta]: https://developer.wordpress.org/reference/functions/register_meta/
[dev-reg-tax]: https://developer.wordpress.org/reference/functions/register_taxonomy/
[dev-list-table]: https://developer.wordpress.org/reference/classes/wp_list_table/
[dev-metabox]: https://developer.wordpress.org/block-editor/how-to-guides/metabox/
[dev-rest-custom]: https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/
[dev-rest-posts]: https://developer.wordpress.org/rest-api/reference/posts/
[dev-template-hierarchy]: https://developer.wordpress.org/themes/basics/template-hierarchy/
[dev-add-rewrite]: https://developer.wordpress.org/reference/functions/add_rewrite_rule/
[dev-sitemap-provider]: https://developer.wordpress.org/reference/functions/wp_register_sitemap_provider/
[dev-core-blocks]: https://developer.wordpress.org/block-editor/reference-guides/core-blocks/
[dev-block-bindings]: https://developer.wordpress.org/block-editor/reference-guides/block-api/block-bindings/
[dev-tables]: https://developer.wordpress.org/plugins/creating-tables-with-plugins/
[dev-uninstall]: https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/
[wp-requirements]: https://wordpress.org/about/requirements/
[wp-importer]: https://wordpress.org/plugins/wordpress-importer/
[dev-attached-media]: https://developer.wordpress.org/reference/functions/get_attached_media/
[src-schema-postmeta]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L150-L158
[src-schema-posts]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L159-L189
[src-schema-termrel]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/schema.php#L85-L91
[src-mq-join]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L619-L646
[src-mq-alias]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L862-L906
[src-mq-cast]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L350-L366
[src-mq-cast-where]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-meta-query.php#L808-L814
[src-rest-meta]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/fields/class-wp-rest-meta-fields.php#L79-L130
[src-rest-context]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api.php#L3213-L3300
[src-rest-tax]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L3360-L3375
[src-rest-after]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L3027-L3031
[src-rest-query-filter]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L430-L444
[src-search]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/class-wp-query.php#L1488-L1511
[src-export]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/export.php#L102-L108
[src-export-file]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/export.php
[src-rest-controller]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-controller.php#L341-L368
[src-rest-edit-perm]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L164-L170
[src-sitemaps]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/sitemaps/providers/class-wp-sitemaps-posts.php#L36-L50
[src-dbdelta-keys]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3082-L3092
[src-dbdelta-alter]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3284-L3313
[src-dbdelta-nodrop]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3302-L3304
[src-dbdelta-addindex]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/upgrade.php#L3385-L3390
[src-delete-post]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/post.php#L4085-L4114
[src-version]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/version.php#L40-L57
[mysql-spatial-create]: https://dev.mysql.com/doc/refman/8.4/en/creating-spatial-indexes.html
[mysql-spatial-opt]: https://dev.mysql.com/doc/refman/8.4/en/spatial-index-optimization.html
[mysql-spatial-use]: https://dev.mysql.com/doc/refman/8.4/en/using-spatial-indexes.html
[mysql-srs]: https://dev.mysql.com/doc/refman/8.4/en/spatial-reference-systems.html
[mysql-wkt]: https://dev.mysql.com/doc/refman/8.4/en/gis-wkt-functions.html
[mysql-range]: https://dev.mysql.com/doc/refman/8.4/en/range-optimization.html
[mysql-decimal]: https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html
[mariadb-spatial-index]: https://mariadb.com/kb/en/spatial-index/
[mariadb-st-srid]: https://mariadb.com/docs/server/reference/sql-statements/geometry-constructors/geometry-properties/st_srid
[mariadb-mdev-17398]: https://jira.mariadb.org/browse/MDEV-17398
[wc-hpos-docs]: https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/
[wc-hpos-schema]: https://developer.woocommerce.com/2022/09/15/high-performance-order-storage-database-schema/
[wc-hpos-roadmap]: https://developer.woocommerce.com/roadmap/high-performance-order-storage/
[wc-hpos-recipes]: https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/
[wc-hpos-bench]: https://developer.woocommerce.com/2023/03/17/performance-benchmarking-for-woocommerce-hpos/
[wc-36-lookup]: https://developer.woocommerce.com/2019/04/01/performance-improvements-in-3-6/
[wc-issue-69970]: https://github.com/woocommerce/woocommerce/issues/69970
[tec-ct1]: https://docs.theeventscalendar.com/apis/custom-tables/events/
[tec-empty]: https://dev.theeventscalendar.com/knowledgebase/how-to-troubleshoot-if-the-calendar-is-showing-empty-with-published-events-on-it/
[geodir-tables]: https://github.com/AyeCode/geodirectory/blob/16ecb09da5b9b78c215799652f4ac67ee119d98e/includes/admin/class-geodir-admin-install.php#L697-L735
[geodir-cols]: https://github.com/AyeCode/geodirectory/blob/16ecb09da5b9b78c215799652f4ac67ee119d98e/includes/admin/class-geodir-admin-install.php#L1137-L1194
[geomashup-db]: https://github.com/cyberhobo/wordpress-geo-mashup/blob/439c5d933e327980d01478d5091411fd341d7b43/geo-mashup-db.php#L668-L720
[wpsl-search]: https://plugins.svn.wordpress.org/wp-store-locator/tags/3.1.2/includes/frontend/search/class-search.php
[pods-act]: https://docs.pods.io/learn/what-are-advanced-content-types/
[pods-act-tutorial]: https://docs.pods.io/tutorials/choosing-pods-advanced-content-types-and-pods-pages/
[pods-compare]: https://docs.pods.io/creating-editing-pods/compare-content-types/
