<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Actions\CloseTableSession;
use App\Modules\FloorManagement\Actions\OpenTableSession;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\IdentityAccess\Contracts\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Ouverture et clôture des sessions de table (règles R27 à R30). */
final class TableSessionController extends Controller
{
    public function store(Request $request, string $establishment, string $table, OpenTableSession $open): JsonResponse
    {
        $actorId = $this->authorizeOperate($request);
        $data = $request->validate([
            'guest_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'responsible_user_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $tableModel = (Str::isUuid($table) ? ServiceTable::query()->find($table) : null) ?? throw new NotFoundHttpException;

        $session = $open(
            $actorId,
            $tableModel->id,
            isset($data['guest_count']) ? (int) $data['guest_count'] : null,
            $data['responsible_user_id'] ?? null,
        );

        return new JsonResponse(['data' => self::present($session)], 201);
    }

    public function close(Request $request, string $establishment, string $session, CloseTableSession $close): JsonResponse
    {
        $actorId = $this->authorizeOperate($request);

        if (! Str::isUuid($session)) {
            throw new NotFoundHttpException;
        }

        /** @var array{leave_balance_reason?: string|null} $data */
        $data = $request->validate(['leave_balance_reason' => ['sometimes', 'nullable', 'string', 'min:3', 'max:255']]);
        $reason = $data['leave_balance_reason'] ?? null;

        // R143 : laisser un solde est une correction financière.
        if ($reason !== null) {
            $this->authorizer()->authorize($actorId, Permission::PaymentsCorrect, $this->tenant()->requireEstablishmentId());
        }

        return new JsonResponse(['data' => self::present($close($actorId, $session, $reason))]);
    }

    /** @return array<string, mixed> */
    private static function present(TableSession $session): array
    {
        return [
            'id' => $session->id,
            'table_id' => $session->table_id,
            'status' => $session->status,
            'guest_count' => $session->guest_count,
            'responsible_user_id' => $session->responsible_user_id,
            'opened_at' => $session->opened_at->toIso8601ZuluString(),
            'closed_at' => $session->closed_at?->toIso8601ZuluString(),
        ];
    }

    private function authorizeOperate(Request $request): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, Permission::TablesOperate, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
