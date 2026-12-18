# creel: next steps

What to run next, using Matt Pocock's skills (the `mattpocock-skills` Claude Code plugin). Updated 2026-12-17.

## Where things stand

- The first release is built (the spec, #36, and its build tickets #37 to #78), but it isn't released: no zip goes onto the server until your first-release notes are dealt with.
- Your notes became:
  - **four bug tickets**, #82 to #85, now fixed;
  - **the map "Map: creel first release, round 2"** (#86), now finished: every decision is made, no tickets are open and nothing is left under "Not yet specified".
- While working the map, eight more tickets were filed outside it to build before the spec: five cleanups from the code review and three small fixes (step 3).
- `project-plan.md` is gone. The spec (#36) replaced it, and git history still has it.

## Before every session

- **Open Claude Code in the `creel` folder.**
- **Type the full name.** These skills come from a plugin, so `/wayfinder` is typed as `/mattpocock-skills:wayfinder`. Type `/` and part of the name and let autocomplete do the rest.
- **You start them.** Claude can't start these skills for you.
- **If creating or reading issues fails** with "not found" or a permission error, the wrong GitHub account is active: run `gh auth switch --user bennyp3333`.
- **If you get lost,** run `/mattpocock-skills:ask-matt` and say where you are.

## 1. Fix the bugs (done)

The bugs don't wait on the map. Fit them in between map sessions.

- [x] `/mattpocock-skills:implement 82`, then `/clear`.
- [x] `/mattpocock-skills:implement 83`, then `/clear`.
- [x] `/mattpocock-skills:implement 84`, then `/clear`.
- [x] `/mattpocock-skills:implement 85`, then `/clear`.

Claude builds each one on its own branch, waits for CI to pass, then puts it on `main` and closes the ticket.

## 2. Work the map (done)

- [x] Run `/mattpocock-skills:wayfinder 86`. It takes the next ticket that isn't waiting on another one, works it with you, records the decision on the map and closes the ticket.
- [x] Run `/clear` and repeat, until the map has no open tickets and nothing under "Not yet specified".

To work a particular ticket instead, name it: `/mattpocock-skills:wayfinder 86, ticket 93`. Tickets that aren't waiting on another can run in separate sessions at the same time.

What each kind of ticket asks of you:

- **Research:** nothing. Claude reads the sources in the background and closes it. The Media Library and conditions research started when the map was made.
- **Task:** hands-on work. The code review (#87, first on the map) Claude does alone. "Review the public journal pages on the dev site" (#89) is yours: go through its checklist on `creel.local` first, then run wayfinder on that ticket and give Claude your notes.
- **Grilling:** Claude asks you questions in dialogs, with its recommended answer first.
- **Prototype:** Claude builds a rough version to react to. It's thrown away afterwards, never merged.

## 3. Build the tickets filed outside the map (before the spec)

Do these before writing the spec. Several cleanups give the code shared pieces that round 2 builds on: saving catches, sessions and gear, hiding terms visitors may not see, and Settings. If the spec comes after them, it can be written around those pieces. Run `/mattpocock-skills:implement <ticket>` for each one, then `/clear`.

Cleanups, in this order:

- [x] #105: Remove the upgrade step written for test data, and start at data version 1.
- [x] #106: Split Settings into the settings screen and the settings, and move the data version to Upgrades. It waits on #105.
- [x] #107: Write the three-step save's hand-off once, for catches, sessions and gear.
- [x] #108: Write the rule for terms visitors may not see once, for locations and species.
- [x] #109: Answer "who will see this output?" in one place.

#107, #108 and #109 can go in any order.

Fixes, any time before the spec:

- [x] #110: Map page: fit the map to the window, below the site header.
- [x] #111: Publishing a catch: offer to publish its draft fishing session too.
- [x] #114: Gear list: bulk Move to Trash stops on an error page when a ticked item is in use.

## 4. Write the spec and the build tickets (one session, no `/clear` in between)

- [x] Run `/mattpocock-skills:to-spec` and point it at the map (#86). It posts the spec as a GitHub issue: [Spec: creel's first release, round 2](https://github.com/bennyp3333/creel/issues/122) (#122).
- [x] Run `/mattpocock-skills:to-tickets` in the **same session**. It splits the spec into small build tickets, notes which wait on which, and shows you the list to adjust before it posts anything. Posted as #123 to #161, sub-issues of #122.

## 5. Build

- [ ] Run `/clear`, then `/dispatch 122`. It builds the tickets #123 to #161 one at a time, each in a fresh subagent, and lands each on main once CI is green. It asks you once at the start for a go-ahead to push and close tickets, then sends a push notification only when it needs you. Keep VS Code open, the PC awake, and your hands off the working copy while it runs. If the session ends, run `/dispatch 122` again: it carries on from the next open ticket.
- [ ] Or, one ticket at a time: run `/mattpocock-skills:implement <ticket>`, taking the lowest-numbered open `ready-for-agent` ticket from #123 to #161 that isn't waiting on another (never the spec, #122). Run `/clear` between tickets.
- [ ] Optionally, at the end of a build session, run `/mattpocock-skills:retro` **before** clearing. It suggests changes to the setup so the next build goes better.

## 6. Try it, then release

- [ ] Try the build on the dev site. If you have more notes, start another round the same way: run `/mattpocock-skills:wayfinder` with the notes, and it charts "round 3".
- [ ] When you're happy, make the release zip (Actions › Release, see the README) and set up the server with the install script.

## Rules of thumb

- One wayfinder ticket per session (research tickets are the exception).
- Run `to-spec` and `to-tickets` in the same session.
- Run `/clear` between `implement` tickets.
- If a session gets very long before a step is done, run `/compact` at the next natural break.
- For a hard bug, run `/mattpocock-skills:diagnosing-bugs`.
