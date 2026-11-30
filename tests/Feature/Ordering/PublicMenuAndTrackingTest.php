<?php

declare(strict_types=1);

use Illuminate\Support\Str;

/*
| Menu public et suivi — cahier §4.2, §4.5, §8.2 ; règles R66 à R69, R83, R84.
*/

function placeOrder(string $cookie, array $product, int $quantity = 1): array
{
    return asCustomer($cookie)->postJson(api('/public/orders'), ['items' => [orderLine($product, $quantity)]], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertCreated()->json('data');
}

it('exige une session client pour voir le menu (R66)', function (): void {
    readyToOrder();

    $this->getJson(api('/public/menu'))->assertStatus(401)->assertJsonPath('code', 'customer_session_required');
});

it('présente la table, les réglages de commande et les produits publiés avec leurs options (R66, R67)', function (): void {
    $ctx = readyToOrder();
    // Un brouillon n'apparaît pas.
    $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], '/products'), productPayload($ctx['categoryId'], ['name' => ['fr' => 'Brouillon']]))
        ->assertCreated();

    asCustomer($ctx['cookie'])->getJson(api('/public/menu'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.establishment.name', 'Le Baobab')
        ->assertJsonPath('data.table.name', '08')
        ->assertJsonPath('data.mode', 'production')
        ->assertJsonPath('data.ordering.available', true)
        ->assertJsonPath('data.ordering.allow_notes', true)
        ->assertJsonPath('data.ordering.require_customer_name', false)
        ->assertJsonPath('data.prices_include_tax', true)
        ->assertJsonCount(1, 'data.categories')
        ->assertJsonCount(1, 'data.products')
        ->assertJsonPath('data.products.0.name.fr', 'Poulet DG')
        ->assertJsonPath('data.products.0.price.amount', 6500)
        ->assertJsonPath('data.products.0.available', true)
        ->assertJsonPath('data.products.0.option_groups.0.options.1.price_delta.amount', 500);
});

it('montre un produit épuisé comme visible mais non commandable (R67)', function (): void {
    $ctx = readyToOrder();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}/availability"), ['status' => 'sold_out'])->assertOk();

    asCustomer($ctx['cookie'])->getJson(api('/public/menu'))
        ->assertOk()
        ->assertJsonPath('data.products.0.available', false)
        ->assertJsonPath('data.products.0.unavailable_reason', 'sold_out');
});

it('renouvelle le menu dès qu’un prix change (cache par version, R68)', function (): void {
    $ctx = readyToOrder();
    asCustomer($ctx['cookie'])->getJson(api('/public/menu'))->assertJsonPath('data.products.0.price.amount', 6500);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}"), ['base_price' => '7000'])->assertOk();

    asCustomer($ctx['cookie'])->getJson(api('/public/menu'))->assertJsonPath('data.products.0.price.amount', 7000);
});

it('reste consultable quand les commandes sont suspendues, en le disant (R69)', function (): void {
    $ctx = readyToOrder();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], '/order-acceptance'), ['status' => 'paused'])->assertOk();

    asCustomer($ctx['cookie'])->getJson(api('/public/menu'))
        ->assertOk()
        ->assertJsonPath('data.ordering.available', false)
        ->assertJsonPath('data.ordering.reason', 'orders_paused')
        ->assertJsonCount(1, 'data.products');
});

it('n’affiche pas à une table les produits réservés à une autre zone (R51, R66)', function (): void {
    $ctx = readyToOrder();
    $vip = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], '/areas'), ['name' => 'VIP'])->json('data.id');
    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}"), ['area_ids' => [$vip]])->assertOk();

    asCustomer($ctx['cookie'])->getJson(api('/public/menu'))->assertJsonCount(0, 'data.products');
    asCustomer($ctx['cookie'])
        ->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('context.items.0.reason', 'area_not_allowed');
});

it('suit une commande par son jeton secret, sans session client (R83, R84)', function (): void {
    $ctx = readyToOrder();
    $order = placeOrder($ctx['cookie'], $ctx['product'], 2);

    $this->getJson(api("/public/orders/{$order['tracking_token']}"))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.number', '001')
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.total.amount', 13000)
        ->assertJsonMissingPath('data.customer_phone');
});

it('répond 404 identique pour un jeton de suivi inconnu ou mal formé (R83)', function (): void {
    readyToOrder();

    $this->getJson(api('/public/orders/'.str_repeat('x', 43)))->assertNotFound();
    $this->getJson(api('/public/orders/court'))->assertNotFound();
});

it('liste « mes commandes » de la session client uniquement (R83)', function (): void {
    $ctx = readyToOrder();
    $friend = customerCookie($ctx['qrToken']);
    placeOrder($ctx['cookie'], $ctx['product'], 1);
    placeOrder($ctx['cookie'], $ctx['product'], 2);
    placeOrder($friend, $ctx['product'], 3);

    asCustomer($ctx['cookie'])->getJson(api('/public/my-orders'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.number', '002')
        ->assertJsonPath('data.1.number', '001');
    asCustomer($friend)->getJson(api('/public/my-orders'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', '003');
    asCustomer('session-inconnue')->getJson(api('/public/my-orders'))->assertStatus(401);
});

it('n’expose jamais au client d’un établissement les commandes d’un autre', function (): void {
    $a = readyToOrder();
    $b = readyToOrder();
    placeOrder($b['cookie'], $b['product']);

    asCustomer($a['cookie'])->getJson(api('/public/my-orders'))->assertJsonCount(0, 'data');
    // Le produit de B n'existe pas pour une table de A.
    asCustomer($a['cookie'])
        ->postJson(api('/public/orders'), ['items' => [orderLine($b['product'])]], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonPath('context.items.0.reason', 'product_not_found');
});
