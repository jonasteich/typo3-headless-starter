import { defineConfig, devices } from '@playwright/test';

// Runs against the installation created by "ddev setup", which contains the example pages.
export default defineConfig({
  testDir: 'tests',
  outputDir: 'results',
  fullyParallel: true,
  forbidOnly: Boolean(process.env.CI),
  reporter: [['list']],
  use: {
    baseURL: process.env.BASE_URL ?? 'https://headless-starter.ddev.site',
    ignoreHTTPSErrors: true,
    locale: 'de-DE',
    launchOptions: { executablePath: process.env.CHROMIUM_PATH },
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] }, testIgnore: /backend\.spec\.ts/ },
    { name: 'mobile', use: { ...devices['Pixel 7'] }, testIgnore: /backend\.spec\.ts/ },
    // Afterwards, because editors change and hide the pages the other tests visit.
    { name: 'editors', use: { ...devices['Desktop Chrome'] }, testMatch: /backend\.spec\.ts/, dependencies: ['desktop', 'mobile'] },
  ],
});
