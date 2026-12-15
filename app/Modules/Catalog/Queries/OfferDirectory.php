<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Presenters\OfferTerms;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ce que chaque succursale vend aujourd'hui, au prix du jour : un prix programmé dont le jour est
 * arrivé s'applique sans attendre qu'on le range.
 */
final readonly class OfferDirectory implements Offers
{
    public function __construct(private BranchToday $today) {}

    public function publicForBranch(int $branchId, ?string $locale = null): array
    {
        return $this->list($this->query($branchId)
            ->whereHas('offer', fn (Builder $q) => $q
                ->where('is_public', true)
                // La découverte se vend au comptoir, où l'on vérifie qu'elle est la première.
                ->where('kind', '!=', OfferKind::Trial->value)), $locale);
    }

    public function forBranch(int $branchId, ?string $locale = null): array
    {
        return $this->list($this->query($branchId), $locale);
    }

    public function find(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary
    {
        $price = $this->query($branchId)
            ->whereHas('duration', fn (Builder $q) => $q->where('public_id', $publicId))
            ->first();

        return $price === null ? null : $this->present($price, $locale);
    }

    public function findByCode(string $code, int $branchId, ?string $locale = null): ?OfferSummary
    {
        $code = mb_strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        $price = $this->query($branchId)
            ->whereHas('duration', fn (Builder $q) => $q->where('code', $code))
            ->first();

        return $price === null ? null : $this->present($price, $locale);
    }

    /**
     * @param  Builder<OfferPrice>  $query
     * @return list<OfferSummary>
     */
    private function list(Builder $query, ?string $locale): array
    {
        $days = $this->today->days();

        return array_values($query->get()
            ->sortBy(fn (OfferPrice $p): string => sprintf('%05d-%s-%05d', $p->offer->sort_order, $p->offer->code, $p->duration->sort_order ?? 0))
            ->map(fn (OfferPrice $p): OfferSummary => $this->present($p, $locale, $days[$p->branch_id] ?? null))
            ->all());
    }

    /**
     * Prix disponibles de la succursale demandée, quelle que soit la succursale courante :
     * durée active d'une offre en vente (ni brouillon, ni archivée).
     *
     * @return Builder<OfferPrice>
     */
    private function query(int $branchId): Builder
    {
        return OfferPrice::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('is_available', true)
            ->whereHas('duration')
            ->whereHas('offer', fn (Builder $q) => $q->where('status', OfferStatus::OnSale->value))
            ->with(['offer', 'duration']);
    }

    private function present(OfferPrice $price, ?string $locale, ?string $today = null): OfferSummary
    {
        $offer = $price->offer;
        $duration = $price->duration;
        $value = $duration?->duration_value;
        $unit = $duration?->duration_unit;
        $sessions = $duration?->sessions;
        $name = $offer->name->in($locale);
        $label = OfferTerms::durationLabel($offer->kind, $value, $unit, $sessions, $locale);
        $today ??= $this->today->day($price->branch_id);
        $pending = $price->hasPendingAfter($today);

        return new OfferSummary(
            $duration !== null ? $duration->public_id : $offer->public_id,
            $duration !== null ? $duration->code : $offer->code,
            OfferTerms::fullName($name, $offer->kind, $label),
            $offer->description->in($locale),
            $offer->kind,
            $value,
            $unit,
            $sessions,
            $offer->all_branches_access,
            $price->branch_id,
            $price->priceOn($today),
            $offer->public_id,
            $name,
            $label,
            $offer->kind->canPause() && $offer->allow_pause,
            $pending ? $price->nextPrice() : null,
            $pending ? $price->next_from?->toDateString() : null,
        );
    }
}
