<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Events;

/**
 * Émis DANS la transaction de clôture : les écouteurs synchrones (ex. expiration
 * des sessions client, règle R30) s'appliquent atomiquement avec la clôture.
 */
final readonly class TableSessionClosed
{
    public function __construct(
        public string $tableSessionId,
        public string $tableId,
        public string $establishmentId,
        public string $organizationId,
    ) {}
}
