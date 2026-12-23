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

test('visitors find their way out of a missing page', async ({ page }) => {
  expect((await page.request.get('/gibt-es-nicht')).status()).toBe(404);
  expect(await findProblems(page, '/gibt-es-nicht', 404)).toEqual([]);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Seite nicht gefunden');
  await page.getByRole('link', { name: 'Zur Startseite' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Startseite');
});
