import { expect, type BrowserContext, type Page } from '@playwright/test';

/** Aides communes aux tests de bout en bout : elles passent par la vraie interface. */

export const PASSWORD = 'motdepasse-e2e-solide';

export function uniqueEmail(prefix: string, testInfo: { project: { name: string } }): string {
    return `${prefix}-${testInfo.project.name}-${Date.now()}-${Math.floor(Math.random() * 1e6)}@example.com`;
}

export async function registerOwner(page: Page, email: string, name: string): Promise<void> {
    await page.goto('/pro/inscription');
    await page.getByLabel('Nom complet').fill(name);
    await page.getByLabel('E-mail ou téléphone').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(PASSWORD);
    await page.getByLabel('Confirmer le mot de passe').fill(PASSWORD);
    await page.getByRole('button', { name: 'Créer mon compte' }).click();
    await expect(page.getByRole('heading', { name: 'Nouvel établissement' })).toBeVisible();
}

/** Crée un établissement depuis le formulaire ; renvoie son identifiant. */
export async function createEstablishment(page: Page, name: string): Promise<string> {
    await page.getByLabel('Nom', { exact: true }).fill(name);
    await page.getByLabel('Type').selectOption('restaurant');
    await page.getByRole('button', { name: 'Créer un établissement' }).click();
    await expect(page.getByTestId('establishment-name')).toHaveText(name);
    await expect(page.getByTestId('order-acceptance')).toContainText('Suspendues');
    return page.url().split('/etablissements/')[1]!.split('/')[0]!;
}

export async function logout(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Se déconnecter' }).click();
    await expect(page.getByRole('heading', { name: 'Connexion' })).toBeVisible();
}

// --- Parcours opérationnels (Phases 5 et 6) ----------------------------------

/** Salle, QR, postes Cuisine et Bar, un plat et un cocktail publiés, commandes ouvertes. */
export async function setUpTwoStations(page: Page, name: string): Promise<{ qrPath: string; establishmentId: string }> {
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
export async function customerOrders(context: BrowserContext, qrPath: string): Promise<Page> {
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
export async function openStation(page: Page, establishmentId: string, station: string): Promise<void> {
    await page.goto(`/pro/etablissements/${establishmentId}/postes`);
    await page.getByTestId(`station-${station}`).getByTestId('open-station').click();
    await expect(page.getByTestId('kds-station')).toHaveText(station);
    await expect(page.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
}

/** Morceaux JavaScript propres à l'espace pro : ils ne doivent jamais être servis au client. */
export const PRO_CHUNK =
    /\/assets\/(pro|EstablishmentLayout|(Login|Register|Invitation|Establishments|CreateEstablishment|Overview|Orders|OrderBoard|Stations|Kds|Service|Cashier|Reports|Messages|Stocks|Floor|Menu|MenuSettings|ProductEditor|Team|Roles|Audit)Page|TableCard|OptionGroupsEditor|OrderDetailPanel|NotificationBell|InvoicePanel|DashboardPanel|useStaffLive|operations|finance)-[\w-]+\.js$/;
