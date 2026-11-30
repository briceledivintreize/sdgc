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
        public string $locale = 'fr',
        public string $currency = 'XAF',
        public string $orderAcceptanceStatus = 'paused',
        public string $timezone = 'UTC',
    ) {}

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function acceptsOrders(): bool
    {
        return $this->isActive() && $this->orderAcceptanceStatus === 'open';
    }
}
