# creel: Overview
Last verified: 2026-12-10

## What it does
creel is an open-source, self-hosted fishing journal built as a WordPress plugin. Each install belongs to one angler, who logs fishing sessions and catches, keeps an equipment catalog, maps their catches and publishes reports on their own WordPress site. It is not meant to be a multi-user or social platform. Everything an angler needs works without external services, and outside data such as weather is an optional extra.

**Status: planning, no code yet.** The project is in the design phase. The full requirements are in [`project-plan.md`](../../project-plan.md); this overview doesn't repeat them.

## Project facts
- Repo: GitHub `bennyp3333/creel`, branch `main`. Issues are tracked in GitHub Issues (see [`issue-tracker.md`](issue-tracker.md)).
- License: GPL-2.0-or-later. [`LICENSE`](../../LICENSE) holds the GPL-2.0 text. The "or later" part goes in the plugin header (`License: GPL-2.0-or-later`) and in file headers, not in `LICENSE`.
- Target platform: WordPress with MySQL or MariaDB. Minimum WordPress and PHP versions haven't been decided.
- Dev environment (per the user): a native WordPress install in a Proxmox LXC, whose plugin folder is a clone of this repo updated with `git pull`. Docker isn't used.
- Local working copy: inside a Nextcloud-synced folder. No sync problems so far.

## Structure
```text
README.md              one-paragraph project description
LICENSE                GPL-2.0 text (project is GPL-2.0-or-later)
project-plan.md        full requirements: data model, public site, mapping, environmental data, architecture
next-steps.md          step-by-step route from plan to code using the mattpocock-skills workflow
CLAUDE.md              "Agent skills" section pointing at docs/agents/
docs/agents/
  OVERVIEW.md          this file
  CHANGELOG.md         one dated line per structural change
  issue-tracker.md     gh commands for issues, sub-issues, blocking and wayfinder maps
  triage-labels.md     the five triage labels (default names)
  domain.md            how skills read GLOSSARY.md and docs/adr/ (single-context)
```
`GLOSSARY.md` and `docs/adr/` don't exist yet. `/domain-modeling` creates them as terms and decisions get settled.

## Planned domain (from project-plan.md)
These are the plan's entity names. Use them in code and issues until `GLOSSARY.md` takes over.
- **Fishing session**: one outing. It can have zero or more catches.
- **Catch**: one fish, with species, size, time, coordinates, location, photos, equipment and bait. Each catch is a record you can address and query on its own, not text inside a post.
- **Post**: an editorial piece (report, story, review, guide) that can reference sessions and catches. Posts and catches are separate content types.
- **Location**: a named, reusable spot with coordinates.
- **Equipment**: a reusable personal catalog (rods, reels, line, lures, hooks, tackle).
- **Species**: a reusable catalog with common and scientific names.
- **Owner profile**: a simple bio for the site. There's no multi-angler model.

## Open design decisions
These come from the plan's "Development approach". None is settled yet.
- Custom post types versus custom database tables for each entity. The plan leans towards tables for relational and geographic data and against piling it into post meta.
- The database schema, how schema versions are tracked, and how migrations and upgrades work. The plugin must not modify WordPress core tables.
- The REST API design, and how the frontend splits between PHP templates, JS/TS and React (React only where it's justified).
- Shortcodes versus Gutenberg blocks for embedding components. Template overrides must work with any theme.
- How the plugin's directory structure is laid out.
- The scope of the first release. The plan's list is sessions, catches, the map and the public pages.

## Workflow / where things stand
The work runs on the mattpocock-skills pipeline described in [`next-steps.md`](../../next-steps.md): `/wayfinder` → `/to-spec` → `/to-tickets` → `/implement` → `/retro`.
- Done (2026-12-10): `/setup-matt-pocock-skills` (GitHub tracker, default labels, single-context domain docs), and the four missing triage labels were created on GitHub.
- Not started: `/wayfinder`. There are no GitHub issues yet.
- Pending: committing `project-plan.md`, `next-steps.md`, `CLAUDE.md`, `LICENSE` and `docs/`. They were untracked as of 2026-12-10.

## Dependencies
- Runtime: WordPress core (CMS, auth, media, REST, database access).
- Planned: Leaflet with OpenStreetMap tiles for the map, Open-Meteo for historical weather (optional), and USGS stream gauges (optional). Data from external services must be saved with the record, and a failed call must never block creating or reading a record.
- Tooling: the `gh` CLI and the mattpocock-skills Claude Code plugin.

## Gotchas
- **Two `gh` accounts.** `bennyp3333` (the repo owner) and `benjamin-subtropic` are both logged in. Only one is active at a time, and gh doesn't switch between them on its own. Before working on issues, run `gh auth status`, then `gh auth switch --user bennyp3333` if needed. A "not found" or permission error usually means the wrong account is active.
- **Plugin skill names carry a prefix.** For example, `/wayfinder` is typed as `/mattpocock-skills:wayfinder`.
- **Don't hardcode personal data** (locations, equipment, species). Other anglers have to be able to install the plugin as it ships.
