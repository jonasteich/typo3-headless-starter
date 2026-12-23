import type { H3Event } from 'h3'

/**
 * Everything visitors send to TYPO3, below the address of the page with the form. TYPO3 answers with the same
 * page again, or with a redirect. In the browser useCmsForm() does the rest.
 */
const PREFIX = '/api/form'
/** For the whole form with all files. TYPO3 checks every single file. */
const MAXIMUM_SIZE = 16 * 1024 * 1024

export default defineEventHandler(async (event) => {
  if (!event.path.startsWith(`${PREFIX}/`)) return
  if (event.method !== 'POST') throw createError({ statusCode: 405, statusMessage: 'Method Not Allowed' })

  // Other websites must not send forms with the cookies of a visitor.
  const origin = getRequestHeader(event, 'origin')
  if (!origin || URL.parse(origin)?.host !== getRequestHost(event, { xForwardedHost: true })) {
    throw createError({ statusCode: 403, statusMessage: 'Forbidden' })
  }
  const type = getRequestHeader(event, 'content-type') ?? ''
  if (!/^(multipart\/form-data|application\/x-www-form-urlencoded)\b/i.test(type)) {
    throw createError({ statusCode: 415, statusMessage: 'Unsupported Media Type' })
  }

  const path = event.path.slice(PREFIX.length)
  return answerWithJson(event, path, await requestCms(event, path, 'application/json', { body: await readLimited(event), type }))
})

/** Stops reading as soon as it is too much, whatever the header with the length says. */
async function readLimited(event: H3Event): Promise<Uint8Array<ArrayBuffer>> {
  const chunks: Uint8Array[] = []
  let size = 0
  for await (const chunk of event.node.req) {
    size += chunk.length
    if (size > MAXIMUM_SIZE) {
      // The rest is still on its way, so nothing else can follow on this connection.
      setResponseHeader(event, 'connection', 'close')
      throw createError({ statusCode: 413, statusMessage: 'Content Too Large' })
    }
    chunks.push(chunk)
  }
  return new Uint8Array(Buffer.concat(chunks))
}
