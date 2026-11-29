<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\States;

/** Statuts de table du cahier §5.2 (règles R23 à R26). */
enum TableStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Reserved = 'reserved';
    case Cleaning = 'cleaning';
    case OutOfService = 'out_of_service';

    /** R24 : statuts posés à la main (« occupée » ne l'est que par l'ouverture d'une session). */
    public function isManuallySettable(): bool
    {
        return $this !== self::Occupied;
    }
}
