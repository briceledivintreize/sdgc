<?php

declare(strict_types=1);

use App\Modules\Operations\Backup\BackupCipher;
use App\Modules\Operations\Backup\BackupManager;
use App\Modules\Operations\Models\BackupRun;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| Sauvegardes et restauration testée — cahier §23.3 ; docs/14-preproduction.md R172 à R177.
| Exige pg_dump et pg_restore 18 (BACKUP_PG_BIN_DIR) et la base sgdc_restore_check.
*/

beforeEach(function (): void {
    $this->files = sys_get_temp_dir().'/sgdc-files-'.Str::random(8);
    mkdir($this->files.'/private/catalog', 0700, true);
    file_put_contents($this->files.'/private/catalog/plat.webp', random_bytes(2048));
    file_put_contents($this->files.'/private/note.txt', 'fichier de test');

    config([
        'operations.backup.encryption_key' => BackupCipher::generateKey(),
        'operations.backup.disk' => 'backups-local',
        'operations.backup.files_root' => $this->files,
        'operations.backup.verify_database' => 'sgdc_restore_check',
    ]);
    Storage::fake('backups-local');
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->files);
});

/** Tables de la base de contrôle, lues par une connexion dédiée. */
function restoreCheckTables(): int
{
    config(['database.connections.restore_probe' => [...config('database.connections.pgsql'), 'database' => 'sgdc_restore_check']]);
    $count = (int) DB::connection('restore_probe')->scalar("select count(*) from pg_tables where schemaname = 'public'");
    DB::purge('restore_probe');

    return $count;
}

it('sauvegarde base et fichiers chiffrés, puis les restaure à l’identique (R172, R175)', function (): void {
    $this->artisan('sgdc:backup:run')->assertSuccessful();

    $backup = BackupRun::query()->where('kind', 'backup')->sole();
    $disk = Storage::disk('backups-local');
    $manifest = json_decode((string) $disk->get("{$backup->backup_id}/manifest.json"), true);

    // Manifeste : migrations et tables de l'instantané, fichiers, empreintes. Aucune donnée personnelle.
    expect($backup->status)->toBe('succeeded')
        ->and($manifest['database']['migrations'])->toBe(DB::table('migrations')->orderBy('id')->pluck('migration')->all())
        ->and($manifest['database']['tables'])->toHaveKeys(['establishments', 'orders', 'payments', 'stock_items', 'backup_runs'])
        ->and($manifest['database']['tables']['permissions'])->toBeGreaterThan(0)
        ->and($manifest['files'])->toBe(['count' => 2, 'bytes' => 2048 + 15])
        ->and(array_keys($manifest['artifacts']))->toBe(['database.dump.enc', 'files.zip.enc']);

    // Chiffré : ni l'en-tête de pg_dump ni le contenu des fichiers n'apparaissent.
    $encrypted = (string) $disk->get("{$backup->backup_id}/database.dump.enc");
    expect(str_starts_with($encrypted, "SGDCBK1\n"))->toBeTrue()
        ->and($encrypted)->not->toContain('PGDMP')
        ->and((string) $disk->get("{$backup->backup_id}/files.zip.enc"))->not->toContain('fichier de test')
        ->and(hash('sha256', $encrypted))->toBe($manifest['artifacts']['database.dump.enc']['sha256']);

    // Restauration de contrôle : chaque table au même nombre de lignes ; la base de contrôle est vidée après.
    $this->artisan('sgdc:backup:verify')->assertSuccessful();
    $verify = BackupRun::query()->where('kind', 'verify')->sole();
    expect($verify->status)->toBe('succeeded')
        ->and($verify->backup_id)->toBe($backup->backup_id)
        ->and($verify->details['tables'])->toBe(count($manifest['database']['tables']))
        ->and($verify->details['rows'])->toBe(array_sum($manifest['database']['tables']))
        ->and($verify->details['files'])->toBe(2)
        ->and(restoreCheckTables())->toBe(0);
});

it('refuse une sauvegarde altérée et le signale en alerte (R175, R176)', function (): void {
    $this->artisan('sgdc:backup:run')->assertSuccessful();
    $id = BackupRun::query()->value('backup_id');
    $disk = Storage::disk('backups-local');
    $bytes = (string) $disk->get("{$id}/database.dump.enc");
    $bytes[200] = $bytes[200] === 'A' ? 'B' : 'A';
    $disk->put("{$id}/database.dump.enc", $bytes);
    Log::spy();

    $this->artisan('sgdc:backup:verify')->assertFailed();

    $run = BackupRun::query()->where('kind', 'verify')->sole();
    expect($run->status)->toBe('failed')->and($run->error)->toContain('Empreinte incorrecte');
    Log::shouldHaveReceived('critical')->withArgs(fn (string $message): bool => $message === 'backup.verify_failed')->once();
});

it('refuse une clé incorrecte, même si les empreintes concordent (R172)', function (): void {
    $this->artisan('sgdc:backup:run')->assertSuccessful();
    config(['operations.backup.encryption_key' => BackupCipher::generateKey()]);

    $this->artisan('sgdc:backup:verify')->assertFailed();

    expect(BackupRun::query()->where('kind', 'verify')->value('error'))->toContain('authentification refusée');
});

it('ne restaure jamais dans la base de l’application (R175)', function (): void {
    $this->artisan('sgdc:backup:run')->assertSuccessful();
    config(['operations.backup.verify_database' => config('database.connections.pgsql.database')]);

    $this->artisan('sgdc:backup:verify')->assertFailed();

    expect(BackupRun::query()->where('kind', 'verify')->value('error'))->toContain('distincte de la base');
});

it('échoue proprement sans clé, sans rien écrire (R172)', function (): void {
    config(['operations.backup.encryption_key' => null]);

    $this->artisan('sgdc:backup:run')->assertFailed();

    expect(BackupRun::query()->value('status'))->toBe('failed')
        ->and(Storage::disk('backups-local')->allFiles())->toBe([]);
});

it('récupère et déchiffre une sauvegarde pour une restauration manuelle (R177)', function (): void {
    $this->artisan('sgdc:backup:run')->assertSuccessful();
    $id = BackupRun::query()->value('backup_id');
    $target = sys_get_temp_dir().'/sgdc-fetch-'.Str::random(8);

    $this->artisan('sgdc:backup:fetch', ['backup' => $id, 'target' => $target])->assertSuccessful();

    expect(collect(scandir($target))->diff(['.', '..'])->sort()->values()->all())->toBe(['database.dump', 'files.zip', 'manifest.json'])
        ->and(file_get_contents($target.'/database.dump', length: 5))->toBe('PGDMP');
    (new Filesystem)->deleteDirectory($target);
});

it('applique la rétention en gardant les plus récentes et la dernière vérifiée (R174)', function (): void {
    config(['operations.backup.retention_days' => 14, 'operations.backup.keep_latest' => 3]);
    $disk = Storage::disk('backups-local');
    $id = fn (int $days): string => 'sgdc-'.now('UTC')->subDays($days)->format('Ymd-His');
    $run = fn (int $days, string $kind, string $status) => BackupRun::query()->create([
        'kind' => $kind, 'status' => $status, 'backup_id' => $id($days), 'started_at' => now()->subDays($days),
    ]);

    foreach ([40, 35, 30, 25, 20, 16, 2] as $days) {
        $disk->put($id($days).'/manifest.json', '{}');
    }

    foreach ([30, 25, 20, 16, 2] as $days) {
        $run($days, 'backup', 'succeeded');
    }
    $run(35, 'backup', 'failed');
    $run(40, 'backup', 'succeeded');
    $run(40, 'verify', 'succeeded');

    $deleted = app(BackupManager::class)->prune();

    expect($deleted)->toEqualCanonicalizing([$id(35), $id(30), $id(25)])
        ->and(app(BackupManager::class)->ids())->toBe([$id(2), $id(16), $id(20), $id(40)]);
});
