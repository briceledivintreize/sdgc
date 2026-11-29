<?php

declare(strict_types=1);

namespace App\Support\Collections;

/** Extraction typée d'identifiants (ex. résultat d'un pluck()). */
final class Ids
{
    /**
     * @param  iterable<mixed>  $values
     * @return list<string> identifiants non vides, dédoublonnés, dans l'ordre d'apparition
     */
    public static function of(iterable $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            if (is_string($value) && $value !== '' && ! in_array($value, $ids, true)) {
                $ids[] = $value;
            }
        }

        return $ids;
    }
}
