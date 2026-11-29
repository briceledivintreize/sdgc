<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

use App\Modules\Tenancy\Contracts\MemberStatus;
use DateTimeImmutable;

final readonly class MemberData
{
    public function __construct(
        public string $userId,
        public string $establishmentId,
        public MemberStatus $status,
        public DateTimeImmutable $joinedAt,
    ) {}
}
