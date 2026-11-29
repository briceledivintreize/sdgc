<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

final readonly class RevokeInvitation
{
    public function __construct(private AuditLogger $audit) {}

    public function __invoke(string $actorId, string $invitationId): void
    {
        DB::transaction(function () use ($actorId, $invitationId): void {
            // Scope tenant actif : une invitation d'un autre établissement est introuvable.
            $invitation = Invitation::query()->lockForUpdate()->find($invitationId)
                ?? throw new BusinessRuleViolation('invitation_not_found', 'Invitation introuvable.', 404);

            if ($invitation->status() !== 'pending') {
                throw new BusinessRuleViolation('invitation_not_pending', 'Cette invitation n’est plus en attente.', 409);
            }

            $invitation->forceFill(['revoked_at' => now()])->save();

            $this->audit->record(
                'invitation.revoked', 'invitation', $invitation->id,
                $invitation->organization_id, $invitation->establishment_id,
                ['target' => $invitation->target()], null, $actorId,
            );
        });
    }
}
