<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Actions;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\Actor;
use App\Modules\Ordering\Services\OrderWorkflow;
use App\Modules\Ordering\States\OrderStatus;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Signalement des retards (cahier §7.6 ; R104, R105, scénario 18). Lancé chaque
 * minute par la tâche planifiée `orders:flag-late`. Chaque seuil n'est signalé
 * qu'une fois par commande : la tâche peut être relancée sans effet de bord.
 */
final readonly class FlagLateOrders
{
    public function __construct(
        private OrderWorkflow $workflow,
        private EstablishmentDirectory $establishments,
        private TenantContext $tenant,
    ) {}

    /** @return int nombre de seuils signalés */
    public function __invoke(): int
    {
        $now = CarbonImmutable::now();
        $statuses = array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::lateCandidates());

        // Tâche système, tous établissements : chaque requête ci-dessous filtre
        // explicitement par établissement (aucune donnée n'est exposée).
        return $this->tenant->withoutScope(function () use ($now, $statuses): int {
            $establishmentIds = Order::query()
                ->whereIn('status', $statuses)
                ->whereNull('late_alerted_at')
                ->where('submitted_at', '<=', $now->subMinute())
                ->distinct()
                ->pluck('establishment_id')
                ->map(fn (mixed $id): string => (string) $id)
                ->all();

            $flagged = 0;

            foreach ($establishmentIds as $establishmentId) {
                $settings = $this->establishments->settings($establishmentId);
                $warningBefore = $now->subMinutes($settings->lateWarningMinutes);
                $alertBefore = $now->subMinutes($settings->lateAlertMinutes);

                $candidateIds = Order::query()
                    ->where('establishment_id', $establishmentId)
                    ->whereIn('status', $statuses)
                    ->whereNull('late_alerted_at')
                    ->where('submitted_at', '<=', $warningBefore)
                    ->orderBy('submitted_at')
                    ->limit(500)
                    ->pluck('id')
                    ->map(fn (mixed $id): string => (string) $id)
                    ->all();

                foreach ($candidateIds as $orderId) {
                    $flagged += $this->flag($orderId, $now, $warningBefore, $alertBefore);
                }
            }

            return $flagged;
        });
    }

    private function flag(string $orderId, CarbonImmutable $now, CarbonImmutable $warningBefore, CarbonImmutable $alertBefore): int
    {
        return DB::transaction(function () use ($orderId, $now, $warningBefore, $alertBefore): int {
            $order = $this->workflow->lock($orderId);

            // État relu sous verrou : la commande a pu avancer depuis la sélection.
            if (! in_array($order->status, OrderStatus::lateCandidates(), true)) {
                return 0;
            }

            $kind = match (true) {
                $order->late_alerted_at === null && $order->submitted_at->lessThanOrEqualTo($alertBefore) => 'late_alert',
                $order->late_warned_at === null && $order->submitted_at->lessThanOrEqualTo($warningBefore) => 'late_warning',
                default => null,
            };

            if ($kind === null) {
                return 0;
            }

            $stamp = now();

            if ($kind === 'late_alert') {
                $order->late_alerted_at = $stamp;
            }

            $order->late_warned_at ??= $stamp;
            $minutes = (int) floor($order->submitted_at->diffInMinutes($now, true));

            $this->workflow->timeline($order, $kind, $order->status, $order->status, Actor::system(), null, ['minutes' => $minutes]);
            $this->workflow->commit($order, 'OrderLate', 'OrderLate', false, ['level' => $kind, 'minutes' => $minutes]);

            return 1;
        });
    }
}
