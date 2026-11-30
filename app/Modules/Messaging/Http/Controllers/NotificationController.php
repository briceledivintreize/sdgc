<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Messaging\Models\InAppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Notifications personnelles du membre connecté, dans l'établissement courant (R125).
 * Chacun ne voit que les siennes.
 */
final class NotificationController extends Controller
{
    private const LIMIT = 50;

    public function index(Request $request): JsonResponse
    {
        $userId = $this->authorizeView($request);

        $mine = InAppNotification::query()->where('recipient_user_id', $userId);
        $items = (clone $mine)->orderByDesc('created_at')->limit(self::LIMIT)->get();

        return new JsonResponse([
            'data' => $items->map(fn (InAppNotification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'payload' => $n->payload,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at->toIso8601String(),
            ])->values(),
            'meta' => ['unread' => (clone $mine)->whereNull('read_at')->count()],
        ]);
    }

    public function read(Request $request, string $establishment, string $notification): JsonResponse
    {
        $userId = $this->authorizeView($request);
        $model = (Str::isUuid($notification)
            ? InAppNotification::query()->where('recipient_user_id', $userId)->find($notification)
            : null) ?? throw new NotFoundHttpException;

        $model->read_at ??= now();
        $model->save();

        return new JsonResponse(null, 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        $userId = $this->authorizeView($request);
        InAppNotification::query()->where('recipient_user_id', $userId)->whereNull('read_at')->update(['read_at' => now()]);

        return new JsonResponse(null, 204);
    }

    private function authorizeView(Request $request): string
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $this->authorizer()->authorize($userId, Permission::EstablishmentView, $this->tenant()->requireEstablishmentId());

        return $userId;
    }
}
