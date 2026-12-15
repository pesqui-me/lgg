<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferHistoryData;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute une offre au catalogue, avec ses durées, leurs codes tirés du nom et leurs prix.
 * En brouillon, elle n'est vendue nulle part ; en vente, il lui faut au moins un prix.
 */
final readonly class CreateOffer
{
    public function __construct(
        private NormalizeOffer $normalize,
        private GenerateOfferCodes $codes,
        private WriteDurationPrices $prices,
        private EnsureOfferSellable $sellable,
        private RecordOfferEvent $history,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(OfferInput $input, ?int $by = null): Offer
    {
        $data = $this->normalize->handle($input);
        $attributes = $data['attributes'];

        return DB::transaction(function () use ($data, $attributes, $by): Offer {
            $codes = $this->codes->handle(
                $attributes['name']->in((string) config('app.locale')),
                $attributes['kind'],
                $data['durations'],
            );

            $offer = Offer::query()->create([
                ...$attributes,
                'code' => $codes['base'],
                'sort_order' => (int) Offer::withTrashed()->max('sort_order') + 1,
            ]);

            $durations = [];
            foreach ($data['durations'] as $i => $row) {
                $duration = OfferDuration::query()->create([
                    'offer_id' => $offer->id,
                    'code' => $codes['durations'][$i],
                    'duration_value' => $row['value'],
                    'duration_unit' => $row['unit'],
                    'sessions' => $row['sessions'],
                    'sort_order' => $i,
                ]);
                $this->prices->handle($duration, $row['prices'], $by);
                $durations[] = OfferHistoryData::duration($duration);
            }

            $this->sellable->handle($offer);
            $this->history->handle($offer->id, OfferEventKind::Created, ['durations' => $durations, 'status' => $offer->status->value], $by);

            return $offer;
        });
    }
}
