<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Services;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Support\Collections\Ids;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Règles d'accès de docs/05-roles-permissions.md §1. Les résultats sont mémorisés
 * pour la durée de la requête (service « scoped »).
 */
final class DatabaseAuthorizer implements Authorizer
{
    /** @var array<string, array{access: bool, permissions: list<string>}> */
    private array $cache = [];

    public function __construct(
        private readonly EstablishmentDirectory $establishments,
        private readonly Memberships $memberships,
    ) {}

    public function hasAccess(string $userId, string $establishmentId): bool
    {
        return $this->resolve($userId, $establishmentId)['access'];
    }

    public function permissionsIn(string $userId, string $establishmentId): array
    {
        return $this->resolve($userId, $establishmentId)['permissions'];
    }

    public function can(string $userId, Permission $permission, string $establishmentId): bool
    {
        return in_array($permission->value, $this->permissionsIn($userId, $establishmentId), true);
    }

    public function authorize(string $userId, Permission $permission, string $establishmentId): void
    {
        if (! $this->can($userId, $permission, $establishmentId)) {
            throw new AuthorizationException;
        }
    }

    public function canInOrganization(string $userId, Permission $permission, string $organizationId): bool
    {
        return in_array($organizationId, $this->organizationsWhere($userId, $permission), true);
    }

    public function organizationsWhere(string $userId, Permission $permission): array
    {
        $activeOrganizations = $this->memberships->activeOrganizationIdsOf($userId);

        if ($activeOrganizations === []) {
            return [];
        }

        $assignments = UserRole::query()
            ->where('user_id', $userId)
            ->whereNull('establishment_id')
            ->whereIn('organization_id', $activeOrganizations)
            ->get(['role_id', 'organization_id']);

        $map = Role::permissionMap(Ids::of($assignments->pluck('role_id')));

        /** @var list<string> */
        return $assignments
            ->filter(fn (UserRole $a): bool => in_array($permission->value, $map[$a->role_id] ?? [], true))
            ->pluck('organization_id')
            ->unique()
            ->values()
            ->all();
    }

    public function accessibleEstablishmentIds(string $userId): array
    {
        $activeOrganizations = $this->memberships->activeOrganizationIdsOf($userId);

        if ($activeOrganizations === []) {
            return [];
        }

        $assignments = UserRole::query()
            ->where('user_id', $userId)
            ->whereIn('organization_id', $activeOrganizations)
            ->get(['organization_id', 'establishment_id']);

        $viaOrganization = $this->establishments->idsInOrganizations(
            Ids::of($assignments->whereNull('establishment_id')->pluck('organization_id')),
        );

        $activeMemberships = $this->memberships->activeEstablishmentIdsOf($userId);
        $viaEstablishment = $assignments->whereNotNull('establishment_id')
            ->pluck('establishment_id')
            ->filter(fn (mixed $id): bool => in_array($id, $activeMemberships, true))
            ->all();

        /** @var list<string> */
        return array_values(array_unique([...$viaOrganization, ...$viaEstablishment]));
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return array{access: bool, permissions: list<string>} */
    private function resolve(string $userId, string $establishmentId): array
    {
        $key = $userId.'|'.$establishmentId;

        return $this->cache[$key] ??= $this->compute($userId, $establishmentId);
    }

    /** @return array{access: bool, permissions: list<string>} */
    private function compute(string $userId, string $establishmentId): array
    {
        $none = ['access' => false, 'permissions' => []];
        $establishment = $this->establishments->find($establishmentId);

        if ($establishment === null || ! $this->memberships->isActiveOrganizationMember($establishment->organizationId, $userId)) {
            return $none;
        }

        $assignments = UserRole::query()
            ->where('user_id', $userId)
            ->where('organization_id', $establishment->organizationId)
            ->where(fn ($q) => $q->whereNull('establishment_id')->orWhere('establishment_id', $establishmentId))
            ->get(['role_id', 'establishment_id']);

        $organizationRoles = $assignments->whereNull('establishment_id')->pluck('role_id');
        $establishmentRoles = $assignments->whereNotNull('establishment_id')->pluck('role_id');

        // Un rôle d'établissement ne compte que si l'adhésion à l'établissement est active.
        if ($establishmentRoles->isNotEmpty() && ! $this->memberships->isActiveEstablishmentMember($establishmentId, $userId)) {
            $establishmentRoles = collect();
        }

        $roleIds = Ids::of($organizationRoles->merge($establishmentRoles));

        if ($roleIds === []) {
            return $none;
        }

        $permissions = array_values(array_unique(array_merge(...array_values(Role::permissionMap($roleIds)))));
        sort($permissions);

        return ['access' => true, 'permissions' => $permissions];
    }
}
