<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Accounts\Identifier;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\RoleGuard;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Security\SecretToken;
use Illuminate\Support\Facades\DB;

/** Invitation d'une personne dans l'établissement (règles R8, R9, R12, R13, R17). */
final readonly class CreateInvitation
{
    public function __construct(
        private RoleGuard $guard,
        private Memberships $memberships,
        private AuditLogger $audit,
    ) {}

    /** @return array{invitation: Invitation, token: string} */
    public function __invoke(string $actorId, string $organizationId, string $establishmentId, Identifier $target, string $roleId): array
    {
        $role = Role::query()->assignableIn($establishmentId)->find($roleId)
            ?? throw new BusinessRuleViolation('role_not_assignable', 'Ce rôle ne peut pas être attribué dans cet établissement.', 422);

        $this->guard->assertGrantable($actorId, $establishmentId, $role);
        $this->assertNotAlreadyMember($organizationId, $establishmentId, $target);

        return DB::transaction(function () use ($actorId, $organizationId, $establishmentId, $target, $role): array {
            // R17 : une invitation en attente pour la même cible est remplacée.
            Invitation::query()
                ->where($target->lookup()['column'], $target->lookup()['value'])
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $token = SecretToken::generate();

            $invitation = Invitation::query()->create([
                'email' => $target->email,
                'phone' => $target->phone,
                'role_id' => $role->id,
                'token_hash' => $token->hash,
                'invited_by' => $actorId,
                'expires_at' => now()->addDays((int) config('platform.invitation_ttl_days', 7)),
            ]);

            $this->audit->record('invitation.created', 'invitation', $invitation->id, $organizationId, $establishmentId, null, [
                'target' => $invitation->target(),
                'role' => $role->key,
                'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
            ], $actorId);

            return ['invitation' => $invitation, 'token' => $token->plain];
        });
    }

    private function assertNotAlreadyMember(string $organizationId, string $establishmentId, Identifier $target): void
    {
        $lookup = $target->lookup();
        $user = User::query()->where($lookup['column'], $lookup['value'])->first();

        if ($user === null) {
            return;
        }

        $isMember = $this->memberships->isActiveEstablishmentMember($establishmentId, $user->id)
            || UserRole::query()->where('user_id', $user->id)->where('organization_id', $organizationId)->whereNull('establishment_id')->exists();

        if ($isMember) {
            throw new BusinessRuleViolation('already_member', 'Cette personne fait déjà partie de l’équipe.', 409);
        }
    }
}
