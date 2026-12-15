<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Exceptions\SaleRefused;

/**
 * Refait la photo du justificatif d'une sortie de caisse (reçu du taxi-moto, ticket de la
 * boutique) : lisible, au plus 1 600 px de côté, en JPEG sans métadonnées.
 */
final class OutReceiptPhoto
{
    public const int MAX_BYTES = 12 * 1024 * 1024;

    public const int MAX_SIDE = 1600;

    private const int MIN_SIDE = 200;

    private const int MAX_PIXELS = 40_000_000;

    public static function jpeg(string $contents): string
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw SaleRefused::because('drawer_photo_invalid');
        }
        $info = @getimagesizefromstring($contents);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw SaleRefused::because('drawer_photo_invalid');
        }
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS || min($width, $height) < self::MIN_SIDE) {
            throw SaleRefused::because('drawer_photo_invalid');
        }
        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw SaleRefused::because('drawer_photo_invalid');
        }

        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagecopyresampled($out, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        imageinterlace($out, true);

        ob_start();
        imagejpeg($out, null, 82);

        return (string) ob_get_clean();
    }
}
