<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * Périmètre d'un effacement sur demande (docs/15 R197) : commandes d'un même client et
 * sessions client qui les ont passées, toutes dans l'établissement du contexte.
 */
final readonly class ErasureScope
{
    /**
     * @param  list<string>  $orderIds
     * @param  list<string>  $customerSessionIds
     */
    public function __construct(
        public array $orderIds,
        public array $customerSessionIds,
    ) {}
}
