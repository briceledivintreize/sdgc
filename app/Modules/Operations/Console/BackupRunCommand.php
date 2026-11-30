<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Backup\BackupManager;
use Illuminate\Console\Command;

final class BackupRunCommand extends Command
{
    use ReportsBackupRun;

    protected $signature = 'sgdc:backup:run';

    protected $description = 'Sauvegarde chiffrée de la base et des fichiers, puis rétention (R172 à R174)';

    public function handle(BackupManager $backups): int
    {
        return $this->report($backups->backup());
    }
}
