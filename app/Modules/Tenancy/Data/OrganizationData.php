<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

final readonly class OrganizationData
{
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public string $ownerUserId,
        public string $status,
    ) {}
}
