<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Actions;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableSessions;
use App\Modules\FloorManagement\Models\ServiceRequest;
use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Messaging\Contracts\Notifier;
use App\Modules\QrAccess\Data\CustomerSessionData;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Events\EventJournal;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Demandes des clients (décision D5 ; cahier §4.2 points 11 et 13 ; R119 à R123).
 * Demander l'addition ne déclenche aucun paiement : le personnel apporte l'addition.
 */
final readonly class HandleServiceRequest
{
    public function __construct(
        private EstablishmentDirectory $establishments,
        private TableSessions $tableSessions,
        private Notifier $notifier,
        private EventJournal $journal,
    ) {}

    /** @return array{request: ServiceRequest, created: bool} */
    public function create(CustomerSessionData $session, string $type, ?string $note): array
    {
        $settings = $this->establishments->settings($session->establishmentId);
        $enabled = $type === 'bill' ? $settings->billRequestEnabled : $settings->callWaiterEnabled;

        if (! $enabled) {
            throw new BusinessRuleViolation('service_request_disabled', 'Cette demande n’est pas proposée par l’établissement : adressez-vous au personnel.', 409);
        }

        // R120 : une seule demande en cours par type et par session client.
        $existing = self::pending($session->id, $type);

        if ($existing !== null) {
            return ['request' => $existing, 'created' => false];
        }

        try {
            $request = DB::transaction(function () use ($session, $type, $note): ServiceRequest {
                $request = ServiceRequest::query()->create([
                    'table_id' => $session->tableId,
                    'table_session_id' => $session->tableSessionId ?? $this->tableSessions->currentOpenSessionId($session->tableId),
                    'customer_session_id' => $session->id,
                    'type' => $type,
                    'note' => $note,
                    'status' => 'open',
                ]);

                $this->journal->record(
                    $session->organizationId, $session->establishmentId, 'service_request', $request->id,
                    'CustomerRequestReceived', ['type' => $type, 'table_id' => $session->tableId],
                    "service_request:{$request->id}:created",
                );

                self::broadcast($request, 'CustomerRequestReceived');

                $table = ServiceTable::query()->find($session->tableId);
                $this->notifier->notifyHolders(
                    $session->organizationId, $session->establishmentId, Permission::ServiceRequestsHandle, 'service_request',
                    ['request_id' => $request->id, 'type' => $type, 'table_id' => $session->tableId, 'table' => $table?->display_name],
                );

                return $request;
            });
        } catch (UniqueConstraintViolationException) {
            // Deux appuis simultanés : la contrainte unique a tranché, on renvoie la demande existante.
            $request = self::pending($session->id, $type) ?? throw new NotFoundHttpException;

            return ['request' => $request, 'created' => false];
        }

        return ['request' => $request, 'created' => true];
    }

    /** Prise en charge (R122). Idempotente. */
    public function acknowledge(string $requestId, string $userId): ServiceRequest
    {
        return $this->transition($requestId, function (ServiceRequest $r) use ($userId): bool {
            if ($r->status !== 'open') {
                return false;
            }
            $r->status = 'acknowledged';
            $r->acknowledged_by = $userId;
            $r->acknowledged_at = now();

            return true;
        });
    }

    /** Demande traitée (R122). Idempotente. */
    public function resolve(string $requestId, string $userId): ServiceRequest
    {
        return $this->transition($requestId, function (ServiceRequest $r) use ($userId): bool {
            if ($r->status === 'resolved') {
                return false;
            }
            if ($r->status === 'open') {
                $r->acknowledged_by = $userId;
                $r->acknowledged_at = now();
            }
            $r->status = 'resolved';
            $r->resolved_by = $userId;
            $r->resolved_at = now();

            return true;
        });
    }

    /** R123 : à la clôture de la session, les demandes en cours de la table sont annulées. */
    public static function cancelPendingForTable(string $tableId): void
    {
        $pending = ServiceRequest::query()->where('table_id', $tableId)->whereIn('status', ServiceRequest::PENDING)->lockForUpdate()->get();

        foreach ($pending as $request) {
            $request->status = 'cancelled';
            $request->save();
            self::broadcast($request, 'ServiceRequestUpdated');
        }
    }

    /** @param callable(ServiceRequest): bool $apply */
    private function transition(string $requestId, callable $apply): ServiceRequest
    {
        return DB::transaction(function () use ($requestId, $apply): ServiceRequest {
            $request = (Str::isUuid($requestId) ? ServiceRequest::query()->lockForUpdate()->find($requestId) : null)
                ?? throw new NotFoundHttpException;

            if ($request->status === 'cancelled') {
                throw new BusinessRuleViolation('service_request_closed', 'Cette demande a été annulée à la clôture de la table.', 409);
            }

            if ($apply($request)) {
                $request->save();
                $this->journal->record(
                    $request->organization_id, $request->establishment_id, 'service_request', $request->id,
                    'ServiceRequestUpdated', ['status' => $request->status],
                    "service_request:{$request->id}:{$request->status}",
                );
                self::broadcast($request, 'ServiceRequestUpdated');
            }

            return $request;
        });
    }

    private static function pending(string $customerSessionId, string $type): ?ServiceRequest
    {
        return ServiceRequest::query()
            ->where('customer_session_id', $customerSessionId)
            ->where('type', $type)
            ->whereIn('status', ServiceRequest::PENDING)
            ->first();
    }

    private static function broadcast(ServiceRequest $request, string $name): void
    {
        $channels = [Channels::floor($request->establishment_id)];

        if ($request->customer_session_id !== null) {
            $channels[] = Channels::customerSession($request->customer_session_id);
        }

        Realtime::afterCommit(new RealtimeEvent($name, $channels, [
            'request_id' => $request->id,
            'type' => $request->type,
            'status' => $request->status,
        ]));
    }
}
