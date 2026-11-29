<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

use App\Modules\Tenancy\Data\OrganizationData;

interface Organizations
{
    public function find(string $organizationId): ?OrganizationData;

    /** Crée l'organisation ; son propriétaire en devient membre actif. */
    public function create(string $name, string $ownerUserId): OrganizationData;

    /**
     * @param  list<string>  $organizationIds
     * @return array<string, OrganizationData>
     */
    public function findMany(array $organizationIds): array;
}
