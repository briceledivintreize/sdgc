<?php

declare(strict_types=1);

use App\Modules\FloorManagement\Models\ServiceTable;
use App\Modules\FloorManagement\Models\TableSession;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderStatusHistory;
use App\Modules\QrAccess\Models\CustomerSession;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Soumission d'une commande — cahier §4.4, §7.1, §12.4, §14.4 ; règles R71 à R82 ;
| scénarios 1 (commande depuis le téléphone), 6 (produit devenu indisponible) et
| 7 (double envoi).
*/

function submitOrder(string $cookie, array $body, ?string $key = null): TestResponse
{
    return asCustomer($cookie)->postJson(api('/public/orders'), $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

function allOrders(): Collection
{
    return app(TenantContext::class)->withoutScope(fn () => Order::query()->orderBy('created_at')->get());
}

it('enregistre une commande complète, prix calculés par le serveur en TTC (R73, R74 — scénario 1)', function (): void {
    $ctx = readyToOrder();

    $response = submitOrder($ctx['cookie'], [
        'items' => [
            // Prix envoyés par le navigateur : ignorés (§4.4).
            [...orderLine($ctx['product'], 2, ['Frites', 'Fromage']), 'unit_price' => 1],
            orderLine($ctx['product'], 1, ['Plantain']),
        ],
        'total' => 1,
    ])->assertCreated();

    // (6500 + 500 + 300) × 2 = 14 600 ; 6500 × 1 = 6500 ; total TTC 21 100.
    $response->assertJsonPath('data.number', '001')
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.table', '08')
        ->assertJsonPath('data.items.0.unit_price.amount', 7300)
        ->assertJsonPath('data.items.0.line_total.amount', 14600)
        ->assertJsonPath('data.items.0.options.0.name.fr', 'Frites')
        ->assertJsonPath('data.items.1.line_total.amount', 6500)
        ->assertJsonPath('data.subtotal.amount', 21100)
        ->assertJsonPath('data.total.amount', 21100)
        ->assertJsonPath('data.total.decimal', '21100')
        ->assertJsonPath('data.prices_include_tax', true)
        ->assertJsonPath('data.is_test', false)
        ->assertJsonMissingPath('data.id');

    // Taxe incluse, arrondie au plus proche par ligne : 14600×1925/11925 = 2356,8 → 2357 ; 6500 → 1049.
    expect($response->json('data.tax_total.amount'))->toBe(2357 + 1049)
        ->and($response->json('data.tracking_token'))->toMatch('/^[A-Za-z0-9_-]{43}$/');

    $order = allOrders()->sole();
    expect($order->status->value)->toBe('submitted')
        ->and($order->table_id)->toBe($ctx['tableId'])
        ->and($order->public_tracking_token_hash)->toBe(hash('sha256', $response->json('data.tracking_token')));
});

it('ajoute la taxe au total quand l’établissement affiche ses prix HT (R73)', function (): void {
    $ctx = readyToOrder();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], '/settings'), ['pricing' => ['prices_include_tax' => false]])->assertOk();

    // 6500 × 19,25 % = 1251,25 → 1251.
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])
        ->assertCreated()
        ->assertJsonPath('data.subtotal.amount', 6500)
        ->assertJsonPath('data.tax_total.amount', 1251)
        ->assertJsonPath('data.total.amount', 7751)
        ->assertJsonPath('data.prices_include_tax', false);
});

it('fige nom, prix, options, taxe et poste : modifier le produit ne change pas la commande (R74)', function (): void {
    $ctx = readyToOrder();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'], 1, ['Frites'])]])->assertCreated();

    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}"), ['base_price' => '9000', 'name' => ['fr' => 'Renommé']])
        ->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->deleteJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}"))->assertNoContent();

    $item = app(TenantContext::class)->withoutScope(fn () => DB::table('order_items')->sole());
    expect(json_decode($item->product_name_snapshot, true))->toBe(['en' => 'Chicken DG', 'fr' => 'Poulet DG'])
        ->and((int) $item->unit_price_snapshot)->toBe(7000)
        ->and((int) $item->tax_rate_basis_points)->toBe(1925)
        ->and($item->preparation_station_id)->not->toBeNull()
        ->and(json_decode($item->options_snapshot, true)[0])->toMatchArray(['name' => ['fr' => 'Frites'], 'price_delta' => 500]);
});

it('refuse un produit devenu indisponible, en détaillant la ligne (R71 — scénario 6)', function (): void {
    $ctx = readyToOrder();
    $second = $this->actingAs($ctx['owner'], 'sanctum')
        ->postJson(establishmentApi($ctx['establishment'], '/products'), productPayload($ctx['categoryId'], ['name' => ['fr' => 'Ndolé']]))
        ->json('data');
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/products/{$second['id']}/availability"), ['status' => 'available'])->assertOk();
    // Le produit est épuisé pendant que le client remplit son panier.
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/products/{$second['id']}/availability"), ['status' => 'sold_out'])->assertOk();

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product']), orderLine($second, 1, [])]])
        ->assertStatus(422)
        ->assertJsonPath('code', 'items_unavailable')
        ->assertJsonPath('context.items.0.index', 1)
        ->assertJsonPath('context.items.0.product_id', $second['id'])
        ->assertJsonPath('context.items.0.reason', 'sold_out');

    expect(allOrders())->toHaveCount(0);
});

it('refuse les choix d’options invalides, ligne par ligne (R72)', function (array $line, string $reason): void {
    $ctx = readyToOrder(['max_quantity_per_order' => 5]);
    $resolved = [...orderLine($ctx['product'], $line['quantity'] ?? 1, $line['options'] ?? ['Plantain'])];

    if (isset($line['extra_option'])) {
        $resolved['option_ids'][] = $line['extra_option'] === 'duplicate' ? $resolved['option_ids'][0] : (string) Str::uuid();
    }

    submitOrder($ctx['cookie'], ['items' => [$resolved]])
        ->assertStatus(422)
        ->assertJsonPath('code', 'order_invalid')
        ->assertJsonPath('context.items.0.reason', $reason);
})->with([
    'groupe obligatoire vide' => [['options' => []], 'option_group_min'],
    'deux choix pour un choix unique' => [['options' => ['Plantain', 'Frites']], 'option_group_max'],
    'trop de suppléments' => [['options' => ['Plantain', 'Fromage', 'Œuf', 'Piment']], 'option_group_max'],
    'option d’un autre produit' => [['extra_option' => 'foreign'], 'option_invalid'],
    'option en double' => [['extra_option' => 'duplicate'], 'option_duplicate'],
    'quantité au-delà du maximum' => [['quantity' => 6], 'quantity_exceeded'],
]);

it('refuse une option épuisée (R72)', function (): void {
    $ctx = readyToOrder();
    $fries = collect($ctx['product']['option_groups'][0]['options'])->firstWhere('name.fr', 'Frites');
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}/options/{$fries['id']}/availability"), ['status' => 'sold_out'])
        ->assertOk();

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'], 1, ['Frites'])]])
        ->assertStatus(422)->assertJsonPath('code', 'items_unavailable')->assertJsonPath('context.items.0.reason', 'option_unavailable');
});

it('valide la forme de la requête (quantité, lignes, identifiants)', function (array $body): void {
    $ctx = readyToOrder();
    submitOrder($ctx['cookie'], $body)->assertStatus(422)->assertJsonPath('code', 'validation_failed');
})->with([
    'panier vide' => [['items' => []]],
    'quantité nulle' => [['items' => [['product_id' => '01900000-0000-7000-8000-000000000000', 'quantity' => 0]]]],
    'identifiant invalide' => [['items' => [['product_id' => 'x', 'quantity' => 1]]]],
    'options non listées' => [['items' => [['product_id' => '01900000-0000-7000-8000-000000000000', 'quantity' => 1, 'option_ids' => 'x']]]],
]);

it('accepte une remarque si l’établissement l’autorise, la refuse sinon (R72)', function (): void {
    $ctx = readyToOrder();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'], 1, ['Plantain'], 'Sans oignons')]])
        ->assertCreated()->assertJsonPath('data.items.0.note', 'Sans oignons');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], '/settings'), ['orders' => ['allow_notes' => false]])->assertOk();

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'], 1, ['Plantain'], 'Sans oignons')]])
        ->assertStatus(422)->assertJsonPath('context.items.0.reason', 'note_not_allowed');
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'], 1, ['Plantain'], str_repeat('a', 201))]])
        ->assertStatus(422)->assertJsonPath('code', 'validation_failed');
});

it('rend nom et téléphone facultatifs par défaut, obligatoires sur demande ; normalise le téléphone (R79)', function (): void {
    $ctx = readyToOrder();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated();

    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], '/settings'), ['orders' => ['require_customer_name' => true, 'require_customer_phone' => true]])
        ->assertOk();

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertStatus(422)->assertJsonPath('code', 'customer_name_required');
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])], 'customer_name' => 'Awa'])
        ->assertStatus(422)->assertJsonPath('code', 'customer_phone_required');
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])], 'customer_name' => 'Awa', 'customer_phone' => '12'])
        ->assertStatus(422)->assertJsonPath('code', 'customer_phone_invalid');
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])], 'customer_name' => ' Awa ', 'customer_phone' => '+237 6 99 99 99 99'])
        ->assertCreated();

    expect(allOrders()->last())->customer_name->toBe('Awa')->customer_phone->toBe('+237699999999');
});

it('refuse sans session client, commandes suspendues ou table hors service (R71)', function (): void {
    $ctx = readyToOrder();

    $this->withCredentials()->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(401)->assertJsonPath('code', 'customer_session_required');
    asCustomer('jeton-inconnu')->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(401);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], '/order-acceptance'), ['status' => 'paused'])->assertOk();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertStatus(409)->assertJsonPath('code', 'orders_paused');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], '/order-acceptance'), ['status' => 'open'])->assertOk();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/tables/{$ctx['tableId']}/status"), ['status' => 'out_of_service'])->assertOk();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertStatus(409)->assertJsonPath('code', 'table_unavailable');

    expect(allOrders())->toHaveCount(0);
});

it('exige une clé d’idempotence UUID (R75)', function (): void {
    $ctx = readyToOrder();

    asCustomer($ctx['cookie'])->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]])
        ->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]], 'pas-un-uuid')->assertStatus(400);
});

it('renvoie la même commande pour un double envoi, et refuse une clé réutilisée pour un autre contenu (R75 — scénario 7)', function (): void {
    $ctx = readyToOrder();
    $key = (string) Str::uuid();
    $body = ['items' => [orderLine($ctx['product'], 2)]];

    $first = submitOrder($ctx['cookie'], $body, $key)->assertCreated()->json('data');
    $second = submitOrder($ctx['cookie'], $body, $key)->assertOk()->json('data');

    expect($second['number'])->toBe($first['number'])
        ->and($second['tracking_token'])->toBe($first['tracking_token'])
        ->and(allOrders())->toHaveCount(1);

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'], 3)]], $key)
        ->assertStatus(409)->assertJsonPath('code', 'idempotency_conflict');

    // Le renvoi réussit même si le menu a changé entre-temps (coupure réseau puis retour).
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}/availability"), ['status' => 'sold_out'])->assertOk();
    submitOrder($ctx['cookie'], $body, $key)->assertOk()->assertJsonPath('data.number', $first['number']);

    expect(allOrders())->toHaveCount(1);
});

it('garantit l’unicité par la base même si deux envois simultanés passent la vérification (R75)', function (): void {
    $ctx = readyToOrder();
    $key = (string) Str::uuid();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]], $key)->assertCreated();
    $order = allOrders()->sole();

    // Insertion directe d'un doublon : la contrainte unique la rejette.
    expect(fn () => DB::table('orders')->insert([
        ...collect($order->getAttributes())->except(['id', 'order_number', 'public_tracking_token_hash'])->all(),
        'id' => (string) Str::uuid7(),
        'order_number' => 99,
        'public_tracking_token_hash' => str_repeat('a', 64),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('numérote les commandes 001, 002… par journée, sans doublon, et repart à la bascule de 05:00 (R76)', function (): void {
    $ctx = readyToOrder();
    // Africa/Douala = UTC+1. 23:30 locale le 10 mars.
    $this->travelTo(new DateTimeImmutable('2026-03-10 22:30:00', new DateTimeZone('UTC')));
    $numbers = [];

    foreach (range(1, 3) as $i) {
        $numbers[] = submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated()->json('data.number');
    }

    // 02:00 locale le 11 : encore la soirée du 10.
    $this->travelTo(new DateTimeImmutable('2026-03-11 01:00:00', new DateTimeZone('UTC')));
    $numbers[] = submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated()->json('data.number');

    // 06:00 locale le 11 : nouvelle journée.
    $this->travelTo(new DateTimeImmutable('2026-03-11 05:00:00', new DateTimeZone('UTC')));
    $numbers[] = submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated()->json('data.number');

    expect($numbers)->toBe(['001', '002', '003', '004', '001'])
        ->and(allOrders()->map(fn (Order $o): string => $o->business_date->toDateString())->all())
        ->toBe(['2026-03-10', '2026-03-10', '2026-03-10', '2026-03-10', '2026-03-11']);
});

it('ouvre automatiquement la session de table à la première commande et y rattache la tablée (R77)', function (): void {
    $ctx = readyToOrder();
    $friend = customerCookie($ctx['qrToken']);

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated();
    submitOrder($friend, ['items' => [orderLine($ctx['product'])]])->assertCreated();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated();

    $tenant = app(TenantContext::class);
    $sessions = $tenant->withoutScope(fn () => TableSession::query()->get());
    $table = $tenant->withoutScope(fn () => ServiceTable::query()->findOrFail($ctx['tableId']));

    expect($sessions)->toHaveCount(1)
        ->and($sessions->first()->opened_by)->toBeNull()
        ->and($table->status->value)->toBe('occupied')
        ->and(allOrders()->pluck('table_session_id')->unique()->all())->toBe([$sessions->first()->id])
        ->and($tenant->withoutScope(fn () => CustomerSession::query()->pluck('table_session_id')->unique()->all()))
        ->toBe([$sessions->first()->id]);
});

it('marque is_test les commandes passées depuis un QR de test (R78)', function (): void {
    $ctx = readyToOrder(qrKind: 'test');

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated()->assertJsonPath('data.is_test', true);
    expect(allOrders()->sole()->is_test)->toBeTrue();
});

it('écrit l’historique (∅ → submitted) et l’événement OrderSubmitted dans la même transaction (R81, R82)', function (): void {
    $ctx = readyToOrder();
    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])->assertCreated();
    $order = allOrders()->sole();

    $history = app(TenantContext::class)->withoutScope(fn () => OrderStatusHistory::query()->get());
    expect($history)->toHaveCount(1)
        ->and($history->first())->from_status->toBeNull()->to_status->toBe('submitted')->actor_type->toBe('customer');

    $event = DB::table('sync_events')->sole();
    expect($event->event_type)->toBe('OrderSubmitted')
        ->and($event->aggregate_id)->toBe($order->id)
        ->and($event->establishment_id)->toBe($order->establishment_id)
        ->and($event->sync_status)->toBe('local_only')
        ->and($event->idempotency_key)->toBe("order:{$order->id}:submitted")
        ->and(json_decode($event->payload, true))->toMatchArray(['order_number' => 1, 'total' => 6500]);
});

it('n’écrit rien si la commande échoue en cours de transaction', function (): void {
    $ctx = readyToOrder();
    // Sans poste de préparation actif ni par défaut, la ligne n'est pas routable.
    DB::table('preparation_stations')->update(['status' => 'inactive', 'is_default' => false]);
    app(Repository::class)->flush();

    submitOrder($ctx['cookie'], ['items' => [orderLine($ctx['product'])]])
        ->assertStatus(422)->assertJsonPath('context.items.0.reason', 'not_routable');

    expect(allOrders())->toHaveCount(0)
        ->and(DB::table('order_number_counters')->count())->toBe(0)
        ->and(DB::table('sync_events')->count())->toBe(0);
});

it('chiffre le panier côté serveur sans rien enregistrer (devis, §4.4)', function (): void {
    $ctx = readyToOrder();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->patchJson(establishmentApi($ctx['establishment'], '/settings'), ['pricing' => ['prices_include_tax' => false]])->assertOk();

    asCustomer($ctx['cookie'])->postJson(api('/public/orders/quote'), ['items' => [[...orderLine($ctx['product'], 2, ['Frites']), 'unit_price' => 1]]])
        ->assertOk()
        ->assertJsonPath('data.items.0.unit_price.amount', 7000)
        ->assertJsonPath('data.items.0.line_total.amount', 14000)
        ->assertJsonPath('data.subtotal.amount', 14000)
        // 14000 × 19,25 % = 2695.
        ->assertJsonPath('data.tax_total.amount', 2695)
        ->assertJsonPath('data.total.amount', 16695)
        ->assertJsonPath('data.prices_include_tax', false);

    expect(allOrders())->toHaveCount(0)
        ->and(DB::table('order_number_counters')->count())->toBe(0)
        ->and(DB::table('sync_events')->count())->toBe(0);
});

it('signale dans le devis les lignes devenues indisponibles (scénario 6)', function (): void {
    $ctx = readyToOrder();
    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/products/{$ctx['product']['id']}/availability"), ['status' => 'sold_out'])->assertOk();

    asCustomer($ctx['cookie'])->postJson(api('/public/orders/quote'), ['items' => [orderLine($ctx['product'])]])
        ->assertStatus(422)->assertJsonPath('code', 'items_unavailable')->assertJsonPath('context.items.0.reason', 'sold_out');
    asCustomer('inconnue')->postJson(api('/public/orders/quote'), ['items' => [orderLine($ctx['product'])]])->assertStatus(401);
});
