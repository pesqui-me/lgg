<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;

/**
 * Modifie une offre. Les droits d'accès déjà vendus gardent les conditions du jour de la vente.
 */
final readonly class UpdateOffer
{
    public function __construct(private NormalizeOffer $normalize) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, OfferInput $input): Offer
    {
        $attributes = $this->normalize->handle($input);

        $taken = Offer::withTrashed()
            ->where('code', $attributes['code'])
            ->whereKeyNot($offer->getKey())
            ->exists();
        if ($taken) {
            throw InvalidOffer::because('code_taken', 'code', ['code' => $attributes['code']]);
        }

        $offer->fill($attributes)->save();

        return $offer;
    }
}
