<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Providers;

use App\Modules\Inventory\Contracts\StockAlerts;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Support\Quantity;
use Illuminate\Support\ServiceProvider;

final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StockAlerts::class, fn (): StockAlerts => new class implements StockAlerts
        {
            public function low(): array
            {
                return array_values(StockItem::query()->where('status', 'active')->whereNotNull('threshold_milli')
                    ->whereColumn('quantity_milli', '<=', 'threshold_milli')->orderBy('name')->get()
                    ->map(fn (StockItem $i): array => [
                        'name' => $i->name,
                        'quantity' => Quantity::toDecimal($i->quantity_milli),
                        'threshold' => Quantity::toDecimal((int) $i->threshold_milli),
                        'unit' => $i->unit,
                    ])->all());
            }
        });
    }
}
