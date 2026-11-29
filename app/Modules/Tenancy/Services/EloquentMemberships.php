<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;
use App\Modules\Tenancy\Data\MemberData;
use App\Modules\Tenancy\Models\EstablishmentMember;
use App\Modules\Tenancy\Models\OrganizationMember;

final class EloquentMemberships implements Memberships
{
    public function isActiveOrganizationMember(string $organizationId, string $userId): bool
    {
        return OrganizationMember::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->where('status', MemberStatus::Active)
            ->exists();
    }

    public function isActiveEstablishmentMember(string $establishmentId, string $userId): bool
    {
        return EstablishmentMember::query()
            ->where('establishment_id', $establishmentId)
            ->where('user_id', $userId)
            ->where('status', MemberStatus::Active)
            ->exists();
    }

    public function ensureOrganizationMember(string $organizationId, string $userId): void
    {
        OrganizationMember::query()->updateOrCreate(
            ['organization_id' => $organizationId, 'user_id' => $userId],
            ['status' => MemberStatus::Active],
        );
    }

    public function ensureEstablishmentMember(string $organizationId, string $establishmentId, string $userId): void
    {
        EstablishmentMember::query()->updateOrCreate(
            ['establishment_id' => $establishmentId, 'user_id' => $userId],
            ['organization_id' => $organizationId, 'status' => MemberStatus::Active],
        );
    }

    public function establishmentMembers(string $establishmentId): array
    {
        return array_values(EstablishmentMember::query()
            ->where('establishment_id', $establishmentId)
            ->orderBy('created_at')
            ->get()
            ->map(fn (EstablishmentMember $member): MemberData => self::toData($member))
            ->all());
    }

    public function establishmentMember(string $establishmentId, string $userId): ?MemberData
    {
        $member = EstablishmentMember::query()
            ->where('establishment_id', $establishmentId)
            ->where('user_id', $userId)
            ->first();

        return $member === null ? null : self::toData($member);
    }

    public function setEstablishmentMemberStatus(string $establishmentId, string $userId, MemberStatus $status): void
    {
        EstablishmentMember::query()
            ->where('establishment_id', $establishmentId)
            ->where('user_id', $userId)
            ->update(['status' => $status, 'updated_at' => now()]);
    }

    public function activeOrganizationIdsOf(string $userId): array
    {
        /** @var list<string> */
        return OrganizationMember::query()
            ->where('user_id', $userId)
            ->where('status', MemberStatus::Active)
            ->pluck('organization_id')
            ->all();
    }

    public function activeEstablishmentIdsOf(string $userId): array
    {
        /** @var list<string> */
        return EstablishmentMember::query()
            ->where('user_id', $userId)
            ->where('status', MemberStatus::Active)
            ->pluck('establishment_id')
            ->all();
    }

    private static function toData(EstablishmentMember $member): MemberData
    {
        return new MemberData(
            $member->user_id,
            $member->establishment_id,
            $member->status,
            $member->created_at->toDateTimeImmutable(),
        );
    }
}
