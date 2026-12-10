<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Models\OfferPrice;
use Illuminate\Database\Eloquent\Builder;

final readonly class OfferDirectory implements Offers
{
    public function publicForBranch(int $branchId, ?string $locale = null): array
    {
        return array_values($this->query($branchId)
            ->whereHas('offer', fn (Builder $q) => $q->where('is_public', true))
            ->get()
            ->sortBy(fn (OfferPrice $p): string => sprintf('%05d-%s', $p->offer->sort_order, $p->offer->code))
            ->map(fn (OfferPrice $p): OfferSummary => $this->present($p, $locale))
            ->all());
    }

    public function forBranch(int $branchId, ?string $locale = null): array
    {
        return array_values($this->query($branchId)
            ->get()
            ->sortBy(fn (OfferPrice $p): string => sprintf('%05d-%s', $p->offer->sort_order, $p->offer->code))
            ->map(fn (OfferPrice $p): OfferSummary => $this->present($p, $locale))
            ->all());
    }

    public function find(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary
    {
        $price = $this->query($branchId)
            ->whereHas('offer', fn (Builder $q) => $q->where('public_id', $publicId))
            ->first();

        return $price === null ? null : $this->present($price, $locale);
    }

    /**
     * Prix disponibles de la succursale demandée, quelle que soit la succursale courante.
     *
     * @return Builder<OfferPrice>
     */
    private function query(int $branchId): Builder
    {
        return OfferPrice::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('is_available', true)
            ->whereHas('offer')
            ->with('offer');
    }

    private function present(OfferPrice $price, ?string $locale): OfferSummary
    {
        $offer = $price->offer;

        return new OfferSummary(
            $offer->public_id,
            $offer->code,
            $offer->name->in($locale),
            $offer->description->in($locale),
            $offer->kind,
            $offer->duration_value,
            $offer->duration_unit,
            $offer->sessions,
            $offer->all_branches_access,
            $price->branch_id,
            $price->price,
        );
    }
}
