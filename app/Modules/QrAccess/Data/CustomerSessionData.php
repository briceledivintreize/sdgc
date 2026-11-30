<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Data;

/** Session client active et vérifiée (R40 à R43). La table vient du serveur, jamais du navigateur. */
final readonly class CustomerSessionData
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $establishmentId,
        public string $tableId,
        public ?string $tableSessionId,
        public bool $isTest,
    ) {}
}
