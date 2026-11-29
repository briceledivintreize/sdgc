<?php

declare(strict_types=1);

namespace App\Modules\AuditSecurity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AuditSecurity\Models\AuditLog;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\UserDirectory;
use App\Support\Collections\Ids;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditLogController extends Controller
{
    public function index(Request $request, TenantContext $context, Authorizer $authorizer, UserDirectory $users): JsonResponse
    {
        $authorizer->authorize((string) $request->user()?->getAuthIdentifier(), Permission::AuditView, $context->requireEstablishmentId());

        // Le scope tenant (BelongsToEstablishment) limite d'office à l'établissement courant.
        $page = AuditLog::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(50);

        $names = $users->names(Ids::of(collect($page->items())->pluck('actor_user_id')));

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'entity_type' => $log->entity_type,
                'entity_id' => $log->entity_id,
                'actor' => $log->actor_user_id === null ? null : [
                    'id' => $log->actor_user_id,
                    'name' => $names[$log->actor_user_id] ?? null,
                ],
                'before' => $log->before_snapshot,
                'after' => $log->after_snapshot,
                'created_at' => $log->created_at->toIso8601ZuluString(),
            ])->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }
}
