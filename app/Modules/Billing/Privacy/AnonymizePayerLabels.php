<?php

declare(strict_types=1);

namespace App\Modules\Billing\Privacy;

use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Illuminate\Support\Facades\DB;

/**
 * R185, R186 : le nom du payeur disparaît après 90 jours ; le paiement lui-même (montant,
 * mode, référence, auteur) est conservé 10 ans.
 */
final readonly class AnonymizePayerLabels implements RetentionTask
{
    public function name(): string
    {
        return 'payments';
    }

    public function run(RetentionPolicy $policy, bool $dryRun): int
    {
        $payments = DB::table('payments')->whereNotNull('payer_label')
            ->where('paid_at', '<', $policy->customerDataBefore);

        return $dryRun ? $payments->count() : $payments->update(['payer_label' => null]);
    }
}
