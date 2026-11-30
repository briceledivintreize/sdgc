<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Numéro de commande du jour (R76), attribué atomiquement : deux commandes
 * simultanées ne reçoivent jamais le même numéro. À appeler dans la transaction
 * de la commande (un échec annule aussi l'incrément).
 */
final class OrderNumberAllocator
{
    public function next(string $establishmentId, string $businessDate): int
    {
        $row = DB::selectOne(
            'INSERT INTO order_number_counters (establishment_id, business_date, last_value)
             VALUES (?, ?, 1)
             ON CONFLICT (establishment_id, business_date) DO UPDATE SET last_value = order_number_counters.last_value + 1
             RETURNING last_value',
            [$establishmentId, $businessDate],
        );

        $value = (int) ($row->last_value ?? 0);

        if ($value < 1) {
            throw new RuntimeException('Attribution du numéro de commande impossible.');
        }

        return $value;
    }
}
