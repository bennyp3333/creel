# creel: next steps

What to run next, using Matt Pocock's skills (the `mattpocock-skills` Claude Code plugin) and this repo's own `/dispatch`. Updated 2026-12-20.

## Where things stand

- Round 2 is built: its spec ([#122](https://github.com/bennyp3333/creel/issues/122)) and build tickets #123 to #161 are closed, and so is its map (#86). Nothing is released yet. No zip goes onto the server until round 3 is built.
- Your round 3 notes (`../round-3-notes.txt`) became:
  - **eleven small fixes**, #165 to #175, filed as ready to build;
  - **the map "Map: creel first release, round 3"** ([#176](https://github.com/bennyp3333/creel/issues/176)), with four prototype tickets, #177 to #180;
  - **two answers that need nothing built:** the map's default cropping is the Map block's Starting view setting (step 1), and creel doesn't depend on FileBird.
- Three bugs found while round 2 was built (#162, #163, #164) are triaged and ready to build.
- The fourteen tickets to build (#162 to #175) are grouped under one batch issue, [Round 3: fixes to build before the spec](https://github.com/bennyp3333/creel/issues/181) (#181), so `/dispatch` can build them.

## Before every session

- **Open Claude Code in the `creel` folder.**
- **Type the full name.** Plugin skills are typed with the plugin's name, so `/wayfinder` is typed as `/mattpocock-skills:wayfinder`. Type `/` and part of the name and let autocomplete do the rest. `/dispatch` is this repo's own skill, so it's just `/dispatch`.
- **You start them.** Claude can't start these skills for you.
- **If creating or reading issues fails** with "not found" or a permission error, the wrong GitHub account is active: run `gh auth switch --user bennyp3333`.
- **If you get lost,** run `/mattpocock-skills:ask-matt` and say where you are.

## 1. Set the Map page's starting view (by hand, now)

On `creel.local`, open the Map page in the editor and select the Map block. In the sidebar, set **Starting view** to **A view I choose**, click **Choose starting view**, frame the river, and save.

## 2. Build the fixes

- [ ] Run `/clear`, then `/dispatch 181`. It builds #162 to #175 one at a time, lowest number first, each in a fresh subagent, and lands each on main once CI is green.
  - It asks you once at the start for a go-ahead to push and close tickets, then sends a push notification only when it needs you.
  - Keep VS Code open, the PC awake, and your hands off the working copy while it runs.
  - If the session ends, run `/dispatch 181` again: it carries on from the next open ticket.
- [ ] Or, one ticket at a time: run `/mattpocock-skills:implement <ticket>`, from #162 to #175, then `/clear` between tickets.

At the end, the run lists any **Dev site:** steps. For example, the new catch page order (#167) only shows once the catch layout's Site Editor copy is reset.

## 3. Work the map

- [ ] Run `/mattpocock-skills:wayfinder 176`. It takes the next open ticket, builds a rough prototype for you to react to, records the decision on the map and closes the ticket.
- [ ] Run `/clear` and repeat until the map has no open tickets and nothing under "Not yet specified".

All four tickets are prototypes: fact cards, chips and the heart, photo arrows, and the stats bar graph. None waits on another, so take them in any order. To pick one, name it: `/mattpocock-skills:wayfinder 176, ticket 180`. Each prototype is thrown away afterwards and never merged.

**Don't run a map session while `/dispatch` is running.** Both use the same working copy and dev site. A good split: let dispatch build while you're away, and work the map when you're at the PC.

## 4. Write the spec and the build tickets (one session, no `/clear` in between)

- [ ] Run `/mattpocock-skills:to-spec` and point it at the map (#176). It posts round 3's spec as a GitHub issue.
- [ ] Run `/mattpocock-skills:to-tickets` in the **same session**. It splits the spec into small build tickets and shows you the list to adjust before posting. The README reorganisation goes last (the map's Notes say so).

## 5. Build

- [ ] Run `/clear`, then `/dispatch <spec number>`, as in step 2.
- [ ] Optionally, at the end of a build session, run `/mattpocock-skills:retro` **before** clearing. It suggests changes to the setup so the next build goes better.

## 6. Try it, then release

- [ ] Try the build on the dev site. If you have more notes, start another round the same way: run `/mattpocock-skills:wayfinder` with the notes.
- [ ] When you're happy, make the release zip (Actions › Release, see the README) and set up the server with the install script.

## Rules of thumb

- One wayfinder ticket per session (research tickets are the exception).
- Run `to-spec` and `to-tickets` in the same session.
- Run `/clear` between `implement` tickets.
- Never run `/dispatch` and another session that changes the working copy at the same time.
- If a session gets very long before a step is done, run `/compact` at the next natural break.
- For a hard bug, run `/mattpocock-skills:diagnosing-bugs`.
