<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Events\OfferPriceChanged;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Queries\BranchToday;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Fixe le prix d'une durée d'offre dans une succursale, dans la devise de l'organisation.
 * Un montant vide retire cette durée de la vente dans cette succursale.
 */
final readonly class SetOfferPrice
{
    public function __construct(
        private Branches $branches,
        private Settings $settings,
        private BranchToday $today,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(OfferDuration $duration, int $branchId, ?string $amount, bool $available = true, ?int $changedBy = null): ?OfferPrice
    {
        if (! $this->branches->exists($branchId)) {
            throw InvalidOffer::because('branch_unknown', 'price');
        }

        $existing = OfferPrice::query()
            ->where('offer_duration_id', $duration->id)
            ->where('branch_id', $branchId)
            ->first();
        // Un prix programmé dont le jour est passé prend sa place avant tout changement.
        if ($existing !== null && $existing->nextAppliesOn($this->today->day($branchId))) {
            $existing->fill(['price' => $existing->priceOn($this->today->day($branchId)), 'next_amount_minor' => null, 'next_from' => null])->save();
        }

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

        return DB::transaction(function () use ($duration, $branchId, $existing, $price, $available, $changedBy): OfferPrice {
            $previous = $existing?->price;
            $row = $existing ?? new OfferPrice([
                'offer_id' => $duration->offer_id,
                'offer_duration_id' => $duration->id,
                'branch_id' => $branchId,
            ]);
            $row->fill(['price' => $price, 'is_available' => $available])->save();

            $offer = $duration->load('offer')->offer;
            // Seul un vrai changement d'un prix déjà vendu prévient la direction : les premiers prix
            // d'une nouvelle offre, ou ceux d'un brouillon, ne sont pas des hausses ni des baisses.
            if ($previous !== null && ! $previous->equals($price) && ! $offer->isDraft()) {
                OfferPriceChanged::dispatch(
                    $branchId,
                    $duration->code,
                    OfferTerms::fullName($offer->name->in(), $offer->kind, OfferTerms::durationLabel($offer->kind, $duration->duration_value, $duration->duration_unit, $duration->sessions)),
                    $previous->amountMinor,
                    $price->amountMinor,
                    $price->currency->code,
                    $changedBy,
                );
            }

            return $row;
        });
    }
}
