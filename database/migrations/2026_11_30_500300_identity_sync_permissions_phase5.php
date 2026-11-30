<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/*
| Phase 5 : permissions orders.accept, orders.hold, orders.prioritize, orders.cancel,
| kds.operate et kds.all_stations (docs/09-operations-temps-reel.md §2).
*/
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('sgdc:sync-permissions');
    }

    public function down(): void
    {
        //
    }
};
