<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Data;

/** Commande vue par la facturation (docs/11-finance.md R130, R131). */
final readonly class BillableOrder
{
    public function __construct(
        public string $id,
        public string $number,
        public string $tableId,
        public string $tableSessionId,
        public string $status,
        public bool $isTest,
        public int $subtotal,
        public int $taxTotal,
        public int $discountTotal,
        public int $total,
        public string $currency,
        public string $submittedAt,
    ) {}

    /** R130 : acceptée ou plus avancée, ni refusée, ni annulée, ni de test. */
    public function isBillable(): bool
    {
        return ! $this->isTest && ! in_array($this->status, ['submitted', 'rejected', 'cancelled'], true);
    }

    /** R131 : une commande annulée après coup ne compte plus dans le montant dû. */
    public function countsInDue(): bool
    {
        return ! in_array($this->status, ['rejected', 'cancelled'], true);
    }
}
