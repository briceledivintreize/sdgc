import { devices, expect, test, type Page } from '@playwright/test';
import { customerOrders, openStation, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 8 (cahier §22) : « mode dégradé clairement géré ».
 * Scénario 8 : sans Internet, aucune fausse confirmation ; renvoi manuel sans doublon.
 * Puis le scénario E2E principal du §21.3, en mobile ET en tablette.
 */

test.describe.configure({ timeout: 180_000 });

/** Attend que le service worker contrôle la page (deuxième chargement). */
async function controlledByServiceWorker(page: Page): Promise<void> {
    await page.evaluate(async () => {
        await navigator.serviceWorker.ready;
    });
    await page.reload();
    await expect.poll(() => page.evaluate(() => navigator.serviceWorker.controller !== null)).toBe(true);
}

/** Montant XAF affiché (« 12 500 FCFA »), quel que soit l'espace insécable utilisé. */
const amount = (value: string) => new RegExp(value.replace(' ', '[\\s\\u202f\\u00a0]'));

test('hors ligne : menu en cache, aucune fausse confirmation, renvoi sans doublon (scénario 8)', async ({
    page,
    browser,
}, testInfo) => {
    test.skip(testInfo.project.name !== 'mobile', 'Parcours du client sur téléphone.');
    await registerOwner(page, uniqueEmail('horsligne', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    const customer = await browser.newContext({ ...testInfo.project.use });
    const phone = await customer.newPage();
    await phone.goto(qrPath);
    await phone.getByTestId('see-menu').click();
    await expect(phone.getByTestId('menu-product')).toHaveCount(2);
    await controlledByServiceWorker(phone);
    await expect(phone.getByTestId('menu-product')).toHaveCount(2);

    // Coupure : la page se recharge depuis le cache, le menu reste lisible et c'est annoncé.
    await customer.setOffline(true);
    await phone.reload();
    await expect(phone.getByTestId('offline-notice')).toContainText('hors ligne');
    await expect(phone.getByTestId('menu-offline')).toContainText('Menu enregistré');
    await expect(phone.getByTestId('menu-product')).toHaveCount(2);

    // Le panier fonctionne ; l'envoi échoue, et l'écran le dit : pas de numéro de commande.
    await phone.getByTestId('menu-product').filter({ hasText: 'Mojito' }).click();
    await phone.getByTestId('add-to-cart').click();
    await phone.getByTestId('view-cart').click();
    await phone.getByTestId('confirm-order').click();
    await expect(phone.getByTestId('order-error')).toContainText('PAS été envoyée');
    await expect(phone.getByTestId('order-number')).toHaveCount(0);

    // Même après un rechargement, l'envoi non confirmé est signalé (file locale contrôlée).
    await phone.reload();
    await expect(phone.getByTestId('pending-send')).toContainText('pas été confirmé');
    await expect(phone.getByTestId('confirm-order')).toHaveText('Réessayer l’envoi');

    // Retour du réseau : rien n'est parti tout seul ; le client renvoie lui-même.
    await customer.setOffline(false);
    await expect(phone.getByTestId('reconnected')).toBeVisible();
    await page.goto(`/pro/etablissements/${establishmentId}/commandes`);
    await expect(page.getByTestId('board-card')).toHaveCount(0);

    await phone.getByTestId('confirm-order').click();
    await expect(phone.getByTestId('order-number')).toHaveText('001');
    await expect(page.getByTestId('board-card')).toHaveCount(1);

    // Depuis l'accueil de l'application installée, la commande se retrouve.
    await phone.goto('/q');
    await expect(phone.getByTestId('home-orders')).toContainText('001');

    await customer.close();
});

test('l’espace pro est installable et s’ouvre hors ligne en le disant', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'tablette', 'Espace pro vérifié sur tablette.');
    await page.goto('/pro/connexion');
    const manifest = await page.evaluate(async () => {
        const href = document.querySelector('link[rel="manifest"]')?.getAttribute('href') ?? '';
        return (await fetch(href)).json();
    });
    expect(manifest).toMatchObject({ start_url: '/pro/', scope: '/pro/', display: 'standalone' });

    await controlledByServiceWorker(page);
    expect(await page.evaluate(async () => (await navigator.serviceWorker.ready).scope)).toMatch(/\/pro\/$/);

    // Hors ligne : la coquille s'ouvre et l'état réel est affiché, sans page d'erreur du navigateur.
    await page.context().setOffline(true);
    await page.reload();
    await expect(page.getByRole('heading', { name: 'Connexion' })).toBeVisible();
    await expect(page.getByRole('status').filter({ hasText: 'Hors ligne' })).toBeVisible();
    await page.context().setOffline(false);
});

test('scénario principal du §21.3, de la création de l’établissement au rapport', async ({
    page,
    browser,
}, testInfo) => {
    // 1 à 4 : établissement, zone et table, QR Code, catégories et produits publiés.
    await registerOwner(page, uniqueEmail('principal', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    // 5 et 6 : le client scanne et commande.
    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    const phone = await customerOrders(customer, qrPath);

    // 7 : la commande apparaît sur le tableau de bord et au poste concerné.
    await page.goto(`/pro/etablissements/${establishmentId}/commandes`);
    await expect(page.getByTestId('board-card')).toHaveCount(1);
    await page.getByTestId('quick-accept').click();
    await expect(page.getByTestId('board-column-preparing').getByTestId('board-card')).toHaveCount(1);
    const kitchen = await page.context().newPage();
    await openStation(kitchen, establishmentId, 'Cuisine');
    const ticket = kitchen.getByTestId('kds-column-pending').getByTestId('kds-ticket');
    await expect(ticket).toContainText('Poulet DG');

    // 8 et 9 : la cuisine démarre, puis marque l'article prêt (le bar aussi).
    await ticket.getByTestId('ticket-start').click();
    await kitchen.getByTestId('kds-column-in_preparation').getByTestId('ticket-ready').click();
    const bar = await page.context().newPage();
    await openStation(bar, establishmentId, 'Bar');
    await bar.getByTestId('kds-column-pending').getByTestId('ticket-ready').click();

    // 10 : le serveur reçoit l'alerte et livre.
    await page.goto(`/pro/etablissements/${establishmentId}/service`);
    await expect(page.getByTestId('notifications-unread')).toBeVisible();
    await page.getByTestId('service-order').getByTestId('serve-all').click();
    await expect(page.getByTestId('delivered-list')).toContainText('001');

    // 11 : le client voit le statut mis à jour.
    await expect(phone.getByTestId('order-status')).toHaveText('Servie');

    // 12 : le caissier enregistre le paiement.
    await page.goto(`/pro/etablissements/${establishmentId}/caisse`);
    await page.getByTestId('to-bill-row').getByTestId('prepare-invoice').click();
    const invoice = page.getByTestId('invoice-detail');
    await invoice.getByTestId('pay-method').selectOption('card');
    await invoice.getByTestId('pay-reference').fill('TPE-0001');
    await invoice.getByTestId('pay-submit').click();
    await expect(invoice.getByTestId('invoice-status')).toHaveText('Réglée');

    // 13 : le gérant retrouve la vente dans le rapport.
    await page.goto(`/pro/etablissements/${establishmentId}/rapports`);
    await expect(page.getByTestId('kpi-gross')).toContainText(amount('12 500'));
    await expect(page.getByTestId('kpi-collected')).toContainText(amount('12 500'));
    await expect(page.getByTestId('report-products')).toContainText('Poulet DG');
    await expect(page.getByTestId('report-orders')).toContainText('Clôturées');

    await customer.close();
});
