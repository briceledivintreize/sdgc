<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

use App\Modules\Tenancy\Data\MemberData;

/**
 * Adhésions aux organisations et aux établissements. Les adhésions sont distinctes
 * des rôles (docs/05-roles-permissions.md §1).
 */
interface Memberships
{
    public function isActiveOrganizationMember(string $organizationId, string $userId): bool;

    public function isActiveEstablishmentMember(string $establishmentId, string $userId): bool;

    /** Crée l'adhésion ou la réactive. */
    public function ensureOrganizationMember(string $organizationId, string $userId): void;

    /** Crée l'adhésion ou la réactive. */
    public function ensureEstablishmentMember(string $organizationId, string $establishmentId, string $userId): void;

    /** @return list<MemberData> */
    public function establishmentMembers(string $establishmentId): array;

    public function establishmentMember(string $establishmentId, string $userId): ?MemberData;

    public function setEstablishmentMemberStatus(string $establishmentId, string $userId, MemberStatus $status): void;

    /** @return list<string> */
    public function activeOrganizationIdsOf(string $userId): array;

    /** @return list<string> */
    public function activeEstablishmentIdsOf(string $userId): array;
}
