<?php

declare(strict_types=1);

namespace App\Modules\FloorManagement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Actions\HandleServiceRequest;
use App\Modules\FloorManagement\Models\ServiceRequest;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Data\CustomerSessionData;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Realtime\Channels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Demandes du client depuis son téléphone (cahier §4.2, §15.2 « assistance-request » ;
 * décision D5 ; R119 à R122). Session client obligatoire : la table vient du serveur.
 */
final class PublicServiceRequestController extends Controller
{
    public function index(Request $request, EstablishmentDirectory $establishments): JsonResponse
    {
        $session = self::session($request);
        $settings = $establishments->settings($session->establishmentId);

        $requests = ServiceRequest::query()
            ->where('customer_session_id', $session->id)
            ->where('created_at', '>=', now()->subHours(12))
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return new JsonResponse([
            'data' => $requests->map(fn (ServiceRequest $r): array => self::present($r))->values(),
            'meta' => [
                'call_waiter_enabled' => $settings->callWaiterEnabled,
                'bill_request_enabled' => $settings->billRequestEnabled,
                'realtime_channel' => Channels::customerSession($session->id),
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function store(Request $request, HandleServiceRequest $handle): JsonResponse
    {
        $session = self::session($request);
        /** @var array{type: string, note?: string|null} $data */
        $data = $request->validate([
            'type' => ['required', Rule::in(ServiceRequest::TYPES)],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        $note = isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null;

        $result = $handle->create($session, $data['type'], $note);

        return new JsonResponse(['data' => self::present($result['request'])], $result['created'] ? 201 : 200, ['Cache-Control' => 'no-store']);
    }

    /** Autorisation du canal « customer-session.{id} » (R122) par le cookie de session client. */
    public function realtimeAuth(Request $request): JsonResponse
    {
        $session = self::session($request);
        /** @var array{socket_id: string, channel_name: string} $data */
        $data = $request->validate([
            'socket_id' => ['required', 'string', 'max:50', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'max:200'],
        ]);

        if ($data['channel_name'] !== 'private-'.Channels::customerSession($session->id)) {
            throw new AccessDeniedHttpException;
        }

        $signature = Broadcast::connection()->validAuthenticationResponse($request, true);

        if (! is_array($signature)) {
            throw new BusinessRuleViolation('realtime_unavailable', 'Le suivi en direct n’est pas disponible : la page s’actualise périodiquement.', 503);
        }

        return new JsonResponse($signature, 200, ['Cache-Control' => 'no-store']);
    }

    /** @return array<string, mixed> */
    public static function present(ServiceRequest $request): array
    {
        return [
            'id' => $request->id,
            'type' => $request->type,
            'status' => $request->status,
            'note' => $request->note,
            'created_at' => $request->created_at->toIso8601String(),
            'acknowledged_at' => $request->acknowledged_at?->toIso8601String(),
            'resolved_at' => $request->resolved_at?->toIso8601String(),
        ];
    }

    private static function session(Request $request): CustomerSessionData
    {
        $session = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);

        if (! $session instanceof CustomerSessionData) {
            throw new BusinessRuleViolation('customer_session_required', 'Scannez de nouveau le QR Code de votre table.', 401);
        }

        return $session;
    }
}
