<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Contracts;

use App\Modules\Establishments\Data\EstablishmentData;

interface EstablishmentDirectory
{
    public function find(string $establishmentId): ?EstablishmentData;

    /**
     * @param  list<string>  $organizationIds
     * @return list<string>
     */
    public function idsInOrganizations(array $organizationIds): array;
}
