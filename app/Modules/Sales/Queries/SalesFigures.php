<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Support\Home\Figure;
use App\Support\Home\FigureSource;
use Carbon\CarbonImmutable;

/**
 * Chiffres des ventes pour les accueils : l'argent encaissé (remboursements déduits) et le
 * nombre de ventes gardées.
 */
final readonly class SalesFigures implements FigureSource
{
    public function __construct(private Settings $settings) {}

    public function figures(int $branchId, CarbonImmutable $from, CarbonImmutable $to, bool $flowsOnly = false): array
    {
        $currency = (string) $this->settings->get('organization.currency', $branchId);

        $cashed = (int) SalePayment::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('currency', $currency)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->sum('amount_minor');

        $sales = Sale::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereNull('refunded_at')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->count();

        return [
            new Figure('sales.cashed', 'sales::sales.home.figure_cashed', $cashed, $currency, 10),
            new Figure('sales.count', 'sales::sales.home.figure_sales', $sales, null, 20),
        ];
    }
}
