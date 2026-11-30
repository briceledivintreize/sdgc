<?php

declare(strict_types=1);

namespace App\Modules\Operations\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * pg_dump et pg_restore, sans interpréteur de commandes : arguments passés en tableau,
 * mot de passe par variable d'environnement (jamais sur la ligne de commande).
 */
final readonly class PostgresTools
{
    public function __construct(
        private string $connection,
        private ?string $binDir,
        private int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        $bin = config('operations.backup.pg_bin_dir');

        return new self(
            (string) config('database.default'),
            is_string($bin) && $bin !== '' ? $bin : null,
            (int) config('operations.backup.timeout', 3600),
        );
    }

    public function databaseName(): string
    {
        return (string) $this->config()['database'];
    }

    /**
     * R172 : instantané cohérent. Une transaction REPEATABLE READ exporte son instantané ;
     * les comptes de lignes et pg_dump lisent exactement le même état de la base.
     *
     * @return array{tables: array<string, int>, migrations: list<string>}
     */
    public function dump(string $target): array
    {
        $snapshotConnection = $this->cloneConnection('operations_snapshot', $this->databaseName());

        try {
            $snapshotConnection->statement('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $snapshot = (string) $snapshotConnection->scalar('SELECT pg_export_snapshot()');
            $state = self::inspect($snapshotConnection);

            $this->run('pg_dump', [
                '--format=custom', '--no-owner', '--no-privileges', '--schema=public',
                "--snapshot={$snapshot}",
                '--file', $target,
                ...$this->connectionArguments($this->databaseName()),
            ]);

            $snapshotConnection->statement('COMMIT');

            return $state;
        } finally {
            DB::purge('operations_snapshot');
        }
    }

    /**
     * R175 : restauration complète dans la base de contrôle, préalablement vidée.
     *
     * @return array{tables: array<string, int>, migrations: list<string>}
     */
    public function restoreForVerification(string $dumpFile, string $database): array
    {
        $this->guardVerificationTarget($database);

        try {
            // La sauvegarde recrée elle-même le schéma « public ».
            $this->wipe($database, recreate: false);
            $this->run('pg_restore', [
                '--no-owner', '--no-privileges', '--exit-on-error', '--single-transaction',
                ...$this->connectionArguments($database),
                $dumpFile,
            ]);

            return self::inspect($this->cloneConnection('operations_verify', $database));
        } finally {
            DB::purge('operations_verify');
        }
    }

    /** Vide la base de contrôle : une copie des données réelles n'y reste pas (R175). */
    public function wipe(string $database, bool $recreate = true): void
    {
        $this->guardVerificationTarget($database);

        try {
            $connection = $this->cloneConnection('operations_verify', $database);
            $connection->statement('DROP SCHEMA IF EXISTS public CASCADE');

            if ($recreate) {
                $connection->statement('CREATE SCHEMA public');
            }
        } finally {
            DB::purge('operations_verify');
        }
    }

    public function guardVerificationTarget(string $database): void
    {
        if ($database === '' || $database === $this->databaseName()) {
            throw new RuntimeException('La base de vérification doit être distincte de la base de l’application (BACKUP_VERIFY_DATABASE).');
        }
    }

    /** @return array{tables: array<string, int>, migrations: list<string>} */
    private static function inspect(Connection $connection): array
    {
        $tables = [];
        $names = $connection->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");

        foreach ($names as $row) {
            $name = (string) $row->tablename;
            $quoted = '"'.str_replace('"', '""', $name).'"';
            $tables[$name] = (int) $connection->scalar("SELECT count(*) FROM {$quoted}");
        }

        $migrations = isset($tables['migrations'])
            ? array_values(array_map('strval', $connection->table('migrations')->orderBy('id')->pluck('migration')->all()))
            : [];

        return ['tables' => $tables, 'migrations' => $migrations];
    }

    /** @param list<string> $arguments */
    private function run(string $tool, array $arguments): void
    {
        $config = $this->config();
        $binary = $this->binDir === null ? $tool : rtrim($this->binDir, '/\\').DIRECTORY_SEPARATOR.$tool;

        if (PHP_OS_FAMILY === 'Windows' && $this->binDir !== null) {
            $binary .= '.exe';
        }

        $result = Process::timeout($this->timeout)
            ->env(array_filter([
                'PGPASSWORD' => (string) ($config['password'] ?? ''),
                'PGSSLMODE' => (string) ($config['sslmode'] ?? 'prefer'),
                'PGCONNECT_TIMEOUT' => '10',
            ], fn (string $v): bool => $v !== ''))
            ->run([$binary, ...$arguments]);

        if (! $result->successful()) {
            // La sortie d'erreur de PostgreSQL ne contient pas le mot de passe (passé par l'environnement).
            throw new RuntimeException("{$tool} a échoué : ".mb_substr(trim($result->errorOutput()), 0, 1500));
        }
    }

    /** @return list<string> */
    private function connectionArguments(string $database): array
    {
        $config = $this->config();

        return [
            '--host', (string) ($config['host'] ?? '127.0.0.1'),
            '--port', (string) ($config['port'] ?? '5432'),
            '--username', (string) ($config['username'] ?? ''),
            '--no-password',
            '--dbname', $database,
        ];
    }

    private function cloneConnection(string $name, string $database): Connection
    {
        config(["database.connections.{$name}" => [...$this->config(), 'database' => $database]]);
        DB::purge($name);

        return DB::connection($name);
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        $config = config("database.connections.{$this->connection}");

        if (! is_array($config) || ($config['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('Les sauvegardes exigent une connexion PostgreSQL.');
        }

        /** @var array<string, mixed> $config */
        return $config;
    }
}
