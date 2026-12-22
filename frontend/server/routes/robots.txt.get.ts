export default defineEventHandler((event) => {
  const { origin } = getRequestURL(event, { xForwardedHost: true })
  setResponseHeader(event, 'content-type', 'text/plain; charset=utf-8')
  return `User-agent: *\nDisallow: /api/\n\nSitemap: ${origin}/sitemap.xml\nSitemap: ${origin}/en/sitemap.xml\n`
})
