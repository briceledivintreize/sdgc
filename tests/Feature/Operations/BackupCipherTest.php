<?php

declare(strict_types=1);

use App\Modules\Operations\Backup\BackupCipher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/*
| Chiffrement des sauvegardes — docs/14 R172 : authentifié bloc par bloc, fin marquée.
*/

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/sgdc-cipher-'.Str::random(8);
    mkdir($this->dir);
    $this->cipher = new BackupCipher(BackupCipher::generateKey());
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->dir);
});

function cipherRoundTrip(BackupCipher $cipher, string $dir, string $plain): string
{
    file_put_contents("{$dir}/plain", $plain);
    $cipher->encryptFile("{$dir}/plain", "{$dir}/enc");
    $cipher->decryptFile("{$dir}/enc", "{$dir}/out");

    return (string) file_get_contents("{$dir}/out");
}

it('restitue exactement le contenu, vide, d’un bloc ou de plusieurs', function (int $size): void {
    $plain = $size === 0 ? '' : random_bytes($size);

    expect(cipherRoundTrip($this->cipher, $this->dir, $plain))->toBe($plain);
})->with([0, 1, 1_048_576, 2_621_440]);

it('refuse un fichier altéré, tronqué, prolongé ou une autre clé', function (Closure $damage): void {
    file_put_contents("{$this->dir}/plain", random_bytes(1_500_000));
    $this->cipher->encryptFile("{$this->dir}/plain", "{$this->dir}/enc");
    $bytes = (string) file_get_contents("{$this->dir}/enc");
    [$bytes, $cipher] = $damage($bytes, $this->cipher);
    file_put_contents("{$this->dir}/enc", $bytes);

    expect(fn () => $cipher->decryptFile("{$this->dir}/enc", "{$this->dir}/out"))->toThrow(RuntimeException::class);
})->with([
    'un octet modifié' => function (string $b, BackupCipher $c): array {
        $b[100] = chr(ord($b[100]) ^ 1);

        return [$b, $c];
    },
    'dernier bloc retiré' => fn (string $b, BackupCipher $c): array => [substr($b, 0, 1_048_576 + 100), $c],
    'données ajoutées' => fn (string $b, BackupCipher $c): array => [$b.'xx', $c],
    'autre clé' => fn (string $b, BackupCipher $c): array => [$b, new BackupCipher(BackupCipher::generateKey())],
    'pas une sauvegarde' => fn (string $b, BackupCipher $c): array => ['PGDMP'.$b, $c],
]);

it('n’accepte qu’une clé de 32 octets en base64', function (): void {
    expect(BackupCipher::isValidKey(BackupCipher::generateKey()))->toBeTrue()
        ->and(BackupCipher::isValidKey(base64_encode('trop-courte')))->toBeFalse()
        ->and(BackupCipher::isValidKey('pas du base64 !'))->toBeFalse()
        ->and(BackupCipher::isValidKey(null))->toBeFalse()
        ->and(fn () => new BackupCipher(''))->toThrow(RuntimeException::class);
});
