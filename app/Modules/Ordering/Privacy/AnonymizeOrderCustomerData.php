<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Privacy;

use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * R185 : 90 jours après la fin d'une commande, nom, téléphone et remarques disparaissent.
 * Montants, taxes, numéros et dates restent (R186). Requêtes directes, tous établissements :
 * tâche de plateforme, hors contexte tenant.
 */
final readonly class AnonymizeOrderCustomerData implements RetentionTask
{
    public function name(): string
    {
        return 'orders';
    }

    public function run(RetentionPolicy $policy, bool $dryRun): int
    {
        $orders = self::expired($policy)->where(fn (Builder $q) => $q
            ->whereNotNull('customer_name')->orWhereNotNull('customer_phone')->orWhereNotNull('customer_note'));
        $items = DB::table('order_items')->whereNotNull('note')
            ->whereIn('order_id', self::expired($policy)->select('id'));

        if ($dryRun) {
            return $orders->count() + $items->count();
        }

        return $orders->update(['customer_name' => null, 'customer_phone' => null, 'customer_note' => null])
            + $items->update(['note' => null]);
    }

    /** Commandes terminées (ou restées en suspens) avant l'échéance. */
    private static function expired(RetentionPolicy $policy): Builder
    {
        return DB::table('orders')
            ->whereRaw('coalesce(completed_at, delivered_at, cancelled_at, submitted_at) < ?', [$policy->customerDataBefore]);
    }
}
