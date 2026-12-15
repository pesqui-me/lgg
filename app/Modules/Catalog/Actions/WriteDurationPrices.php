<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\PriceLine;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Queries\BranchToday;
use App\Support\Branches\BranchContext;

/**
 * @phpstan-import-type PriceLineData from PriceLine
 *
 * Écrit les prix d'une durée dans plusieurs succursales à la fois. Le catalogue est réglé par la
 * direction pour toute l'organisation, quelle que soit la succursale affichée dans l'en-tête.
 */
final readonly class WriteDurationPrices
{
    public function __construct(
        private SetOfferPrice $setPrice,
        private BranchContext $context,
        private BranchToday $today,
    ) {}

    /**
     * @param  array<int, string>  $prices  succursale => montant (vide = pas en vente là-bas)
     * @return list<PriceLineData> les prix qui ont changé, pour l'historique
     *
     * @throws InvalidOffer
     */
    public function handle(OfferDuration $duration, array $prices, ?int $by = null): array
    {
        return $this->context->consolidated(function () use ($duration, $prices, $by): array {
            $changes = [];
            foreach ($prices as $branchId => $amount) {
                $before = OfferPrice::query()->where('offer_duration_id', $duration->id)->where('branch_id', (int) $branchId)->first();
                try {
                    $after = $this->setPrice->handle($duration, (int) $branchId, $amount, true, $by);
                } catch (InvalidOffer $e) {
                    throw new InvalidOffer($e->getMessage(), 'prices.'.$duration->code.'.'.$branchId);
                }
                $old = $before?->priceOn($this->today->day((int) $branchId))->amountMinor;
                $new = $after?->price->amountMinor;
                if ($old !== $new) {
                    $changes[] = PriceLine::of($duration, (int) $branchId, $old, $new, ($after ?? $before)->currency ?? '');
                }
            }

            return $changes;
        });
    }
}
