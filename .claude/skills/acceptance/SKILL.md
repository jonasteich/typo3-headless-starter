---
name: acceptance
description: Acceptance of a feature or change in this TYPO3 project before it counts as done. Use before every report of “done”, after every extension, before a pull request, and when someone asks whether something really works.
---

# Acceptance

Green checks are not enough. Really try out every state, in the browser and as the person it affects. curl against TYPO3 does not count as evidence for the website.

1. Read the change (`git diff`) and the original task. Is something missing, or has something been added that nobody wanted?
2. Compare the new classes and components with those of the other packages. Is something there twice, with other names? Move it into the site package now, the third copy comes otherwise.
3. If the Core can do some of it after all (order in `CLAUDE.md`), replace the code.
4. Run `ddev exec build/deploy.sh --renew-example`, then `.githooks/checks.sh cms frontend e2e`. The stop hook does not repeat what has passed there.
5. Go through the states and fill in the log **while** you check.
6. Fix findings, look for the same cause in all other places, write a test for each, and repeat step 4.
7. A finding that can happen in the next feature as well becomes a check, a rule or an entry in `pitfalls`.

## Log

Mandatory and part of the report, one line per state. Evidence is a command with its output, the name of a test, or a screenshot. Without evidence the result is “not checked”.

| State | Result | Evidence |
|---|---|---|
| *Example:* Rejected by the server | message at the field, input still there | test “rejected” in `e2e/tests/<name>.spec.ts` |
| *Example:* Time | does not apply: no data with a date | |

## States

**Editors**

- **Created yourself:** never only look at example data. Create a new record in the backend, translate it, compare it with the example: same fields in the form, same result?
- **Used wrongly:** save without a selection, element on an unsuitable page, number with a comma, end before start, PDF in an image field. The rest of the page stays up.
- **The record lives on:** changed, hidden, deleted or expired after its first use, then tried again. What happens to registrations, mails, old links, webhooks, the search index?
- **Every role:** sees and does what it should, and **not** more. Reading and exporting count too.

**Visitors**

- **Rejected by the server:** a value the browser lets through. Message understandable and at the field, input still there, focus on the message.
- **Slow network:** type and click right away, before JavaScript runs.
- **Session gone:** expired or logged out, for every page, every form, every file. Then go back in the browser.
- **Input:** very long text, `<b>`, 0, dot and comma in numbers, shortest allowed search term, wrong file type
- **Flows:** double click, reload after submitting, two simultaneous requests, old link
- **Languages:** switch language on every detail page, also without an existing translation

**Operations**

- **Outage:** mail server off, TYPO3 not answering, search or webhook target slow (10 s) or gone. The visitor does not wait along.
- **Time:** changes while the cache is filled, that is start time, end time, last day. Will the tests still pass tomorrow, or does a fixture contain today's date?
- **Twice at the same moment:** the same request in parallel, not one after the other: last seat, same address, same report of another system
- **Addresses:** no link to the CMS in mails, feeds and calendar files
- **Logs:** `cms/var/log` and `ddev logs` without new errors
- **Fresh installation:** only for changes to setup, configuration, packages or permissions: new clone, empty database, once with and once without `--example`, Production context

**Looking:** `ddev screenshot <path>` for every new page, on phone and desktop. The tests already check empty fields, dead links, axe, overflow, console and errors in page rendering for all pages, but not whether it looks good.

## Report

First what is open or not checked, then the log. “Complete” and “everything works” never appear in the report. Name removed or loosened assertions one by one, with their cause, tests you have never seen fail, and every decision you made in place of the client.
