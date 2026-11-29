<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Contracts;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Point d'entrée unique des vérifications d'accès (docs/05-roles-permissions.md §1).
 */
interface Authorizer
{
    /** L'utilisateur accède-t-il à cet établissement ? (sinon : 404) */
    public function hasAccess(string $userId, string $establishmentId): bool;

    /** @return list<string> clés de permissions détenues dans l'établissement */
    public function permissionsIn(string $userId, string $establishmentId): array;

    public function can(string $userId, Permission $permission, string $establishmentId): bool;

    /** @throws AuthorizationException */
    public function authorize(string $userId, Permission $permission, string $establishmentId): void;

    public function canInOrganization(string $userId, Permission $permission, string $organizationId): bool;

    /** @return list<string> identifiants des organisations où l'utilisateur détient cette permission */
    public function organizationsWhere(string $userId, Permission $permission): array;

    /** @return list<string> identifiants des établissements accessibles */
    public function accessibleEstablishmentIds(string $userId): array;

    /** Oublie les permissions mémorisées (après un changement de rôles). */
    public function flush(): void;
}
