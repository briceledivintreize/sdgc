<?php

declare(strict_types=1);

namespace App\Modules\AuditSecurity\Contracts;

/**
 * Journal d'audit en ajout seul (cahier §14.9, §17 ; règles R18, R19).
 * L'auteur, l'IP et le user-agent sont pris dans la requête courante. Les clés
 * sensibles (mots de passe, jetons…) sont retirées des instantanés.
 */
interface AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        string $entityType,
        ?string $entityId,
        string $organizationId,
        ?string $establishmentId,
        ?array $before = null,
        ?array $after = null,
        ?string $actorUserId = null,
    ): void;
}
