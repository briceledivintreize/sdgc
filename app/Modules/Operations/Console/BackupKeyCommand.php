<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Backup\BackupCipher;
use Illuminate\Console\Command;

final class BackupKeyCommand extends Command
{
    protected $signature = 'sgdc:backup:key';

    protected $description = 'Génère une clé de chiffrement des sauvegardes (à conserver aussi hors du serveur)';

    public function handle(): int
    {
        $this->line(BackupCipher::generateKey());
        $this->comment('Placez-la dans BACKUP_ENCRYPTION_KEY et conservez-en une copie hors du serveur : sans elle, aucune sauvegarde n’est récupérable.');

        return self::SUCCESS;
    }
}
