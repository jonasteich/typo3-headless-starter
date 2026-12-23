import { expect, type FrameLocator, type Page, test } from '@playwright/test';
import { cmsUrl, inParallel, openBackend } from './helpers';

const TITLE = 'E2E every element';
const MARKER = 'E2E end of the page';
const LANES = 3;

const content = (page: Page): FrameLocator => page.frameLocator('#typo3-contentIframe');

/** What the backend itself uses for its own requests, including the token. */
async function callBackend(page: Page, route: string, parameters: string): Promise<string> {
  return page.evaluate(async ([route, parameters]) => {
    const { ajaxUrls } = (window as unknown as { TYPO3: { settings: { ajaxUrls: Record<string, string> } } }).TYPO3.settings;
    return (await fetch(`${ajaxUrls[route!]}&${parameters}`)).text();
  }, [route, parameters]);
}

/** By title, so it also finds what an interrupted run left behind. */
async function deleteTestPages(page: Page): Promise<void> {
  const nodes: { identifier: string, name: string }[] = JSON.parse(await callBackend(page, 'page_tree_filter', `q=${encodeURIComponent(TITLE)}`));
  for (const { identifier } of nodes.filter(({ name }) => name === TITLE)) {
    const { hasErrors, messages } = JSON.parse(await callBackend(page, 'record_process', `cmd[pages][${identifier}][delete]=1`));
    if (hasErrors) throw new Error(`Delete the page ${identifier} "${TITLE}" yourself: ${JSON.stringify(messages)}`);
  }
}

async function openForm(page: Page, table: string, parent: number, values: Record<string, string>): Promise<void> {
  const query = new URLSearchParams({ [`edit[${table}][${parent}]`]: 'new' });
  for (const [field, value] of Object.entries(values)) query.set(`defVals[${table}][${field}]`, value);
  await page.goto(`${cmsUrl()}/typo3/record/edit?${query}`);
  await expect(content(page).locator('form[name="editform"] .t3js-formengine-field-item').first()).toBeVisible();
}

/** Fills the fields the form itself marks as missing. save() names those that are left. */
async function fillRequiredFields(page: Page, pageId: number): Promise<void> {
  const form = content(page);
  const tried = new Set<string>();
  for (;;) {
    const missing = await form.locator('[data-formengine-validation-rules].has-error').evaluateAll(fields => (fields as HTMLInputElement[]).map(field => ({
      name: field.dataset.formengineInputName ?? field.name,
      kind: field.closest('typo3-rte-ckeditor-ckeditor5') ? 'richtext'
        : field.matches('.inlineRecord') ? field.closest<HTMLElement>('typo3-formengine-container-inline')!.dataset.type!
        : field.matches('.t3js-form-field-link-input') ? 'link'
        : field.dataset.dateType ? 'date' : field.type,
    })));
    // A new record in a collection brings its own fields.
    const next = missing.find(({ name }) => !tried.has(name));
    if (!next) return;
    tried.add(next.name);
    const field = form.locator(`[data-formengine-validation-rules]:is([name="${next.name}"], [data-formengine-input-name="${next.name}"])`);
    const group = form.locator('.t3js-formengine-validation-marker', { has: page.locator(`[name="${next.name}"]`) }).last();
    if (next.kind === 'richtext') {
      await group.locator('.ck-editor__editable').fill('E2E');
    } else if (next.kind === 'record') {
      await group.locator('.t3js-create-new-button').first().click();
      await expect(field).not.toHaveClass(/has-error/);
    } else if (next.kind === 'file') {
      // The first file editors find, the example files at least.
      await group.locator('.t3js-element-browser').first().click();
      const browser = page.frameLocator('typo3-backend-modal iframe');
      await browser.getByRole('treeitem').first().click();
      await browser.locator('[data-filelist-type="file"] [data-filelist-action="primary"]').first().click();
      await expect(field).not.toHaveClass(/has-error/);
    } else {
      const values: Record<string, string> = { 'link': `t3://page?uid=${pageId}`, 'date': '2030-01-01T10:00:00', 'email': 'editor@example.com', 'number': '1' };
      // Not typed: the field for a date is hidden behind the calendar.
      await field.evaluate((element: HTMLInputElement | HTMLSelectElement, value) => {
        const option = element instanceof HTMLSelectElement && [...element.options].find(({ value }) => !['', '0'].includes(value));
        element.value = option ? option.value : value;
        element.dispatchEvent(new Event('change', { bubbles: true }));
      }, values[next.kind] ?? 'E2E');
    }
  }
}

/** Saves and returns the uid. The backend then opens the saved record again. */
async function save(page: Page, table: string): Promise<number> {
  const saved = new RegExp(`edit\\[${table}\\]\\[(\\d+)\\]=edit`);
  const frame = page.frame('list_frame')!;
  const refused = page.locator('typo3-backend-modal');
  await content(page).locator('button[name="_savedok"]').click();
  await expect.poll(async () => saved.test(decodeURIComponent(frame.url())) || await refused.count() > 0, 'Saving takes too long').toBe(true);
  if (await refused.count() > 0) {
    const labels = await content(page).locator('.form-label.has-error').allInnerTexts();
    throw new Error(`The form refuses to save, fillRequiredFields() cannot fill: ${labels.join(', ')}`);
  }
  await expect(content(page).locator('form[name="editform"] .t3js-formengine-field-item').first()).toBeVisible();
  return Number(saved.exec(decodeURIComponent(frame.url()))![1]);
}

async function findErrors(page: Page): Promise<string[]> {
  return [
    ...await content(page).locator('.alert-danger, .callout-danger').allInnerTexts(),
    ...await page.locator('typo3-notification-message .alert-danger').allInnerTexts(),
  ].map(text => text.replace(/\s+/g, ' ').trim());
}

/** The wizard for new content, as editors see it. Its button hands over the data of all entries. */
async function readContentTypes(page: Page, pageId: number): Promise<string[]> {
  await page.goto(`${cmsUrl()}/typo3/module/web/layout?id=${pageId}`);
  await content(page).locator('typo3-backend-new-content-element-wizard-button').first().click();
  const categories = await page.locator('typo3-backend-new-record-wizard').getAttribute('categories');
  const groups: { items: { defaultValues: { CType: string } }[] }[] = Object.values(JSON.parse(categories!));
  return [...new Set(groups.flatMap(({ items }) => items.map(({ defaultValues }) => defaultValues.CType)))];
}

let tabs: Page[] = [];

test.beforeEach(async ({ browser }) => {
  tabs = await Promise.all(Array.from({ length: LANES }, () => openBackend(browser)));
  await Promise.all(tabs.map(async (tab) => {
    await tab.goto(`${cmsUrl()}/typo3/module/web/layout`);
    await expect(tab.locator('#typo3-pagetree-tree').getByRole('treeitem').first()).toBeVisible();
  }));
  await deleteTestPages(tabs[0]!);
});

// Also runs after a failure.
test.afterEach(async () => deleteTestPages(tabs[0]!));

test('editors can add every element with only its required fields, and the page keeps working', async ({ request }) => {
  test.setTimeout(120_000);

  // One page per lane, so that a broken page belongs to one element.
  const root = Number(await tabs[0]!.locator('#typo3-pagetree-tree [aria-level="2"]').first().getAttribute('data-id'));
  const pages: { id: number, slug: string }[] = [];
  for (const tab of tabs) {
    // One after the other, otherwise two pages could get the same slug.
    await openForm(tab, 'pages', root, { title: TITLE, hidden: '0', nav_hide: '1' });
    const id = await save(tab, 'pages');
    pages.push({ id, slug: await content(tab).locator(`input[name="data[pages][${id}][slug]"]`).inputValue() });
  }
  await Promise.all(tabs.map(async (tab, lane) => {
    await openForm(tab, 'tt_content', pages[lane]!.id, { CType: 'header', header: MARKER });
    await save(tab, 'tt_content');
  }));
  const types = await readContentTypes(tabs[0]!, pages[0]!.id);
  expect(types.length, 'The wizard offers no elements').toBeGreaterThan(0);

  const visit = async (slug: string): Promise<string | undefined> => {
    const response = await request.get(slug, { maxRedirects: 0 });
    if (response.status() !== 200) return `the page answers ${response.status()} ${response.headers().location ?? ''}`;
    const html = await response.text();
    if (!html.includes(MARKER)) return 'the elements below it are missing on the page';
    const headings = html.match(/<h1[\s>]/g)?.length ?? 0;
    return headings === 1 ? undefined : `the page has ${headings} h1`;
  };
  for (const { slug } of pages) expect(await visit(slug)).toBeUndefined();

  const problems: string[] = [];
  await inParallel(LANES, types, async (type, lane) => {
    const tab = tabs[lane]!;
    const { id, slug } = pages[lane]!;
    try {
      await openForm(tab, 'tt_content', id, { CType: type });
      await fillRequiredFields(tab, id);
      const uid = await save(tab, 'tt_content');
      const saved = await content(tab).locator(`[name="data[tt_content][${uid}][CType]"]`).inputValue();
      if (saved !== type) problems.push(`${type}: became "${saved}" when it was saved`);
      problems.push(...(await findErrors(tab)).map(error => `${type}: ${error}`));
      const broken = await visit(slug);
      if (broken) {
        problems.push(`${type}: ${broken}`);
        // The next element should not suffer from it.
        await callBackend(tab, 'record_process', `cmd[tt_content][${uid}][delete]=1`);
      }
    } catch (error) {
      problems.push(`${type}: ${(error as Error).message}`);
    }
  });
  expect(problems).toEqual([]);
});
