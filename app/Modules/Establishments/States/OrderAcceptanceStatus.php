<?php

declare(strict_types=1);

namespace App\Modules\Establishments\States;

/** Un nouvel établissement a ses commandes suspendues (règle R7). */
enum OrderAcceptanceStatus: string
{
    case Open = 'open';
    case Paused = 'paused';
}
