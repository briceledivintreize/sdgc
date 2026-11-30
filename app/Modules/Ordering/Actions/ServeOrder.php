<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Billing\Contracts\OrderSettlement;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\Ordering\Models\DeliveryAssignment;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderItemStatus;
use App\Modules\Ordering\States\OrderStatus;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Service à table (cahier §7.2, §7.5 ; R111 à R116) : affectation, prise en charge,
 * confirmation de livraison par ligne. « Servie » n'arrive que par confirmation du
 * serveur, jamais parce que la cuisine a terminé.
 */
final readonly class ServeOrder
{
    /** Statuts où une commande peut être affectée à un serveur. */
    private const SERVICEABLE = [
        OrderStatus::Accepted, OrderStatus::OnHold, OrderStatus::InPreparation, OrderStatus::PartiallyReady,
        OrderStatus::Ready, OrderStatus::OutForDelivery, OrderStatus::PartiallyDelivered,
    ];

    public function __construct(
        private OrderWorkflow $workflow,
        private Authorizer $authorizer,
        private RoleAssignments $roles,
        private Notifier $notifier,
        private TenantContext $tenant,
        private OrderSettlement $settlement,
    ) {}

    /** R111 : affecter (ou s'affecter) une commande. L'appelant a vérifié la permission. */
    public function assign(string $orderId, string $actorId, string $waiterId): Order
    {
        if (! $this->isWaiter($waiterId)) {
            throw new BusinessRuleViolation(
                'delivery_assignee_invalid',
                'Cette personne ne peut pas servir : choisissez un membre actif autorisé à confirmer les livraisons.',
                422,
            );
        }

        return DB::transaction(function () use ($orderId, $actorId, $waiterId): Order {
            $order = $this->lockServiceable($orderId);

            if ($order->activeAssignment?->assigned_user_id === $waiterId) {
                return $order;
            }

            $this->replaceAssignment($order, $actorId, $waiterId);
            $this->workflow->timeline(
                $order, 'delivery_assigned', $order->status, $order->status, Actor::staff($actorId), null,
                ['user_id' => $waiterId],
            );
            $this->workflow->commit($order, 'DeliveryAssigned', 'DeliveryAssigned', false, ['by' => $actorId, 'user_id' => $waiterId]);

            if ($waiterId !== $actorId) {
                $this->notifier->notifyUsers($order->organization_id, $order->establishment_id, [$waiterId], 'delivery_assigned', self::summary($order));
            }

            return $order;
        });
    }

    /** R112 : prise en charge (facultative) ; « en cours de service » si tout est prêt. */
    public function pickUp(string $orderId, string $userId): Order
    {
        return DB::transaction(function () use ($orderId, $userId): Order {
            $order = $this->lockServiceable($orderId);
            $this->assertNotOnHold($order);

            if ($order->items->every(fn (OrderItem $i): bool => $i->status !== OrderItemStatus::Ready)) {
                throw new BusinessRuleViolation('nothing_to_serve', 'Aucune ligne de cette commande n’est prête à servir.', 409);
            }

            $assignment = $order->activeAssignment;
            $alreadyPicked = $assignment?->status === 'picked_up' && $assignment->assigned_user_id === $userId;
            $statusChanged = $order->status === OrderStatus::Ready;

            // Idempotente : rien de neuf si ce serveur l'a déjà prise et qu'elle n'est pas devenue prête depuis.
            if ($alreadyPicked && ! $statusChanged) {
                return $order;
            }

            if ($assignment === null || $assignment->assigned_user_id !== $userId) {
                $assignment = $this->replaceAssignment($order, $userId, $userId);
            }

            $assignment->status = 'picked_up';
            $assignment->picked_up_at ??= now();
            $assignment->save();

            if ($statusChanged) {
                $this->workflow->transition($order, OrderStatus::OutForDelivery, Actor::staff($userId));
            }

            $this->workflow->timeline($order, 'picked_up', $order->status, $order->status, Actor::staff($userId));
            $this->workflow->commit($order, 'DeliveryPickedUp', 'DeliveryAssigned', $statusChanged, ['by' => $userId]);

            return $order;
        });
    }

    /**
     * R113 à R115 : confirmation de livraison, par ligne. Sans sélection : toutes les
     * lignes prêtes. Idempotente pour les lignes déjà servies.
     *
     * @param  list<string>|null  $itemIds
     */
    public function deliver(string $orderId, string $userId, ?array $itemIds = null): Order
    {
        return DB::transaction(function () use ($orderId, $userId, $itemIds): Order {
            $order = $this->lockServiceable($orderId);
            $this->assertNotOnHold($order);

            $selected = $itemIds === null
                ? $order->items
                : $order->items->filter(fn (OrderItem $i): bool => in_array($i->id, $itemIds, true));

            if ($itemIds !== null && $selected->count() !== count(array_unique($itemIds))) {
                throw new BusinessRuleViolation('item_not_found', 'Une des lignes indiquées n’appartient pas à cette commande.', 404);
            }

            if ($itemIds !== null) {
                $notReady = $selected->filter(fn (OrderItem $i): bool => ! in_array($i->status, [OrderItemStatus::Ready, OrderItemStatus::Delivered], true));

                if ($notReady->isNotEmpty()) {
                    throw new BusinessRuleViolation(
                        'item_not_ready',
                        'Seules les lignes prêtes peuvent être servies.',
                        409,
                        ['item_ids' => array_values($notReady->pluck('id')->all())],
                    );
                }
            }

            /** @var list<OrderItem> $changing */
            $changing = array_values($selected->filter(fn (OrderItem $i): bool => $i->status === OrderItemStatus::Ready)->all());

            if ($changing === []) {
                if ($itemIds === null && $order->items->every(fn (OrderItem $i): bool => $i->status !== OrderItemStatus::Delivered)) {
                    throw new BusinessRuleViolation('nothing_to_serve', 'Aucune ligne de cette commande n’est prête à servir.', 409);
                }

                return $order;
            }

            $now = now();

            foreach ($changing as $item) {
                $item->status = OrderItemStatus::Delivered;
                $item->delivered_at = $now;
                $item->save();
            }

            $actor = Actor::staff($userId);
            $this->workflow->syncDerivedStatus($order, $actor);

            // Le serveur qui sert est celui qui a la commande : l'historique des livraisons le montre.
            $assignment = $order->activeAssignment;

            if ($assignment === null || $assignment->assigned_user_id !== $userId) {
                $assignment = $this->replaceAssignment($order, $userId, $userId);
            }

            if ($order->status === OrderStatus::Delivered) {
                $assignment->status = 'delivered';
                $assignment->delivered_at = $now;
                $assignment->save();
            }

            // R132 : servie ET payée (addition réglée avant la fin du service) : clôturée.
            if ($order->status === OrderStatus::Delivered && $this->settlement->isSettled($order->id)) {
                $this->workflow->transition($order, OrderStatus::Closed, $actor);
                $order->completed_at = $now;
            }

            $ids = array_map(fn (OrderItem $i): string => $i->id, $changing);
            $this->workflow->timeline(
                $order, 'items_delivered', $order->status, $order->status, $actor, null, ['item_ids' => $ids, 'count' => count($ids)],
            );
            $this->workflow->commit($order, 'OrderItemsDelivered', 'OrderDelivered', true, ['by' => $userId, 'item_ids' => $ids]);

            return $order;
        });
    }

    /** @return array<string, scalar|null> */
    public static function summary(Order $order): array
    {
        return [
            'order_id' => $order->id,
            'number' => $order->displayNumber(),
            'table_id' => $order->table_id,
        ];
    }

    private function lockServiceable(string $orderId): Order
    {
        $order = $this->workflow->lock($orderId);
        $order->load('activeAssignment');

        if (! in_array($order->status, self::SERVICEABLE, true)) {
            throw new BusinessRuleViolation(
                'order_not_serviceable',
                'Cette commande ne peut pas être servie dans son état actuel.',
                409,
                ['status' => $order->status->value],
            );
        }

        return $order;
    }

    private function assertNotOnHold(Order $order): void
    {
        if ($order->status === OrderStatus::OnHold) {
            throw new BusinessRuleViolation('order_on_hold', 'Cette commande est en attente : reprenez-la avant de la servir.', 409);
        }
    }

    private function replaceAssignment(Order $order, string $actorId, string $waiterId): DeliveryAssignment
    {
        $now = now();
        $current = $order->activeAssignment;

        if ($current !== null) {
            $current->status = 'released';
            $current->released_at = $now;
            $current->save();
        }

        $assignment = DeliveryAssignment::query()->create([
            'establishment_id' => $order->establishment_id,
            'order_id' => $order->id,
            'assigned_user_id' => $waiterId,
            'assigned_by' => $actorId,
            'status' => 'assigned',
            'assigned_at' => $now,
        ]);
        $order->setRelation('activeAssignment', $assignment);

        return $assignment;
    }

    private function isWaiter(string $userId): bool
    {
        $establishmentId = $this->tenant->requireEstablishmentId();

        return in_array($userId, $this->roles->staffCandidates($this->tenant->requireOrganizationId(), $establishmentId), true)
            && $this->authorizer->can($userId, Permission::DeliveryConfirm, $establishmentId);
    }
}
