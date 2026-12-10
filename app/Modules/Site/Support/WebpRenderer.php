<?php

declare(strict_types=1);

namespace App\Modules\Site\Support;

use App\Modules\Site\Exceptions\ImageRefused;
use GdImage;

/**
 * Recadre et réduit une image avec GD (fourni avec PHP), puis l'encode en WebP.
 */
final class WebpRenderer
{
    private const int QUALITY = 80;

    public static function open(string $bytes): GdImage
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw ImageRefused::because('unreadable');
        }

        return self::orient($image, $bytes);
    }

    /**
     * Découpe au centre la plus grande zone aux proportions demandées.
     *
     * @param  array{int, int}  $ratio
     * @return array{int, int, int, int} x, y, largeur, hauteur
     */
    public static function centerCrop(int $width, int $height, array $ratio): array
    {
        [$rw, $rh] = $ratio;
        $cropW = $width;
        $cropH = intdiv($width * $rh, $rw);
        if ($cropH > $height) {
            $cropH = $height;
            $cropW = intdiv($height * $rw, $rh);
        }

        return [intdiv($width - $cropW, 2), intdiv($height - $cropH, 2), $cropW, $cropH];
    }

    /**
     * @param  array{int, int, int, int}  $crop
     */
    public static function resize(GdImage $source, array $crop, int $width, int $height): GdImage
    {
        $target = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, $crop[0], $crop[1], $width, $height, $crop[2], $crop[3]);
        imagealphablending($target, true);

        return $target;
    }

    /**
     * Pose une image (le logo) dans une zone, sans la déformer.
     *
     * @param  array{int, int, int, int}  $box  x, y, largeur max, hauteur max
     */
    public static function overlay(GdImage $target, GdImage $overlay, array $box): void
    {
        $ow = imagesx($overlay);
        $oh = imagesy($overlay);
        $scale = min($box[2] / $ow, $box[3] / $oh);
        $w = max(1, (int) round($ow * $scale));
        $h = max(1, (int) round($oh * $scale));
        imagealphablending($target, true);
        imagecopyresampled($target, $overlay, $box[0], $box[1] + intdiv($box[3] - $h, 2), 0, 0, $w, $h, $ow, $oh);
    }

    public static function encode(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /** Remet droite une photo de téléphone selon son orientation EXIF. */
    private static function orient(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
