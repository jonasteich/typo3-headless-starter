import { existsSync } from 'node:fs'
import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { fixture, startWebsite } from './website'

let website: Awaited<ReturnType<typeof startWebsite>>
beforeAll(async () => {
  website = await startWebsite()
})
beforeEach(() => website.reset())
afterAll(() => website?.stop())

describe('pages', () => {
  it('shows every content block with all and with only the required fields', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    const html = await (await website.get('/beispiele')).text()

    expect(html).toContain('<h1 tabindex="-1">Beispiele</h1>')
    expect(html).toContain('<p>Text mit <strong>Hervorhebung</strong>.</p>')
    expect(html).toContain('alt="Farbige Flächen als Platzhalter"')
    expect(html).toMatch(/<a href="\/"[^>]*>(<!--.*?-->)?Zur Startseite/)
    const minimal = /<div id="c1">.*?<\/section>/.exec(html)?.[0]
    expect(minimal).toContain('Teaser nur mit Pflichtfeldern')
    expect(minimal).not.toMatch(/<(img|p|a)\b/)
    expect(website.log()).toBe('')
  })

  it('shows every element of the Core', async () => {
    website.answer('/text-und-medien', { body: fixture('text-und-medien') })
    const html = await (await website.get('/text-und-medien')).text()

    for (const text of ['Überschrift', 'Unterzeile', 'Neben einem Bild.', '<li>Zwei</li>', 'Öffnungszeiten', '<td>9 Uhr</td>', 'Beispieldatei', 'Teaser mit allen Feldern']) {
      expect(html).toContain(text)
    }
    expect(html.match(/<h1/g)).toHaveLength(1)
    expect(website.log()).toBe('')
  })

  it.each(fixture('content-types') as string[])('has a component for %s, which editors can choose', (type) => {
    const file = `T3Ce${type.split('_').map(part => part[0]!.toUpperCase() + part.slice(1)).join('')}`
    const module = new URL('../node_modules/@t3headless/nuxt-typo3/dist/runtime/components/', import.meta.url)
    // Directory and file do not have the same name for all of them.
    const found = existsSync(new URL(`../app/components/typo3/${file}.vue`, import.meta.url))
      || existsSync(new URL(`${file}/${file}.vue`, module))
      || existsSync(new URL(`${file}s/${file}.vue`, module))
    expect(found, `${file}.vue`).toBe(true)
  })

  it('writes title, description and addresses for search engines', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    const html = await (await website.get('/beispiele')).text()

    expect(html).toContain('<title>Beispiele – Headless Starter</title>')
    expect(html).toContain('<meta name="description" content="Elemente &amp; &quot;Varianten&quot;">'.replace('&amp;', '&'))
    expect(html).toContain('<link href="https://www.example.com/beispiele" rel="canonical">')
    expect(html).toContain('hreflang="en" href="https://www.example.com/en/examples"')
  })

  it('uses the language of the page', async () => {
    website.answer('/en/examples', { body: fixture('en-examples') })
    const html = await (await website.get('/en/examples')).text()

    expect(html).toMatch(/<html[^>]* lang="en"/)
    expect(html).toContain('aria-label="Main menu"')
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
  })

  it('loads page and navigation once', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    await website.get('/beispiele')

    expect(website.requests.map(({ url }) => url).sort()).toEqual(['/?type=834', '/beispiele'])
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

  it('delivers files, and does not let them run scripts', async () => {
    website.answer('/fileadmin/icon.svg', { type: 'image/svg+xml', body: '<svg/>', headers: { etag: '"1"' } })
    const response = await website.get('/fileadmin/icon.svg')

    expect(await response.text()).toBe('<svg/>')
    expect(response.headers.get('etag')).toBe('"1"')
    expect(response.headers.get('content-security-policy')).toContain('sandbox')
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

  it('contain no address of TYPO3', async () => {
    website.answer('/beispiele', { body: fixture('beispiele') })
    expect(await (await website.get('/beispiele')).text()).not.toMatch(/cms\.example\.com|127\.0\.0\.1/)
  })
})
