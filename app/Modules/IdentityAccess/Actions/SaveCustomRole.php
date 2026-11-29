<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\PermissionScope;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Roles\RoleGuard;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Création ou modification d'un rôle personnalisé (règle R11). */
final readonly class SaveCustomRole
{
    public function __construct(
        private RoleGuard $guard,
        private AuditLogger $audit,
        private Authorizer $authorizer,
    ) {}

    /** @param list<string> $permissionKeys clés de portée établissement, déjà validées */
    public function __invoke(
        string $actorId,
        string $organizationId,
        string $establishmentId,
        ?Role $existing,
        string $name,
        ?string $description,
        array $permissionKeys,
    ): Role {
        if ($existing !== null) {
            if ($existing->is_system || $existing->establishment_id !== $establishmentId) {
                throw new BusinessRuleViolation('system_role_immutable', 'Les rôles système ne sont pas modifiables.', 403);
            }

            // On ne modifie pas un rôle plus puissant que soi.
            $this->guard->assertWithinActorPermissions($actorId, $establishmentId, $existing->permissionKeys());
        }

        $this->guard->assertWithinActorPermissions($actorId, $establishmentId, $permissionKeys);

        $key = Str::limit(Str::slug($name, '_'), 60, '') ?: 'role';
        $taken = Role::query()
            ->assignableIn($establishmentId)
            ->where('key', $key)
            ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
            ->exists();

        if ($taken) {
            throw new BusinessRuleViolation('role_name_taken', 'Un rôle porte déjà ce nom dans l’établissement.', 422);
        }

        $role = DB::transaction(function () use ($actorId, $organizationId, $establishmentId, $existing, $name, $description, $permissionKeys, $key): Role {
            $before = $existing === null ? null : ['name' => $existing->name, 'permissions' => $existing->permissionKeys()];

            $role = $existing ?? new Role([
                'organization_id' => $organizationId,
                'establishment_id' => $establishmentId,
                'scope' => PermissionScope::Establishment,
                'is_system' => false,
            ]);

            $role->fill(['key' => $key, 'name' => $name, 'description' => $description])->save();
            $role->syncPermissions($permissionKeys);

            $this->audit->record(
                $existing === null ? 'role.created' : 'role.updated', 'role', $role->id, $organizationId, $establishmentId,
                $before, ['name' => $name, 'permissions' => array_values(array_unique($permissionKeys))], $actorId,
            );

            return $role;
        });

        $this->authorizer->flush();

        return $role;
    }
}
