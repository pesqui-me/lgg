<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;

/**
 * Ajoute une offre au catalogue de l'organisation. Elle n'est vendue nulle part tant
 * qu'aucune succursale ne lui a donné de prix.
 */
final readonly class CreateOffer
{
    public function __construct(private NormalizeOffer $normalize) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(OfferInput $input): Offer
    {
        $attributes = $this->normalize->handle($input);

        if (Offer::withTrashed()->where('code', $attributes['code'])->exists()) {
            throw InvalidOffer::because('code_taken', 'code', ['code' => $attributes['code']]);
        }

        return Offer::query()->create($attributes);
    }
}
