<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Mail\InvitationMail;
use App\Modules\IdentityAccess\Models\Invitation;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserRole;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Support\Security\SecretToken;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/*
| Invitations — règles R8, R9, R12 à R17. Livrable Phase 1 : « un propriétaire
| peut créer un établissement et inviter son équipe ».
*/

beforeEach(fn () => Mail::fake());

function invite($test, User $actor, $establishment, string $identifier, SystemRole $role): TestResponse
{
    return $test->actingAs($actor, 'sanctum')->postJson(establishmentApi($establishment, '/invitations'), [
        'identifier' => $identifier,
        'role_id' => systemRole($role)->id,
    ]);
}

function tokenFrom(TestResponse $response): string
{
    return basename((string) $response->json('data.invitation_url'));
}

function storedInvitation(): Invitation
{
    return app(TenantContext::class)->withoutScope(fn () => Invitation::query()->latest()->firstOrFail());
}

it('invite par e-mail : lien unique, jeton haché en base, e-mail en file (R12-R14)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    $response = invite($this, $owner, $establishment, 'Gerant@Example.com', SystemRole::Manager)
        ->assertCreated()
        ->assertJsonPath('data.email', 'gerant@example.com')
        ->assertJsonPath('data.delivery', 'email');

    $token = tokenFrom($response);
    expect(SecretToken::isWellFormed($token))->toBeTrue()
        ->and(storedInvitation()->token_hash)->toBe(SecretToken::hash($token))
        ->and(storedInvitation()->token_hash)->not->toBe($token);

    Mail::assertQueued(InvitationMail::class, fn (InvitationMail $m): bool => $m->hasTo('gerant@example.com') && str_contains($m->invitationUrl, $token));
});

it('invite par téléphone : aucun envoi, lien à transmettre manuellement (R14)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    invite($this, $owner, $establishment, '+237 6 77 00 11 22', SystemRole::Waiter)
        ->assertCreated()
        ->assertJsonPath('data.phone', '+237677001122')
        ->assertJsonPath('data.delivery', 'manual');

    Mail::assertNothingQueued();
});

it('n’expose jamais le jeton dans la liste des invitations', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    invite($this, $owner, $establishment, 'serveur@example.com', SystemRole::Waiter)->assertCreated();

    $list = $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/invitations'))->assertOk();

    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0'))->not->toHaveKeys(['invitation_url', 'token_hash']);
});

it('permet à une personne sans compte de s’inscrire depuis l’invitation et rejoint l’équipe', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $token = tokenFrom(invite($this, $owner, $establishment, 'nouveau@example.com', SystemRole::Manager));

    $this->getJson(api("/public/invitations/{$token}"))
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.establishment_name', 'Le Baobab')
        ->assertJsonPath('data.role_name', 'Gérant')
        ->assertJsonPath('data.account_exists', false);

    $this->postJson(api("/public/invitations/{$token}/register"), [
        'name' => 'Nouveau Gérant', 'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide',
    ])->assertCreated()->assertJsonPath('data.email', 'nouveau@example.com');

    $newUser = User::query()->where('email', 'nouveau@example.com')->sole();
    expect($newUser->email_verified_at)->not->toBeNull();

    $this->actingAs($newUser, 'sanctum')->getJson(establishmentApi($establishment))
        ->assertOk()->assertJsonPath('data.my_permissions', fn (array $p): bool => in_array('team.invite', $p, true));
});

it('permet à un compte existant d’accepter s’il correspond à la cible (R15)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $existing = User::factory()->withPhone('+237677001122')->create();
    $token = tokenFrom(invite($this, $owner, $establishment, '+237677001122', SystemRole::Bar));

    $this->getJson(api("/public/invitations/{$token}"))->assertJsonPath('data.account_exists', true);

    $this->actingAs($existing, 'sanctum')->postJson(api("/invitations/{$token}/accept"))
        ->assertOk()->assertJsonPath('data.establishment_id', $establishment->id);

    $this->actingAs($existing, 'sanctum')->getJson(establishmentApi($establishment))->assertOk();
});

it('refuse l’acceptation par un autre compte que la cible (R15)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $token = tokenFrom(invite($this, $owner, $establishment, 'cible@example.com', SystemRole::Waiter));
    $intrus = User::factory()->create(['email' => 'intrus@example.com']);

    $this->actingAs($intrus, 'sanctum')->postJson(api("/invitations/{$token}/accept"))
        ->assertStatus(403)->assertJsonPath('code', 'invitation_identity_mismatch');

    $this->actingAs($intrus, 'sanctum')->getJson(establishmentApi($establishment))->assertNotFound();
});

it('est à usage unique (R16)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $token = tokenFrom(invite($this, $owner, $establishment, 'unique@example.com', SystemRole::Waiter));
    $register = ['name' => 'Unique', 'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide'];

    $this->postJson(api("/public/invitations/{$token}/register"), $register)->assertCreated();
    $this->postJson(api("/public/invitations/{$token}/register"), $register)
        ->assertStatus(409)->assertJsonPath('code', 'invitation_already_used');

    $this->getJson(api("/public/invitations/{$token}"))->assertJsonPath('data.status', 'accepted');
});

it('refuse une invitation expirée sans créer de compte (R12, R16)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $token = tokenFrom(invite($this, $owner, $establishment, 'tard@example.com', SystemRole::Waiter));

    $this->travel(8)->days();

    $this->postJson(api("/public/invitations/{$token}/register"), [
        'name' => 'Trop tard', 'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide',
    ])->assertStatus(410)->assertJsonPath('code', 'invitation_expired');

    expect(User::query()->where('email', 'tard@example.com')->exists())->toBeFalse();
});

it('refuse une invitation révoquée, et seule une invitation en attente se révoque', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $response = invite($this, $owner, $establishment, 'annule@example.com', SystemRole::Waiter);
    $token = tokenFrom($response);
    $id = $response->json('data.id');

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/invitations/{$id}"))->assertNoContent();
    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/invitations/{$id}"))
        ->assertStatus(409)->assertJsonPath('code', 'invitation_not_pending');

    $this->postJson(api("/public/invitations/{$token}/register"), [
        'name' => 'Annulé', 'password' => 'motdepasse-solide', 'password_confirmation' => 'motdepasse-solide',
    ])->assertStatus(410)->assertJsonPath('code', 'invitation_revoked');
});

it('remplace une invitation en attente pour la même cible (R17)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $first = tokenFrom(invite($this, $owner, $establishment, 'double@example.com', SystemRole::Waiter));
    invite($this, $owner, $establishment, 'double@example.com', SystemRole::Bar)->assertCreated();

    $this->getJson(api("/public/invitations/{$first}"))->assertJsonPath('data.status', 'revoked');
    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, '/invitations'))->assertJsonCount(1, 'data');
});

it('refuse d’inviter un membre déjà actif (R17)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    $waiter = memberOf($establishment, SystemRole::Waiter);

    invite($this, $owner, $establishment, (string) $waiter->email, SystemRole::Bar)
        ->assertStatus(409)->assertJsonPath('code', 'already_member');
});

it('empêche d’inviter avec un rôle plus puissant que le sien (R8)', function (): void {
    [, $establishment] = ownerWithEstablishment();
    // Rôle personnalisé avec team.invite mais sans team.manage.
    $recruiter = memberOf($establishment, SystemRole::Waiter);
    $customRole = Role::query()->create([
        'organization_id' => $establishment->organization_id, 'establishment_id' => $establishment->id,
        'key' => 'recruteur', 'name' => 'Recruteur', 'scope' => 'establishment', 'is_system' => false,
    ]);
    $customRole->syncPermissions(['establishment.view', 'team.view', 'team.invite']);
    UserRole::query()->create([
        'user_id' => $recruiter->id, 'role_id' => $customRole->id,
        'organization_id' => $establishment->organization_id, 'establishment_id' => $establishment->id,
    ]);

    invite($this, $recruiter, $establishment, 'boss@example.com', SystemRole::Manager)
        ->assertStatus(403)->assertJsonPath('code', 'role_exceeds_your_permissions');

    invite($this, $recruiter, $establishment, 'serveur@example.com', SystemRole::Waiter)->assertCreated();
});

it('n’attribue jamais le rôle Propriétaire par invitation (R9)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();

    invite($this, $owner, $establishment, 'associe@example.com', SystemRole::Owner)
        ->assertStatus(422)->assertJsonPath('code', 'role_not_assignable');
});

it('exige la permission team.invite', function (): void {
    [, $establishment] = ownerWithEstablishment();
    $floorManager = memberOf($establishment, SystemRole::FloorManager);

    invite($this, $floorManager, $establishment, 'x@example.com', SystemRole::Waiter)->assertStatus(403);
});

it('répond 404 à un jeton inconnu ou mal formé', function (): void {
    $this->getJson(api('/public/invitations/'.str_repeat('a', 43)))->assertNotFound()->assertJsonPath('code', 'invitation_not_found');
    $this->getJson(api('/public/invitations/court'))->assertNotFound();
});
