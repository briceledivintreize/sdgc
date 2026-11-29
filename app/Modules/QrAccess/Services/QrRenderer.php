<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Rendu des QR Codes (R38) : correction d'erreur niveau Q (25 %), qui reste lisible
 * malgré taches et usure du support imprimé ; marge de silence standard.
 */
final class QrRenderer
{
    public function url(string $plainToken): string
    {
        return rtrim((string) config('platform.qr_public_base_url'), '/').'/'.$plainToken;
    }

    public function svg(string $data): string
    {
        return (string) (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::Q,
            'outputBase64' => false,
            'svgAddXmlHeader' => true,
            'addQuietzone' => true,
        ])))->render($data);
    }

    public function png(string $data, int $scale = 10): string
    {
        return (string) (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::Q,
            'outputBase64' => false,
            'scale' => $scale,
            'addQuietzone' => true,
        ])))->render($data);
    }
}
