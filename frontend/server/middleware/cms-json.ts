/**
 * Pages and navigation of TYPO3 as JSON. Not a route "[...path]": that does not match the homepage, whose
 * request would end up at the page renderer, which asks for the same JSON again, without end.
 */
const PREFIX = '/api/typo3'

export default defineEventHandler(async (event) => {
  if (!event.path.startsWith(PREFIX)) return
  if (event.method !== 'GET') throw createError({ statusCode: 405, statusMessage: 'Method Not Allowed' })

  const path = event.path.slice(PREFIX.length) || '/'
  return answerWithJson(event, path, await requestCms(event, path, 'application/json'))
})
