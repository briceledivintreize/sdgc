<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Backup\BackupManager;
use Illuminate\Console\Command;

final class BackupFetchCommand extends Command
{
    protected $signature = 'sgdc:backup:fetch {backup : identifiant} {target : dossier local de destination}';

    protected $description = 'Récupère, contrôle et déchiffre une sauvegarde pour une restauration manuelle (R177)';

    public function handle(BackupManager $backups): int
    {
        $target = (string) $this->argument('target');
        $backups->fetch((string) $this->argument('backup'), $target);
        $this->info("Sauvegarde déchiffrée dans {$target} : database.dump, files.zip, manifest.json.");
        $this->comment('Ces fichiers contiennent des données réelles : supprimez-les après la restauration.');

        return self::SUCCESS;
    }
}
