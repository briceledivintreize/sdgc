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
use Illuminate\Foundation\Testing\RefreshDatabase;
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
