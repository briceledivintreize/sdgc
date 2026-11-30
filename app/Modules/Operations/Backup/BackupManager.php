<?php

declare(strict_types=1);

namespace App\Modules\Operations\Backup;

use App\Modules\Operations\Models\BackupRun;
use Carbon\CarbonImmutable;
use FilesystemIterator;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Sauvegardes chiffrées, rétention, restauration de contrôle (docs/14 R172 à R177).
 *
 * Une sauvegarde est un dossier « sgdc-AAAAMMJJ-HHMMSS » sur le disque des sauvegardes :
 * database.dump.enc, files.zip.enc, puis manifest.json, écrit en DERNIER : sa présence
 * signifie que la sauvegarde est complète.
 */
final readonly class BackupManager
{
    public const ID_PATTERN = '/^sgdc-\d{8}-\d{6}$/';

    private const ARTIFACTS = ['database' => 'database.dump', 'files' => 'files.zip'];

    public function __construct(private PostgresTools $postgres) {}

    public function backup(): BackupRun
    {
        $id = 'sgdc-'.CarbonImmutable::now('UTC')->format('Ymd-His');
        $run = $this->start('backup', $id);
        $work = self::workDir();

        try {
            $cipher = self::cipher();
            $database = $this->postgres->dump("{$work}/database.dump");
            $files = self::zipFiles((string) config('operations.backup.files_root'), "{$work}/files.zip");

            $artifacts = [];

            foreach (self::ARTIFACTS as $name) {
                $cipher->encryptFile("{$work}/{$name}", "{$work}/{$name}.enc");
                $artifacts["{$name}.enc"] = ['bytes' => (int) filesize("{$work}/{$name}.enc"), 'sha256' => (string) hash_file('sha256', "{$work}/{$name}.enc")];
            }

            $manifest = [
                'format' => 1,
                'backup_id' => $id,
                'created_at' => $run->started_at->toIso8601ZuluString(),
                'encryption' => 'libsodium secretstream xchacha20poly1305',
                'database' => ['migrations' => $database['migrations'], 'tables' => $database['tables']],
                'files' => $files,
                'artifacts' => $artifacts,
            ];

            $disk = self::disk();

            foreach (array_keys($artifacts) as $artifact) {
                $stream = fopen("{$work}/{$artifact}", 'rb');

                if ($stream === false || ! $disk->writeStream("{$id}/{$artifact}", $stream)) {
                    throw new RuntimeException("Envoi impossible vers le disque des sauvegardes : {$artifact}.");
                }

                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $disk->put("{$id}/manifest.json", (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('Envoi du manifeste impossible.');
            }

            $run->forceFill([
                'status' => 'succeeded',
                'finished_at' => now(),
                'size_bytes' => array_sum(array_column($artifacts, 'bytes')),
                'details' => [
                    'tables' => count($database['tables']),
                    'rows' => array_sum($database['tables']),
                    'files' => $files['count'],
                ],
            ])->save();

            $this->prune();

            return $run;
        } catch (Throwable $e) {
            return $this->fail($run, $e);
        } finally {
            self::removeDir($work);
        }
    }

    /** R175 : restauration complète dans la base de contrôle, puis comparaison au manifeste. */
    public function verify(?string $backupId = null): BackupRun
    {
        $id = $backupId ?? BackupRun::lastSucceeded('backup')?->backup_id;
        $run = $this->start('verify', $id);
        $work = self::workDir();
        $verifyDatabase = (string) config('operations.backup.verify_database');

        try {
            if ($id === null) {
                throw new RuntimeException('Aucune sauvegarde réussie à vérifier.');
            }

            $manifest = $this->download($id, $work);
            $this->postgres->guardVerificationTarget($verifyDatabase);

            $zip = new ZipArchive;

            if ($zip->open("{$work}/files.zip", ZipArchive::CHECKCONS) !== true) {
                throw new RuntimeException('Archive des fichiers illisible.');
            }

            $entries = $zip->count();
            $zip->close();

            if ($entries !== $manifest['files']['count']) {
                throw new RuntimeException("Archive des fichiers incomplète : {$entries} fichiers au lieu de {$manifest['files']['count']}.");
            }

            $restored = $this->postgres->restoreForVerification("{$work}/database.dump", $verifyDatabase);
            $differences = self::differences($manifest['database'], $restored);

            if ($differences !== []) {
                throw new RuntimeException('Restauration différente de la sauvegarde : '.implode(' ; ', array_slice($differences, 0, 10)));
            }

            $run->forceFill([
                'status' => 'succeeded',
                'finished_at' => now(),
                'size_bytes' => array_sum(array_column($manifest['artifacts'], 'bytes')),
                'details' => [
                    'tables' => count($restored['tables']),
                    'rows' => array_sum($restored['tables']),
                    'files' => $entries,
                    'migrations' => count($restored['migrations']),
                ],
            ])->save();

            return $run;
        } catch (Throwable $e) {
            return $this->fail($run, $e);
        } finally {
            try {
                $this->postgres->wipe($verifyDatabase);
            } catch (Throwable $e) {
                Log::warning('backup.verify_wipe_failed', ['error' => $e->getMessage()]);
            }

            self::removeDir($work);
        }
    }

    /**
     * R177 : récupère, contrôle et déchiffre une sauvegarde dans un dossier local,
     * pour une restauration manuelle. Ne touche à aucune base.
     */
    public function fetch(string $backupId, string $targetDir): void
    {
        if (! is_dir($targetDir) && ! mkdir($targetDir, 0700, true)) {
            throw new RuntimeException("Dossier inaccessible : {$targetDir}");
        }

        $this->download($backupId, $targetDir);

        // Seuls restent le manifeste et les fichiers déchiffrés.
        foreach (self::ARTIFACTS as $name) {
            if (is_file("{$targetDir}/{$name}.enc")) {
                unlink("{$targetDir}/{$name}.enc");
            }
        }
    }

    /**
     * R174 : supprime les sauvegardes hors rétention, sauf les N plus récentes réussies
     * et la dernière vérifiée.
     *
     * @return list<string> sauvegardes supprimées
     */
    public function prune(): array
    {
        $disk = self::disk();
        $protected = BackupRun::query()->where('kind', 'backup')->where('status', 'succeeded')
            ->orderByDesc('started_at')->limit(max(1, (int) config('operations.backup.keep_latest', 3)))
            ->pluck('backup_id')->all();
        $protected[] = BackupRun::lastSucceeded('verify')?->backup_id;
        $cutoff = CarbonImmutable::now('UTC')->subDays(max(1, (int) config('operations.backup.retention_days', 14)));
        $deleted = [];

        foreach ($this->ids() as $id) {
            if (in_array($id, $protected, true) || self::dateOf($id)->gte($cutoff)) {
                continue;
            }

            $disk->deleteDirectory($id);
            $deleted[] = $id;
        }

        return $deleted;
    }

    /** @return list<string> identifiants présents sur le disque, du plus récent au plus ancien */
    public function ids(): array
    {
        $ids = array_values(array_filter(
            array_map('basename', self::disk()->directories()),
            fn (string $d): bool => preg_match(self::ID_PATTERN, $d) === 1,
        ));
        rsort($ids);

        return $ids;
    }

    public function isComplete(string $id): bool
    {
        return self::disk()->exists("{$id}/manifest.json");
    }

    /**
     * Télécharge les artefacts, contrôle taille et empreinte, déchiffre.
     *
     * @return array{database: array{tables: array<string, int>, migrations: list<string>}, files: array{count: int, bytes: int}, artifacts: array<string, array{bytes: int, sha256: string}>}
     */
    private function download(string $id, string $work): array
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new RuntimeException("Identifiant de sauvegarde invalide : {$id}");
        }

        $disk = self::disk();
        $raw = $disk->get("{$id}/manifest.json");

        if ($raw === null) {
            throw new RuntimeException("Sauvegarde {$id} introuvable ou incomplète (manifeste absent).");
        }

        /** @var array{database: array{tables: array<string, int>, migrations: list<string>}, files: array{count: int, bytes: int}, artifacts: array<string, array{bytes: int, sha256: string}>} $manifest */
        $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        file_put_contents("{$work}/manifest.json", $raw);
        $cipher = self::cipher();

        foreach (self::ARTIFACTS as $name) {
            $artifact = "{$name}.enc";
            $expected = $manifest['artifacts'][$artifact] ?? throw new RuntimeException("Manifeste incomplet : {$artifact}.");
            $source = $disk->readStream("{$id}/{$artifact}") ?? throw new RuntimeException("Fichier manquant : {$artifact}.");
            $target = fopen("{$work}/{$artifact}", 'wb') ?: throw new RuntimeException('Écriture locale impossible.');
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);

            if (filesize("{$work}/{$artifact}") !== $expected['bytes'] || ! hash_equals($expected['sha256'], (string) hash_file('sha256', "{$work}/{$artifact}"))) {
                throw new RuntimeException("Empreinte incorrecte : {$artifact} a été modifié ou mal transféré.");
            }

            $cipher->decryptFile("{$work}/{$artifact}", "{$work}/{$name}");
        }

        return $manifest;
    }

    /**
     * @param  array{tables: array<string, int>, migrations: list<string>}  $expected
     * @param  array{tables: array<string, int>, migrations: list<string>}  $actual
     * @return list<string>
     */
    private static function differences(array $expected, array $actual): array
    {
        $differences = [];

        if ($expected['migrations'] !== $actual['migrations']) {
            $differences[] = 'migrations différentes';
        }

        foreach ($expected['tables'] + $actual['tables'] as $table => $unused) {
            $want = $expected['tables'][$table] ?? null;
            $got = $actual['tables'][$table] ?? null;

            if ($want !== $got) {
                $differences[] = "{$table} : ".($want ?? 'absente').' attendue(s), '.($got ?? 'absente').' restaurée(s)';
            }
        }

        return $differences;
    }

    /** @return array{count: int, bytes: int} */
    private static function zipFiles(string $root, string $target): array
    {
        $zip = new ZipArchive;

        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Création de l’archive des fichiers impossible.');
        }

        $count = 0;
        $bytes = 0;

        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->isLink()) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(rtrim($root, '/\\')) + 1));
                $zip->addFile($file->getPathname(), $relative);
                $count++;
                $bytes += (int) $file->getSize();
            }
        }

        // Une archive vide reste une archive valide : on y place un repère.
        if ($count === 0) {
            $zip->addFromString('.sgdc-empty', '');
            $count = 1;
        }

        if (! $zip->close()) {
            throw new RuntimeException('Écriture de l’archive des fichiers impossible.');
        }

        return ['count' => $count, 'bytes' => $bytes];
    }

    private function start(string $kind, ?string $backupId): BackupRun
    {
        return BackupRun::query()->create([
            'kind' => $kind,
            'status' => 'running',
            'backup_id' => $backupId,
            'started_at' => now(),
        ]);
    }

    private function fail(BackupRun $run, Throwable $e): BackupRun
    {
        $run->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 2000)])->save();
        // R179 : un échec de sauvegarde est une alerte.
        Log::critical("backup.{$run->kind}_failed", ['backup_id' => $run->backup_id, 'error' => $run->error]);

        return $run;
    }

    private static function cipher(): BackupCipher
    {
        return new BackupCipher((string) config('operations.backup.encryption_key'));
    }

    private static function disk(): Filesystem
    {
        return Storage::disk((string) config('operations.backup.disk'));
    }

    private static function dateOf(string $id): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Ymd-His', substr($id, 5), 'UTC') ?: CarbonImmutable::now('UTC');
    }

    private static function workDir(): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sgdc-backup-'.Str::lower(Str::random(16));

        if (! mkdir($dir, 0700, true)) {
            throw new RuntimeException('Dossier de travail impossible à créer.');
        }

        return $dir;
    }

    private static function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }
}
