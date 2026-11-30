<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PreparationStation;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAvailabilityWindow;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Catalog\Models\ProductOptionGroup;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\PricingTaxes\Contracts\TaxRules;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Création ou modification d'un produit, avec ses options, plages horaires et
 * zones, en UNE transaction (R46 à R54, R56). Le statut ne se modifie pas ici
 * (voir SetProductAvailability) : un produit créé est un brouillon (R48).
 */
final readonly class SaveProduct
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
        private CatalogVersion $version,
        private TaxRules $taxRules,
        private TableDirectory $tables,
    ) {}

    /**
     * @param  array<string, mixed>  $data  champs validés et normalisés (prix et suppléments en unités mineures)
     * @param  list<array<string, mixed>>|null  $optionGroups  null = inchangé
     * @param  list<array{weekday: int, starts_at: string, ends_at: string}>|null  $windows  null = inchangé
     * @param  list<string>|null  $areaIds  null = inchangé
     */
    public function __invoke(string $actorId, ?Product $product, array $data, ?array $optionGroups, ?array $windows, ?array $areaIds): Product
    {
        $this->assertReferences($product, $data);

        if ($optionGroups !== null) {
            self::assertOptionGroups($optionGroups);
        }

        if ($areaIds !== null && count($this->tables->existingAreaIds($areaIds)) !== count(array_unique($areaIds))) {
            throw new BusinessRuleViolation('area_not_found', 'Une des zones est introuvable.', 422);
        }

        return DB::transaction(function () use ($actorId, $product, $data, $optionGroups, $windows, $areaIds): Product {
            $before = $product?->auditSnapshot();
            $model = $product ?? new Product(['availability_status' => 'hidden']);

            if ($product === null && ! isset($data['sort_order'])) {
                $data['sort_order'] = (int) Product::query()->where('category_id', $data['category_id'])->max('sort_order') + 1;
            }

            $model->fill($data)->save();

            if ($optionGroups !== null) {
                $this->replaceOptions($model, $optionGroups);
            }

            if ($windows !== null) {
                ProductAvailabilityWindow::query()->where('product_id', $model->id)->delete();

                foreach ($windows as $window) {
                    ProductAvailabilityWindow::query()->create([
                        'establishment_id' => $model->establishment_id,
                        'product_id' => $model->id,
                        ...$window,
                    ]);
                }
            }

            if ($areaIds !== null) {
                DB::table('product_area_restrictions')->where('product_id', $model->id)->delete();
                DB::table('product_area_restrictions')->insert(array_map(fn (string $areaId): array => [
                    'establishment_id' => $model->establishment_id,
                    'product_id' => $model->id,
                    'area_id' => $areaId,
                ], array_values(array_unique($areaIds))));
            }

            // R56 : un produit publié doit toujours rester routable vers un poste.
            if ($model->availability_status !== 'hidden' && ! self::stationResolvable($model->preparation_station_id)) {
                throw new BusinessRuleViolation('no_preparation_station', 'Ce produit publié doit être routé vers un poste de préparation actif.', 422);
            }

            $this->version->bump();
            $orgId = $this->context->requireOrganizationId();
            $estId = $this->context->requireEstablishmentId();

            $this->audit->record($product === null ? 'product.created' : 'product.updated', 'product', $model->id, $orgId, $estId, $before, $model->auditSnapshot(), $actorId);

            if ($optionGroups !== null && $product !== null) {
                $this->audit->record('product.options_replaced', 'product', $model->id, $orgId, $estId, null, ['groups' => count($optionGroups)], $actorId);
            }

            return $model;
        });
    }

    /** R56 : poste du produit actif, sinon poste par défaut. */
    public static function stationResolvable(?string $stationId): bool
    {
        if ($stationId !== null) {
            return PreparationStation::query()->whereKey($stationId)->where('status', 'active')->exists();
        }

        return PreparationStation::query()->where('is_default', true)->where('status', 'active')->exists();
    }

    /** @param array<string, mixed> $data */
    private function assertReferences(?Product $product, array $data): void
    {
        if (isset($data['category_id']) && ! Category::query()->whereKey($data['category_id'])->exists()) {
            throw new BusinessRuleViolation('category_not_found', 'Catégorie introuvable.', 422);
        }

        if (isset($data['preparation_station_id']) && ! PreparationStation::query()->whereKey($data['preparation_station_id'])->where('status', 'active')->exists()) {
            throw new BusinessRuleViolation('station_not_found', 'Poste de préparation introuvable ou inactif.', 422);
        }

        if (isset($data['tax_rule_id']) && ! $this->taxRules->isAssignable((string) $data['tax_rule_id'])) {
            throw new BusinessRuleViolation('tax_rule_not_assignable', 'Règle de taxe introuvable ou archivée.', 422);
        }

        if (isset($data['sku'])) {
            $taken = Product::query()->where('sku', $data['sku'])->when($product !== null, fn ($q) => $q->whereKeyNot($product?->id))->exists();

            if ($taken) {
                throw new BusinessRuleViolation('sku_taken', 'Cette référence (SKU) est déjà utilisée.', 422);
            }
        }
    }

    /**
     * R52, R53 : bornes cohérentes et nombre d'options suffisant.
     *
     * @param  list<array<string, mixed>>  $groups
     */
    public static function assertOptionGroups(array $groups): void
    {
        foreach ($groups as $index => $group) {
            /** @var list<array<string, mixed>> $options */
            $options = $group['options'];
            $single = $group['selection_type'] === 'single';
            $required = (bool) $group['is_required'];
            $min = (int) ($group['min_selections'] ?? ($required ? 1 : 0));
            $max = (int) ($group['max_selections'] ?? ($single ? 1 : count($options)));
            $position = $index + 1;

            $error = match (true) {
                $single && $max !== 1 => 'une sélection unique a un maximum de 1',
                $required && $min < 1 => 'un groupe obligatoire exige au moins un choix',
                $min > $max => 'le minimum dépasse le maximum',
                $max > count($options) => 'le maximum dépasse le nombre d’options',
                default => null,
            };

            if ($error !== null) {
                throw new BusinessRuleViolation('invalid_option_group', "Groupe d’options n° {$position} : {$error}.", 422, ['group' => $position]);
            }
        }
    }

    /** @param list<array<string, mixed>> $groups */
    private function replaceOptions(Product $product, array $groups): void
    {
        // Les options supprimées disparaissent en cascade ; les commandes en gardent une copie figée (Phase 4).
        ProductOptionGroup::query()->where('product_id', $product->id)->delete();

        foreach ($groups as $gIndex => $group) {
            $single = $group['selection_type'] === 'single';
            $required = (bool) $group['is_required'];
            /** @var list<array<string, mixed>> $options */
            $options = $group['options'];

            $model = ProductOptionGroup::query()->create([
                'establishment_id' => $product->establishment_id,
                'product_id' => $product->id,
                'name' => $group['name'],
                'selection_type' => $group['selection_type'],
                'is_required' => $required,
                'min_selections' => (int) ($group['min_selections'] ?? ($required ? 1 : 0)),
                'max_selections' => (int) ($group['max_selections'] ?? ($single ? 1 : count($options))),
                'sort_order' => $gIndex,
            ]);

            foreach ($options as $oIndex => $option) {
                ProductOption::query()->create([
                    'establishment_id' => $product->establishment_id,
                    'option_group_id' => $model->id,
                    'name' => $option['name'],
                    'price_delta' => (int) $option['price_delta'],
                    'availability_status' => $option['availability_status'] ?? 'available',
                    'sort_order' => $oIndex,
                ]);
            }
        }
    }
}
