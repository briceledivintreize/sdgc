<?php

declare(strict_types=1);

namespace App\Modules\Operations\Backup;

use RuntimeException;

/**
 * Chiffrement des sauvegardes (R172) : flux XChaCha20-Poly1305 de libsodium, par blocs
 * d'1 Mio. Chaque bloc est authentifié ; le dernier porte une marque de fin, si bien
 * qu'un fichier modifié, tronqué ou prolongé est refusé au déchiffrement.
 *
 * Format : « SGDCBK1\n » + en-tête du flux + blocs (longueur sur 4 octets + bloc chiffré).
 */
final readonly class BackupCipher
{
    private const MAGIC = "SGDCBK1\n";

    private const CHUNK = 1_048_576;

    private string $key;

    public function __construct(string $base64Key)
    {
        $key = base64_decode($base64Key, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY doit être une clé de 32 octets encodée en base64 (php artisan sgdc:backup:key).');
        }

        $this->key = $key;
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public static function isValidKey(?string $base64Key): bool
    {
        $key = is_string($base64Key) ? base64_decode($base64Key, true) : false;

        return $key !== false && strlen($key) === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES;
    }

    public function encryptFile(string $source, string $target): void
    {
        $in = self::open($source, 'rb');
        $out = self::open($target, 'wb');

        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key);
            fwrite($out, self::MAGIC.$header);
            $chunk = (string) fread($in, self::CHUNK);

            // Lecture d'un bloc d'avance : le dernier bloc (éventuellement vide) reçoit la marque de fin.
            while (true) {
                $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
                $final = $next === '' && feof($in);
                $cipher = sodium_crypto_secretstream_xchacha20poly1305_push(
                    $state,
                    $chunk,
                    '',
                    $final ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE,
                );
                fwrite($out, pack('N', strlen($cipher)).$cipher);

                if ($final) {
                    break;
                }

                $chunk = $next;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decryptFile(string $source, string $target): void
    {
        $in = self::open($source, 'rb');
        $out = self::open($target, 'wb');

        try {
            if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Fichier de sauvegarde non reconnu.');
            }

            $header = (string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new RuntimeException('Sauvegarde tronquée.');
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->key);
            $finished = false;

            while (! $finished) {
                $length = fread($in, 4);

                if ($length === false || strlen($length) !== 4) {
                    throw new RuntimeException('Sauvegarde tronquée : marque de fin absente.');
                }

                $size = unpack('N', $length)[1] ?? 0;

                if (! is_int($size) || $size <= 0 || $size > self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
                    throw new RuntimeException('Sauvegarde corrompue.');
                }

                $cipher = (string) fread($in, $size);
                $result = strlen($cipher) === $size ? sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher) : false;

                if ($result === false) {
                    throw new RuntimeException('Sauvegarde altérée ou clé incorrecte : authentification refusée.');
                }

                [$plain, $tag] = $result;
                fwrite($out, $plain);
                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }

            if (fread($in, 1) !== '') {
                throw new RuntimeException('Sauvegarde corrompue : données après la marque de fin.');
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** @return resource */
    private static function open(string $path, string $mode)
    {
        $handle = fopen($path, $mode);

        if ($handle === false) {
            throw new RuntimeException("Fichier inaccessible : {$path}");
        }

        return $handle;
    }
}
