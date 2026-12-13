<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Data\FigureView;
use App\Modules\Shell\Enums\Period;
use App\Support\Home\Figure;
use App\Support\Home\HomeRegistry;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Les chiffres des accueils, rassemblés depuis tous les modules et comparés au même moment
 * d'une période habituelle.
 *
 * Le « jour habituel » est la moyenne du même jour des 4 semaines passées, à la même heure, en
 * ne gardant que les semaines où le club a eu de l'activité : une installation neuve ou un jour
 * de fermeture ne faussent pas la comparaison.
 */
final readonly class HomeFigures
{
    public function __construct(
        private HomeRegistry $registry,
        private Branches $branches,
    ) {}

    /**
     * Chiffres d'une ou plusieurs succursales (additionnés), dans l'ordre des modules.
     *
     * @param  list<int>  $branchIds
     * @return list<FigureView>
     */
    public function for(array $branchIds, Period $period): array
    {
        /** @var array<string, Figure> $current */
        $current = [];
        /** @var array<int, array<string, int>> $windows */
        $windows = [];

        foreach ($branchIds as $branchId) {
            $now = CarbonImmutable::now($this->timezone($branchId));

            foreach ($this->collect($branchId, $period->start($now), $now, false) as $figure) {
                $current[$figure->key] = isset($current[$figure->key])
                    ? $figure->withValue($current[$figure->key]->value + $figure->value)
                    : $figure;
            }

            foreach ($period->comparisons($now) as $index => [$from, $to]) {
                foreach ($this->collect($branchId, $from, $to, true) as $figure) {
                    $windows[$index][$figure->key] = ($windows[$index][$figure->key] ?? 0) + $figure->value;
                }
            }
        }

        // Seules les périodes passées où il s'est passé quelque chose font l'habituel.
        $active = array_values(array_filter($windows, fn (array $w): bool => array_sum(array_map('abs', $w)) !== 0));

        usort($current, fn (Figure $a, Figure $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        $locale = app()->getLocale();

        return array_map(function (Figure $figure) use ($active, $locale): FigureView {
            $usual = null;
            if ($figure->comparable && $active !== []) {
                $usual = intdiv(array_sum(array_map(fn (array $w): int => $w[$figure->key] ?? 0, $active)), count($active));
            }

            return new FigureView(
                $figure,
                Translate::text($figure->label),
                self::format($figure->value, $figure->currency, $locale),
                $usual,
                $usual === null ? null : self::format($usual, $figure->currency, $locale),
                $usual === null || $usual === 0 ? null : (int) round(($figure->value - $usual) / abs($usual) * 100),
            );
        }, $current);
    }

    public static function format(int $value, ?string $currency, string $locale): string
    {
        return $currency === null
            ? number_format($value, 0, '', $locale === 'en' || $locale === 'zh' ? ',' : "\u{202F}")
            : Money::of($value, $currency)->format($locale);
    }

    /** @return list<Figure> */
    private function collect(int $branchId, CarbonImmutable $from, CarbonImmutable $to, bool $flowsOnly): array
    {
        $figures = [];
        foreach ($this->registry->figureSources() as $source) {
            foreach ($source->figures($branchId, $from->utc(), $to->utc(), $flowsOnly) as $figure) {
                $figures[] = $figure;
            }
        }

        return $figures;
    }

    private function timezone(int $branchId): string
    {
        return $this->branches->timezone($branchId) ?? (string) config('app.timezone');
    }
}
