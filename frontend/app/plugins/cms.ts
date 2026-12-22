import type { T3Page } from '@t3headless/nuxt-typo3'

export default defineNuxtPlugin({
  name: 'cms',
  // After the module has created its client, before it loads the page.
  order: 10,
  setup(nuxtApp) {
    const { api } = nuxtApp.$typo3
    // Calls the route inside the server without a network request, and with the cookies of the visitor.
    const request = useRequestFetch() as typeof $fetch
    // Asks for JSON in every case: an error as HTML page would load the navigation, fail again, and so on.
    api.setHeaders({ accept: 'application/json' })
    api.$fetch = <T>(path: RequestInfo, options = {}) => request<T>(path, api.getOptions(options) as object) as Promise<T>

    // The module adds the parameters of the page, which TYPO3 rejects for the navigation.
    api.getInitialData = path => api.$fetch(`${(path ?? '/').split('?')[0]}?type=834`)

    nuxtApp.hook('t3:page', (page) => {
      if (page.seo) page.seo = decodeSeo(page.seo)
    })
  },
})

/** TYPO3 escapes these values for HTML, and so does Nuxt. */
function decodeSeo(seo: NonNullable<T3Page['seo']>): NonNullable<T3Page['seo']> {
  const decode = <T extends object>(attributes: T) =>
    Object.fromEntries(Object.entries(attributes).map(([name, value]) => [name, typeof value === 'string' ? decodeEntities(value) : value])) as T
  return { ...seo, meta: seo.meta?.map(decode), link: seo.link?.map(decode) }
}
