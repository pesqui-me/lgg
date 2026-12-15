<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Le droit d'accès de clients dans une succursale, aujourd'hui : actif, en pause, abonné ailleurs,
 * pas encore commencé ou expiré, avec l'offre à revendre pour renouveler. Un droit « toutes
 * succursales » vaut partout ; les séances à l'unité et les droits annulés ne comptent pas.
 */
final readonly class AccessChecks implements ClientAccess
{
    public function __construct(
        private Branches $branches,
        private Offers $offers,
    ) {}

    public function for(array $personIds, ?int $branchId): array
    {
        if ($personIds === []) {
            return [];
        }

        $timezone = ($branchId === null ? null : $this->branches->timezone($branchId)) ?? (string) config('app.timezone');
        // Même représentation que les colonnes date : minuit, fuseau de l'application.
        $today = CarbonImmutable::parse(CarbonImmutable::now($timezone)->toDateString(), (string) config('app.timezone'));

        $rights = Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->whereIn('person_id', $personIds)
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->get()
            ->groupBy('person_id');
        if ($rights->isEmpty()) {
            return [];
        }

        /** @var array<string, OfferSummary> $forSale offres en vente ici, par code */
        $forSale = [];
        if ($branchId !== null) {
            foreach ($this->offers->forBranch($branchId, app()->getLocale()) as $offer) {
                $forSale[$offer->code] = $offer;
            }
        }

        $checks = [];
        foreach ($rights as $personId => $own) {
            $checks[(int) $personId] = $this->check($own->values(), $branchId, $today, $forSale);
        }

        return $checks;
    }

    /**
     * @param  Collection<int, Entitlement>  $rights
     * @param  array<string, OfferSummary>  $forSale
     */
    private function check(Collection $rights, ?int $branchId, CarbonImmutable $today, array $forSale): AccessCheck
    {
        $here = $branchId === null
            ? $rights
            : $rights->filter(fn (Entitlement $e): bool => $e->branch_id === $branchId || $e->all_branches);

        // L'offre à renouveler : la dernière prise ici, sinon ailleurs, si elle se vend ici.
        $latest = self::latest($here) ?? self::latest($rights);
        $renew = $latest === null ? null : ($forSale[$latest->offer_code] ?? null);
        $code = $renew?->code;
        $price = $renew?->price;

        $status = fn (Entitlement $e): EntitlementStatus => $e->statusOn($today);

        $active = $here->filter(fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Active);
        if ($active->isNotEmpty()) {
            $open = $active->first(fn (Entitlement $e): bool => $e->endsOn() === null);
            $right = $open ?? self::latest($active);
            $ends = $right?->endsOn();
            [$then, $until] = $ends === null ? [null, null] : self::chained($here, $ends, $today);

            return new AccessCheck(
                AccessVerdict::Allowed,
                $right?->offer_name,
                $ends,
                daysLeft: $ends === null ? null : (int) $today->diffInDays($ends),
                renewOfferCode: $code,
                renewPrice: $price,
                thenOffer: $then,
                thenUntil: $until,
            );
        }

        $paused = $here->first(fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Paused);
        if ($paused !== null) {
            $pausedEnds = $paused->endsOn();
            [$then, $until] = $pausedEnds === null ? [null, null] : self::chained($here, $pausedEnds, $today);

            return new AccessCheck(
                AccessVerdict::Paused,
                $paused->offer_name,
                $pausedEnds,
                pausedUntil: $paused->pauseOn($today)?->ends_on,
                renewOfferCode: $code,
                renewPrice: $price,
                thenOffer: $then,
                thenUntil: $until,
            );
        }

        if ($branchId !== null) {
            $elsewhere = $rights->first(fn (Entitlement $e): bool => in_array($status($e), [EntitlementStatus::Active, EntitlementStatus::Paused], true));
            if ($elsewhere !== null) {
                return new AccessCheck(
                    AccessVerdict::Elsewhere,
                    $elsewhere->offer_name,
                    $elsewhere->endsOn(),
                    elsewhere: $this->branches->names([$elsewhere->branch_id])[$elsewhere->branch_id] ?? '',
                    renewOfferCode: $code,
                    renewPrice: $price,
                );
            }
        }

        $next = $here->filter(fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Scheduled)->sortBy('starts_on')->first();
        if ($next !== null) {
            return new AccessCheck(AccessVerdict::Scheduled, $next->offer_name, $next->endsOn(), startsOn: $next->starts_on, renewOfferCode: $code, renewPrice: $price);
        }

        // Fini ici, ou fini ailleurs quand il n'a jamais rien eu ici.
        $ended = self::latest($here) ?? self::latest($rights);
        $endsOn = $ended?->endsOn();
        if ($ended !== null && $endsOn !== null) {
            return new AccessCheck(AccessVerdict::Expired, $ended->offer_name, $endsOn, daysAgo: (int) $endsOn->diffInDays($today), renewOfferCode: $code, renewPrice: $price);
        }

        return new AccessCheck(AccessVerdict::None, renewOfferCode: $code, renewPrice: $price);
    }

    /**
     * La suite déjà payée qui s'enchaîne sans interruption après ce dernier jour : le nom du premier
     * abonnement qui suit et le dernier jour couvert, ou [null, null].
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return array{0: string|null, 1: CarbonImmutable|null}
     */
    private static function chained(Collection $rights, CarbonImmutable $ends, CarbonImmutable $today): array
    {
        $next = null;
        $until = null;
        $scheduled = $rights->filter(fn (Entitlement $e): bool => $e->kind === OfferKind::Membership && $e->statusOn($today) === EntitlementStatus::Scheduled)->sortBy('starts_on');
        foreach ($scheduled as $e) {
            $last = $until ?? $ends;
            $eEnds = $e->endsOn();
            if ($eEnds === null || $e->starts_on->gt($last->addDay())) {
                break;
            }
            $next ??= $e->offer_name;
            $until = $eEnds->gt($last) ? $eEnds : $last;
        }

        return [$next, $until];
    }

    /**
     * Le droit qui finit le plus tard (un droit sans fin passe devant).
     *
     * @param  Collection<int, Entitlement>  $rights
     */
    private static function latest(Collection $rights): ?Entitlement
    {
        return $rights->sortByDesc(fn (Entitlement $e): int => $e->endsOn()?->getTimestamp() ?? PHP_INT_MAX)->first();
    }
}
