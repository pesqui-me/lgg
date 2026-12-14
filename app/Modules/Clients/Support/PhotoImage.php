<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Exceptions\ClientRefused;
use GdImage;

/**
 * Ouvre une photo reçue (poste, fichier ou téléphone) et la réencode : seuls les pixels qu'on
 * redessine sont gardés, jamais les métadonnées (position GPS, appareil) ni un contenu caché.
 */
final class PhotoImage
{
    public const int MAX_BYTES = 8 * 1024 * 1024;

    /** En dessous, le visage serait flou sur la carte. */
    public const int MIN_SIDE = 160;

    /** Au-delà, l'image coûterait trop de mémoire à refaire (et ressemble à un piège). */
    private const int MAX_PIXELS = 40_000_000;

    /**
     * @return array{0: GdImage, 1: int, 2: int} l'image, sa largeur, sa hauteur
     */
    public static function open(string $contents): array
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw ClientRefused::because('photo_invalid');
        }
        $info = @getimagesizefromstring($contents);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ClientRefused::because('photo_invalid');
        }
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS) {
            throw ClientRefused::because('photo_invalid');
        }
        if (min($width, $height) < self::MIN_SIDE) {
            throw ClientRefused::because('photo_too_small');
        }
        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            throw ClientRefused::because('photo_invalid');
        }

        return [$image, $width, $height];
    }

    /** Redessine une zone de l'image sur un fond blanc de la taille voulue, puis l'encode en JPEG. */
    public static function jpeg(GdImage $source, int $srcX, int $srcY, int $srcW, int $srcH, int $width, int $height, int $quality): string
    {
        $out = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, $srcX, $srcY, $width, $height, $srcW, $srcH);
        imageinterlace($out, true);

        ob_start();
        imagejpeg($out, null, $quality);

        return (string) ob_get_clean();
    }

    /** Recadre au centre en carré de $size px et réencode en JPEG. */
    public static function square(string $contents, int $size, int $quality): string
    {
        [$source, $width, $height] = self::open($contents);
        $side = min($width, $height);

        return self::jpeg($source, intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, $size, $size, $quality);
    }
}
