<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Services;

use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\IdentityAccess\Models\User;

final class EloquentUserDirectory implements UserDirectory
{
    public function names(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var array<string, string> */
        return User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();
    }
}
