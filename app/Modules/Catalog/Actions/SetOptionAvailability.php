<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Catalog\Models\ProductOptionGroup;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** « Disponibilité de chaque option » (§6.2) : épuisé ou disponible. */
final readonly class SetOptionAvailability
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
    ) {}

    public function __invoke(string $actorId, Product $product, string $optionId, string $status): ProductOption
    {
        // L'option doit appartenir au produit, lui-même filtré par le contexte tenant.
        $option = ProductOption::query()
            ->whereKey($optionId)
            ->whereIn('option_group_id', ProductOptionGroup::query()->where('product_id', $product->id)->select('id'))
            ->first() ?? throw new BusinessRuleViolation('option_not_found', 'Option introuvable.', 404);

        if ($option->availability_status === $status) {
            return $option;
        }

        return DB::transaction(function () use ($actorId, $product, $option, $status): ProductOption {
            $from = $option->availability_status;
            $option->availability_status = $status;
            $option->save();
            $this->version->bump();

            $this->audit->record(
                $status === 'sold_out' ? 'option.sold_out' : 'option.back_in_stock', 'product_option', $option->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                ['availability_status' => $from, 'product_id' => $product->id], ['availability_status' => $status], $actorId,
            );

            return $option;
        });
    }
}
