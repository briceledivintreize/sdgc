<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use App\Modules\IdentityAccess\Contracts\Permission;

/**
 * Notifications dans l'application (cahier §8.1, §14.5 ; docs/10 R124, R125).
 *
 * À appeler DANS la transaction de l'opération : les notifications sont créées et
 * diffusées APRÈS sa validation. Une opération annulée ne notifie personne.
 */
interface Notifier
{
    /**
     * @param  list<string>  $userIds  destinataires (membres actifs de l'établissement)
     * @param  array<string, scalar|null>  $payload
     */
    public function notifyUsers(string $organizationId, string $establishmentId, array $userIds, string $type, array $payload): void;

    /**
     * Notifie les membres actifs détenant la permission, plus les destinataires ajoutés.
     *
     * @param  list<string>  $alsoUserIds
     * @param  array<string, scalar|null>  $payload
     */
    public function notifyHolders(
        string $organizationId,
        string $establishmentId,
        Permission $permission,
        string $type,
        array $payload,
        array $alsoUserIds = [],
    ): void;
}
