<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Isolation des données d'un établissement (cahier §13.4).
 *
 * - Lecture : filtre automatique sur l'établissement du contexte ; sans contexte,
 *   exception (sauf TenantContext::withoutScope()).
 * - Écriture : establishment_id et organization_id sont renseignés depuis le
 *   contexte ; une valeur différente du contexte est refusée.
 *
 * @mixin Model
 */
trait BelongsToEstablishment
{
    public static function bootBelongsToEstablishment(): void
    {
        static::addGlobalScope('establishment', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->isBypassed()) {
                return;
            }

            $builder->where(
                $builder->getModel()->qualifyColumn('establishment_id'),
                $context->requireEstablishmentId(),
            );
        });

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            // Écriture explicite hors contexte : l'appelant fournit lui-même les identifiants.
            if ($context->isBypassed()) {
                return;
            }

            $establishmentId = $context->requireEstablishmentId();
            $current = $model->getAttribute('establishment_id');

            if ($current !== null && $current !== $establishmentId) {
                throw new LogicException('Écriture vers un établissement différent du contexte tenant.');
            }

            $model->setAttribute('establishment_id', $establishmentId);

            if ($model->getAttribute('organization_id') === null) {
                $model->setAttribute('organization_id', $context->requireOrganizationId());
            }
        });
    }
}
