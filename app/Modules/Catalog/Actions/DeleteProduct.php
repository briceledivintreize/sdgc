<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Suppression d'un produit. Les commandes passées en garderont une copie figée
 * (Phase 4, cahier §14.4 : product_id nullable + snapshot) ; le prix figure au journal.
 */
final readonly class DeleteProduct
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
        private CatalogImages $images,
    ) {}

    public function __invoke(string $actorId, Product $product): void
    {
        DB::transaction(function () use ($actorId, $product): void {
            $before = $product->auditSnapshot();
            $this->images->deleteFiles($product->image_path);
            $product->delete();
            $this->version->bump();

            $this->audit->record(
                'product.deleted', 'product', $product->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, null, $actorId,
            );
        });
    }
}
