import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { createEstablishment, registerOwner, uniqueEmail } from './helpers';

const PHOTO = fileURLToPath(new URL('./fixtures/plat.jpg', import.meta.url));

/*
 * Livrable de la Phase 3 (cahier §22) : « un gérant peut publier et gérer le menu ».
 * Poste de préparation, taxe, catégorie, produit avec options et photo,
 * publication puis passage à « épuisé » (§6.4).
 */

test('un gérant publie et gère son menu', async ({ page }, testInfo) => {
    page.on('dialog', (dialog) => void dialog.accept());

    await registerOwner(page, uniqueEmail('menu', testInfo), 'Awa Gérante');
    await createEstablishment(page, `Chez Awa ${testInfo.project.name}`);
    await page.getByRole('link', { name: 'Menu', exact: true }).click();
    await expect(page.getByTestId('menu-empty')).toBeVisible();

    // Postes et taxes
    await page.getByRole('link', { name: 'Postes et taxes' }).click();
    await page.getByLabel('Nom du poste').fill('Cuisine');
    await page.getByRole('button', { name: 'Ajouter le poste' }).click();
    await expect(page.getByTestId('stations')).toContainText('par défaut');
    await page.getByLabel('Nom (ex. TVA)').fill('TVA');
    await page.getByLabel('Taux (%)').fill('19.25');
    await page.getByRole('button', { name: 'Ajouter la taxe' }).click();
    await expect(page.getByTestId('taxes')).toContainText('19.25 %');
    await page.getByRole('link', { name: '← Menu' }).click();

    // Catégorie
    await page.getByLabel('Nouvelle catégorie').fill('Plats');
    await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(page.getByTestId('categories')).toContainText('Plats');

    // Produit avec options
    await page.getByRole('link', { name: 'Nouveau produit' }).click();
    await page.getByLabel('Nom (français)').fill('Poulet DG');
    await page.getByLabel('Prix (XAF)').fill('6500');
    await page.getByRole('button', { name: '+ Ajouter un groupe d’options' }).click();
    const group = page.getByTestId('option-group-0');
    await group.getByLabel('Nom du groupe (ex. Accompagnement)').fill('Accompagnement');
    await group.getByLabel('Obligatoire').check();
    await group.getByLabel('Option').fill('Plantain');
    await group.getByRole('button', { name: '+ Ajouter une option' }).click();
    await group.getByLabel('Option').nth(1).fill('Frites');
    await group.getByLabel('Supplément').nth(1).fill('500');
    await page.getByRole('button', { name: 'Enregistrer le produit' }).click();
    await expect(page.getByTestId('product-saved')).toBeVisible();

    // Photo, optimisée côté serveur
    await page.getByTestId('image-input').setInputFiles(PHOTO);
    await expect(page.getByTestId('product-image')).toBeVisible();
    await expect(page.getByTestId('product-image')).toHaveAttribute('src', /\/media\/catalog\/.+-1200\.webp$/);

    // Publication puis « épuisé »
    await page.getByRole('link', { name: 'Retour' }).click();
    const card = page.getByTestId('product-Poulet DG');
    await expect(card.getByTestId('product-status')).toHaveText('Brouillon');
    await expect(card.getByTestId('product-price')).toContainText('6');
    await card.getByRole('button', { name: 'Publier' }).click();
    await expect(card.getByTestId('product-status')).toHaveText('En vente');
    await expect(card).toContainText('Commandable maintenant');
    await card.getByRole('button', { name: 'Épuisé' }).click();
    await expect(card.getByTestId('product-status')).toHaveText('Épuisé');
    await card.getByRole('button', { name: 'Disponible' }).click();
    await expect(card.getByTestId('product-status')).toHaveText('En vente');
});

test('un produit ne peut pas être publié sans poste de préparation (R56)', async ({ page }, testInfo) => {
    await registerOwner(page, uniqueEmail('sansposte', testInfo), 'Sans Poste');
    await createEstablishment(page, `Sans Poste ${testInfo.project.name}`);
    await page.getByRole('link', { name: 'Menu', exact: true }).click();
    await page.getByLabel('Nouvelle catégorie').fill('Boissons');
    await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await page.getByRole('link', { name: 'Nouveau produit' }).click();
    await page.getByLabel('Nom (français)').fill('Jus de bissap');
    await page.getByLabel('Prix (XAF)').fill('1000');
    await page.getByRole('button', { name: 'Enregistrer le produit' }).click();
    await expect(page.getByTestId('product-saved')).toBeVisible();
    await page.getByRole('link', { name: 'Retour' }).click();

    await page.getByTestId('product-Jus de bissap').getByRole('button', { name: 'Publier' }).click();
    await expect(page.getByTestId('menu-error')).toContainText('poste de préparation');
    await expect(page.getByTestId('product-Jus de bissap').getByTestId('product-status')).toHaveText('Brouillon');
});
