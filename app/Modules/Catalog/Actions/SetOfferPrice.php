<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Events\OfferPriceChanged;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Fixe le prix d'une offre dans une succursale, dans la devise de l'organisation.
 * Un montant vide retire l'offre de la vente dans cette succursale.
 */
final readonly class SetOfferPrice
{
    public function __construct(
        private Branches $branches,
        private Settings $settings,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, int $branchId, ?string $amount, bool $available = true, ?int $changedBy = null): ?OfferPrice
    {
        if (! $this->branches->exists($branchId)) {
            throw InvalidOffer::because('branch_unknown', 'price');
        }

        $existing = OfferPrice::query()
            ->where('offer_id', $offer->id)
            ->where('branch_id', $branchId)
            ->first();

        if ($amount === null || trim($amount) === '') {
            $existing?->delete();

            return null;
        }

        $currency = (string) $this->settings->get('organization.currency', $branchId);
        try {
            $price = Money::fromDecimal($amount, $currency);
        } catch (InvalidArgumentException) {
            throw InvalidOffer::because('price_format', 'price');
        }
        if ($price->isNegative()) {
            throw InvalidOffer::because('price_format', 'price');
        }

        return DB::transaction(function () use ($offer, $branchId, $existing, $price, $available, $changedBy): OfferPrice {
            $previous = $existing?->price;
            $row = $existing ?? new OfferPrice(['offer_id' => $offer->id, 'branch_id' => $branchId]);
            $row->fill(['price' => $price, 'is_available' => $available])->save();

            if ($previous === null || ! $previous->equals($price)) {
                OfferPriceChanged::dispatch(
                    $branchId,
                    $offer->code,
                    $offer->name->in(),
                    $previous?->amountMinor,
                    $price->amountMinor,
                    $price->currency->code,
                    $changedBy,
                );
            }

            return $row;
        });
    }
}
