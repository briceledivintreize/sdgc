<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

enum MemberStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}
