<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Actions\DeleteArea;
use App\Modules\FloorManagement\Actions\SaveArea;
use App\Modules\FloorManagement\Models\Area;
use App\Modules\IdentityAccess\Contracts\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Zones de l'établissement courant (règles R20, R22). */
final class AreaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeFor($request, Permission::FloorView);

        return new JsonResponse([
            'data' => Area::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn (Area $a): array => self::present($a))->values(),
        ]);
    }

    public function store(Request $request, SaveArea $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::FloorManage);
        /** @var array{name: string, description?: string|null, sort_order?: int, status?: string} $data */
        $data = $request->validate(self::rules(creating: true));

        return new JsonResponse(['data' => self::present($save($actorId, null, $data))], 201);
    }

    public function update(Request $request, string $establishment, string $area, SaveArea $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::FloorManage);
        $model = $this->find($area);
        /** @var array{name: string, description?: string|null, sort_order?: int, status?: string} $data */
        $data = [...['name' => $model->name], ...$request->validate(self::rules(creating: false))];

        return new JsonResponse(['data' => self::present($save($actorId, $model, $data))]);
    }

    public function destroy(Request $request, string $establishment, string $area, DeleteArea $delete): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::FloorManage);
        $delete($actorId, $this->find($area));

        return new JsonResponse(null, 204);
    }

    /** @return array<string, list<mixed>> */
    private static function rules(bool $creating): array
    {
        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }

    /** @return array<string, mixed> */
    private static function present(Area $area): array
    {
        return [
            'id' => $area->id,
            'name' => $area->name,
            'description' => $area->description,
            'sort_order' => $area->sort_order,
            'status' => $area->status,
        ];
    }

    private function find(string $id): Area
    {
        // Le scope tenant rend introuvable une zone d'un autre établissement.
        return (Str::isUuid($id) ? Area::query()->find($id) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
