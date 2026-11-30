import { describe, expect, it } from 'vitest';
import { formatMoney, translated } from './money';

const normalize = (s: string) => s.replace(/\s/g, ' ');

describe('formatMoney', () => {
    it('affiche un montant sans décimale (XAF) en français', () => {
        expect(normalize(formatMoney('6500', 'XAF'))).toContain('6 500');
    });

    it('garde exactement les décimales reçues (EUR)', () => {
        expect(normalize(formatMoney('12.50', 'EUR'))).toContain('12,50');
    });

    it('ne plante pas sur une devise inconnue', () => {
        expect(formatMoney('10', 'ZZ')).toBe('10 ZZ');
    });
});

describe('translated', () => {
    it('choisit la langue, puis le français, puis la première valeur', () => {
        expect(translated({ fr: 'Plats', en: 'Mains' }, 'en')).toBe('Mains');
        expect(translated({ fr: 'Plats' }, 'en')).toBe('Plats');
        expect(translated({ en: 'Mains' }, 'fr')).toBe('Mains');
        expect(translated(null, 'fr')).toBe('');
    });
});
