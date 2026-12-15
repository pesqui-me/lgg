<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\PriceLine;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Queries\BranchToday;
use App\Support\Branches\BranchContext;
use Illuminate\Support\Facades\DB;

/**
 * Annule le nouveau prix programmé d'une offre, s'il n'est pas encore en vigueur. Les prix actuels
 * restent. Un prix programmé dont le jour est passé n'est plus annulable : il est en place.
 */
final readonly class CancelPriceSchedule
{
    public function __construct(
        private RecordOfferEvent $history,
        private BranchContext $context,
        private BranchToday $today,
    ) {}

    /**
     * @return int le nombre de prix programmés annulés
     */
    public function handle(Offer $offer, ?int $by = null): int
    {
        return $this->context->consolidated(fn (): int => DB::transaction(function () use ($offer, $by): int {
            $rows = OfferPrice::query()
                ->with('duration')
                ->where('offer_id', $offer->id)
                ->whereNotNull('next_from')
                ->get()
                ->filter(fn (OfferPrice $row): bool => $row->hasPendingAfter($this->today->day($row->branch_id)));

            $lines = [];
            $from = null;
            foreach ($rows as $row) {
                $from ??= $row->next_from?->toDateString();
                if ($row->duration !== null) {
                    $lines[] = PriceLine::of($row->duration, $row->branch_id, $row->price->amountMinor, $row->next_amount_minor, $row->currency);
                }
                $row->fill(['next_amount_minor' => null, 'next_from' => null])->save();
            }
            if ($lines !== []) {
                $this->history->handle($offer->id, OfferEventKind::ScheduleCancelled, ['from' => $from, 'lines' => $lines], $by);
            }

            return count($rows);
        }));
    }
}
