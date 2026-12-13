<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\SalesToday;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueil du gérant : l'encaissé heure par heure, comparé au même jour des semaines passées.
 */
final class HomeHourly extends Component
{
    /** Heures toujours montrées, même sans vente (une journée de club type). */
    private const int FIRST_HOUR = 6;

    private const int LAST_HOUR = 21;

    public function render(SalesToday $today, BranchContext $context, BranchClock $clock): View
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return view('sales::livewire.home-hourly', ['bars' => [], 'max' => 0, 'hasUsual' => false, 'weekday' => '', 'empty' => true]);
        }

        $data = $today->hourly($branchId);
        $usual = $data['usual'];

        $active = array_keys(array_filter($data['today'], fn (int $v): bool => $v !== 0));
        if ($usual !== null) {
            $active = [...$active, ...array_keys(array_filter($usual, fn (int $v): bool => $v !== 0))];
        }
        $first = min([self::FIRST_HOUR, ...$active]);
        $last = max([self::LAST_HOUR, $data['now'], ...$active]);

        $locale = app()->getLocale();
        $bars = [];
        $max = 0;
        for ($hour = $first; $hour <= $last; $hour++) {
            $value = $hour <= $data['now'] ? $data['today'][$hour] : null;
            $usualValue = $usual[$hour] ?? null;
            $max = max($max, $value ?? 0, $usualValue ?? 0);
            $bars[] = [
                'hour' => $hour,
                'label' => $locale === 'fr' ? $hour.' h' : sprintf('%02d:00', $hour),
                'value' => $value,
                'usual' => $usualValue,
                'valueText' => $value === null ? null : Money::of($value, $data['currency'])->format($locale),
                'usualText' => $usualValue === null ? null : Money::of($usualValue, $data['currency'])->format($locale),
                'current' => $hour === $data['now'],
            ];
        }

        return view('sales::livewire.home-hourly', [
            'bars' => $bars,
            'max' => $max,
            'hasUsual' => $usual !== null,
            'weekday' => CarbonImmutable::now($clock->timezone($branchId))->settings(['locale' => $locale])->isoFormat('dddd'),
            'empty' => $max === 0,
        ]);
    }
}
