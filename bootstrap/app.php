<?php

declare(strict_types=1);

use App\Support\Errors\BusinessRuleViolation;
use App\Support\Http\ProblemDetails;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Autorisation des canaux temps réel du personnel (R99) : session Sanctum + CSRF.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api/v1', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Limiteur « api » défini dans AppServiceProvider (cahier §15.1 : rate limiting).
        $middleware->throttleApi();
        // Authentification du personnel par cookie de session + CSRF (Sanctum SPA).
        $middleware->statefulApi();
        // Cookie de session client : sa valeur est un secret aléatoire dont seul le hash est
        // stocké (R40). Il n'est pas chiffré, pour un comportement identique quelle que soit la requête.
        $middleware->encryptCookies(except: ['sgdc_customer_session']);
        // Visiteur non connecté sur une page web : page de connexion de l'espace pro.
        // (Sur l'API, la réponse reste un 401 problem+json.)
        $middleware->redirectGuestsTo('/pro/connexion');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Un refus métier (QR invalide, droit insuffisant…) est une réponse attendue,
        // pas un incident : il n'encombre pas le journal d'erreurs.
        $exceptions->dontReport([BusinessRuleViolation::class]);

        // Toute erreur de l'API est rendue en application/problem+json (RFC 9457).
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ProblemDetails::fromThrowable($e, (bool) config('app.debug'))->toResponse();
        });
    })->create();
