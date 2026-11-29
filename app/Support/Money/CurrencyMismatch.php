<?php

declare(strict_types=1);

namespace App\Support\Money;

use LogicException;

final class CurrencyMismatch extends LogicException
{
    public static function between(Currency $a, Currency $b): self
    {
        return new self("Opération impossible entre deux devises différentes ({$a->code} / {$b->code}).");
    }
}
