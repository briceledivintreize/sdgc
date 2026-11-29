<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Models\User;

/*
| Authentification du personnel — règles R1 à R4 (docs/05-roles-permissions.md).
*/

describe('inscription', function (): void {
    it('crée un compte par e-mail, normalisé en minuscules, et ouvre la session', function (): void {
        $this->postJson(api('/auth/register'), [
            'name' => 'Awa Ndiaye',
            'identifier' => 'Awa.Ndiaye@Example.com',
            'password' => 'motdepasse-solide',
            'password_confirmation' => 'motdepasse-solide',
        ])->assertCreated()->assertJsonPath('data.email', 'awa.ndiaye@example.com');

        $this->assertAuthenticated('web');
        expect(User::query()->where('email', 'awa.ndiaye@example.com')->exists())->toBeTrue();
    });

    it('crée un compte par téléphone au format international normalisé', function (): void {
        $this->postJson(api('/auth/register'), [
            'name' => 'Jean Mballa',
            'identifier' => '+237 6 99 12 34 56',
            'password' => 'motdepasse-solide',
            'password_confirmation' => 'motdepasse-solide',
        ])->assertCreated()->assertJsonPath('data.phone', '+237699123456');
    });

    it('refuse un téléphone sans indicatif international', function (): void {
        $this->postJson(api('/auth/register'), [
            'name' => 'Jean', 'identifier' => '699123456',
            'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide',
        ])->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['identifier']]);
    });

    it('refuse un mot de passe trop court', function (): void {
        $this->postJson(api('/auth/register'), [
            'name' => 'Jean', 'identifier' => 'jean@example.com',
            'password' => 'court', 'password_confirmation' => 'court',
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);
    });

    it('refuse un identifiant déjà utilisé', function (): void {
        User::factory()->create(['email' => 'pris@example.com']);

        $this->postJson(api('/auth/register'), [
            'name' => 'Autre', 'identifier' => 'PRIS@example.com',
            'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide',
        ])->assertStatus(409)->assertJsonPath('code', 'account_exists');
    });
});

describe('connexion', function (): void {
    it('connecte par e-mail ou par téléphone', function (): void {
        User::factory()->create(['email' => 'chef@example.com']);
        User::factory()->withPhone('+237699000111')->create();

        $this->postJson(api('/auth/login'), ['identifier' => 'Chef@Example.com', 'password' => 'password-de-test'])->assertOk();
        $this->postJson(api('/auth/logout'))->assertNoContent();
        $this->postJson(api('/auth/login'), ['identifier' => '+237 699 000 111', 'password' => 'password-de-test'])
            ->assertOk()->assertJsonPath('data.phone', '+237699000111');
    });

    it('répond le même message que le compte existe ou non (pas d’énumération)', function (): void {
        User::factory()->create(['email' => 'chef@example.com']);

        $wrongPassword = $this->postJson(api('/auth/login'), ['identifier' => 'chef@example.com', 'password' => 'faux'])->assertStatus(422);
        $unknown = $this->postJson(api('/auth/login'), ['identifier' => 'inconnu@example.com', 'password' => 'faux'])->assertStatus(422);

        expect($wrongPassword->json('errors'))->toBe($unknown->json('errors'));
    });

    it('refuse un compte désactivé', function (): void {
        User::factory()->disabled()->create(['email' => 'parti@example.com']);

        $this->postJson(api('/auth/login'), ['identifier' => 'parti@example.com', 'password' => 'password-de-test'])->assertStatus(422);
        $this->assertGuest('web');
    });

    it('bloque après 5 tentatives échouées par minute (R3)', function (): void {
        User::factory()->create(['email' => 'cible@example.com']);

        foreach (range(1, 5) as $_) {
            $this->postJson(api('/auth/login'), ['identifier' => 'cible@example.com', 'password' => 'faux'])->assertStatus(422);
        }

        $this->postJson(api('/auth/login'), ['identifier' => 'cible@example.com', 'password' => 'password-de-test'])
            ->assertStatus(429)->assertJsonPath('code', 'too_many_requests')->assertHeader('Retry-After');
    });

    it('ne renvoie jamais le mot de passe', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->getJson(api('/auth/me'))
            ->assertOk()
            ->assertJsonMissingPath('data.password')
            ->assertJsonPath('data.id', $user->id);
    });

    it('répond une erreur explicite à un client hors application web (pas de session)', function (): void {
        $this->flushHeaders();

        $this->postJson(api('/auth/login'), ['identifier' => 'a@example.com', 'password' => 'x'])
            ->assertStatus(400)->assertJsonPath('code', 'session_unavailable');
    });

    it('exige une session pour les routes du personnel', function (): void {
        $this->getJson(api('/auth/me'))->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        $this->getJson(api('/establishments'))->assertStatus(401);
    });
});
