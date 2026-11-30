<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Modules\Catalog\Services\Translatable;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Création ou modification d'une catégorie (R44). */
final readonly class SaveCategory
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
    ) {}

    /** @param array<string, mixed> $data champs validés ; name et description déjà normalisés */
    public function __invoke(string $actorId, ?Category $category, array $data, string $locale): Category
    {
        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $category?->parent_id;
        $this->assertValidParent($category, is_string($parentId) ? $parentId : null);

        /** @var array<string, string>|null $name */
        $name = $data['name'] ?? $category?->name;
        $this->assertUniqueName($category, is_string($parentId) ? $parentId : null, Translatable::in($name, $locale) ?? '', $locale);

        return DB::transaction(function () use ($actorId, $category, $data): Category {
            $before = $category?->auditSnapshot();
            $model = $category ?? new Category;

            if ($category === null && ! isset($data['sort_order'])) {
                $data['sort_order'] = (int) Category::query()->where('parent_id', $data['parent_id'] ?? null)->max('sort_order') + 1;
            }

            $model->fill($data)->save();
            $this->version->bump();

            $this->audit->record(
                $category === null ? 'category.created' : 'category.updated', 'category', $model->id,
                $this->context->requireOrganizationId(), $this->context->requireEstablishmentId(),
                $before, $model->auditSnapshot(), $actorId,
            );

            return $model;
        });
    }

    private function assertValidParent(?Category $category, ?string $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = Category::query()->find($parentId)
            ?? throw new BusinessRuleViolation('category_not_found', 'Catégorie parente introuvable.', 422);

        if ($parent->parent_id !== null || $parent->id === $category?->id) {
            throw new BusinessRuleViolation('category_too_deep', 'Deux niveaux au plus : une sous-catégorie ne peut pas en contenir une autre.', 422);
        }

        if ($category !== null && Category::query()->where('parent_id', $category->id)->exists()) {
            throw new BusinessRuleViolation('category_too_deep', 'Cette catégorie a des sous-catégories : elle ne peut pas devenir elle-même une sous-catégorie.', 422);
        }
    }

    private function assertUniqueName(?Category $category, ?string $parentId, string $name, string $locale): void
    {
        $taken = Category::query()
            ->where('parent_id', $parentId)
            ->whereRaw('lower(name->>?) = ?', [$locale, mb_strtolower($name)])
            ->when($category !== null, fn ($q) => $q->whereKeyNot($category?->id))
            ->exists();

        if ($taken) {
            throw new BusinessRuleViolation('category_name_taken', 'Une catégorie porte déjà ce nom à ce niveau.', 422);
        }
    }
}
