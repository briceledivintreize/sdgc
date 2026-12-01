import { devices, expect, test } from '@playwright/test';
import { customerOrders, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Décision D7 (docs/15 R197) : le gérant efface sur demande les données d'un client,
 * depuis le détail de sa commande. Action motivée, irréversible, journalisée.
 */

test.describe.configure({ timeout: 150_000 });

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.name !== 'tablette', 'Écran de gestion vérifié sur tablette.');
});

test('le gérant efface les données d’un client sur sa demande (D7)', async ({ page, browser }, testInfo) => {
    await registerOwner(page, uniqueEmail('effacement', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);
    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    await customerOrders(customer, qrPath);

    await page.goto(`/pro/etablissements/${establishmentId}/commandes`);
    await page.getByTestId('board-card').click();
    const detail = page.getByTestId('order-detail');
    await detail.getByTestId('erase-start').click();
    await expect(detail.getByTestId('erase-confirm')).toBeDisabled();
    await detail.getByTestId('erase-reason').fill('Demande du client au comptoir');
    await detail.getByTestId('erase-confirm').click();
    await expect(detail.getByTestId('erase-done')).toContainText('Données effacées pour 1 commande');

    // Le journal d'audit garde la trace de l'action, avec son motif.
    await page.goto(`/pro/etablissements/${establishmentId}/journal`);
    await expect(page.getByText('Données d’un client effacées sur demande')).toBeVisible();
    await customer.close();
});
