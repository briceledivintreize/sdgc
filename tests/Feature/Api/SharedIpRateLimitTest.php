<?php

declare(strict_types=1);
use Illuminate\Support\Str;

/*
| docs/18 : dans un établissement, tous les téléphones du Wi-Fi partagent une adresse IP.
| La limite de l'API vise chaque téléphone (cookie de session client) ; le plafond par
| adresse (limite × facteur) reste un garde-fou contre l'abus.
*/

beforeEach(function (): void {
    config(['platform.rate_limits.api_per_minute' => 5, 'platform.rate_limits.shared_ip_factor' => 10]);
});

function asPhone(string $phone): int
{
    return test()->call('GET', '/api/v1/system/status', [], ['sgdc_customer_session' => $phone], [], ['HTTP_ACCEPT' => 'application/json'])->status();
}

it('ne bloque pas les téléphones d’un même Wi-Fi les uns par les autres', function (): void {
    $statuses = [];
    foreach (range(1, 8) as $phone) {
        foreach (range(1, 5) as $request) {
            $statuses[] = asPhone("telephone-{$phone}");
        }
    }

    // 40 requêtes depuis une seule adresse, au-delà de la limite de 5 : aucune refusée.
    expect(array_unique($statuses))->toBe([200]);
});

it('limite toujours un téléphone trop insistant, l’anonyme et l’adresse entière', function (): void {
    foreach (range(1, 5) as $i) {
        expect(asPhone('bavard'))->toBe(200);
    }
    expect(asPhone('bavard'))->toBe(429);

    // Sans session client : limite par adresse, comme avant.
    foreach (range(1, 5) as $i) {
        $this->getJson('/api/v1/system/status')->assertOk();
    }
    $this->getJson('/api/v1/system/status')->assertStatus(429);
});

it('plafonne l’adresse entière : limite × facteur', function (): void {
    $refused = 0;
    foreach (range(1, 11) as $phone) {
        foreach (range(1, 5) as $request) {
            $refused += asPhone("faux-{$phone}") === 429 ? 1 : 0;
        }
    }

    // 55 requêtes, plafond de 50 par adresse : les 5 dernières sont refusées.
    expect($refused)->toBe(5);
});

it('compte les commandes par téléphone, pas pour tout l’établissement (défaut corrigé, docs/18)', function (): void {
    config(['platform.rate_limits.api_per_minute' => 1000, 'platform.rate_limits.public_orders_per_minute' => 2]);
    $ctx = readyToOrder();
    $phones = [$ctx['cookie'], customerCookie($ctx['qrToken']), customerCookie($ctx['qrToken'])];
    $order = fn (string $cookie) => asCustomer($cookie)->postJson(api('/public/orders'), ['items' => [orderLine($ctx['product'])]], ['Idempotency-Key' => (string) Str::uuid()])->status();

    // Trois téléphones de la même table, deux commandes chacun : tout passe.
    foreach ($phones as $cookie) {
        expect([$order($cookie), $order($cookie)])->toBe([201, 201]);
    }

    // La limite par téléphone reste : la troisième commande du même téléphone est refusée.
    expect($order($phones[0]))->toBe(429);
});
