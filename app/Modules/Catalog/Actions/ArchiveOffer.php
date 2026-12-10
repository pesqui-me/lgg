<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Offer;

/**
 * Retire une offre de la vente. Elle reste en base pour l'historique des ventes passées.
 */
final readonly class ArchiveOffer
{
    public function handle(Offer $offer): void
    {
        $offer->delete();
    }
}
