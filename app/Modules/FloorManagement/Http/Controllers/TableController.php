<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Actions\DeleteTable;
use App\Modules\FloorManagement\Actions\SaveTable;
use App\Modules\FloorManagement\Actions\SetTableStatus;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\FloorManagement\States\TableStatus;
use App\Modules\FloorManagement\States\TableType;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Support\Collections\Ids;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Tables de l'établissement courant (règles R20 à R26). */
final class TableController extends Controller
{
    public function index(Request $request, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::FloorView);

        $tables = ServiceTable::query()->orderBy('sort_order')->orderBy('display_name')->get();
        $sessions = TableSession::query()->where('status', 'open')->orderBy('opened_at')->get()->groupBy('table_id');
        $names = $users->names(Ids::of($sessions->flatten()->pluck('responsible_user_id')));

        return new JsonResponse([
            'data' => $tables->map(fn (ServiceTable $t): array => [
                ...self::present($t),
                'open_sessions' => collect($sessions->get($t->id, new Collection))->map(fn (TableSession $s): array => [
                    'id' => $s->id,
                    'opened_at' => $s->opened_at->toIso8601ZuluString(),
                    'guest_count' => $s->guest_count,
                    'responsible' => $s->responsible_user_id === null ? null : [
                        'id' => $s->responsible_user_id,
                        'name' => $names[$s->responsible_user_id] ?? null,
                    ],
                ])->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request, SaveTable $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::FloorManage);
        $table = $save($actorId, null, $request->validate(self::rules(creating: true)));

        return new JsonResponse(['data' => [...self::present($table), 'open_sessions' => []]], 201);
    }

    public function update(Request $request, string $establishment, string $table, SaveTable $save): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::FloorManage);
        $saved = $save($actorId, $this->find($table), $request->validate(self::rules(creating: false)));

        return new JsonResponse(['data' => self::present($saved)]);
    }

    public function destroy(Request $request, string $establishment, string $table, DeleteTable $delete): JsonResponse
    {
        $actorId = $this->authorizeFor($request, Permission::FloorManage);
        $delete($actorId, $this->find($table));

        return new JsonResponse(null, 204);
    }

    /** R26 : hors service (y entrer ou en sortir) → floor.manage ; autres statuts → tables.operate. */
    public function updateStatus(Request $request, string $establishment, string $table, SetTableStatus $setStatus): JsonResponse
    {
        $this->authorizeAny((string) $request->user()?->getAuthIdentifier(), Permission::TablesOperate, Permission::FloorManage);
        $data = $request->validate(['status' => ['required', Rule::enum(TableStatus::class)]]);
        $status = TableStatus::from($data['status']);
        $model = $this->find($table);

        $needsManagement = $status === TableStatus::OutOfService || $model->status === TableStatus::OutOfService;
        $actorId = $this->authorizeFor($request, $needsManagement ? Permission::FloorManage : Permission::TablesOperate);

        return new JsonResponse(['data' => self::present($setStatus($actorId, $model->id, $status))]);
    }

    /** @return array<string, list<mixed>> */
    private static function rules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'area_id' => [$required, 'uuid'],
            'display_name' => [$required, 'string', 'min:1', 'max:40'],
            'table_type' => ['sometimes', Rule::enum(TableType::class)],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ];
    }

    /** @return array<string, mixed> */
    public static function present(ServiceTable $table): array
    {
        return [
            'id' => $table->id,
            'area_id' => $table->area_id,
            'display_name' => $table->display_name,
            'table_type' => $table->table_type->value,
            'capacity' => $table->capacity,
            'status' => $table->status->value,
            'notes' => $table->notes,
            'sort_order' => $table->sort_order,
        ];
    }

    private function find(string $id): ServiceTable
    {
        // Le scope tenant rend introuvable une table d'un autre établissement.
        return (Str::isUuid($id) ? ServiceTable::query()->find($id) : null) ?? throw new NotFoundHttpException;
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
