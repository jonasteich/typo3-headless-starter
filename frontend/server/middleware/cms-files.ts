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
  const headers = new Headers({ 'x-content-type-options': 'nosniff' })
  for (const name of RETURNED) {
    const value = response.headers.get(name)
    if (value) headers.set(name, value)
  }
  // Uploaded files that could run scripts must not do so with the rights of the website.
  if (/svg|html|xml/.test(headers.get('content-type') ?? '') && FILES.test(pathname)) {
    headers.set('content-security-policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox")
  }
  return new Response(response.body, { status: response.status, headers })
})
