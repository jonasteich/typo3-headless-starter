# Decisions

New entries at the top. Every entry says what already exists and why that is not enough.

## The package `forms` around EXT:form

EXT:form brings the editor, validation, mails and spam protection, and EXT:headless outputs its forms. Nothing of that is replaced. EXT:headless outputs the bare definition though: errors without the order of the fields, field types without a component, and a failed mail as success. `WebsiteForm.php` turns it into what the component needs. EXT:headless reads its decorator from the definition of each form, which forms built in the backend cannot set, so a listener for `AfterFormDefinitionLoadedEvent` sets it for all of them.

- **Who does what:** as in the groups of the Core, administrators build forms in the module "Forms", and editors place them and set recipient, subject and confirmation in the element. Forms in `Resources/Private/Forms` belong to Git and are read-only in the backend, those from the module are in the database. TYPO3 14 deprecates forms in `fileadmin`.
- **What the form editor does not offer:** several steps, uploads, passwords, countries and columns, because no component exists for them. A mail to the visitor is missing because anybody could send texts to other people with our address as sender. To add one, remove its line in `Configuration/Form/Website/config.yaml`; a test then asks for the component.
- **Three more listeners** close gaps of EXT:form: it accepts spaces in a required field and any text for a selection, and it knows no default sender.
- **Entries are only sent, not stored.** So there is nothing to delete after some time, but a mail that gets lost is lost. If sending fails, visitors are told and keep what they have typed.

## Deployment with Deployer, and `.env` on the servers

The TYPO3 documentation names Deployer and its TYPO3 recipe for servers with SSH. Its chapter on Docker in production is still marked as experimental. The recipe knows no second application next to TYPO3, shares `settings.php`, which belongs to Git here, and `rollback` would switch to releases whose deployment had failed. `cms/deploy.php` adds only that.

Web server, console and cron jobs need the same variables, even `TYPO3_CONTEXT`, which TYPO3 reads before `additional.php`. The Core reads no `.env`. `helhum/dotenv-connector`, which the TYPO3 documentation recommends for this, does without code of our own. Variables that are set already win, so DDEV and CI stay the same.

## `deploy.sh` puts `settings.php` back after the upgrade wizards

TYPO3 recommends running the wizards on every deployment. `upgrade:run` also updates `settings.php`, and has no option against that: it adds an encryption key, because ours is a variable, and removes the comments. The next `git pull` would fail. So the script restores the file and only reports other changes.

## Example content of every package

Classes with the interface `ExampleContent` create it, `project:setup --example` calls them all. Otherwise the site package would have to know the packages that depend on it.

## Checks for copies, SQL as text and the clock

A project built from this starter over 25 hours by Claude Code (13 packages, 13,000 lines of PHP) passed PHPStan, Rector and the coding standard, but had the same three weaknesses in every new package: code of the package before under another name, conditions such as `hidden = 0` written by hand, and the clock of PHP, for which `ContractTest` needed a new replacement in almost every feature. The existing tools do not look for that.

- `systemsdk/phpcpd` compares blocks and ignores the names of variables. With 60 tokens it found 11 places there and none here. The original `sebastian/phpcpd` is no longer maintained.
- `spaze/phpstan-disallowed-calls` forbids functions and methods by configuration, instead of PHPStan rules of our own.
- The tests run at a fixed time (`SiteTestCase::NOW`).

## `tar` 8 for `@mapbox/node-pre-gyp`

Nuxt brings `tar` 7 through `node-pre-gyp`, and the advisories are only fixed from version 8 on, which `npm audit fix` does not choose. The website does not unpack archives, but without the `overrides` in `package.json` the audit in CI would always be red and nobody would look at it. Remove it once `npm ls tar` shows version 8 without it.

## Rules without paths

Claude Code only loads rules with `paths` when it opens a matching file with its Read tool. In that project it wrote nearly all files through the shell, and not one of the rules was loaded that way. They are short, so they are always loaded now, also after the conversation has been summarised.

## Git hooks without a tool such as Husky

Claude Code has its own hooks, but they only work if the session starts in the project folder. Git always runs `.githooks`, and `ddev setup` activates the folder with `core.hooksPath`. Husky would need Node.js on the computer and a `package.json` in the root directory.

## Tables need a decision for the editors

The Core grants permissions per group but knows no difference between content and personal data. Permissions by prefix also gave editors customer data. That is why `Configuration/Editors.yaml` of every package names its tables, and `project:setup` reports missing ones.

## No login

EXT:headless can output EXT:felogin as JSON, but the Nuxt module has no component for it. Only the path through Nuxt for POST, cookies and redirects is prepared. The rest is added when a project needs it, see the skill `forms`.

## Own path to TYPO3 in the Nuxt server

The module can talk to TYPO3 directly from the browser. Then the API would be public, would need CORS, and the preview would depend on cookies of foreign domains. That is why `server/middleware` forwards JSON, files and sitemaps and only allows read access to known paths. For heavy load a web server can deliver files directly.

## Own components instead of those of the module

Only components with gaps are replaced: `T3Renderer` (otherwise a faulty element leads to error 500), `T3HtmlParser`, `T3Link` and `T3CeUploads` (links to files), `T3CeHeader` (second `h1`), `T3CeTable` (wide tables, scope of headings), `MediaImage` (`alt` of decorative images), `MediaYoutube` and `MediaVimeo` (load without consent), and the page itself in `T3Page.vue` (loads again for every parameter). Everything else comes from the module.

## Content Security Policy without `nuxt-security`

The module sets many further policies that would first have to be switched off again, and the address of the backend is only known at runtime. The rule in `server/plugins/security-headers.ts` is shorter than that configuration.

## Contract through shared test data

EXT:headless delivers no schema. That is why `ContractTest.php` writes real answers to `frontend/tests/fixtures`, and the tests of the website render exactly these. A change on one side is noticed right away.

## Own command `project:setup`

`setup:begroups:default` creates the group `Editor` but does not know the Content Blocks of the project. `typo3 setup --create-site` would overwrite the project's own site configuration. That is why the command adds the root page and permissions.

## Content Blocks instead of handwritten TCA

The Core can do custom elements through TCA and SQL. Content Blocks bundle that per element in one folder. For the JSON output, one TypoScript file per element is still needed.

## Nuxt with `@t3headless/nuxt-typo3`

The module comes from the EXT:headless project and is maintained with it. There is nothing comparable for React. It takes care of routing, languages, navigation and the elements of the Core.

## Headless

Worth it if content also goes into other channels or the interface is an application. For a plain website, TYPO3 with Fluid is less effort: preview, forms, login and search work there without additional code.
