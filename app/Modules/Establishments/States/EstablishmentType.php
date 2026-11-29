<?php

declare(strict_types=1);

namespace App\Modules\Establishments\States;

/** Cibles du cahier §2.3. */
enum EstablishmentType: string
{
    case Restaurant = 'restaurant';
    case Bar = 'bar';
    case Lounge = 'lounge';
    case Nightclub = 'nightclub';
    case FastFood = 'fast_food';
    case Hotel = 'hotel';
    case Cafe = 'cafe';
    case Event = 'event';
    case Other = 'other';
}
