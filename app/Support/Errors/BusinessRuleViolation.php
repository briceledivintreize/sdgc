<?php

declare(strict_types=1);

namespace App\Support\Errors;

use RuntimeException;
use Throwable;

/**
 * Violation d'une règle métier (ex. « produit indisponible », « table hors service »).
 *
 * Le code est STABLE et documenté : le frontend s'appuie dessus, jamais sur le message.
 * Rendue en application/problem+json (RFC 9457) par App\Support\Http\ProblemDetails.
 */
class BusinessRuleViolation extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context  données complémentaires sûres à exposer au client
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
