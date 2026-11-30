<?php

declare(strict_types=1);

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Backup\BackupCipher;
use Illuminate\Console\Command;

/**
 * R182 : contrôle de la configuration avant démarrage. En production, le conteneur
 * refuse de démarrer si une erreur est trouvée (docker/entrypoint.sh).
 */
final class PreflightCommand extends Command
{
    protected $signature = 'sgdc:preflight {--production : appliquer les exigences de production quel que soit APP_ENV}';

    protected $description = 'Vérifie que la configuration est sûre pour la production (docs/14 R182)';

    public function handle(): int
    {
        $production = $this->option('production') || app()->environment('production');
        [$errors, $warnings] = self::findings($production);

        foreach ($errors as $message) {
            $this->error("ERREUR : {$message}");
        }

        foreach ($warnings as $message) {
            $this->warn("Avertissement : {$message}");
        }

        if ($errors !== []) {
            $this->error(count($errors).' erreur(s) : configuration refusée.');

            return self::FAILURE;
        }

        $this->info($production ? 'Configuration de production valide.' : 'Configuration valide (hors production : contrôles de production non appliqués).');

        return self::SUCCESS;
    }

    /** @return array{0: list<string>, 1: list<string>} erreurs, avertissements */
    public static function findings(bool $production): array
    {
        $errors = [];
        $warnings = [];
        $error = function (bool $failed, string $message) use (&$errors): void {
            if ($failed) {
                $errors[] = $message;
            }
        };
        $warning = function (bool $failed, string $message) use (&$warnings): void {
            if ($failed) {
                $warnings[] = $message;
            }
        };

        // Toujours exigé, quel que soit l'environnement.
        $error(! is_string(config('app.key')) || config('app.key') === '', 'APP_KEY est absente (php artisan key:generate).');

        if (! $production) {
            return [$errors, $warnings];
        }

        $databasePassword = config('database.connections.'.config('database.default').'.password');
        $tokenLength = strlen((string) config('operations.health.token'));

        $error((bool) config('app.debug'), 'APP_DEBUG doit être à false : les erreurs détaillées exposent la configuration.');
        $error(! str_starts_with((string) config('app.url'), 'https://'), 'APP_URL doit commencer par https:// (TLS obligatoire, §17).');
        $error(config('session.secure') !== true, 'SESSION_SECURE_COOKIE doit être à true.');
        $error(! is_string($databasePassword) || $databasePassword === '', 'DB_PASSWORD est vide.');
        $error(in_array(config('database.redis.default.password'), [null, '', 'null'], true) && self::usesRedis(), 'REDIS_PASSWORD est vide alors que Redis est utilisé.');
        $error(! BackupCipher::isValidKey(self::stringOrNull(config('operations.backup.encryption_key'))), 'BACKUP_ENCRYPTION_KEY est absente ou invalide (php artisan sgdc:backup:key).');
        $error(config('filesystems.disks.'.config('operations.backup.disk').'.driver') !== 's3', 'BACKUP_DISK doit désigner un stockage hors du serveur (backups-s3), §23.3.');
        $error($tokenLength < 32, 'HEALTH_CHECK_TOKEN doit contenir au moins 32 caractères.');
        $error(config('queue.default') === 'sync', 'QUEUE_CONNECTION ne doit pas être « sync » en production.');

        // Tous les canaux lisent LOG_LEVEL : celui de « stderr » le reflète.
        $warning(config('logging.channels.stderr.level') === 'debug', 'LOG_LEVEL=debug : journaux verbeux, risque d’y écrire des données personnelles.');
        $warning(! is_string(config('logging.channels.alerts.url')) || config('logging.channels.alerts.url') === '', 'LOG_ALERT_WEBHOOK_URL n’est pas défini : les alertes critiques ne partent que dans les journaux.');
        $warning(config('session.encrypt') !== true, 'SESSION_ENCRYPT=false : les sessions sont stockées en clair.');
        $warning(config('broadcasting.default') !== 'reverb', 'BROADCAST_CONNECTION n’est pas « reverb » : pas de temps réel, actualisation périodique seulement.');
        $warning(config('mail.default') === 'log', 'MAIL_MAILER=log : aucun e-mail ne partira (invitations).');

        return [$errors, $warnings];
    }

    private static function usesRedis(): bool
    {
        return in_array('redis', [config('cache.default'), config('queue.default'), config('session.driver')], true);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
