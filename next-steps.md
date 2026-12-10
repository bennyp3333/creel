# Creel: next steps

How to get from `project-plan.md` to working code using Matt Pocock's skills (the `mattpocock-skills` Claude Code plugin). Written 2026-12-10.

## Before you start

- **Typing the commands.** The skills come from a plugin, so their full names have a prefix: `/wayfinder` is typed as `/mattpocock-skills:wayfinder`. Type `/` and part of the name and let autocomplete fill in the rest.
- **You have to start them.** Most of these skills can only be started by you. Claude can't start them for you.
- **If you get lost**, run `/mattpocock-skills:ask-matt` and say where you are.

## Why this route

The plan is too big to settle in one session. It covers six entities, mapping, a REST API, migrations, CSV import/export and weather data. Its own "Development approach" section lists 9 things to investigate before writing any code.

`/wayfinder` turns those open questions into decision tickets on GitHub Issues and works through them one per session. Only after the decisions are made does it become a spec and build tickets.

## Steps

### 1. Put the plan in the repo

- [ ] Move `project-plan.md` into the `creel` folder and commit it.
- [ ] From now on, open Claude Code in the `creel` folder, not in `Fishing Journal`. The skills work against the git repo and its GitHub remote (`bennyp3333/creel`).

### 2. Set up the skills (once)

- [ ] **Check your GitHub login first.** On 2026-12-10 the GitHub CLI was logged in as `benjamin-subtropic`, but the repo belongs to `bennyp3333`. Run `gh auth login` to add the `bennyp3333` account (or give `benjamin-subtropic` access to the repo). Otherwise creating issues will fail.
  - The CLI can hold both accounts, but only one is active at a time and it doesn't switch on its own. Before working on creel, run `gh auth switch --user bennyp3333`. Check which one is active with `gh auth status`.
  - If issue creation fails with a permission or "not found" error, the wrong account is probably active.
- [ ] Run `/setup-matt-pocock-skills`.
  - Issue tracker: **GitHub Issues** (it will suggest this).
  - Triage labels: keep the defaults.
  - Domain docs: the default (single glossary plus `docs/adr/`).
  - It writes its config to `docs/agents/` and adds an "Agent skills" section to `CLAUDE.md` or `AGENTS.md`. If neither file exists, it asks which one to create.

### 3. Chart the map (one session)

- [ ] Run `/wayfinder` and point it at `project-plan.md`.
- [ ] When it asks for the destination, say: **a spec for the first release** (sessions, catches, the map and the public pages, as the plan describes).

It interviews you, then creates a map issue (labelled `wayfinder:map`) with decision tickets under it, and starts the research tickets in the background. That's the whole session. It doesn't resolve any tickets yet.

### 4. Work the map (one session per ticket)

- [ ] Run `/wayfinder <map issue number or URL>`. It picks the next ticket that isn't waiting on another one, works it, records the decision on the ticket and closes it.
- [ ] Run `/clear` and do the next one. Repeat until there are no open tickets left.

The ticket types are:

- **Research:** the agent reads docs on its own (for example WordPress plugin APIs, Leaflet, Open-Meteo).
- **Grilling:** a conversation with you (for example custom post types vs. their own database tables, the schema, the migration strategy).
- **Prototype:** a rough version for you to react to (for example the map and its filters, or catch entry).
- **Task:** hands-on work needed before a decision can be made (for example signing up for a service so its API can be judged).

### 5. Write the spec and the build tickets (one session, don't clear in between)

- [ ] Run `/to-spec` and point it at the map. It checks with you where the tests will go, then posts the spec as a GitHub issue.
- [ ] Run `/to-tickets` in the **same session**. It splits the spec into small tickets that each build one thin piece end to end (for example a catch that is saved, shown on its own page and placed on the map), and notes which tickets have to wait for which. It shows you the list to adjust before it posts anything.

### 6. Build

Pick one way:

- [ ] **One ticket at a time:** run `/implement <ticket>`, starting with a ticket that isn't waiting on another. It builds the ticket test-first, reviews the result and commits. Run `/clear` between tickets.
- [ ] **All at once:** run `/implement-spec <spec issue>`. Claude builds the tickets in parallel on separate branches and merges them into one integration branch, then reviews the whole thing.

### 7. Look back

- [ ] At the end of a build session, run `/retro` **before** you clear. It suggests changes to the setup (automated checks, coding standards, `CLAUDE.md`) so the next build goes better.

## Rules of thumb

- Do one wayfinder ticket per session (research tickets are the exception).
- Run `/to-spec` and `/to-tickets` in the same session.
- Run `/clear` between `/implement` tickets.
- If a session gets very long before you finish a step, run `/compact` at the next natural break rather than pushing on.
- For a hard bug, run `/diagnosing-bugs`, then `/retro` in the same session.

## Shortcut

If you cut the first release down hard (say, sessions, catches and the map only), you may be able to skip wayfinder. Instead, run `/grill-with-docs` in one session, then `/to-spec` and `/to-tickets` in that same session, then go to step 6.
