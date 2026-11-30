<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Models\BackupRun;
use Illuminate\Console\Command;

/** Restitution d'une sauvegarde ou d'une vérification : code de sortie non nul en cas d'échec. */
trait ReportsBackupRun
{
    private function report(BackupRun $run): int
    {
        if ($run->status === 'succeeded') {
            $this->info("{$run->kind} {$run->backup_id} : réussie.");

            return Command::SUCCESS;
        }

        $this->error("{$run->kind} {$run->backup_id} : échec. {$run->error}");

        return Command::FAILURE;
    }
}
