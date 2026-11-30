<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Produits, options, disponibilité — règles R46 à R54, R56, R64, R65.
| Livrable de la Phase 3 : « un gérant peut publier et gérer le menu ».
*/

function optionGroups(): array
{
    return [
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
                ['name' => ['fr' => 'Piment'], 'price_delta' => '0'],
                ['name' => ['fr' => 'Fromage'], 'price_delta' => '300'],
                ['name' => ['fr' => 'Œuf'], 'price_delta' => '250'],
            ],
        ],
    ];
}

it('crée un produit en brouillon, avec prix en entier, options et devise de l’établissement (R47, R48)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, [
        'option_groups' => optionGroups(),
        'allergens' => ['œuf'],
        'tags' => ['épicé'],
        'max_quantity_per_order' => 5,
    ]))
        ->assertCreated()
        ->assertJsonPath('data.availability_status', 'hidden')
        ->assertJsonPath('data.orderable_now', false)
        ->assertJsonPath('data.unavailable_reason', 'not_published')
        ->assertJsonPath('data.price', ['amount' => 6500, 'currency' => 'XAF', 'decimal' => '6500'])
        ->assertJsonPath('data.option_groups.0.min_selections', 1)
        ->assertJsonPath('data.option_groups.0.max_selections', 1)
        ->assertJsonPath('data.option_groups.0.options.1.price_delta.amount', 500)
        ->assertJsonPath('data.option_groups.1.max_selections', 2)
        ->assertJsonPath('data.name.en', 'Chicken DG');
});

it('lit un prix décimal exactement, sans arrondi silencieux (R47)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['base_price' => '6500.50']))
        ->assertStatus(422)->assertJsonStructure(['errors' => ['base_price']]);
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['base_price' => '-100']))
        ->assertStatus(422);
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['base_price' => 6500.5]))
        ->assertStatus(422);
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['base_price' => 6500]))
        ->assertCreated()->assertJsonPath('data.price.amount', 6500);
});

it('valide la cohérence des groupes d’options (R52)', function (array $group, string $message): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['option_groups' => [$group]]))
        ->assertStatus(422)->assertJsonPath('code', 'invalid_option_group')
        ->assertJsonPath('detail', fn (string $d): bool => str_contains($d, $message));
})->with([
    'unique avec max 2' => [['name' => ['fr' => 'T'], 'selection_type' => 'single', 'is_required' => false, 'max_selections' => 2, 'options' => [['name' => ['fr' => 'A']], ['name' => ['fr' => 'B']]]], 'maximum de 1'],
    'obligatoire avec min 0' => [['name' => ['fr' => 'T'], 'selection_type' => 'multiple', 'is_required' => true, 'min_selections' => 0, 'options' => [['name' => ['fr' => 'A']]]], 'au moins un choix'],
    'min > max' => [['name' => ['fr' => 'T'], 'selection_type' => 'multiple', 'is_required' => false, 'min_selections' => 2, 'max_selections' => 1, 'options' => [['name' => ['fr' => 'A']], ['name' => ['fr' => 'B']]]], 'minimum dépasse'],
    'max > options' => [['name' => ['fr' => 'T'], 'selection_type' => 'multiple', 'is_required' => false, 'max_selections' => 3, 'options' => [['name' => ['fr' => 'A']]]], 'nombre d’options'],
]);

it('refuse un supplément négatif (R53)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['option_groups' => [[
        'name' => ['fr' => 'Taille'], 'selection_type' => 'single', 'is_required' => true,
        'options' => [['name' => ['fr' => 'Petite'], 'price_delta' => '-500']],
    ]]]))->assertStatus(422)->assertJsonStructure(['errors' => ['option_groups.0.options.0.price_delta']]);
});

it('remplace toutes les options en un seul envoi (R54) et le journalise', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['option_groups' => optionGroups()]))->json('data.id');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/products/{$id}"), ['option_groups' => [optionGroups()[1]]])
        ->assertOk()->assertJsonCount(1, 'data.option_groups')->assertJsonPath('data.option_groups.0.name.fr', 'Suppléments');

    // Une modification sans « option_groups » ne touche pas aux options.
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/products/{$id}"), ['base_price' => '7000'])
        ->assertOk()->assertJsonCount(1, 'data.option_groups');

    $actions = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))->json('data'));
    expect($actions->pluck('action'))->toContain('product.options_replaced')
        ->and($actions->firstWhere('action', 'product.updated')['after']['price'])->toBe('7000');
});

it('publie un produit routé vers un poste, et refuse de publier sans poste (R48, R56)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $category = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Plats']])->json('data.id');
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])
        ->assertStatus(422)->assertJsonPath('code', 'no_preparation_station');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Cuisine', 'station_type' => 'kitchen'])->assertCreated();

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])
        ->assertOk()->assertJsonPath('data.availability_status', 'available')->assertJsonPath('data.orderable_now', true);
});

it('permet au personnel de marquer « épuisé », mais pas de publier ni de masquer (§6.4)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');
    $kitchen = memberOf($establishment, SystemRole::Kitchen);
    $cashier = memberOf($establishment, SystemRole::Cashier);

    $this->actingAs($kitchen, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])->assertStatus(403);
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])->assertOk();

    $this->actingAs($kitchen, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'sold_out'])
        ->assertOk()->assertJsonPath('data.unavailable_reason', 'sold_out');
    $this->actingAs($cashier, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])->assertStatus(403);
    $this->actingAs($kitchen, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'hidden'])->assertStatus(403);
    $this->actingAs($kitchen, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])->assertOk();

    $actions = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))->json('data'))->pluck('action');
    expect($actions)->toContain('product.published', 'product.sold_out', 'product.back_in_stock');
});

it('marque une option épuisée, sans toucher aux autres produits', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $product = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['option_groups' => optionGroups()]))->json('data');
    $fries = $product['option_groups'][0]['options'][1]['id'];
    $waiter = memberOf($establishment, SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$product['id']}/options/{$fries}/availability"), ['status' => 'sold_out'])
        ->assertOk()->assertJsonPath('data.availability_status', 'sold_out');

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, "/products/{$product['id']}"))
        ->assertJsonPath('data.option_groups.0.options.1.availability_status', 'sold_out')
        ->assertJsonPath('data.option_groups.0.options.0.availability_status', 'available');
});

it('rend un produit indisponible si sa catégorie est masquée (R49)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$id}/availability"), ['status' => 'available'])->assertOk();

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/categories/{$category}"), ['status' => 'hidden'])->assertOk();

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, "/products/{$id}"))
        ->assertJsonPath('data.orderable_now', false)->assertJsonPath('data.unavailable_reason', 'category_hidden');
});

it('enregistre plages horaires et zones autorisées (R50, R51)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    [$vip] = areaAndTable($establishment, $owner, 'V1', 'VIP');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, [
        'availability_windows' => [['weekday' => 5, 'starts_at' => '22:00', 'ends_at' => '04:00']],
        'area_ids' => [$vip],
    ]))->assertCreated()
        ->assertJsonPath('data.availability_windows.0', ['weekday' => 5, 'starts_at' => '22:00', 'ends_at' => '04:00'])
        ->assertJsonPath('data.area_ids', [$vip]);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, [
        'name' => ['fr' => 'Autre'],
        'availability_windows' => [['weekday' => 5, 'starts_at' => '22:00', 'ends_at' => '22:00']],
    ]))->assertStatus(422)->assertJsonStructure(['errors' => ['availability_windows.0.ends_at']]);
});

it('refuse une zone, une catégorie ou un poste d’un autre établissement', function (): void {
    [$owner, $establishment] = ownerWithEstablishment('A');
    [, $category] = catalogBasics($establishment, $owner);
    [$ownerB, $b] = ownerWithEstablishment('B');
    [$stationB, $categoryB] = catalogBasics($b, $ownerB);
    [$areaB] = areaAndTable($b, $ownerB);

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($categoryB))
        ->assertStatus(422)->assertJsonPath('code', 'category_not_found');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['preparation_station_id' => $stationB]))
        ->assertStatus(422)->assertJsonPath('code', 'station_not_found');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['area_ids' => [$areaB]]))
        ->assertStatus(422)->assertJsonPath('code', 'area_not_found');
});

it('refuse deux produits de même référence (SKU)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['sku' => 'PLT-01']))->assertCreated();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['name' => ['fr' => 'Autre'], 'sku' => 'PLT-01']))
        ->assertStatus(422)->assertJsonPath('code', 'sku_taken');
});

it('incrémente la version du catalogue à chaque modification (R64)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $version = fn (): int => $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/categories'))->json('catalog_version');

    $before = $version();
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');
    $afterCreate = $version();
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/products/{$id}"), ['base_price' => '7000'])->assertOk();

    expect($afterCreate)->toBe($before + 1)->and($version())->toBe($before + 2);
});

it('fige la devise d’un établissement dès qu’il a un produit (R47)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment), ['currency' => 'EUR'])->assertOk();
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment), ['currency' => 'XAF'])->assertOk();

    [, $category] = catalogBasics($establishment, $owner);
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->assertCreated();

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment), ['currency' => 'EUR'])
        ->assertStatus(409)->assertJsonPath('code', 'currency_locked');
});

it('liste les produits, filtrés par catégorie', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $plats] = catalogBasics($establishment, $owner);
    $boissons = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Boissons']])->json('data.id');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($plats))->assertCreated();
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($boissons, ['name' => ['fr' => 'Jus de bissap'], 'base_price' => '1000']))->assertCreated();

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/products'))->assertJsonCount(2, 'data');
    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, "/products?category_id={$boissons}"))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name.fr', 'Jus de bissap');
});
