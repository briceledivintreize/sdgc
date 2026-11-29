<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Events;

/** Événement métier du cahier §15.3 (diffusé en temps réel à partir de la Phase 5). */
final readonly class TableSessionOpened
{
    public function __construct(
        public string $tableSessionId,
        public string $tableId,
        public string $establishmentId,
        public string $organizationId,
    ) {}
}
