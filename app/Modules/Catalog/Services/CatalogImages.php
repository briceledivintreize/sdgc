<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Jobs\ProcessCatalogImage;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Images du catalogue (R62, R63). Le fichier reçu est mis de côté, puis traité par
 * la file de tâches ; l'image n'apparaît qu'une fois prête.
 * Chemin de base : catalog/{établissement}/{type}-{id}-{aléa} ; fichiers « -1200.webp » et « -400.webp ».
 */
final class CatalogImages
{
    public const SIZES = [1200, 400];

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('platform.media_disk', 'local'));
    }

    public function queue(Product|Category $owner, UploadedFile $file): void
    {
        $tmp = 'uploads/tmp/'.Str::uuid7()->toString();
        self::disk()->put($tmp, (string) file_get_contents((string) $file->getRealPath()));

        $owner->forceFill(['image_status' => 'processing'])->save();

        ProcessCatalogImage::dispatch(
            $owner instanceof Product ? 'product' : 'category',
            $owner->id,
            $owner->organization_id,
            $owner->establishment_id,
            $tmp,
        )->afterCommit();
    }

    public function remove(Product|Category $owner): void
    {
        $this->deleteFiles($owner->image_path);
        $owner->forceFill(['image_path' => null, 'image_status' => 'none'])->save();
    }

    public function deleteFiles(?string $basePath): void
    {
        if ($basePath === null) {
            return;
        }

        foreach (self::SIZES as $size) {
            self::disk()->delete("{$basePath}-{$size}.webp");
        }
    }

    /** @return array{large: string, small: string}|null */
    public static function urls(?string $basePath, string $status): ?array
    {
        if ($basePath === null || $status !== 'ready') {
            return null;
        }

        return [
            'large' => url("/media/{$basePath}-1200.webp"),
            'small' => url("/media/{$basePath}-400.webp"),
        ];
    }
}
