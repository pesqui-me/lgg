<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Offer;

/**
 * Remet en vente une offre archivée, avec ses prix d'avant.
 */
final readonly class RestoreOffer
{
    public function handle(Offer $offer): void
    {
        $offer->restore();
    }
}
