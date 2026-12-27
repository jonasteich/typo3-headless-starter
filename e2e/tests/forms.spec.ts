import { expect, type Page, test } from '@playwright/test';
import { expectFocusKept, findBarriers, findProblems, openPage } from './helpers';

/** Mails with this text that Mailpit has received, see "ddev launch -m". */
async function findMails(page: Page, text: string): Promise<{ To: { Address: string }[], ReplyTo: { Address: string }[] }[]> {
  const response = await page.request.get(`${process.env.MAILS_URL}/api/v1/search?query=${encodeURIComponent(`"${text}"`)}`);
  return (await response.json()).messages;
}

test('visitors correct the contact form and send it once', async ({ page }) => {
  const problems = await findProblems(page, '/kontakt');
  const marker = `E2E-${crypto.randomUUID()}`;
  const requests: string[] = [];
  page.on('request', request => request.method() === 'POST' && requests.push(request.url()));

  await page.getByLabel('Name').fill('Ada Lovelace');
  // Browsers accept this address, the server does not.
  await page.getByLabel('E-Mail-Adresse').fill('ada@example.');
  await page.getByLabel('Nachricht').fill(marker);
  await page.getByRole('button', { name: 'Nachricht senden' }).click();
  const alert = page.getByRole('alert');
  await expect(alert).toBeFocused();
  await expect(page.getByLabel('Name')).toHaveValue('Ada Lovelace');
  await expect(page.getByLabel('Nachricht')).toHaveValue(marker);
  await alert.getByRole('link', { name: /^E-Mail-Adresse: / }).click();
  const email = page.getByLabel('E-Mail-Adresse');
  await expect(email).toBeFocused();
  await expect(email).toHaveAccessibleDescription(/vollständige E-Mail-Adresse/);

  await email.fill('ada@example.org');
  requests.length = 0;
  await page.getByRole('button', { name: 'Nachricht senden' }).dblclick();
  const status = page.locator('main').getByRole('status');
  await expect(status).toContainText('Vielen Dank für Ihre Nachricht.');
  await expect(status).toBeFocused();
  await expectFocusKept(page);

  expect(problems).toEqual([]);
  expect(requests).toHaveLength(1);
  await expect.poll(async () => (await findMails(page, marker)).map(({ To, ReplyTo }) => [To[0]!.Address, ReplyTo[0]!.Address])).toEqual([['redaktion@example.com', 'ada@example.org']]);
});

test('visitors send every kind of field', async ({ page }) => {
  const marker = `E2E-${crypto.randomUUID()}`;
  await openPage(page, '/formularfelder');
  await page.getByRole('button', { name: 'Absenden' }).click();
  await expect(page.getByRole('alert').getByRole('listitem')).toHaveCount(3);
  expect(await findBarriers(page)).toEqual([]);

  await page.getByRole('textbox', { name: 'Text', exact: true }).fill(marker);
  await page.getByLabel('E-Mail').fill('ada@example.org');
  await page.getByLabel('Datum').fill('2030-06-01');
  await page.getByLabel('Eins aus der Liste').selectOption('b');
  await page.getByLabel('Mehrere aus der Liste').selectOption(['a', 'b']);
  await page.getByRole('radio', { name: 'Auswahl A' }).check();
  await page.getByRole('checkbox', { name: 'Auswahl B' }).check();
  await page.getByRole('checkbox', { name: /Hinweise/ }).check();
  await page.getByRole('button', { name: 'Absenden' }).click();
  await expect(page.locator('main').getByRole('status')).toContainText('Vielen Dank.');
  await expect.poll(async () => (await findMails(page, marker)).length).toBe(1);
});

test('what visitors have typed survives a website without TYPO3', async ({ page }) => {
  await openPage(page, '/en/contact');
  await page.route('**/api/form/**', route => route.fulfill({ status: 502, json: {} }));
  await page.getByLabel('Name').fill('Ada Lovelace');
  await page.getByRole('button', { name: 'Send message' }).click();
  await expect(page.getByRole('alert')).toBeFocused();
  await expect(page.getByLabel('Name')).toHaveValue('Ada Lovelace');
  await expect(page.getByRole('button', { name: 'Send message' })).toBeEnabled();
});
