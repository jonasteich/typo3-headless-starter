import { expect, type FrameLocator, type Locator, type Page, test } from '@playwright/test';

// As a real editor: administrators do not notice missing permissions.
test.describe.configure({ mode: 'serial' });

const cms = process.env.CMS_URL ?? 'https://cms.headless-starter.ddev.site';

let page: Page;
let content: FrameLocator;

test.beforeAll(async ({ browser }) => {
  const password = process.env.LOCAL_PASSWORD;
  if (!password) throw new Error('Set LOCAL_PASSWORD, locally: LOCAL_PASSWORD="$(ddev local-password)"');
  page = await browser.newPage({ viewport: { width: 1500, height: 1000 } });
  content = page.frameLocator('#typo3-contentIframe');
  await page.goto(`${cms}/typo3/`);
  await page.locator('#t3-username').fill('editor');
  await page.locator('#t3-password').fill(password);
  await page.locator('#t3-login-submit').click();
  await expect(page.locator('.scaffold')).toBeVisible();
});

test.afterAll(async () => page.close());

async function findExamplePage(): Promise<Locator> {
  await page.goto(`${cms}/typo3/module/web/layout?id=1`);
  const tree = page.locator('#typo3-pagetree-tree');
  const homepage = tree.getByRole('treeitem', { name: 'Startseite' });
  await expect(homepage).toBeVisible();
  if ((await homepage.getAttribute('aria-expanded')) !== 'true') await homepage.locator('.node-toggle').click();
  return tree.getByRole('treeitem', { name: 'Beispiele' });
}

async function openExamplePage(): Promise<void> {
  await (await findExamplePage()).click();
  await expect(content.getByRole('heading', { name: 'Beispiele' }).first()).toBeVisible();
}

test('the page module shows a preview of every element', async () => {
  await openExamplePage();
  await expect(content.locator('.t3-page-ce[data-uid]').first()).toBeVisible();
  await expect(content.getByText('Teaser nur mit Pflichtfeldern').first()).toBeVisible();
  await expect(content.getByText('→ Zur Startseite').first()).toBeVisible();
  await expect(content.getByText(/Oops|Whoops|error occurred|invalid value/i)).toHaveCount(0);
});

test('an editor can open every field of an element', async () => {
  await openExamplePage();
  await content.locator('.t3-page-ce[data-uid]').filter({ hasText: 'Teaser mit allen Feldern' }).first()
    .locator('typo3-backend-contextual-record-edit-trigger, a[href*="/record/edit"]').first().click();
  const form = page.frameLocator('iframe[src*="/record/edit/contextual"]');
  await expect(form.locator('input[data-formengine-input-name$="[header]"]')).toHaveValue('Teaser mit allen Feldern');
  for (const field of ['image', 'link', 'link_text']) {
    await expect(form.locator(`[data-local-field="starter_teaser_${field}"], [name*="[starter_teaser_${field}]"], [data-formengine-input-name*="[starter_teaser_${field}]"]`).first()).toBeAttached();
  }
});

test('visitors see a change without anyone clearing the cache', async ({ request }) => {
  const label = content.locator('.t3-page-ce[data-uid]').filter({ hasText: 'Teaser mit allen Feldern' }).first();
  const form = page.frameLocator('iframe[src*="/record/edit/contextual"]');
  const linkText = form.locator('input[data-formengine-input-name$="[starter_teaser_link_text]"]');
  for (const [before, after] of [['Zur Startseite', 'Hier geht es zurück'], ['Hier geht es zurück', 'Zur Startseite']]) {
    // Fills the page cache with the old text.
    await request.get('/beispiele');
    await openExamplePage();
    await label.locator('typo3-backend-contextual-record-edit-trigger, a[href*="/record/edit"]').first().click();
    // The form is ready once the field shows its value, earlier input gets lost.
    await expect(linkText).toHaveValue(before);
    await linkText.fill(after);
    await linkText.blur();
    await form.getByRole('button', { name: 'Speichern' }).click();
    await expect.poll(async () => (await request.get('/beispiele')).text()).toContain(after);
  }
});

test('only editors see a hidden page, in the preview of the backend as well', async ({ request }) => {
  const choose = async (action: string) => {
    await (await findExamplePage()).click({ button: 'right' });
    await page.getByRole('menuitem', { name: action, exact: true }).click();
  };
  await choose('Deaktivieren');
  try {
    // Without the login of the editor.
    await expect.poll(async () => (await request.get('/beispiele')).status()).toBe(404);

    await page.goto(`${cms}/typo3/module/page-preview?id=3`);
    const website = content.frameLocator('iframe');
    await expect(website.getByRole('status').filter({ hasText: 'Vorschau' })).toBeVisible();
    await expect(website.getByRole('heading', { level: 1 })).toHaveText('Beispiele');
  } finally {
    await choose('Aktivieren');
  }
  await expect.poll(async () => (await request.get('/beispiele')).status()).toBe(200);
});
