import { expect, test } from '@playwright/test';
import { expectFocusKept, findProblems, openPage } from './helpers';

// "links.spec.ts" visits all pages. Here is what visitors do on them.

test('visitors can switch the language and come back', async ({ page }) => {
  await openPage(page, '/beispiele');
  await page.getByRole('link', { name: 'English' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Examples');
  await expect(page.locator('html')).toHaveAttribute('lang', /^en/);
  await expectFocusKept(page);
  await page.getByRole('link', { name: 'Deutsch' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Beispiele');
});

test('images are delivered', async ({ page }) => {
  await page.goto('/beispiele');
  const image = page.getByRole('img', { name: 'Farbige Flächen als Platzhalter' });
  await image.scrollIntoViewIfNeeded();
  await expect(image).toHaveJSProperty('complete', true);
  expect(await image.evaluate((element: HTMLImageElement) => element.naturalWidth)).toBeGreaterThan(0);
});

test('the router opens pages, moves the focus and leaves files to the browser', async ({ page }) => {
  await openPage(page, '/text-und-medien');
  await page.evaluate(() => { (window as { stayed?: boolean }).stayed = true; });

  await page.getByRole('link', { name: 'Seite „Beispiele“' }).click();
  const heading = page.getByRole('heading', { level: 1 });
  await expect(heading).toHaveText('Beispiele');
  await expect(heading).toBeFocused();
  await expect(page).toHaveTitle('Beispiele – Headless Starter');
  await page.goBack();
  await expect(heading).toHaveText('Text & Medien');
  expect(await page.evaluate(() => (window as { stayed?: boolean }).stayed)).toBe(true);

  await page.getByRole('link', { name: 'Datei', exact: true }).click();
  await expect(page).toHaveURL(/\/fileadmin\/user_upload\/example\.png$/);
});

test('a page that leads to a file opens the file', async ({ page }) => {
  await openPage(page, '/text-und-medien');
  // As TYPO3 answers for a page of the type "Link" or a redirect record.
  await page.route('**/api/typo3/beispiele', route => route.fulfill({ json: { redirectUrl: '/fileadmin/user_upload/example.png', statusCode: 307 } }));
  await page.getByRole('link', { name: 'Seite „Beispiele“' }).click();
  await expect(page).toHaveURL(/\/fileadmin\/user_upload\/example\.png$/);
  await page.goBack();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Text & Medien');
});

test('visitors reach the other language, even if its navigation does not load', async ({ page }) => {
  await openPage(page, '/beispiele');
  await page.route('**/api/typo3/en?type=834', route => route.fulfill({ status: 503, json: {} }));
  await page.getByRole('link', { name: 'English' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Examples');
  await expect(page.getByRole('navigation').first()).toContainText('Examples');
});

test('a parameter of the website, such as a filter, does not load the page again', async ({ page }) => {
  await openPage(page, '/beispiele');
  const requests: string[] = [];
  page.on('request', request => request.url().includes('/api/typo3/') && requests.push(request.url()));
  await page.evaluate(() => (window.useNuxtApp!() as unknown as { $router: { push(path: string): Promise<void> } }).$router.push('/beispiele?filter=1'));
  await expect(page).toHaveURL(/\?filter=1$/);
  await page.waitForLoadState('networkidle');
  expect(requests).toEqual([]);
});

test('a video loads after a click and gets the focus', async ({ page }) => {
  await page.route(/youtube/, route => route.fulfill({ contentType: 'text/html', body: '<title>Video</title>' }));
  // The examples have no video, because TYPO3 would need the internet for it.
  await page.route('**/api/typo3/text-und-medien', async (route) => {
    const response = await route.fetch();
    const json = await response.json();
    const media = json.content.colPos0.find(({ type }: { type: string }) => type === 'textmedia').content;
    media.gallery.rows[1].columns[1] = { publicUrl: 'https://www.youtube.com/embed/x', properties: { type: 'video', mimeType: 'video/youtube', title: 'Rundgang', dimensions: { width: 600, height: 400 } } };
    await route.fulfill({ response, json });
  });
  await openPage(page, '/');
  await page.getByRole('navigation').first().getByRole('link', { name: 'Text & Medien' }).click();
  await expect(page.locator('iframe')).toHaveCount(0);
  await page.getByRole('button', { name: 'Video laden' }).click();
  await expect(page.locator('iframe')).toBeFocused();
});

test('visitors find their way out of a missing page', async ({ page }) => {
  expect((await page.request.get('/gibt-es-nicht')).status()).toBe(404);
  expect(await findProblems(page, '/gibt-es-nicht', 404)).toEqual([]);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Seite nicht gefunden');
  await page.getByRole('link', { name: 'Zur Startseite' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Startseite');
});
