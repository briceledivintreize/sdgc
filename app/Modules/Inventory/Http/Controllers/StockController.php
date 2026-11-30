<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Modules\Inventory\Actions\ManageStock;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\Quantity;
use App\Support\Collections\Ids;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Stocks : articles, mouvements, inventaires (cahier §10 ; R164 à R168). */
final class StockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::InventoryView);
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $items = StockItem::query()->orderBy('status')->orderBy('name')->get();

        return new JsonResponse([
            'data' => $items->map(fn (StockItem $i): array => self::present($i))->values(),
            'meta' => [
                'can_move' => $this->authorizer()->can($userId, Permission::InventoryMove, $establishmentId),
                'can_manage' => $this->authorizer()->can($userId, Permission::InventoryManage, $establishmentId),
                'low' => $items->filter(fn (StockItem $i): bool => $i->status === 'active' && $i->isLow())->count(),
            ],
        ]);
    }

    public function store(Request $request, ManageStock $manage): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::InventoryManage);

        return new JsonResponse(['data' => self::present($manage->save($userId, null, self::validated($request, true)))], 201);
    }

    public function update(Request $request, string $establishment, string $item, ManageStock $manage): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::InventoryManage);

        return new JsonResponse(['data' => self::present($manage->save($userId, $item, self::validated($request, false)))]);
    }

    public function move(Request $request, string $establishment, string $item, ManageStock $manage): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::InventoryMove);
        /** @var array{type: string, quantity: string, reason?: string|null, reference?: string|null} $data */
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(StockMovement::MANUAL))],
            'quantity' => ['required', Quantity::rule()],
            'reason' => [Rule::requiredIf($request->input('type') === 'loss'), 'nullable', 'string', 'min:3', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $updated = $manage->move($userId, $item, $data['type'], (int) Quantity::toMilli($data['quantity']), $data['reason'] ?? null, $data['reference'] ?? null);

        return new JsonResponse(['data' => self::present($updated)], 201);
    }

    public function movements(Request $request, string $establishment, string $item, UserDirectory $users): JsonResponse
    {
        $this->authorizeFor($request, Permission::InventoryView);
        $model = (Str::isUuid($item) ? StockItem::query()->find($item) : null) ?? throw new NotFoundHttpException;
        $movements = StockMovement::query()->where('stock_item_id', $model->id)->orderByDesc('created_at')->limit(100)->get();
        $names = $users->names(Ids::of($movements->pluck('created_by')));

        return new JsonResponse([
            'data' => $movements->map(fn (StockMovement $m): array => [
                'id' => $m->id,
                'type' => $m->type,
                'delta' => Quantity::toDecimal($m->delta_milli),
                'quantity_after' => Quantity::toDecimal($m->quantity_after_milli),
                'reason' => $m->reason,
                'reference' => $m->reference,
                'created_by' => $m->created_by === null ? null : ($names[$m->created_by] ?? null),
                'created_at' => $m->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    /** R166 : inventaire de tout ou partie des articles. */
    public function count(Request $request, ManageStock $manage): JsonResponse
    {
        $userId = $this->authorizeFor($request, Permission::InventoryMove);
        /** @var array{lines: list<array{stock_item_id: string, counted: string}>, note?: string|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.stock_item_id' => ['required', 'uuid', 'distinct'],
            'lines.*.counted' => ['required', Quantity::rule(allowZero: true)],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $counted = [];

        foreach ($data['lines'] as $line) {
            $counted[$line['stock_item_id']] = (int) Quantity::toMilli($line['counted']);
        }

        $id = $manage->count($userId, $counted, $data['note'] ?? null);

        return new JsonResponse([
            'data' => [
                'stock_count_id' => $id,
                'items' => StockItem::query()->whereIn('id', array_keys($counted))->orderBy('name')->get()
                    ->map(fn (StockItem $i): array => self::present($i))->values(),
            ],
        ], 201);
    }

    /** @return array{name?: string, unit?: string, threshold_milli?: int|null, product_id?: string|null, status?: string} */
    private static function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$required, 'string', 'min:1', 'max:80'],
            'unit' => [$required, Rule::in(Quantity::UNITS)],
            'threshold' => ['sometimes', 'nullable', Quantity::rule(allowZero: true)],
            'product_id' => ['sometimes', 'nullable', 'uuid'],
            'status' => ['sometimes', Rule::in(['active', 'archived'])],
        ]);

        $result = array_intersect_key($data, array_flip(['name', 'unit', 'product_id', 'status']));

        if (array_key_exists('threshold', $data)) {
            $result['threshold_milli'] = $data['threshold'] === null ? null : Quantity::toMilli((string) $data['threshold']);
        }

        /** @var array{name?: string, unit?: string, threshold_milli?: int|null, product_id?: string|null, status?: string} */
        return $result;
    }

    /** @return array<string, mixed> */
    private static function present(StockItem $i): array
    {
        return [
            'id' => $i->id,
            'name' => $i->name,
            'unit' => $i->unit,
            'quantity' => Quantity::toDecimal($i->quantity_milli),
            'threshold' => $i->threshold_milli === null ? null : Quantity::toDecimal($i->threshold_milli),
            'is_low' => $i->status === 'active' && $i->isLow(),
            'product_id' => $i->product_id,
            'status' => $i->status,
            'updated_at' => $i->updated_at->toIso8601String(),
        ];
    }

    private function authorizeFor(Request $request, Permission $permission): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, $permission, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
