---
name: pitfalls
description: Known sources of errors in TYPO3 14 and headless with Nuxt that occurred in real projects. Read before code involving JSON output, the Nuxt server, preview, caching, scheduled publishing, translations, slugs, confirmation links, mails, search, queues, webhooks, reactions, scheduled tasks, backend permissions or personal data, and when looking for bugs in these areas.
---

# TYPO3 pitfalls

Every rule comes from a bug that slipped through despite green tests. Check the affected points before writing and cover them with a test afterwards. If in doubt, the source in `cms/vendor` wins, then adjust the rule.

## Headless: output of TYPO3

- EXT:headless 5 trims the default output. Titles, your own fields and categories are missing until TypoScript adds them.
- Meta data arrives escaped for HTML, and Nuxt escapes it again. `app/plugins/cms.ts` undoes that. Test with “&” and quotation marks.
- `page.config.sendCacheHeaders` is 1 in EXT:headless, so the browser would keep the JSON for a year. `page.typoscript` switches it off. Switch it off for new page types based on `lib.headlessPage` as well.
- TYPO3 answers unknown parameters without a `cHash` with 404. `server/utils/cms.ts` only lets known ones through. Do not add parameters of the website there, such as for filters.
- Search every new output for the address of the CMS: menu, search, feed, sitemap, mail, canonical. Mails and redirects from your own endpoints need `frontendBase`.
- The page types 834 and 835 belong to EXT:headless. Search `cms/vendor` before picking your own numbers.
- Redirects become JSON with status 200 (`redirectUrl`), and headers such as `no-store` are lost. So test for 303 or headers at the website, not at TYPO3.
- Detail page whose record is not translated: TYPO3 still reports the language as available in the menu, and “English” leads nowhere. The extension has to correct the language menu **and** `hreflang`.
- Output images with `headless-files`. Smaller variants under `autogenerate` otherwise lose the format, so state `fileExtension` there again.

## Headless: website

- A Nitro route `[...path]` does not match the empty path. The request then ends up in page rendering, which makes the same request again until memory is full.
- `<NuxtErrorBoundary>` and `onErrorCaptured` do not catch errors in templates on the server. `ContentElement.ts` does, so always output elements with `T3Renderer`.
- Answers of TYPO3 depend on the login. Never cache them with `routeRules`, `defineCachedEventHandler` or in a CDN without excluding requests with a cookie.
- Resolve paths with `new URL()` first, then check them. A check of the text misses encoded dots and backslashes. Backend and Install Tool must not be reachable through the website.
- The preview of hidden pages needs the backend cookie: `TYPO3_BACKEND_COOKIE_DOMAIN` set, both addresses under the same domain. Check with the account `editor`, not only with an API call.
- Every test against the API can be green while the page is broken in the browser. Check flows by clicking: navigation, back, switching language, opening a file, leaving the error page.
- The Content Security Policy in `server/plugins/security-headers.ts` blocks new external sources (maps, fonts, videos). Load them only after consent, then allow them specifically.

## Forms and login

Read the skill `forms`. The POST path, cookies and EXT:form (package `forms`) are solved in the starter, EXT:felogin is not installed.

## Caching and time

- Time-dependent output needs a cache lifetime up to the next change. That also applies to lists, feeds and teasers on other pages.
- Your own cache tags have to be flushed when saving in the backend. Test: change it with `SiteTestCase::write()`, then check the output. The page cache is active in the tests. Make the test fail once without the tag.
- Do not use `config.sendCacheHeaders = 1`. TYPO3 cannot flush the cache of the browsers. For proxies there is `sendCacheHeadersForSharedCaches`.
- “Show until” is the Core field `endtime`. It also limits the page cache, a date field of your own does not. The Core stores a date without a time as 00:00, so the last day would be missing. It has to count in full.
- Menus and teasers show pages from anywhere, but the Core limits the cache only by the elements of the page and by folders in `config.cache`. For everything else: `ModifyCacheLifetimeForPageEvent`. Round up to the next full minute, TYPO3 compares with full minutes.
- TYPO3 reads the clock once per process. A worker or a long command therefore keeps working with the time it started at, and mails said “new” about something long over. Renew the date aspect before every message.
- `new \DateTimeImmutable('@' . $timestamp)` always has the time zone UTC, and `f:format.date` does not convert such objects. Add `->setTimezone(new \DateTimeZone(date_default_timezone_get()))`.
- `createFromFormat()` rolls the 41st over into another month instead of rejecting it. Check `getLastErrors()`.

## Database and Extbase

- `Connection::select()` and `count()` apply the default restrictions and do not find hidden or disabled records. A setup step that looks for an existing one this way creates it again on every deployment.
- `GROUP BY`, `MIN` and joins for lists: records that start later matter for the cache lifetime, so remove the restrictions there, but never in the query visitors see.
- `QueryBuilder::forUpdate()` lost the lock without an error message. Test row locks with two simultaneous requests.
- Double clicks and parallel workers: a unique key in the database plus `UniqueConstraintViolationException`, or a row lock. “Select first, then insert” is not enough.
- MariaDB in the tests is as strict as in production: no column outside of `GROUP BY`, no index on a `LONGTEXT` column. Extbase creates such a column for relations without a `type` of their own, so define it in `ext_tables.sql`.
- Validation attributes on constructor parameters are ignored by Extbase. Put them on the properties, and test with a wrong value.
- `userFunc` in TypoScript needs `#[AsAllowedCallable]` on the method.
- The DataHandler silently ignores unknown fields and only writes errors to `errorLog`. `RecordWriter` turns both into an exception.
- Creating a page through the DataHandler and changing its slug afterwards produces a redirect in EXT:redirects. Set the slug right when creating it.
- With a page UID as `pid`, a new element lands at the very top. For “below”, use the negative UID of the predecessor.
- Map deviating table names right away in `Configuration/Extbase/Persistence/Classes.php`.
- Create DTOs for Extbase forms with constructor promotion and default values.
- Numbers from people: “1.234”, “74,5” and “74.5” are different cases. Removing only dots turns 74.5 into the number 745. Reject ambiguous input.
- Read `$supportedOptions` before using a validator. `NumberRange` knows `notInRangeMessage`, not `message`.
- `Count` in EXT:form rejects every upload of several files in TYPO3 14.3: it receives each file individually before saving. Use your own validator that lets `PseudoFile` through.
- Rector (`ExtbaseActionsWithRedirectMustReturnResponseInterfaceRector`) puts `return` before `PluginUtility::redirect()` of EXT:headless, which never returns. Skip the rule in `rector.php` in that case.

## Translations and slugs

- Fallback to another translation (French → English): `fallbackType: strict` with `fallbacks: '1'`. The type `fallback` also shows what exists in the default language only.
- With such a fallback, an English element appears on the French page without the entries of its collection: the Core looks for a French translation of records that are English already. A listener for `BeforeRecordLanguageOverlayEvent` has to set the language of the record as content language. Test an element, its collection and its image.
- In `limitToPages` also check `page["l10n_parent"]`, otherwise translated detail pages answer with 404.
- `uniqueInSite` and `uniqueInPid` check nothing if the folder lies outside every site. Use `unique` there and test with two identical titles.
- `pages.categories` has no `l10n_mode` in the Core: a translation keeps the categories it was created with. Set `l10n_mode = exclude` in TCA, or read them from the original record (`l10n_parent = 0`).
- A list of pages (`headless-database-query`) also contains those without a translation, even with `fallbackType: strict`, and their link is empty. Remove them.
- TYPO3 suggests `translate-to-english-…` as slug of a translated page. Editors have to renew it after changing the title.
- Slugs in imported translations: leave the field empty, otherwise the German one stays.
- Route aspects: static ranges must not have more than 10,000 combinations. Unknown values have to answer 404, not 200 with everything.
- hreflang and the sitemap are generated separately for each language. Check every language, also for drafts and records without a translation.
- Language packs come from `LANG.availableLocales`.

## Forms, confirmation links and mails

- Redirect after every successful POST, otherwise a reload submits twice.
- Confirmation links need an expiry date, check the business rules again when redeemed, and only change something by POST. Mail programs open links in advance.
- Normalise input first, then validate it, and use exactly the validated result.
- Only mark as “notified” after sending succeeded.
- The limit of mails per address and day applies in addition to that per visitor. Otherwise many computers together fill the inbox of one person.
- felogin sends no password mail without `MAIL.defaultMailFromAddress` **and** `defaultMailFromName`, and shows an error page instead.
- Every rate limit needs `reverseProxyIP`. Without it, all visitors behind a proxy share one address.
- Fluid: with a layout, variables from `f:variable` only apply within the same section, variables from `f:for` only inside the loop.

## Search

- EXT:ke_search drops words shorter than `searchWordLength` (default 4) and searches on without them: “Gas” returned the whole website. Read your own minimum length from the same setting and test exactly that length.
- The search index only learns about new, hidden and deleted records with the next run.

## Webhooks, reactions and queues

- Never exclude classes with `#[WebhookMessage]` in `Services.yaml`, otherwise the message is not registered.
- Do not declare reactions as `final`, the container needs a proxy.
- Store `additional_headers` as an empty array, not as `NULL`.
- Without their own `routing`, webhooks run immediately, that is in the visitor's request. Put the message on `doctrine`, never trigger it inside a lock.
- Change the record and `dispatch()` the message in the same transaction. Otherwise one of the two gets lost, or a mail leaves for a change that was rolled back.
- `WebhookMessageHandler` catches errors and only logs them. A retry of the queue therefore does not happen.
- A running worker (`messenger:consume`) keeps working with old code and old configuration. Restart it after every deployment.
- A scheduled task that was killed (deployment, `ddev restart`) counts as running until `scheduler.maxLifetime` is over. That is 10 minutes here, a day in the Core. A task that needs longer needs a higher value.
- Runs of `scheduler:run` may overlap: the queue takes most of a minute, and everything behind it waits.
- Scheduled tasks with a command: pass values as text, lists separated by commas. Create them with `RecordWriter`, `SchedulerTaskRepository::add()` fails for arguments that are lists. A start time is mandatory.
- “Handled successfully” proves nothing. Test webhooks all the way to the real recipient.
- The Core sets up neither retries nor a failure transport for the Doctrine transport. Configure both yourself and test with an unreachable target.

## Backend and permissions

- Access consists of module, `tables_select`, `tables_modify`, fields, page permissions and language. Always check with the account `editor`, never only as administrator.
- Own queries show drafts to visitors as soon as EXT:workspaces is installed, unless they use the `FrontendRestrictionContainer` or `t3ver_wsid = 0`. Test: change, copy, delete and translate every table as a draft, and compare the pages before and after.
- Rights for a role apply to pages. Personal data of different roles (applications, complaints) belongs in different folders.
- With EXT:workspaces, a group without `workspace_perms` cannot save anything live.
- TYPO3 only creates the storage `fileadmin` as long as there is none. Create a private storage only afterwards, and check `is_public`, not just the number.
- Read paths and names of modules from `Configuration/Backend/Modules.php`, they changed in version 14.
- `Resources/Public` of every extension needs at least one file in Git. Otherwise the asset links are missing after `composer install` and the page module breaks.

## Messages in `cms/var/log` that are no error

Read the log with `ddev exec`, on the computer it arrives some seconds later.

- `Failed to post-process cacheable content for headless SEO meta tags`, `JsonException`: EXT:headless tries to read the sitemap, which is XML, as JSON.
- `localize.typo3.org … 404`: there is no language pack for this extension, as for every package of the project.
- `writeUC: skipped for CLI user`: a command on the console, which has no settings to save.

## Personal data

- List all places where data is stored: business table, `sys_history`, `sys_log`, queue, log files, mails. Deletion periods apply to each of them.
- `extbase.enableHistoryTracking` stays off. Otherwise form data also ends up in `sys_history`.
- Always write promises such as “will be deleted after 30 days” as a test.
