<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\FloorManagement\Models\Area;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Création ou modification d'une table (règles R20, R21). Le statut ne se modifie
 * pas ici : voir SetTableStatus et les sessions (R24 à R26).
 */
final readonly class SaveTable
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    /** @param array<string, mixed> $data champs validés (area_id, display_name, table_type, capacity, notes, sort_order) */
    public function __invoke(string $actorId, ?ServiceTable $table, array $data): ServiceTable
    {
        if (isset($data['area_id']) && ! Area::query()->whereKey($data['area_id'])->exists()) {
            // Zone d'un autre établissement ou inexistante : même réponse.
            throw new BusinessRuleViolation('area_not_found', 'Zone introuvable.', 422);
        }

        if (isset($data['display_name'])) {
            $taken = ServiceTable::query()
                ->whereRaw('lower(display_name) = ?', [mb_strtolower((string) $data['display_name'])])
                ->when($table !== null, fn ($q) => $q->whereKeyNot($table?->id))
                ->exists();

            if ($taken) {
                throw new BusinessRuleViolation('table_name_taken', 'Une table porte déjà ce nom dans l’établissement.', 422);
            }
        }

        return DB::transaction(function () use ($actorId, $table, $data): ServiceTable {
            $before = $table?->auditSnapshot();
            $model = $table ?? new ServiceTable;

            if ($table === null && ! isset($data['sort_order'])) {
                $data['sort_order'] = (int) ServiceTable::query()->where('area_id', $data['area_id'])->max('sort_order') + 1;
            }

            $model->fill($data)->save();
            $model->refresh();

            $this->audit->record(
                $table === null ? 'table.created' : 'table.updated', 'table', $model->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, $model->auditSnapshot(), $actorId,
            );

            return $model;
        });
    }
}
