<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\ImageResizer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;
use Throwable;

/** Réencode une image du catalogue en WebP 1200 px et 400 px (R62), hors requête (§18). */
final class ProcessCatalogImage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly string $kind,
        public readonly string $ownerId,
        public readonly string $organizationId,
        public readonly string $establishmentId,
        public readonly string $tmpPath,
    ) {}

    public function handle(TenantContext $context, ImageResizer $resizer, CatalogImages $images): void
    {
        // Une tâche de file n'a pas de requête : on fixe explicitement le contexte tenant.
        $context->set($this->organizationId, $this->establishmentId);
        $disk = CatalogImages::disk();

        $owner = $this->kind === 'product'
            ? Product::query()->find($this->ownerId)
            : Category::query()->find($this->ownerId);

        try {
            if ($owner === null) {
                return;
            }

            $bytes = (string) $disk->get($this->tmpPath);
            $base = "catalog/{$this->establishmentId}/{$this->kind}-{$this->ownerId}-".Str::lower(Str::random(8));

            foreach (CatalogImages::SIZES as $size) {
                $disk->put("{$base}-{$size}.webp", $resizer->toWebp($bytes, $size));
            }

            $previous = $owner->image_path;
            $owner->forceFill(['image_path' => $base, 'image_status' => 'ready'])->save();
            $images->deleteFiles($previous);
        } catch (Throwable $e) {
            $owner->forceFill(['image_status' => 'failed'])->save();
            report($e);
        } finally {
            $disk->delete($this->tmpPath);
        }
    }
}
