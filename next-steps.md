# creel: next steps

What to run next, using Matt Pocock's skills (the `mattpocock-skills` Claude Code plugin) and this repo's own `/dispatch`. Updated 2026-12-21.

## Where things stand

- Round 2 is built (spec [#122](https://github.com/bennyp3333/creel/issues/122), map #86). Nothing is released yet. No zip goes onto the server until round 3 is built.
- The fourteen tickets built before round 3's spec (#162 to #175, grouped under [#181](https://github.com/bennyp3333/creel/issues/181)) are closed.
- The round 3 map ([#176](https://github.com/bennyp3333/creel/issues/176)) is worked through: its tickets #177 to #190 are closed, and nothing is left under "Not yet specified".
- Round 3's spec is posted: [Spec: creel's first release, round 3](https://github.com/bennyp3333/creel/issues/191) (#191). Its 26 build tickets, #192 to #217, are ready to build:
  - **#192 to #198:** videos on a site without ffmpeg, first, since that code hasn't been tried on real clips;
  - **#199 to #216:** fact cards, chips and the heart, the likes limit and update check, photos, Stats, menu icons, then the two-column pages;
  - **#217:** the README, last.

## Before every session

- **Open Claude Code in the `creel` folder.**
- **Type the full name.** Plugin skills are typed with the plugin's name, so `/wayfinder` is typed as `/mattpocock-skills:wayfinder`. Type `/` and part of the name and let autocomplete do the rest. `/dispatch` is this repo's own skill, so it's just `/dispatch`.
- **You start them.** Claude can't start these skills for you.
- **If creating or reading issues fails** with "not found" or a permission error, the wrong GitHub account is active: run `gh auth switch --user bennyp3333`.
- **If you get lost,** run `/mattpocock-skills:ask-matt` and say where you are.

## 1. Set the Map page's starting view (by hand, if not done yet)

On `creel.local`, open the Map page in the editor and select the Map block. In the sidebar, set **Starting view** to **A view I choose**, click **Choose starting view**, frame the river, and save.

## 2. Build round 3

- [ ] Run `/clear`, then `/dispatch 191`. It builds #192 to #217 one at a time, taking the lowest-numbered ticket whose blockers are done, each in a fresh subagent, and lands each on main once CI is green.
  - It asks you once at the start for a go-ahead to push and close tickets, then sends a push notification only when it needs you.
  - Keep VS Code open, the PC awake, and your hands off the working copy while it runs.
  - If the session ends, run `/dispatch 191` again: it carries on from the next open ticket.
- [ ] Or, one ticket at a time: run `/mattpocock-skills:implement <ticket>`, from #192 to #217, then `/clear` between tickets.
- [ ] Optionally, at the end of a build session, run `/mattpocock-skills:retro` **before** clearing. It suggests changes to the setup so the next build goes better.

Some video tickets (#192, #193, #198) check cleaned clips against public sample files kept out of the repo, and write the results in the ticket. If no public sample can be found, the run asks you.

At the end, the run lists any **Dev site:** steps. Each ticket's Notes say them too:

- **Videos without ffmpeg (#192 to #198):** add `define( 'CREEL_FFMPEG', '' );` to `wp-config.php` to try the hosted path, and put ffmpeg's path back afterwards.
- **Two columns (#215, #216):** reset the catch and session layouts' Site Editor copies (`?source=plugin`), or they hide the new layouts.
- **Menu icons (#213, #214):** the header's menu is a Page List. Select it in the Site Editor and press **Edit**, turning it into links, before picking icons.

## 3. Try it, then take the README's screenshots

- [ ] Try the build on the dev site. If you have more notes, start another round the same way: run `/mattpocock-skills:wayfinder` with the notes.
- [ ] Have Claude fill the dev site with a made-up journal (never real data: the repo is public), then take the shots listed in `docs/screenshots/README.md` (written by #217) and drop them into the README's slots.
- [ ] On GitHub, tick **Sponsorships** under the repo's Settings › General › Features, for the Sponsor ♥ button.
- [ ] Once the shots exist, set the repo's social preview (Settings › General › Social preview) to a 1280 × 640 crop of the big shot.

## 4. Release

- [ ] When you're happy, make the release zip (Actions › Release, see the README) and set up the server with the install script.

## Rules of thumb

- One wayfinder ticket per session (research tickets are the exception).
- Run `to-spec` and `to-tickets` in the same session.
- Run `/clear` between `implement` tickets.
- Never run `/dispatch` and another session that changes the working copy at the same time.
- If a session gets very long before a step is done, run `/compact` at the next natural break.
- For a hard bug, run `/mattpocock-skills:diagnosing-bugs`.
