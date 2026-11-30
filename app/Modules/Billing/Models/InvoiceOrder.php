<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Commande rattachée à une addition (écart E6 ; R129, R130). Toujours lue via son
 * addition, elle-même filtrée par le contexte tenant.
 *
 * @property string $establishment_id
 * @property string $invoice_id
 * @property string $order_id
 * @property Carbon $attached_at
 */
final class InvoiceOrder extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'invoice_orders';

    protected $primaryKey = 'order_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['attached_at' => 'datetime'];
    }
}
