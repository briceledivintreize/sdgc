import { expect, test } from '@playwright/test';
import { registerOwner, uniqueEmail } from './helpers';

/*
 * Décision D2 (docs/02) : pilote au Togo, tous les pays d'Afrique de l'Ouest pris en
 * charge. Choisir le pays préremplit devise et fuseau horaire, qui restent modifiables.
 */

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.name !== 'tablette', 'Formulaire de gestion vérifié sur tablette.');
});

test('créer un établissement au Togo préremplit le franc CFA et le fuseau de Lomé (D2)', async ({ page }, testInfo) => {
    await registerOwner(page, uniqueEmail('togo', testInfo), 'Kodjo Gérant');

    const country = page.getByTestId('establishment-country');
    await expect(country.locator('option')).toHaveCount(17); // 16 pays + « Autre pays »
    await country.selectOption('TG');
    await expect(page.getByTestId('establishment-currency')).toHaveValue('XOF');
    await expect(page.getByTestId('establishment-timezone')).toHaveValue('Africa/Lome');

    // Le Cap-Vert propose sa propre devise, à deux décimales.
    await country.selectOption('CV');
    await expect(page.getByTestId('establishment-currency')).toHaveValue('CVE');
    await country.selectOption('TG');

    await page.getByLabel('Nom', { exact: true }).fill(`Chez Kodjo ${testInfo.project.name}`);
    await page.getByRole('button', { name: 'Créer un établissement' }).click();
    await expect(page.getByTestId('establishment-name')).toHaveText(`Chez Kodjo ${testInfo.project.name}`);

    // La fiche garde le pays choisi.
    await page.getByRole('button', { name: 'Modifier' }).click();
    await expect(page.getByTestId('establishment-country')).toHaveValue('TG');
    await expect(page.getByTestId('establishment-currency')).toHaveValue('XOF');
});
