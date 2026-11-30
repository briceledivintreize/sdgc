<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Catalog\Contracts\CatalogReader;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Messaging\Contracts\Notifier;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Events\EventJournal;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Stocks et alertes de seuil (cahier §10, V1.1 ; R164 à R168). Pas de déduction
 * automatique à la vente (R168).
 */
final readonly class ManageStock
{
    public function __construct(
        private TenantContext $tenant,
        private AuditLogger $audit,
        private EventJournal $journal,
        private Notifier $notifier,
        private CatalogReader $catalog,
    ) {}

    /** @param array{name?: string, unit?: string, threshold_milli?: int|null, product_id?: string|null, status?: string} $data */
    public function save(string $userId, ?string $itemId, array $data): StockItem
    {
        try {
            return DB::transaction(function () use ($userId, $itemId, $data): StockItem {
                $item = $itemId === null ? new StockItem(['quantity_milli' => 0, 'status' => 'active']) : $this->lock($itemId);
                $before = $item->exists ? $item->only(['name', 'unit', 'threshold_milli', 'status']) : null;

                // L'unité ne change plus une fois du stock enregistré : les quantités passées perdraient leur sens.
                if ($item->exists && isset($data['unit']) && $data['unit'] !== $item->unit
                    && StockMovement::query()->where('stock_item_id', $item->id)->exists()) {
                    throw new BusinessRuleViolation('stock_unit_locked', 'L’unité ne peut plus changer : des mouvements existent déjà.', 409);
                }

                if (isset($data['product_id']) && $this->catalog->orderable([$data['product_id']]) === []) {
                    throw new BusinessRuleViolation('product_not_found', 'Ce produit n’existe pas dans le menu de l’établissement.', 422);
                }

                $item->fill($data);
                $created = ! $item->exists;
                $item->save();

                if ($created && $item->isLow()) {
                    // R167 : une création n'est pas un passage du seuil ; l'article reste signalé au tableau de bord.
                    $item->alerted_at = now();
                    $item->save();
                } else {
                    $this->rearm($item, $userId);
                }

                $this->audit->record(
                    $before === null ? 'stock.item_created' : 'stock.item_updated', 'stock_item', $item->id,
                    $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                    $before, $item->only(['name', 'unit', 'threshold_milli', 'status']), $userId,
                );

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleViolation('stock_item_name_taken', 'Un article de stock porte déjà ce nom.', 422);
        }
    }

    /** R165 : entrée, sortie ou perte. Jamais de quantité négative. */
    public function move(string $userId, string $itemId, string $type, int $quantityMilli, ?string $reason, ?string $reference): StockItem
    {
        return DB::transaction(function () use ($userId, $itemId, $type, $quantityMilli, $reason, $reference): StockItem {
            $item = $this->lock($itemId);

            if ($item->status !== 'active') {
                throw new BusinessRuleViolation('stock_item_archived', 'Cet article est archivé.', 409);
            }

            $delta = StockMovement::MANUAL[$type] * $quantityMilli;

            if ($item->quantity_milli + $delta < 0) {
                throw new BusinessRuleViolation(
                    'stock_insufficient',
                    'Le stock enregistré est insuffisant : faites un inventaire pour corriger la quantité.',
                    409,
                    ['available' => Quantity::toDecimal($item->quantity_milli)],
                );
            }

            $this->apply($item, $type, $delta, $userId, $reason, $reference, null);

            return $item;
        });
    }

    /**
     * R166 : inventaire. Chaque écart produit un mouvement d'ajustement.
     *
     * @param  array<string, int>  $counted  article => quantité comptée (millièmes)
     */
    public function count(string $userId, array $counted, ?string $note): string
    {
        return DB::transaction(function () use ($userId, $counted, $note): string {
            $countId = (string) Str::uuid7();
            DB::table('stock_counts')->insert([
                'id' => $countId,
                'organization_id' => $this->tenant->requireOrganizationId(),
                'establishment_id' => $this->tenant->requireEstablishmentId(),
                'note' => $note,
                'counted_by' => $userId,
                'created_at' => now(),
            ]);

            foreach ($counted as $itemId => $quantity) {
                $item = $this->lock($itemId);
                DB::table('stock_count_lines')->insert([
                    'establishment_id' => $item->establishment_id,
                    'stock_count_id' => $countId,
                    'stock_item_id' => $item->id,
                    'expected_milli' => $item->quantity_milli,
                    'counted_milli' => $quantity,
                ]);

                $delta = $quantity - $item->quantity_milli;

                if ($delta !== 0) {
                    $this->apply($item, 'adjustment', $delta, $userId, $note ?? 'Inventaire', null, $countId);
                }
            }

            $this->audit->record(
                'stock.counted', 'stock_count', $countId,
                $this->tenant->requireOrganizationId(), $this->tenant->requireEstablishmentId(),
                null, ['items' => count($counted)], $userId,
            );

            return $countId;
        });
    }

    private function apply(StockItem $item, string $type, int $delta, string $userId, ?string $reason, ?string $reference, ?string $countId): void
    {
        $item->quantity_milli += $delta;
        $item->save();

        $movement = StockMovement::query()->create([
            'establishment_id' => $item->establishment_id,
            'stock_item_id' => $item->id,
            'stock_count_id' => $countId,
            'type' => $type,
            'delta_milli' => $delta,
            'quantity_after_milli' => $item->quantity_milli,
            'reason' => $reason,
            'reference' => $reference,
            'created_by' => $userId,
            'created_at' => now(),
        ]);

        $this->journal->record(
            $item->organization_id, $item->establishment_id, 'stock_item', $item->id, 'StockMoved',
            ['type' => $type, 'delta_milli' => $delta, 'quantity_after_milli' => $item->quantity_milli],
            "stock_movement:{$movement->id}",
        );

        $this->rearm($item, $userId);
    }

    /** R167 : une alerte au passage du seuil, réarmée quand la quantité repasse au-dessus. */
    private function rearm(StockItem $item, string $userId): void
    {
        if ($item->isLow() && $item->alerted_at === null && $item->status === 'active') {
            $item->alerted_at = now();
            $item->save();
            $this->notifier->notifyHolders(
                $item->organization_id, $item->establishment_id, Permission::InventoryManage, 'stock_low',
                ['stock_item_id' => $item->id, 'name' => $item->name, 'quantity' => Quantity::toDecimal($item->quantity_milli), 'unit' => $item->unit],
                [],
            );
        } elseif (! $item->isLow() && $item->alerted_at !== null) {
            $item->alerted_at = null;
            $item->save();
        }
    }

    private function lock(string $itemId): StockItem
    {
        return (Str::isUuid($itemId) ? StockItem::query()->lockForUpdate()->find($itemId) : null) ?? throw new NotFoundHttpException;
    }
}
