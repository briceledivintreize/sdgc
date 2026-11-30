<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Data;

/** Commande vue par les autres modules (chat, R157). */
final readonly class OrderRef
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $establishmentId,
        public string $number,
        public string $status,
        public string $tableId,
        public ?string $customerSessionId,
        /** Fin de vie de la commande : servie, clôturée, refusée ou annulée ; null si en cours. */
        public ?string $finishedAt,
    ) {}
}
