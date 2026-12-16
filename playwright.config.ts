import { defineConfig, devices } from '@playwright/test';

const isCI = !!process.env.CI;

export default defineConfig({
    testDir: './e2e',
    fullyParallel: false,
    forbidOnly: isCI,
    retries: 0,
    reporter: isCI ? 'github' : 'html',

    use: {
        // No webServer on purpose: the workflow starts the production image, whose own Caddyfile
        // does the serving. Anything started here would be a different application.
        baseURL: process.env.APP_E2E_URL ?? 'http://localhost:8096',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },

    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});
