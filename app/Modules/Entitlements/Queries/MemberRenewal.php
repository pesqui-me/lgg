<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\ComputeBaseEnd;
use App\Modules\Entitlements\Models\Entitlement;
use App\Support\Offers\OnlineRenewals;
use Carbon\CarbonImmutable;

/**
 * « Renouveler à la suite » sur le téléphone du client : les durées de son offre qu'il peut payer
 * en ligne, à son prix, et le jour où le nouvel abonnement commencerait (le lendemain de ce qui est
 * déjà payé, ou aujourd'hui si plus rien ne court). Rien si la direction l'a coupé, si le paiement
 * en ligne n'est pas actif ou si l'offre n'est plus vendue. Une suite déjà payée n'en propose pas
 * d'autre (MemberSubscription).
 */
final readonly class MemberRenewal
{
    public function __construct(
        private Offers $offers,
        private BranchRules $rules,
        private BranchToday $today,
        private EntitlementOfferHolders $holders,
        private ComputeBaseEnd $baseEnd,
    ) {}

    /**
     * @return array{quotes: list<PriceQuote>, startsOn: CarbonImmutable, today: CarbonImmutable}|null
     */
    public function offer(Entitlement $base, int $personId, string $locale): ?array
    {
        if ($base->kind !== OfferKind::Membership || ! app()->bound(OnlineRenewals::class) || ! $this->rules->renewOnline($base->branch_id)) {
            return null;
        }
        if (! app(OnlineRenewals::class)->available($base->branch_id)) {
            return null;
        }
        $quotes = $this->offers->renewals($base->offer_code, $base->branch_id, $personId, $locale);
        if ($quotes === []) {
            return null;
        }
        $today = $this->today->handle($base->branch_id);
        $next = $this->holders->standing($personId, $today->toDateString())->nextStart($today->toDateString());

        return [
            'quotes' => $quotes,
            'startsOn' => $next !== null ? CarbonImmutable::parse($next) : $today,
            'today' => $today,
        ];
    }

    /** Dernier jour d'un abonnement de cette durée qui commencerait ce jour-là. */
    public function endsOn(PriceQuote $quote, CarbonImmutable $startsOn): ?CarbonImmutable
    {
        return $this->baseEnd->handle($startsOn, $quote->offer->kind, $quote->offer->durationValue, $quote->offer->durationUnit);
    }
}
