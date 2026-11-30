<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use GdImage;
use RuntimeException;

/**
 * Réencodage des images en WebP (R62), avec GD : redimensionnement, respect de
 * l'orientation EXIF des photos de téléphone, et SUPPRESSION de toutes les
 * métadonnées (EXIF, coordonnées GPS) par le réencodage lui-même.
 */
final class ImageResizer
{
    public const MIN_SIDE = 200;

    public function toWebp(string $bytes, int $maxSide, int $quality = 80): string
    {
        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw new RuntimeException('Image illisible.');
        }

        $image = self::applyExifOrientation($image, $bytes);
        $width = imagesx($image);
        $height = imagesy($image);

        if (min($width, $height) < self::MIN_SIDE) {
            throw new RuntimeException('Image trop petite.');
        }

        if (max($width, $height) > $maxSide) {
            $scale = $maxSide / max($width, $height);
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);

            if (! $resized instanceof GdImage) {
                throw new RuntimeException('Redimensionnement impossible.');
            }

            $image = $resized;
        }

        // Conserve la transparence des PNG/WebP.
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagewebp($image, null, $quality);
        $webp = (string) ob_get_clean();

        if (! $ok || $webp === '') {
            throw new RuntimeException('Encodage WebP impossible.');
        }

        return $webp;
    }

    private static function applyExifOrientation(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
