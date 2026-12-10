<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Site\Models\SiteImage;
use Illuminate\Support\Facades\Storage;

/**
 * Retire l'image d'un emplacement : le site revient à sa présentation sans image.
 */
final readonly class RemoveSiteImage
{
    public function handle(string $key): void
    {
        $image = SiteImage::query()->where('key', $key)->first();
        if ($image === null) {
            return;
        }
        $image->delete();
        Storage::disk('public')->delete(array_values($image->variants));
    }
}
