import { defineConfig, devices } from '@playwright/test';

/*
 * Tests de bout en bout (cahier §21.3). Interfaces vérifiées en mobile (client)
 * et en tablette (opérations), conformément au §16.1.
 * Prérequis : `npm run build` puis une base PostgreSQL accessible.
 */
const port = Number(process.env.E2E_PORT ?? 8010);

export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        trace: 'retain-on-failure',
        locale: 'fr-FR',
    },
    projects: [
        { name: 'mobile', use: { ...devices['Pixel 7'] } },
        { name: 'tablette', use: { ...devices['Galaxy Tab S4 landscape'], defaultBrowserType: 'chromium' } },
    ],
    webServer: {
        command: `php artisan serve --host=127.0.0.1 --port=${port}`,
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 60_000,
    },
});
