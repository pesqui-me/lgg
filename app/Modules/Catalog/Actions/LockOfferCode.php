<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use Carbon\CarbonImmutable;

/**
 * Fige le code d'une offre à sa première vente : il est désormais sur des reçus, des droits
 * d'accès et des relances. Renommer l'offre ne le change plus.
 */
final readonly class LockOfferCode
{
    public function handle(string $durationPublicId): void
    {
        $duration = OfferDuration::withTrashed()->where('public_id', $durationPublicId)->first();
        if ($duration === null) {
            return;
        }

        Offer::withTrashed()
            ->whereKey($duration->offer_id)
            ->whereNull('code_locked_at')
            ->update(['code_locked_at' => CarbonImmutable::now()]);
    }
}
