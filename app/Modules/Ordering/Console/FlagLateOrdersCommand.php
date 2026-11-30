<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Console;

use App\Modules\Ordering\Actions\FlagLateOrders;
use Illuminate\Console\Command;

/** Tâche planifiée des retards (R105), lancée chaque minute par routes/console.php. */
final class FlagLateOrdersCommand extends Command
{
    protected $signature = 'orders:flag-late';

    protected $description = 'Signale les commandes qui dépassent les seuils de retard de leur établissement';

    public function handle(FlagLateOrders $flag): int
    {
        $count = $flag();
        $this->info("Seuils de retard signalés : {$count}");

        return self::SUCCESS;
    }
}
