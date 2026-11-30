<?php

declare(strict_types=1);

use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Roles\SystemRole;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Stocks — cahier §10, §16 ; docs/13-chat-stocks-analytics.md R164 à R168.
*/

/** @return array{0: User, 1: Establishment, 2: User} */
function stockContext(): array
{
    [$owner, $e] = ownerWithEstablishment();

    return [$owner, $e, memberOf($e, SystemRole::StockManager)];
}

function stockItem(Establishment $e, User $as, array $body): array
{
    return test()->actingAs($as, 'sanctum')->postJson(establishmentApi($e, '/stock-items'), $body)->assertCreated()->json('data');
}

function moveStock(Establishment $e, User $as, string $itemId, array $body): TestResponse
{
    return test()->actingAs($as, 'sanctum')->postJson(establishmentApi($e, "/stock-items/{$itemId}/movements"), $body);
}

it('tient la quantité par mouvements exacts, sans flottant (R164, R165)', function (): void {
    [, $e, $manager] = stockContext();
    $flour = stockItem($e, $manager, ['name' => 'Farine', 'unit' => 'kg', 'threshold' => '2']);

    expect($flour)->toMatchArray(['quantity' => '0', 'threshold' => '2', 'unit' => 'kg', 'is_low' => true]);

    moveStock($e, $manager, $flour['id'], ['type' => 'receipt', 'quantity' => '10', 'reference' => 'BL-42'])
        ->assertCreated()->assertJsonPath('data.quantity', '10');
    moveStock($e, $manager, $flour['id'], ['type' => 'usage', 'quantity' => '2,5'])->assertJsonPath('data.quantity', '7.5');
    moveStock($e, $manager, $flour['id'], ['type' => 'usage', 'quantity' => '0.001'])->assertJsonPath('data.quantity', '7.499');

    // Perte : motif obligatoire ; quantité invalide refusée.
    moveStock($e, $manager, $flour['id'], ['type' => 'loss', 'quantity' => '1'])->assertUnprocessable();
    moveStock($e, $manager, $flour['id'], ['type' => 'loss', 'quantity' => '1', 'reason' => 'Sac percé'])->assertJsonPath('data.quantity', '6.499');
    moveStock($e, $manager, $flour['id'], ['type' => 'usage', 'quantity' => '0'])->assertUnprocessable();
    moveStock($e, $manager, $flour['id'], ['type' => 'usage', 'quantity' => '1.0001'])->assertUnprocessable();
    moveStock($e, $manager, $flour['id'], ['type' => 'adjustment', 'quantity' => '1'])->assertUnprocessable();

    // Jamais négatif.
    moveStock($e, $manager, $flour['id'], ['type' => 'usage', 'quantity' => '7'])
        ->assertStatus(409)->assertJsonPath('code', 'stock_insufficient');

    $movements = $this->actingAs($manager, 'sanctum')->getJson(establishmentApi($e, "/stock-items/{$flour['id']}/movements"))
        ->assertOk()->json('data');
    expect(collect($movements)->pluck('delta')->all())->toBe(['-1', '-0.001', '-2.5', '10'])
        ->and($movements[3])->toMatchArray(['type' => 'receipt', 'reference' => 'BL-42', 'created_by' => $manager->name])
        ->and($movements[0]['reason'])->toBe('Sac percé');

    // Le journal est en ajout seul.
    expect(fn () => StockMovement::query()->firstOrFail()->delete())->toThrow(LogicException::class);
});

it('alerte une seule fois au passage du seuil, puis se réarme (R167)', function (): void {
    [$owner, $e, $manager] = stockContext();
    $waiter = memberOf($e, SystemRole::Waiter);
    $rice = stockItem($e, $manager, ['name' => 'Riz', 'unit' => 'kg', 'threshold' => '5']);
    $alerts = fn (): int => DB::table('notifications')->where('type', 'stock_low')->where('recipient_user_id', $manager->id)->count();

    moveStock($e, $manager, $rice['id'], ['type' => 'receipt', 'quantity' => '10'])->assertCreated();
    expect($alerts())->toBe(0);

    moveStock($e, $manager, $rice['id'], ['type' => 'usage', 'quantity' => '6'])->assertJsonPath('data.is_low', true);
    moveStock($e, $manager, $rice['id'], ['type' => 'usage', 'quantity' => '1'])->assertCreated();
    expect($alerts())->toBe(1)
        ->and(DB::table('notifications')->where('type', 'stock_low')->pluck('recipient_user_id')->all())
        ->toContain($owner->id)->not->toContain($waiter->id);

    // Réception au-dessus du seuil : l'alerte est réarmée.
    moveStock($e, $manager, $rice['id'], ['type' => 'receipt', 'quantity' => '10'])->assertJsonPath('data.is_low', false);
    moveStock($e, $manager, $rice['id'], ['type' => 'usage', 'quantity' => '10'])->assertCreated();
    expect($alerts())->toBe(2);

    // Le tableau de bord présente les articles sous le seuil.
    $board = $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($e, '/dashboard'))->assertOk()->json('data');
    expect($board['stock_alerts'])->toBe([['name' => 'Riz', 'quantity' => '3', 'threshold' => '5', 'unit' => 'kg']]);
});

it('ajuste les quantités par inventaire, avec un mouvement par écart (R166)', function (): void {
    [, $e, $manager] = stockContext();
    $oil = stockItem($e, $manager, ['name' => 'Huile', 'unit' => 'l']);
    $salt = stockItem($e, $manager, ['name' => 'Sel', 'unit' => 'g']);
    moveStock($e, $manager, $oil['id'], ['type' => 'receipt', 'quantity' => '12'])->assertCreated();
    moveStock($e, $manager, $salt['id'], ['type' => 'receipt', 'quantity' => '500'])->assertCreated();

    $result = $this->actingAs($manager, 'sanctum')->postJson(establishmentApi($e, '/stock-counts'), [
        'lines' => [['stock_item_id' => $oil['id'], 'counted' => '10.75'], ['stock_item_id' => $salt['id'], 'counted' => '500']],
        'note' => 'Inventaire du soir',
    ])->assertCreated()->json('data');

    expect(collect($result['items'])->pluck('quantity', 'name')->all())->toBe(['Huile' => '10.75', 'Sel' => '500'])
        ->and(DB::table('stock_movements')->where('type', 'adjustment')->count())->toBe(1)
        ->and(DB::table('stock_movements')->where('type', 'adjustment')->value('delta_milli'))->toBe(-1250)
        ->and(DB::table('stock_count_lines')->count())->toBe(2);

    // Article inconnu ou d'un autre établissement : refusé, rien n'est écrit.
    [, $b, $otherManager] = stockContext();
    $foreign = stockItem($b, $otherManager, ['name' => 'Huile', 'unit' => 'l']);
    $this->actingAs($manager, 'sanctum')->postJson(establishmentApi($e, '/stock-counts'), [
        'lines' => [['stock_item_id' => $oil['id'], 'counted' => '1'], ['stock_item_id' => $foreign['id'], 'counted' => '1']],
    ])->assertNotFound();
    expect(DB::table('stock_counts')->count())->toBe(1);
});

it('protège la fiche article : nom unique, unité figée, produit du menu (R164)', function (): void {
    [$owner, $e, $manager] = stockContext();
    $item = stockItem($e, $manager, ['name' => 'Tomates', 'unit' => 'kg']);

    $this->actingAs($manager, 'sanctum')->postJson(establishmentApi($e, '/stock-items'), ['name' => 'TOMATES', 'unit' => 'kg'])
        ->assertUnprocessable()->assertJsonPath('code', 'stock_item_name_taken');
    $this->actingAs($manager, 'sanctum')->postJson(establishmentApi($e, '/stock-items'), ['name' => 'Bière', 'unit' => 'caisse'])
        ->assertUnprocessable();
    $this->actingAs($manager, 'sanctum')->patchJson(establishmentApi($e, "/stock-items/{$item['id']}"), ['product_id' => (string) Str::uuid()])
        ->assertUnprocessable()->assertJsonPath('code', 'product_not_found');

    // Unité modifiable tant qu'aucun mouvement n'existe.
    $this->actingAs($manager, 'sanctum')->patchJson(establishmentApi($e, "/stock-items/{$item['id']}"), ['unit' => 'g'])->assertOk();
    moveStock($e, $manager, $item['id'], ['type' => 'receipt', 'quantity' => '800'])->assertCreated();
    $this->actingAs($manager, 'sanctum')->patchJson(establishmentApi($e, "/stock-items/{$item['id']}"), ['unit' => 'kg'])
        ->assertStatus(409)->assertJsonPath('code', 'stock_unit_locked');

    // Archivé : plus de mouvement.
    $this->actingAs($manager, 'sanctum')->patchJson(establishmentApi($e, "/stock-items/{$item['id']}"), ['status' => 'archived'])->assertOk();
    moveStock($e, $manager, $item['id'], ['type' => 'usage', 'quantity' => '1'])->assertStatus(409)->assertJsonPath('code', 'stock_item_archived');

    expect(DB::table('audit_logs')->where('action', 'like', 'stock.item_%')->count())->toBeGreaterThanOrEqual(2);
});

it('distingue consultation, mouvements et gestion (§2 des permissions)', function (): void {
    [$owner, $e, $manager] = stockContext();
    $item = stockItem($e, $manager, ['name' => 'Citrons', 'unit' => 'piece']);
    $kitchen = memberOf($e, SystemRole::Kitchen);
    $auditor = memberOf($e, SystemRole::Auditor);
    $waiter = memberOf($e, SystemRole::Waiter);

    $this->actingAs($waiter, 'sanctum')->getJson(establishmentApi($e, '/stock-items'))->assertForbidden();

    $this->actingAs($auditor, 'sanctum')->getJson(establishmentApi($e, '/stock-items'))->assertOk()
        ->assertJsonPath('meta.can_move', false)->assertJsonPath('meta.can_manage', false);
    moveStock($e, $auditor, $item['id'], ['type' => 'receipt', 'quantity' => '1'])->assertForbidden();

    $this->actingAs($kitchen, 'sanctum')->getJson(establishmentApi($e, '/stock-items'))
        ->assertJsonPath('meta.can_move', true)->assertJsonPath('meta.can_manage', false);
    moveStock($e, $kitchen, $item['id'], ['type' => 'receipt', 'quantity' => '24'])->assertCreated();
    $this->actingAs($kitchen, 'sanctum')->postJson(establishmentApi($e, '/stock-items'), ['name' => 'Ail', 'unit' => 'g'])->assertForbidden();

    $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($e, '/stock-items'))->assertJsonPath('meta.can_manage', true);
});
