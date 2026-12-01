import { defineConfig, devices } from '@playwright/test';

/*
 * Tests de bout en bout (cahier §21.3). Interfaces vérifiées en mobile (client)
 * et en tablette (opérations), conformément au §16.1.
 *
 * Base dédiée « sgdc_e2e », recréée par tests/e2e/global-setup.ts à chaque
 * lancement : la base de développement n'est jamais touchée.
 * Prérequis : `npm run build` et la base sgdc_e2e créée (voir README).
 */
const port = Number(process.env.E2E_PORT ?? 8010);
const reverbPort = Number(process.env.E2E_REVERB_PORT ?? 8081);

export const e2eEnv = {
    APP_ENV: 'local',
    APP_URL: `http://127.0.0.1:${port}`,
    DB_DATABASE: process.env.E2E_DB_DATABASE ?? 'sgdc_e2e',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'log',
    RATE_LIMIT_AUTH_PER_MINUTE: '1000',
    RATE_LIMIT_API_PER_MINUTE: '1000',
    SANCTUM_STATEFUL_DOMAINS: `127.0.0.1:${port},localhost:${port}`,
    // Temps réel (Phase 5) : serveur Reverb local lancé ci-dessous. Valeurs de test, pas des secrets.
    BROADCAST_CONNECTION: 'reverb',
    REVERB_APP_ID: 'sgdc-e2e',
    REVERB_APP_KEY: 'sgdc-e2e-key',
    REVERB_APP_SECRET: 'e2e-test-only',
    REVERB_HOST: '127.0.0.1',
    REVERB_PORT: String(reverbPort),
    REVERB_SCHEME: 'http',
    REVERB_SERVER_HOST: '127.0.0.1',
    REVERB_SERVER_PORT: String(reverbPort),
    // Plusieurs processus pour le serveur PHP intégré (non pris en charge sous Windows) :
    // la suite grandit, un seul processus ralentit les tests jusqu'à l'échec.
    ...(process.platform !== 'win32' ? { PHP_CLI_SERVER_WORKERS: '4' } : {}),
};

export default defineConfig({
    testDir: 'tests/e2e',
    globalSetup: './tests/e2e/global-setup.ts',
    fullyParallel: true,
    // Le serveur PHP intégré traite une requête à la fois sous Windows : au-delà de
    // 2 workers, les tests se disputent le serveur et deviennent instables.
    workers: 2,
    // Sous Windows, le serveur reste mono-processus : 10 s laissent passer une requête
    // en file d'attente sans masquer un vrai défaut (les attentes longues restent explicites).
    expect: { timeout: 10_000 },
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
    webServer: [
        {
            // Serveur PHP intégré lancé directement : `artisan serve` filtre les variables
            // d'environnement transmises au serveur et ignorerait la base e2e.
            command: `php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
            cwd: 'public',
            url: `http://127.0.0.1:${port}/up`,
            env: e2eEnv,
            reuseExistingServer: !process.env.CI,
            timeout: 60_000,
        },
        {
            // Serveur WebSocket Reverb (docs/09-operations-temps-reel.md) : les écrans se
            // mettent à jour sans rechargement.
            command: 'php artisan reverb:start',
            port: reverbPort,
            env: e2eEnv,
            reuseExistingServer: !process.env.CI,
            timeout: 60_000,
        },
    ],
});
