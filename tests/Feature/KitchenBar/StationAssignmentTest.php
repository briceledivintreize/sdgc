<?php

declare(strict_types=1);

use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\MemberStatus;
use Illuminate\Support\Facades\DB;

/*
| Attribution du personnel aux postes — docs/09-operations-temps-reel.md R97, R98.
*/

it('attribue des membres actifs à un poste, avec team.manage, et le journalise', function (): void {
    $ctx = multiStationOrder();
    $e = $ctx['establishment'];
    $cook = memberOf($e, SystemRole::Kitchen);
    $barman = memberOf($e, SystemRole::Bar);

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => [$cook->id, $barman->id]])
        ->assertOk()
        ->assertJsonCount(2, 'data.member_ids');

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($e, "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => [$cook->id]])
        ->assertOk()
        ->assertJsonPath('data.member_ids', [$cook->id]);

    $stations = $this->actingAs($ctx['owner'], 'sanctum')->getJson(establishmentApi($e, '/kds/stations'))
        ->assertOk()
        ->assertJsonPath('meta.can_manage_members', true)
        ->json();
    expect(collect($stations['data'])->firstWhere('id', $ctx['kitchenId'])['member_ids'])->toBe([$cook->id])
        ->and(collect($stations['meta']['members'])->pluck('user_id')->all())->toContain($cook->id, $barman->id);

    expect(DB::table('audit_logs')->where('action', 'kds.station_members_updated')->count())->toBe(2);
});

it('refuse l’attribution sans team.manage', function (): void {
    $ctx = multiStationOrder();
    $floor = memberOf($ctx['establishment'], SystemRole::FloorManager);

    $this->actingAs($floor, 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => [$floor->id]])
        ->assertForbidden();
});

it('n’attribue que des membres actifs de l’établissement', function (): void {
    $ctx = multiStationOrder();
    [, $b] = ownerWithEstablishment('B');
    $stranger = memberOf($b, SystemRole::Kitchen);
    $disabled = memberOf($ctx['establishment'], SystemRole::Kitchen);
    app(Memberships::class)->setEstablishmentMemberStatus($ctx['establishment']->id, $disabled->id, MemberStatus::Disabled);

    foreach ([$stranger, $disabled] as $user) {
        $this->actingAs($ctx['owner'], 'sanctum')
            ->putJson(establishmentApi($ctx['establishment'], "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => [$user->id]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'station_member_invalid');
    }

    $this->actingAs($ctx['owner'], 'sanctum')
        ->putJson(establishmentApi($ctx['establishment'], "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => ['x']])
        ->assertUnprocessable()->assertJsonValidationErrors('user_ids.0');
});

it('répond 404 pour un poste d’un autre établissement', function (): void {
    $ctx = multiStationOrder();
    [$ownerB, $b] = ownerWithEstablishment('B');

    $this->actingAs($ownerB, 'sanctum')
        ->putJson(establishmentApi($b, "/kds/stations/{$ctx['kitchenId']}/members"), ['user_ids' => []])
        ->assertNotFound();
});
