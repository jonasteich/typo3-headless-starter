import { Readable } from 'node:stream'
import { pipeline } from 'node:stream/promises'

/** Files and sitemaps of TYPO3, below the address of the website. A web server in front may do this instead. */
const FILES = /^\/(fileadmin|_assets|typo3temp\/assets)\//
const SITEMAP = /^\/([\w-]+\/)*sitemap\.xml$/
const RETURNED = ['accept-ranges', 'cache-control', 'content-disposition', 'content-length', 'content-range', 'content-type', 'etag', 'last-modified']

export default defineEventHandler(async (event) => {
  if (event.method !== 'GET' && event.method !== 'HEAD') return
  // "/fileadmin/../" is not a file.
  const pathname = URL.parse(event.path, 'http://website')?.pathname ?? ''
  if (!FILES.test(pathname) && !SITEMAP.test(pathname)) return

  const response = await requestCms(event, event.path, '*/*')
  if (response.status >= 400) throw createError({ statusCode: response.status, statusMessage: response.statusText })
  const redirect = await getRedirect(response)
  if (redirect) {
    const path = toWebsitePath(event, redirect.location)
    if (!path) {
      console.error('[cms] file redirects to another website', pathname, redirect.location)
      throw createError({ statusCode: 502, statusMessage: 'Bad Gateway' })
    }
    setResponseHeader(event, 'cache-control', getCacheControl(event))
    return sendRedirect(event, path, redirect.status)
  }
  setResponseStatus(event, response.status)
  setResponseHeader(event, 'x-content-type-options', 'nosniff')
  for (const name of RETURNED) {
    const value = response.headers.get(name)
    if (value) setResponseHeader(event, name, value)
  }
  if (getCacheControl(event).includes('no-store')) setResponseHeader(event, 'cache-control', getCacheControl(event))
  // Uploaded files that could run scripts must not do so with the rights of the website.
  if (/svg|html|xml/.test(response.headers.get('content-type') ?? '') && FILES.test(pathname)) {
    setResponseHeader(event, 'content-security-policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox")
  }
  if (!response.body) return event.node.res.end()
  // Reads from TYPO3 only as fast as the visitor does. A Response as return value would collect the file in memory.
  await pipeline(Readable.fromWeb(response.body as Parameters<typeof Readable.fromWeb>[0]), event.node.res).catch((error) => {
    if (error.code !== 'ERR_STREAM_PREMATURE_CLOSE') console.error('[cms] file is not complete', pathname, error)
  })
})

/** For example from a protected file to the login. EXT:headless writes the redirect into JSON, with status 200. */
async function getRedirect(response: Response): Promise<{ location: string, status: number } | null> {
  const location = response.headers.get('location')
  if (location) return { location, status: response.status }
  if (response.status !== 200 || !response.headers.get('content-type')?.startsWith('application/json')) return null
  const json = await response.clone().json().catch(() => null)
  return typeof json?.redirectUrl === 'string' ? { location: json.redirectUrl, status: json.statusCode ?? 303 } : null
}
