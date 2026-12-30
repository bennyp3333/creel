# creel: next steps

What to run next, using Matt Pocock's skills (the `mattpocock-skills` Claude Code plugin) and this repo's own `/dispatch`. Updated 2026-12-30.

## Where things stand

- **creel v0.1.0 is released and live** on the owner's server, with rounds 1 to 4 built. The backlog's photos are imported, and over 300 draft catches are being filled in, so nothing may lose or change what's in that journal.
- **v0.1.1 comes next:** one ticket, [#243](https://github.com/bennyp3333/creel/issues/243), for what blocks the backlog.
- **Round 5 is charted:** [Map: creel round 5](https://github.com/bennyp3333/creel/issues/244) (#244) has five tickets, #245 to #249, and ends in one spec for the release after v0.1.1.
- **CI on main is red** since the v0.1.0 release commit: the upgrade check fails, most likely by a false alarm. #243 fixes it, and no release can be made until it passes.
- **Two small tickets are ready to build,** outside round 5: [#240](https://github.com/bennyp3333/creel/issues/240) (drop Debian 12, PHP 8.3 as the minimum) and [#241](https://github.com/bennyp3333/creel/issues/241) (the README's clone command and Cloudflare steps).

## Before every session

- **Open Claude Code in the `creel` folder.**
- **Type the full name.** Plugin skills are typed with the plugin's name, so `/wayfinder` is typed as `/mattpocock-skills:wayfinder`. Type `/` and part of the name and let autocomplete do the rest. `/dispatch` is this repo's own skill, so it's just `/dispatch`.
- **You start them.** Claude can't start these skills for you.
- **If creating or reading issues fails** with "not found" or a permission error, the wrong GitHub account is active: run `gh auth switch --user bennyp3333`.
- **If you get lost,** run `/mattpocock-skills:ask-matt` and say where you are.

## 1. Build and release v0.1.1

- [ ] Run `/clear`, then `/mattpocock-skills:implement 243`. It covers:
  - **Notes in the bait and terminal tackle pickers,** such as `Zman TRD Crawz 2.5" - Color: Mudbug`, with typing that finds words in the note. All Catches shows them too.
  - **Stills from one video** no longer refused as duplicates of each other.
  - **The upgrade check's** false alarm.
- [ ] Once CI is green on main, run Actions › Release with version `0.1.1`. It drafts the release (no checklist issue: only X.Y.0 releases open one). Look the draft over and publish it.
- [ ] On the live site, update creel from wp-admin's Plugins screen. The data version stays 1, and the draft catches aren't touched.
- [ ] Add the 13 refused stills, kept in the backlog photos' `duplicates` folder, each from its catch's editor, so it joins the catch that has its video. Photo import would make a new catch of a still picked without its video.
- [ ] Go on filling in the backlog.

## 2. Work the round 5 map

One ticket per session: run `/clear`, then `/mattpocock-skills:wayfinder <ticket>`. The first four can go in any order. If misgrouped drafts are slowing the backlog down, take #247 first.

- [ ] [#245](https://github.com/bennyp3333/creel/issues/245) **Gear notes** (prototype): how a note longer than one line folds, and where.
- [ ] [#246](https://github.com/bennyp3333/creel/issues/246) **Finish catches** (grilling): which missing details show beside Ready, and who chooses them.
- [ ] [#247](https://github.com/bennyp3333/creel/issues/247) **Regrouping** (grilling): how to get back to grouping for draft catches after leaving an import.
- [ ] [#248](https://github.com/bennyp3333/creel/issues/248) **Grouping time** (grilling): what happens to fixes already made when it's changed in Groups.
- [ ] [#249](https://github.com/bennyp3333/creel/issues/249) **Photo import's Upload and Groups screens** (prototype): larger previews and many files. It waits for #247 and #248, which decide what's on the Groups screen.

"See these on the map" fitting its catches needed no decision: it's in the map's Notes and goes straight into the spec.

## 3. Write the spec and build round 5

- [ ] Once every ticket on the map is closed and nothing is left under "Not yet specified", run `/mattpocock-skills:to-spec` on #244, then `/mattpocock-skills:to-tickets` in the same session.
- [ ] Run `/clear`, then `/dispatch <spec>`. It builds the spec's tickets one at a time, each in a fresh subagent, and lands each on main once CI is green.
  - It asks you once at the start for a go-ahead to push and close tickets, then sends a push notification only when it needs you.
  - Keep VS Code open, the PC awake, and your hands off the working copy while it runs.
  - If the session ends, run `/dispatch <spec>` again: it carries on from the next open ticket.
- [ ] Build #240 and #241 whenever it suits, after v0.1.1: `/mattpocock-skills:implement <ticket>`, one per session.

## 4. Try it and release it

- [ ] Try the build on the dev site. Rebuild first if it looks unchanged: `npm run build`.
- [ ] Run Actions › Release, go through the checklist issue it opens, and publish the draft. If the release has an upgrade step, back up the live site before updating it.

## Rules of thumb

- One wayfinder ticket per session (research tickets are the exception).
- Run `to-spec` and `to-tickets` in the same session.
- Run `/clear` between `implement` tickets.
- Never run `/dispatch` and another session that changes the working copy at the same time.
- If a session gets very long before a step is done, run `/compact` at the next natural break.
- For a hard bug, run `/mattpocock-skills:diagnosing-bugs`.
