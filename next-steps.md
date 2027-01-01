# creel: next steps

What to run next, using Matt Pocock's skills (the `mattpocock-skills` Claude Code plugin) and this repo's own `/dispatch`. Updated 2027-01-01.

## Where things stand

- **creel v0.1.0 is released and live** on the owner's server, with rounds 1 to 4 built. The backlog's photos are imported, and over 300 draft catches are being filled in, so nothing may lose or change what's in that journal.
- **v0.1.1 is released and on the live site:** [#243](https://github.com/bennyp3333/creel/issues/243), for what blocked the backlog. Step 1 has what's left of it.
- **Round 5 is charted:** [Map: creel round 5](https://github.com/bennyp3333/creel/issues/244) (#244) has seven tickets, #245 to #251, and ends in one spec for the release after v0.1.1.
- **One small ticket is ready to build,** outside round 5: [#240](https://github.com/bennyp3333/creel/issues/240) (drop Debian 12, PHP 8.3 as the minimum).

## Before every session

- **Open Claude Code in the `creel` folder.**
- **Type the full name.** Plugin skills are typed with the plugin's name, so `/wayfinder` is typed as `/mattpocock-skills:wayfinder`. Type `/` and part of the name and let autocomplete do the rest. `/dispatch` is this repo's own skill, so it's just `/dispatch`.
- **You start them.** Claude can't start these skills for you.
- **If creating or reading issues fails** with "not found" or a permission error, the wrong GitHub account is active: run `gh auth switch --user bennyp3333`.
- **If you get lost,** run `/mattpocock-skills:ask-matt` and say where you are.

## 1. Finish with v0.1.1

- [x] Look the drafted release over on GitHub and publish it. If there's no draft yet, run Actions › Release with version `0.1.1` once CI is green on main (no checklist issue: only X.Y.0 releases open one), and say in its notes that it changes no stored data.
- [x] On the live site, update creel from wp-admin's Plugins screen. The data version stays 1, and the draft catches aren't touched.
- [ ] Add the 13 refused stills, kept in the backlog photos' `duplicates` folder, each from its catch's editor, so it joins the catch that has its video. Photo import would make a new catch of a still picked without its video.
- [ ] Go on filling in the backlog. **Until round 5 is released, never pick photos in Import photos that are already in creel as drafts:** it groups those drafts again, which can merge two filled-in ones and delete one for good (found in #248). Picking only new photos is safe.

## 2. Work the round 5 map

One ticket per session: run `/clear`, then `/mattpocock-skills:wayfinder <ticket>`, in any order.

- [x] [#245](https://github.com/bennyp3333/creel/issues/245) **Gear notes** (prototype): a long note folds under a "Details" label, everywhere gear notes show.
- [x] [#246](https://github.com/bennyp3333/creel/issues/246) **Finish catches** (grilling): a grey line names the missing details the angler ticks, and a menu narrows the list to them.
- [x] [#247](https://github.com/bennyp3333/creel/issues/247) **Regrouping** (grilling): Groups opens on drafts from Finish catches, a day at a time, and the grouping time can be changed after an import.
- [x] [#248](https://github.com/bennyp3333/creel/issues/248) **Grouping time** (grilling): splits and joins made by hand hold when it's changed, for the whole import or one day, and creel remembers the last one used.
- [ ] [#249](https://github.com/bennyp3333/creel/issues/249) **Photo import's Upload and Groups screens** (prototype): larger previews and many files. #247 and #248 settled what's on the Groups screen.
- [ ] [#250](https://github.com/bennyp3333/creel/issues/250) **Retired gear** (grilling): whether it can still be picked for a catch, and how it's told apart.
- [ ] [#251](https://github.com/bennyp3333/creel/issues/251) **Joining and splitting filled-in catches** (grilling): which details survive when it's done by hand in Groups.

Two things need no ticket, as the map's Notes settle them and they go straight into the spec: "See these on the map" fitting its catches, and picking photos already in creel leaving their drafts alone.

## 3. Write the spec and build round 5

- [ ] Once every ticket on the map is closed and nothing is left under "Not yet specified", run `/mattpocock-skills:to-spec` on #244, then `/mattpocock-skills:to-tickets` in the same session.
- [ ] Run `/clear`, then `/dispatch <spec>`. It builds the spec's tickets one at a time, each in a fresh subagent, and lands each on main once CI is green.
  - It asks you once at the start for a go-ahead to push and close tickets, then sends a push notification only when it needs you.
  - Keep VS Code open, the PC awake, and your hands off the working copy while it runs.
  - If the session ends, run `/dispatch <spec>` again: it carries on from the next open ticket.
- [ ] Build #240 whenever it suits: `/mattpocock-skills:implement 240`.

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
