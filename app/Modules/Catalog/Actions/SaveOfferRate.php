<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferHistoryData;
use App\Modules\Catalog\Data\RateInput;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Models\OfferRatePrice;
use App\Modules\Catalog\Queries\BestPrice;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Clients\ClientEligibility;
use App\Support\I18n\TranslatableText;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ajoute ou modifie un tarif réservé d'une offre : pour les membres d'une convention, ou sur pièce
 * justificative à jour (carte étudiant). Un prix par durée, le même dans toutes les succursales.
 * Le client paie toujours le plus bas des prix auxquels il a droit : un tarif plus cher que le prix
 * public n'est simplement pas appliqué. Les ventes passées gardent leur prix.
 */
final readonly class SaveOfferRate
{
    public function __construct(
        private RecordOfferEvent $history,
        private Settings $settings,
        private BestPrice $best,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, RateInput $input, ?int $by = null): OfferRate
    {
        if ($offer->trashed()) {
            throw InvalidOffer::because('rate_archived', 'rate');
        }
        if ($offer->kind === OfferKind::Trial) {
            throw InvalidOffer::because('rate_trial', 'rate');
        }
        $rate = $input->publicId !== null
            ? $offer->rates()->where('public_id', $input->publicId)->first()
            : null;
        if ($input->publicId !== null && $rate === null) {
            throw InvalidOffer::because('rate_unknown', 'rate');
        }

        $eligibility = app()->bound(ClientEligibility::class) ? app(ClientEligibility::class) : null;
        $conventionId = null;
        $proofKind = null;
        $name = TranslatableText::of([]);
        if ($input->audience === RateAudience::Convention) {
            $conventionId = $input->conventionId;
            if ($conventionId === null || ($eligibility !== null && ! array_key_exists($conventionId, $eligibility->conventions()))) {
                throw InvalidOffer::because('rate_convention_required', 'rate.convention');
            }
        } else {
            $proofKind = $input->proofKind !== null ? trim($input->proofKind) : '';
            if ($proofKind === '' || ($eligibility !== null && ! array_key_exists($proofKind, $eligibility->proofKinds()))) {
                throw InvalidOffer::because('rate_proof_required', 'rate.proof');
            }
            $name = TranslatableText::of(array_filter(array_map(fn (string $v): string => trim($v), $input->name), fn (string $v): bool => $v !== ''));
            if (trim($name->in((string) config('app.locale'))) === '') {
                throw InvalidOffer::because('rate_name_required', 'rate.name');
            }
        }
        $twice = $offer->rates()
            ->where('audience', $input->audience->value)
            ->when($conventionId !== null, fn ($q) => $q->where('convention_id', $conventionId))
            ->when($proofKind !== null, fn ($q) => $q->where('proof_kind', $proofKind))
            ->when($rate !== null, fn ($q) => $q->whereKeyNot($rate?->id))
            ->exists();
        if ($twice) {
            throw InvalidOffer::because('rate_twice', 'rate');
        }

        /** @var array<string, OfferDuration> $durations */
        $durations = $offer->durations()->get()->keyBy('public_id')->all();
        $currency = (string) $this->settings->get('organization.currency');
        $amounts = [];
        foreach ($input->prices as $publicId => $amount) {
            if (! isset($durations[$publicId])) {
                throw InvalidOffer::because('duration_unknown', 'rate.'.$publicId);
            }
            if (trim($amount) === '') {
                continue;
            }
            try {
                $money = Money::fromDecimal(trim($amount), $currency);
            } catch (InvalidArgumentException) {
                throw InvalidOffer::because('price_format', 'rate.'.$publicId);
            }
            if ($money->isNegative()) {
                throw InvalidOffer::because('price_format', 'rate.'.$publicId);
            }
            $amounts[$publicId] = $money;
        }
        if ($amounts === []) {
            throw InvalidOffer::because('rate_prices_required', 'rate.prices');
        }

        return DB::transaction(function () use ($offer, $input, $rate, $conventionId, $proofKind, $name, $durations, $amounts, $by): OfferRate {
            $before = [];
            if ($rate !== null) {
                foreach ($rate->prices as $row) {
                    $before[$row->offer_duration_id] = $row;
                }
            }
            $rate ??= new OfferRate([
                'offer_id' => $offer->id,
                'audience' => $input->audience,
                'sort_order' => (int) $offer->rates()->max('sort_order') + 1,
            ]);
            $rate->fill(['audience' => $input->audience, 'convention_id' => $conventionId, 'proof_kind' => $proofKind, 'name' => $name]);
            $renamed = $rate->exists && $rate->isDirty(['audience', 'convention_id', 'proof_kind', 'name']);
            $rate->save();

            $lines = [];
            foreach ($durations as $publicId => $duration) {
                $old = $before[$duration->id] ?? null;
                $new = $amounts[$publicId] ?? null;
                if ($new === null) {
                    if ($old !== null) {
                        $old->delete();
                        $lines[] = $this->line($duration, $old->amount_minor, null, $old->currency);
                    }

                    continue;
                }
                if ($old !== null && $old->price->equals($new)) {
                    continue;
                }
                OfferRatePrice::query()->updateOrCreate(
                    ['offer_rate_id' => $rate->id, 'offer_duration_id' => $duration->id],
                    ['price' => $new],
                );
                $lines[] = $this->line($duration, $old?->amount_minor, $new->amountMinor, $new->currency->code);
            }

            $added = $before === [] && $rate->wasRecentlyCreated;
            if ($added || $renamed || $lines !== []) {
                $this->history->handle($offer->id, $added ? OfferEventKind::RateAdded : OfferEventKind::RateChanged, [
                    'rate' => $rate->public_id,
                    'name' => $this->best->name($rate, $this->best->conventionNames(), (string) config('app.locale')),
                    'lines' => $lines,
                ], $by);
            }

            return $rate->refresh()->load('prices');
        });
    }

    /**
     * @return array{code: string, value: int|null, unit: string|null, sessions: int|null, branch: int, old: int|null, new: int|null, currency: string}
     */
    private function line(OfferDuration $duration, ?int $old, ?int $new, string $currency): array
    {
        return OfferHistoryData::duration($duration) + ['branch' => 0, 'old' => $old, 'new' => $new, 'currency' => $currency];
    }
}
