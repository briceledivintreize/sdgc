<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Privacy;

use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Illuminate\Support\Facades\DB;

/** R185 : la remarque libre d'une demande (appel, addition) disparaît après 90 jours. */
final readonly class AnonymizeServiceRequestNotes implements RetentionTask
{
    public function name(): string
    {
        return 'service_requests';
    }

    public function run(RetentionPolicy $policy, bool $dryRun): int
    {
        $requests = DB::table('service_requests')->whereNotNull('note')->where('created_at', '<', $policy->customerDataBefore);

        return $dryRun ? $requests->count() : $requests->update(['note' => null]);
    }
}
