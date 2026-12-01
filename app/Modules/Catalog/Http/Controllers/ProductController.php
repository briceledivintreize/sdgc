<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Actions\DeleteProduct;
use App\Modules\Catalog\Actions\SaveProduct;
use App\Modules\Catalog\Actions\SetOptionAvailability;
use App\Modules\Catalog\Actions\SetProductAvailability;
use App\Modules\Catalog\Http\ProductPresenter;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\Translatable;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\Establishments\Data\EstablishmentData;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** Produits du catalogue (cahier §6 ; R46 à R54, R56). */
final class ProductController extends Controller
{
    public function index(Request $request, EstablishmentDirectory $establishments): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogView);
        $filters = $request->validate(['category_id' => ['sometimes', 'uuid']]);
        $establishment = $this->establishment($establishments);

        $products = Product::query()
            ->with('availabilityWindows')
            ->withCount('optionGroups')
            ->when(isset($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            ->orderBy('sort_order')
            ->get();

        $active = self::activeCategories();
        $now = self::now($establishment);

        return new JsonResponse([
            'data' => $products->map(fn (Product $p): array => ProductPresenter::summary($p, $active, $now))->values(),
        ]);
    }

    public function show(Request $request, string $establishment, string $product, EstablishmentDirectory $establishments): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogView);

        return new JsonResponse(['data' => ProductPresenter::detail(
            $this->find($product), self::activeCategories(), self::now($this->establishment($establishments)),
        )]);
    }

    public function store(Request $request, SaveProduct $save, EstablishmentDirectory $establishments): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $establishment = $this->establishment($establishments);
        [$data, $groups, $windows, $areas] = $this->validated($request, $establishment, creating: true);

        $product = $save($actorId, null, [...$data, 'currency' => $establishment->currency], $groups, $windows ?? [], $areas ?? []);

        return new JsonResponse(['data' => ProductPresenter::detail($product->refresh(), self::activeCategories(), self::now($establishment))], 201);
    }

    public function update(Request $request, string $establishment, string $product, SaveProduct $save, EstablishmentDirectory $establishments): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $est = $this->establishment($establishments);
        [$data, $groups, $windows, $areas] = $this->validated($request, $est, creating: false);

        $saved = $save($actorId, $this->find($product), $data, $groups, $windows, $areas);

        return new JsonResponse(['data' => ProductPresenter::detail($saved->refresh(), self::activeCategories(), self::now($est))]);
    }

    public function destroy(Request $request, string $establishment, string $product, DeleteProduct $delete): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $delete($actorId, $this->find($product));

        return new JsonResponse(null, 204);
    }

    /**
     * R48 : publier ou masquer → catalog.manage ; épuisé ↔ disponible →
     * products.toggle_availability (« marquer rapidement un produit épuisé », §6.4).
     */
    public function availability(Request $request, string $establishment, string $product, SetProductAvailability $set, EstablishmentDirectory $establishments): JsonResponse
    {
        $this->authorizeAny((string) $request->user()?->getAuthIdentifier(), Permission::ProductsToggleAvailability, Permission::CatalogManage);
        $data = $request->validate(['status' => ['required', Rule::in(SetProductAvailability::STATUSES)]]);
        $model = $this->find($product);
        $involvesPublication = $data['status'] === 'hidden' || $model->availability_status === 'hidden';
        $actorId = $this->authorizeFor($request, $involvesPublication ? Permission::CatalogManage : Permission::ProductsToggleAvailability);

        $saved = $set($actorId, $model, $data['status']);

        return new JsonResponse(['data' => ProductPresenter::summary(
            $saved->load('availabilityWindows'), self::activeCategories(), self::now($this->establishment($establishments)),
        )]);
    }

    public function optionAvailability(Request $request, string $establishment, string $product, string $option, SetOptionAvailability $set): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::ProductsToggleAvailability);
        $data = $request->validate(['status' => ['required', Rule::in(['available', 'sold_out'])]]);

        if (! Str::isUuid($option)) {
            throw new NotFoundHttpException;
        }

        $saved = $set($actorId, $this->find($product), $option, $data['status']);

        return new JsonResponse(['data' => ['id' => $saved->id, 'availability_status' => $saved->availability_status]]);
    }

    public function uploadImage(Request $request, string $establishment, string $product, CatalogImages $images): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogManage);
        $request->validate(['image' => CategoryController::imageRules()]);
        $model = $this->find($product);

        /** @var UploadedFile $file */
        $file = $request->file('image');
        $images->queue($model, $file);
        $model->refresh();

        return new JsonResponse(['data' => [
            'image' => CatalogImages::urls($model->image_path, $model->image_status),
            'image_status' => $model->image_status,
        ]], 202);
    }

    public function deleteImage(Request $request, string $establishment, string $product, CatalogImages $images): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogManage);
        $images->remove($this->find($product));

        return new JsonResponse(['data' => ['image' => null, 'image_status' => 'none']]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>|null, 2: list<array{weekday: int, starts_at: string, ends_at: string}>|null, 3: list<string>|null}
     */
    private function validated(Request $request, EstablishmentData $establishment, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $locale = $establishment->locale;
        $money = self::moneyRule($establishment->currency);

        $data = $request->validate([
            'category_id' => [$required, 'uuid'],
            ...Translatable::rules('name', $locale, required: $creating, max: 120),
            ...Translatable::rules('description', $locale, required: false, max: 1000),
            'base_price' => [$required, $money],
            'sku' => ['sometimes', 'nullable', 'string', 'max:64'],
            'preparation_time_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:600'],
            'preparation_station_id' => ['sometimes', 'nullable', 'uuid'],
            'tax_rule_id' => ['sometimes', 'nullable', 'uuid'],
            'max_quantity_per_order' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
            'allergens' => ['sometimes', 'array', 'max:20'],
            'allergens.*' => ['string', 'max:40'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],

            'option_groups' => ['sometimes', 'array', 'max:20'],
            ...Translatable::rules('option_groups.*.name', $locale, required: true, max: 80),
            'option_groups.*.selection_type' => ['required', Rule::in(['single', 'multiple'])],
            'option_groups.*.is_required' => ['required', 'boolean:strict'],
            'option_groups.*.min_selections' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'option_groups.*.max_selections' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'option_groups.*.options' => ['required', 'array', 'min:1', 'max:50'],
            ...Translatable::rules('option_groups.*.options.*.name', $locale, required: true, max: 80),
            'option_groups.*.options.*.price_delta' => ['sometimes', $money],
            'option_groups.*.options.*.availability_status' => ['sometimes', Rule::in(['available', 'sold_out'])],

            'availability_windows' => ['sometimes', 'array', 'max:28'],
            'availability_windows.*.weekday' => ['required', 'integer', 'between:1,7'],
            'availability_windows.*.starts_at' => ['required', 'date_format:H:i'],
            'availability_windows.*.ends_at' => ['required', 'date_format:H:i'],

            'area_ids' => ['sometimes', 'array', 'max:100'],
            'area_ids.*' => ['uuid', 'distinct'],
        ]);

        $product = [];

        foreach (['category_id', 'sku', 'preparation_time_minutes', 'preparation_station_id', 'tax_rule_id', 'max_quantity_per_order', 'allergens', 'tags', 'sort_order'] as $field) {
            if (array_key_exists($field, $data)) {
                $product[$field] = $data[$field];
            }
        }

        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $product[$field] = Translatable::normalize(is_array($data[$field]) ? $data[$field] : null);
            }
        }

        if (array_key_exists('base_price', $data)) {
            $product['base_price'] = self::toMinor($data['base_price'], $establishment->currency);
        }

        $groups = null;

        if (array_key_exists('option_groups', $data)) {
            /** @var list<array<string, mixed>> $rawGroups */
            $rawGroups = $data['option_groups'];
            $groups = array_map(fn (array $g): array => [
                ...$g,
                'name' => Translatable::normalize($g['name']),
                'options' => array_map(fn (array $o): array => [
                    ...$o,
                    'name' => Translatable::normalize($o['name']),
                    'price_delta' => self::toMinor($o['price_delta'] ?? '0', $establishment->currency),
                ], $g['options']),
            ], $rawGroups);
        }

        $windows = null;

        if (array_key_exists('availability_windows', $data)) {
            /** @var list<array{weekday: int|string, starts_at: string, ends_at: string}> $rawWindows */
            $rawWindows = $data['availability_windows'];
            $windows = [];

            foreach ($rawWindows as $i => $w) {
                if ($w['starts_at'] === $w['ends_at']) {
                    throw ValidationException::withMessages(["availability_windows.{$i}.ends_at" => 'L’heure de fin doit différer de l’heure de début.']);
                }

                $windows[] = ['weekday' => (int) $w['weekday'], 'starts_at' => $w['starts_at'], 'ends_at' => $w['ends_at']];
            }
        }

        /** @var list<string>|null $areas */
        $areas = array_key_exists('area_ids', $data) ? array_values($data['area_ids']) : null;

        return [$product, $groups, $windows, $areas];
    }

    /** R47 : montant décimal exact (chaîne ou entier), sans arrondi, positif ou nul. */
    private static function moneyRule(string $currency): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($currency): void {
            if (! is_string($value) && ! is_int($value)) {
                $fail('Saisissez un montant (ex. « 6500 » ou « 12.50 »).');

                return;
            }

            try {
                $money = Money::fromDecimal((string) $value, $currency);
            } catch (Throwable $e) {
                $fail($e instanceof InvalidArgumentException ? $e->getMessage() : 'Montant invalide.');

                return;
            }

            if ($money->isNegative()) {
                $fail('Le montant ne peut pas être négatif.');
            }
        };
    }

    private static function toMinor(mixed $value, string $currency): int
    {
        return Money::fromDecimal((string) (is_scalar($value) ? $value : '0'), $currency)->amount;
    }

    /** @return array<string, bool> catégorie => commandable (elle et son parent actifs) */
    private static function activeCategories(): array
    {
        $categories = Category::query()->get(['id', 'parent_id', 'status'])->keyBy('id');
        $active = [];

        foreach ($categories as $id => $category) {
            $parent = $category->parent_id !== null ? $categories->get($category->parent_id) : null;
            $active[(string) $id] = $category->status === 'active' && ($parent === null || $parent->status === 'active');
        }

        return $active;
    }

    private static function now(EstablishmentData $establishment): DateTimeImmutable
    {
        return CarbonImmutable::now($establishment->timezone);
    }

    private function establishment(EstablishmentDirectory $establishments): EstablishmentData
    {
        return $establishments->find($this->tenant()->requireEstablishmentId()) ?? throw new NotFoundHttpException;
    }

    private function find(string $id): Product
    {
        return (Str::isUuid($id) ? Product::query()->find($id) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
