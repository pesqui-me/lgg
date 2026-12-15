<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Met en vente une offre gardée en brouillon : il lui faut au moins un prix.
 */
final readonly class PublishOffer
{
    public function __construct(
        private EnsureOfferSellable $sellable,
        private RecordOfferEvent $history,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, ?int $by = null): Offer
    {
        DB::transaction(function () use ($offer, $by): void {
            $wasDraft = $offer->isDraft();
            $offer->status = OfferStatus::OnSale;
            $offer->save();
            $this->sellable->handle($offer);
            if ($wasDraft) {
                $this->history->handle($offer->id, OfferEventKind::Published, [], $by);
            }
        });

        return $offer;
    }
}
