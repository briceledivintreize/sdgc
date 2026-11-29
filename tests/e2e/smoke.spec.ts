import { expect, test } from '@playwright/test';

test('l’espace professionnel se charge et indique que le serveur répond', async ({ page }) => {
    await page.goto('/pro');

    await expect(page.getByText('Espace professionnel')).toBeVisible();
    await expect(page.getByRole('status')).toHaveAttribute('data-state', 'online');
});

test('la page QR client se charge et n’annonce aucune fonctionnalité non disponible comme opérationnelle', async ({
    page,
}) => {
    await page.goto('/q/AbCdEfGhIjKlMnOp1234');

    await expect(page.getByTestId('not-available')).toBeVisible();
    await expect(page.getByRole('status')).toHaveAttribute('data-state', 'online');
});

test('le bundle client ne contient pas le code de l’espace professionnel', async ({ page }) => {
    const scripts: string[] = [];
    page.on('response', (response) => {
        if (response.url().endsWith('.js')) scripts.push(response.url());
    });

    await page.goto('/q/AbCdEfGhIjKlMnOp1234');
    await expect(page.getByTestId('not-available')).toBeVisible();

    expect(scripts.some((url) => /\/assets\/client-[\w-]+\.js$/.test(url))).toBe(true);
    const proChunk =
        /\/assets\/(pro|EstablishmentLayout|(Login|Register|Invitation|Establishments|CreateEstablishment|Overview|Team|Roles|Audit)Page)-[\w-]+\.js$/;
    expect(scripts.filter((url) => proChunk.test(url))).toEqual([]);

    // Aucun texte des interfaces internes n'est envoyé au client (cahier §0.1 r.12).
    const sources = await Promise.all(scripts.map((url) => page.request.get(url).then((r) => r.text())));
    expect(sources.join('\n')).not.toContain('Espace professionnel');
    expect(sources.join('\n')).not.toContain('journal d’audit');
});

test('le badge passe à « Serveur injoignable » si l’API ne répond plus', async ({ page }) => {
    await page.goto('/pro');
    await expect(page.getByRole('status')).toHaveAttribute('data-state', 'online');

    await page.route('**/api/v1/system/status', (route) => route.abort('connectionrefused'));
    await page.evaluate(() => window.dispatchEvent(new Event('online')));

    await expect(page.getByRole('status')).toHaveAttribute('data-state', 'degraded');
});
