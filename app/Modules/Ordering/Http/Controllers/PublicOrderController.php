<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\Ordering\Actions\SubmitOrder;
use App\Modules\Ordering\Http\OrderPresenter;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderLineBuilder;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Data\CustomerSessionData;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Money\Money;
use App\Support\Realtime\Channels;
use App\Support\Security\SecretToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Commande et suivi côté client (cahier §4.4, §4.5, §15.2 ; R71 à R84).
 */
final class PublicOrderController extends Controller
{
    public const MAX_LINES = 50;

    /** POST /public/orders — session client obligatoire, en-tête Idempotency-Key (UUID). */
    public function store(Request $request, SubmitOrder $submit): JsonResponse
    {
        $session = self::session($request);
        $key = (string) $request->header('Idempotency-Key', '');

        if (! Str::isUuid($key)) {
            throw new BusinessRuleViolation(
                'idempotency_key_required',
                'La confirmation n’a pas pu être identifiée. Rechargez la page puis réessayez.',
                400,
            );
        }

        $validated = $request->validate([
            ...self::itemRules(),
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'customer_note' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        ['order' => $order, 'replayed' => $replayed] = $submit($session, strtolower($key), [
            'items' => self::items($validated),
            'customer_name' => self::stringOrNull($validated, 'customer_name'),
            'customer_phone' => self::stringOrNull($validated, 'customer_phone'),
            'customer_note' => self::stringOrNull($validated, 'customer_note'),
        ]);

        $order->load('items');

        return new JsonResponse(
            ['data' => OrderPresenter::forCustomer($order, app(TableDirectory::class)->find($order->table_id))],
            $replayed ? 200 : 201,
            ['Cache-Control' => 'no-store'],
        );
    }

    /**
     * POST /public/orders/quote — devis du panier par le serveur, sans rien enregistrer
     * (§4.4 : taxes et total affichés avant confirmation).
     */
    public function quote(Request $request, SubmitOrder $submit): JsonResponse
    {
        $session = self::session($request);
        $quote = $submit->quote($session, self::items($request->validate(self::itemRules())));
        $currency = $quote['currency'];
        $money = fn (int $amount): array => Money::of($amount, $currency)->toApi();

        return new JsonResponse([
            'data' => [
                'items' => array_map(fn (array $l): array => [
                    'product_id' => $l['product_id'],
                    'quantity' => $l['quantity'],
                    'unit_price' => $money((int) $l['unit_price_snapshot']),
                    'line_total' => $money((int) $l['line_total']),
                    'line_tax' => $money((int) $l['line_tax']),
                ], $quote['lines']),
                'subtotal' => $money($quote['subtotal']),
                'tax_total' => $money($quote['tax_total']),
                'discount_total' => $money(0),
                'fees_total' => $money(0),
                'total' => $money($quote['total']),
                'currency' => $currency,
                'prices_include_tax' => $quote['prices_include_tax'],
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /public/orders/{trackingToken} — le jeton secret suffit (R83). */
    public function show(string $trackingToken): JsonResponse
    {
        $order = $this->byTrackingToken($trackingToken);
        $order->load(['items', 'history']);

        return new JsonResponse(
            ['data' => OrderPresenter::forCustomer($order, app(TableDirectory::class)->find($order->table_id))],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    /** GET /public/my-orders — commandes de la session client courante (R83). */
    public function mine(Request $request): JsonResponse
    {
        $session = self::session($request);
        $orders = Order::query()
            ->where('customer_session_id', $session->id)
            ->with(['items', 'history'])
            ->orderByDesc('submitted_at')
            // Départage stable de deux commandes du même instant.
            ->orderByDesc('business_date')
            ->orderByDesc('order_number')
            ->limit(50)
            ->get();
        $table = app(TableDirectory::class)->find($session->tableId);

        return new JsonResponse(
            ['data' => $orders->map(fn (Order $o): array => OrderPresenter::forCustomer($o, $o->table_id === $session->tableId ? $table : null))->values()],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    /**
     * Autorisation du canal temps réel de suivi (R99) : le détenteur du jeton de suivi,
     * et lui seul, peut écouter « tracking.{commande} ». Signature au format Pusher,
     * calculée localement par le pilote Reverb.
     */
    public function realtimeAuth(Request $request, string $trackingToken): JsonResponse
    {
        $order = $this->byTrackingToken($trackingToken);

        /** @var array{socket_id: string, channel_name: string} $data */
        $data = $request->validate([
            'socket_id' => ['required', 'string', 'max:50', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'max:200'],
        ]);

        if ($data['channel_name'] !== 'private-'.Channels::tracking($order->id)) {
            throw new AccessDeniedHttpException;
        }

        $signature = Broadcast::connection()->validAuthenticationResponse($request, true);

        if (! is_array($signature)) {
            throw new BusinessRuleViolation('realtime_unavailable', 'Le suivi en direct n’est pas disponible : la page s’actualise périodiquement.', 503);
        }

        return new JsonResponse($signature, 200, ['Cache-Control' => 'no-store']);
    }

    private function byTrackingToken(string $trackingToken): Order
    {
        if (! SecretToken::isWellFormed($trackingToken)) {
            throw new NotFoundHttpException;
        }

        $tenant = $this->tenant();

        // Recherche hors contexte : le jeton secret (hash unique) désigne la commande.
        $order = $tenant->withoutScope(fn (): ?Order => Order::query()
            ->where('public_tracking_token_hash', SecretToken::hash($trackingToken))
            ->first()) ?? throw new NotFoundHttpException;

        $tenant->set($order->organization_id, $order->establishment_id);

        return $order;
    }

    /** @return array<string, list<string>> */
    private static function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            // Les autres champs d'une ligne (prix, total…) sont ignorés : le serveur recalcule tout (R73).
            'items.*' => ['required', 'array'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.option_ids' => ['sometimes', 'array', 'max:50'],
            'items.*.option_ids.*' => ['required', 'uuid'],
            'items.*.note' => ['sometimes', 'nullable', 'string', 'max:'.OrderLineBuilder::NOTE_MAX_LENGTH],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<array{product_id: string, quantity: int, option_ids: list<string>, note: string|null}>
     */
    private static function items(array $validated): array
    {
        /** @var list<array{product_id: string, quantity: int|string, option_ids?: list<string>, note?: string|null}> $rawItems */
        $rawItems = array_values((array) $validated['items']);

        return array_map(fn (array $i): array => [
            'product_id' => strtolower($i['product_id']),
            'quantity' => (int) $i['quantity'],
            'option_ids' => array_map(strtolower(...), $i['option_ids'] ?? []),
            'note' => isset($i['note']) && trim($i['note']) !== '' ? trim($i['note']) : null,
        ], $rawItems);
    }

    private static function session(Request $request): CustomerSessionData
    {
        $session = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);

        if (! $session instanceof CustomerSessionData) {
            throw new BusinessRuleViolation('customer_session_required', 'Scannez de nouveau le QR Code de votre table.', 401);
        }

        return $session;
    }

    /** @param array<string, mixed> $data */
    private static function stringOrNull(array $data, string $key): ?string
    {
        return isset($data[$key]) && is_string($data[$key]) ? $data[$key] : null;
    }
}
