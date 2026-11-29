<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Aucune donnée fictive n'est injectée par défaut (cahier §0.2 : « ne commence pas
 * par générer toutes les pages avec des données fictives »). Les rôles et
 * permissions système sont créés par migration (sgdc:sync-permissions).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        //
    }
}
