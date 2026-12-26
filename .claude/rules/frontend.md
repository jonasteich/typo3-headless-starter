# Website (`frontend/`)

- Components for TYPO3 are in `app/components/typo3` and are named after the type: `starter_teaser` becomes `T3CeStarterTeaser`, a backend layout `default` becomes `T3BlDefault`. A file with the same name replaces the one of the module `@t3headless/nuxt-typo3`.
- Declare every field of the JSON as a prop. Whatever is missing ends up as an attribute in the HTML.
- Only `server/utils/cms.ts` talks to TYPO3. Browser and server rendering use `/api/typo3`. No address of TYPO3 in `runtimeConfig.public`.
- In layouts and page components use `useCurrentPage()`. The state of the module already holds the next page while the old one is still visible.
- Anything visitors submit: skill `forms`.
- Components in subfolders need the folder as prefix of their name (`components/form/FormField.vue`). Otherwise Nuxt registers another name, and Vue only warns.
- `<noscript>` contains only text. Elements in it cause a hydration mismatch.
- Anything that depends on the current time or the time zone is only rendered after `onMounted`, or both sides use the same fixed value.
- Empty fields arrive as `""` or `null` and produce no markup.
- Always use `T3Link` for links and `T3HtmlParser` for rich text. Both tell pages and files apart.
- Images from `lib.contentImage` are shown by `ContentImage`, with the width in `sizes`.
- Styles are in `app/assets/main.css`: classes named after the component (`.cards`, `.cards__item`), colours only from the variables in `:root`, wider screens with `@media (min-width: 48rem)`.
- Parameters of the website, such as a filter, stay in the address (`useRoute().query`, links with `NuxtLink`) and never reach TYPO3. Then they work without JavaScript and can be shared.
- Interface texts are in `app/composables/useLabels.ts`, in every language, including `aria-label`.
- Never change `tests/fixtures` by hand. The PHP test writes the files: `ddev exec 'UPDATE_FIXTURES=1 composer test'`.
- In DDEV the website runs as a build. After a change run `ddev build-frontend`, only then check in the browser.
