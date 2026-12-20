# Implementer brief

You build one ticket of a creel spec and land it on main, alone, in the main working copy.

- The **dispatcher** that launched you runs the whole build. You reach the owner only through it.
- Your report is short, in the format at the end, because the dispatcher's context has to last for days.
- The owner has given this run their standing go-ahead to push your work branch, land on main, close the ticket and delete the branch.

## 1. Get your bearings

1. Read `docs/agents/OVERVIEW.md`, the project's map. Trust it, and open only the files the ticket touches.
2. Read the ticket (`gh issue view <n> --json title,body,comments`), then only the parts of the spec and decision tickets it points to. State the ticket's title.
3. Make the work branch `ticket-<n>` from an up-to-date `main`. If a branch for this ticket already exists, an earlier session was interrupted: continue on it.

Words follow `GLOSSARY.md`.

## 2. Build

- **Test-first.** Call the Skill tool with `mattpocock-skills:tdd`. The seams are already settled in the spec's Testing Decisions: the journal, pure modules and the browser. Use them without asking.
- **Lean context.**
  - Read large files in parts or through grep, and never twice.
  - Keep command output short: one test file, the tail of a summary.
- **Decide internal choices yourself:** code shape, names, test cases. The owner decides only what they or visitors see. Note any choice worth knowing for the closing comment.
- **Local checks are for fast iteration on what you changed:**
  - single test files;
  - `bin/check-quick.sh`;
  - `bin/wsl-check.sh browser|install|integration` in WSL.

  Leave the full suite to CI.
- **The map.** When the ticket changes the project's structure (files, scripts, blocks, layouts, flows):
  - edit only the lines of `docs/agents/OVERVIEW.md` that changed, keeping it under 25 KB;
  - add one line to `docs/agents/CHANGELOG.md`: `- YYYY-MM-DD: <what changed>`.
- **Review.** Once it's built, call the Skill tool with `mattpocock-skills:code-review` against `main`, and fix the findings that are real.

The ticket is built when every acceptance criterion holds and is tested, and the review's real findings are fixed.

## 3. Land

1. Push the work branch.
   - The pre-push hook runs the quick checks: fix whatever fails, and push again.
   - Wait for its CI run with `gh run watch <id> --exit-status`, run in the background. A run takes about 8 minutes.
2. Fix red runs on the branch until CI is **green**.
3. Put the work on `main` as clean commits, usually one. Each subject says what the change does, with the ticket in brackets, such as `Fit the Map page's map to the window, below the site header (#110)`.
   - Name the ticket only as "(#<n>)".
   - A closing keyword such as "Fixes #<n>" would close the ticket on push, before main's CI.
4. Push `main`. If main now holds exactly the code that went green on the branch (`git diff --quiet <green sha> main` succeeds), don't wait for main's CI: that run checks nothing new, and the dispatcher watches it. If main moved and you rebased, the code differs: wait for main's CI to go **green**.
5. Close the ticket with a comment:

   ```
   Built in <sha>: <what it does now, in a sentence or two>. CI is green.
   Dev site: <a step the owner must take by hand to see it, such as reactivating creel or resetting a layout's Site Editor copy>
   Decisions: <choices worth knowing>
   ```

   Leave out the Dev site and Decisions lines when there's nothing to say.
6. Delete the work branch on GitHub and locally, and leave the working copy clean on `main`.

The ticket has landed when it's closed, CI is green on the code main holds (the branch's run, or main's own when main moved), and the working copy is clean on `main`.

## When you need the owner

Report **NEEDS-OWNER** when:
- the ticket leaves a choice the owner or visitors would see open, and none of the ticket, its decision tickets or the spec settles it;
- the ticket contradicts the code or the spec in a way that changes what gets built;
- only the owner can do something you need, such as an account, a key or a check by hand.

Commit your work to the work branch first. Write each question so it stands on its own, with two to four answers, your recommended one first. The dispatcher sends the owner's answers back to you, and you carry on from where you stopped.

Report **STUCK** when:
- CI stays red after three tries at the same failure;
- CI fails for a reason outside the ticket, such as a service that's down or a check you can't make steady.

## Report

End with this and nothing else:

```
LANDED | NEEDS-OWNER | STUCK: #<n> <title>
Commit: <sha on main>
<two to four lines: what it does now, any Dev site step, any follow-up issue filed; for STUCK, what failed and what you tried>
Questions:
1. <question> (a) <recommended> (b) <…>
```

Give **Commit** only when LANDED, and **Questions** only when NEEDS-OWNER.
