<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Ordering\Contracts\CustomerDataScope;
use App\Support\Privacy\ErasureTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Effacement sur demande des données d'un client (décision D7 ; docs/15 R197 à R199) :
 * tout ou rien, montants intacts, journalisé sans aucune donnée personnelle.
 */
final class CustomerErasureController extends Controller
{
    public function __invoke(Request $request, string $establishment, string $order, CustomerDataScope $scopes, AuditLogger $audit): JsonResponse
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        $establishmentId = $this->tenant()->requireEstablishmentId();
        $this->authorizer()->authorize($userId, Permission::CustomersErase, $establishmentId);

        /** @var array{reason: string, same_phone?: bool} $data */
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'same_phone' => ['sometimes', 'boolean'],
        ]);
        $samePhone = (bool) ($data['same_phone'] ?? false);

        $counts = DB::transaction(function () use ($scopes, $order, $samePhone): array {
            $scope = $scopes->forOrder($order, $samePhone) ?? throw new NotFoundHttpException;
            /** @var iterable<ErasureTask> $tasks */
            $tasks = app()->tagged(ErasureTask::TAG);
            $counts = ['orders_in_scope' => count($scope->orderIds)];

            foreach ($tasks as $task) {
                $counts[$task->name()] = $task->erase($scope);
            }

            return $counts;
        });

        // R199 : le journal garde qui, quand, pourquoi et combien ; jamais ce qui a été effacé.
        $audit->record(
            'privacy.customer_data_erased', 'order', $order,
            $this->tenant()->requireOrganizationId(), $establishmentId,
            null, ['reason' => trim($data['reason']), 'same_phone' => $samePhone, 'counts' => $counts], $userId,
        );

        return new JsonResponse(['data' => $counts]);
    }
}
