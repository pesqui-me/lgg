<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Exceptions\ClientRefused;

/**
 * Prépare le fichier d'une pièce jointe. Une photo est refaite (au plus 2 000 px de côté, JPEG,
 * sans métadonnées) : seule l'image redessinée est gardée. Un PDF est gardé tel quel, et ne sera
 * servi qu'à l'équipe connectée, dans un bac à sable.
 */
final class DocumentFile
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** Assez pour lire une carte ou une page A4 photographiée, assez léger pour une connexion faible. */
    public const int MAX_SIDE = 2000;

    /** En dessous, le texte d'une carte n'est plus lisible. */
    public const int MIN_SIDE = 300;

    public const int QUALITY = 85;

    private const int MAX_PIXELS = 40_000_000;

    /**
     * @return array{bytes: string, mime: string, extension: string}
     */
    public static function prepare(string $contents): array
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw ClientRefused::because('document_invalid');
        }
        if (str_starts_with($contents, '%PDF-')) {
            return ['bytes' => $contents, 'mime' => 'application/pdf', 'extension' => 'pdf'];
        }

        $info = @getimagesizefromstring($contents);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ClientRefused::because('document_invalid');
        }
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS) {
            throw ClientRefused::because('document_invalid');
        }
        if (max($width, $height) < self::MIN_SIDE) {
            throw ClientRefused::because('document_too_small');
        }
        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            throw ClientRefused::because('document_invalid');
        }
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $outW = max(1, (int) round($width * $scale));
        $outH = max(1, (int) round($height * $scale));

        return [
            'bytes' => PhotoImage::jpeg($image, 0, 0, $width, $height, $outW, $outH, self::QUALITY),
            'mime' => 'image/jpeg',
            'extension' => 'jpg',
        ];
    }
}
