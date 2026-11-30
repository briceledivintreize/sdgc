<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/*
| Phase 4 : permissions orders.view et orders.toggle_acceptance (docs/08-commandes.md §2).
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
