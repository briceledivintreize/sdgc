<?php

declare(strict_types=1);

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
    ->withMiddleware(function (Middleware $middleware): void {
        // Limiteur « api » défini dans AppServiceProvider (cahier §15.1 : rate limiting).
        $middleware->throttleApi();
        // Authentification du personnel par cookie de session + CSRF (Sanctum SPA).
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toute erreur de l'API est rendue en application/problem+json (RFC 9457).
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ProblemDetails::fromThrowable($e, (bool) config('app.debug'))->toResponse();
        });
    })->create();
