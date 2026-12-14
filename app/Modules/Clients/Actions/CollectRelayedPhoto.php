<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\RelayState;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PhotoRelay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Le poste récupère la photo arrivée du téléphone. Elle ne sert qu'une fois : le fichier
 * temporaire est effacé aussitôt, la photo définitive passera par ChangeClientPhoto.
 */
final readonly class CollectRelayedPhoto
{
    public function handle(PhotoRelay $relay): string
    {
        return DB::transaction(function () use ($relay): string {
            $relay = PhotoRelay::query()->lockForUpdate()->findOrFail($relay->id);
            $disk = Storage::disk(ChangeClientPhoto::DISK);
            if ($relay->state() !== RelayState::Received || $relay->photo_path === null || ! $disk->exists($relay->photo_path)) {
                throw ClientRefused::because('relay_closed');
            }
            $contents = (string) $disk->get($relay->photo_path);
            $disk->delete($relay->photo_path);
            $relay->forceFill(['photo_path' => null, 'collected_at' => CarbonImmutable::now()])->save();

            return $contents;
        });
    }
}
