import { devices, expect, test, type Page } from '@playwright/test';
import { customerOrders, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Préproduction (docs/14-preproduction.md R181) : la politique de sécurité du contenu
 * ne bloque rien de l'application réelle — scripts, styles, temps réel, service worker —
 * côté client comme côté professionnel.
 */

test.describe.configure({ timeout: 150_000 });

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.name !== 'tablette', 'Vérifié une fois, sur tablette (le client sur téléphone).');
});

/** Enregistre toute violation de CSP signalée par le navigateur. */
async function watchCsp(page: Page): Promise<() => Promise<string[]>> {
    await page.addInitScript(() => {
        const store: string[] = [];
        (window as unknown as { __csp: string[] }).__csp = store;
        document.addEventListener('securitypolicyviolation', (e) => {
            store.push(`${e.violatedDirective} ${e.blockedURI}`);
        });
    });
    return () => page.evaluate(() => (window as unknown as { __csp?: string[] }).__csp ?? []);
}

test('la CSP laisse fonctionner client et espace pro, temps réel compris (R181)', async ({
    page,
    browser,
}, testInfo) => {
    const proViolations = await watchCsp(page);
    const headers = (await page.goto('/pro/connexion'))?.headers() ?? {};
    expect(headers['content-security-policy']).toContain("script-src 'self'");
    expect(headers['x-frame-options']).toBe('DENY');

    await registerOwner(page, uniqueEmail('csp', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    // Client : menu, panier, commande, suivi en direct (WebSocket autorisé par connect-src).
    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    await customer.addInitScript(() => {
        const store: string[] = [];
        (window as unknown as { __csp: string[] }).__csp = store;
        document.addEventListener('securitypolicyviolation', (e) => {
            store.push(`${e.violatedDirective} ${e.blockedURI}`);
        });
    });
    const phone = await customerOrders(customer, qrPath);
    expect(await phone.evaluate(() => (window as unknown as { __csp?: string[] }).__csp ?? [])).toEqual([]);

    // Pro : tableau des commandes en direct.
    await page.goto(`/pro/etablissements/${establishmentId}/commandes`);
    await expect(page.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
    await expect(page.getByTestId('board-card')).toHaveCount(1);
    expect(await proViolations()).toEqual([]);
    await customer.close();
});
