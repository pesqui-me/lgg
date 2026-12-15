<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Exceptions\StockRefused;

/**
 * Refait la photo d'un produit : le produit entier, centré sur un carré blanc (rien n'est coupé),
 * en JPEG sans métadonnées. Seuls les pixels redessinés sont gardés.
 */
final class ProductPhoto
{
    public const int MAX_BYTES = 8 * 1024 * 1024;

    public const int SIZE = 480;

    private const int MIN_SIDE = 120;

    private const int MAX_PIXELS = 40_000_000;

    public static function square(string $contents): string
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw StockRefused::because('photo_invalid', 'photo');
        }
        $info = @getimagesizefromstring($contents);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw StockRefused::because('photo_invalid', 'photo');
        }
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS || min($width, $height) < self::MIN_SIDE) {
            throw StockRefused::because('photo_invalid', 'photo');
        }
        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw StockRefused::because('photo_invalid', 'photo');
        }

        // Le côté le plus long tient dans le carré, avec une petite marge.
        $inner = (int) round(self::SIZE * 0.92);
        $scale = $inner / max($width, $height);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, intdiv(self::SIZE - $w, 2), intdiv(self::SIZE - $h, 2), 0, 0, $w, $h, $width, $height);
        imageinterlace($out, true);

        ob_start();
        imagejpeg($out, null, 84);

        return (string) ob_get_clean();
    }
}
