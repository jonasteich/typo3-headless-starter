import { mkdirSync } from 'node:fs';
import { chromium, devices } from '@playwright/test';

// "ddev screenshot /beispiele": the whole page on desktop and phone, to look at. Not a test.

const { BASE_URL = 'https://headless-starter.ddev.site', CHROMIUM_PATH } = process.env;
const [path = '/', selector] = process.argv.slice(2);
const directory = 'results/screenshots';
mkdirSync(directory, { recursive: true });

const browser = await chromium.launch({ executablePath: CHROMIUM_PATH });
for (const [name, device] of Object.entries({ desktop: { viewport: { width: 1280, height: 800 } }, phone: devices['Pixel 7'] })) {
  const context = await browser.newContext({ ...device, baseURL: BASE_URL, ignoreHTTPSErrors: true, locale: 'de-DE' });
  const page = await context.newPage();
  const response = await page.goto(path, { waitUntil: 'networkidle' });
  // Images further down load only when they come near the screen.
  await page.evaluate(() => Promise.all([...document.images].map((image) => {
    image.loading = 'eager';
    return image.decode().catch(() => {});
  })));
  const file = `${directory}/${path.replace(/\W+/g, '-').replace(/^-|-$/g, '') || 'home'}-${name}.png`;
  await (selector ? page.locator(selector).first().screenshot({ path: file }) : page.screenshot({ path: file, fullPage: true }));
  console.log(`${response?.status()} e2e/${file}`);
  await context.close();
}
await browser.close();
