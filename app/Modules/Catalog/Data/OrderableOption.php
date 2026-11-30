<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

final readonly class OrderableOption
{
    /** @param array<string, string> $name */
    public function __construct(
        public string $id,
        public array $name,
        public int $priceDelta,
        public bool $available,
    ) {}
}
