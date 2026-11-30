<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Services;

/** Auteur d'un changement sur une commande (R81, R108). */
final readonly class Actor
{
    private function __construct(
        public string $type,
        public ?string $userId,
    ) {}

    public static function staff(string $userId): self
    {
        return new self('staff', $userId);
    }

    public static function system(): self
    {
        return new self('system', null);
    }
}
