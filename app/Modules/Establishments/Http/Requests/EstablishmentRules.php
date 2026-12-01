<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Requests;

use App\Modules\Establishments\States\EstablishmentType;
use App\Support\Contact\PhoneNumber;
use App\Support\Geo\Country;
use App\Support\Money\Currency;
use Closure;
use Illuminate\Validation\Rule;

/** Règles de validation partagées entre création et modification. */
final class EstablishmentRules
{
    /** @return array<string, list<mixed>> */
    public static function fields(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:2', 'max:160'],
            'type' => [$required, Rule::enum(EstablishmentType::class)],
            // D2 : pays de référence, parmi la liste fermée (Afrique de l'Ouest). Facultatif.
            'country' => ['sometimes', 'nullable', 'string', 'size:2', self::supportedCountry()],
            'timezone' => [$required, 'timezone:all'],
            'currency' => [$required, 'string', 'size:3', self::supportedCurrency()],
            'locale' => [$required, Rule::in(['fr', 'en'])],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', self::internationalPhone()],
        ];
    }

    private static function supportedCountry(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! Country::isSupported($value)) {
                $fail('Ce pays n’est pas pris en charge.');
            }
        };
    }

    private static function supportedCurrency(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! Currency::isSupported($value)) {
                $fail('Cette devise n’est pas prise en charge.');
            }
        };
    }

    private static function internationalPhone(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && PhoneNumber::normalize($value) === null) {
                $fail('Le téléphone doit être au format international (ex. +228 90 12 34 56).');
            }
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function normalize(array $validated): array
    {
        if (isset($validated['phone']) && is_string($validated['phone'])) {
            $validated['phone'] = PhoneNumber::normalize($validated['phone']);
        }

        return $validated;
    }
}
