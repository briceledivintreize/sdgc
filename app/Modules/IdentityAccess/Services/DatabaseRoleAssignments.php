<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Services;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\SystemRole;

final readonly class DatabaseRoleAssignments implements RoleAssignments
{
    public function __construct(private Authorizer $authorizer) {}

    public function grantOwner(string $userId, string $organizationId): void
    {
        $owner = Role::query()->whereNull('establishment_id')->where('key', SystemRole::Owner->value)->firstOrFail();

        UserRole::query()->firstOrCreate([
            'user_id' => $userId,
            'role_id' => $owner->id,
            'organization_id' => $organizationId,
            'establishment_id' => null,
        ]);

        $this->authorizer->flush();
    }
}
