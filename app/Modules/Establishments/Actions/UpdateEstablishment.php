<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Contracts\CatalogStats;
use App\Modules\Establishments\Models\Establishment;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Modifie la fiche d'un établissement. Le slug ne change jamais (règle R6) ; la
 * devise est figée dès que le catalogue contient un produit (R47).
 */
final readonly class UpdateEstablishment
{
    public function __construct(
        private AuditLogger $audit,
        private CatalogStats $catalog,
    ) {}

    /** @param array<string, mixed> $changes champs déjà validés */
    public function __invoke(string $userId, Establishment $establishment, array $changes): Establishment
    {
        return DB::transaction(function () use ($userId, $establishment, $changes): Establishment {
            $establishment = Establishment::query()->lockForUpdate()->findOrFail($establishment->id);
            $before = $establishment->auditSnapshot();

            if (isset($changes['country']) && is_string($changes['country'])) {
                $changes['country'] = strtoupper($changes['country']);
            }

            if (isset($changes['currency']) && is_string($changes['currency'])) {
                $changes['currency'] = strtoupper($changes['currency']);
            }

            $establishment->fill($changes);

            if ($establishment->isDirty('currency') && $this->catalog->hasProducts($establishment->id)) {
                throw new BusinessRuleViolation(
                    'currency_locked',
                    'La devise ne peut plus changer : des prix sont déjà enregistrés dans cette devise.',
                    409,
                );
            }

            if (! $establishment->isDirty()) {
                return $establishment;
            }

            $establishment->save();

            $this->audit->record(
                'establishment.updated', 'establishment', $establishment->id,
                $establishment->organization_id, $establishment->id, $before, $establishment->auditSnapshot(), $userId,
            );

            return $establishment;
        });
    }
}
