<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\PhotoImage;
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
        [$source, $width, $height] = PhotoImage::open($contents);
        $side = min($width, $height);

        return PhotoImage::jpeg($source, intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, self::SIZE, self::SIZE, self::QUALITY);
    }
}
