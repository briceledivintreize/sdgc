<?php

declare(strict_types=1);

/*
| Frontières entre modules (cahier §13.3 : « ne pas accéder directement aux tables
| d'un autre module sans contrat métier défini »).
| Liste blanche : un module ne peut utiliser, chez un autre module, QUE ses
| Contracts, Events et Data. Tout autre sous-dossier est interdit.
*/

const MODULE_PUBLIC_NAMESPACES = ['Contracts', 'Events', 'Data'];

/** @return list<string> */
function discoveredModules(): array
{
    $dirs = glob(dirname(__DIR__, 2).'/app/Modules/*', GLOB_ONLYDIR) ?: [];

    return array_values(array_map('basename', $dirs));
}

/** @return list<string> sous-espaces de noms internes (non publics) d'un module */
function internalNamespacesOf(string $module): array
{
    $dirs = glob(dirname(__DIR__, 2)."/app/Modules/{$module}/*", GLOB_ONLYDIR) ?: [];

    return array_values(array_filter(
        array_map('basename', $dirs),
        fn (string $dir): bool => ! in_array($dir, MODULE_PUBLIC_NAMESPACES, true),
    ));
}

foreach (discoveredModules() as $module) {
    $forbidden = [];

    foreach (discoveredModules() as $other) {
        if ($other === $module) {
            continue;
        }

        foreach (internalNamespacesOf($other) as $internal) {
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

arch('les contrats publics ne dépendent pas du code interne de leur propre module')
    ->expect(array_map(fn (string $m): string => "App\\Modules\\{$m}\\Contracts", discoveredModules()))
    ->not->toUse(array_merge(...array_map(
        fn (string $m): array => array_map(fn (string $i): string => "App\\Modules\\{$m}\\{$i}", internalNamespacesOf($m)),
        discoveredModules(),
    )));
