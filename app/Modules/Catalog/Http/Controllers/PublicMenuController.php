<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Contracts\CatalogReader;
use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\FloorManagement\Contracts\TableDirectory;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\QrAccess\Data\CustomerSessionData;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Menu public de la table du client (R66 à R69). L'établissement et la zone sont
 * déduits de la session client (middleware « customer.session »), jamais du navigateur.
 */
final class PublicMenuController extends Controller
{
    public function __invoke(Request $request, CatalogReader $catalog, EstablishmentDirectory $establishments, TableDirectory $tables): JsonResponse
    {
        /** @var CustomerSessionData $session */
        $session = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);
        $establishment = $establishments->find($session->establishmentId);
        $table = $tables->find($session->tableId);
        $settings = $establishments->settings($session->establishmentId);
        $now = CarbonImmutable::now($establishment->timezone ?? 'UTC');

        return new JsonResponse([
            'data' => [
                'establishment' => [
                    'name' => $establishment?->name,
                    'currency' => $establishment?->currency,
                    'locale' => $establishment?->locale,
                ],
                'table' => ['name' => $table?->displayName, 'label' => $table?->typeLabel, 'area' => $table?->areaName],
                'mode' => $session->isTest ? 'test' : 'production',
                // R69 : le menu reste consultable quand les commandes sont suspendues.
                'ordering' => [
                    'available' => (bool) $establishment?->acceptsOrders() && ! (bool) $table?->isOutOfService(),
                    'reason' => match (true) {
                        ! (bool) $establishment?->acceptsOrders() => 'orders_paused',
                        (bool) $table?->isOutOfService() => 'table_unavailable',
                        default => null,
                    },
                    'allow_notes' => $settings->allowNotes,
                    'require_customer_name' => $settings->requireCustomerName,
                    'require_customer_phone' => $settings->requireCustomerPhone,
                ],
                'prices_include_tax' => $settings->pricesIncludeTax,
                ...$catalog->publicMenu($now, $table?->areaId),
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
