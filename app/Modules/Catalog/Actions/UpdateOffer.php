<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Modifie une offre, ses durées et leurs prix. Les droits déjà vendus gardent les conditions
 * du jour de la vente.
 *
 * Tant que rien n'a été vendu, les codes suivent le nom et les durées. Après la première vente,
 * le code est figé : une durée vendue ne change plus de longueur (on en ajoute une autre),
 * et une durée retirée est archivée, pas effacée.
 */
final readonly class UpdateOffer
{
    public function __construct(
        private NormalizeOffer $normalize,
        private GenerateOfferCodes $codes,
        private WriteDurationPrices $prices,
        private EnsureOfferSellable $sellable,
    ) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, OfferInput $input, ?int $by = null): Offer
    {
        $data = $this->normalize->handle($input);
        $attributes = $data['attributes'];
        $locked = $offer->isLocked();
        if ($locked && $attributes['kind'] !== $offer->kind) {
            throw InvalidOffer::because('kind_locked', 'kind');
        }

        return DB::transaction(function () use ($offer, $data, $attributes, $locked, $by): Offer {
            /** @var Collection<string, OfferDuration> $existing */
            $existing = $offer->durations()->get()->keyBy('public_id');

            // Les durées gardées, dans l'ordre ; null = durée nouvelle.
            $kept = [];
            foreach ($data['durations'] as $i => $row) {
                $duration = null;
                if ($row['publicId'] !== null) {
                    $duration = $existing->get($row['publicId']) ?? throw InvalidOffer::because('duration_unknown', 'durations.'.$i);
                    if ($locked && ! $this->sameLength($duration, $row)) {
                        throw InvalidOffer::because('duration_locked', 'durations.'.$i, ['code' => $duration->code]);
                    }
                }
                $kept[$i] = $duration;
            }

            $keptIds = array_values(array_filter(array_map(fn (?OfferDuration $d): ?int => $d?->id, $kept)));
            foreach ($existing as $duration) {
                if (! in_array($duration->id, $keptIds, true)) {
                    $this->remove($duration, $locked);
                }
            }

            $offer->fill($attributes);

            $codes = ['base' => $offer->code, 'durations' => []];
            if (! $locked) {
                $codes = $this->codes->handle($attributes['name']->in((string) config('app.locale')), $attributes['kind'], $data['durations'], $offer->id);
                $offer->code = $codes['base'];
                // Deux temps : une durée peut reprendre le code d'une autre de la même offre.
                foreach ($kept as $duration) {
                    $duration?->forceFill(['code' => '~'.$duration->id])->save();
                }
            }
            $offer->save();

            foreach ($data['durations'] as $i => $row) {
                $duration = $kept[$i];
                if ($duration === null && $locked) {
                    $duration = $this->revive($offer, $row);
                }
                $code = match (true) {
                    ! $locked => $codes['durations'][$i] ?? '',
                    $duration !== null => $duration->code,
                    default => $this->codes->forDuration($offer->code, $offer->kind, $row['value'], $row['unit'], $row['sessions'], $offer->id),
                };
                $duration ??= new OfferDuration(['offer_id' => $offer->id]);
                $duration->fill([
                    'code' => $code,
                    'duration_value' => $row['value'],
                    'duration_unit' => $row['unit'],
                    'sessions' => $row['sessions'],
                    'sort_order' => $i,
                ])->save();

                $this->prices->handle($duration, $row['prices'], $by);
            }

            $this->sellable->handle($offer);

            return $offer;
        });
    }

    /**
     * @param  array{value: int|null, unit: DurationUnit|null, sessions: int|null}  $row
     */
    private function sameLength(OfferDuration $duration, array $row): bool
    {
        return $duration->duration_value === $row['value']
            && $duration->duration_unit === $row['unit']
            && $duration->sessions === $row['sessions'];
    }

    /**
     * Une durée déjà vendue est archivée (son code reste dans les ventes) ; une durée jamais
     * vendue disparaît. Ses prix sont retirés dans les deux cas.
     */
    private function remove(OfferDuration $duration, bool $locked): void
    {
        OfferPrice::query()->withoutGlobalScope('branch')->where('offer_duration_id', $duration->id)->delete();
        if ($locked) {
            $duration->delete();
        } else {
            $duration->forceDelete();
        }
    }

    /**
     * Une durée archivée qui revient reprend son code et son identifiant.
     *
     * @param  array{value: int|null, unit: DurationUnit|null, sessions: int|null}  $row
     */
    private function revive(Offer $offer, array $row): ?OfferDuration
    {
        $duration = OfferDuration::onlyTrashed()
            ->where('offer_id', $offer->id)
            ->where('duration_value', $row['value'])
            ->where('duration_unit', $row['unit']?->value)
            ->where('sessions', $row['sessions'])
            ->first();
        $duration?->restore();

        return $duration;
    }
}
