<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Backup\BackupManager;
use Illuminate\Console\Command;

final class BackupVerifyCommand extends Command
{
    use ReportsBackupRun;

    protected $signature = 'sgdc:backup:verify {backup? : identifiant (par défaut : la dernière sauvegarde réussie)}';

    protected $description = 'Restaure une sauvegarde dans la base de contrôle et la compare au manifeste (R175)';

    public function handle(BackupManager $backups): int
    {
        $id = $this->argument('backup');

        return $this->report($backups->verify(is_string($id) ? $id : null));
    }
}
