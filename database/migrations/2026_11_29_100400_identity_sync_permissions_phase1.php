<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/*
| Crée les permissions et les 9 rôles système (docs/05-roles-permissions.md).
| Chaque phase qui ajoute des permissions ajoute une migration de ce type.
*/
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('sgdc:sync-permissions');
    }

    public function down(): void
    {
        // Les données de catalogue disparaissent avec les tables (migration précédente).
    }
};
