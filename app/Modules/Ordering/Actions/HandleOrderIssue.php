<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\KitchenBar\Contracts\StationAccess;
use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderIssue;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderStatus;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Signalement d'un article manquant ou d'une erreur, et sa résolution (cahier §7.5 ;
 * R117, R118). Le signalement ne modifie pas la commande : il alerte et il est tracé.
 */
final readonly class HandleOrderIssue
{
    public function __construct(
        private OrderWorkflow $workflow,
        private Notifier $notifier,
        private StationAccess $stations,
    ) {}

    public function report(string $orderId, string $userId, ?string $itemId, string $kind, ?string $note): OrderIssue
    {
        return DB::transaction(function () use ($orderId, $userId, $itemId, $kind, $note): OrderIssue {
            $order = $this->workflow->lock($orderId);

            if (in_array($order->status, [OrderStatus::Submitted, OrderStatus::Rejected], true)) {
                throw new BusinessRuleViolation(
                    'order_not_serviceable',
                    'On ne signale un problème que sur une commande acceptée.',
                    409,
                    ['status' => $order->status->value],
                );
            }

            $item = $itemId === null ? null : ($order->items->firstWhere('id', $itemId) ?? throw new NotFoundHttpException);

            $issue = OrderIssue::query()->create([
                'establishment_id' => $order->establishment_id,
                'order_id' => $order->id,
                'order_item_id' => $item?->id,
                'kind' => $kind,
                'note' => $note,
                'status' => 'open',
                'reported_by' => $userId,
            ]);

            $this->workflow->timeline(
                $order, 'issue_reported', $order->status, $order->status, Actor::staff($userId), $note,
                ['issue_id' => $issue->id, 'kind' => $kind, 'item_id' => $item?->id],
            );
            $this->workflow->commit($order, 'OrderIssueReported', 'OrderIssueReported', false, [
                'by' => $userId, 'issue_id' => $issue->id, 'kind' => $kind, 'item_id' => $item?->id,
            ]);

            // R124 : responsables, plus le personnel du poste de la ligne concernée.
            $stationStaff = $item?->preparation_station_id === null
                ? []
                : $this->stations->assignedUserIds($order->establishment_id, $item->preparation_station_id);

            $this->notifier->notifyHolders(
                $order->organization_id, $order->establishment_id, Permission::OrdersAccept, 'order_issue',
                [...ServeOrder::summary($order), 'kind' => $kind],
                array_values(array_diff($stationStaff, [$userId])),
            );

            return $issue;
        });
    }

    public function resolve(string $issueId, string $userId, ?string $note): OrderIssue
    {
        $orderId = Str::isUuid($issueId) ? OrderIssue::query()->whereKey($issueId)->value('order_id') : null;

        if (! is_string($orderId)) {
            throw new NotFoundHttpException;
        }

        return DB::transaction(function () use ($orderId, $issueId, $userId, $note): OrderIssue {
            $order = $this->workflow->lock($orderId);
            $issue = OrderIssue::query()->lockForUpdate()->findOrFail($issueId);

            if ($issue->status === 'resolved') {
                return $issue;
            }

            $issue->status = 'resolved';
            $issue->resolved_by = $userId;
            $issue->resolution_note = $note;
            $issue->resolved_at = now();
            $issue->save();

            $this->workflow->timeline(
                $order, 'issue_resolved', $order->status, $order->status, Actor::staff($userId), $note,
                ['issue_id' => $issue->id],
            );
            $this->workflow->commit($order, 'OrderIssueResolved', 'OrderIssueResolved', false, ['by' => $userId, 'issue_id' => $issue->id]);

            return $issue;
        });
    }

    /** Renvoie la commande d'un signalement, avec ses relations, pour la réponse HTTP. */
    public static function orderOf(OrderIssue $issue): Order
    {
        return Order::query()->findOrFail($issue->order_id);
    }
}
