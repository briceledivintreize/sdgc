<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Acceptation d'une invitation (règles R15, R16). */
final readonly class AcceptInvitation
{
    public function __construct(
        private Memberships $memberships,
        private AuditLogger $audit,
        private Authorizer $authorizer,
        private TenantContext $context,
    ) {}

    public function __invoke(User $user, string $plainToken): Invitation
    {
        return DB::transaction(function () use ($user, $plainToken): Invitation {
            $invitation = $this->findPendingForUpdate($plainToken);

            if (! $user->matchesIdentifier($invitation->email, $invitation->phone)) {
                throw new BusinessRuleViolation(
                    'invitation_identity_mismatch',
                    'Cette invitation est destinée à un autre e-mail ou téléphone que celui de votre compte.',
                    403,
                );
            }

            if (! $user->isActive()) {
                throw new BusinessRuleViolation('account_disabled', 'Votre compte est désactivé.', 403);
            }

            $this->memberships->ensureOrganizationMember($invitation->organization_id, $user->id);
            $this->memberships->ensureEstablishmentMember($invitation->organization_id, $invitation->establishment_id, $user->id);

            UserRole::query()->firstOrCreate(
                [
                    'user_id' => $user->id,
                    'role_id' => $invitation->role_id,
                    'organization_id' => $invitation->organization_id,
                    'establishment_id' => $invitation->establishment_id,
                ],
                ['granted_by' => $invitation->invited_by],
            );

            $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();

            $this->audit->record(
                'invitation.accepted', 'invitation', $invitation->id,
                $invitation->organization_id, $invitation->establishment_id,
                null, ['user_id' => $user->id, 'role_id' => $invitation->role_id], $user->id,
            );

            $this->authorizer->flush();

            return $invitation;
        });
    }

    /**
     * Recherche par hash du jeton secret, hors contexte tenant : le secret lui-même
     * désigne l'établissement (TenantContext::withoutScope justifié).
     */
    public function findPendingForUpdate(string $plainToken): Invitation
    {
        $invitation = $this->context->withoutScope(
            fn (): ?Invitation => SecretToken::isWellFormed($plainToken)
                ? Invitation::query()->where('token_hash', SecretToken::hash($plainToken))->lockForUpdate()->first()
                : null,
        ) ?? throw new BusinessRuleViolation('invitation_not_found', 'Invitation introuvable.', 404);

        match ($invitation->status()) {
            'accepted' => throw new BusinessRuleViolation('invitation_already_used', 'Cette invitation a déjà été utilisée.', 409),
            'revoked' => throw new BusinessRuleViolation('invitation_revoked', 'Cette invitation a été annulée.', 410),
            'expired' => throw new BusinessRuleViolation('invitation_expired', 'Cette invitation a expiré. Demandez-en une nouvelle.', 410),
            default => null,
        };

        return $invitation;
    }
}
