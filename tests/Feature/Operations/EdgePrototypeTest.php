<?php

declare(strict_types=1);
use Illuminate\Support\Facades\DB;

/*
| Phase 10, étape 1 : kit du prototype réseau Edge — docs/16-edge-prototype-reseau.md
| R191 à R196. Le comportement réel sur le Wi-Fi d'un établissement se vérifie sur
| place (docs/16 §4) ; ces tests couvrent ce qui peut l'être sans matériel.
*/

it('sert la page de diagnostic dans l’application client, sans donnée ni session (R194)', function (): void {
    $this->withoutVite();

    $this->get('/diagnostic-reseau')
        ->assertOk()
        ->assertSee('/manifest-client.json', false)
        ->assertDontSee('/manifest-pro.json', false)
        ->assertHeader('Content-Security-Policy');

    // Aucune session client ni donnée d'établissement n'est créée par la visite.
    expect(DB::table('customer_sessions')->count())->toBe(0);
});

it('annonce le rôle du nœud au diagnostic : cloud ou edge (R192)', function (string $role): void {
    config(['platform.node.role' => $role]);

    $this->getJson(api('/system/status'))->assertOk()->assertJsonPath('node_role', $role);
})->with(['cloud', 'edge']);

it('fournit un kit cohérent : trois stratégies d’accès sur les mêmes règles que le Cloud (R192, R193)', function (): void {
    $caddy = base_path('docker/caddy');

    // Le Cloud et les trois stratégies importent le même fichier de règles.
    expect((string) file_get_contents("{$caddy}/Caddyfile"))->toContain('import app.caddy');
    foreach (['dns', 'internal', 'http'] as $mode) {
        expect((string) file_get_contents("{$caddy}/edge/{$mode}.Caddyfile"))->toContain('import ../app.caddy')->toContain('{$EDGE_HOST}');
    }
    expect((string) file_get_contents("{$caddy}/edge/dns.Caddyfile"))->toContain('dns cloudflare {env.EDGE_DNS_API_TOKEN}')
        ->and((string) file_get_contents("{$caddy}/edge/internal.Caddyfile"))->toContain('tls internal')
        ->and((string) file_get_contents("{$caddy}/edge/http.Caddyfile"))->toContain('http://{$EDGE_HOST}');

    // La pile Edge : même image applicative, rôle edge, stratégie choisie par EDGE_TLS.
    $compose = (string) file_get_contents(base_path('compose.edge.yaml'));
    expect($compose)->toContain('APP_NODE_ROLE: edge')
        ->toContain('target: runtime')
        ->toContain('target: web-edge')
        ->toContain('/etc/caddy/edge/${EDGE_TLS:-internal}.Caddyfile');

    // Le modèle d'environnement ne contient aucun secret renseigné.
    $env = (string) file_get_contents(base_path('.env.edge.example'));
    foreach (['APP_KEY', 'DB_PASSWORD', 'REDIS_PASSWORD', 'REVERB_APP_SECRET', 'EDGE_DNS_API_TOKEN', 'BACKUP_ENCRYPTION_KEY'] as $secret) {
        expect($env)->toMatch("/^{$secret}=$/m");
    }
});
