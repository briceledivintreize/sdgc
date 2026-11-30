import { devices, expect, test } from '@playwright/test';
import { customerOrders, openStation, PRO_CHUNK, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 6 (cahier §22) : « le serveur livre la bonne commande à la
 * bonne table ». Scénarios 5 (boissons puis plats) et 12 (demande d'addition) ;
 * « servie » uniquement après confirmation ; la table n'est pas libérée.
 */

test.describe.configure({ timeout: 150_000 });

test.beforeEach(({}, testInfo) => {
    test.skip(
        testInfo.project.name !== 'tablette',
        'Parcours du personnel vérifié sur tablette ; le client reste sur téléphone.',
    );
});

test('le serveur livre la bonne commande à la bonne table (scénarios 5 et 12)', async ({ page, browser }, testInfo) => {
    await registerOwner(page, uniqueEmail('service', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    // L'écran Service est ouvert avant tout ; il ne sera jamais rechargé.
    await page.getByRole('link', { name: 'Service', exact: true }).click();
    await expect(page.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
    await page.evaluate(() => ((window as unknown as { sansRechargement: boolean }).sansRechargement = true));

    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    const scripts: string[] = [];
    customer.on('response', (r) => {
        if (r.url().endsWith('.js')) scripts.push(r.url());
    });
    const phone = await customerOrders(customer, qrPath);

    // Acceptation sur le tableau, préparation au bar.
    const boardPage = await page.context().newPage();
    await boardPage.goto(`/pro/etablissements/${establishmentId}/commandes`);
    await boardPage.getByTestId('quick-accept').click();
    await expect(boardPage.getByTestId('board-column-preparing').getByTestId('board-card')).toHaveCount(1);
    const bar = await page.context().newPage();
    await openStation(bar, establishmentId, 'Bar');
    await bar.getByTestId('ticket-ready').click();

    // La commande apparaît à servir, table et zone en évidence, avec les seules boissons.
    const order = page.getByTestId('service-order');
    await expect(order).toHaveCount(1);
    await expect(order.getByTestId('service-table')).toHaveText('08');
    await expect(order).toContainText('Terrasse');
    await expect(order.getByTestId('ready-item')).toHaveCount(1);
    await expect(order.getByTestId('ready-item')).toContainText('2 × Mojito');
    await expect(order.getByTestId('preparing-item')).toContainText('Poulet DG');
    await expect(page.getByTestId('plan-table-08').getByTestId('plan-ready')).toBeVisible();

    await order.getByTestId('take-order').click();
    await expect(order.getByTestId('service-assignment')).toContainText('Awa Gérante');
    await order.getByTestId('serve-all').click();

    // Scénario 5 : boissons servies d'abord ; le client le voit, ligne par ligne.
    await expect(phone.getByTestId('order-status')).toHaveText('En partie servie');
    await expect(phone.getByTestId('tracking-item').filter({ hasText: 'Mojito' })).toContainText('Servie');
    await expect(phone.getByTestId('tracking-item').filter({ hasText: 'Poulet DG' })).toContainText('En attente');
    await expect(page.getByTestId('service-order')).toHaveCount(0);

    const kitchen = await page.context().newPage();
    await openStation(kitchen, establishmentId, 'Cuisine');
    await kitchen.getByTestId('ticket-ready').click();

    // « Prête » n'est pas « servie » : il faut la confirmation du serveur.
    await expect(phone.getByTestId('tracking-item').filter({ hasText: 'Poulet DG' })).toContainText('Prête');
    await expect(phone.getByTestId('order-status')).toHaveText('En partie servie');
    await page.getByTestId('service-order').getByTestId('serve-line').click();
    await expect(phone.getByTestId('order-status')).toHaveText('Servie');
    await expect(page.getByTestId('delivered-list')).toContainText('001');
    await expect(page.getByTestId('delivered-list')).toContainText('par Awa Gérante');

    // La table n'est pas libérée automatiquement (§5.2).
    await expect(page.getByTestId('plan-table-08')).toHaveAttribute('data-status', 'occupied');

    // Scénario 12 : le client demande l'addition depuis son téléphone.
    await phone.getByTestId('ask-bill').click();
    await expect(phone.getByTestId('service-request-form')).toContainText('Le paiement se fait auprès du personnel');
    await phone.getByTestId('service-request-note').fill('Deux additions séparées');
    await phone.getByTestId('service-request-send').click();
    await expect(phone.getByTestId('service-request-status')).toContainText('transmise');

    const request = page.getByTestId('service-request');
    await expect(request).toHaveCount(1);
    await expect(request).toContainText('08');
    await expect(request).toContainText('Demande d’addition');
    await expect(request).toContainText('Deux additions séparées');
    await expect(page.getByTestId('plan-table-08').getByTestId('plan-request')).toBeVisible();
    await expect(page.getByTestId('notifications-unread')).toBeVisible();

    await request.getByTestId('request-acknowledge').click();
    await expect(phone.getByTestId('service-request-status')).toContainText('prépare votre addition');
    await page.getByTestId('service-request').getByTestId('request-resolve').click();
    await expect(page.getByTestId('service-request')).toHaveCount(0);
    await expect(phone.getByTestId('service-request-status')).toHaveCount(0);

    expect(await page.evaluate(() => (window as unknown as { sansRechargement?: boolean }).sansRechargement)).toBe(
        true,
    );
    expect(scripts.filter((url) => PRO_CHUNK.test(url))).toEqual([]);

    await customer.close();
});
