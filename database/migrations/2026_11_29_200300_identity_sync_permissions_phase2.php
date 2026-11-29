<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/*
| Phase 2 : permissions floor.view, floor.manage, tables.operate, qr.manage
| (docs/06-salle-tables-qr.md §2).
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
