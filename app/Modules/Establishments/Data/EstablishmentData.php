<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Data;

final readonly class EstablishmentData
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $name,
        public string $slug,
        public string $status,
    ) {}
}
