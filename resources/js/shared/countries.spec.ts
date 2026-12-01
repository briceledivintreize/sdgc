import { describe, expect, it } from 'vitest';
import { COUNTRIES, countryDefaults, countryName, sortedCountries } from './countries';

describe('pays d’Afrique de l’Ouest (décision D2)', () => {
    it('propose les 16 pays, chacun avec devise, fuseau et indicatif', () => {
        expect(COUNTRIES).toHaveLength(16);
        expect(new Set(COUNTRIES.map((c) => c.code)).size).toBe(16);
        for (const c of COUNTRIES) {
            expect(c.currency).toMatch(/^[A-Z]{3}$/);
            expect(c.timezone).toMatch(/^(Africa|Atlantic)\//);
            expect(c.dial).toMatch(/^\+2\d\d$/);
        }
    });

    it('préremplit devise et fuseau du Togo', () => {
        expect(countryDefaults('TG')).toEqual({ code: 'TG', currency: 'XOF', timezone: 'Africa/Lome', dial: '+228' });
        expect(countryDefaults('')).toBeNull();
        expect(countryDefaults(null)).toBeNull();
    });

    it('nomme et trie les pays dans la langue de l’interface', () => {
        expect(countryName('TG', 'fr')).toBe('Togo');
        expect(countryName('CI', 'fr')).toBe('Côte d’Ivoire');
        expect(countryName('CV', 'en')).toBe('Cape Verde');
        const names = sortedCountries('fr').map((c) => c.name);
        expect(names).toEqual([...names].sort((a, b) => a.localeCompare(b, 'fr')));
        expect(names[0]).toBe('Bénin');
    });
});
