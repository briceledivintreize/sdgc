import { devices, expect, test, type BrowserContext, type Page } from '@playwright/test';
import { createEstablishment, PRO_CHUNK, registerOwner, uniqueEmail } from './helpers';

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

/** Salle, QR, postes Cuisine et Bar, un plat et un cocktail publiés, commandes ouvertes. */
async function setUpEstablishment(page: Page, name: string): Promise<{ qrPath: string; establishmentId: string }> {
    const establishmentId = await createEstablishment(page, name);

    await page.getByRole('link', { name: 'Salle' }).click();
    await page.getByLabel('Nom de la zone').fill('Terrasse');
    await page.getByRole('button', { name: 'Ajouter la zone' }).click();
    const area = page.getByTestId('area-Terrasse');
    await area.getByLabel('Nom ou numéro').fill('08');
    await area.getByRole('button', { name: 'Ajouter', exact: true }).click();
    const table = page.getByTestId('table-08');
    await table.getByRole('button', { name: 'Générer le QR Code' }).click();
    const qrUrl = (await table.getByTestId('qr-test-link').getAttribute('href'))!;

    await page.getByRole('link', { name: 'Menu', exact: true }).click();
    await page.getByRole('link', { name: 'Postes et taxes' }).click();
    for (const [station, type] of [
        ['Cuisine', 'kitchen'],
        ['Bar', 'bar'],
    ] as const) {
        await page.getByLabel('Nom du poste').fill(station);
        await page.getByLabel('Type', { exact: true }).selectOption(type);
        await page.getByRole('button', { name: 'Ajouter le poste' }).click();
        await expect(page.getByTestId('stations')).toContainText(station);
    }
    await page.getByRole('link', { name: '← Menu' }).click();
    await page.getByLabel('Nouvelle catégorie').fill('Carte');
    await page.getByRole('button', { name: 'Ajouter', exact: true }).click();

    for (const [productName, price, station] of [
        ['Poulet DG', '6500', 'Cuisine'],
        ['Mojito', '3000', 'Bar'],
    ] as const) {
        await page.getByRole('link', { name: 'Nouveau produit' }).click();
        await page.getByLabel('Nom (français)').fill(productName);
        await page.getByLabel('Prix (XAF)').fill(price);
        await page.getByLabel('Poste de préparation').selectOption({ label: station });
        await page.getByRole('button', { name: 'Enregistrer le produit' }).click();
        await expect(page.getByTestId('product-saved')).toBeVisible();
        await page.getByRole('link', { name: 'Retour' }).click();
        const card = page.getByTestId(`product-${productName}`);
        await card.getByRole('button', { name: 'Publier' }).click();
        await expect(card.getByTestId('product-status')).toHaveText('En vente');
    }

    await page.getByRole('link', { name: 'Vue d’ensemble' }).click();
    await page.getByTestId('open-orders').click();
    await expect(page.getByTestId('order-acceptance')).toContainText('Ouvertes');

    return { qrPath: new URL(qrUrl).pathname, establishmentId };
}

/** Le client commande un plat et deux cocktails depuis son téléphone ; renvoie la page de suivi. */
async function customerOrders(context: BrowserContext, qrPath: string): Promise<Page> {
    const phone = await context.newPage();
    await phone.goto(qrPath);
    await phone.getByTestId('see-menu').click();
    await phone.getByTestId('menu-product').filter({ hasText: 'Poulet DG' }).click();
    await phone.getByTestId('add-to-cart').click();
    await phone.getByTestId('menu-product').filter({ hasText: 'Mojito' }).click();
    await phone.getByTestId('product-sheet').getByRole('button', { name: 'Ajouter un' }).click();
    await phone.getByTestId('add-to-cart').click();
    await phone.getByTestId('view-cart').click();
    await phone.getByTestId('confirm-order').click();
    await expect(phone.getByTestId('order-number')).toHaveText('001');
    // Suivi en direct (R107) : la page s'abonne au canal de sa commande.
    await expect(phone.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
    return phone;
}

/** Écran d'un poste, ouvert depuis la liste des postes. */
async function openStation(page: Page, establishmentId: string, station: string): Promise<void> {
    await page.goto(`/pro/etablissements/${establishmentId}/postes`);
    await page.getByTestId(`station-${station}`).getByTestId('open-station').click();
    await expect(page.getByTestId('kds-station')).toHaveText(station);
    await expect(page.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
}

test('le personnel reçoit et traite les commandes sans recharger la page (scénarios 3 et 4)', async ({
    page,
    browser,
}, testInfo) => {
    await registerOwner(page, uniqueEmail('kds', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpEstablishment(page, `Le Baobab ${testInfo.project.name}`);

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
    const { qrPath, establishmentId } = await setUpEstablishment(page, `Chez Awa ${testInfo.project.name}`);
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
    await expect(kitchen.getByTestId('kds-column-pending').getByTestId('kds-ticket')).toHaveCount(0);
    await expect(kitchen.getByTestId('kds-column-recent').getByTestId('kds-ticket')).toContainText('ne pas servir');

    // Le client voit l'annulation et son motif, sans recharger.
    await expect(phone.getByTestId('order-status')).toHaveText('Annulée');
    await expect(phone.getByTestId('status-reason')).toContainText('Le client a dû partir');

    await tablet.close();
    await customer.close();
});
