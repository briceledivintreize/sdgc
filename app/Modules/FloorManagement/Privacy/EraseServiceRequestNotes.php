<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Privacy;

use App\Support\Privacy\ErasureScope;
use App\Support\Privacy\ErasureTask;
use Illuminate\Support\Facades\DB;

/** R197 : remarques des demandes passées depuis les sessions client du périmètre. */
final readonly class EraseServiceRequestNotes implements ErasureTask
{
    public function name(): string
    {
        return 'service_requests';
    }

    public function erase(ErasureScope $scope): int
    {
        if ($scope->customerSessionIds === []) {
            return 0;
        }

        return DB::table('service_requests')->whereIn('customer_session_id', $scope->customerSessionIds)
            ->whereNotNull('note')->update(['note' => null]);
    }
}
