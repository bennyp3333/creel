# WordPress-native storage, with no creel database tables

creel stores catches and fishing sessions as post types, species and locations as taxonomies, gear as a private post type, photos and videos as Media Library attachments, and each record's facts as registered post meta. It creates no database tables of its own in the first release, even though `project-plan.md` asks for custom tables for catches, sessions and equipment. At a few thousand catches, post meta costs awkward queries, not speed (WooCommerce moved orders to custom tables at about 400,000 orders). Post types give admin screens, public pages, drafts, trash, search, the REST API, export and sitemaps for free. With custom tables, creel would have to build and maintain each of these, plus migrations, and its owner is new to WordPress and PHP. Every read and write goes through one creel data layer. If map or filter queries prove awkward, a derived catch-index table, rebuilt from the posts, can be added behind that layer without moving any data.

Decided on [Storage decision: which records are post types and which are custom tables?](https://github.com/bennyp3333/creel/issues/14), from the [storage research](https://github.com/bennyp3333/creel/blob/research/storage/docs/research/storage.md).

## Considered options

- **Custom tables as the source of truth**, the plan's model. They give typed columns, but WordPress's export leaves their data out, they can go missing when a site moves host, and every screen and endpoint would have to be hand-built.
- **Post types plus a derived index table from day one.** Deferred, not rejected: it needs sync code on every write, for queries that don't need it yet.

## Consequences

- WordPress shares a post's fields publicly unless told not to. Exact positions and private notes are registered as edit-only, and public code reads only cells.
- A taxonomy is either public or not as a whole, so Hidden locations need code to stay off the public site.
- Coordinates are plain decimal latitude and longitude, not spatial types, so they behave the same on MySQL and MariaDB.
