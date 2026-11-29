<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Accounts;

use App\Support\Contact\PhoneNumber;

/**
 * Identifiant de connexion ou d'invitation : un e-mail OU un téléphone (règles R1, R2).
 */
final readonly class Identifier
{
    private function __construct(
        public ?string $email,
        public ?string $phone,
    ) {}

    public static function parse(string $raw): ?self
    {
        $raw = trim($raw);

        if (PhoneNumber::looksLikePhone($raw)) {
            $phone = PhoneNumber::normalize($raw);

            return $phone === null ? null : new self(null, $phone);
        }

        if (filter_var($raw, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return new self(mb_strtolower($raw), null);
    }

    public static function fromParts(?string $email, ?string $phone): ?self
    {
        if (is_string($email) && trim($email) !== '') {
            return self::parse($email);
        }

        if (is_string($phone) && trim($phone) !== '') {
            $normalized = PhoneNumber::normalize($phone);

            return $normalized === null ? null : new self(null, $normalized);
        }

        return null;
    }

    public function value(): string
    {
        return (string) ($this->email ?? $this->phone);
    }

    /** @return array{column: string, value: string} */
    public function lookup(): array
    {
        return $this->email !== null
            ? ['column' => 'email', 'value' => $this->email]
            : ['column' => 'phone', 'value' => (string) $this->phone];
    }
}
