<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Actions\ClaimPromotion;
use App\Modules\Catalog\Actions\ReleasePromotionUses;
use App\Modules\Catalog\Actions\SetOfferAccess;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PromotionTerms;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ce que chaque succursale vend aujourd'hui, au prix du jour : un prix programmé dont le jour est
 * arrivé s'applique sans attendre qu'on le range.
 */
final readonly class OfferDirectory implements Offers
{
    public function __construct(
        private BranchToday $today,
        private BestPrice $best,
        private RegistrationFees $fees,
    ) {}

    public function publicForBranch(int $branchId, ?string $locale = null): array
    {
        return $this->list($this->onSite($this->query($branchId)), $locale);
    }

    public function findPublic(string $publicId, int $branchId, ?string $locale = null): ?OfferSummary
    {
        $price = $this->onSite($this->query($branchId))
            ->whereHas('duration', fn (Builder $q) => $q->where('public_id', $publicId))
            ->first();

        return $price === null ? null : $this->present($price, $locale);
    }

    public function quotesFor(int $branchId, ?int $personId, ?string $locale = null, ?string $promoCode = null): array
    {
        return $this->best->quotes($this->forBranch($branchId, $locale), $personId, $locale, BestPrice::DESK, $promoCode);
    }

    public function quote(string $publicId, int $branchId, ?int $personId, ?string $locale = null, ?string $promoCode = null): ?PriceQuote
    {
        $offer = $this->find($publicId, $branchId, $locale);

        return $offer === null ? null : ($this->best->quotes([$offer], $personId, $locale, BestPrice::DESK, $promoCode)[0] ?? null);
    }

    public function renewals(string $durationCode, int $branchId, int $personId, ?string $locale = null): array
    {
        $current = $this->findByCode($durationCode, $branchId, $locale);
        if ($current === null || $current->kind !== OfferKind::Membership) {
            return [];
        }
        $same = array_values(array_filter(
            $this->forBranch($branchId, $locale),
            fn (OfferSummary $o): bool => $o->offerPublicId === $current->offerPublicId,
        ));

        // Prix en ligne d'un client connu : promotions du site, et ses tarifs réservés.
        return $this->best->quotes($same, $personId, $locale, BestPrice::SITE);
    }

    public function publicQuotes(int $branchId, ?string $locale = null, ?string $promoCode = null, bool $returning = false): array
    {
        return $this->best->quotes($this->publicForBranch($branchId, $locale), null, $locale, BestPrice::SITE, $promoCode, $returning);
    }

    public function publicQuote(string $publicId, int $branchId, ?string $locale = null, ?string $promoCode = null, bool $returning = false): ?PriceQuote
    {
        $offer = $this->findPublic($publicId, $branchId, $locale);

        return $offer === null ? null : ($this->best->quotes([$offer], null, $locale, BestPrice::SITE, $promoCode, $returning)[0] ?? null);
    }

    public function registrationFee(int $branchId, array $quotes, ?string $locale = null): ?RegistrationFee
    {
        return $this->fees->quote($branchId, $quotes, $locale);
    }

    public function promoCode(string $code, int $branchId, bool $online, ?string $locale = null): ?string
    {
        $code = BestPrice::normalizeCode($code);
        if ($code === null) {
            return null;
        }
        $day = $this->today->day($branchId);
        $promotion = OfferPromotion::query()
            ->where('code', $code)
            ->whereNull('stopped_at')
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day)
            ->where($online ? 'on_site' : 'at_desk', true)
            ->whereHas('branches', fn (Builder $q) => $q->where('branch_id', $branchId))
            ->withCount('uses')
            ->first();

        return $promotion !== null && $promotion->stateOn($day, (int) $promotion->uses_count) === PromotionState::Running
            ? PromotionTerms::label($promotion, $locale)
            : null;
    }

    public function claimPromotion(string $promotionPublicId, int $branchId, ?int $personId, string $source, string $reference, bool $force = false): void
    {
        app(ClaimPromotion::class)->handle($promotionPublicId, $branchId, $personId, $source, $reference, $force);
    }

    public function releasePromotions(string $reference): void
    {
        app(ReleasePromotionUses::class)->handle($reference);
    }

    public function isForNewClients(string $promotionPublicId): bool
    {
        return OfferPromotion::query()
            ->where('public_id', $promotionPublicId)
            ->where('audience', PromotionAudience::NewClients->value)
            ->exists();
    }

    public function reservedRates(string $offerPublicId, ?string $locale = null): array
    {
        $offer = Offer::query()->where('public_id', $offerPublicId)->with('rates')->first();
        if ($offer === null || $offer->rates->isEmpty()) {
            return [];
        }
        $conventions = $this->best->conventionNames();

        return array_values(array_unique($offer->rates
            ->map(fn (OfferRate $rate): string => $this->best->name($rate, $conventions, $locale))
            ->filter(fn (string $name): bool => $name !== '')
            ->all()));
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
     * Ce que le site peut vendre : ni une offre réservée à une convention, ni une offre « comptoir
     * seulement ». La découverte s'y vend : la commande vérifie qu'elle est la première, puis
     * l'accueil à l'activation.
     *
     * @param  Builder<OfferPrice>  $query
     * @return Builder<OfferPrice>
     */
    private function onSite(Builder $query): Builder
    {
        return $query->whereHas('offer', fn (Builder $q) => $q
            ->where('is_public', true)
            ->whereNull('convention_id'));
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
            $offer->convention_id,
            $offer->highlights->in($locale),
        );
    }

    public function accessRules(array $durationCodes, ?string $locale = null): array
    {
        if ($durationCodes === []) {
            return [];
        }
        $rules = [];
        $durations = OfferDuration::query()->with('offer')
            ->whereIn('code', array_values(array_unique($durationCodes)))
            ->get();
        foreach ($durations as $duration) {
            $rules[$duration->code] = $this->access($duration->offer, $locale);
        }

        return $rules;
    }

    public function accessList(?string $locale = null): array
    {
        return array_values(Offer::query()
            ->where('status', OfferStatus::OnSale)
            ->whereIn('kind', [OfferKind::Membership, OfferKind::Pass])
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (Offer $offer): OfferAccess => $this->access($offer, $locale))
            ->all());
    }

    public function setAccess(string $offerPublicId, array $slots, int $visits, ?int $by = null, int $guests = 0): OfferAccess
    {
        $offer = Offer::query()->where('public_id', $offerPublicId)->first();
        if ($offer === null) {
            throw InvalidOffer::because('access_archived', 'access');
        }

        return $this->access(app(SetOfferAccess::class)->handle($offer, $slots, $visits, $by, $guests), null);
    }

    private function access(Offer $offer, ?string $locale): OfferAccess
    {
        return new OfferAccess(
            $offer->public_id,
            $offer->name->in($locale ?? app()->getLocale()),
            OfferAccess::slotsFrom($offer->access_slots),
            $offer->all_branches_access ? 0 : $offer->visits_elsewhere,
            $offer->all_branches_access,
            $offer->guests_per_month,
        );
    }
}
