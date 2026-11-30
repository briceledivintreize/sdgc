<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** R45 : seule une catégorie vide se supprime. */
final readonly class DeleteCategory
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
        private CatalogImages $images,
    ) {}

    public function __invoke(string $actorId, Category $category): void
    {
        if (Category::query()->where('parent_id', $category->id)->exists() || Product::query()->where('category_id', $category->id)->exists()) {
            throw new BusinessRuleViolation('category_not_empty', 'Cette catégorie contient des sous-catégories ou des produits.', 409);
        }

        DB::transaction(function () use ($actorId, $category): void {
            $before = $category->auditSnapshot();
            $this->images->deleteFiles($category->image_path);
            $category->delete();
            $this->version->bump();

            $this->audit->record(
                'category.deleted', 'category', $category->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, null, $actorId,
            );
        });
    }
}
