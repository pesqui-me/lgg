<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\PriceChangeInput;
use App\Modules\Catalog\Data\PriceLine;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Queries\BranchToday;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * @phpstan-import-type PriceLineData from PriceLine
 *
 * Change les prix d'une offre dans une ou plusieurs succursales, tout de suite ou à une date.
 * Seuls les prix déjà en place changent : ajouter une succursale se fait en modifiant l'offre.
 * Un prix programmé remplace celui qui était programmé avant ; « tout de suite » l'annule.
 * Les droits déjà vendus gardent leur prix : ils ne sont jamais touchés ici.
 */
final readonly class ChangeOfferPrices
{
    /** Un prix se programme au plus un an à l'avance. */
    public const int MAX_DAYS_AHEAD = 366;

    public function __construct(
        private SetOfferPrice $setPrice,
        private RecordOfferEvent $history,
        private BranchContext $context,
        private BranchToday $today,
    ) {}

    /**
     * @return list<PriceLineData> ce qui a changé
     *
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, PriceChangeInput $input, ?int $by = null): array
    {
        $branches = array_values(array_unique($input->branchIds));
        if ($branches === []) {
            throw InvalidOffer::because('branches_required', 'change.branches');
        }
        $from = $input->from !== null ? $this->checkDate($input->from, $branches) : null;

        /** @var array<string, OfferDuration> $durations */
        $durations = $offer->durations()->get()->keyBy('public_id')->all();
        $amounts = [];
        foreach ($input->prices as $publicId => $amount) {
            if (! isset($durations[$publicId])) {
                throw InvalidOffer::because('duration_unknown', 'change.'.$publicId);
            }
            if (trim($amount) === '') {
                throw InvalidOffer::because('price_required_here', 'change.'.$publicId);
            }
            $amounts[$publicId] = trim($amount);
        }

        return $this->context->consolidated(fn (): array => DB::transaction(function () use ($offer, $branches, $from, $durations, $amounts, $by): array {
            $lines = [];
            foreach ($branches as $branchId) {
                $today = $this->today->day($branchId);
                foreach ($amounts as $publicId => $amount) {
                    $duration = $durations[$publicId];
                    $row = OfferPrice::query()->where('offer_duration_id', $duration->id)->where('branch_id', $branchId)->first();
                    if ($row === null) {
                        continue;
                    }
                    $current = $row->priceOn($today);
                    $new = $this->money($amount, $current->currency->code, $publicId);

                    if ($from === null) {
                        $hadPending = $row->hasPendingAfter($today);
                        if ($current->equals($new) && ! $hadPending) {
                            continue;
                        }
                        $this->setPrice->handle($duration, $branchId, $amount, $row->is_available, $by);
                        if ($hadPending) {
                            $row->refresh()->fill(['next_amount_minor' => null, 'next_from' => null])->save();
                        }
                    } else {
                        if ($current->equals($new)) {
                            continue;
                        }
                        $row->fill(['next_amount_minor' => $new->amountMinor, 'next_from' => $from])->save();
                    }
                    $lines[] = PriceLine::of($duration, $branchId, $current->amountMinor, $new->amountMinor, $current->currency->code);
                }
            }

            if ($lines === []) {
                throw InvalidOffer::because('nothing_changed', 'change.prices');
            }
            $this->history->handle(
                $offer->id,
                $from === null ? OfferEventKind::PriceChanged : OfferEventKind::PriceScheduled,
                ['from' => $from, 'lines' => $lines],
                $by,
            );

            return $lines;
        }));
    }

    /**
     * @param  list<int>  $branches
     *
     * @throws InvalidOffer
     */
    private function checkDate(string $from, array $branches): string
    {
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        } catch (InvalidArgumentException) {
            $day = null;
        }
        if (! $day instanceof CarbonImmutable || $day->format('Y-m-d') !== $from) {
            throw InvalidOffer::because('date_invalid', 'change.from');
        }
        foreach ($branches as $branchId) {
            $today = CarbonImmutable::parse($this->today->day($branchId));
            if ($day->lessThanOrEqualTo($today)) {
                throw InvalidOffer::because('date_past', 'change.from');
            }
            if ($day->greaterThan($today->addDays(self::MAX_DAYS_AHEAD))) {
                throw InvalidOffer::because('date_far', 'change.from');
            }
        }

        return $from;
    }

    /**
     * @throws InvalidOffer
     */
    private function money(string $amount, string $currency, string $publicId): Money
    {
        try {
            $money = Money::fromDecimal($amount, $currency);
        } catch (InvalidArgumentException) {
            throw InvalidOffer::because('price_format', 'change.'.$publicId);
        }
        if ($money->isNegative()) {
            throw InvalidOffer::because('price_format', 'change.'.$publicId);
        }

        return $money;
    }
}
