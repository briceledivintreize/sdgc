<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Contexte tenant de la requête ou de la tâche en cours (cahier §13.4).
 *
 * Fixé par le middleware « establishment.context » une fois l'accès vérifié.
 * Enregistré en « scoped » : réinitialisé à chaque requête et à chaque tâche de file.
 */
final class TenantContext
{
    private ?string $organizationId = null;

    private ?string $establishmentId = null;

    private int $bypassDepth = 0;

    public function set(string $organizationId, string $establishmentId): void
    {
        if ($this->establishmentId !== null && $this->establishmentId !== $establishmentId) {
            throw new LogicException('Le contexte tenant est déjà fixé sur un autre établissement.');
        }

        $this->organizationId = $organizationId;
        $this->establishmentId = $establishmentId;
    }

    public function has(): bool
    {
        return $this->establishmentId !== null;
    }

    public function establishmentId(): ?string
    {
        return $this->establishmentId;
    }

    public function organizationId(): ?string
    {
        return $this->organizationId;
    }

    public function requireEstablishmentId(): string
    {
        return $this->establishmentId ?? throw new MissingTenantContext;
    }

    public function requireOrganizationId(): string
    {
        return $this->organizationId ?? throw new MissingTenantContext;
    }

    /**
     * Exécute une requête volontairement hors contexte tenant.
     * Réservé aux accès dont le filtrage est garanti autrement (ex. recherche par
     * hash de jeton secret). Chaque usage doit être justifié en commentaire.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withoutScope(callable $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }
}
