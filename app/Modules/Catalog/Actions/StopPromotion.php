<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferHistoryData;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Queries\BranchToday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Arrête une promotion avant sa date de fin, ou annule une promotion programmée. Elle reste dans
 * l'historique ; les ventes déjà faites gardent leur prix.
 */
final readonly class StopPromotion
{
    public function __construct(
        private RecordOfferEvent $history,
        private BranchToday $today,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(OfferPromotion $promotion, ?int $by = null): OfferPromotion
    {
        if (in_array($promotion->stateOn($this->today->day()), [PromotionState::Finished, PromotionState::Stopped], true)) {
            throw InvalidOffer::because('promo_closed', 'promotion');
        }

        return DB::transaction(function () use ($promotion, $by): OfferPromotion {
            $promotion->fill(['stopped_at' => CarbonImmutable::now(), 'stopped_by' => $by])->save();

            $offers = [];
            foreach ($promotion->durations()->get() as $duration) {
                /** @var OfferDuration $duration */
                $offers[$duration->offer_id][] = $duration->code;
            }
            foreach ($offers as $offerId => $codes) {
                $this->history->handle($offerId, OfferEventKind::PromotionStopped, OfferHistoryData::promotion($promotion, $codes), $by);
            }

            return $promotion;
        });
    }
}
