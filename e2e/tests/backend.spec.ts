import { expect, type FrameLocator, type Locator, type Page, test } from '@playwright/test';
import { cmsUrl, openBackend } from './helpers';

// One after the other: all tests change the same example page.
test.describe.configure({ mode: 'default' });

const PATH = '/beispiele';

let page: Page;
let content: FrameLocator;

test.beforeEach(async ({ browser }) => {
  page = await openBackend(browser);
  content = page.frameLocator('#typo3-contentIframe');
});

async function findPage(title: string): Promise<Locator> {
  await page.goto(`${cmsUrl()}/typo3/module/web/layout`);
  const tree = page.locator('#typo3-pagetree-tree');
  const homepage = tree.locator('[role="treeitem"][aria-level="2"]').first();
  await expect(homepage).toBeVisible();
  if ((await homepage.getAttribute('aria-expanded')) !== 'true') await homepage.locator('.node-toggle').click();
  return tree.getByRole('treeitem', { name: title, exact: true });
}

async function openPageModule(title: string): Promise<void> {
  await (await findPage(title)).click();
  await expect(content.getByRole('heading', { name: title }).first()).toBeVisible();
}

/** Opens an element next to the page, as editors do, and returns the form. */
async function openElement(header: string): Promise<FrameLocator> {
  await openPageModule('Beispiele');
  await content.locator('.t3-page-ce[data-uid]').filter({ hasText: header }).first()
    .locator('typo3-backend-contextual-record-edit-trigger, a[href*="/record/edit"]').first().click();
  const form = page.frameLocator('iframe[src*="/record/edit/contextual"]');
  // The form is ready once a field shows its value, earlier input gets lost.
  await expect(form.locator('input[data-formengine-input-name$="[header]"]')).toHaveValue(header);
  return form;
}

for (const title of ['Beispiele', 'Text & Medien']) {
  test(`the page module shows a preview of every element of "${title}"`, async () => {
    await openPageModule(title);
    const elements = content.locator('.t3-page-ce[data-uid]');
    await expect(elements.first()).toBeVisible();
    for (const element of await elements.all()) {
      await expect(element.locator('.element-preview')).toHaveText(/\S/);
    }
    await expect(content.getByText(/Oops|Whoops|error occurred|invalid value/i)).toHaveCount(0);
  });

  // Otherwise the form chooses another type, and saving any change turns the element into that.
  test(`editors can open every element of "${title}" without changing its type`, async () => {
    await openPageModule(title);
    await expect(content.locator('.t3-page-ce[data-uid]').first()).toBeVisible();
    const types = await content.locator('.t3-page-ce[data-uid]').evaluateAll(elements =>
      Object.fromEntries(elements.map(({ dataset }) => [`data[tt_content][${dataset.uid}][CType]`, dataset.ctype])));
    const uids = await content.locator('.t3-page-ce[data-uid]').evaluateAll(elements => elements.map(({ dataset }) => dataset.uid));
    await page.goto(`${cmsUrl()}/typo3/record/edit?edit[tt_content][${uids.join()}]=edit`);
    await expect(content.locator('[name$="[CType]"]')).toHaveCount(uids.length);
    expect(await content.locator('[name$="[CType]"]').evaluateAll(fields =>
      Object.fromEntries((fields as HTMLInputElement[]).map(({ name, value }) => [name, value])))).toEqual(types);
  });
}

test('an editor can open every field of an element', async () => {
  const form = await openElement('Teaser mit allen Feldern');
  for (const field of ['image', 'link', 'link_text']) {
    await expect(form.locator(`[data-local-field="starter_teaser_${field}"], [name*="[starter_teaser_${field}]"], [data-formengine-input-name*="[starter_teaser_${field}]"]`).first()).toBeAttached();
  }
});

test('visitors see a change without anyone clearing the cache', async ({ request }) => {
  const change = async (text: string): Promise<string> => {
    // Fills the page cache with the old text.
    await request.get(PATH);
    const form = await openElement('Teaser mit allen Feldern');
    const field = form.locator('input[data-formengine-input-name$="[starter_teaser_link_text]"]');
    const before = await field.inputValue();
    await field.fill(text);
    await field.blur();
    await form.getByRole('button', { name: 'Speichern' }).click();
    await expect.poll(async () => (await request.get(PATH)).text()).toContain(text);
    return before;
  };
  const text = `Changed at ${Date.now()}`;
  const before = await change(text);
  await change(before);
  expect(await (await request.get(PATH)).text()).not.toContain(text);
});

test('only editors see a hidden page, in the preview of the backend as well', async ({ request }) => {
  const choose = async (action: string) => {
    await (await findPage('Beispiele')).click({ button: 'right' });
    await page.getByRole('menuitem', { name: action, exact: true }).click();
  };
  const uid = await (await findPage('Beispiele')).getAttribute('data-id');
  await choose('Deaktivieren');
  try {
    // Without the login of the editor.
    await expect.poll(async () => (await request.get(PATH)).status()).toBe(404);

    await page.goto(`${cmsUrl()}/typo3/module/page-preview?id=${uid}`);
    const website = content.frameLocator('iframe');
    await expect(website.getByRole('status').filter({ hasText: 'Vorschau' })).toBeVisible();
    await expect(website.getByRole('heading', { level: 1 })).toHaveText('Beispiele');
  } finally {
    await choose('Aktivieren');
  }
  await expect.poll(async () => (await request.get(PATH)).status()).toBe(200);
});
