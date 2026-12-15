<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * La frise de la fiche client : les abonnements d'avant, en cours, en pause et déjà payés, posés
 * sur une échelle de mois, avec aujourd'hui. Deux abonnements qui se chevauchent prennent deux
 * lignes : le chevauchement se voit. Les carnets sont à part, sous la frise.
 *
 * Positions en pour cent de la frise ; celles des pauses en pour cent de leur abonnement.
 */
final readonly class ClientTimeline
{
    /** Combien de mois avant aujourd'hui la frise remonte, au plus. */
    private const int MONTHS_BEFORE = 2;

    /**
     * @param  Collection<int, Entitlement>  $rights  les droits du client, pauses chargées
     * @param  callable(int): CarbonImmutable  $todayFor  aujourd'hui dans la succursale d'un droit
     * @param  list<CarbonImmutable>  $visits  les jours où le client est venu (jour de la succursale)
     * @return array{months: list<array{left: float, label: string}>, today: float, lanes: list<list<array{id: string, name: string, state: string, left: float, width: float, from: CarbonImmutable, to: CarbonImmutable, pauses: list<array{left: float, width: float}>}>>, passes: list<Entitlement>, current: string|null, visits: list<array{left: float, day: CarbonImmutable}>}|null
     */
    public function for(Collection $rights, callable $todayFor, string $locale, array $visits = []): ?array
    {
        $live = $rights->filter(fn (Entitlement $e): bool => $e->cancelled_at === null);
        // Carnets et séances à l'unité encore utilisables ; un carnet vide passe dans l'historique.
        $passes = $live->filter(fn (Entitlement $e): bool => $e->countsSessions() && ! $e->isExhausted()
            && in_array($e->statusOn($todayFor($e->branch_id)), [EntitlementStatus::Active, EntitlementStatus::Scheduled, EntitlementStatus::Paused], true))
            ->sortBy('starts_on')->values();

        $today = $todayFor($live->first()->branch_id ?? 0);
        $floor = $today->subMonthsNoOverflow(self::MONTHS_BEFORE)->startOfMonth();
        $timed = $live->filter(fn (Entitlement $e): bool => in_array($e->kind, [OfferKind::Membership, OfferKind::Trial], true)
            && $e->endsOn() !== null && $e->endsOn()->gte($floor))
            ->sortBy(fn (Entitlement $e): string => $e->starts_on->toDateString().'-'.str_pad((string) $e->id, 10, '0', STR_PAD_LEFT))
            ->values();
        if ($timed->isEmpty()) {
            return $passes->isEmpty() ? null : ['months' => [], 'today' => 0.0, 'lanes' => [], 'passes' => array_values($passes->all()), 'current' => null, 'visits' => []];
        }

        $first = $timed->min(fn (Entitlement $e): string => $e->starts_on->toDateString());
        $from = CarbonImmutable::parse(max((string) $first, $floor->toDateString()))->startOfMonth();
        if ($from->gt($today)) {
            $from = $today->startOfMonth();
        }
        $last = $timed->max(fn (Entitlement $e): string => (string) $e->endsOn()?->toDateString());
        $to = CarbonImmutable::parse(max((string) $last, $today->addMonthNoOverflow()->toDateString()))->endOfMonth()->startOfDay();
        $span = (int) $from->diffInDays($to) + 1;
        $pos = fn (CarbonImmutable $d): float => round(max(0, min($span, (int) $from->diffInDays($d, false))) * 100 / $span, 3);

        $months = [];
        for ($m = $from; $m->lte($to); $m = $m->addMonthNoOverflow()) {
            $label = $m->settings(['locale' => $locale])->isoFormat($m->month === 1 || $m->equalTo($from) ? 'MMM YYYY' : 'MMM');
            $months[] = ['left' => $pos($m), 'label' => $label];
        }

        $lanes = [];
        $laneEnds = [];
        $current = null;
        foreach ($timed as $e) {
            $ends = $e->endsOn();
            if ($ends === null) {
                continue;
            }
            $start = $e->starts_on->lt($from) ? $from : $e->starts_on;
            $state = match ($e->statusOn($todayFor($e->branch_id))) {
                EntitlementStatus::Active => 'current',
                EntitlementStatus::Paused => 'paused',
                EntitlementStatus::Scheduled => 'next',
                default => 'past',
            };
            if (in_array($state, ['current', 'paused'], true) || ($current === null && $state === 'next')) {
                $current ??= $e->public_id;
            }
            $days = (int) $start->diffInDays($ends) + 1;
            $pauses = [];
            foreach ($e->pauses as $pause) {
                if ($pause->ends_on->lt($start)) {
                    continue;
                }
                $a = $pause->starts_on->lt($start) ? $start : $pause->starts_on;
                $pauses[] = [
                    'left' => round((int) $start->diffInDays($a) * 100 / $days, 3),
                    'width' => round(((int) $a->diffInDays($pause->ends_on) + 1) * 100 / $days, 3),
                ];
            }
            $segment = [
                'id' => $e->public_id,
                'name' => $e->offer_name,
                'state' => $state,
                'left' => $pos($start),
                'width' => round($days * 100 / $span, 3),
                'from' => $e->starts_on,
                'to' => $ends,
                'pauses' => $pauses,
            ];
            // Première ligne libre : deux abonnements qui se chevauchent ne se cachent pas l'un l'autre.
            $lane = 0;
            while (isset($laneEnds[$lane]) && $laneEnds[$lane]->gte($e->starts_on)) {
                $lane++;
            }
            $laneEnds[$lane] = $ends;
            $lanes[$lane][] = $segment;
        }

        // Les venues, un trait par jour, sous les abonnements : on voit qui vient et qui décroche.
        $marks = [];
        foreach ($visits as $day) {
            $key = $day->toDateString();
            if (! isset($marks[$key]) && $day->gte($from) && $day->lte($to)) {
                $marks[$key] = ['left' => round(((int) $from->diffInDays($day->startOfDay()) + 0.5) * 100 / $span, 3), 'day' => $day->startOfDay()];
            }
        }
        ksort($marks);

        return [
            'months' => $months,
            'today' => $pos($today),
            'lanes' => array_values($lanes),
            'passes' => array_values($passes->all()),
            'current' => $current,
            'visits' => array_values($marks),
        ];
    }
}
