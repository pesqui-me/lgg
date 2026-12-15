<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Support\Branches\BranchContext;

/**
 * Écrit les prix d'une durée dans plusieurs succursales à la fois. Le catalogue est réglé par la
 * direction pour toute l'organisation, quelle que soit la succursale affichée dans l'en-tête.
 */
final readonly class WriteDurationPrices
{
    public function __construct(
        private SetOfferPrice $setPrice,
        private BranchContext $context,
    ) {}

    /**
     * @param  array<int, string>  $prices  succursale => montant (vide = pas en vente là-bas)
     *
     * @throws InvalidOffer
     */
    public function handle(OfferDuration $duration, array $prices, ?int $by = null): void
    {
        $this->context->consolidated(function () use ($duration, $prices, $by): void {
            foreach ($prices as $branchId => $amount) {
                try {
                    $this->setPrice->handle($duration, (int) $branchId, $amount, true, $by);
                } catch (InvalidOffer $e) {
                    throw new InvalidOffer($e->getMessage(), 'prices.'.$duration->code.'.'.$branchId);
                }
            }
        });
    }
}
