<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Operations\Health\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * État détaillé pour la supervision externe (docs/14 R178). Sans jeton valide : 404,
 * comme si la route n'existait pas.
 */
final class HealthController extends Controller
{
    public function __invoke(Request $request, HealthCheck $health): JsonResponse
    {
        $expected = config('operations.health.token');
        $given = $request->bearerToken();

        if (! is_string($expected) || $expected === '' || ! is_string($given) || ! hash_equals($expected, $given)) {
            throw new NotFoundHttpException;
        }

        $result = $health->run();

        return new JsonResponse($result, $result['status'] === 'ok' ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
