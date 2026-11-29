<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Support\Tenancy\TenantContext;

/**
 * Contrôleur de base.
 *
 * IMPORTANT : Laravel met en cache l'instance d'un contrôleur sur sa route. Un
 * service propre à la requête (contexte tenant, permissions mémorisées) injecté
 * dans le CONSTRUCTEUR survivrait donc à la requête et fuirait vers la suivante
 * sur un serveur persistant (Octane, tests). Ces services sont toujours résolus
 * au moment de l'appel, via les accesseurs ci-dessous ou l'injection de méthode.
 * Garde-fou : tests/Architecture/RequestScopedServicesTest.php.
 */
abstract class Controller
{
    protected function authorizer(): Authorizer
    {
        return app(Authorizer::class);
    }

    protected function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }
}
