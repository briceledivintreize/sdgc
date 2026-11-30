<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Backup\BackupManager;
use App\Modules\Operations\Models\BackupRun;
use Illuminate\Console\Command;

final class BackupListCommand extends Command
{
    protected $signature = 'sgdc:backup:list';

    protected $description = 'Liste les sauvegardes présentes et leur dernière vérification';

    public function handle(BackupManager $backups): int
    {
        $verified = BackupRun::query()->where('kind', 'verify')->where('status', 'succeeded')
            ->pluck('finished_at', 'backup_id');

        $this->table(['Sauvegarde', 'Complète', 'Vérifiée le'], array_map(fn (string $id): array => [
            $id,
            $backups->isComplete($id) ? 'oui' : 'NON',
            isset($verified[$id]) ? (string) $verified[$id] : 'jamais',
        ], $backups->ids()));

        return self::SUCCESS;
    }
}
