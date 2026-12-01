<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Exploitation : sauvegardes et supervision (docs/14-preproduction.md)
|--------------------------------------------------------------------------
| Aucun secret ici : les valeurs viennent de l'environnement (.env, jamais versionné).
*/

return [

    'backup' => [
        // Disque de destination (config/filesystems.php) : « backups-s3 » en production (R173).
        'disk' => env('BACKUP_DISK', 'backups-local'),

        // Clé de 32 octets encodée en base64 (php artisan sgdc:backup:key). R172.
        'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

        // R174 : rétention en jours ; les N plus récentes réussies sont toujours gardées.
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),
        'keep_latest' => 3,

        // R175 : base dédiée à la restauration de contrôle. Jamais la base de l'application.
        'verify_database' => env('BACKUP_VERIFY_DATABASE', 'sgdc_restore_check'),

        // Dossier de pg_dump / pg_restore (vide : recherchés dans le PATH).
        'pg_bin_dir' => env('BACKUP_PG_BIN_DIR'),

        // Fichiers sauvegardés avec la base (images du menu, documents).
        'files_root' => storage_path('app'),

        // Durée maximale d'un pg_dump ou pg_restore, en secondes.
        'timeout' => (int) env('BACKUP_TIMEOUT', 3600),
    ],

    'health' => [
        // R178 : jeton de la supervision externe. Vide : l'état détaillé est désactivé (404).
        'token' => env('HEALTH_CHECK_TOKEN'),

        'thresholds' => [
            'queue_wait_minutes' => 5,
            'failed_jobs_hours' => 24,
            'disk_free_percent' => 10,
            'scheduler_minutes' => 5,
            'backup_hours' => 26,
            'verify_days' => 8,
            'retention_hours' => 26,
        ],
    ],

    // docs/15 (décision D7) : conservation des données personnelles des clients, en jours.
    // Plancher de 7 jours appliqué par App\Support\Privacy\RetentionPolicy.
    'retention' => [
        'customer_data_days' => (int) env('DATA_RETENTION_CUSTOMER_DAYS', 90),
        'customer_sessions_days' => (int) env('DATA_RETENTION_SESSION_DAYS', 30),
    ],

    // R180 : seuil de journalisation des requêtes lentes, en millisecondes.
    'slow_request_ms' => (int) env('SLOW_REQUEST_MS', 1000),
];
