import type { H3Event } from 'h3'

/** What TYPO3 may see of a request. Everything else ends here, above all Host and Origin. */
const FORWARDED = ['accept-language', 'cookie', 'if-modified-since', 'if-none-match', 'if-range', 'range', 'user-agent']

/** Parameters TYPO3 knows. Others, such as those of campaigns, would make it answer 404. */
const PARAMETER = /^(type|cHash|tx_\w+(\[\w*\])*)$/

/** Address in TYPO3 for a path of the website, or null if visitors must not reach it. */
export function toCmsUrl(path: string, cms: string): URL | null {
  const origin = new URL(cms).origin
  // Resolves "..", encoded dots and backslashes first, so that the checks see the real path.
  const url = URL.parse(path, origin)
  if (!url || url.origin !== origin) return null
  let pathname: string
  try {
    pathname = decodeURIComponent(url.pathname)
  } catch {
    return null
  }
  if (/^\/+typo3(\/|$)/i.test(pathname) || /\.php(\/|$)/i.test(pathname) || /(^|[\\/])\.\.([\\/]|$)|\0/.test(pathname)) return null
  for (const name of [...url.searchParams.keys()]) {
    if (!PARAMETER.test(name)) url.searchParams.delete(name)
  }
  return url
}

/** How long a visitor waits for TYPO3 to begin its answer. Forms may send mails before that. */
const PATIENCE = 8_000
const PATIENCE_FORM = 20_000

/** Requests TYPO3 as the visitor. Redirects are returned, not followed. With a body it sends a form. */
export async function requestCms(event: H3Event, path: string, accept: string, form?: { body: Uint8Array<ArrayBuffer>, type: string }): Promise<Response> {
  const { cmsUrl, cmsInternalUrl } = useRuntimeConfig(event)
  if (!cmsUrl) throw createError({ statusCode: 500, statusMessage: 'NUXT_CMS_URL is not set' })
  const url = toCmsUrl(path, cmsInternalUrl || cmsUrl)
  if (!url) throw createError({ statusCode: 404, statusMessage: 'Not Found' })

  const publicUrl = new URL(cmsUrl)
  const headers = new Headers({
    accept,
    // Otherwise the length in the answer would not match the body, which fetch() decompresses.
    'accept-encoding': 'identity',
    // fetch() would reuse idle connections for longer than many web servers keep them (nginx in DDEV: 2 seconds). A
    // request at the moment they are closed fails, and a form must not be sent twice.
    'connection': 'close',
    'host': publicUrl.host,
    'x-forwarded-host': publicUrl.host,
    'x-forwarded-proto': publicUrl.protocol.slice(0, -1),
  })
  for (const name of FORWARDED) {
    const value = getRequestHeader(event, name)
    if (value) headers.set(name, value)
  }
  if (form) headers.set('content-type', form.type)
  const client = getRequestHeader(event, 'x-forwarded-for') ?? event.node.req.socket?.remoteAddress
  if (client) headers.set('x-forwarded-for', client)

  // Not AbortSignal.timeout(): that would also cut off the download of a large file.
  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(new Error('Timeout')), form ? PATIENCE_FORM : PATIENCE)
  try {
    return await fetch(url, { method: event.method, headers, body: form?.body, redirect: 'manual', signal: controller.signal })
  } catch (error) {
    console.error('[cms] no answer', url.pathname, error)
    throw createError({ statusCode: 503, statusMessage: 'Service Unavailable' })
  } finally {
    clearTimeout(timer)
  }
}

/**
 * Answers depend on the login, so TYPO3 caches, but no proxy does. What visitors see while they are logged in
 * must not come back with the back button after the logout, so the browser does not even store it.
 */
export function getCacheControl(event: H3Event): string {
  return getCookie(event, 'fe_typo_user') || getCookie(event, 'be_typo_user') ? 'private, no-store' : 'private, no-cache'
}

/** Path on the website for an address TYPO3 redirects to, or null if it leads to another website. */
export function toWebsitePath(event: H3Event, location: string): string | null {
  const { cmsUrl } = useRuntimeConfig(event)
  const website = getRequestHost(event, { xForwardedHost: true })
  const url = URL.parse(location, cmsUrl)
  if (!url || !/^https?:$/.test(url.protocol) || (url.host !== website && url.host !== new URL(cmsUrl).host)) return null
  // "//example.com" at the beginning of a path would be another website again.
  return url.pathname.replace(/^\/+/, '/') + url.search + url.hash
}

/** Passes a page of TYPO3 on. Redirects become JSON, because the router of the website has to follow them. */
export async function answerWithJson(event: H3Event, path: string, response: Response): Promise<unknown> {
  setResponseHeaders(event, { 'cache-control': getCacheControl(event), 'vary': 'Cookie' })
  // Session of the login and "typo3nonce_*": without it, TYPO3 rejects the form that came with this answer.
  for (const cookie of response.headers.getSetCookie()) appendResponseHeader(event, 'set-cookie', cookie)

  const location = response.headers.get('location')
  if (location) return { redirectUrl: toWebsitePath(event, location) ?? location, statusCode: response.status }
  if (!response.headers.get('content-type')?.startsWith('application/json')) {
    console.error('[cms] answer is not JSON', response.status, path)
    throw createError({ statusCode: 502, statusMessage: 'Bad Gateway' })
  }
  setResponseStatus(event, response.status)
  const json = await response.json()
  // EXT:headless turns redirects into JSON itself.
  if (typeof json?.redirectUrl === 'string') json.redirectUrl = toWebsitePath(event, json.redirectUrl) ?? json.redirectUrl
  return json
}
