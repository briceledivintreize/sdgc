<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Jeton secret à usage public (invitation, puis QR Code et suivi de commande).
 * 32 octets aléatoires encodés en base64url ; seul le hash SHA-256 est stocké,
 * ce qui permet une recherche directe sans conserver le secret (règle R13).
 */
final readonly class SecretToken
{
    private function __construct(
        public string $plain,
        public string $hash,
    ) {}

    public static function generate(): self
    {
        $plain = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return new self($plain, self::hash($plain));
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function isWellFormed(string $plain): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $plain) === 1;
    }
}
