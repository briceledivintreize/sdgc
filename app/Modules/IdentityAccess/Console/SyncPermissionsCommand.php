<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Console;

use App\Modules\IdentityAccess\Roles\PermissionSynchronizer;
use Illuminate\Console\Command;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'sgdc:sync-permissions';

    protected $description = 'Synchronise les permissions et les rôles système avec le catalogue du code';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $synchronizer->sync();
        $this->components->info('Permissions et rôles système synchronisés.');

        return self::SUCCESS;
    }
}
