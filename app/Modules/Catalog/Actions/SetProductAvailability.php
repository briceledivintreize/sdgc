<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Publier, masquer, marquer épuisé ou de nouveau disponible (R48, R56, §6.4).
 * La permission (catalog.manage ou products.toggle_availability) est vérifiée par le contrôleur.
 */
final readonly class SetProductAvailability
{
    public const STATUSES = ['available', 'sold_out', 'hidden'];

    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
    ) {}

    public function __invoke(string $actorId, Product $product, string $status): Product
    {
        return DB::transaction(function () use ($actorId, $product, $status): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $from = $product->availability_status;

            if ($from === $status) {
                return $product;
            }

            if ($status !== 'hidden' && ! SaveProduct::stationResolvable($product->preparation_station_id)) {
                throw new BusinessRuleViolation('no_preparation_station', 'Créez d’abord un poste de préparation (cuisine, bar…) vers lequel envoyer ce produit.', 422);
            }

            $product->availability_status = $status;
            $product->save();
            $this->version->bump();

            $action = match (true) {
                $from === 'hidden' => 'product.published',
                $status === 'hidden' => 'product.hidden',
                $status === 'sold_out' => 'product.sold_out',
                default => 'product.back_in_stock',
            };

            $this->audit->record(
                $action, 'product', $product->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                ['availability_status' => $from], ['availability_status' => $status], $actorId,
            );

            return $product;
        });
    }
}
