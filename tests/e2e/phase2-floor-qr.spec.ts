import { expect, test } from '@playwright/test';
import { createEstablishment, registerOwner, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 2 (cahier §22) : « un QR Code ouvre le bon établissement
 * et la bonne table ». Puis : session de table, révocation (scénario 17),
 * planche PDF (§5.4).
 */

test('un QR Code ouvre le bon établissement et la bonne table ; une fois révoqué, il ne fonctionne plus', async ({
    page,
    browser,
}, testInfo) => {
    page.on('dialog', (dialog) => void dialog.accept());
    const name = `Le Baobab ${testInfo.project.name}`;

    await registerOwner(page, uniqueEmail('salle', testInfo), 'Awa Propriétaire');
    await createEstablishment(page, name);
    await page.getByRole('link', { name: 'Salle' }).click();
    await expect(page.getByTestId('floor-empty')).toBeVisible();

    // Zone puis table
    await page.getByLabel('Nom de la zone').fill('Terrasse');
    await page.getByRole('button', { name: 'Ajouter la zone' }).click();
    const area = page.getByTestId('area-Terrasse');
    await area.getByLabel('Nom ou numéro').fill('08');
    await area.getByRole('button', { name: 'Ajouter', exact: true }).click();
    const table = page.getByTestId('table-08');
    await expect(table.getByTestId('table-status')).toHaveText('Disponible');

    // QR Code de production
    await table.getByRole('button', { name: 'Générer le QR Code' }).click();
    await expect(table.getByTestId('qr-production')).toContainText('v1');
    const qrUrl = (await table.getByTestId('qr-test-link').getAttribute('href'))!;
    expect(qrUrl).toMatch(/\/q\/[A-Za-z0-9_-]{43}$/);

    // Le client scanne : un navigateur neuf, sans compte (§4.5).
    const customer = await browser.newContext({ ...testInfo.project.use });
    const phone = await customer.newPage();
    await phone.goto(new URL(qrUrl).pathname);
    await expect(phone.getByTestId('table-name')).toHaveText('Table 08');
    await expect(phone.getByTestId('area-name')).toHaveText('Terrasse');
    await expect(phone.getByText(name)).toBeVisible();
    // Honnêteté : la commande n'est pas encore ouverte (menu en Phase 3).
    await expect(phone.getByTestId('ordering-unavailable')).toBeVisible();
    await expect(phone.getByTestId('test-banner')).toHaveCount(0);

    // Planche PDF imprimable : téléchargée par un vrai clic, comme un utilisateur.
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByTestId('qr-sheet').click()]);
    expect(download.suggestedFilename()).toMatch(/^qr-.+\.pdf$/);
    const pdf = await download.createReadStream().then(async (stream) => {
        const chunks: Buffer[] = [];
        for await (const chunk of stream) chunks.push(chunk as Buffer);
        return Buffer.concat(chunks);
    });
    expect(pdf.subarray(0, 5).toString()).toBe('%PDF-');

    // Ouverture puis clôture de la table
    await table.getByLabel('Convives').fill('2');
    await table.getByRole('button', { name: 'Ouvrir la table' }).click();
    await expect(table.getByTestId('table-status')).toHaveText('Occupée');
    await expect(table).toContainText('2 convives');
    await table.getByRole('button', { name: 'Clôturer' }).click();
    await expect(table.getByTestId('table-status')).toHaveText('Disponible');

    // Révocation : le QR ne fonctionne plus (scénario 17)
    await table.getByRole('button', { name: 'Révoquer' }).click();
    await expect(table.getByRole('button', { name: 'Générer le QR Code' })).toBeVisible();
    await phone.goto(new URL(qrUrl).pathname);
    await expect(phone.getByTestId('qr-error')).toContainText('pas ou plus valide');

    await customer.close();
});

test('un QR de test est clairement signalé au client', async ({ page, browser }, testInfo) => {
    await registerOwner(page, uniqueEmail('qrtest', testInfo), 'Testeur QR');
    await createEstablishment(page, `Bar Test ${testInfo.project.name}`);
    await page.getByRole('link', { name: 'Salle' }).click();
    await page.getByLabel('Nom de la zone').fill('Bar');
    await page.getByRole('button', { name: 'Ajouter la zone' }).click();
    const area = page.getByTestId('area-Bar');
    await area.getByLabel('Nom ou numéro').fill('C1');
    await area.getByLabel('Type').selectOption('counter');
    await area.getByRole('button', { name: 'Ajouter', exact: true }).click();

    const table = page.getByTestId('table-C1');
    await table.getByRole('button', { name: '+ QR de test' }).click();
    const testUrl = (await table.getByRole('link', { name: 'Tester' }).getAttribute('href'))!;

    const customer = await browser.newContext({ ...testInfo.project.use });
    const phone = await customer.newPage();
    await phone.goto(new URL(testUrl).pathname);
    await expect(phone.getByTestId('test-banner')).toContainText('MODE TEST');
    await expect(phone.getByTestId('table-name')).toHaveText('Comptoir C1');
    await customer.close();
});
