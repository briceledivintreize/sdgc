/**
 * Affichage des montants. Les calculs se font TOUJOURS côté serveur, en entiers
 * (cahier §4.4 : « le navigateur ne fait jamais autorité sur les prix ») :
 * ce module ne sert qu'à afficher.
 */
export function formatMoney(decimal: string, currency: string, locale = 'fr'): string {
    const value = Number(decimal);
    if (!Number.isFinite(value)) return `${decimal} ${currency}`;

    const fractionDigits = decimal.includes('.') ? decimal.split('.')[1]!.length : 0;
    try {
        return new Intl.NumberFormat(locale, {
            style: 'currency',
            currency,
            minimumFractionDigits: fractionDigits,
            maximumFractionDigits: fractionDigits,
        }).format(value);
    } catch {
        return `${decimal} ${currency}`;
    }
}

/** Texte traduisible dans la langue voulue, avec repli (fr, puis première valeur). */
export function translated(value: Partial<Record<string, string>> | null | undefined, locale: string): string {
    if (!value) return '';
    return value[locale] ?? value.fr ?? Object.values(value)[0] ?? '';
}

/** Montant reçu de l'API : entier en unité mineure, plus sa forme décimale. */
export interface ApiMoney {
    amount: number;
    currency: string;
    decimal: string;
}

/** Nombre de décimales de la devise, déduit d'un montant renvoyé par le serveur. */
export function fractionDigitsOf(money: ApiMoney): number {
    return money.decimal.includes('.') ? money.decimal.split('.')[1]!.length : 0;
}

/**
 * Entier en unité mineure → chaîne décimale, sans passer par un flottant.
 * Sert uniquement à l'AFFICHAGE d'un total indicatif (le serveur recalcule tout).
 */
export function minorToDecimal(amount: number, fractionDigits: number): string {
    const negative = amount < 0;
    const digits = String(Math.abs(Math.trunc(amount))).padStart(fractionDigits + 1, '0');
    const whole = fractionDigits === 0 ? digits : digits.slice(0, -fractionDigits);
    const fraction = fractionDigits === 0 ? '' : `.${digits.slice(-fractionDigits)}`;
    return `${negative ? '-' : ''}${whole}${fraction}`;
}

export function formatApiMoney(money: ApiMoney, locale = 'fr'): string {
    return formatMoney(money.decimal, money.currency, locale);
}
