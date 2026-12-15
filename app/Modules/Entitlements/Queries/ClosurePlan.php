<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ce qu'une fermeture exceptionnelle rend à chaque abonnement de la succursale : les jours fermés
 * qu'il couvrait, hors pauses (en pause, le client ne perd rien). Les carnets ne changent pas.
 *
 * Un abonnement qui finissait pendant la fermeture recule jusqu'après elle : on compte les jours
 * fermés jusqu'à la nouvelle fin, tant que ce compte grandit. Ceux déjà payés « à la suite »
 * reculent avec lui (ShiftFollowing) et ne gagnent rien de plus s'ils sortent de la fermeture.
 */
final readonly class ClosurePlan
{
    /** Assez loin pour rattraper un abonnement prolongé par de longues pauses. */
    private const int LOOKBACK_DAYS = 400;

    public function __construct(private BranchToday $today) {}

    /**
     * Les abonnements qui peuvent couvrir ces jours, client par client, du plus ancien au plus récent.
     *
     * @return Collection<int, Entitlement>
     */
    public function candidates(int $branchId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('base_ends_on')
            ->whereDate('starts_on', '<=', $to->toDateString())
            ->whereDate('base_ends_on', '>=', $from->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->orderBy('person_id')
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get()
            ->filter(fn (Entitlement $e): bool => $e->endsOn() !== null && $e->endsOn()->gte($from))
            ->values();
    }

    /**
     * Combien d'abonnements gagnent des jours, et combien chacun (du moins au plus). Les
     * abonnements « à la suite » sont décalés comme ils le seront, sans rien écrire.
     *
     * @return array{rights: int, min: int, max: int}
     */
    public function preview(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = $this->today->handle($branchId);
        $plan = [];
        foreach ($this->candidates($branchId, $from, $to)->groupBy('person_id') as $rights) {
            /** @var array<int, int> $shift */
            $shift = [];
            foreach ($rights as $right) {
                $moved = $shift[$right->id] ?? 0;
                $end = $right->endsOn();
                if ($end === null) {
                    continue;
                }
                $pauses = $right->pauses->map(fn (EntitlementPause $p): array => [$p->starts_on->addDays($moved), $p->ends_on->addDays($moved)])->all();
                $days = self::closedDays($right->starts_on->addDays($moved), $end->addDays($moved), $pauses, $from, $to);
                if ($days > 0) {
                    $plan[] = $days;
                }
                // Ceux qui l'attendent « à la suite » (pas encore commencés) bougent d'autant.
                foreach ($rights as $next) {
                    if ($next->id !== $right->id && $next->starts_on->equalTo($end->addDay()) && $next->starts_on->gt($today)) {
                        $shift[$next->id] = ($shift[$next->id] ?? 0) + $moved + $days;
                    }
                }
            }
        }

        return ['rights' => count($plan), 'min' => $plan === [] ? 0 : min($plan), 'max' => $plan === [] ? 0 : max($plan)];
    }

    /** Les jours à rendre à cet abonnement, tel qu'il est maintenant. */
    public static function daysFor(Entitlement $right, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $end = $right->endsOn();
        if ($right->kind !== OfferKind::Membership || $end === null || $right->cancelled_at !== null) {
            return 0;
        }

        return self::closedDays($right->starts_on, $end, $right->pauses->map(fn (EntitlementPause $p): array => [$p->starts_on, $p->ends_on])->all(), $from, $to);
    }

    /**
     * Jours fermés couverts entre $start et $end reculé d'autant, hors pauses : on recule la fin
     * du nombre trouvé, on recompte, jusqu'à ce que le compte ne bouge plus.
     *
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $pauses
     */
    public static function closedDays(CarbonImmutable $start, CarbonImmutable $end, array $pauses, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $days = 0;
        while (true) {
            $count = 0;
            $stop = $end->addDays($days)->min($to);
            for ($day = $start->max($from); $day->lte($stop); $day = $day->addDay()) {
                $paused = false;
                foreach ($pauses as [$pauseFrom, $pauseTo]) {
                    if ($day->betweenIncluded($pauseFrom, $pauseTo)) {
                        $paused = true;
                        break;
                    }
                }
                $count += $paused ? 0 : 1;
            }
            if ($count <= $days) {
                return $days;
            }
            $days = $count;
        }
    }
}
