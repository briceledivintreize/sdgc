<?php

declare(strict_types=1);

use App\Modules\Establishments\Actions\CreateEstablishment;
use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Modules\Tenancy\Contracts\Memberships;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Configuration Pest
|--------------------------------------------------------------------------
| Les tests Feature tournent sur PostgreSQL (base sgdc_testing) : contraintes,
| JSONB, verrous et ON CONFLICT doivent être testés sur le vrai moteur
| (docs/01-architecture.md §15).
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| Aides de test — passent par le vrai code métier, pas par des insertions brutes
|--------------------------------------------------------------------------
*/

/** Un propriétaire et son premier établissement, créés via l'action métier réelle. */
function ownerWithEstablishment(string $name = 'Le Baobab'): array
{
    $owner = User::factory()->create();

    $establishment = app(CreateEstablishment::class)($owner->id, [
        'name' => $name,
        'type' => 'restaurant',
        'timezone' => 'Africa/Douala',
        'currency' => 'XAF',
        'locale' => 'fr',
    ]);

    return [$owner, $establishment];
}

function systemRole(SystemRole $role): Role
{
    return Role::query()->whereNull('establishment_id')->where('key', $role->value)->firstOrFail();
}

/** Ajoute un membre à l'établissement avec les rôles donnés (état résultant d'une invitation acceptée). */
function memberOf(Establishment $establishment, SystemRole|Role ...$roles): User
{
    $user = User::factory()->create();
    $memberships = app(Memberships::class);
    $memberships->ensureOrganizationMember($establishment->organization_id, $user->id);
    $memberships->ensureEstablishmentMember($establishment->organization_id, $establishment->id, $user->id);

    foreach ($roles as $role) {
        UserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => $role instanceof Role ? $role->id : systemRole($role)->id,
            'organization_id' => $establishment->organization_id,
            'establishment_id' => $establishment->id,
        ]);
    }

    return $user;
}

/**
 * Crée une zone et une table via l'API réelle ; renvoie [areaId, tableId].
 *
 * @return array{0: string, 1: string}
 */
function areaAndTable(Establishment $establishment, User $manager, string $tableName = '08', string $areaName = 'Salle principale'): array
{
    $test = test();
    $areaId = $test->actingAs($manager, 'sanctum')
        ->postJson(establishmentApi($establishment, '/areas'), ['name' => $areaName])
        ->assertCreated()->json('data.id');
    $tableId = $test->actingAs($manager, 'sanctum')
        ->postJson(establishmentApi($establishment, '/tables'), ['area_id' => $areaId, 'display_name' => $tableName, 'capacity' => 4])
        ->assertCreated()->json('data.id');

    return [$areaId, $tableId];
}

/**
 * Génère un QR via l'API réelle ; renvoie [qrCodeId, jeton en clair extrait de l'URL].
 *
 * @return array{0: string, 1: string}
 */
function qrFor(Establishment $establishment, User $manager, string $tableId, string $kind = 'production'): array
{
    $data = test()->actingAs($manager, 'sanctum')
        ->postJson(establishmentApi($establishment, "/tables/{$tableId}/qr-codes"), ['kind' => $kind])
        ->assertCreated()->json('data');

    return [$data['id'], basename((string) $data['url'])];
}

/**
 * Prépare un poste (cuisine) et une catégorie via l'API réelle ; renvoie [stationId, categoryId].
 *
 * @return array{0: string, 1: string}
 */
function catalogBasics(Establishment $establishment, User $manager, string $categoryName = 'Plats'): array
{
    $test = test();
    $station = $test->actingAs($manager, 'sanctum')
        ->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Cuisine', 'station_type' => 'kitchen'])
        ->assertCreated()->json('data.id');
    $category = $test->actingAs($manager, 'sanctum')
        ->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => $categoryName]])
        ->assertCreated()->json('data.id');

    return [$station, $category];
}

/** @return array<string, mixed> */
function productPayload(string $categoryId, array $overrides = []): array
{
    return [
        'category_id' => $categoryId,
        'name' => ['fr' => 'Poulet DG', 'en' => 'Chicken DG'],
        'description' => ['fr' => 'Poulet, plantain mûr, légumes'],
        'base_price' => '6500',
        ...$overrides,
    ];
}

function api(string $path = ''): string
{
    return '/api/v1'.$path;
}

function establishmentApi(Establishment $establishment, string $path = ''): string
{
    return api("/establishments/{$establishment->id}{$path}");
}

/**
 * Établissement prêt à commander (Phase 4) : table, QR, poste, taxe par défaut
 * 19,25 %, un produit publié avec options, commandes ouvertes et session client.
 * Tout passe par l'API réelle.
 *
 * @param  array<string, mixed>  $productOverrides
 * @return array{owner: User, establishment: Establishment, areaId: string, tableId: string, qrToken: string, cookie: string, categoryId: string, product: array<string, mixed>}
 */
function readyToOrder(array $productOverrides = [], string $qrKind = 'production'): array
{
    $test = test();
    [$owner, $establishment] = ownerWithEstablishment();
    [$areaId, $tableId] = areaAndTable($establishment, $owner);
    [, $qrToken] = qrFor($establishment, $owner, $tableId, $qrKind);
    [, $categoryId] = catalogBasics($establishment, $owner);
    $test->actingAs($owner, 'sanctum')
        ->postJson(establishmentApi($establishment, '/tax-rules'), ['name' => 'TVA', 'rate' => '19.25', 'is_default' => true])
        ->assertCreated();

    $product = $test->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($categoryId, [
        'option_groups' => [
            [
                'name' => ['fr' => 'Accompagnement'],
                'selection_type' => 'single',
                'is_required' => true,
                'options' => [
                    ['name' => ['fr' => 'Plantain'], 'price_delta' => '0'],
                    ['name' => ['fr' => 'Frites'], 'price_delta' => '500'],
                ],
            ],
            [
                'name' => ['fr' => 'Suppléments'],
                'selection_type' => 'multiple',
                'is_required' => false,
                'max_selections' => 2,
                'options' => [
                    ['name' => ['fr' => 'Fromage'], 'price_delta' => '300'],
                    ['name' => ['fr' => 'Œuf'], 'price_delta' => '250'],
                    ['name' => ['fr' => 'Piment'], 'price_delta' => '0'],
                ],
            ],
        ],
        ...$productOverrides,
    ]))->assertCreated()->json('data');
    $test->actingAs($owner, 'sanctum')
        ->putJson(establishmentApi($establishment, "/products/{$product['id']}/availability"), ['status' => 'available'])
        ->assertOk();
    $test->actingAs($owner, 'sanctum')
        ->putJson(establishmentApi($establishment, '/order-acceptance'), ['status' => 'open'])
        ->assertOk();

    $cookie = customerCookie($qrToken);

    return compact('owner', 'establishment', 'areaId', 'tableId', 'qrToken', 'cookie', 'categoryId', 'product');
}

/** Scanne le QR (nouvel appareil) et renvoie la valeur du cookie de session client. */
function customerCookie(string $qrToken): string
{
    $response = test()->withCredentials()->postJson(api("/public/qr/{$qrToken}/session"))->assertSuccessful();

    return (string) $response->getCookie(CustomerSessions::COOKIE, false)?->getValue();
}

/** Requêtes du téléphone du client (cookie de session client, sans compte personnel). */
function asCustomer(string $cookie): TestCase
{
    $test = test();
    app('auth')->forgetGuards();

    return $test->withCredentials()->withUnencryptedCookie(CustomerSessions::COOKIE, $cookie);
}

/**
 * Ligne de commande : produit + options choisies par leur nom français.
 *
 * @param  array<string, mixed>  $product
 * @param  list<string>  $optionNames
 * @return array{product_id: string, quantity: int, option_ids: list<string>, note?: string|null}
 */
function orderLine(array $product, int $quantity = 1, array $optionNames = ['Plantain'], ?string $note = null): array
{
    $ids = [];

    foreach ($product['option_groups'] as $group) {
        foreach ($group['options'] as $option) {
            if (in_array($option['name']['fr'], $optionNames, true)) {
                $ids[] = $option['id'];
            }
        }
    }

    return ['product_id' => $product['id'], 'quantity' => $quantity, 'option_ids' => $ids, ...($note !== null ? ['note' => $note] : [])];
}

/**
 * Phase 5 : commande multi-postes (scénario 3). Ajoute un poste Bar et un cocktail
 * routé vers le bar, puis le client commande un plat (cuisine) et deux cocktails (bar).
 *
 * @return array<string, mixed>
 */
function multiStationOrder(): array
{
    $ctx = readyToOrder();
    $test = test();
    $owner = $ctx['owner'];
    $establishment = $ctx['establishment'];

    $kitchenId = collect($test->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/preparation-stations'))->json('data'))
        ->firstWhere('name', 'Cuisine')['id'];
    $barId = $test->actingAs($owner, 'sanctum')
        ->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Bar', 'station_type' => 'bar'])
        ->assertCreated()->json('data.id');
    $cocktail = $test->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($ctx['categoryId'], [
        'name' => ['fr' => 'Mojito'],
        'base_price' => '3000',
        'preparation_station_id' => $barId,
    ]))->assertCreated()->json('data');
    $test->actingAs($owner, 'sanctum')
        ->putJson(establishmentApi($establishment, "/products/{$cocktail['id']}/availability"), ['status' => 'available'])
        ->assertOk();

    $trackingToken = asCustomer($ctx['cookie'])->postJson(api('/public/orders'), [
        'items' => [orderLine($ctx['product'], 1, ['Plantain'], 'Sans piment'), ['product_id' => $cocktail['id'], 'quantity' => 2, 'option_ids' => []]],
        'customer_note' => 'Anniversaire',
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.tracking_token');

    $orderId = $test->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/orders'))->json('data.0.id');

    return [...$ctx, 'kitchenId' => $kitchenId, 'barId' => $barId, 'cocktail' => $cocktail, 'orderId' => $orderId, 'trackingToken' => $trackingToken];
}

/** Accepte la commande (gérant propriétaire) et renvoie les tickets indexés par nom de poste. */
function acceptOrder(array $ctx): array
{
    $data = test()->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], "/orders/{$ctx['orderId']}/accept"))
        ->assertOk()->json('data');

    return collect($data['tickets'])->keyBy('station_name')->all();
}

/**
 * Pilote Reverb réel (signature calculée localement, aucun réseau) pour tester
 * l'autorisation des canaux : le pilote « null » des tests accepte tout.
 */
function useReverbBroadcaster(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 9,
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.options.useTLS' => false,
    ]);
    app(BroadcastManager::class)->forgetDrivers();
    require base_path('routes/channels.php');
}

/**
 * Phase 7 : commande multi-postes acceptée (Poulet DG 6 500 + 2 Mojito 3 000 = 12 500 XAF),
 * avec sa session de table.
 *
 * @return array<string, mixed>
 */
function billableTable(): array
{
    $ctx = multiStationOrder();
    $ctx['tickets'] = acceptOrder($ctx);
    $ctx['sessionId'] = (string) DB::table('orders')->where('id', $ctx['orderId'])->value('table_session_id');

    return $ctx;
}

/** Prépare l'addition de la table (gérant) et la renvoie. */
function prepareInvoice(array $ctx): array
{
    return test()->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], '/invoices'), ['table_session_id' => $ctx['sessionId']])
        ->assertSuccessful()->json('data');
}

/** Paiement par l'API réelle, avec une clé d'idempotence (nouvelle par défaut). */
function pay(array $ctx, string $invoiceId, array $body, ?string $key = null, ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? $ctx['owner'], 'sanctum')->postJson(
        establishmentApi($ctx['establishment'], "/invoices/{$invoiceId}/payments"),
        $body,
        ['Idempotency-Key' => $key ?? (string) Str::uuid()],
    );
}

/** Ouvre la caisse avec un fond initial. */
function openCash(array $ctx, string $opening = '10000'): array
{
    return test()->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], '/cash/sessions'), ['opening_amount' => $opening])
        ->assertCreated()->json('data');
}

/**
 * Journée type : commande 1 (12 500, TVA 19,25 % incluse) payée par carte avec pourboire ;
 * commande 2 (6 500) acceptée, non payée ; commande 3 refusée.
 */
function businessDay(): array
{
    $ctx = billableTable();
    $e = $ctx['establishment'];
    $invoice = prepareInvoice($ctx);
    pay($ctx, $invoice['id'], ['amount' => '12500', 'tip' => '700', 'method' => 'card', 'reference' => 'TPE'])->assertCreated();

    foreach (['accept', 'reject'] as $action) {
        asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $id = DB::table('orders')->where('status', 'submitted')->value('id');
        test()->actingAs($ctx['owner'], 'sanctum')
            ->postJson(establishmentApi($e, "/orders/{$id}/{$action}"), $action === 'reject' ? ['reason' => 'Fermeture'] : [])
            ->assertOk();
    }

    return $ctx;
}
