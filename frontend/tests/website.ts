import { spawn } from 'node:child_process'
import { once } from 'node:events'
import { readFileSync } from 'node:fs'
import { createServer, type IncomingMessage, type ServerResponse } from 'node:http'
import type { AddressInfo } from 'node:net'
import { fileURLToPath } from 'node:url'

export interface CmsAnswer {
  status?: number
  type?: string
  headers?: Record<string, string>
  body: unknown
}

/** An answer TYPO3 really gave, written by ContractTest.php. A new copy each time, so tests can change it. */
export function fixture(name: string) {
  return JSON.parse(readFileSync(new URL(`fixtures/${name}.json`, import.meta.url), 'utf8'))
}

/** The website as built, together with a server that answers like TYPO3. */
export async function startWebsite() {
  const answers = new Map<string, CmsAnswer>()
  const requests: { url: string, headers: IncomingMessage['headers'] }[] = []

  const cms = createServer((request: IncomingMessage, response: ServerResponse) => {
    requests.push({ url: request.url!, headers: request.headers })
    const { status = 200, type = 'application/json; charset=utf-8', headers, body } = answers.get(request.url!) ?? { status: 404, body: fixture('not-found') }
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
    reset() {
      answers.clear()
      requests.length = 0
      log = ''
      answers.set('/?type=834', { body: fixture('initial-data') })
      answers.set('/en?type=834', { body: fixture('en-initial-data') })
      answers.set('/en/?type=834', { body: fixture('en-initial-data') })
    },
    answer: (path: string, answer: CmsAnswer) => answers.set(path, answer),
    get: (path: string, headers: Record<string, string> = {}) => fetch(url + path, { redirect: 'manual', headers: { accept: 'text/html', ...headers } }),
    async stop() {
      website.removeAllListeners('exit').kill()
      cms.closeAllConnections()
      cms.close()
    },
  }
}
