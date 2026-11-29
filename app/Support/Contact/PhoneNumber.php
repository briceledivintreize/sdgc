<?php

declare(strict_types=1);

namespace App\Support\Contact;

/**
 * Normalisation des numéros de téléphone au format international (règle R2).
 * « +237 6 99 99 99 99 » → « +237699999999 ». Le préfixe international est exigé :
 * on ne devine jamais le pays.
 */
final class PhoneNumber
{
    public static function normalize(string $input): ?string
    {
        $value = trim($input);

        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }

        if (! str_starts_with($value, '+')) {
            return null;
        }

        $digits = preg_replace('/[\s.\-()]/', '', substr($value, 1));

        if ($digits === null || preg_match('/^[0-9]{8,15}$/', $digits) !== 1) {
            return null;
        }

        return '+'.$digits;
    }

    public static function looksLikePhone(string $input): bool
    {
        return preg_match('/^\s*(\+|00)/', $input) === 1;
    }
}
