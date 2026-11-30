<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

final readonly class OrderableOptionGroup
{
    /**
     * @param  array<string, string>  $name
     * @param  list<OrderableOption>  $options
     */
    public function __construct(
        public string $id,
        public array $name,
        public string $selectionType,
        public bool $isRequired,
        public int $minSelections,
        public int $maxSelections,
        public array $options,
    ) {}
}
