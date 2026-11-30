<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/*
| Phase 3 : permissions catalog.view, catalog.manage, products.toggle_availability,
| taxes.manage (docs/07-catalogue.md §2).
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
