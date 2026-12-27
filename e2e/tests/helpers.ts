import AxeBuilder from '@axe-core/playwright';
import { type Browser, expect, type Page, test } from '@playwright/test';

declare global {
  interface Window { useNuxtApp?: () => { isHydrating?: boolean } }
}

export function cmsUrl(): string {
  return test.info().config.metadata.cmsUrl;
}

/** A tab in the backend. As an editor: administrators do not notice missing permissions. */
export async function openBackend(browser: Browser): Promise<Page> {
  const context = await browser.newContext({ storageState: JSON.parse(process.env.EDITOR_SESSION!) });
  return context.newPage();
}

/** Opens a page and waits until it reacts: server rendering shows buttons and fields before they work. */
export async function openPage(page: Page, path: string): Promise<void> {
  await page.goto(path);
  await page.waitForFunction(() => window.useNuxtApp?.().isHydrating === false);
}

/** To call after every action: a focus on nothing sends keyboards and screen readers back to the top. */
export async function expectFocusKept(page: Page): Promise<void> {
  await expect.poll(() => page.evaluate(() => document.activeElement?.tagName), 'The action lost the focus').not.toBe('BODY');
}

/** Accessibility of the page as it is now, for example with error messages. */
export async function findBarriers(page: Page): Promise<string[]> {
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
  return violations.map(({ id, help, nodes }) => `${id} (${help}): ${nodes[0]!.html}`);
}

/** Opens a page and returns what is wrong with it: errors in the browser, accessibility, width. */
export async function findProblems(page: Page, path: string, status = 200): Promise<string[]> {
  const problems: string[] = [];
  page.on('console', message => message.type() === 'error' && problems.push(message.text()));
  page.on('pageerror', error => problems.push(error.message));
  page.on('response', response => response.status() >= 400 && problems.push(`${response.status()} ${response.url()}`));
  await openPage(page, path);
  problems.push(...await findBarriers(page));
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  if (overflow > 0) problems.push(`${overflow}px wider than the screen`);
  // Chromium also logs the expected status of the page itself.
  return status === 200 ? problems : problems.filter(problem => !problem.includes(String(status)));
}

/** Works through a list with a few lanes at once. */
export async function inParallel<Item>(lanes: number, items: Item[], work: (item: Item, lane: number) => Promise<void>): Promise<void> {
  const queue = [...items];
  await Promise.all(Array.from({ length: Math.min(lanes, items.length) }, async (_, lane) => {
    for (let item = queue.shift(); item !== undefined; item = queue.shift()) await work(item, lane);
  }));
}
