<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Middleware;

use App\Support\Realtime\Realtime;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * R181 : en-têtes de sécurité sur toutes les réponses de l'application (cahier §17 :
 * XSS et attaques courantes). Aucune ressource externe, aucun script en ligne.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->remove('X-Powered-By');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Serveur de développement Vite : ses scripts viennent d'une autre origine.
        if (! Vite::isRunningHot()) {
            $headers->set('Content-Security-Policy', self::policy());
        }

        return $response;
    }

    public static function policy(): string
    {
        $connect = ["'self'"];
        $realtime = Realtime::clientConfig();

        if ($realtime !== null) {
            $ws = $realtime['scheme'] === 'https' ? 'wss' : 'ws';
            $connect[] = "{$ws}://{$realtime['host']}:{$realtime['port']}";
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            // Vue pose certains styles par attribut : autorisés, sans feuille externe.
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            'connect-src '.implode(' ', $connect),
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
