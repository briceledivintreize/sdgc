<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Services\CatalogImages;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sert les images du catalogue (R63). Passer par l'application plutôt que par un
 * lien symbolique fonctionne sur disque local, sur S3 et derrière le conteneur web.
 * Le nom de fichier change à chaque nouvelle image : cache long et immuable.
 */
final class MediaController extends Controller
{
    public function __invoke(string $path): Response
    {
        $disk = CatalogImages::disk();

        if (! $disk->exists($path)) {
            throw new NotFoundHttpException;
        }

        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
