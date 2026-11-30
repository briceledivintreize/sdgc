<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Models;

use App\Modules\Ordering\States\OrderItemStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Ligne de commande avec copie figée (R74). Toujours lue via sa commande, elle-même
 * filtrée par le contexte tenant.
 *
 * @property string $id
 * @property string $establishment_id
 * @property string $order_id
 * @property string|null $product_id
 * @property array<string, string> $product_name_snapshot
 * @property int $quantity
 * @property int $unit_price_snapshot
 * @property list<array{group: array<string, string>, option_id: string, name: array<string, string>, price_delta: int}> $options_snapshot
 * @property string|null $note
 * @property int $line_total
 * @property int $tax_rate_basis_points
 * @property int $line_tax
 * @property string|null $preparation_station_id
 * @property string|null $preparation_ticket_id
 * @property string|null $cancelled_reason
 * @property OrderItemStatus $status
 * @property int $sort_order
 * @property Carbon|null $started_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $delivered_at
 */
final class OrderItem extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderItemStatus::class,
            'product_name_snapshot' => 'array',
            'options_snapshot' => 'array',
            'quantity' => 'integer',
            'unit_price_snapshot' => 'integer',
            'line_total' => 'integer',
            'tax_rate_basis_points' => 'integer',
            'line_tax' => 'integer',
            'sort_order' => 'integer',
            'delivered_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
        ];
    }
}
