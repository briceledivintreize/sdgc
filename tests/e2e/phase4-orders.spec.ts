import { expect, test, type Page } from '@playwright/test';
import { createEstablishment, PRO_CHUNK, registerOwner, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 4 (cahier §22) : « un client peut passer une commande
 * complète depuis son téléphone ». Scénarios 1 (commande depuis la table),
 * 6 (produit devenu indisponible) et 7 (double envoi / coupure réseau).
 */

// Parcours longs (installation complète de l'établissement puis commande) : délai étendu.
test.describe.configure({ timeout: 90_000 });

/** Salle, QR, poste, catégorie et produit publié, puis ouverture des commandes ; renvoie le chemin du QR. */
async function setUpEstablishment(page: Page, name: string): Promise<string> {
    await createEstablishment(page, name);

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
    await page.getByLabel('Nom du poste').fill('Cuisine');
    await page.getByRole('button', { name: 'Ajouter le poste' }).click();
    await expect(page.getByTestId('stations')).toContainText('par défaut');
    await page.getByRole('link', { name: '← Menu' }).click();
    await page.getByLabel('Nouvelle catégorie').fill('Plats');
    await page.getByRole('button', { name: 'Ajouter', exact: true }).click();

    for (const [productName, price] of [
        ['Poulet DG', '6500'],
        ['Ndolé', '5000'],
    ] as const) {
        await page.getByRole('link', { name: 'Nouveau produit' }).click();
        await page.getByLabel('Nom (français)').fill(productName);
        await page.getByLabel('Prix (XAF)').fill(price);
        if (productName === 'Poulet DG') {
            await page.getByRole('button', { name: '+ Ajouter un groupe d’options' }).click();
            const group = page.getByTestId('option-group-0');
            await group.getByLabel('Nom du groupe (ex. Accompagnement)').fill('Accompagnement');
            await group.getByLabel('Obligatoire').check();
            await group.getByLabel('Option').fill('Plantain');
            await group.getByRole('button', { name: '+ Ajouter une option' }).click();
            await group.getByLabel('Option').nth(1).fill('Frites');
            await group.getByLabel('Supplément').nth(1).fill('500');
        }
        await page.getByRole('button', { name: 'Enregistrer le produit' }).click();
        await expect(page.getByTestId('product-saved')).toBeVisible();
        await page.getByRole('link', { name: 'Retour' }).click();
        const card = page.getByTestId(`product-${productName}`);
        await card.getByRole('button', { name: 'Publier' }).click();
        await expect(card.getByTestId('product-status')).toHaveText('En vente');
    }

    // R85 : ouverture des commandes, maintenant qu'un produit est en vente.
    await page.getByRole('link', { name: 'Vue d’ensemble' }).click();
    await page.getByTestId('open-orders').click();
    await expect(page.getByTestId('order-acceptance')).toContainText('Ouvertes');

    return new URL(qrUrl).pathname;
}

test('un client passe une commande complète depuis son téléphone', async ({ page, browser }, testInfo) => {
    page.on('dialog', (dialog) => void dialog.accept());
    await registerOwner(page, uniqueEmail('commande', testInfo), 'Awa Gérante');
    const qrPath = await setUpEstablishment(page, `Le Baobab ${testInfo.project.name}`);

    // Le client scanne : navigateur neuf, sans compte.
    const customer = await browser.newContext({ ...testInfo.project.use });
    const phone = await customer.newPage();
    const scripts: string[] = [];
    phone.on('response', (response) => {
        if (response.url().endsWith('.js')) scripts.push(response.url());
    });

    await phone.goto(qrPath);
    await expect(phone.getByTestId('table-name')).toHaveText('Table 08');
    await phone.getByTestId('see-menu').click();
    await expect(phone.getByTestId('menu-product')).toHaveCount(2);

    // Recherche sans accents (§16.2).
    await phone.getByTestId('menu-search').fill('ndole');
    await expect(phone.getByTestId('menu-product')).toHaveCount(1);
    await phone.getByTestId('menu-search').fill('');

    // Produit avec option obligatoire : le bouton reste inactif tant qu'aucun choix n'est fait.
    await phone.getByTestId('menu-product').filter({ hasText: 'Poulet DG' }).click();
    const sheet = phone.getByTestId('product-sheet');
    await expect(sheet.getByTestId('add-to-cart')).toBeDisabled();
    await sheet.getByLabel('Frites').check();
    await sheet.getByRole('button', { name: 'Ajouter un' }).click();
    await expect(sheet.getByTestId('add-to-cart')).toContainText('14');
    await sheet.getByTestId('add-to-cart').click();

    await phone.getByTestId('menu-product').filter({ hasText: 'Ndolé' }).click();
    await phone.getByTestId('add-to-cart').click();
    await expect(phone.getByTestId('view-cart')).toContainText('3 articles');
    await phone.getByTestId('view-cart').click();

    await expect(phone.getByTestId('cart-line')).toHaveCount(2);
    // Devis du serveur : sous-total, taxes et total calculés par l'établissement (§4.4).
    await expect(phone.getByTestId('cart-tax')).toBeVisible();
    await expect(phone.getByTestId('cart-total')).toContainText('19');
    await phone.getByLabel('Votre nom').fill('Awa');

    // Scénario 7 : le serveur enregistre la commande mais la réponse se perd (coupure).
    let cut = true;
    await phone.route('**/api/v1/public/orders', async (route) => {
        if (route.request().method() !== 'POST' || !cut) return route.fallback();
        cut = false;
        await route.fetch(); // la requête atteint le serveur…
        await route.abort('connectionreset'); // …mais le téléphone ne reçoit rien.
    });
    await phone.getByTestId('confirm-order').click();
    await expect(phone.getByTestId('order-error')).toContainText('PAS été envoyée');
    await expect(phone.getByTestId('confirm-order')).toHaveText('Réessayer l’envoi');

    // Nouvel essai, double appui : même clé d'idempotence, une seule commande.
    await phone.getByTestId('confirm-order').dblclick();
    await expect(phone.getByTestId('order-number')).toHaveText('001');
    await expect(phone.getByTestId('order-status')).toHaveText('Reçue');
    await expect(phone.getByTestId('order-total')).toContainText('19');
    await expect(phone.getByTestId('refresh-notice')).toContainText('automatiquement');
    expect(phone.url()).toMatch(/\/o\/[A-Za-z0-9_-]{43}$/);

    // Le bundle client n'a chargé aucun code de l'espace pro.
    expect(scripts.filter((url) => PRO_CHUNK.test(url))).toEqual([]);

    // Le personnel voit UNE commande, avec le prix calculé par le serveur.
    await page.getByRole('link', { name: 'Commandes', exact: true }).click();
    await expect(page.getByTestId('board-card')).toHaveCount(1);
    const row = page.getByTestId('board-card').first();
    await expect(row).toContainText('001');
    await expect(row).toContainText('08');
    await expect(row).toContainText('Reçue');
    await expect(row).toContainText('Awa');
    await row.click();
    await expect(page.getByTestId('order-detail')).toContainText('2 × Poulet DG');
    await expect(page.getByTestId('order-detail')).toContainText('Frites');

    // « Mes commandes » sur le téléphone.
    await phone.goto(`${qrPath}/commandes`);
    await expect(phone.getByTestId('my-orders')).toContainText('001');

    await customer.close();
});

test('un produit devenu indisponible est signalé sans perdre le panier (scénario 6)', async ({
    page,
    browser,
}, testInfo) => {
    page.on('dialog', (dialog) => void dialog.accept());
    await registerOwner(page, uniqueEmail('epuise', testInfo), 'Awa Gérante');
    const qrPath = await setUpEstablishment(page, `Chez Awa ${testInfo.project.name}`);

    const customer = await browser.newContext({ ...testInfo.project.use });
    const phone = await customer.newPage();
    await phone.goto(qrPath);
    await phone.getByTestId('see-menu').click();
    await phone.getByTestId('menu-product').filter({ hasText: 'Ndolé' }).click();
    await phone.getByTestId('add-to-cart').click();
    await phone.getByTestId('view-cart').click();

    // Pendant ce temps, la cuisine n'a plus de ndolé.
    await page.getByRole('link', { name: 'Menu', exact: true }).click();
    await page.getByTestId('product-Ndolé').getByRole('button', { name: 'Épuisé' }).click();
    await expect(page.getByTestId('product-Ndolé').getByTestId('product-status')).toHaveText('Épuisé');

    await phone.getByTestId('confirm-order').click();
    await expect(phone.getByTestId('order-error')).toContainText('ne sont plus disponibles');
    await expect(phone.getByTestId('line-error')).toHaveText('Épuisé');
    await expect(phone.getByTestId('cart-line')).toHaveCount(1);

    // Le menu le montre épuisé, visible mais non commandable (R67).
    await phone.getByRole('link', { name: /Continuer mes achats/ }).click();
    await expect(
        phone.getByTestId('menu-product').filter({ hasText: 'Ndolé' }).getByTestId('unavailable-reason'),
    ).toHaveText('Épuisé');

    await customer.close();
});
