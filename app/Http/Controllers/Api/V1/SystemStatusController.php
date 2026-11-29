<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * État du service, consulté par les interfaces pour afficher l'indicateur de
 * connexion (cahier §7.4 et §11.1 : « état de connexion Cloud / local »).
 *
 * N'expose aucune information sensible : rôle du nœud, heure serveur, version d'API.
 */
final class SystemStatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            report($e);

            return ProblemDetails::fromThrowable(new HttpException(503))->toResponse();
        }

        return new JsonResponse([
            'status' => 'ok',
            'api_version' => 'v1',
            'node_role' => config('platform.node.role'),
            'server_time' => now('UTC')->toIso8601ZuluString('millisecond'),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
