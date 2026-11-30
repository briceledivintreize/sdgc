<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;

/*
| Postes de préparation (R55 à R57) et règles de taxe (R58 à R61).
*/

it('fait du premier poste le poste par défaut, et n’en garde qu’un (R55)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $kitchen = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Cuisine', 'station_type' => 'kitchen'])
        ->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');
    $bar = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Bar', 'station_type' => 'bar'])
        ->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');

    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/preparation-stations/{$bar}"), ['is_default' => true])->assertOk();

    $stations = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/preparation-stations'))->json('data'));
    expect($stations->where('is_default', true)->pluck('id')->all())->toBe([$bar])
        ->and($stations->firstWhere('id', $kitchen)['is_default'])->toBeFalse();
});

it('protège le poste par défaut et un poste utilisé (R57)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [$kitchen, $category] = catalogBasics($establishment, $owner);
    $bar = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Bar', 'station_type' => 'bar'])->json('data.id');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['preparation_station_id' => $bar]))->assertCreated();

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/preparation-stations/{$kitchen}"))
        ->assertStatus(409)->assertJsonPath('code', 'station_is_default');
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/preparation-stations/{$bar}"))
        ->assertStatus(409)->assertJsonPath('code', 'station_in_use');
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/preparation-stations/{$kitchen}"), ['status' => 'inactive'])
        ->assertStatus(422)->assertJsonPath('code', 'station_default_inactive');
});

it('valide le type de poste', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/preparation-stations'), ['name' => 'Piscine', 'station_type' => 'pool'])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['station_type']]);
});

it('crée des règles de taxe en pourcentage exact, avec une seule par défaut (R58)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $vat = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tax-rules'), ['name' => 'TVA', 'rate' => '19.25', 'is_default' => true])
        ->assertCreated()->assertJsonPath('data.rate', '19.25')->assertJsonPath('data.rate_basis_points', 1925)->json('data.id');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tax-rules'), ['name' => 'Réduit', 'rate' => '5,5', 'is_default' => true])
        ->assertCreated()->assertJsonPath('data.rate_basis_points', 550);

    $rules = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/tax-rules'))->json('data'));
    expect($rules->where('is_default', true))->toHaveCount(1)
        ->and($rules->firstWhere('id', $vat)['is_default'])->toBeFalse();
});

it('refuse un taux invalide ou supérieur à 100 %', function (string $rate): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tax-rules'), ['name' => 'X', 'rate' => $rate])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['rate']]);
})->with(['abc', '19.255', '-5', '100.01', '150']);

it('ne supprime pas une règle utilisée : on l’archive, et elle n’est plus attribuable (R60)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $rule = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/tax-rules'), ['name' => 'Alcool', 'rate' => '25'])->json('data.id');
    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['tax_rule_id' => $rule]))->assertCreated();

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/tax-rules/{$rule}"))
        ->assertStatus(409)->assertJsonPath('code', 'tax_rule_in_use');
    $this->actingAs($owner, 'sanctum')->patchJson(establishmentApi($establishment, "/tax-rules/{$rule}"), ['status' => 'inactive'])->assertOk();

    $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category, ['name' => ['fr' => 'Autre'], 'tax_rule_id' => $rule]))
        ->assertStatus(422)->assertJsonPath('code', 'tax_rule_not_assignable');
});

it('réserve les taxes et le mode TTC/HT au Gérant (taxes.manage)', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $stock = memberOf($establishment, SystemRole::StockManager);
    $manager = memberOf($establishment, SystemRole::Manager);

    $this->actingAs($stock, 'sanctum')->postJson(establishmentApi($establishment, '/tax-rules'), ['name' => 'TVA', 'rate' => '18'])->assertStatus(403);
    $this->actingAs($stock, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['pricing' => ['prices_include_tax' => false]])->assertStatus(403);

    $this->actingAs($manager, 'sanctum')->patchJson(establishmentApi($establishment, '/settings'), ['pricing' => ['prices_include_tax' => false]])
        ->assertOk()->assertJsonPath('data.pricing.prices_include_tax', false);
});

it('affiche les prix TTC par défaut (décision D2, R59)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/settings'))
        ->assertJsonPath('data.pricing.prices_include_tax', true);
});
