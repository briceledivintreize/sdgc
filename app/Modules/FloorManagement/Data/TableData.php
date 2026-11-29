<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Data;

final readonly class TableData
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $establishmentId,
        public string $areaId,
        public string $areaName,
        public string $displayName,
        public string $type,
        public string $status,
        /** Libellé du type, imprimé sur le support QR (« Table », « Comptoir »…). */
        public string $typeLabel = 'Table',
    ) {}

    public function isOutOfService(): bool
    {
        return $this->status === 'out_of_service';
    }
}
