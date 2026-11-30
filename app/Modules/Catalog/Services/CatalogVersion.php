<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * R64 : version du catalogue, incrémentée atomiquement à chaque modification du
 * menu (à appeler DANS la transaction de la modification).
 */
final readonly class CatalogVersion
{
    public function __construct(private TenantContext $context) {}

    public function bump(): int
    {
        $row = DB::selectOne(
            'INSERT INTO catalog_versions (establishment_id, organization_id, version, updated_at)
             VALUES (?, ?, 1, now())
             ON CONFLICT (establishment_id) DO UPDATE SET version = catalog_versions.version + 1, updated_at = now()
             RETURNING version',
            [$this->context->requireEstablishmentId(), $this->context->requireOrganizationId()],
        );

        return (int) ($row->version ?? 0);
    }

    public function current(): int
    {
        return (int) DB::table('catalog_versions')
            ->where('establishment_id', $this->context->requireEstablishmentId())
            ->value('version');
    }
}
