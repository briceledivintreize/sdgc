<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Contracts;

interface RoleAssignments
{
    /** Attribue le rôle système Propriétaire, de portée organisation (règle R5). */
    public function grantOwner(string $userId, string $organizationId): void;

    /**
     * Personnes pouvant agir dans l'établissement : membres actifs de l'établissement et
     * titulaires d'un rôle de portée organisation (Propriétaire), qui y accèdent sans
     * adhésion. À filtrer ensuite par permission (Authorizer::can).
     *
     * @return list<string>
     */
    public function staffCandidates(string $organizationId, string $establishmentId): array;
}
