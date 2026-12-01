import { devices, expect, test } from '@playwright/test';
import { customerOrders, openStation, PRO_CHUNK, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 5 (cahier §22) : « le personnel reçoit et traite les
 * commandes sans recharger la page ». Scénarios 3 (routage par poste), 4 (bar prêt
 * avant la cuisine), 13 (annulation avec motif) ; resynchronisation après coupure.
 */

test.describe.configure({ timeout: 120_000 });

// Écrans opérationnels : tablette d'abord (§16.1). Le client garde un téléphone.
test.beforeEach(({}, testInfo) => {
    test.skip(
        testInfo.project.name !== 'tablette',
        'Parcours du personnel vérifié sur tablette ; le client reste sur téléphone.',
    );
});

test('le personnel reçoit et traite les commandes sans recharger la page (scénarios 3 et 4)', async ({
    page,
    browser,
}, testInfo) => {
    await registerOwner(page, uniqueEmail('kds', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    // Le tableau est ouvert AVANT la commande ; un repère prouve qu'il ne sera jamais rechargé.
    await page.getByRole('link', { name: 'Commandes', exact: true }).click();
    await expect(page.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
    await page.evaluate(() => ((window as unknown as { sansRechargement: boolean }).sansRechargement = true));

    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    const scripts: string[] = [];
    customer.on('response', (r) => {
        if (r.url().endsWith('.js')) scripts.push(r.url());
    });
    const phone = await customerOrders(customer, qrPath);

    // La commande apparaît d'elle-même sur le tableau (§21.3, étape 7).
    const incoming = page.getByTestId('board-column-incoming').getByTestId('board-card');
    await expect(incoming).toHaveCount(1);
    await expect(incoming.first()).toContainText('001');
    await expect(incoming.first()).toContainText('08');
    await expect(incoming.first()).toContainText('Bar');
    await incoming.first().getByTestId('quick-accept').click();
    await expect(page.getByTestId('board-column-preparing').getByTestId('board-card')).toHaveCount(1);
    await expect(phone.getByTestId('order-status')).toHaveText('Acceptée');

    // Scénario 3 : chaque poste reçoit SES lignes.
    const bar = await page.context().newPage();
    await openStation(bar, establishmentId, 'Bar');
    const barTicket = bar.getByTestId('kds-column-pending').getByTestId('kds-ticket');
    await expect(barTicket).toHaveCount(1);
    await expect(barTicket).toContainText('2 × Mojito');
    await expect(barTicket).not.toContainText('Poulet DG');

    const kitchen = await page.context().newPage();
    await openStation(kitchen, establishmentId, 'Cuisine');
    const kitchenTicket = kitchen.getByTestId('kds-column-pending').getByTestId('kds-ticket');
    await expect(kitchenTicket).toContainText('1 × Poulet DG');
    await expect(kitchenTicket).not.toContainText('Mojito');

    // La cuisine commence ; le bar termine le premier (scénario 4).
    await kitchenTicket.getByTestId('ticket-start').click();
    await expect(kitchen.getByTestId('kds-column-in_preparation').getByTestId('kds-ticket')).toHaveCount(1);
    await expect(phone.getByTestId('order-status')).toHaveText('En préparation');

    await barTicket.getByTestId('ticket-ready').click();
    await expect(bar.getByTestId('kds-column-recent').getByTestId('kds-ticket')).toHaveCount(1);
    await expect(phone.getByTestId('order-status')).toHaveText('En partie prête');
    await expect(phone.getByTestId('tracking-item').filter({ hasText: 'Mojito' })).toContainText('Prête');
    await expect(phone.getByTestId('tracking-item').filter({ hasText: 'Poulet DG' })).toContainText('En préparation');

    await kitchen.getByTestId('kds-column-in_preparation').getByTestId('ticket-ready').click();
    await expect(phone.getByTestId('order-status')).toHaveText('Prête');
    await expect(page.getByTestId('board-column-ready').getByTestId('board-card')).toHaveCount(1);

    // Aucun rechargement du tableau, et aucun code de l'espace pro côté client.
    expect(await page.evaluate(() => (window as unknown as { sansRechargement?: boolean }).sansRechargement)).toBe(
        true,
    );
    expect(scripts.filter((url) => PRO_CHUNK.test(url))).toEqual([]);

    await customer.close();
});

test('annulation avec motif (scénario 13) et resynchronisation d’un poste après coupure', async ({
    page,
    browser,
}, testInfo) => {
    await registerOwner(page, uniqueEmail('annulation', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Chez Awa ${testInfo.project.name}`);
    await page.getByRole('link', { name: 'Commandes', exact: true }).click();

    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    const phone = await customerOrders(customer, qrPath);
    await page.getByTestId('board-column-incoming').getByTestId('quick-accept').click();
    await expect(page.getByTestId('board-column-preparing').getByTestId('board-card')).toHaveCount(1);

    // Le poste Cuisine tourne sur une autre tablette, qui perd le réseau.
    const tablet = await browser.newContext({
        ...testInfo.project.use,
        storageState: await page.context().storageState(),
    });
    const kitchen = await tablet.newPage();
    await openStation(kitchen, establishmentId, 'Cuisine');
    await expect(kitchen.getByTestId('kds-column-pending').getByTestId('kds-ticket')).toHaveCount(1);
    await tablet.setOffline(true);
    await expect(kitchen.getByTestId('live-status')).toHaveAttribute('data-state', 'offline');
    await expect(kitchen.getByTestId('live-status')).toContainText('dernières données');

    // Pendant la coupure, le gérant annule avec un motif.
    await page.getByTestId('board-column-preparing').getByTestId('board-card').click();
    await page.getByTestId('cancel-order').click();
    await expect(page.getByTestId('reason-form')).toContainText('visible par le client');
    await page.getByTestId('reason-input').fill('Le client a dû partir');
    await page.getByTestId('confirm-reason').click();
    await expect(page.getByTestId('detail-status')).toHaveText('Annulée');
    await expect(page.getByTestId('order-history')).toContainText('Le client a dû partir');
    await expect(page.getByTestId('order-history')).toContainText('par Awa Gérante');

    // La tablette ne prétend pas être à jour ; au retour du réseau, elle se resynchronise.
    await expect(kitchen.getByTestId('kds-column-pending').getByTestId('kds-ticket')).toHaveCount(1);
    await tablet.setOffline(false);
    await expect(kitchen.getByTestId('live-status')).toHaveAttribute('data-state', 'live', { timeout: 30_000 });
    // Resynchronisation par l'API (R102) : le serveur de test traite une requête à la fois,
    // d'où un délai plus long quand toute la suite tourne en parallèle.
    await expect(kitchen.getByTestId('kds-column-pending').getByTestId('kds-ticket')).toHaveCount(0, {
        timeout: 15_000,
    });
    await expect(kitchen.getByTestId('kds-column-recent').getByTestId('kds-ticket')).toContainText('ne pas servir');

    // Le client voit l'annulation et son motif, sans recharger.
    await expect(phone.getByTestId('order-status')).toHaveText('Annulée');
    await expect(phone.getByTestId('status-reason')).toContainText('Le client a dû partir');

    await tablet.close();
    await customer.close();
});
