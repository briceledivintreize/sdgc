<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Contracts;

use App\Modules\Ordering\Data\BillableOrder;

/** Commandes pour la facturation, dans l'établissement du contexte tenant (R128 à R132). */
interface OrderBillingSource
{
    /**
     * Commandes facturables d'une session de table (R130).
     *
     * @return list<BillableOrder>
     */
    public function billableForSession(string $tableSessionId): array;

    /**
     * @param  list<string>  $orderIds
     * @return array<string, BillableOrder>
     */
    public function find(array $orderIds): array;

    /**
     * R132 : les commandes servies d'une addition payée passent « clôturées ».
     *
     * @param  list<string>  $orderIds
     */
    public function closeDeliveredOrders(array $orderIds, string $actorUserId): void;
}
