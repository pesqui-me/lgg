<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Events\TabLimitReached;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\BranchClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * L'accueil n'a pas pu mettre un produit sur une ardoise (plafond) : le gérant est prévenu, une
 * fois par jour et par ardoise (à chaque fois quand l'ardoise n'existe pas encore).
 */
final readonly class ReportTabLimit
{
    public function __construct(
        private Clients $clients,
        private BranchClock $clock,
    ) {}

    /** Vrai si le gérant est prévenu cette fois-ci. */
    public function handle(?SaleTab $tab, int $personId, int $branchId, Money $due, Money $limit, Money $amount, ?int $by = null): bool
    {
        if ($tab !== null) {
            $dayStart = CarbonImmutable::parse($this->clock->today($branchId), $this->clock->timezone($branchId))->utc();
            $claimed = SaleTab::query()->withoutGlobalScope('branch')->whereKey($tab->id)
                ->where(fn ($q) => $q->whereNull('alerted_at')->orWhere('alerted_at', '<', $dayStart))
                ->update(['alerted_at' => CarbonImmutable::now()]);
            if ($claimed === 0) {
                return false;
            }
        }
        $locale = (string) config('app.locale');
        TabLimitReached::dispatch(
            $branchId,
            $this->clients->findById($personId)->name ?? '',
            $due->format($locale),
            $limit->format($locale),
            $amount->format($locale),
            $due->amountMinor,
            route('tabs.index', $tab !== null ? ['ardoise' => $tab->public_id] : [], false),
            $by,
        );

        return true;
    }
}
