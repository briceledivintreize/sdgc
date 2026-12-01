<?php

declare(strict_types=1);

namespace App\Support\Geo;

use App\Support\Money\Currency;
use InvalidArgumentException;

/**
 * Pays pris en charge (décision D2 du 30/11/2026 : tous les pays d'Afrique de l'Ouest),
 * avec la devise, le fuseau horaire et l'indicatif téléphonique proposés par défaut.
 *
 * Le pays d'un établissement est une donnée de référence (fiscalité, conservation des
 * données) : il préremplit devise et fuseau, sans les imposer (le Liberia, par exemple,
 * utilise aussi le dollar américain). Liste fermée, comme celle des devises.
 * Le miroir côté interface est resources/js/shared/countries.ts (vérifié par un test).
 */
final readonly class Country
{
    /** @var array<string, array{currency: string, timezone: string, dial: string}> code ISO 3166-1 alpha-2 */
    private const COUNTRIES = [
        'BJ' => ['currency' => 'XOF', 'timezone' => 'Africa/Porto-Novo', 'dial' => '+229'],
        'BF' => ['currency' => 'XOF', 'timezone' => 'Africa/Ouagadougou', 'dial' => '+226'],
        'CV' => ['currency' => 'CVE', 'timezone' => 'Atlantic/Cape_Verde', 'dial' => '+238'],
        'CI' => ['currency' => 'XOF', 'timezone' => 'Africa/Abidjan', 'dial' => '+225'],
        'GM' => ['currency' => 'GMD', 'timezone' => 'Africa/Banjul', 'dial' => '+220'],
        'GH' => ['currency' => 'GHS', 'timezone' => 'Africa/Accra', 'dial' => '+233'],
        'GN' => ['currency' => 'GNF', 'timezone' => 'Africa/Conakry', 'dial' => '+224'],
        'GW' => ['currency' => 'XOF', 'timezone' => 'Africa/Bissau', 'dial' => '+245'],
        'LR' => ['currency' => 'LRD', 'timezone' => 'Africa/Monrovia', 'dial' => '+231'],
        'ML' => ['currency' => 'XOF', 'timezone' => 'Africa/Bamako', 'dial' => '+223'],
        'MR' => ['currency' => 'MRU', 'timezone' => 'Africa/Nouakchott', 'dial' => '+222'],
        'NE' => ['currency' => 'XOF', 'timezone' => 'Africa/Niamey', 'dial' => '+227'],
        'NG' => ['currency' => 'NGN', 'timezone' => 'Africa/Lagos', 'dial' => '+234'],
        'SN' => ['currency' => 'XOF', 'timezone' => 'Africa/Dakar', 'dial' => '+221'],
        'SL' => ['currency' => 'SLE', 'timezone' => 'Africa/Freetown', 'dial' => '+232'],
        'TG' => ['currency' => 'XOF', 'timezone' => 'Africa/Lome', 'dial' => '+228'],
    ];

    private function __construct(
        public string $code,
        public Currency $currency,
        public string $timezone,
        public string $dialCode,
    ) {}

    public static function of(string $code): self
    {
        $normalized = strtoupper(trim($code));
        $data = self::COUNTRIES[$normalized] ?? throw new InvalidArgumentException("Pays non pris en charge : {$code}");

        return new self($normalized, Currency::of($data['currency']), $data['timezone'], $data['dial']);
    }

    public static function isSupported(string $code): bool
    {
        return array_key_exists(strtoupper(trim($code)), self::COUNTRIES);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::COUNTRIES);
    }
}
