import { type APIRequestContext, devices, expect, type Page, test } from '@playwright/test';
import { cmsUrl, findProblems, inParallel } from './helpers';

// More addresses than this usually means that links lead to ever new addresses, for example filters. Raise it for a large website.
const LIMIT = 1000;

// What only shows up in a page if something went wrong.
const LEFTOVERS = [/\[Translate to/, /\bundefined\b/, /\bNaN\b/, /Invalid Date/, /\[object/, /t3:\/\//, /LLL:/, /Oops, an error/];

interface Visit { lang: string, h1: number, links: { url: string, hreflang: string | null }[], images: string[], findings: string[] }

/** Reads a page in the browser without opening it: that is much faster, and exact. */
function read(parser: Page, html: string, url: string, forbidden: string[]): Promise<Visit> {
  return parser.evaluate(([html, url, forbidden]) => {
    const page = new DOMParser().parseFromString(html, 'text/html');
    page.querySelectorAll('script, style').forEach(element => element.remove());
    const source = page.documentElement.outerHTML;
    const findings = forbidden.map(pattern => new RegExp(pattern).exec(source))
      .filter(match => match !== null)
      .map(({ 0: text, index }) => `contains "${text}": …${source.slice(Math.max(0, index - 60), index + 60)}…`);
    const resolve = (link: string) => URL.parse(link, url)?.href.replace(/#.*/, '') ?? '';
    return {
      lang: page.documentElement.lang,
      h1: page.querySelectorAll('h1').length,
      links: [...page.querySelectorAll('a[href]')].map(link => ({ url: resolve(link.getAttribute('href')!), hreflang: link.getAttribute('hreflang') })),
      images: [...page.querySelectorAll('img[src]')].map(image => resolve(image.getAttribute('src')!)),
      findings,
    };
  }, [html, url, forbidden] as const);
}

/** Follows every link, starting with the homepage and the sitemaps in robots.txt. The language menu leads to the other languages. */
async function crawl(request: APIRequestContext, parser: Page, origin: string): Promise<{ pages: string[], problems: string[] }> {
  const pages: string[] = [];
  const problems: string[] = [];
  const robots = await (await request.get('/robots.txt')).text();
  const sitemaps = [...robots.matchAll(/^Sitemap:\s*(\S+)/gim)].map(([, url]) => url!);
  if (sitemaps.length === 0) problems.push('/robots.txt names no sitemap');
  // Each address with the page that links to it.
  const seen = new Map([`${origin}/`, ...sitemaps].map(url => [url, 'the start of the crawl']));
  const forbidden = [...LEFTOVERS.map(({ source }) => source), new URL(cmsUrl()).host.replaceAll('.', '\\.')];
  const translations: { url: string, hreflang: string, from: string }[] = [];
  const languages = new Map<string, string>();
  const redirects = new Map<string, string>();

  let next = [...seen.keys()];
  while (next.length > 0) {
    const found: string[] = [];
    const add = (url: string, from: string) => {
      if (!url.startsWith(`${origin}/`) || seen.has(url)) return;
      seen.set(url, from);
      found.push(url);
    };
    await inParallel(6, next, async (url) => {
      const path = url.slice(origin.length);
      // Files can be large.
      const isFile = /\.(?!xml)\w{2,5}$/.test(new URL(url).pathname);
      const response = await request.fetch(url, { method: isFile ? 'HEAD' : 'GET', maxRedirects: 0 });
      const { location, 'content-type': type = '' } = response.headers();
      if (location) {
        const target = new URL(location, url).href;
        redirects.set(url, target);
        add(target, path);
      } else if (response.status() !== 200) {
        problems.push(`${path} answers ${response.status()}, linked from ${seen.get(url)}`);
      } else if (type.includes('xml')) {
        for (const [, address] of (await response.text()).matchAll(/<loc>\s*([^<\s]+)/g)) {
          const target = address!.replaceAll('&amp;', '&');
          if (target.startsWith(`${origin}/`)) add(target, path);
          else problems.push(`${path} contains an address outside the website: ${target}`);
        }
      } else if (type.includes('html')) {
        const { lang, h1, links, images, findings } = await read(parser, await response.text(), url, forbidden);
        pages.push(path);
        languages.set(url, lang);
        problems.push(...findings.map(finding => `${path} ${finding}`));
        if (h1 !== 1) problems.push(`${path} has ${h1} h1`);
        links.forEach(link => add(link.url, path));
        images.forEach(image => add(image, path));
        for (const { url, hreflang } of links) if (hreflang) translations.push({ url, hreflang, from: path });
      } else if (type.includes('json')) {
        problems.push(`${path} shows data instead of a page, linked from ${seen.get(url)}`);
      }
    });
    if (seen.size > LIMIT) {
      problems.push(`Stopped after ${LIMIT} addresses, see LIMIT. The last ones: ${found.slice(-3).join(' ')}`);
      break;
    }
    next = found;
  }

  for (const { url, hreflang, from } of translations) {
    if (redirects.has(url)) problems.push(`${from}: the link to "${hreflang}" is redirected to ${redirects.get(url)}`);
    else if (languages.has(url) && !languages.get(url)!.startsWith(hreflang)) problems.push(`${from}: the link to "${hreflang}" leads to a page in "${languages.get(url)}"`);
  }
  return { pages: pages.sort(), problems };
}

/** A few pages that together show every layout and every kind of element in every language. */
async function choosePages(request: APIRequestContext, pages: string[]): Promise<string[]> {
  const kinds = new Map<string, Set<string>>();
  await inParallel(6, pages, async (path) => {
    const { appearance, content, i18n } = await (await request.get(`/api/typo3${path}`)).json();
    const language = i18n?.find(({ active }: { active: number }) => active)?.languageId;
    const elements: { type: string, content?: object }[] = Object.values(content ?? {}).flat() as [];
    // The names of the fields as well: the list and the detail page of a plugin have the same type.
    kinds.set(path, new Set([appearance?.backendLayout, ...elements.map(({ type, content }) => `${type} ${Object.keys(content ?? {})}`)].map(kind => `${language} ${kind}`)));
  });
  const chosen: string[] = [];
  const missing = new Set([...kinds.values()].flatMap(set => [...set]));
  const count = (path: string) => [...kinds.get(path)!].filter(kind => missing.has(kind)).length;
  while (missing.size > 0) {
    const best = [...kinds.keys()].reduce((a, b) => count(b) > count(a) ? b : a);
    chosen.push(best);
    kinds.get(best)!.forEach(kind => missing.delete(kind));
  }
  return chosen;
}

test('every link works, and every page is complete, accessible and fits the screen', async ({ browser, page, request, baseURL }) => {
  test.setTimeout(180_000);
  const { pages, problems } = await test.step('follow every link', () => crawl(request, page, new URL(baseURL!).origin));
  expect.soft(problems.sort()).toEqual([]);

  const chosen = await choosePages(request, pages);
  await test.step(`open ${chosen.length} of ${pages.length} pages in the browser`, async () => {
    const visits = chosen.flatMap(path => ['Desktop Chrome', 'Pixel 7'].map(device => ({ path, device })));
    const found: string[] = [];
    await inParallel(3, visits, async ({ path, device }) => {
      const context = await browser.newContext(devices[device]);
      found.push(...(await findProblems(await context.newPage(), path)).map(problem => `${path} (${device}) ${problem}`));
      await context.close();
    });
    expect(found.sort()).toEqual([]);
  });
});
