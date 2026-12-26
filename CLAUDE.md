**Claude Code must be started in this folder.** A hook then reports “Project rules active” at the start of the session. Without that message the rules, skills, Dev Companion and stop hook have no effect: say so first and recommend a new session here. Otherwise read the skills and `.claude/rules/` as files, use `ddev companion` instead of MCP, and run `.claude/hooks/check.sh` before every “done”.

# Headless TYPO3 14 with Nuxt

`cms/` is TYPO3 with EXT:headless and delivers JSON. `frontend/` is the website in Nuxt with the module `@t3headless/nuxt-typo3`. The browser only talks to the website, which fetches everything from TYPO3. Everything runs in DDEV. `ddev exec` starts in `cms/`. `ddev composer …` swallows the output on errors, so use `ddev exec composer …`.

## Commands

- `ddev setup`: set up an empty database, with example pages and the accounts `admin` and `editor`
- `ddev check`: everything except the browser tests, with `cms` or `frontend` only one side, with `--quick` without tests
- `ddev e2e`: browser tests, with a file name only those
- `ddev exec composer test -- --filter <name>`: single TYPO3 tests
- `ddev exec composer fix`: apply Rector and the coding standard
- `.githooks/checks.sh cms frontend e2e`: all of it, as the stop hook runs it before you may finish. Skips what has passed since the last change, so use it instead of the two above when you are done.
- `ddev exec build/deploy.sh`: after changes to the schema, Content Blocks or permissions. With `--renew-example` it also creates the example pages again, otherwise new examples never reach this installation, and the browser tests do not see them.
- `ddev typo3 cache:flush`: after changes to TypoScript
- `ddev screenshot <path> [selector]`: pictures on desktop and phone to look at, files in `e2e/results/screenshots`
- `ddev build-frontend`: build and restart the website, `ddev dev-frontend`: with hot reload

Read files in `cms/vendor` with `cat`, `head`, `grep` or the Read tool, not with `sed`: a rule against changes there also stops reading.

Wait for a check in the background before you end your turn, or start it with `.githooks/checks.sh`, which waits for others itself. Only one of `ddev check`, `ddev e2e` and `composer test` at a time: they share the memory of Docker, two runs of `ddev e2e` also the session of the editor. “Unknown database” or “gone away” means that MariaDB was stopped for lack of memory: `ddev start`, then repeat.

Always quote patterns in the shell (`--include='*.php'`), otherwise zsh aborts the whole command.

## How things are built here

Before you build something, go through this order and take the first level that is enough:

1. a feature of the TYPO3 Core, EXT:headless or the Nuxt module
2. configuration: site set, TypoScript, TSconfig, TCA, `nuxt.config.ts`
3. a maintained extension that supports TYPO3 14, or a maintained Nuxt module
4. your own code

Justify levels 3 and 4 with two sentences in `docs/decisions.md`: what already exists and why that is not enough.

- Look up APIs for TYPO3 14, even the ones you think you know: first through the MCP server `typo3-dev-companion`, then in the source under `cms/vendor` and `frontend/node_modules/@t3headless`.
- Skills: `typo3-*` for content elements, modules, tests and the sitepackage, but they only know Fluid, while the output here comes from TypoScript and Vue. `forms` before anything that visitors submit or only see when logged in. `pitfalls` before code involving headless, caching, time, mails, webhooks, slugs or personal data.

## One feature after another

1. A short plan. Every functional feature (events, portal) is its own extension under `cms/packages`.
   - What only the client can know and the code cannot tell you belongs at its beginning: mandatory fields, whether an entry appears in several places, what happens to old or untranslated records, who may do what, who receives mails, how much of it there will be, consent for personal data. Ask, or decide the usual way and list every such decision in the report.
   - What has an address of its own (event, article, job) is a page type, not a table: routing, translation, `hreflang`, sitemap, preview and scheduled publishing then come from the Core. Tables are for what has no page, such as registrations.
2. Build until TYPO3, JSON, Vue and the browser test work together. Only then commit and start the next one, never everything in TYPO3 first.
3. Before the second feature, look at what the first one has that this one needs as well, and share it (`.claude/rules/php.md`).
4. Skill `acceptance`. The final report only states what has evidence, and names what is open first.

- Read the result of a check before you commit, in a call of its own. `ddev check | tail && git commit` commits even if the check failed: the pipe hides its exit code.
- Commit on a branch of its own, not on `main`.
- With more than one feature, keep `docs/progress.md`: state and evidence per feature, next step, open points, changed assertions. After a summary of the conversation it is the only thing you can rely on.
- Make every new test fail on purpose once, otherwise it proves nothing.
- Do not remove or loosen an assertion without knowing the cause and providing a replacement. Both go into the commit.

## A new package

`cms/packages/site-package` is the model. If one of these is missing, that part does nothing, usually without an error. `ConfigurationTest` finds a missing `Services.yaml` and what is missing in `cms/composer.json`.

1. `composer.json` with `type`, `autoload` and `extension-key`, and `Configuration/Services.yaml` with the namespace of the package
2. `cms/composer.json`: its `Tests/` under `autoload-dev`
3. `ddev exec composer require starter/<name>:@dev`
4. Site set in `Configuration/Sets/<Name>`, its name under `dependencies` in `cms/config/sites/main/config.yaml`

## A new content element

`starter/teaser` is the model, `starter/cards` the one for a list of entries (Collection). In this order:

1. `ContentBlocks/ContentElements/<name>`: `config.yaml`, `labels.xlf`, `de.labels.xlf`, icon, backend preview
2. `TypoScript/Elements/<name>.typoscript`: output as JSON
3. `Classes/Setup/ExamplePages.php`: once complete, once with the required fields only. In another package a class of its own with the interface `ExampleContent`, with `ExampleImage` for images.
4. `ddev exec build/deploy.sh --renew-example`, then `ddev exec 'UPDATE_FIXTURES=1 composer test'` and read the difference in `frontend/tests/fixtures`
5. `app/components/typo3/T3Ce<Name>.vue`, images with `ContentImage`. Examples in the fixture are rendered, checked against the types and saved in the backend automatically. A test of its own in `frontend/tests/website.test.ts` is only worth it for logic of its own.

## Conventions

- Content elements are Content Blocks. A site set must not have the name of one: `acme/events` and `acme/event-list`. `project:setup` allows them for the group `Editor`. Your own tables need an entry in `Configuration/Editors.yaml`.
- Every element that editors can choose has a component. Others are blocked in `PageTsConfig/content-types.tsconfig`.
- Write records through the DataHandler (`RecordWriter`), not directly into the database.
- `cms/config/system/settings.php` holds production values without secrets. Everything that differs per environment is a variable in `additional.php` and in `docs/deployment.md`.
- Roles, scheduled tasks, storages and webhooks belong in `project:setup`: a class with the interface `SetupStep` in your package. The command runs on every deployment and has to be repeatable.
- Code, comments, commits, documentation, rules and skills are in English. German appears only as content and translations: website texts, `de.*.xlf` and example pages.
