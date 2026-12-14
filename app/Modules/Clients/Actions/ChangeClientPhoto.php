<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pose la photo d'un client. L'image est refaite ici (carré de 400 px, JPEG, sans métadonnées),
 * puis rangée sur le disque privé sous un nom imprévisible : elle ne se voit qu'à travers
 * l'application, par l'équipe. L'ancienne photo est effacée.
 */
final readonly class ChangeClientPhoto
{
    public const string DISK = 'local';

    public const int SIZE = 400;

    public const int MAX_BYTES = 8 * 1024 * 1024;

    /** En dessous, le visage serait flou sur la carte. */
    public const int MIN_SIDE = 160;

    /** Au-delà, l'image coûterait trop de mémoire à refaire (et ressemble à un piège). */
    private const int MAX_PIXELS = 40_000_000;

    private const int QUALITY = 82;

    public function handle(Person $person, string $contents): Person
    {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        $jpeg = $this->square($contents);

        $path = 'clients/photos/'.$person->public_id.'/'.Str::random(40).'.jpg';
        Storage::disk(self::DISK)->put($path, $jpeg);

        $old = $person->photo_path;
        $person->forceFill(['photo_path' => $path, 'photo_at' => CarbonImmutable::now()])->save();
        if ($old !== null && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        return $person;
    }

    /** Recadre au centre en carré et réencode : seul ce qu'on a dessiné est gardé. */
    private function square(string $contents): string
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
        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw ClientRefused::because('photo_invalid');
        }

        $side = min($width, $height);
        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);
        imageinterlace($out, true);

        ob_start();
        imagejpeg($out, null, self::QUALITY);

        return (string) ob_get_clean();
    }
}
