<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\FloorManagement\Models\Area;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Création ou modification d'une zone (règle R20). */
final readonly class SaveArea
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    /** @param array{name: string, description?: string|null, sort_order?: int, status?: string} $data */
    public function __invoke(string $actorId, ?Area $area, array $data): Area
    {
        $taken = Area::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
            ->when($area !== null, fn ($q) => $q->whereKeyNot($area?->id))
            ->exists();

        if ($taken) {
            throw new BusinessRuleViolation('area_name_taken', 'Une zone porte déjà ce nom.', 422);
        }

        return DB::transaction(function () use ($actorId, $area, $data): Area {
            $before = $area?->auditSnapshot();
            $model = $area ?? new Area;

            if ($area === null && ! isset($data['sort_order'])) {
                $data['sort_order'] = (int) Area::query()->max('sort_order') + 1;
            }

            $model->fill($data)->save();

            $this->audit->record(
                $area === null ? 'area.created' : 'area.updated', 'area', $model->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, $model->auditSnapshot(), $actorId,
            );

            return $model;
        });
    }
}
