import { readdirSync } from 'node:fs'
import { setTimeout } from 'node:timers/promises'
import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { collectTexts, fixture, startWebsite, toText } from './website'

let website: Awaited<ReturnType<typeof startWebsite>>
beforeAll(async () => {
  website = await startWebsite()
})
beforeEach(() => website.reset())
afterAll(() => website?.stop())

const pages = readdirSync(new URL('fixtures', import.meta.url)).map(file => file.replace('.json', '')).filter(name => fixture(name).slug)

describe('pages', () => {
  // New fixtures are part of this without any change here.
  it.each(pages)('shows everything in the answer %s', async (name) => {
    const page = fixture(name)
    website.answer(page.slug, { body: page })
    const response = await website.get(page.slug)
    const html = await response.text()

    expect(response.status).toBe(200)
    expect(website.log()).toBe('')
    expect(html.match(/<h1[\s>]/g), 'headings of the first level').toHaveLength(1)
    // Values no template expected: objects, lists, missing or invalid ones.
    const text = toText(html)
    expect(text).not.toMatch(/\[object|\bundefined\b|\bNaN\b|Invalid Date|\[ ?"|\{ ?"/)
    const attributes = toText(html, true)
    expect(collectTexts(page.content).filter(expected => !text.includes(expected) && !attributes.includes(expected)), 'texts of the answer that are missing on the page').toEqual([])
  })

  it('shows no empty markup for a content block with only the required fields', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    const html = await (await website.get('/beispiele')).text()

    const minimal = /<div id="c1".*?<\/section>/.exec(html)?.[0]
    expect(minimal).toContain('Teaser nur mit Pflichtfeldern')
    expect(minimal).not.toMatch(/<(img|p|a)\b/)
  })

  // The fixture lists the languages of TYPO3. A language nobody added here would show German texts without an error.
  it('knows every language of TYPO3', async () => {
    const languages = fixture('initial-data').i18n as { link: string, twoLetterIsoCode: string }[]
    const robots = await (await website.get('/robots.txt')).text()
    const texts = await Promise.all(languages.map(async ({ link, twoLetterIsoCode }) => {
      const html = await (await website.get(`${link}does-not-exist`)).text()
      expect(/<html[^>]* lang="(\w+)/.exec(html)?.[1], 'nuxt.config.ts').toBe(twoLetterIsoCode)
      expect(robots, 'robots.txt.get.ts').toContain(`${link}sitemap.xml\n`)
      return /<h1[^>]*>(.*?)<\/h1>/s.exec(html)?.[1]
    }))
    expect(new Set(texts).size, 'different texts in useLabels.ts').toBe(languages.length)
  })

  it('has a component for every element editors can choose', async () => {
    const page = fixture('beispiele')
    page.content.colPos0 = (fixture('content-types') as string[]).map((type, index) => ({ id: index + 1, type, content: {} }))
    website.answer('/beispiele', { body: page })
    await website.get('/beispiele')

    expect(website.log()).not.toContain('does not exist')
  })

  it('shows every field the form editor offers', async () => {
    const page = fixture('formularfelder')
    website.answer(page.slug, { body: page })
    const html = await (await website.get(page.slug)).text()

    type Field = { type: string, name: string, fields: Field[] }
    const flatten = (fields: Field[]): Field[] => fields.flatMap(field => [field, ...flatten(field.fields)])
    const { fields, hidden } = page.content.colPos0[0].content.form
    const shown = flatten(fields)
    expect([...new Set([...shown.map(({ type }) => type), hidden.length ? 'Hidden' : ''])].sort(), 'add new types to ExampleForms.php and FormField.vue').toEqual(fixture('form-fields'))
    const inputs = [...html.matchAll(/<(?:input|select|textarea)[^>]* name="([^"]*?)(?:\[\])?"/g)].map(([, name]) => name)
    expect(shown.filter(({ type, name }) => !['StaticText', 'Fieldset'].includes(type) && !inputs.includes(name))).toEqual([])
    // Otherwise the browser would send another value than the one it shows.
    expect(html).toMatch(/type="radio"[^>]*value="b"[^>]* checked|checked[^>]*type="radio"[^>]*value="b"/)
  })

  it('writes title, description and addresses for search engines', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    const html = await (await website.get('/beispiele')).text()

    expect(html).toContain('<title>Beispiele – Headless Starter</title>')
    expect(html).toContain('<meta name="description" content="Elemente & &quot;Varianten&quot;">')
    expect(html).toContain('<link href="https://www.example.com/beispiele" rel="canonical">')
    expect(html).toContain('hreflang="en" href="https://www.example.com/en/examples"')
  })

  // The policy must not allow a script just because its text is in a description.
  it('allows no scripts from texts of editors', async () => {
    const page = fixture('beispiele')
    const text = '&lt;script &gt;&lt;script src=/fileadmin/evil.js&gt;&lt;/script&gt;'
    page.seo.meta = page.seo.meta.map((meta: { name?: string }) => meta.name === 'description' ? { ...meta, content: text } : meta)
    website.answer('/beispiele', { body: page })
    const html = await (await website.get('/beispiele')).text()

    expect(html).toContain('content="<script ><script src=/fileadmin/evil.js></script>"')
    const scripts = html.replace(/<meta (?:"[^"]*"|[^">])*>/g, '').match(/<script\b[^>]*>/g)!
    expect(scripts.length).toBeGreaterThan(1)
    expect(scripts.filter(tag => !tag.includes(' nonce="'))).toEqual([])
  })

  it('uses the language of the page', async () => {
    website.answer('/en/examples', { body: fixture('en-examples') })
    const html = await (await website.get('/en/examples')).text()

    expect(html).toMatch(/<html[^>]* lang="en"/)
    expect(html).toContain('aria-label="Main menu"')
  })

  it('does not link languages without a translation', async () => {
    const page = fixture('beispiele')
    page.i18n[1].available = 0
    website.answer('/beispiele', { body: page })
    const html = await (await website.get('/beispiele')).text()

    expect(html).not.toContain('aria-label="Sprache"')
    expect(html).not.toContain('>English<')
  })

  it('marks hidden pages, which only editors receive', async () => {
    website.answer('/beispiele', { body: { ...fixture('beispiele'), hidden: true } })
    const html = await (await website.get('/beispiele', { cookie: 'be_typo_user=session' })).text()

    expect(html).toContain('Vorschau: Diese Seite ist versteckt')
    expect(website.requests.every(({ headers }) => headers.cookie === 'be_typo_user=session')).toBe(true)
  })
})

describe('failures', () => {
  it('leaves out an element that fails or is unknown, and logs it', async () => {
    const page = fixture('beispiele')
    const [minimal, full] = page.content.colPos0
    page.content.colPos0 = [
      // Not even an object where the template reads a property of one.
      { ...full, id: 11, type: 'table', content: { bodytext: 5 } },
      { ...full, id: 12, type: 'shortcut', content: { shortcut: [{ ...full, id: 13, type: 'textmedia', content: {} }, { ...minimal, id: 14 }] } },
      { ...full, id: 15, type: 'starter_unknown' },
      full,
    ]
    website.answer('/beispiele', { body: page })
    const response = await website.get('/beispiele')
    const html = await response.text()

    expect(response.status).toBe(200)
    expect(html).toContain('Teaser mit allen Feldern')
    // Next to the failing element inside of another one.
    expect(html).toContain('Teaser nur mit Pflichtfeldern')
    expect(website.log()).toContain('table (uid 11)')
    expect(website.log()).toContain('textmedia (uid 13)')
    expect(website.log()).toContain('starter_unknown (uid 15) is not displayed: T3CeStarterUnknown does not exist')
  })

  it.each([['/gibt-es-nicht', 'Seite nicht gefunden', '"/"'], ['/en/missing', 'Page not found', '"/en"']])('answers %s with 404 in its language, with navigation', async (path, title, home) => {
    const response = await website.get(path)
    const html = await response.text()

    expect(response.status).toBe(404)
    expect(html).toContain(`<h1 tabindex="-1">${title}</h1>`)
    expect(html).toContain(`href=${home}`)
    expect(html).toContain('<nav')
  })

  it('answers with an error page if TYPO3 fails', async () => {
    for (const path of ['/?type=834', '/']) website.answer(path, { status: 500, type: 'text/html', body: 'Oops, internal details' })
    const response = await website.get('/')
    const html = await response.text()

    expect(response.status).toBe(502)
    expect(html).toContain('Es ist ein Fehler aufgetreten')
    expect(html).not.toContain('internal details')
  })
})

describe('requests to TYPO3', () => {
  it('follows redirects as a redirect of the website', async () => {
    website.answer('/alt', { body: { redirectUrl: '/beispiele', statusCode: 301 } })
    const response = await website.get('/alt')

    expect(response.status).toBe(301)
    expect(response.headers.get('location')).toBe('/beispiele')
    expect(response.headers.get('cache-control')).toBe('private, no-cache')
  })

  it('loads page and navigation once', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    await website.get('/beispiele')

    expect(website.requests.map(({ url }) => url).sort()).toEqual(['/?type=834', '/beispiele'])
  })

  it('asks for page and navigation at the same time', async () => {
    website.answer('/?type=834', { body: fixture('initial-data'), after: '/beispiele' })
    website.answer('/beispiele', { body: fixture('beispiele') })

    expect((await website.get('/beispiele')).status).toBe(200)
  })

  it('asks once if TYPO3 does not answer', async () => {
    for (const path of ['/?type=834', '/beispiele']) website.answer(path, {})
    const response = await website.get('/beispiele')

    expect(response.status).toBe(503)
    expect(await response.text()).toContain('Es ist ein Fehler aufgetreten')
    expect(website.requests.map(({ url }) => url).sort()).toEqual(['/?type=834', '/beispiele'])

    website.requests.length = 0
    website.answer('/fileadmin/plan.pdf', {})
    expect((await website.get('/fileadmin/plan.pdf')).status).toBe(503)
    expect(website.requests).toHaveLength(1)
  })

  it('removes parameters TYPO3 does not know and keeps those of plugins', async () => {
    website.answer('/beispiele?tx_news%5Bpage%5D=2&cHash=abc', { body: fixture('beispiele') })
    const response = await website.get('/beispiele?utm_source=mail&tx_news[page]=2&cHash=abc&id=5')

    expect(response.status).toBe(200)
    expect(website.requests.map(({ url }) => url).sort()).toEqual(['/?type=834', '/beispiele?tx_news%5Bpage%5D=2&cHash=abc'])
  })

  it.each([
    '/typo3/',
    '/TYPO3/login',
    '/%74ypo3/',
    '/fileadmin/../typo3/',
    '/fileadmin/%2e%2e/typo3/',
    '/fileadmin/..%2ftypo3/',
    '/index.php/typo3',
    '//other.example.com/',
    '/\\other.example.com/',
    '/?__typo3_install',
  ])('does not pass on %s', async (path) => {
    website.answer('/', { body: fixture('beispiele') })
    for (const prefix of ['', '/api/typo3']) await website.get(prefix + path).catch(() => null)

    for (const { url } of website.requests) expect(url).toMatch(/^\/(en\/?)?(\?type=834)?$/)
  })

  it('answers with JSON only below its own path', async () => {
    const response = await website.get('/api/typo3-tips')

    expect(response.headers.get('content-type')).toContain('text/html')
    expect(website.requests.map(({ url }) => url)).toContain('/api/typo3-tips')
  })

  it('delivers files, and does not let them run scripts', async () => {
    website.answer('/fileadmin/icon.svg', { type: 'image/svg+xml', body: '<svg/>', headers: { etag: '"1"' } })
    const response = await website.get('/fileadmin/icon.svg')

    expect(await response.text()).toBe('<svg/>')
    expect(response.headers.get('etag')).toBe('"1"')
    expect(response.headers.get('content-security-policy')).toContain('sandbox')
  })

  it('sends a file only as fast as the visitor reads it', async () => {
    website.answer('/fileadmin/film.mp4', { type: 'video/mp4', stream: 256 })
    const response = await website.get('/fileadmin/film.mp4')
    const reader = response.body!.getReader()
    await reader.read()
    await setTimeout(1500)

    // The rest waits in TYPO3 and not in the memory of the website, which a few slow visitors would fill.
    expect(website.streamed(), 'megabytes TYPO3 has sent').toBeLessThan(64)
    await reader.cancel()
    await expect.poll(() => website.aborted(), 'TYPO3 stops when the visitor leaves').toBe(true)
  })

  it('continues a download only if the file is still the same', async () => {
    website.answer('/fileadmin/plan.pdf', { type: 'application/pdf', body: 'plan' })
    await (await website.get('/fileadmin/plan.pdf', { 'range': 'bytes=2-', 'if-range': '"1"' })).text()

    expect(website.requests[0]!.headers).toMatchObject({ 'range': 'bytes=2-', 'if-range': '"1"' })
  })

  // The web server of TYPO3 closes idle connections whenever it likes. A request at that moment would end as 503.
  it('does not reuse a connection to TYPO3', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    await (await website.get('/beispiele')).text()

    expect(website.requests.map(({ headers }) => headers.connection)).toEqual(['close', 'close'])
  })

  const toLogin = { redirectUrl: '/anmelden', statusCode: 303 }
  it.each([
    ['JSON', { body: toLogin }, '/anmelden', 303],
    ['JSON with the address of TYPO3', { body: { ...toLogin, redirectUrl: 'https://cms.example.com/anmelden?a=1' } }, '/anmelden?a=1', 303],
    ['a header', { status: 307, headers: { location: 'https://cms.example.com/neu.pdf' }, body: '' }, '/neu.pdf', 307],
  ])('redirects from a file, which TYPO3 tells with %s', async (_, answer, location, status) => {
    website.answer('/fileadmin/rechnung.pdf', answer)
    const response = await website.get('/fileadmin/rechnung.pdf')

    expect(response.status).toBe(status)
    expect(response.headers.get('location')).toBe(location)
  })

  it.each(['https://other.example.com/', '//other.example.com/', 'https://cms.example.com//other.example.com/', '/\\other.example.com/', 'javascript:alert(1)'])('does not redirect from a file to %s', async (redirectUrl) => {
    website.answer('/fileadmin/rechnung.pdf', { body: { redirectUrl, statusCode: 303 } })
    const { headers } = await website.get('/fileadmin/rechnung.pdf')

    expect(headers.get('location') ?? '/').toMatch(/^\/(?!\/)/)
  })
})

describe('forms', () => {
  const path = '/kontakt?tx_form_formframework%5Baction%5D=perform&cHash=abc'
  const cookies = ['typo3nonce_abc=1; Path=/; HttpOnly', 'fe_typo_user=2; Path=/; HttpOnly']

  // Without them, TYPO3 rejects the login in every browser, but not with curl against TYPO3 itself.
  it.each(['', '/api/typo3'])('receive the cookies for their token with the page %s', async (prefix) => {
    website.answer('/kontakt', { body: fixture('beispiele'), headers: { 'set-cookie': cookies } })
    const response = await website.get(`${prefix}/kontakt`)

    expect(response.headers.getSetCookie()).toEqual(cookies)
  })

  it('reach TYPO3 with files and cookies, and the answer comes back with its cookies', async () => {
    website.answer(path, { body: fixture('beispiele'), headers: { 'set-cookie': cookies } })
    const form = new FormData()
    form.set('tx_form_formframework[contact][message]', 'Grüße')
    form.set('file', new File(['content'], 'plan.pdf', { type: 'application/pdf' }))
    const response = await website.post(path, form, { cookie: 'typo3nonce_abc=1' })

    expect(await response.json()).toMatchObject({ title: 'Beispiele' })
    expect(response.headers.getSetCookie()).toEqual(cookies)
    const [request] = website.requests
    expect(request).toMatchObject({ url: path, method: 'POST', headers: { cookie: 'typo3nonce_abc=1' } })
    expect(request!.headers['x-forwarded-for']).toBeTruthy()
    expect(request!.body).toMatch(/name="tx_form_formframework\[contact\]\[message\]"\s+Grüße/)
    expect(request!.body).toMatch(/filename="plan.pdf"[^]*content/)
  })

  it.each([
    ['a header', { status: 303, headers: { location: 'https://cms.example.com/danke' }, body: '' }],
    ['JSON', { body: { redirectUrl: 'https://cms.example.com/danke', statusCode: 303 } }],
  ])('come back with the path of a redirect, which TYPO3 tells with %s', async (_, answer) => {
    website.answer(path, answer)
    expect(await (await website.post(path, new FormData())).json()).toEqual({ redirectUrl: '/danke', statusCode: 303 })
  })

  it.each([
    ['from another website', new FormData(), { origin: 'https://other.example.com' }, 403],
    ['from an unknown website', new FormData(), { origin: 'null' }, 403],
    ['in another format', '{}', { 'content-type': 'application/json' }, 415],
    ['that is too large', 'a'.repeat(17 * 1024 * 1024), { 'content-type': 'application/x-www-form-urlencoded' }, 413],
  ])('are refused %s', async (_, body, headers, status) => {
    website.answer(path, { body: fixture('beispiele') })

    expect((await website.post(path, body, headers)).status).toBe(status)
    expect(website.requests).toEqual([])
  })
})

describe('answers to visitors', () => {
  it('may not be kept by proxies, and may be framed only by the backend', async () => {
    website.answer('/beispiele', { body: fixture('beispiele'), headers: { 'cache-control': 'max-age=31536000' } })
    for (const path of ['/beispiele', '/api/typo3/beispiele']) {
      expect((await website.get(path)).headers.get('cache-control')).toBe('private, no-cache')
    }
    const policy = (await website.get('/beispiele')).headers.get('content-security-policy')
    expect(policy).toContain("frame-ancestors 'self' https://cms.example.com;")
  })

  it.each(['fe_typo_user=1', 'be_typo_user=1'])('do not come back with the back button after the logout (%s)', async (cookie) => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    website.answer('/fileadmin/rechnung.pdf', { type: 'application/pdf', body: 'PDF', headers: { 'cache-control': 'max-age=3600' } })
    for (const path of ['/beispiele', '/api/typo3/beispiele', '/fileadmin/rechnung.pdf']) {
      expect((await website.get(path, { cookie })).headers.get('cache-control')).toBe('private, no-store')
    }
  })

  it('contain no address of TYPO3', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    expect(await (await website.get('/beispiele')).text()).not.toMatch(/cms\.example\.com|127\.0\.0\.1/)
  })
})
