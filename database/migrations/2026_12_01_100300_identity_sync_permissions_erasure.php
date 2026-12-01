<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/*
| Décision D7 : permission customers.erase, effacement sur demande des données d'un
| client (docs/15-donnees-personnelles.md R197).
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
