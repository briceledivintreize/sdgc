<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\PreparationStation;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Création ou modification d'un poste de préparation (R55). */
final readonly class SaveStation
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
    ) {}

    /** @param array{name?: string, station_type?: string, is_default?: bool, status?: string, sort_order?: int} $data */
    public function __invoke(string $actorId, ?PreparationStation $station, array $data): PreparationStation
    {
        if (isset($data['name'])) {
            $taken = PreparationStation::query()
                ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
                ->when($station !== null, fn ($q) => $q->whereKeyNot($station?->id))
                ->exists();

            if ($taken) {
                throw new BusinessRuleViolation('station_name_taken', 'Un poste porte déjà ce nom.', 422);
            }
        }

        if (($data['status'] ?? null) === 'inactive' && ($data['is_default'] ?? $station?->is_default)) {
            throw new BusinessRuleViolation('station_default_inactive', 'Le poste par défaut ne peut pas être désactivé : choisissez d’abord un autre poste par défaut.', 422);
        }

        return DB::transaction(function () use ($actorId, $station, $data): PreparationStation {
            $before = $station?->auditSnapshot();

            // R55 : le premier poste devient le poste par défaut.
            if ($station === null && ! PreparationStation::query()->where('is_default', true)->exists()) {
                $data['is_default'] = true;
            }

            if (($data['is_default'] ?? false) === true) {
                PreparationStation::query()->where('is_default', true)
                    ->when($station !== null, fn ($q) => $q->whereKeyNot($station?->id))
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            $model = $station ?? new PreparationStation;
            $model->fill($data)->save();
            $this->version->bump();

            $this->audit->record(
                $station === null ? 'station.created' : 'station.updated', 'preparation_station', $model->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, $model->auditSnapshot(), $actorId,
            );

            return $model;
        });
    }
}
