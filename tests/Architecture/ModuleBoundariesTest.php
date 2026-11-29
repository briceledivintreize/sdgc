<?php

declare(strict_types=1);

/*
| Frontières entre modules (cahier §13.3 : « ne pas accéder directement aux tables
| d'un autre module sans contrat métier défini »). Un module ne peut utiliser,
| chez un autre module, que ses Contracts, Events et Data.
*/

const MODULE_INTERNAL_NAMESPACES = ['Models', 'Actions', 'States', 'Policies', 'Http', 'Providers', 'Jobs', 'Listeners'];

/** @return list<string> */
function discoveredModules(): array
{
    $dirs = glob(dirname(__DIR__, 2).'/app/Modules/*', GLOB_ONLYDIR) ?: [];

    return array_values(array_map('basename', $dirs));
}

foreach (discoveredModules() as $module) {
    $forbidden = [];

    foreach (discoveredModules() as $other) {
        if ($other === $module) {
            continue;
        }

        foreach (MODULE_INTERNAL_NAMESPACES as $internal) {
            $forbidden[] = "App\\Modules\\{$other}\\{$internal}";
        }
    }

    if ($forbidden === []) {
        continue;
    }

    arch("le module {$module} n'utilise que les contrats publics des autres modules")
        ->expect("App\\Modules\\{$module}")
        ->not->toUse($forbidden);
}

arch('le code partagé (Support) ne dépend d’aucun module métier')
    ->expect('App\Support')
    ->not->toUse('App\Modules');
