/**
 * Pages and navigation of TYPO3 as JSON. Not a route "[...path]": that does not match the homepage, whose
 * request would end up at the page renderer, which asks for the same JSON again, without end.
 */
const PREFIX = '/api/typo3'

export default defineEventHandler(async (event) => {
  if (!event.path.startsWith(PREFIX)) return
  if (event.method !== 'GET') throw createError({ statusCode: 405, statusMessage: 'Method Not Allowed' })

  const path = event.path.slice(PREFIX.length) || '/'
  const response = await requestCms(event, path, 'application/json')

  // Depends on the login of editors, so TYPO3 caches, but no proxy and no browser does.
  setResponseHeaders(event, { 'cache-control': 'private, no-cache', 'vary': 'Cookie' })

  const location = response.headers.get('location')
  if (location) return { redirectUrl: location, statusCode: response.status }
  if (!response.headers.get('content-type')?.startsWith('application/json')) {
    console.error('[cms] answer is not JSON', response.status, path)
    throw createError({ statusCode: 502, statusMessage: 'Bad Gateway' })
  }
  setResponseStatus(event, response.status)
  return response.json()
})
