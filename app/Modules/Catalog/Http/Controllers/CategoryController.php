<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Actions\DeleteCategory;
use App\Modules\Catalog\Actions\SaveCategory;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\CatalogVersion;
use App\Modules\Catalog\Services\Translatable;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\IdentityAccess\Contracts\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Catégories et sous-catégories (cahier §6.1 ; R44, R45). */
final class CategoryController extends Controller
{
    public function index(Request $request, CatalogVersion $version): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogView);

        return new JsonResponse([
            'data' => Category::query()->orderBy('sort_order')->get()->map(fn (Category $c): array => self::present($c))->values(),
            'catalog_version' => $version->current(),
        ]);
    }

    public function store(Request $request, SaveCategory $save, EstablishmentDirectory $establishments): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $locale = $this->locale($establishments);
        $data = self::normalized($request->validate(self::rules($locale, creating: true)));

        return new JsonResponse(['data' => self::present($save($actorId, null, $data, $locale))], 201);
    }

    public function update(Request $request, string $establishment, string $category, SaveCategory $save, EstablishmentDirectory $establishments): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $locale = $this->locale($establishments);
        $data = self::normalized($request->validate(self::rules($locale, creating: false)));

        return new JsonResponse(['data' => self::present($save($actorId, $this->find($category), $data, $locale))]);
    }

    public function destroy(Request $request, string $establishment, string $category, DeleteCategory $delete): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $delete($actorId, $this->find($category));

        return new JsonResponse(null, 204);
    }

    public function uploadImage(Request $request, string $establishment, string $category, CatalogImages $images): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogManage);
        $request->validate(['image' => self::imageRules()]);
        $model = $this->find($category);

        /** @var UploadedFile $file */
        $file = $request->file('image');
        $images->queue($model, $file);

        return new JsonResponse(['data' => self::present($model->refresh())], 202);
    }

    public function deleteImage(Request $request, string $establishment, string $category, CatalogImages $images): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogManage);
        $model = $this->find($category);
        $images->remove($model);

        return new JsonResponse(['data' => self::present($model)]);
    }

    /**
     * R62 : formats, poids, dimensions minimales et maximales. Le maximum (docs/17) empêche
     * une « bombe de décompression » : 5 Mo compressés peuvent occuper des centaines de Mo
     * une fois décodés. 5000 × 5000 tient dans la mémoire de PHP et couvre les photos de
     * téléphone (12 Mpx, 4032 × 3024).
     *
     * @return list<string>
     */
    public static function imageRules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200,max_width=5000,max_height=5000'];
    }

    /** @return array<string, list<mixed>> */
    private static function rules(string $locale, bool $creating): array
    {
        return [
            ...Translatable::rules('name', $locale, required: $creating, max: 80),
            ...Translatable::rules('description', $locale, required: false, max: 500),
            'parent_id' => ['sometimes', 'nullable', 'uuid'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'status' => ['sometimes', Rule::in(['active', 'hidden'])],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalized(array $data): array
    {
        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = Translatable::normalize(is_array($data[$field]) ? $data[$field] : null);
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private static function present(Category $category): array
    {
        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'description' => $category->description,
            'image' => CatalogImages::urls($category->image_path, $category->image_status),
            'image_status' => $category->image_status,
            'sort_order' => $category->sort_order,
            'status' => $category->status,
        ];
    }

    private function locale(EstablishmentDirectory $establishments): string
    {
        return $establishments->find($this->tenant()->requireEstablishmentId())->locale ?? 'fr';
    }

    private function find(string $id): Category
    {
        return (Str::isUuid($id) ? Category::query()->find($id) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
