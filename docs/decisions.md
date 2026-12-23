# Decisions

New entries at the top. Every entry says what already exists and why that is not enough.

## Git hooks without a tool such as Husky

Claude Code has its own hooks, but they only work if the session starts in the project folder. Git always runs `.githooks`, and `ddev setup` activates the folder with `core.hooksPath`. Husky would need Node.js on the computer and a `package.json` in the root directory.

## Tables need a decision for the editors

The Core grants permissions per group but knows no difference between content and personal data. Permissions by prefix also gave editors customer data. That is why `Configuration/Editors.yaml` of every package names its tables, and `project:setup` reports missing ones.

## No forms and no login

EXT:headless can output EXT:form and EXT:felogin as JSON, but the Nuxt module has no components for them. Only the path through Nuxt for POST, cookies and redirects is prepared. The rest is added when a project needs it, see the skill `forms`.

## Own path to TYPO3 in the Nuxt server

The module can talk to TYPO3 directly from the browser. Then the API would be public, would need CORS, and the preview would depend on cookies of foreign domains. That is why `server/middleware` forwards JSON, files and sitemaps and only allows read access to known paths. For heavy load a web server can deliver files directly.

## Own components instead of those of the module

Only components with gaps are replaced: `T3Renderer` (otherwise a faulty element leads to error 500), `T3HtmlParser`, `T3Link` and `T3CeUploads` (links to files), `T3CeHeader` (second `h1`), `MediaYoutube` and `MediaVimeo` (load without consent). Everything else comes from the module.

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
