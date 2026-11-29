<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\RoleGuard;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/** Remplace les rôles d'un membre dans l'établissement (règles R8, R10). */
final readonly class UpdateMemberRoles
{
    public function __construct(
        private RoleGuard $guard,
        private Memberships $memberships,
        private AuditLogger $audit,
        private Authorizer $authorizer,
    ) {}

    /** @param list<string> $roleIds */
    public function __invoke(string $actorId, string $organizationId, string $establishmentId, string $targetUserId, array $roleIds): void
    {
        if ($this->memberships->establishmentMember($establishmentId, $targetUserId) === null) {
            throw new BusinessRuleViolation('member_not_found', 'Ce membre n’appartient pas à l’établissement.', 404);
        }

        $this->guard->assertCanManageMember($actorId, $organizationId, $establishmentId, $targetUserId);

        $roles = Role::query()->assignableIn($establishmentId)->whereIn('id', $roleIds)->get();

        if ($roles->count() !== count(array_unique($roleIds))) {
            throw new BusinessRuleViolation('role_not_assignable', 'Un des rôles ne peut pas être attribué dans cet établissement.', 422);
        }

        foreach ($roles as $role) {
            $this->guard->assertGrantable($actorId, $establishmentId, $role);
        }

        DB::transaction(function () use ($actorId, $organizationId, $establishmentId, $targetUserId, $roles): void {
            $before = Role::query()
                ->whereIn('id', UserRole::query()->where('user_id', $targetUserId)->where('establishment_id', $establishmentId)->select('role_id'))
                ->orderBy('key')->pluck('key')->all();

            UserRole::query()->where('user_id', $targetUserId)->where('establishment_id', $establishmentId)->delete();

            foreach ($roles as $role) {
                UserRole::query()->create([
                    'user_id' => $targetUserId,
                    'role_id' => $role->id,
                    'organization_id' => $organizationId,
                    'establishment_id' => $establishmentId,
                    'granted_by' => $actorId,
                ]);
            }

            $this->audit->record(
                'member.roles_changed', 'user', $targetUserId, $organizationId, $establishmentId,
                ['roles' => $before], ['roles' => $roles->pluck('key')->sort()->values()->all()], $actorId,
            );
        });

        $this->authorizer->flush();
    }
}
