<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use Closure;

/**
 * Textes traduisibles du catalogue (R46) : {"fr": "…", "en": "…"}.
 * La langue de l'établissement est obligatoire ; les autres sont facultatives.
 */
final class Translatable
{
    public const LOCALES = ['fr', 'en'];

    /** @return array<string, list<mixed>> règles de validation pour un champ traduisible */
    public static function rules(string $field, string $requiredLocale, bool $required, int $max): array
    {
        return [
            $field => [$required ? 'required' : 'sometimes', ...($required ? [] : ['nullable']), 'array:'.implode(',', self::LOCALES), self::requires($requiredLocale, $required)],
            "{$field}.*" => ['nullable', 'string', "max:{$max}"],
        ];
    }

    /**
     * @param  array<mixed>|null  $value
     * @return array<string, string>|null valeurs nettoyées ; null si vide
     */
    public static function normalize(?array $value): ?array
    {
        if ($value === null) {
            return null;
        }

        $clean = [];

        foreach (self::LOCALES as $locale) {
            $text = $value[$locale] ?? null;

            if (is_string($text) && trim($text) !== '') {
                $clean[$locale] = trim($text);
            }
        }

        return $clean === [] ? null : $clean;
    }

    /** @param array<string, string>|null $value */
    public static function in(?array $value, string $locale, string $fallback = 'fr'): ?string
    {
        return $value[$locale] ?? $value[$fallback] ?? ($value === null ? null : (array_values($value)[0] ?? null));
    }

    private static function requires(string $locale, bool $required): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($locale, $required): void {
            if ($value === null && ! $required) {
                return;
            }

            $text = is_array($value) ? ($value[$locale] ?? null) : null;

            if (! is_string($text) || trim($text) === '') {
                $fail("Le texte dans la langue de l’établissement ({$locale}) est obligatoire.");
            }
        };
    }
}
