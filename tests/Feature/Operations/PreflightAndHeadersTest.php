<?php

declare(strict_types=1);

use App\Modules\Operations\Backup\BackupCipher;
use App\Modules\Operations\Console\PreflightCommand;
use App\Modules\Operations\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\Log;

/*
| Configuration et en-têtes — cahier §17 ; docs/14-preproduction.md R180 à R182.
*/

function productionConfig(): void
{
    config([
        'app.debug' => false,
        'app.url' => 'https://sgdc.example',
        'session.secure' => true,
        'session.encrypt' => true,
        'database.connections.pgsql.password' => 'mot-de-passe-de-base',
        'operations.backup.encryption_key' => BackupCipher::generateKey(),
        'operations.backup.disk' => 'backups-s3',
        'operations.health.token' => str_repeat('a', 40),
        'queue.default' => 'redis',
        'cache.default' => 'redis',
        'database.redis.default.password' => 'mot-de-passe-redis',
        'logging.channels.stderr.level' => 'info',
        'logging.channels.alerts.url' => 'https://hooks.example/alertes',
        'broadcasting.default' => 'reverb',
        'mail.default' => 'smtp',
    ]);
}

it('accepte une configuration de production sûre (R182)', function (): void {
    productionConfig();

    expect(PreflightCommand::findings(true))->toBe([[], []]);
    $this->artisan('sgdc:preflight --production')->assertSuccessful();
});

it('refuse de démarrer sur une configuration dangereuse (R182)', function (string $key, mixed $value, string $message): void {
    productionConfig();
    config([$key => $value]);

    [$errors] = PreflightCommand::findings(true);

    expect(implode("\n", $errors))->toContain($message);
    $this->artisan('sgdc:preflight --production')->assertFailed();
})->with([
    ['app.debug', true, 'APP_DEBUG'],
    ['app.url', 'http://sgdc.example', 'APP_URL'],
    ['session.secure', false, 'SESSION_SECURE_COOKIE'],
    ['database.connections.pgsql.password', '', 'DB_PASSWORD'],
    ['database.redis.default.password', null, 'REDIS_PASSWORD'],
    ['operations.backup.encryption_key', 'courte', 'BACKUP_ENCRYPTION_KEY'],
    ['operations.backup.disk', 'backups-local', 'BACKUP_DISK'],
    ['operations.health.token', 'trop-court', 'HEALTH_CHECK_TOKEN'],
    ['queue.default', 'sync', 'QUEUE_CONNECTION'],
]);

it('n’applique hors production que les contrôles universels (R182)', function (): void {
    config(['app.debug' => true, 'operations.backup.encryption_key' => null]);

    $this->artisan('sgdc:preflight')->assertSuccessful();
    config(['app.key' => '']);
    $this->artisan('sgdc:preflight')->assertFailed();
});

it('pose les en-têtes de sécurité sur les pages et l’API (R181)', function (): void {
    $this->withoutVite();

    $page = $this->get('/pro/connexion')->assertOk();
    expect($page->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("script-src 'self';")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->not->toContain('unsafe-eval');
    $page->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');

    $this->getJson(api('/system/status'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get('https://localhost/pro/connexion')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('autorise le seul serveur temps réel configuré dans la CSP (R181)', function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'platform.realtime' => ['key' => 'cle-publique', 'host' => 'rt.sgdc.example', 'port' => 443, 'scheme' => 'https'],
    ]);

    expect(SecurityHeaders::policy())->toContain("connect-src 'self' wss://rt.sgdc.example:443;");
});

it('n’expose plus les routes /storage inutilisées (§17)', function (): void {
    $this->get('/storage/catalog/x.webp')->assertNotFound();
    $this->put('/storage/catalog/x.webp')->assertNotFound();
});

it('journalise les requêtes lentes sans l’URL ni le jeton (R180)', function (): void {
    config(['operations.slow_request_ms' => 0]);
    Log::spy();
    $token = str_repeat('Z', 43);

    $this->getJson(api("/public/orders/{$token}"))->assertNotFound();

    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($token): bool {
        return $message === 'slow_request'
            && $context['route'] === 'api.v1.public.orders.show'
            && $context['status'] === 404
            && ! str_contains((string) json_encode($context), $token);
    })->once();
});
