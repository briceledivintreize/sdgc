import { describe, expect, it } from 'vitest';
import { changeDue, decimalToMinor, splitEvenly } from './finance';

describe('aides de caisse (R128, R136)', () => {
    it('convertit une saisie décimale en unités mineures, sans arrondi', () => {
        expect(decimalToMinor('6500', 0)).toBe(6500);
        expect(decimalToMinor('12,50', 2)).toBe(1250);
        expect(decimalToMinor('12.5', 2)).toBe(1250);
        expect(decimalToMinor('12.505', 2)).toBeNull();
        expect(decimalToMinor('10.5', 0)).toBeNull();
        expect(decimalToMinor('-3', 0)).toBeNull();
        expect(decimalToMinor('abc', 0)).toBeNull();
    });

    it('répartit une addition entre payeurs sans perdre d’unité', () => {
        expect(splitEvenly(12500, 3)).toEqual([4167, 4167, 4166]);
        expect(splitEvenly(12500, 3).reduce((a, b) => a + b, 0)).toBe(12500);
        expect(splitEvenly(100, 1)).toEqual([100]);
        expect(splitEvenly(0, 2)).toEqual([]);
        expect(splitEvenly(100, 0)).toEqual([]);
    });

    it('calcule la monnaie à rendre', () => {
        expect(changeDue(15000, 12500)).toBe(2500);
        expect(changeDue(12000, 12500)).toBe(0);
    });
});
