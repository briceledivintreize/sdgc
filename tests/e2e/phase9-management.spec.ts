import { readFile } from 'node:fs/promises';
import { devices, expect, test } from '@playwright/test';
import { createEstablishment, customerOrders, registerOwner, setUpTwoStations, uniqueEmail } from './helpers';

/*
 * Livrable de la Phase 9 (cahier §22) : « expérience de gestion enrichie ».
 * Chat lié à une commande (§8.3), stocks avec alerte de seuil (§10), performance et
 * exports CSV (§17, §26). docs/13-chat-stocks-analytics.md R157 à R171.
 */

test.describe.configure({ timeout: 150_000 });

test.beforeEach(({}, testInfo) => {
    test.skip(
        testInfo.project.name !== 'tablette',
        'Écrans de gestion vérifiés sur tablette ; le client sur téléphone.',
    );
});

test('le client écrit à l’établissement, qui répond puis clôt l’échange (R157 à R163)', async ({
    page,
    browser,
}, testInfo) => {
    await registerOwner(page, uniqueEmail('chat', testInfo), 'Awa Gérante');
    const { qrPath, establishmentId } = await setUpTwoStations(page, `Le Baobab ${testInfo.project.name}`);

    const customer = await browser.newContext({ ...testInfo.project.use, ...devices['Pixel 7'] });
    const phone = await customerOrders(customer, qrPath);

    // Le gérant ouvre la messagerie, en direct sur le canal de la salle.
    await page.goto(`/pro/etablissements/${establishmentId}/messages`);
    await expect(page.getByTestId('live-status')).toHaveAttribute('data-state', 'live');
    await expect(page.getByTestId('conversation-item')).toHaveCount(0);

    // Le client écrit depuis la page de suivi.
    await phone.getByTestId('chat-toggle').click();
    await phone.getByTestId('chat-input').fill('Pouvez-vous apporter des serviettes ?');
    await phone.getByTestId('chat-send').click();
    await expect(phone.getByTestId('chat-message')).toHaveText(/Pouvez-vous apporter des serviettes/);

    // Il apparaît aussitôt, non lu, avec la commande et la table.
    const item = page.getByTestId('conversation-item');
    await expect(item).toHaveCount(1);
    await expect(item).toContainText('Commande 001');
    await expect(item).toContainText('08');
    await expect(item).toHaveAttribute('data-unread', '1');
    await expect(page.getByTestId('notifications-unread')).toBeVisible();

    // Il l'ouvre (lecture) et répond ; le client voit la réponse en direct, signée du prénom.
    await item.click();
    await expect(page.getByTestId('staff-chat-message')).toHaveCount(1);
    await expect(item).toHaveAttribute('data-unread', '0');
    await page.getByTestId('conversation-reply').fill('Tout de suite !');
    await page.getByTestId('conversation-send').click();
    const reply = phone.getByTestId('chat-message').filter({ hasText: 'Tout de suite !' });
    await expect(reply).toBeVisible();
    await expect(reply).toContainText('Awa');
    await expect(reply).not.toContainText('Gérante');

    // Clôture : le client ne peut plus écrire, et le sait.
    await page.getByTestId('conversation-close').click();
    await expect(page.getByTestId('conversation-reopen')).toBeVisible();
    await expect(phone.getByTestId('chat-closed')).toBeVisible();
    await expect(phone.getByTestId('chat-input')).toHaveCount(0);

    // Le message n'a rien changé à la commande (R162).
    await expect(phone.getByTestId('order-status')).toHaveText('Reçue');
    await customer.close();
});

test('stock suivi par mouvements, alerte au seuil, inventaire et export CSV (R164 à R171)', async ({
    page,
}, testInfo) => {
    await registerOwner(page, uniqueEmail('stock', testInfo), 'Awa Gérante');
    const establishmentId = await createEstablishment(page, `Le Fromager ${testInfo.project.name}`);

    // Un article : riz, en kg, seuil 5.
    await page.goto(`/pro/etablissements/${establishmentId}/stocks`);
    await page.getByTestId('stock-name').fill('Riz');
    await page.getByTestId('stock-unit').selectOption('kg');
    await page.getByTestId('stock-threshold').fill('5');
    await page.getByTestId('stock-create-save').click();
    const rice = page.getByTestId('stock-item-Riz');
    await expect(rice.getByTestId('stock-quantity')).toHaveText(/^0 kg$/);

    // Réception de 10 kg, puis sortie de 6,5 kg : sous le seuil.
    const move = async (type: string, quantity: string, reason = '') => {
        await rice.getByTestId('stock-move').click();
        await rice.getByTestId('stock-move-type').selectOption(type);
        await rice.getByTestId('stock-move-quantity').fill(quantity);
        if (reason) await rice.getByTestId('stock-move-reason').fill(reason);
        await rice.getByTestId('stock-move-save').click();
        await expect(rice.getByTestId('stock-move-form')).toHaveCount(0);
    };
    await move('receipt', '10');
    await expect(rice.getByTestId('stock-quantity')).toHaveText(/^10 kg$/);
    await move('usage', '6,5');
    await expect(rice.getByTestId('stock-quantity')).toHaveText(/^3\.5 kg$/);
    await expect(rice.getByTestId('stock-low')).toBeVisible();

    // Jamais négatif : le serveur refuse, l'écran l'explique.
    await rice.getByTestId('stock-move').click();
    await rice.getByTestId('stock-move-type').selectOption('usage');
    await rice.getByTestId('stock-move-quantity').fill('4');
    await rice.getByTestId('stock-move-save').click();
    await expect(page.getByTestId('stock-error')).toContainText('insuffisant');

    // Une notification « stock bas », une seule, et l'alerte au tableau de bord.
    await page.getByTestId('notifications-bell').click();
    await expect(page.getByTestId('notification-item')).toHaveCount(1);
    await expect(page.getByTestId('notification-item')).toContainText('Stock bas : Riz');
    await page.getByTestId('notifications-bell').click();
    await page.goto(`/pro/etablissements/${establishmentId}`);
    await expect(page.getByTestId('dashboard-stock-alert')).toContainText('Riz');

    // Inventaire : 8 kg comptés ; un ajustement, l'article repasse au-dessus du seuil.
    await page.goto(`/pro/etablissements/${establishmentId}/stocks`);
    await page.getByTestId('stock-count-start').click();
    await page.getByTestId('stock-count-Riz').fill('8');
    await page.getByTestId('stock-count-save').click();
    await expect(rice.getByTestId('stock-quantity')).toHaveText(/^8 kg$/);
    await expect(rice.getByTestId('stock-low')).toHaveCount(0);
    await rice.getByTestId('stock-history').click();
    await expect(rice.getByTestId('stock-movements')).toContainText('Ajustement d’inventaire');
    await expect(rice.getByTestId('stock-movements')).toContainText('+4.5 → 8');

    // Rapports : performance et export CSV des ventes, téléchargé et lisible par un tableur.
    await page.goto(`/pro/etablissements/${establishmentId}/rapports`);
    await expect(page.getByTestId('perf-orders')).toHaveText('0');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByTestId('export-sales').click()]);
    expect(download.suggestedFilename()).toMatch(/^sales-\d{4}-\d{2}-\d{2}-\d{4}-\d{2}-\d{2}\.csv$/);
    const csv = await readFile((await download.path())!, 'utf8');
    expect(csv.startsWith('﻿"Journée";"Commande"')).toBe(true);
});
