/**
 * Pays pris en charge (décision D2 : tous les pays d'Afrique de l'Ouest), miroir de
 * App\Support\Geo\Country : devise, fuseau horaire et indicatif proposés par défaut.
 * Les noms viennent du navigateur (Intl.DisplayNames), dans la langue de l'interface.
 */
export interface CountryDefaults {
    code: string;
    currency: string;
    timezone: string;
    dial: string;
}

export const COUNTRIES: readonly CountryDefaults[] = [
    { code: 'BJ', currency: 'XOF', timezone: 'Africa/Porto-Novo', dial: '+229' },
    { code: 'BF', currency: 'XOF', timezone: 'Africa/Ouagadougou', dial: '+226' },
    { code: 'CV', currency: 'CVE', timezone: 'Atlantic/Cape_Verde', dial: '+238' },
    { code: 'CI', currency: 'XOF', timezone: 'Africa/Abidjan', dial: '+225' },
    { code: 'GM', currency: 'GMD', timezone: 'Africa/Banjul', dial: '+220' },
    { code: 'GH', currency: 'GHS', timezone: 'Africa/Accra', dial: '+233' },
    { code: 'GN', currency: 'GNF', timezone: 'Africa/Conakry', dial: '+224' },
    { code: 'GW', currency: 'XOF', timezone: 'Africa/Bissau', dial: '+245' },
    { code: 'LR', currency: 'LRD', timezone: 'Africa/Monrovia', dial: '+231' },
    { code: 'ML', currency: 'XOF', timezone: 'Africa/Bamako', dial: '+223' },
    { code: 'MR', currency: 'MRU', timezone: 'Africa/Nouakchott', dial: '+222' },
    { code: 'NE', currency: 'XOF', timezone: 'Africa/Niamey', dial: '+227' },
    { code: 'NG', currency: 'NGN', timezone: 'Africa/Lagos', dial: '+234' },
    { code: 'SN', currency: 'XOF', timezone: 'Africa/Dakar', dial: '+221' },
    { code: 'SL', currency: 'SLE', timezone: 'Africa/Freetown', dial: '+232' },
    { code: 'TG', currency: 'XOF', timezone: 'Africa/Lome', dial: '+228' },
];

export function countryDefaults(code: string | null | undefined): CountryDefaults | null {
    return COUNTRIES.find((c) => c.code === code) ?? null;
}

/** Nom du pays dans la langue demandée ; à défaut, son code. */
export function countryName(code: string, locale: string): string {
    try {
        return new Intl.DisplayNames([locale], { type: 'region' }).of(code) ?? code;
    } catch {
        return code;
    }
}

/** Pays triés par leur nom dans la langue de l'interface. */
export function sortedCountries(locale: string): { code: string; name: string }[] {
    return COUNTRIES.map((c) => ({ code: c.code, name: countryName(c.code, locale) })).sort((a, b) =>
        a.name.localeCompare(b.name, locale),
    );
}
