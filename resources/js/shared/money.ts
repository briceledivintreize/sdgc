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
