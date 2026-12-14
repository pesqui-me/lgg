<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\PhotoRelay;
use Illuminate\Support\Facades\Storage;

/** Éteint un lien photo : la photo reçue (si elle n'a pas été récupérée) et le lien sont effacés. */
final readonly class ClosePhotoRelay
{
    public function handle(PhotoRelay $relay): void
    {
        if ($relay->photo_path !== null) {
            Storage::disk(ChangeClientPhoto::DISK)->delete($relay->photo_path);
        }
        $relay->delete();
    }
}
