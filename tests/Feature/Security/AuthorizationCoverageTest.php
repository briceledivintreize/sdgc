<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Contracts\PermissionScope;
use App\Modules\IdentityAccess\Models\Role;
use Illuminate\Http\UploadedFile;

/*
| Revue de sécurité (docs/17) : aucune route d'établissement n'oublie son contrôle de
| permission. Un membre de l'établissement SANS AUCUNE permission reçoit 403 partout,
| AVANT toute lecture ou validation : aucune exception.
*/

it('refuse chaque route d’établissement à un membre sans permission', function (string $method, string $path): void {
    [, $e] = ownerWithEstablishment();
    // Rôle personnalisé sans aucune permission : le membre accède à l'établissement, à rien d'autre.
    $empty = Role::query()->create([
        'organization_id' => $e->organization_id, 'establishment_id' => $e->id, 'key' => 'vide', 'name' => 'Rôle vide',
        'scope' => PermissionScope::Establishment, 'is_system' => false,
    ]);
    $member = memberOf($e, $empty);

    $status = $this->actingAs($member, 'sanctum')
        ->json($method, establishmentApi($e, $path), ['name' => 'x', 'reason' => 'motif de test', 'status' => 'open'])
        ->status();

    expect("{$method} {$path} → {$status}")->toBe("{$method} {$path} → 403");
})->with(establishmentRoutes());

it('refuse une image trop grande en pixels, même légère (bombe de décompression)', function (): void {
    [$owner, $e] = ownerWithEstablishment();
    [, $categoryId] = catalogBasics($e, $owner);

    $this->actingAs($owner, 'sanctum')
        ->post(establishmentApi($e, "/categories/{$categoryId}/image"), ['image' => UploadedFile::fake()->image('immense.png', 5001, 300)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->actingAs($owner, 'sanctum')
        ->post(establishmentApi($e, "/categories/{$categoryId}/image"), ['image' => UploadedFile::fake()->image('plat.png', 1200, 800)], ['Accept' => 'application/json'])
        ->assertSuccessful();
});
