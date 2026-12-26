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

    if (import.meta.server) {
      passCookiesOn(api)
      loadInParallel(api)
    }
    else {
      // Without the navigation in the new language nothing would happen. The server answers with the page or its error.
      useRouter().onError((_, to) => location.assign(to.fullPath))
      // The router cannot open files. It never gets an answer, because the browser leaves the page.
      nuxtApp.hook('t3:redirect', ({ redirectUrl }) => {
        if (!redirectUrl.startsWith('/') || isPagePath(redirectUrl)) return
        location.replace(redirectUrl)
        return new Promise<void>(() => {})
      })
    }

    nuxtApp.hook('t3:page', (page) => {
      if (page.seo) page.seo = decodeSeo(page.seo)
    })
  },
})

type Api = ReturnType<typeof useNuxtApp>['$typo3']['api']

/** The browser needs the cookies that belong to the page, above all the one for the token of a login form. */
function passCookiesOn(api: Api) {
  const event = useRequestEvent()!
  api.fetchOptions.onResponse = ({ response }) => {
    for (const cookie of response.headers.getSetCookie()) event.node.res.appendHeader('set-cookie', cookie)
  }
}

/** The module asks for the navigation first and for the page afterwards. */
function loadInParallel(api: Api) {
  const { fullPath, meta } = useRoute()
  const error = useError()
  const { getInitialData } = api
  const getPage = api.getPage.bind(api)
  let page: ReturnType<typeof getPage> | undefined

  api.getInitialData = async (path) => {
    // The error page does not ask again. Visitors would wait twice for a TYPO3 that does not answer.
    if (error.value?.statusCode === 503) return null as never
    if (meta.t3Page && !error.value) {
      page = getPage(fullPath)
      // Whoever asks for the page handles the error.
      page.catch(() => {})
    }
    return getInitialData(path)
  }
  api.getPage = async (path, options) => {
    // The error page shows this error, whatever TYPO3 has at the address.
    if (error.value) throw error.value
    return page && path === fullPath ? page : getPage(path, options)
  }
}

/** TYPO3 escapes these values for HTML, and so does Nuxt. */
function decodeSeo(seo: NonNullable<T3Page['seo']>): NonNullable<T3Page['seo']> {
  const decode = <T extends object>(attributes: T) =>
    Object.fromEntries(Object.entries(attributes).map(([name, value]) => [name, typeof value === 'string' ? decodeEntities(value) : value])) as T
  return { ...seo, meta: seo.meta?.map(decode), link: seo.link?.map(decode) }
}
