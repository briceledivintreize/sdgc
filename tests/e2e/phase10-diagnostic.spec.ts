import { expect, test } from '@playwright/test';

/*
 * Phase 10, étape 1 (docs/16 R194) : la page de diagnostic réseau fonctionne dans un vrai
 * navigateur. Ici sur le serveur de test (rôle « cloud ») ; sur place, la même page
 * doit indiquer « edge » (docs/16 §4).
 */

test('le diagnostic réseau contrôle serveur, temps réel et application installable', async ({ page, context }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto('/diagnostic-reseau');

    const check = (key: string) => page.locator(`[data-testid="diagnostic-check"][data-check="${key}"]`);
    await expect(page.getByTestId('diagnostic-report')).toBeVisible({ timeout: 30_000 });

    await expect(check('origin')).toHaveAttribute('data-status', 'ok');
    await expect(check('api')).toHaveAttribute('data-status', 'ok');
    await expect(check('api')).toContainText('rôle : cloud');
    await expect(check('clock')).toHaveAttribute('data-status', 'ok');
    await expect(check('service_worker')).toHaveAttribute('data-status', 'ok');
    await expect(check('realtime')).toHaveAttribute('data-status', 'ok');
    await expect(check('storage')).toHaveAttribute('data-status', 'ok');

    // Le rapport se copie pour la feuille d'essai ; il ne contient que des constats techniques.
    await page.getByTestId('diagnostic-copy').click();
    await expect(page.getByTestId('diagnostic-copy')).toHaveText('Rapport copié');
    const copied = await page.evaluate(() => navigator.clipboard.readText());
    expect(copied).toContain('Diagnostic réseau SGDC');
    expect(copied).toContain('realtime : OK');
});
