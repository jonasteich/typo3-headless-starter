import { expect, test } from '@playwright/test';
import { cmsUrl, openBackend, openPage } from './helpers';

// Saving stores every default text in the element. TYPO3 only translates those that equal the definition of the form.
test('texts of the contact form stay translated after an editor has saved it', async ({ browser, page }) => {
  await openPage(page, '/en/contact');
  const uid = /contact-(\d+)/.exec(await page.getByLabel('Name').getAttribute('name') ?? '')![1]!;

  const backend = await openBackend(browser);
  await backend.goto(`${cmsUrl()}/typo3/record/edit?${new URLSearchParams({ [`edit[tt_content][${uid}]`]: 'edit' })}`);
  const form = backend.frameLocator('#typo3-contentIframe');
  // The editor changes the text when it is ready.
  await expect(form.locator('.ck-editor__editable')).toHaveCount(2);
  const saved = backend.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('/record/edit'));
  await form.locator('button[name="_savedok"]').click();
  await saved;

  for (const [path, button, message] of [['/kontakt', 'Nachricht senden', 'Vielen Dank für Ihre Nachricht.'], ['/en/contact', 'Send message', 'Thank you for your message.']] as const) {
    const marker = `E2E-${crypto.randomUUID()}`;
    await openPage(page, path);
    await page.getByLabel('Name').fill(marker);
    await page.getByLabel(/^E-?mail/i).fill('ada@example.org');
    await page.getByLabel(/^(Nachricht|Message)/).fill('E2E');
    await page.getByRole('button', { name: button }).click();
    await expect(page.locator('main').getByRole('status')).toContainText(message);
    // The recipient always reads German.
    await expect.poll(async () => {
      const response = await page.request.get(`${process.env.MAILS_URL}/api/v1/search?query=${encodeURIComponent(`"${marker}"`)}`);
      return (await response.json()).messages.map(({ Subject }: { Subject: string }) => Subject);
    }).toEqual([`Nachricht von ${marker}`]);
  }
});
