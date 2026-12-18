<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\AccessBlockInfo;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Le droit d'accès de clients dans une succursale, aujourd'hui : actif, en pause, abonné ailleurs,
 * carnet vide, pas encore commencé ou expiré, avec l'offre à revendre pour renouveler. Un droit
 * « toutes succursales » vaut partout ; une séance à l'unité ne vaut que le jour où elle sert ;
 * les droits annulés ne comptent pas. Un accès bloqué par le gérant passe devant tout le reste,
 * dans toutes les succursales.
 */
final readonly class AccessChecks implements ClientAccess
{
    public function __construct(
        private Branches $branches,
        private Offers $offers,
        private StaffDirectory $staff,
        private DoorRules $door,
    ) {}

    public function for(array $personIds, ?int $branchId): array
    {
        if ($personIds === []) {
            return [];
        }

        $timezone = ($branchId === null ? null : $this->branches->timezone($branchId)) ?? (string) config('app.timezone');
        // Même représentation que les colonnes date : minuit, fuseau de l'application.
        $today = CarbonImmutable::parse(CarbonImmutable::now($timezone)->toDateString(), (string) config('app.timezone'));

        $rights = Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with('pauses')
            ->whereIn('person_id', $personIds)
            ->whereNull('cancelled_at')
            ->get()
            ->groupBy('person_id');
        $blocks = AccessBlock::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $personIds)
            ->whereNull('lifted_at')
            ->orderBy('id')
            ->get()
            ->keyBy('person_id');
        if ($rights->isEmpty() && $blocks->isEmpty()) {
            return [];
        }

        /** @var array<string, OfferSummary> $forSale offres en vente ici, par code */
        $forSale = [];
        if ($branchId !== null) {
            foreach ($this->offers->forBranch($branchId, app()->getLocale()) as $offer) {
                $forSale[$offer->code] = $offer;
            }
        }

        // Heures d'accès et visites ailleurs : lues une fois pour tous les droits.
        $all = $rights->flatten(1);
        /** @var Collection<int, Entitlement> $all */
        $rules = $this->door->for($all);
        $local = CarbonImmutable::now($timezone);
        $visits = [];
        if ($branchId !== null) {
            $away = $all->filter(fn (Entitlement $e): bool => $e->branch_id !== $branchId && DoorRules::visits($e, $rules) > 0);
            $visits = $this->door->visitsUsed(array_values($away->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()), $branchId);
        }

        $checks = [];
        foreach ($rights as $personId => $own) {
            $checks[(int) $personId] = $this->check($own->values(), $branchId, $today, $forSale, $rules, $local, $visits);
        }

        if ($blocks->isNotEmpty()) {
            $names = $this->staff->names(array_values(array_filter($blocks->pluck('blocked_by')->all(), 'is_int')));
            $branchNames = $this->branches->names(array_values(array_unique($blocks->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all())));
            foreach ($blocks as $personId => $block) {
                $checks[(int) $personId] = ($checks[(int) $personId] ?? new AccessCheck(AccessVerdict::None))->blocked(new AccessBlockInfo(
                    $block->reason->label(),
                    $block->reason->advice(),
                    $block->blocked_by === null ? null : ($names[$block->blocked_by] ?? null),
                    $block->created_at->setTimezone($timezone),
                    $branchNames[$block->branch_id] ?? '',
                ));
            }
        }

        return $checks;
    }

    /**
     * @param  Collection<int, Entitlement>  $all
     * @param  array<string, OfferSummary>  $forSale
     * @param  array<string, OfferAccess>  $rules  heures d'accès et visites, par code de durée
     * @param  array<int, int>  $visits  visites ailleurs déjà faites ce mois-ci, par droit
     */
    private function check(Collection $all, ?int $branchId, CarbonImmutable $today, array $forSale, array $rules, CarbonImmutable $now, array $visits): AccessCheck
    {
        // Une séance à l'unité ne vaut que pour son jour, tant qu'elle n'a pas servi : elle ouvre la
        // porte, mais ne fait ni « expiré » ni « à renouveler ».
        $singles = $all->filter(fn (Entitlement $e): bool => $e->kind === OfferKind::Single);
        $rights = $all->reject(fn (Entitlement $e): bool => $e->kind === OfferKind::Single)->values();
        $local = fn (Collection $list): Collection => $branchId === null
            ? $list
            : $list->filter(fn (Entitlement $e): bool => $e->branch_id === $branchId || $e->all_branches);
        $here = $local($rights);

        // L'offre à renouveler : la dernière prise ici, sinon ailleurs, si elle se vend ici.
        $latest = self::latest($here) ?? self::latest($rights);
        $renew = $latest === null ? null : ($forSale[$latest->offer_code] ?? null);
        $code = $renew?->code;
        $price = $renew?->price;

        $status = fn (Entitlement $e): EntitlementStatus => $e->statusOn($today);
        $live = fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Active;

        // Un abonnement en cours passe devant les carnets : il ouvre la porte sans rien décompter.
        // Hors de ses heures d'accès, un droit valable n'ouvre pas (verdict « hors horaires »).
        $valid = $here->filter(fn (Entitlement $e): bool => $live($e) && ! $e->isExhausted());
        $active = $valid->filter(fn (Entitlement $e): bool => DoorRules::opens($e, $rules, $now));
        $members = $active->filter(fn (Entitlement $e): bool => $e->kind === OfferKind::Membership);
        if ($members->isNotEmpty()) {
            $open = $members->first(fn (Entitlement $e): bool => $e->endsOn() === null);
            $right = $open ?? self::latest($members);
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
                guests: $right === null ? 0 : DoorRules::guests($right, $rules),
            );
        }

        // Sinon le carnet qui sera entamé à l'entrée : celui qui finit le plus tôt.
        $pass = RecordEntry::byEnd($active)->first() ?? $local($singles)->first(fn (Entitlement $e): bool => $live($e) && ! $e->isExhausted());
        if ($pass !== null) {
            $ends = $pass->endsOn();

            return new AccessCheck(
                AccessVerdict::Allowed,
                $pass->offer_name,
                $ends,
                daysLeft: $ends === null || $pass->kind === OfferKind::Single ? null : (int) $today->diffInDays($ends),
                renewOfferCode: $code,
                renewPrice: $price,
                sessionsLeft: $pass->sessionsLeft(),
                sessionsTotal: $pass->sessionsBought(),
                single: $pass->kind === OfferKind::Single,
                guests: DoorRules::guests($pass, $rules),
            );
        }

        // Valable, mais pas à cette heure : la formule et ses heures, pour vendre une séance ou
        // laisser entrer.
        $closed = $valid->sortBy(fn (Entitlement $e): int => $e->kind === OfferKind::Membership ? 0 : 1)->first();
        if ($closed !== null) {
            return new AccessCheck(
                AccessVerdict::OffHours,
                $closed->offer_name,
                $closed->endsOn(),
                daysLeft: $closed->endsOn() === null ? null : (int) $today->diffInDays($closed->endsOn()),
                renewOfferCode: $code,
                renewPrice: $price,
                sessionsLeft: $closed->sessionsLeft(),
                sessionsTotal: $closed->sessionsBought(),
                hours: ($rules[$closed->offer_code] ?? null)?->describe(),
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

        // Un carnet encore valable mais sans séance : refusé, avec « Vendre un carnet ».
        $empty = RecordEntry::byEnd($here->filter(fn (Entitlement $e): bool => $live($e) && $e->isExhausted()))->first();
        if ($empty !== null) {
            return new AccessCheck(
                AccessVerdict::Exhausted,
                $empty->offer_name,
                $empty->endsOn(),
                renewOfferCode: $code,
                renewPrice: $price,
                sessionsLeft: 0,
                sessionsTotal: $empty->sessionsBought(),
            );
        }

        if ($branchId !== null) {
            // Abonné ailleurs : une visite du mois s'il lui en reste (et à ses heures), sinon refusé.
            $away = $rights->filter(fn (Entitlement $e): bool => $live($e) && ! $e->isExhausted());
            $visit = $away->first(fn (Entitlement $e): bool => DoorRules::visits($e, $rules) > ($visits[$e->id] ?? 0) && DoorRules::opens($e, $rules, $now));
            if ($visit !== null) {
                $ends = $visit->endsOn();

                return new AccessCheck(
                    AccessVerdict::Allowed,
                    $visit->offer_name,
                    $ends,
                    daysLeft: $ends === null ? null : (int) $today->diffInDays($ends),
                    elsewhere: $this->branches->names([$visit->branch_id])[$visit->branch_id] ?? '',
                    sessionsLeft: $visit->kind === OfferKind::Membership ? null : $visit->sessionsLeft(),
                    sessionsTotal: $visit->kind === OfferKind::Membership ? null : $visit->sessionsBought(),
                    visit: true,
                    visitsUsed: $visits[$visit->id] ?? 0,
                    visitsAllowed: DoorRules::visits($visit, $rules),
                    guests: DoorRules::guests($visit, $rules),
                );
            }
            $elsewhere = $away->first() ?? $rights->first(fn (Entitlement $e): bool => $status($e) === EntitlementStatus::Paused);
            if ($elsewhere !== null) {
                $allowed = DoorRules::visits($elsewhere, $rules);

                return new AccessCheck(
                    AccessVerdict::Elsewhere,
                    $elsewhere->offer_name,
                    $elsewhere->endsOn(),
                    elsewhere: $this->branches->names([$elsewhere->branch_id])[$elsewhere->branch_id] ?? '',
                    renewOfferCode: $code,
                    renewPrice: $price,
                    visitsUsed: $allowed > 0 ? ($visits[$elsewhere->id] ?? 0) : null,
                    visitsAllowed: $allowed > 0 ? $allowed : null,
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
