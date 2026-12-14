<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\PreRegistration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Efface les pré-inscriptions expirées, selfie compris : ce que le client a laissé sans venir
 * au club ne reste pas en base. Appelée à chaque nouvelle pré-inscription et une fois par heure
 * (la promesse faite au client : effacé au bout de 7 jours, même si personne d'autre ne s'inscrit).
 */
final readonly class PurgePreRegistrations
{
    public function handle(): int
    {
        $expired = PreRegistration::query()->withoutGlobalScopes()->where('expires_at', '<=', CarbonImmutable::now())->get();
        foreach ($expired as $pre) {
            if ($pre->photo_path !== null) {
                Storage::disk(ChangeClientPhoto::DISK)->delete($pre->photo_path);
            }
            $pre->delete();
        }

        return $expired->count();
    }
}
