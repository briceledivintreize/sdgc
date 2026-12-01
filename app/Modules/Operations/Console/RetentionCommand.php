<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Models\RetentionRun;
use App\Support\Privacy\RetentionPolicy;
use App\Support\Privacy\RetentionTask;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conservation des données personnelles (docs/15, R185 à R190) : exécute la tâche de
 * chaque module. Tout ou rien : une erreur annule l'ensemble de l'exécution.
 */
final class RetentionCommand extends Command
{
    protected $signature = 'sgdc:data:retention {--dry-run : compter sans rien modifier (R190)}';

    protected $description = 'Anonymise les données personnelles des clients échues et purge les sessions client (docs/15)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $policy = RetentionPolicy::fromConfig();
        $run = RetentionRun::query()->create(['status' => 'running', 'dry_run' => $dryRun, 'started_at' => now()]);

        try {
            /** @var iterable<RetentionTask> $tasks */
            $tasks = app()->tagged(RetentionTask::TAG);
            $counts = DB::transaction(function () use ($tasks, $policy, $dryRun): array {
                $counts = [];

                foreach ($tasks as $task) {
                    $counts[$task->name()] = $task->run($policy, $dryRun);
                }

                ksort($counts);

                return $counts;
            });
        } catch (Throwable $e) {
            $run->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 2000)])->save();
            // R189 : un échec est une alerte.
            Log::critical('data_retention.failed', ['error' => $run->error]);
            $this->error("Échec : {$run->error}");

            return self::FAILURE;
        }

        $run->forceFill(['status' => 'succeeded', 'finished_at' => now(), 'counts' => $counts])->save();
        Log::info('data_retention.done', ['dry_run' => $dryRun, 'counts' => $counts]);

        $this->table(['Catégorie', $dryRun ? 'À traiter (simulation)' : 'Traités'], array_map(
            fn (string $name, int $count): array => [$name, $count],
            array_keys($counts),
            $counts,
        ));
        $this->info(sprintf(
            '%s : données des clients antérieures au %s, sessions antérieures au %s.',
            $dryRun ? 'Simulation, rien n’a été modifié' : 'Conservation appliquée',
            $policy->customerDataBefore->format('Y-m-d H:i'),
            $policy->sessionsBefore->format('Y-m-d H:i'),
        ));

        return self::SUCCESS;
    }
}
