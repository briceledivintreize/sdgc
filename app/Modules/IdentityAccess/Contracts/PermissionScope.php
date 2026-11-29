<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Contracts;

enum PermissionScope: string
{
    case Organization = 'organization';
    case Establishment = 'establishment';
}
