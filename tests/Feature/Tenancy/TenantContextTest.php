<?php

declare(strict_types=1);

use App\Modules\AuditSecurity\Models\AuditLog;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Tenancy\MissingTenantContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Mécanisme d'isolation BelongsToEstablishment (cahier §13.4).
*/

it('lève une exception si une donnée d’établissement est lue sans contexte', function (): void {
    ownerWithEstablishment();

    AuditLog::query()->count();
})->throws(MissingTenantContext::class);

it('filtre automatiquement sur l’établissement du contexte', function (): void {
    [, $a] = ownerWithEstablishment('A');
    [, $b] = ownerWithEstablishment('B');

    $context = app(TenantContext::class);
    $context->set($a->organization_id, $a->id);

    expect(AuditLog::query()->pluck('establishment_id')->unique()->all())->toBe([$a->id])
        ->and(AuditLog::query()->find(
            $context->withoutScope(fn () => AuditLog::query()->where('establishment_id', $b->id)->value('id')),
        ))->toBeNull();
});

it('renseigne l’établissement à l’écriture et refuse d’écrire ailleurs', function (): void {
    [, $a] = ownerWithEstablishment('A');
    [, $b] = ownerWithEstablishment('B');
    app(TenantContext::class)->set($a->organization_id, $a->id);

    $log = AuditLog::query()->create(['action' => 'test', 'entity_type' => 'test']);
    expect($log->establishment_id)->toBe($a->id)->and($log->organization_id)->toBe($a->organization_id);

    AuditLog::query()->create(['action' => 'test', 'entity_type' => 'test', 'establishment_id' => $b->id, 'organization_id' => $b->organization_id]);
})->throws(LogicException::class);

it('garde le journal d’audit en ajout seul (R19)', function (): void {
    [, $a] = ownerWithEstablishment();
    app(TenantContext::class)->set($a->organization_id, $a->id);

    AuditLog::query()->firstOrFail()->delete();
})->throws(LogicException::class, 'ajout seul');

it('empêche en base qu’un membre pointe vers un établissement d’une autre organisation', function (): void {
    [, $a] = ownerWithEstablishment('A');
    [, $b] = ownerWithEstablishment('B');
    $user = User::factory()->create();

    // Organisation de A + établissement de B : la clé étrangère composite refuse.
    DB::table('establishment_members')->insert([
        'id' => (string) Str::uuid7(),
        'organization_id' => $a->organization_id,
        'establishment_id' => $b->id,
        'user_id' => $user->id,
        'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
})->throws(QueryException::class);
