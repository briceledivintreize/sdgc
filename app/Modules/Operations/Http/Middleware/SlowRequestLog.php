<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * R180 : journalise les requêtes lentes. Jamais l'URL brute (jetons de QR ou de suivi),
 * ni le corps, ni l'adresse IP : seulement la route nommée, son modèle, le statut et la durée.
 */
final class SlowRequestLog
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        /** @var Response $response */
        $response = $next($request);
        $ms = intdiv(hrtime(true) - $start, 1_000_000);

        if ($ms >= (int) config('operations.slow_request_ms', 1000)) {
            $route = $request->route();

            Log::warning('slow_request', [
                'method' => $request->getMethod(),
                'route' => is_object($route) ? ($route->getName() ?? $route->uri()) : 'unmatched',
                'status' => $response->getStatusCode(),
                'duration_ms' => $ms,
            ]);
        }

        return $response;
    }
}
