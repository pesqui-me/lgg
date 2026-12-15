<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\OfferPromotionUse;
use Carbon\CarbonImmutable;

/**
 * Une vente remboursée rend ses places de promotion : elles comptent de nouveau pour la limite.
 */
final readonly class ReleasePromotionUses
{
    public function handle(string $reference): int
    {
        return OfferPromotionUse::query()
            ->where('reference', $reference)
            ->whereNull('released_at')
            ->update(['released_at' => CarbonImmutable::now()]);
    }
}
