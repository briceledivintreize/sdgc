<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\PreparationStation;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** R57 : un poste utilisé ou par défaut ne se supprime pas. */
final readonly class DeleteStation
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
    ) {}

    public function __invoke(string $actorId, PreparationStation $station): void
    {
        if ($station->is_default) {
            throw new BusinessRuleViolation('station_is_default', 'Choisissez d’abord un autre poste par défaut.', 409);
        }

        if (Product::query()->where('preparation_station_id', $station->id)->exists()) {
            throw new BusinessRuleViolation('station_in_use', 'Des produits sont routés vers ce poste : réaffectez-les ou désactivez le poste.', 409);
        }

        DB::transaction(function () use ($actorId, $station): void {
            $before = $station->auditSnapshot();
            $station->delete();
            $this->version->bump();

            $this->audit->record(
                'station.deleted', 'preparation_station', $station->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, null, $actorId,
            );
        });
    }
}
