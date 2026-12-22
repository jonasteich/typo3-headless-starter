import type { H3Event } from 'h3'

/** What TYPO3 may see of a request. Everything else ends here, above all Host and Origin. */
const FORWARDED = ['accept-language', 'cookie', 'if-modified-since', 'if-none-match', 'range', 'user-agent']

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

/** Requests TYPO3 as the visitor. Redirects are returned, not followed. */
export async function requestCms(event: H3Event, path: string, accept: string): Promise<Response> {
  const { cmsUrl, cmsInternalUrl } = useRuntimeConfig(event)
  if (!cmsUrl) throw createError({ statusCode: 500, statusMessage: 'NUXT_CMS_URL is not set' })
  const url = toCmsUrl(path, cmsInternalUrl || cmsUrl)
  if (!url) throw createError({ statusCode: 404, statusMessage: 'Not Found' })

  const publicUrl = new URL(cmsUrl)
  const headers = new Headers({
    accept,
    // Otherwise the length in the answer would not match the body, which fetch() decompresses.
    'accept-encoding': 'identity',
    'host': publicUrl.host,
    'x-forwarded-host': publicUrl.host,
    'x-forwarded-proto': publicUrl.protocol.slice(0, -1),
  })
  for (const name of FORWARDED) {
    const value = getRequestHeader(event, name)
    if (value) headers.set(name, value)
  }
  const client = getRequestHeader(event, 'x-forwarded-for') ?? event.node.req.socket?.remoteAddress
  if (client) headers.set('x-forwarded-for', client)

  try {
    return await fetch(url, { method: event.method, headers, redirect: 'manual', signal: AbortSignal.timeout(20_000) })
  } catch (error) {
    console.error('[cms] no answer', url.pathname, error)
    throw createError({ statusCode: 503, statusMessage: 'Service Unavailable' })
  }
}
