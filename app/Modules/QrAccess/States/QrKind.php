<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\States;

/** R33 : QR de production (imprimé sur la table) et QR de test, clairement distingués. */
enum QrKind: string
{
    case Production = 'production';
    case Test = 'test';
}
