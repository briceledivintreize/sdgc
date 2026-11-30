<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Services;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;

final readonly class DatabaseRoleAssignments implements RoleAssignments
{
    public function __construct(
        private Authorizer $authorizer,
        private Memberships $memberships,
    ) {}

    public function staffCandidates(string $organizationId, string $establishmentId): array
    {
        $ids = [];

        foreach ($this->memberships->establishmentMembers($establishmentId) as $member) {
            if ($member->status === MemberStatus::Active) {
                $ids[] = $member->userId;
            }
        }

        $owners = UserRole::query()
            ->where('organization_id', $organizationId)
            ->whereNull('establishment_id')
            ->pluck('user_id');

        foreach ($owners as $id) {
            if ($this->memberships->isActiveOrganizationMember($organizationId, (string) $id)) {
                $ids[] = (string) $id;
            }
        }

        return array_values(array_unique($ids));
    }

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
