<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Health\HealthCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** R179 : contrôle planifié toutes les 5 minutes ; un état dégradé est une alerte critique. */
final class HealthCommand extends Command
{
    protected $signature = 'sgdc:health {--alert : journaliser un état dégradé au niveau critique}';

    protected $description = 'Contrôle l’état des composants (base, cache, files, temps réel, disque, ordonnanceur, sauvegardes)';

    public function handle(HealthCheck $health): int
    {
        $result = $health->run();

        $this->table(['Contrôle', 'État', 'Constat'], array_map(
            fn (string $name, array $c): array => [$name, $c['status'], $c['detail']],
            array_keys($result['checks']),
            $result['checks'],
        ));

        if ($result['status'] === 'ok') {
            return self::SUCCESS;
        }

        if ($this->option('alert')) {
            $failed = array_filter($result['checks'], fn (array $c): bool => $c['status'] === 'failed');
            Log::critical('health.degraded', ['failed' => array_map(fn (array $c): string => $c['detail'], $failed)]);
        }

        return self::FAILURE;
    }
}
