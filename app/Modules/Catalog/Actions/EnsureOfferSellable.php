<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;

/**
 * Une offre en vente a au moins un prix dans une succursale ; sinon elle reste en brouillon.
 */
final readonly class EnsureOfferSellable
{
    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer): void
    {
        if ($offer->status !== OfferStatus::OnSale) {
            return;
        }

        $priced = OfferPrice::query()
            ->withoutGlobalScope('branch')
            ->where('offer_id', $offer->id)
            ->where('is_available', true)
            ->whereHas('duration')
            ->exists();

        if (! $priced) {
            throw InvalidOffer::because('price_required', 'prices');
        }
    }
}
