# Headless TYPO3 starter with Nuxt

A starting point for websites with TYPO3 14.3 LTS as the editorial system and Nuxt 4 as the website: securely preconfigured, with preview, with tests, and with rules that make Claude Code build along the standards of TYPO3, EXT:headless and Nuxt.

For a plain website without further channels, the classic starter with Fluid is less effort.

> **Always start Claude Code in this folder**, not above it and not in an empty folder that the project is only cloned into later. It loads rules, skills, Dev Companion and checks only at startup. How to tell that they are active: [Working with Claude Code](#working-with-claude-code).

## Starting a new project

Requirements: [DDEV](https://ddev.com) and Node.js 22 or later for the browser tests.

1. Create your own repository on GitHub from this template: **Use this template**. If the button is missing, create an empty repository and copy the contents into it without `.git`.
2. Clone, name, set up:

   ```bash
   git clone git@github.com:acme/acme-website.git && cd acme-website
   ddev rename acme-website acme ACME Website   # project name, vendor prefix for code, title. Shows what is left to do by hand.
   ddev setup                                   # installs everything and shows the addresses
   # Lock file, imports and test data sort differently with the new name:
   ddev exec 'composer update --lock && composer fix && UPDATE_FIXTURES=1 composer test'
   ddev check && ddev e2e                       # everything green before anything else changes
   git add -A && git commit -m "Name the project"
   ```

3. Decide which languages, page types, elements and roles there should be.
4. Start Claude Code **in this folder**, trust the folder and give the first task:

   > Read `CLAUDE.md` and tell me whether the project rules are active. We are building a website for … with the languages …, the page types … and the roles …. First write only a plan to `docs/plan.md`: which features, in which order, what TYPO3 can already do of it, and how we will know that each one is done. Then build the first feature completely up to the browser test and show it to me before the next one begins.

The vendor prefix then ends up in database column names. So run `ddev rename` before the first `ddev setup`.

## Setting up an existing project

```bash
ddev setup            # installs everything, activates the Git hooks and shows the addresses
ddev local-password   # password of the accounts admin and editor
ddev e2e              # browser tests, downloads Chromium the first time
```

| Address | Content |
|---|---|
| `https://headless-starter.ddev.site` | Website |
| `https://cms.headless-starter.ddev.site/typo3/` | Backend |

If the network blocks `*.ddev.site`, as many routers do, `ddev setup` uses `*.localhost` on that computer.

Locally the website runs as a finished build, as it will later in production. `ddev build-frontend` rebuilds it, `ddev dev-frontend` starts development mode with hot reload instead.

## How it fits together

```
Browser ──> Nuxt (website) ──> TYPO3 (JSON, files, sitemap)
Editors ─────────────────────> TYPO3 (backend)
```

1. Editors maintain pages as usual. EXT:headless outputs them as JSON, TypoScript determines the fields.
2. The Nuxt server fetches the JSON and renders HTML. Every content element has a Vue component with a matching name.
3. Tests in PHP write real answers to `frontend/tests/fixtures`, tests of the website render them. That way both sides match.

Already set up: two languages, navigation, error pages, redirects, sitemap, preview of hidden pages, videos only after a click, Content Security Policy. If an element fails, only that element is missing.

Forms come from EXT:form: a contact form in Git, others built by administrators in the module "Forms". Editors place them and set the recipient in the content element.

Not included: login for visitors, search, uploads and forms with several steps. The path through Nuxt is prepared, see the skill `forms`.

## Working with Claude Code

First `ddev setup`, then `claude` in this folder. On the first start Claude Code asks whether you trust the folder. Only after that do the permissions and hooks from `.claude/settings.json` apply. Everything is active when

- Claude, asked “Are the project rules active?”, finds the sentence “Project rules active” in the session,
- `/mcp` shows the [TYPO3 Dev Companion](https://typo3.github.io/dev-companion/) as connected,
- `/acceptance` and `/pitfalls` appear as commands.

If something is missing, end the session and start again here. The Git hooks work independently of that, also for commits by hand.

| Building block | Purpose |
|---|---|
| `CLAUDE.md` | Order of standard, configuration, extension, own code; commands, conventions, steps for a new element |
| `.claude/rules/` | Rules for PHP, content elements, website and configuration, always loaded |
| Skills `typo3-*` | The Dev Companion's approach for elements, modules, tests and the sitepackage |
| Skill `pitfalls` | Bugs that slipped through in real projects |
| Skill `forms` | Recipe for forms, login and protected files |
| Skill `acceptance` | States that are checked and evidenced before “done” |
| `.claude/hooks/` | Stop hook: Claude only finishes when checks and browser tests are green. Unchanged states are skipped, so a question alone starts nothing. |
| `.githooks/` | quick checks of the changed side before a commit, everything including browser tests before a push |
| `ddev companion` | asks the Dev Companion without MCP: `echo '{"query":"SiteFinder"}' \| ddev companion typo3_changelog_lookup` |

This is how a feature goes best:

1. Describe one feature per session and branch, with the result for visitors and editors. In a session with many features the code of the earlier ones gets summarised away, and Claude writes it again instead of sharing it.
2. Have the plan shown and check which existing features it uses.
3. Have it implemented, then `/acceptance`.
4. Run `/code-review` in a new session. Whoever did not write the code finds more.
5. When Claude makes a mistake for the second time, turn it into a test, a check or a rule.

## Structure

| Folder | Content |
|---|---|
| `cms/packages/site-package` | Site set with JSON output, Content Blocks, tests |
| `cms/packages/forms` | Contact form and the connection between EXT:form and the website |
| `cms/config`, `cms/build` | Site and system configuration, installation and deployment |
| `cms/deploy.php` | Servers and [deployment over SSH](docs/deployment.md#deployment-over-ssh) |
| `frontend/app` | Components, layout, texts |
| `frontend/server` | Path to TYPO3, security rules |
| `e2e/` | Browser tests for website and editors |
| `docs/` | [Decisions](docs/decisions.md) and [operations](docs/deployment.md) |

## Updating

`ddev exec composer update` and for `frontend/` `ddev exec 'cd ../frontend && npm update'`, then `ddev check && ddev e2e`. Update EXT:headless and `@t3headless/nuxt-typo3` together. The Dev Companion has no versions yet and is pinned to a commit in `cms/composer.json`. After changing the commit, run the Dev Companion steps from `.ddev/commands/host/setup`.
