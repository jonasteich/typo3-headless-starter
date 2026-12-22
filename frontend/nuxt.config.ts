export default defineNuxtConfig({
  modules: ['@nuxt/eslint', '@t3headless/nuxt-typo3'],

  components: [
    // Found by name at runtime (ContentElement.ts), and used instead of those of the module.
    { path: '~/components/typo3', global: true, pathPrefix: false },
    '~/components',
  ],
  devtools: { enabled: false },
  css: ['~/assets/main.css'],

  // Set by environment variables at runtime, see docs/deployment.md.
  runtimeConfig: {
    cmsUrl: '',
    cmsInternalUrl: '',
  },
  // Only for "ddev dev-frontend", which otherwise refuses other names than localhost.
  devServer: { allowedHosts: ['.ddev.site'] },
  compatibilityDate: '2026-12-01',

  typo3: {
    // Browser and server rendering both use this route, only server/utils/cms.ts knows TYPO3.
    api: { baseUrl: '/api/typo3', credentials: 'same-origin' },
    // Same languages as in cms/config/sites/main/config.yaml.
    i18n: { default: 'de', locales: ['de', 'en'] },
  },
})
