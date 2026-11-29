<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Contracts;

use App\Modules\Establishments\Data\EstablishmentData;
use App\Modules\Establishments\Data\EstablishmentSettings;

interface EstablishmentDirectory
{
    public function find(string $establishmentId): ?EstablishmentData;

    public function settings(string $establishmentId): EstablishmentSettings;

    /**
     * @param  list<string>  $organizationIds
     * @return list<string>
     */
    public function idsInOrganizations(array $organizationIds): array;
}
