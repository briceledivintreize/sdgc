<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Contracts;

interface RoleAssignments
{
    /** Attribue le rôle système Propriétaire, de portée organisation (règle R5). */
    public function grantOwner(string $userId, string $organizationId): void;
}
