<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

/** Poste de préparation (cahier §6.3 ; R55), tel que vu par les autres modules. */
final readonly class StationData
{
    public function __construct(
        public string $id,
        public string $name,
        public string $type,
        public bool $isDefault,
        public bool $isActive,
    ) {}

    /** @return array{id: string, name: string, type: string, is_default: bool, is_active: bool} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'is_default' => $this->isDefault,
            'is_active' => $this->isActive,
        ];
    }
}
