<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Actions\DeleteStation;
use App\Modules\Catalog\Actions\SaveStation;
use App\Modules\Catalog\Models\PreparationStation;
use App\Modules\IdentityAccess\Contracts\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Postes de préparation (cahier §6.3 ; R55 à R57). */
final class StationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeFor($request, Permission::CatalogView);

        return new JsonResponse([
            'data' => PreparationStation::query()->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (PreparationStation $s): array => self::present($s))->values(),
        ]);
    }

    public function store(Request $request, SaveStation $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);

        return new JsonResponse(['data' => self::present($save($actorId, null, self::validated($request, creating: true)))], 201);
    }

    public function update(Request $request, string $establishment, string $station, SaveStation $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);

        return new JsonResponse(['data' => self::present($save($actorId, $this->find($station), self::validated($request, creating: false)))]);
    }

    public function destroy(Request $request, string $establishment, string $station, DeleteStation $delete): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::CatalogManage);
        $delete($actorId, $this->find($station));

        return new JsonResponse(null, 204);
    }

    /** @return array{name?: string, station_type?: string, is_default?: bool, status?: string, sort_order?: int} */
    private static function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        /** @var array{name?: string, station_type?: string, is_default?: bool, status?: string, sort_order?: int} */
        return $request->validate([
            'name' => [$required, 'string', 'min:1', 'max:60'],
            'station_type' => [$required, Rule::in(PreparationStation::TYPES)],
            'is_default' => ['sometimes', 'boolean:strict'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ]);
    }

    /** @return array<string, mixed> */
    private static function present(PreparationStation $station): array
    {
        return [
            'id' => $station->id,
            'name' => $station->name,
            'station_type' => $station->station_type,
            'is_default' => $station->is_default,
            'status' => $station->status,
            'sort_order' => $station->sort_order,
        ];
    }

    private function find(string $id): PreparationStation
    {
        return (Str::isUuid($id) ? PreparationStation::query()->find($id) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
