import { chromium, expect, type FullConfig } from '@playwright/test';

/**
 * Says what is missing before the first test, and logs in to the backend. Not in a test: Playwright writes the
 * values of fields and the arguments of its calls into traces and error reports, and so the password.
 */
export default async function globalSetup(config: FullConfig): Promise<void> {
  const { baseURL, ignoreHTTPSErrors, launchOptions } = config.projects[0]!.use;
  const { cmsUrl } = config.metadata;
  const password = process.env.LOCAL_PASSWORD;
  if (!password) throw new Error('LOCAL_PASSWORD is missing. Run "ddev e2e", or: LOCAL_PASSWORD="$(ddev local-password)" npm test');

  const browser = await chromium.launch(launchOptions).catch((error: Error) => {
    throw new Error(`Chromium does not start. Run "npx playwright install chromium" in e2e/, or set CHROMIUM_PATH.\n${error.message}`);
  });
  try {
    const context = await browser.newContext({ ignoreHTTPSErrors });
    for (const [url, help] of [[`${baseURL}/`, 'ddev start && ddev build-frontend'], [`${cmsUrl}/typo3/`, 'ddev start']]) {
      const status = await context.request.get(url!).then(response => response.status(), (error: Error) => error.message);
      if (status !== 200) throw new Error(`${url} does not work (${status}). Run: ${help}`);
    }
    const page = await context.newPage();
    await page.goto(`${cmsUrl}/typo3/`);
    await page.locator('#t3-username').fill('editor');
    await page.locator('#t3-password').fill(password);
    await page.locator('#t3-login-submit').click();
    await expect(page.locator('.scaffold'), 'The account "editor" cannot log in with LOCAL_PASSWORD').toBeVisible({ timeout: 15_000 });
    // Reaches the tests as environment, so no file with a session stays behind.
    process.env.EDITOR_SESSION = JSON.stringify(await context.storageState());
  } catch (error) {
    throw new Error((error as Error).message.replaceAll(password, '***'));
  } finally {
    await browser.close();
  }
}
