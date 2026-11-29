<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Une donnée d'établissement a été lue ou écrite sans contexte tenant.
 * C'est un bug : on échoue bruyamment plutôt que de renvoyer les données de tous
 * les établissements (cahier §13.4, docs/01-architecture.md §4).
 */
final class MissingTenantContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('Accès à une donnée d’établissement sans contexte tenant.');
    }
}
