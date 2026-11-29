<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Roles\RoleGuard;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/** Désactive ou réactive un membre (règle R10). Un membre désactivé perd tout accès. */
final readonly class SetMemberStatus
{
    public function __construct(
        private RoleGuard $guard,
        private Memberships $memberships,
        private AuditLogger $audit,
        private Authorizer $authorizer,
    ) {}

    public function __invoke(string $actorId, string $organizationId, string $establishmentId, string $targetUserId, MemberStatus $status): void
    {
        $member = $this->memberships->establishmentMember($establishmentId, $targetUserId)
            ?? throw new BusinessRuleViolation('member_not_found', 'Ce membre n’appartient pas à l’établissement.', 404);

        $this->guard->assertCanManageMember($actorId, $organizationId, $establishmentId, $targetUserId);

        if ($member->status === $status) {
            return;
        }

        DB::transaction(function () use ($actorId, $organizationId, $establishmentId, $targetUserId, $status, $member): void {
            $this->memberships->setEstablishmentMemberStatus($establishmentId, $targetUserId, $status);

            $this->audit->record(
                $status === MemberStatus::Disabled ? 'member.disabled' : 'member.enabled',
                'user', $targetUserId, $organizationId, $establishmentId,
                ['status' => $member->status->value], ['status' => $status->value], $actorId,
            );
        });

        $this->authorizer->flush();
    }
}
