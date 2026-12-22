import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

// Add every new page type or element to this list.
const pages = ['/', '/en/', '/beispiele', '/en/examples', '/text-und-medien'];

for (const path of pages) {
  test(`${path} is accessible, fits the screen and causes no errors`, async ({ page }) => {
    const problems: string[] = [];
    page.on('console', (message) => message.type() === 'error' && problems.push(message.text()));
    page.on('response', (response) => response.status() >= 400 && problems.push(`${response.status()} ${response.url()}`));

    const response = await page.goto(path);
    expect(response?.status()).toBe(200);

    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
    expect(violations.map(({ id, nodes }) => `${id}: ${nodes[0].html}`)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
    expect(problems).toEqual([]);
  });
}

test('visitors can switch the language and come back', async ({ page }) => {
  await page.goto('/beispiele');
  await page.getByRole('link', { name: 'English' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Examples');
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
  await page.goto('/text-und-medien');
  await page.waitForFunction(() => window.useNuxtApp?.().isHydrating === false);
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
  const response = await page.goto('/gibt-es-nicht');
  expect(response?.status()).toBe(404);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Seite nicht gefunden');
  await page.getByRole('link', { name: 'Zur Startseite' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Startseite');
});
