# Project: Open-source Self-hosted Fishing Journal

## Overview

Build an open-source, self-hosted fishing journal and publishing platform as a WordPress plugin.

The application combines features of a traditional blog, fishing logbook, and geographic catch database.

The primary goal is to provide an alternative to commercial fishing applications such as Fishbrain, emphasizing personal data ownership, structured catch records, geographic visualization, and customizable public presentation.

This is fundamentally a single-owner publishing application, not a multi-user social platform.

Each installation represents an individual angler's fishing journal. Other anglers should be able to independently install the plugin on their own WordPress websites and customize the resulting site using standard WordPress themes, plugins, and tools.

## Project philosophy

- Self-hosted and independently operated.
- Open-source and portable between WordPress installations.
- No dependency on a centralized service or proprietary platform.
- Personal fishing records should remain accessible independently of external APIs.
- Favor WordPress conventions and interoperability over building a completely separate website framework.
- Prioritize useful personal functionality over social networking or multi-user scalability.

## Core data model

The application should distinguish between the following entities:

### Fishing sessions
Individual fishing outings.

Fields may include:
- Start and end timestamps.
- General fishing location.
- Weather and environmental conditions.
- Notes and descriptions.
- Associated catches.
- Associated fishing reports.

Sessions should be recordable even when no fish are caught.

### Catches
Individual fish caught during a fishing session.

Fields may include:
- Species.
- Weight.
- Length.
- Catch timestamp.
- Geographic coordinates.
- Named fishing location.
- Multiple photographs.
- Associated fishing equipment.
- Lure or bait.
- Catch notes.
- Environmental conditions, where appropriate.

Catches must be independently addressable and queryable rather than being stored as unstructured content inside blog posts.

### Posts
Editorial content such as:
- Fishing reports.
- Fishing stories.
- Equipment reviews.
- Local fishing guides.
- General articles.

Posts should support rich text, photographs, and references to one or more fishing sessions or individual catches.

Posts and catches are separate content types.

### Locations
Named fishing spots and geographic locations.

Should support coordinates, descriptions, and reusable references from catch and session records.

### Equipment
A personal equipment catalog containing:
- Rods.
- Reels.
- Fishing lines.
- Lures.
- Hooks.
- Terminal tackle.
- Other fishing equipment.

Equipment should be reusable across multiple catch records.

### Species
A reusable catalog of fish species, including common names and scientific names where useful.

### User profile
An optional profile representing the site's owner.

This should be kept simple and primarily intended for displaying the angler's biography and information on the public website.

Do not design the application around multiple anglers sharing an installation. WordPress's existing user system can be leveraged where appropriate, but multi-user ownership, permissions, and social functionality are not project priorities.

## Public-facing website

The plugin should provide the functionality necessary to construct a fishing journal using standard WordPress customization tools.

Suggested primary sections:

1. **Posts:** Fishing reports, stories, and articles.
2. **Catches:** Searchable and filterable catch database.
3. **Map:** Interactive geographic visualization of catches.
4. **Statistics:** Personal fishing statistics and records.
5. **Equipment:** Personal equipment catalog.
6. **About:** Angler profile and site information.

Implementation should favor compatibility with WordPress themes and page builders.

Consider using:
- Custom post types where appropriate.
- Custom database tables for relational or geographically intensive data.
- Shortcodes and/or Gutenberg blocks for embedding application components.
- WordPress template hierarchy and theme overrides.
- REST API endpoints for application data.
- Standard WordPress media management.

The plugin should not require users to adopt a specific theme or frontend design.

Provide sensible default templates and styling, but allow users to override them using ordinary WordPress customization techniques.

## Core functionality

1. CRUD operations for catches and fishing sessions.
2. Ability to associate multiple catches with one fishing session.
3. Rich-text fishing reports with catch and session references.
4. Multiple photographs per catch and post.
5. Personal equipment catalog.
6. Interactive map displaying catch locations.
7. Searchable and filterable catch database.
8. Individual public catch pages.
9. Responsive frontend suitable for desktop and mobile.
10. Configurable public visibility and geographic precision for catch locations.
11. Statistics and personal records.
12. CSV import and export.

## Interactive mapping

Investigate Leaflet and OpenStreetMap as the initial mapping solution.

Requirements:
- Display catches as geographic markers.
- Allow users to open individual catch records from map markers.
- Support filtering by species, date, location, and other catch attributes.
- Support configurable coordinate precision for public display.
- Avoid unnecessary dependencies on proprietary mapping services.

## Environmental data

Future functionality should include automatic enrichment of catch and session records.

Potential integrations:
- Historical weather data.
- Air temperature.
- Wind speed and direction.
- Barometric pressure.
- Precipitation.
- Moon phase.
- Sunrise and sunset.
- Water temperature where a reliable source is available.
- USGS stream gauge data.

Investigate Open-Meteo for historical weather integration.

Store retrieved environmental values with the fishing record rather than relying on external APIs to reconstruct historical information.

External services should be optional enhancements. Failure or unavailability of an integration must never prevent the user from creating or accessing fishing records.

## Architecture and technology

### WordPress plugin

WordPress should provide:
- CMS functionality.
- Authentication and administration.
- Media management.
- Database connectivity.
- REST API infrastructure.
- Theme and plugin interoperability.

The custom plugin should provide all fishing-specific functionality.

Evaluate the use of:
- Custom post types for editorial and individually addressable content.
- Custom database tables for catches, sessions, equipment, and other relational records where appropriate.
- WordPress taxonomies for species and other useful classifications.
- WordPress REST API for structured data access.

Avoid forcing complex relational data into post metadata if dedicated tables offer a cleaner solution.

### Frontend

Investigate an approach that balances interactive functionality with WordPress compatibility.

Possible technologies:
- PHP-rendered WordPress templates.
- JavaScript or TypeScript.
- React for complex interactive components, where justified.
- Leaflet for mapping.

Avoid introducing an entirely separate frontend application unless there is a compelling technical reason.

### Database

Use the database supported by the target WordPress installation, primarily MySQL or MariaDB.

The plugin should manage its own schema migrations and avoid modifying WordPress core tables.

### Deployment

The primary development and deployment environment will be a native WordPress installation hosted in a Proxmox LXC.

Docker is not a requirement for development or deployment.

However, the plugin should be portable and should not depend on any particular hosting arrangement.

Consider optional Docker-based distribution in the future to make installation easier for users who prefer containerized hosting.

If Docker distribution is implemented, consider read-only application code and persistent volumes for database and media storage.

## Extensibility and open-source distribution

The plugin should be designed so another individual can install it on their own WordPress website.

Priorities:
- Straightforward installation and upgrades.
- Database schema versioning and migrations.
- Sensible default settings.
- No hardcoded personal information, locations, or equipment.
- Configurable species and equipment catalogs.
- WordPress theme compatibility.
- Documented shortcodes, blocks, and REST endpoints.
- Data import and export.
- Minimal external dependencies.

Each installation should be independent. There is no requirement for centralized accounts, shared databases, a central API, or a common community platform.

## Future functionality

Potential additions after the initial release:
- Historical weather enrichment.
- Moon phase and astronomical calculations.
- Advanced statistics and analytics.
- More detailed map filtering.
- Public fishing location directories.
- Equipment performance statistics.
- Additional weather and water condition integrations.
- Optional integrations with other fishing applications.

## Development approach

Before writing implementation code:

1. Evaluate the WordPress plugin architecture and relevant existing WordPress APIs.
2. Propose a database schema and entity relationships.
3. Determine which entities should use custom post types versus dedicated database tables.
4. Design the REST API and frontend integration.
5. Investigate Leaflet and mapping integration.
6. Identify external service dependencies.
7. Establish a maintainable plugin directory structure.
8. Propose database migration and upgrade strategies.
9. Establish an incremental development roadmap.

Prioritize a maintainable, self-hostable, single-owner fishing journal.

The first release should focus on personal fishing records, fishing sessions, catch management, interactive mapping, and public presentation.

Avoid premature implementation of multi-user functionality, social networking, centralized hosting, or subscription infrastructure.