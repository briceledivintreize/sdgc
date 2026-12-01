<?php

declare(strict_types=1);

/*
| PWA, niveau A du cahier §12.2 — docs/12-pwa-reseau.md R146 à R152.
| Le comportement hors ligne lui-même est vérifié de bout en bout (Playwright).
*/

it('sert l’accueil de l’application client installée et relie les manifestes', function (): void {
    $this->get('/q')->assertOk()->assertSee('/manifest-client.json', false)->assertSee('/icons/client-192.png', false);
    $this->get('/pro')->assertOk()->assertSee('/manifest-pro.json', false);
});

it('décrit deux applications installables, avec leurs icônes', function (string $app, string $scope, string $start): void {
    $manifest = json_decode((string) file_get_contents(public_path("manifest-{$app}.json")), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toMatchArray(['scope' => $scope, 'start_url' => $start, 'display' => 'standalone', 'lang' => 'fr'])
        ->and($manifest['name'])->not->toBeEmpty();

    $sizes = [];

    foreach ($manifest['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect($path)->toBeFile();
        $info = getimagesize($path);
        expect($info)->not->toBeFalse()->and($info['mime'])->toBe('image/png')
            ->and("{$info[0]}x{$info[1]}")->toBe($icon['sizes']);
        $sizes[] = $icon['sizes'].'/'.$icon['purpose'];
    }

    // Installation : au moins 192 et 512 px, et des versions « maskable » (Android).
    expect($sizes)->toContain('192x192/any', '512x512/any', '192x192/maskable', '512x512/maskable');
})->with([
    'client' => ['client', '/', '/q'],
    'pro' => ['pro', '/pro/', '/pro/'],
]);

it('ne met jamais en cache ni ne rejoue une requête qui modifie des données (R152)', function (): void {
    $sw = (string) file_get_contents(public_path('sw.js'));

    // Le gestionnaire de requêtes s'arrête avant toute règle de cache pour POST, PUT, PATCH, DELETE.
    expect($sw)->toContain("if (request.method !== 'GET') return;")
        // Aucune file d'envoi différé (R154).
        ->not->toContain("addEventListener('sync'")
        ->not->toContain('BackgroundSync')
        // L'espace pro ne met aucune donnée en cache.
        ->toContain("if (APP !== 'client') return;")
        // Un menu par table : clé de cache liée au jeton du QR Code (R149).
        ->toContain('?table=${token}');
});

it('met la coquille en cache sans cookie, pour ne jamais écraser une session en cours (docs/12 §4)', function (): void {
    $sw = (string) file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("fetch(SHELL_URL, { credentials: 'omit', cache: 'no-store' })")
        ->not->toContain('cache.addAll([...files, SHELL_URL])');
});
