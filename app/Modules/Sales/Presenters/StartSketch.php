<?php

declare(strict_types=1);

namespace App\Modules\Sales\Presenters;

use App\Support\Offers\HolderStanding;
use Carbon\CarbonImmutable;

/**
 * Le petit schéma sous « Commence » : ce que le client a déjà payé (gris), le nouvel abonnement
 * (orange), les jours perdus (hachurés) ou non couverts (pointillés), et aujourd'hui. Positions en
 * pour cent d'une échelle qui va d'un peu avant aujourd'hui à la fin la plus lointaine. Pour un
 * changement de formule, ce qui est payé s'arrête hier et la suite devient l'avoir (vert).
 */
final readonly class StartSketch
{
    /**
     * @param  array{0: string, 1: string}|null  $gap
     * @return array{today: float, paid: list<array{left: float, width: float, label: string}>, lost: list<array{left: float, width: float}>, credit: list<array{left: float, width: float}>, gap: array{left: float, width: float}|null, next: array{left: float, width: float, label: string}}|null
     */
    public static function of(?HolderStanding $standing, string $today, string $start, ?string $end, ?array $gap, string $paidLabel, string $nextLabel, bool $change = false): ?array
    {
        if ($end === null) {
            return null;
        }
        $periods = $standing->coverage ?? [];
        $first = $periods === [] ? $today : min($periods[0][0], $start);
        $last = max($end, $standing->coveredUntil ?? $end);
        $from = CarbonImmutable::parse($first);
        // Un abonnement déjà en cours depuis longtemps ne mange pas le schéma : on montre un mois avant.
        $floor = CarbonImmutable::parse($today)->subDays(30);
        if ($from->lt($floor)) {
            $from = $floor;
        }
        $span = max(1, (int) $from->diffInDays(CarbonImmutable::parse($last)) + 1);
        $pos = fn (string $day): float => round(max(0, (int) $from->diffInDays(CarbonImmutable::parse($day), false)) * 100 / $span, 2);
        $width = fn (string $a, string $b): float => round(max(1, (int) CarbonImmutable::parse(max($a, $from->toDateString()))->diffInDays(CarbonImmutable::parse($b)) + 1) * 100 / $span, 2);

        $paid = [];
        $lost = [];
        $credit = [];
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
        foreach ($periods as $i => [$a, $b]) {
            $label = $i === array_key_last($periods) ? $paidLabel : '';
            if ($change && $b >= $today) {
                // Changement de formule : payé jusqu'à hier, le reste part en avoir.
                if ($a <= $yesterday) {
                    $paid[] = ['left' => $pos($a), 'width' => $width($a, $yesterday), 'label' => $label];
                }
                $c = max($a, $today);
                $credit[] = ['left' => $pos($c), 'width' => $width($c, $b)];

                continue;
            }
            $paid[] = ['left' => $pos($a), 'width' => $width($a, $b), 'label' => $label];
            if ($b >= $start && $a <= $end) {
                $o = max($a, $start);
                $lost[] = ['left' => $pos($o), 'width' => $width($o, min($b, $end))];
            }
        }

        return [
            'today' => $pos($today),
            'paid' => $paid,
            'lost' => $lost,
            'credit' => $credit,
            'gap' => $gap === null ? null : ['left' => $pos($gap[0]), 'width' => $width($gap[0], $gap[1])],
            'next' => ['left' => $pos($start), 'width' => $width($start, $end), 'label' => $nextLabel],
        ];
    }
}
