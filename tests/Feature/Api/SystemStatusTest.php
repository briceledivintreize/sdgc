<?php

declare(strict_types=1);

it('expose l’état du service sans information sensible', function (): void {
    $this->getJson('/api/v1/system/status')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJson([
            'status' => 'ok',
            'api_version' => 'v1',
            'node_role' => 'cloud',
        ])
        ->assertJsonStructure(['server_time']);
});

it('applique une limitation de débit sur l’API', function (): void {
    config(['platform.rate_limits.api_per_minute' => 2]);

    $this->getJson('/api/v1/system/status')->assertOk();
    $this->getJson('/api/v1/system/status')->assertOk();
    $this->getJson('/api/v1/system/status')
        ->assertStatus(429)
        ->assertJson(['code' => 'too_many_requests'])
        ->assertHeader('Retry-After');
});

it('sert les points d’entrée des deux applications', function (): void {
    $this->get('/pro')->assertOk()->assertSee('id="app"', false);
    $this->get('/pro/commandes')->assertOk();
    $this->get('/q/AbCdEfGhIjKlMnOp1234')->assertOk()->assertSee('id="app"', false);
    $this->get('/')->assertRedirect('/pro');
});

it('répond 401 (et non 500) à un visiteur non connecté qui ouvre un lien de l’API dans le navigateur', function (): void {
    [, $establishment] = ownerWithEstablishment();
    auth()->forgetGuards();
    $this->flushHeaders();

    $this->get(establishmentApi($establishment, '/qr-codes/sheet'))
        ->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
});

it('refuse un jeton QR de forme invalide', function (): void {
    $this->get('/q/trop-court')->assertNotFound();
});

/*
| Course à la connexion : le badge de connexion interroge l'état toutes les 30 s. Si cette
| requête renvoyait le cookie de session, une réponse partie avec l'ancienne session
| pourrait écraser celle ouverte par la connexion ou l'inscription : déconnexion immédiate.
*/
it('ne touche jamais à la session : pas de cookie de session dans la réponse', function (string $path, array $headers): void {
    config(['operations.health.token' => str_repeat('t', 40)]);

    $response = $this->withHeaders(['Referer' => 'http://localhost/pro/inscription', ...$headers])->getJson($path);

    expect($response->headers->getCookies())->toBe([]);
})->with([
    'état public' => ['/api/v1/system/status', []],
    'état détaillé' => ['/api/v1/system/health', ['Authorization' => 'Bearer '.str_repeat('t', 40)]],
]);

it('garde la session pour les routes qui en ont besoin (témoin)', function (): void {
    $this->withHeaders(['Referer' => 'http://localhost/pro/inscription'])->getJson('/api/v1/auth/me')
        ->assertCookie(config('session.cookie'));
});
