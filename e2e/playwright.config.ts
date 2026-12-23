import { defineConfig, devices } from '@playwright/test';

// Runs against the installation created by "ddev setup", which contains the example pages.
export default defineConfig({
  testDir: 'tests',
  outputDir: 'results',
  globalSetup: './global-setup.ts',
  metadata: { cmsUrl: process.env.CMS_URL ?? 'https://cms.headless-starter.ddev.site' },
  fullyParallel: true,
  forbidOnly: Boolean(process.env.CI),
  reporter: [['list']],
  use: {
    baseURL: process.env.BASE_URL ?? 'https://headless-starter.ddev.site',
    ignoreHTTPSErrors: true,
    locale: 'de-DE',
    actionTimeout: 10_000,
    launchOptions: { executablePath: process.env.CHROMIUM_PATH },
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] }, testIgnore: /(backend|editor-.*)\.spec\.ts/ },
    // The links test opens its pages on a phone as well.
    { name: 'mobile', use: { ...devices['Pixel 7'] }, testIgnore: /(backend|editor-.*|links)\.spec\.ts/ },
    // Afterwards, because editors change and hide the pages the other tests visit.
    {
      name: 'editors',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1500, height: 1000 } },
      testMatch: /(backend|editor-.*)\.spec\.ts/,
      dependencies: ['desktop', 'mobile'],
    },
  ],
});
