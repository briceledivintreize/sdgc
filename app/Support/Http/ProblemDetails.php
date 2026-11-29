<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Réponses d'erreur cohérentes au format RFC 9457 (application/problem+json), cahier §15.1.
 *
 * Champs : type (URN stable), title, status, detail, code (code métier stable),
 * plus « errors » pour la validation et « context » pour les règles métier.
 */
final readonly class ProblemDetails
{
    public const MEDIA_TYPE = 'application/problem+json';

    /**
     * @param  array<string, mixed>  $extensions
     * @param  array<string, string>  $headers
     */
    private function __construct(
        public int $status,
        public string $code,
        public string $title,
        public ?string $detail = null,
        public array $extensions = [],
        public array $headers = [],
    ) {}

    public static function fromThrowable(Throwable $e, bool $debug = false): self
    {
        $problem = match (true) {
            $e instanceof ValidationException => new self(
                422, 'validation_failed', 'Données invalides',
                'Certaines informations envoyées ne sont pas valides.',
                ['errors' => $e->errors()],
            ),
            $e instanceof BusinessRuleViolation => new self(
                $e->status, $e->errorCode, 'Règle métier non respectée', $e->getMessage(),
                $e->context === [] ? [] : ['context' => $e->context],
            ),
            $e instanceof AuthenticationException => new self(
                401, 'unauthenticated', 'Authentification requise', 'Veuillez vous connecter.',
            ),
            $e instanceof AuthorizationException => new self(
                403, 'forbidden', 'Accès refusé', 'Vous n’avez pas la permission d’effectuer cette action.',
            ),
            $e instanceof ModelNotFoundException => new self(
                404, 'not_found', 'Ressource introuvable', 'La ressource demandée n’existe pas.',
            ),
            $e instanceof HttpExceptionInterface => self::fromHttpStatus($e->getStatusCode(), $e->getHeaders()),
            default => new self(
                500, 'server_error', 'Erreur interne', 'Une erreur inattendue est survenue. Veuillez réessayer.',
            ),
        };

        if ($debug && $problem->status >= 500) {
            return new self($problem->status, $problem->code, $problem->title, $problem->detail, [
                ...$problem->extensions,
                'debug' => ['exception' => $e::class, 'message' => $e->getMessage()],
            ], $problem->headers);
        }

        return $problem;
    }

    /** @param  array<string, string>  $headers */
    private static function fromHttpStatus(int $status, array $headers): self
    {
        [$code, $title, $detail] = match ($status) {
            401 => ['unauthenticated', 'Authentification requise', 'Veuillez vous connecter.'],
            403 => ['forbidden', 'Accès refusé', 'Vous n’avez pas la permission d’effectuer cette action.'],
            404 => ['not_found', 'Ressource introuvable', 'La ressource demandée n’existe pas.'],
            405 => ['method_not_allowed', 'Méthode non autorisée', null],
            409 => ['conflict', 'Conflit', 'La ressource a été modifiée entre-temps. Rechargez et réessayez.'],
            419 => ['session_expired', 'Session expirée', 'Votre session a expiré. Rechargez la page.'],
            429 => ['too_many_requests', 'Trop de requêtes', 'Veuillez patienter avant de réessayer.'],
            503 => ['service_unavailable', 'Service indisponible', 'Le service est momentanément indisponible.'],
            default => $status >= 500
                ? ['server_error', 'Erreur interne', 'Une erreur inattendue est survenue. Veuillez réessayer.']
                : ['http_error', 'Requête refusée', null],
        };

        return new self($status, $code, $title, $detail, [], $headers);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'type' => 'urn:sgdc:problem:'.$this->code,
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
            'code' => $this->code,
            ...$this->extensions,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function toResponse(): JsonResponse
    {
        return new JsonResponse(
            $this->toArray(),
            $this->status,
            ['Content-Type' => self::MEDIA_TYPE, ...$this->headers],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
