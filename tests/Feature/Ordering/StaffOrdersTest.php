<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Ordering\Services\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/*
| Commandes vues par le personnel et ouverture des commandes — cahier §7, §9, §19 ;
| règles R85, permissions orders.view et orders.toggle_acceptance.
*/

it('liste les commandes du jour pour qui a orders.view, avec table et total', function (): void {
    $ctx = readyToOrder();
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), [
        'items' => [orderLine($ctx['product'], 2)], 'customer_name' => 'Awa',
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $waiter = memberOf($ctx['establishment'], SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', '001')
        ->assertJsonPath('data.0.status', 'submitted')
        ->assertJsonPath('data.0.table.name', '08')
        ->assertJsonPath('data.0.table.area', 'Salle principale')
        ->assertJsonPath('data.0.items_count', 2)
        ->assertJsonPath('data.0.total.amount', 13000)
        ->assertJsonPath('data.0.customer_name', 'Awa')
        ->assertJsonPath('meta.business_date', BusinessDay::dateFor(CarbonImmutable::now('Africa/Douala'), '05:00'));
});

it('montre le détail : lignes figées, coordonnées et historique', function (): void {
    $ctx = readyToOrder();
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), [
        'items' => [orderLine($ctx['product'], 1, ['Frites'], 'Bien cuit')], 'customer_phone' => '+237 6 99 99 99 99',
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $id = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders'))->json('data.0.id');

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], "/orders/{$id}"))
        ->assertOk()
        ->assertJsonPath('data.items.0.name.fr', 'Poulet DG')
        ->assertJsonPath('data.items.0.unit_price.amount', 7000)
        ->assertJsonPath('data.items.0.note', 'Bien cuit')
        ->assertJsonPath('data.items.0.status', 'pending')
        ->assertJsonPath('data.customer_phone', '+237699999999')
        ->assertJsonPath('data.history.0.from_status', null)
        ->assertJsonPath('data.history.0.to_status', 'submitted')
        ->assertJsonPath('data.history.0.actor_type', 'customer')
        ->assertJsonMissingPath('data.tracking_token');

    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders/pas-un-uuid'))->assertNotFound();
    $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($ctx['establishment'], '/orders/'.Str::uuid()))->assertNotFound();
});

it('filtre par journée et par statut', function (): void {
    $ctx = readyToOrder();
    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $as = $this->actingAs($ctx['owner'], 'sanctum');
    $as->getJson(establishmentApi($ctx['establishment'], '/orders?business_date=2020-01-01'))->assertOk()->assertJsonCount(0, 'data');
    $as->getJson(establishmentApi($ctx['establishment'], '/orders?status=accepted'))->assertOk()->assertJsonCount(0, 'data');
    $as->getJson(establishmentApi($ctx['establishment'], '/orders?status=submitted'))->assertOk()->assertJsonCount(1, 'data');
    $as->getJson(establishmentApi($ctx['establishment'], '/orders?status=inconnu'))->assertStatus(422);
});

it('refuse la liste sans orders.view (403)', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $stock = memberOf($establishment, SystemRole::StockManager);

    $this->actingAs($stock, 'sanctum')->getJson(establishmentApi($establishment, '/orders'))->assertStatus(403);
});

it('n’ouvre les commandes que si un produit est en vente, et journalise (R85)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, '/order-acceptance'), ['status' => 'open'])
        ->assertStatus(422)->assertJsonPath('code', 'no_product_on_sale');

    $product = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, "/products/{$product}/availability"), ['status' => 'available'])->assertOk();

    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, '/order-acceptance'), ['status' => 'open'])
        ->assertOk()->assertJsonPath('data.order_acceptance_status', 'open');
    $this->actingAs($owner, 'sanctum')->putJson(establishmentApi($establishment, '/order-acceptance'), ['status' => 'paused'])
        ->assertOk()->assertJsonPath('data.order_acceptance_status', 'paused');

    $actions = collect($this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/audit-logs'))->json('data'))->pluck('action');
    expect($actions)->toContain('orders.opened')->toContain('orders.paused');
});

it('réserve l’ouverture des commandes à orders.toggle_acceptance', function (): void {
    $ctx = readyToOrder();
    $waiter = memberOf($ctx['establishment'], SystemRole::Waiter);
    $floor = memberOf($ctx['establishment'], SystemRole::FloorManager);

    $this->actingAs($waiter, 'sanctum')->putJson(establishmentApi($ctx['establishment'], '/order-acceptance'), ['status' => 'paused'])->assertStatus(403);
    $this->actingAs($floor, 'sanctum')->putJson(establishmentApi($ctx['establishment'], '/order-acceptance'), ['status' => 'paused'])->assertOk();
    $this->actingAs($floor, 'sanctum')->putJson(establishmentApi($ctx['establishment'], '/order-acceptance'), ['status' => 'fermé'])->assertStatus(422);
});

it('n’expose pas les commandes de B au personnel de A', function (): void {
    $a = readyToOrder();
    $b = readyToOrder();
    asCustomer($b['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($b['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $orderB = $this->actingAs($b['owner'], 'sanctum')->getJson(establishmentApi($b['establishment'], '/orders'))->json('data.0.id');

    $this->actingAs($a['owner'], 'sanctum')->getJson(establishmentApi($a['establishment'], '/orders'))->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($a['owner'], 'sanctum')->getJson(establishmentApi($a['establishment'], "/orders/{$orderB}"))->assertNotFound();
    $this->actingAs($a['owner'], 'sanctum')->getJson(establishmentApi($b['establishment'], "/orders/{$orderB}"))->assertNotFound();
});
