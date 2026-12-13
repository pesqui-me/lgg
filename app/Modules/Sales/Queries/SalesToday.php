<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Les ventes de la journée vues de l'accueil : ce que la personne a fait, et l'encaissé heure
 * par heure comparé au même jour des semaines passées.
 */
final readonly class SalesToday
{
    /** Semaines passées qui font « le jour habituel ». */
    public const int USUAL_WEEKS = 4;

    public function __construct(
        private BranchClock $clock,
        private Settings $settings,
    ) {}

    /**
     * Ventes faites et argent encaissé par cette personne aujourd'hui, dans cette succursale.
     *
     * @return array{sales: int, cashed: Money}
     */
    public function mine(int $staffId, int $branchId): array
    {
        [$from, $to] = $this->clock->dayRange($this->clock->today($branchId), $branchId);
        $currency = (string) $this->settings->get('organization.currency', $branchId);

        $sales = Sale::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)->where('created_by', $staffId)->whereNull('refunded_at')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->count();

        $cashed = (int) SalePayment::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)->where('created_by', $staffId)->where('currency', $currency)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->sum('amount_minor');

        return ['sales' => $sales, 'cashed' => Money::of($cashed, $currency)];
    }

    /**
     * Encaissé par heure locale : aujourd'hui, et la moyenne du même jour sur les semaines passées
     * qui ont eu des ventes (null s'il n'y en a aucune).
     *
     * @return array{currency: string, today: array<int, int>, usual: array<int, int>|null, now: int}
     */
    public function hourly(int $branchId): array
    {
        $timezone = $this->clock->timezone($branchId);
        $currency = (string) $this->settings->get('organization.currency', $branchId);
        $now = CarbonImmutable::now($timezone);
        $day = $now->startOfDay();

        $today = $this->buckets($branchId, $currency, $day, $timezone);

        $weeks = [];
        for ($week = 1; $week <= self::USUAL_WEEKS; $week++) {
            $buckets = $this->buckets($branchId, $currency, $day->subWeeks($week), $timezone);
            if (array_sum($buckets) !== 0) {
                $weeks[] = $buckets;
            }
        }

        $usual = null;
        if ($weeks !== []) {
            $usual = array_fill(0, 24, 0);
            foreach ($weeks as $buckets) {
                foreach ($buckets as $hour => $amount) {
                    $usual[$hour] += $amount;
                }
            }
            $usual = array_map(fn (int $sum): int => intdiv($sum, count($weeks)), $usual);
        }

        return ['currency' => $currency, 'today' => $today, 'usual' => $usual, 'now' => $now->hour];
    }

    /** @return array<int, int> encaissé par heure (0 à 23) */
    private function buckets(int $branchId, string $currency, CarbonImmutable $localDay, string $timezone): array
    {
        $buckets = array_fill(0, 24, 0);

        $payments = SalePayment::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)->where('currency', $currency)
            ->where('created_at', '>=', $localDay->utc())->where('created_at', '<', $localDay->addDay()->utc())
            ->get(['amount_minor', 'created_at']);

        foreach ($payments as $payment) {
            $buckets[$payment->created_at->setTimezone($timezone)->hour] += $payment->amount_minor;
        }

        return $buckets;
    }
}
