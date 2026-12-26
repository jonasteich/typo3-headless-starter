import { spawn } from 'node:child_process'
import { once } from 'node:events'
import { readFileSync } from 'node:fs'
import { createServer, type IncomingMessage, type ServerResponse } from 'node:http'
import type { AddressInfo } from 'node:net'
import { Readable } from 'node:stream'
import { setTimeout } from 'node:timers/promises'
import { text } from 'node:stream/consumers'
import { fileURLToPath } from 'node:url'
import { decodeEntities } from '../app/utils/decodeEntities'

export interface CmsAnswer {
  status?: number
  type?: string
  headers?: Record<string, string | string[]>
  /** Without a body, TYPO3 does not answer at all. */
  body?: unknown
  /** TYPO3 waits with this answer until it has received a request for this path. */
  after?: string
  /** Instead of the body: a file with this many megabytes */
  stream?: number
}

/** An answer TYPO3 really gave, written by ContractTest.php. A new copy each time, so tests can change it. */
export function fixture(name: string) {
  return JSON.parse(readFileSync(new URL(`fixtures/${name}.json`, import.meta.url), 'utf8'))
}

/** What visitors read. With attributes, also what screen readers announce. */
export function toText(html: string, attributes = false): string {
  return decodeEntities(html
    .replace(/<(script|style|head)\b.*?<\/\1>|<!--.*?-->/gs, '')
    .replace(attributes ? /<[\w/-]+|>/g : /<[^>]*>/g, ' '))
    .replace(/&nbsp;|\s+/g, ' ')
}

/** Values that visitors do not read. Every other text has to be on the page, so add new names of technical fields here. */
const TECHNICAL = /^(type|id|href|linkText|target|\w*url\w*|\w*(position|layout|class|identifier|type)|horizontal|vertical|extension|filename|size|date)$/i

/** Texts of editors in an answer. */
export function collectTexts(value: unknown, name = ''): string[] {
  if (typeof value === 'string') return TECHNICAL.test(name) ? [] : [toText(value).trim()]
  if (!value || typeof value !== 'object') return []
  const HIDDEN = 100
  return Object.entries(value).flatMap(([key, child]) => key === 'header' && 'headerLayout' in value && value.headerLayout === HIDDEN ? [] : collectTexts(child, Array.isArray(value) ? name : key))
}

/** The website as built, together with a server that answers like TYPO3. */
export async function startWebsite() {
  const answers = new Map<string, CmsAnswer>()
  const requests: { url: string, headers: IncomingMessage['headers'], method: string, body: string }[] = []

  let streamed = 0
  let aborted = false

  const cms = createServer(async (request: IncomingMessage, response: ServerResponse) => {
    requests.push({ url: request.url!, headers: request.headers, method: request.method!, body: await text(request) })
    const { status = 200, type = 'application/json; charset=utf-8', headers, body, after, stream } = answers.get(request.url!) ?? { status: 404, body: fixture('not-found') }
    while (after && !requests.some(({ url }) => url === after) && !response.destroyed) await setTimeout(10)
    if (stream) {
      const megabyte = Buffer.alloc(1024 * 1024)
      response.on('close', () => aborted = !response.writableFinished)
      const file = Readable.from((function* () {
        for (; streamed < stream; streamed++) yield megabyte
      })())
      file.pipe(response.writeHead(status, { 'content-type': type, 'content-length': stream * megabyte.length }))
      return
    }
    if (body === undefined) return request.socket.destroy()
    response.writeHead(status, { 'content-type': type, ...headers })
    response.end(typeof body === 'string' ? body : JSON.stringify(body))
  }).listen(0, '127.0.0.1')
  await once(cms, 'listening')
  const cmsUrl = `http://127.0.0.1:${(cms.address() as AddressInfo).port}`

  const website = spawn(process.execPath, [fileURLToPath(new URL('../.output/server/index.mjs', import.meta.url))], {
    env: { PATH: process.env.PATH, HOST: '127.0.0.1', PORT: '0', NUXT_CMS_URL: 'https://cms.example.com', NUXT_CMS_INTERNAL_URL: cmsUrl },
  })
  let log = ''
  website.stderr.on('data', chunk => log += chunk)
  const url = await new Promise<string>((resolve, reject) => {
    website.stdout.on('data', (chunk) => {
      const address = /http:\/\/[^\s/]+/.exec(String(chunk))
      if (address) resolve(address[0])
    })
    website.on('exit', () => reject(new Error(`The website did not start, run "npm run build" first\n${log}`)))
  })

  return {
    requests,
    log: () => log,
    /** What TYPO3 has sent of the last file with "stream", in megabytes, and whether that ended early */
    streamed: () => streamed,
    aborted: () => aborted,
    reset() {
      answers.clear()
      requests.length = 0
      log = ''
      streamed = 0
      aborted = false
      answers.set('/?type=834', { body: fixture('initial-data') })
      answers.set('/en?type=834', { body: fixture('en-initial-data') })
      answers.set('/en/?type=834', { body: fixture('en-initial-data') })
    },
    answer: (path: string, answer: CmsAnswer) => answers.set(path, answer),
    get: (path: string, headers: Record<string, string> = {}) => fetch(url + path, { redirect: 'manual', headers: { accept: 'text/html', ...headers } }),
    /** As the browser sends a form of the website. */
    post: (path: string, body: BodyInit, headers: Record<string, string> = {}) => fetch(`${url}/api/form${path}`, { method: 'POST', body, headers: { origin: url, ...headers } }),
    async stop() {
      website.removeAllListeners('exit').kill()
      cms.closeAllConnections()
      cms.close()
    },
  }
}
