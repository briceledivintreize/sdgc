<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Establishments\Contracts\EstablishmentDirectory;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Résout l'établissement de la route, vérifie que l'utilisateur y a accès et fixe
 * le contexte tenant (docs/05-roles-permissions.md §1, §5).
 *
 * Établissement inexistant OU inaccessible → 404 dans les deux cas : on ne révèle
 * jamais l'existence d'un établissement d'une autre organisation (scénario 11).
 */
final readonly class ResolveEstablishmentContext
{
    public function __construct(
        private EstablishmentDirectory $establishments,
        private Authorizer $authorizer,
        private TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $establishmentId = $request->route('establishment');
        $userId = $request->user()?->getAuthIdentifier();

        if (! is_string($establishmentId) || ! Str::isUuid($establishmentId) || ! is_string($userId)) {
            throw new NotFoundHttpException;
        }

        $establishment = $this->establishments->find($establishmentId);

        if ($establishment === null || ! $this->authorizer->hasAccess($userId, $establishmentId)) {
            throw new NotFoundHttpException;
        }

        $this->context->set($establishment->organizationId, $establishment->id);

        return $next($request);
    }
}
