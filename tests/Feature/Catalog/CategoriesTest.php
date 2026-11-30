<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Catégories — règles R44 à R46.
*/

it('crée catégories et sous-catégories, avec un texte traduisible', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $drinks = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), [
        'name' => ['fr' => 'Boissons', 'en' => 'Drinks'],
    ])->assertCreated()->assertJsonPath('data.name.en', 'Drinks')->json('data.id');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), [
        'name' => ['fr' => 'Cocktails'], 'parent_id' => $drinks,
    ])->assertCreated()->assertJsonPath('data.parent_id', $drinks);
});

it('exige le texte dans la langue de l’établissement (R46)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['en' => 'Drinks']])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['name']]);
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => '   ']])
        ->assertStatus(422);
});

it('limite à deux niveaux (R44)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $drinks = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Boissons']])->json('data.id');
    $cocktails = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Cocktails'], 'parent_id' => $drinks])->json('data.id');

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Mojitos'], 'parent_id' => $cocktails])
        ->assertStatus(422)->assertJsonPath('code', 'category_too_deep');

    $plats = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Plats']])->json('data.id');
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/categories/{$drinks}"), ['parent_id' => $plats])
        ->assertStatus(422)->assertJsonPath('code', 'category_too_deep');
});

it('refuse deux catégories du même nom au même niveau, sans tenir compte de la casse (R44)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Plats']])->assertCreated();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'PLATS']])
        ->assertStatus(422)->assertJsonPath('code', 'category_name_taken');
});

it('ne supprime qu’une catégorie vide (R45)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $product = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/categories/{$category}"))
        ->assertStatus(409)->assertJsonPath('code', 'category_not_empty');

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/products/{$product}"))->assertNoContent();
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/categories/{$category}"))->assertNoContent();
});

it('rend visible le catalogue au personnel, mais réserve sa gestion (catalog.manage)', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $waiter = memberOf($establishment, SystemRole::Waiter);
    $stock = memberOf($establishment, SystemRole::StockManager);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($establishment, '/categories'))->assertOk();
    $this->actingAs($waiter, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'X']])->assertStatus(403);
    $this->actingAs($stock, 'sanctum')->postJson(establishmentApi($establishment, '/categories'), ['name' => ['fr' => 'Desserts']])->assertCreated();
});
