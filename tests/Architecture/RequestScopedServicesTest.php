<?php

declare(strict_types=1);

/*
| Laravel met en cache l'instance d'un contrôleur sur sa route. Un service propre
| à la requête injecté dans le constructeur d'un contrôleur fuirait d'une requête
| à l'autre (fuite de contexte tenant entre établissements sur un serveur
| persistant). Ces services doivent être résolus au moment de l'appel.
| Voir App\Http\Controllers\Controller.
*/

const REQUEST_SCOPED_SERVICES = ['TenantContext', 'Authorizer', 'EstablishmentDirectory', 'Request'];

it('n’injecte aucun service propre à la requête dans le constructeur d’un contrôleur', function (): void {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app'));

    foreach ($files as $file) {
        if (! str_ends_with((string) $file, 'Controller.php')) {
            continue;
        }

        $code = (string) file_get_contents((string) $file);

        if (preg_match('/function __construct\((?<params>[^)]*)\)/s', $code, $m) !== 1) {
            continue;
        }

        foreach (REQUEST_SCOPED_SERVICES as $service) {
            if (preg_match('/\b'.$service.'\s+\$/', $m['params']) === 1) {
                $offenders[] = basename((string) $file).' → '.$service;
            }
        }
    }

    expect($offenders)->toBe([]);
});
