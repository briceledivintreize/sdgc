<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Privacy;

use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * R187 : sessions client terminées ou expirées depuis plus de 30 jours, supprimées.
 * Les commandes et demandes perdent seulement ce lien (ON DELETE SET NULL).
 */
final readonly class PurgeCustomerSessions implements RetentionTask
{
    public function name(): string
    {
        return 'customer_sessions';
    }

    public function run(RetentionPolicy $policy, bool $dryRun): int
    {
        $sessions = DB::table('customer_sessions')
            ->whereRaw('coalesce(ended_at, expires_at) < ?', [$policy->sessionsBefore])
            ->where(fn (Builder $q) => $q->where('status', 'ended')->orWhere('expires_at', '<', now()));

        return $dryRun ? $sessions->count() : $sessions->delete();
    }
}
