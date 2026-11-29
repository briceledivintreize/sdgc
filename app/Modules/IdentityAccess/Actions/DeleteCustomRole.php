<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\RoleGuard;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/** Suppression d'un rôle personnalisé non utilisé (règle R11). */
final readonly class DeleteCustomRole
{
    public function __construct(
        private RoleGuard $guard,
        private AuditLogger $audit,
    ) {}

    public function __invoke(string $actorId, string $organizationId, string $establishmentId, Role $role): void
    {
        if ($role->is_system || $role->establishment_id !== $establishmentId) {
            throw new BusinessRuleViolation('system_role_immutable', 'Les rôles système ne sont pas supprimables.', 403);
        }

        $this->guard->assertWithinActorPermissions($actorId, $establishmentId, $role->permissionKeys());

        $inUse = UserRole::query()->where('role_id', $role->id)->exists()
            || Invitation::query()->where('role_id', $role->id)->whereNull('accepted_at')->whereNull('revoked_at')->exists();

        if ($inUse) {
            throw new BusinessRuleViolation('role_in_use', 'Ce rôle est encore attribué ou proposé dans une invitation.', 409);
        }

        DB::transaction(function () use ($actorId, $organizationId, $establishmentId, $role): void {
            $before = ['name' => $role->name, 'permissions' => $role->permissionKeys()];
            $role->delete();

            $this->audit->record('role.deleted', 'role', $role->id, $organizationId, $establishmentId, $before, null, $actorId);
        });
    }
}
