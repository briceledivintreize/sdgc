<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establishments\Data\EstablishmentData;
use App\Modules\FloorManagement\Data\TableData;
use App\Modules\QrAccess\Actions\ResolveQrToken;
use App\Modules\QrAccess\Actions\StartCustomerSession;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Models\TableQrToken;
use App\Modules\QrAccess\States\QrKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Parcours client public (cahier §4.1, §4.2 ; règles R36 à R43).
 * Le client n'envoie jamais de numéro de table : tout vient du jeton.
 */
final class PublicQrController extends Controller
{
    public const COOKIE = CustomerSessions::COOKIE;

    /** Résolution sans effet de bord (R39). */
    public function show(string $token, ResolveQrToken $resolve): JsonResponse
    {
        ['qr' => $qr, 'table' => $table, 'establishment' => $establishment] = $resolve($token);

        return new JsonResponse(['data' => self::present($qr, $table, $establishment)], 200, ['Cache-Control' => 'no-store']);
    }

    /** Ouvre ou reprend la session client de ce navigateur (R40, R41). */
    public function startSession(Request $request, string $token, StartCustomerSession $start): JsonResponse
    {
        $existing = $request->cookie(self::COOKIE);

        ['session' => $session, 'token' => $plain, 'resolved' => $resolved] = $start($token, is_string($existing) ? $existing : null);

        $response = new JsonResponse([
            'data' => [
                ...self::present($resolved['qr'], $resolved['table'], $resolved['establishment']),
                'session' => [
                    'expires_at' => $session->expires_at->toIso8601ZuluString(),
                    'resumed' => $plain === null,
                ],
            ],
        ], $plain === null ? 200 : 201, ['Cache-Control' => 'no-store']);

        if ($plain !== null) {
            $response->headers->setCookie(new Cookie(
                name: self::COOKIE,
                value: $plain,
                expire: $session->expires_at,
                path: '/',
                secure: $request->isSecure() || (bool) config('session.secure'),
                httpOnly: true,
                raw: false,
                sameSite: Cookie::SAMESITE_LAX,
            ));
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private static function present(TableQrToken $qr, TableData $table, EstablishmentData $establishment): array
    {
        return [
            // R33 : le mode test est toujours visible côté client.
            'mode' => $qr->kind === QrKind::Test ? 'test' : 'production',
            // Vérification visuelle avant commande (§4.1) : établissement, zone, table.
            'establishment' => [
                'name' => $establishment->name,
                'slug' => $establishment->slug,
                'locale' => $establishment->locale,
                'currency' => $establishment->currency,
            ],
            'area' => ['name' => $table->areaName],
            'table' => ['name' => $table->displayName, 'label' => $table->typeLabel],
            // Honnêteté (§0.1 r.8) : la commande n'est annoncée que si elle est réellement ouverte.
            'ordering' => [
                'available' => $establishment->acceptsOrders(),
                'reason' => $establishment->acceptsOrders() ? null : 'orders_paused',
            ],
        ];
    }
}
