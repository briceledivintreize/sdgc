<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\FloorManagement\Models\Area;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** R22 : seule une zone vide se supprime. */
final readonly class DeleteArea
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

    public function __invoke(string $actorId, Area $area): void
    {
        if (ServiceTable::query()->where('area_id', $area->id)->exists()) {
            throw new BusinessRuleViolation('area_not_empty', 'Cette zone contient des tables : déplacez-les ou mettez-les hors service.', 409);
        }

        DB::transaction(function () use ($actorId, $area): void {
            $before = $area->auditSnapshot();
            $area->delete();

            $this->audit->record(
                'area.deleted', 'area', $area->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, null, $actorId,
            );
        });
    }
}
