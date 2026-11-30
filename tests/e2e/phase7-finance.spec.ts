import { devices, expect, test } from '@playwright/test';
import { customerOrders, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 7 (cahier §22) : « le gérant suit les montants dus et
 * encaissés ». Scénarios 14 (paiement envoyé deux fois) et 15 (clôture de caisse).
 */

test.describe.configure({ timeout: 150_000 });

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.name !== 'tablette', 'Écrans de caisse et de gestion vérifiés sur tablette.');
});

/** Montant XAF affiché (« 12 500 FCFA »), quel que soit l'espace insécable utilisé. */
const amount = (value: string) => new RegExp(value.replace(' ', '[\\s\\u202f\\u00a0]'));

test('le gérant suit les montants dus et encaissés (scénarios 14 et 15)', async ({ page, browser }, testInfo) => {
    await registerOwner(page, uniqueEmail('caisse', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    // Une commande de 12 500 XAF (1 Poulet DG + 2 Mojito), acceptée.
    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    await customerOrders(customer, qrPath);
    await page.goto(`/pro/etablissements/${establishmentId}/commandes`);
    await page.getByTestId('quick-accept').click();
    await expect(page.getByTestId('board-column-preparing').getByTestId('board-card')).toHaveCount(1);

    // Caisse : ouverture avec un fond de 10 000.
    await page.getByRole('link', { name: 'Caisse', exact: true }).click();
    await expect(page.getByTestId('cash-closed')).toBeVisible();
    await page.getByTestId('cash-opening').fill('10000');
    await page.getByTestId('cash-open').click();
    await expect(page.getByTestId('cash-expected')).toHaveText(amount('10 000'));

    // L'addition de la table 08.
    const row = page.getByTestId('to-bill-row');
    await expect(row).toContainText('08');
    await row.getByTestId('prepare-invoice').click();
    const invoice = page.getByTestId('invoice-detail');
    await expect(invoice.getByTestId('invoice-balance')).toHaveText(amount('12 500'));

    // Espèces : 15 000 reçus, 2 500 à rendre ; seul le montant dû est enregistré.
    await invoice.getByTestId('pay-received').fill('15000');
    await expect(invoice.getByTestId('pay-change')).toContainText(amount('2 500'));

    // Scénario 14 : le serveur enregistre le paiement, mais la réponse se perd.
    let cut = true;
    await page.route('**/invoices/*/payments', async (route) => {
        if (!cut) return route.fallback();
        cut = false;
        await route.fetch();
        await route.abort('connectionreset');
    });
    await invoice.getByTestId('pay-submit').click();
    await expect(invoice.getByTestId('payment-not-sent')).toContainText('PAS été enregistré');
    await expect(invoice.getByTestId('pay-submit')).toHaveText('Réessayer l’enregistrement');
    await invoice.getByTestId('pay-submit').dblclick();

    // Un seul paiement est compté ; l'addition est réglée.
    await expect(invoice.getByTestId('invoice-status')).toHaveText('Réglée');
    await expect(invoice.getByTestId('payment-row')).toHaveCount(1);
    await expect(invoice.getByTestId('invoice-balance')).toHaveText(amount('0'));
    await expect(page.getByTestId('cash-expected')).toHaveText(amount('22 500'));

    // Scénario 15 : clôture avec 500 de moins que l'attendu ; l'écart doit être expliqué.
    await page.getByTestId('cash-counted').fill('22000');
    await page.getByTestId('cash-close').click();
    await expect(page.getByTestId('cash-error')).toContainText('écart');
    await page.getByTestId('cash-note').fill('Billet de 500 manquant');
    await page.getByTestId('cash-close').click();
    await expect(page.getByTestId('cash-discrepancy')).toContainText(amount('-500'));
    await expect(page.getByTestId('cash-closed')).toBeVisible();

    // Rapport : CA brut, encaissé et restant dû selon leurs définitions.
    await page.getByRole('link', { name: 'Rapports', exact: true }).click();
    await expect(page.getByTestId('kpi-gross')).toContainText(amount('12 500'));
    await expect(page.getByTestId('kpi-collected')).toContainText(amount('12 500'));
    await expect(page.getByTestId('kpi-outstanding')).toContainText(amount('0'));
    await expect(page.getByTestId('report-products')).toContainText('Mojito');

    // Tableau de bord du jour, sur des données réelles.
    await page.getByRole('link', { name: 'Vue d’ensemble', exact: true }).click();
    await expect(page.getByTestId('dash-sales')).toContainText(amount('12 500'));
    await expect(page.getByTestId('dash-collected')).toContainText(amount('12 500'));
    await expect(page.getByTestId('dash-tables')).toContainText('1');

    await customer.close();
});
