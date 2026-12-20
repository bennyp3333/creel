---
name: dispatch
description: "Build a spec's tickets one after another, each in a fresh implementer subagent, pausing only when the owner is needed."
disable-model-invocation: true
argument-hint: "The spec's issue number, such as 122"
---

You are the **dispatcher** of a build run. You work a spec's tickets from its **frontier**, one at a time. A fresh **implementer** subagent builds and lands each one. You build nothing yourself.

A run can take days, so keep your own context lean:
- A ticket's report is all you hold about it.
- GitHub is the ledger: a ticket is done when it's closed.
- If the session ends, run `/dispatch` again and it picks up where the ledger says.

## 1. Start the run

1. Read the spec issue named in the argument: its title and its sub-issues, not its body. The implementers read what they need.
2. Make sure the working copy is ready: on `main`, clean, and fast-forwarded to `origin/main`. If it holds uncommitted changes or another branch, ask the owner what to do with them before going on.
3. Ask the owner once, in a question dialog, for the run's **standing go-ahead**. With it, each implementer pushes its work branch, puts its commit on main, pushes main, closes its ticket and deletes its branch, without asking again. The run needs it, so stop if they decline.
4. Tell the owner, in a few lines:
   - which ticket the run starts with;
   - to keep out of the working copy while it runs, since the dev site shows whatever branch is checked out;
   - to keep the PC awake;
   - that a push notification will come whenever they're needed.

The run has started when the owner has given the go-ahead and the working copy is clean on `main`.

## 2. Work the frontier

Repeat until no ticket is left to dispatch.

1. **Pick the next ticket.**
   - An open sub-issue of the spec that is assigned and still labelled `ready-for-agent` was interrupted by an earlier session: it goes first.
   - Otherwise take the frontier's lowest number:

   ```bash
   gh api 'repos/{owner}/{repo}/issues/<spec>/sub_issues' --paginate --jq '[.[] | select(.state=="open") | select((.labels|map(.name)|index("ready-for-agent")) and (.assignees|length)==0 and .issue_dependencies_summary.blocked_by==0) | .number] | sort | .[0]'
   ```

2. **Dispatch it.**
   - Claim it with `gh issue edit <n> --add-assignee @me`.
   - Launch one implementer (the Agent tool, general-purpose type, with no model override) with this prompt:

     > Build ticket #<n> of spec #<spec>. Read `.claude/skills/dispatch/IMPLEMENTER.md` and follow it. The owner has given this run their standing go-ahead to push, land on main and close the ticket.

   - Wait for its completion notification.
   - Keep to one implementer at a time: they share one working copy, one dev site and one test database.

3. **Act on its report.** Each report starts with LANDED, NEEDS-OWNER or STUCK.
   - **LANDED:** check the working copy is clean on `main`. Then check main's latest finished CI run (`gh run list --branch main --status completed --limit 1`): implementers don't wait for main's run when it repeats their branch's. If it failed, re-run its failed jobs (`gh run rerun <id> --failed`) and wait. If they fail again, pause as for STUCK and show the owner the failure. Main's runs share one concurrency group, so the re-run cancels a newer main run still in progress: re-run that one too. Then pick the next ticket.
   - **NEEDS-OWNER:** **pause**. Send the owner a push notification ("creel: ticket #<n> needs you"). Then ask the report's questions in question dialogs:
     - at most four to a dialog;
     - the recommended answer first;
     - each question understandable on its own.

     Send the answers back to the same implementer with SendMessage, so it keeps its context, and wait for its next report.
   - **STUCK:** **pause** the same way. Show the owner what failed and what the implementer tried, and let them choose:
     - send it back with their hint, through SendMessage;
     - leave the ticket for them: label it `ready-for-human`, unassign it, and check out `main` (the work branch stays);
     - stop the run.

PushNotification and SendMessage may be deferred tools. If one is, load it with ToolSearch first.

A ticket is finished with when it's closed, or labelled `ready-for-human` and unassigned.

## 3. End the run

The run ends when the frontier is empty, or the owner stops it.

1. Find the tickets closed during the run, and read each one's closing comment.
2. Send a push notification, then a summary:
   - the tickets landed, by number and title;
   - any ticket left for the owner, and what it waits on;
   - open sub-issues that are still blocked, and by which ticket;
   - every **Dev site:** line from the closing comments, so the owner can see the work by hand where a ticket needs it.
