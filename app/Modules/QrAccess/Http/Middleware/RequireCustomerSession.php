<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Http\Middleware;

use App\Modules\QrAccess\Contracts\CustomerSessions;
use App\Support\Errors\BusinessRuleViolation;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Parcours client après le scan (menu, commande) : exige une session client
 * valide, puis fixe le contexte tenant sur SON établissement (R66, R71).
 * Le client n'indique jamais son établissement ni sa table : tout vient du cookie.
 */
final readonly class RequireCustomerSession
{
    public function __construct(
        private CustomerSessions $sessions,
        private TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie(CustomerSessions::COOKIE);
        $session = $this->sessions->resolve(is_string($token) ? $token : null);

        if ($session === null) {
            throw new BusinessRuleViolation(
                'customer_session_required',
                'Votre session a expiré. Scannez de nouveau le QR Code de votre table.',
                401,
            );
        }

        $this->context->set($session->organizationId, $session->establishmentId);
        $request->attributes->set(CustomerSessions::REQUEST_ATTRIBUTE, $session);

        return $next($request);
    }
}
