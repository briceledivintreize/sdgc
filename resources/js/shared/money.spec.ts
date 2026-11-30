import { describe, expect, it } from 'vitest';
import { formatMoney, fractionDigitsOf, minorToDecimal, translated } from './money';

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

describe('minorToDecimal', () => {
    it('convertit sans flottant, selon les décimales de la devise', () => {
        expect(minorToDecimal(21100, 0)).toBe('21100');
        expect(minorToDecimal(1250, 2)).toBe('12.50');
        expect(minorToDecimal(5, 2)).toBe('0.05');
        expect(minorToDecimal(-305, 2)).toBe('-3.05');
    });

    it('déduit les décimales d’un montant renvoyé par l’API', () => {
        expect(fractionDigitsOf({ amount: 6500, currency: 'XAF', decimal: '6500' })).toBe(0);
        expect(fractionDigitsOf({ amount: 1250, currency: 'EUR', decimal: '12.50' })).toBe(2);
    });
});
