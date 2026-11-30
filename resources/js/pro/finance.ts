/**
 * Calculs d'aide à la caisse (docs/11-finance.md R128, R136). Le serveur fait autorité :
 * il revérifie chaque montant. Tout se calcule en unités mineures (entiers).
 */

/** « 12,50 » → 1250 (2 décimales) ; null si la saisie n'est pas un montant valide. */
export function decimalToMinor(value: string, fractionDigits: number): number | null {
    const normalized = value.trim().replace(',', '.');
    const match = /^(\d+)(?:\.(\d+))?$/.exec(normalized);
    if (!match) return null;
    const fraction = match[2] ?? '';
    if (fraction.length > fractionDigits) return null;
    return Number(match[1]) * 10 ** fractionDigits + Number(fraction.padEnd(fractionDigits, '0') || '0');
}

/**
 * Mode partagé : répartit un montant entre n payeurs, sans perte d'unité. Le reste de
 * la division va aux premiers payeurs.
 */
export function splitEvenly(totalMinor: number, payers: number): number[] {
    if (payers < 1 || totalMinor <= 0) return [];
    const base = Math.floor(totalMinor / payers);
    const remainder = totalMinor - base * payers;
    return Array.from({ length: payers }, (_, i) => base + (i < remainder ? 1 : 0));
}

/** R136 : monnaie à rendre (le montant enregistré reste plafonné au solde). */
export function changeDue(receivedMinor: number, amountMinor: number): number {
    return Math.max(0, receivedMinor - amountMinor);
}
