<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Met en vente une offre en brouillon, si elle a au moins un prix.
 */
final readonly class PublishOffer
{
    public function __construct(private EnsureOfferSellable $sellable) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer): Offer
    {
        DB::transaction(function () use ($offer): void {
            $offer->status = OfferStatus::OnSale;
            $offer->save();
            $this->sellable->handle($offer);
        });

        return $offer;
    }
}
