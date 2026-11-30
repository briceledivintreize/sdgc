import { expect, type Page } from '@playwright/test';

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

/** Morceaux JavaScript propres à l'espace pro : ils ne doivent jamais être servis au client. */
export const PRO_CHUNK =
    /\/assets\/(pro|EstablishmentLayout|(Login|Register|Invitation|Establishments|CreateEstablishment|Overview|Orders|OrderBoard|Stations|Kds|Floor|Menu|MenuSettings|ProductEditor|Team|Roles|Audit)Page|TableCard|OptionGroupsEditor|OrderDetailPanel|useStaffLive|operations)-[\w-]+\.js$/;
