<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\States;

/** Types de place du cahier §5.1 (règle R21). */
enum TableType: string
{
    case Table = 'table';
    case Counter = 'counter';
    case Booth = 'booth';
    case Seat = 'seat';
    case Cabin = 'cabin';
    case PrivateRoom = 'private_room';

    /** Libellé imprimé sur le support QR (R38). */
    public function printLabel(): string
    {
        return match ($this) {
            self::Table => 'Table',
            self::Counter => 'Comptoir',
            self::Booth => 'Banquette',
            self::Seat => 'Place',
            self::Cabin => 'Cabine',
            self::PrivateRoom => 'Salon privé',
        };
    }
}
