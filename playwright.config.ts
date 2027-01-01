import { defineConfig, devices } from '@playwright/test';
import { e2eBaseUrl, e2eRealtime } from './tests/e2e/server-environment';

export default defineConfig({
    testDir: './tests/e2e',
    ...(e2eRealtime
        ? { testMatch: '**/realtime.spec.ts' }
        : { testIgnore: '**/realtime.spec.ts' }),
    globalSetup: './tests/e2e/global-setup.ts',
    globalTeardown: './tests/e2e/global-teardown.ts',
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    reporter: [
        ['html', { open: 'never', outputFolder: 'tests/e2e/report' }],
        ['list'],
    ],
    use: {
        baseURL: e2eBaseUrl,
        testIdAttribute: 'data-testid',
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1280, height: 900 },
            },
        },
        {
            name: 'firefox',
            use: {
                ...devices['Desktop Firefox'],
                viewport: { width: 1280, height: 900 },
            },
        },
        {
            name: 'webkit',
            use: {
                ...devices['Desktop Safari'],
                viewport: { width: 1280, height: 900 },
            },
        },
    ],
    timeout: 60000,
    expect: {
        timeout: 15000,
    },
});
