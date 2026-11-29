<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Roles;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\PermissionScope;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Support\Collections\Ids;
use App\Support\Errors\BusinessRuleViolation;

/**
 * Garde-fous contre l'escalade de privilèges (règles R8 à R11).
 */
final readonly class RoleGuard
{
    public function __construct(private Authorizer $authorizer) {}

    /** R8, R9 : rôle utilisable dans l'établissement et contenu dans les droits de l'auteur. */
    public function assertGrantable(string $actorId, string $establishmentId, Role $role): void
    {
        $assignableHere = $role->scope === PermissionScope::Establishment
            && ($role->is_system || $role->establishment_id === $establishmentId);

        if (! $assignableHere) {
            throw new BusinessRuleViolation('role_not_assignable', 'Ce rôle ne peut pas être attribué dans cet établissement.', 422);
        }

        $this->assertWithinActorPermissions($actorId, $establishmentId, $role->permissionKeys());
    }

    /** @param list<string> $permissionKeys */
    public function assertWithinActorPermissions(string $actorId, string $establishmentId, array $permissionKeys): void
    {
        $missing = array_diff($permissionKeys, $this->authorizer->permissionsIn($actorId, $establishmentId));

        if ($missing !== []) {
            throw new BusinessRuleViolation(
                'role_exceeds_your_permissions',
                'Vous ne pouvez pas attribuer des droits que vous ne détenez pas vous-même.',
                403,
                ['missing_permissions' => array_values($missing)],
            );
        }
    }

    /** R10 + R8 : pas soi-même, pas un propriétaire, pas quelqu'un de plus puissant. */
    public function assertCanManageMember(string $actorId, string $organizationId, string $establishmentId, string $targetUserId): void
    {
        if ($actorId === $targetUserId) {
            throw new BusinessRuleViolation('cannot_manage_self', 'Vous ne pouvez pas modifier vos propres droits ou votre propre statut.', 403);
        }

        $holdsOrganizationRole = UserRole::query()
            ->where('user_id', $targetUserId)
            ->where('organization_id', $organizationId)
            ->whereNull('establishment_id')
            ->exists();

        if ($holdsOrganizationRole) {
            throw new BusinessRuleViolation('cannot_manage_owner', 'Les droits d’un propriétaire de l’organisation ne se modifient pas ici.', 403);
        }

        $currentRoleIds = UserRole::query()
            ->where('user_id', $targetUserId)
            ->where('establishment_id', $establishmentId)
            ->pluck('role_id');

        $currentPermissions = array_merge([], ...array_values(Role::permissionMap(Ids::of($currentRoleIds))));

        $this->assertWithinActorPermissions($actorId, $establishmentId, array_values(array_unique($currentPermissions)));
    }
}
