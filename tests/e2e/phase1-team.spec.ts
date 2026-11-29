import { expect, test, type Page } from '@playwright/test';

/*
 * Livrable de la Phase 1 (cahier §22) : « un propriétaire peut créer un
 * établissement et inviter son équipe », puis isolation entre établissements
 * (scénario 11).
 */

const PASSWORD = 'motdepasse-e2e-solide';

function uniqueEmail(prefix: string, testInfo: { project: { name: string } }): string {
    return `${prefix}-${testInfo.project.name}-${Date.now()}-${Math.floor(Math.random() * 1e6)}@example.com`;
}

async function registerOwner(page: Page, email: string, name: string): Promise<void> {
    await page.goto('/pro/inscription');
    await page.getByLabel('Nom complet').fill(name);
    await page.getByLabel('E-mail ou téléphone').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(PASSWORD);
    await page.getByLabel('Confirmer le mot de passe').fill(PASSWORD);
    await page.getByRole('button', { name: 'Créer mon compte' }).click();
    await expect(page.getByRole('heading', { name: 'Nouvel établissement' })).toBeVisible();
}

async function createEstablishment(page: Page, name: string): Promise<string> {
    await page.getByLabel('Nom', { exact: true }).fill(name);
    await page.getByLabel('Type').selectOption('restaurant');
    await page.getByRole('button', { name: 'Créer un établissement' }).click();
    await expect(page.getByTestId('establishment-name')).toHaveText(name);
    await expect(page.getByTestId('order-acceptance')).toContainText('Suspendues');
    return page.url().split('/etablissements/')[1]!.split('/')[0]!;
}

async function logout(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Se déconnecter' }).click();
    await expect(page.getByRole('heading', { name: 'Connexion' })).toBeVisible();
}

test('un propriétaire crée son établissement et invite un gérant, qui rejoint l’équipe', async ({ page }, testInfo) => {
    const ownerEmail = uniqueEmail('proprio', testInfo);
    const managerEmail = uniqueEmail('gerant', testInfo);

    await registerOwner(page, ownerEmail, 'Awa Propriétaire');
    const establishmentId = await createEstablishment(page, `Le Baobab ${testInfo.project.name}`);

    // Inviter un gérant
    await page.getByRole('link', { name: 'Équipe' }).click();
    await page.getByLabel('E-mail ou téléphone').fill(managerEmail);
    await page.getByLabel('Rôle').selectOption({ label: 'Gérant' });
    await page.getByRole('button', { name: 'Envoyer l’invitation' }).click();
    await expect(page.getByTestId('invitation-result')).toContainText('envoyée par e-mail');
    const invitationUrl = (await page.getByTestId('invitation-url').textContent())!.trim();
    await expect(page.getByTestId('pending-invitations')).toContainText(managerEmail);

    await logout(page);

    // Le gérant ouvre le lien, crée son compte et rejoint l'équipe
    await page.goto(new URL(invitationUrl).pathname);
    await expect(page.getByText('en tant que « Gérant »')).toBeVisible();
    await page.getByLabel('Nom complet').fill('Jean Gérant');
    await page.getByLabel('Mot de passe', { exact: true }).fill(PASSWORD);
    await page.getByLabel('Confirmer le mot de passe').fill(PASSWORD);
    await page.getByRole('button', { name: 'Rejoindre l’équipe' }).click();

    await expect(page.getByTestId('establishment-card')).toHaveCount(1);
    await page.getByTestId('establishment-card').click();
    await expect(page).toHaveURL(new RegExp(`/etablissements/${establishmentId}`));
    await page.getByRole('link', { name: 'Équipe' }).click();
    await expect(page.getByTestId('members')).toContainText('Awa Propriétaire');
    await expect(page.getByTestId('members')).toContainText('Jean Gérant');

    // Le lien d'invitation est à usage unique
    await logout(page);
    await page.goto(new URL(invitationUrl).pathname);
    await expect(page.getByTestId('invitation-status')).toContainText('déjà été utilisée');
});

test('un propriétaire ne voit pas l’établissement d’une autre organisation (scénario 11)', async ({
    page,
}, testInfo) => {
    await registerOwner(page, uniqueEmail('a', testInfo), 'Propriétaire A');
    const establishmentA = await createEstablishment(page, `Restaurant A ${testInfo.project.name}`);
    await logout(page);

    await registerOwner(page, uniqueEmail('b', testInfo), 'Propriétaire B');
    await createEstablishment(page, `Restaurant B ${testInfo.project.name}`);

    await page.goto(`/pro/etablissements/${establishmentA}`);
    await expect(page.getByRole('alert')).toContainText('n’existe pas');
    await expect(page.getByTestId('establishment-name')).toHaveCount(0);

    const status = await page.evaluate(
        async (id) => (await fetch(`/api/v1/establishments/${id}`, { headers: { Accept: 'application/json' } })).status,
        establishmentA,
    );
    expect(status).toBe(404);
});

test('la connexion refuse un mauvais mot de passe sans rien révéler', async ({ page }, testInfo) => {
    const email = uniqueEmail('login', testInfo);
    await registerOwner(page, email, 'Testeur Connexion');
    await logout(page);

    await page.getByLabel('E-mail ou téléphone').fill(email);
    await page.getByLabel('Mot de passe').fill('mauvais-mot-de-passe');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByText('Identifiant ou mot de passe incorrect.')).toBeVisible();

    await page.getByLabel('Mot de passe').fill(PASSWORD);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByRole('heading', { name: 'Mes établissements' })).toBeVisible();
});
