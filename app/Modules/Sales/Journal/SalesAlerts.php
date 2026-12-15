<?php

declare(strict_types=1);

namespace App\Modules\Sales\Journal;

use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchCodes;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AlertSource;
use App\Support\Clients\ClientAlert;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * En tête de fiche : ce que le client doit encore (ventes non soldées, toutes succursales), et
 * « Encaisser » sur la plus ancienne quand elle est de la succursale regardée.
 */
final readonly class SalesAlerts implements AlertSource
{
    public function __construct(
        private BranchCodes $codes,
        private BranchContext $context,
    ) {}

    public function alerts(int $personId): array
    {
        $locale = app()->getLocale();
        $open = Sale::query()->withoutGlobalScope('branch')->with(['payments' => fn ($q) => $q->withoutGlobalScope('branch'), 'refunds' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->where('person_id', $personId)
            ->whereNull('refunded_at')
            ->oldest('created_at')->oldest('id')
            ->get()
            ->filter(fn (Sale $sale): bool => $sale->balance()->isPositive())
            ->values();
        if ($open->isEmpty()) {
            return [];
        }

        $alerts = [];
        // Une ligne par devise : on n'additionne jamais deux monnaies.
        foreach ($open->groupBy('currency') as $sales) {
            /** @var Sale $first */
            $first = $sales->first();
            $due = $sales->reduce(fn (Money $sum, Sale $sale): Money => $sum->plus($sale->balance()), Money::zero($first->currency));
            $current = $this->context->id();
            $here = $current === null || $current === $first->branch_id;
            $alerts[] = new ClientAlert(
                'warning',
                'wallet',
                Translate::text('sales::sales.alerts.due', ['amount' => $due->format($locale)]),
                $sales->count() === 1
                    ? Translate::text('sales::sales.alerts.one', [
                        'reference' => $first->reference($this->codes->code($first->branch_id)),
                        'date' => $first->created_at->settings(['locale' => $locale])->isoFormat('D MMM'),
                    ])
                    : trans_choice('sales::sales.alerts.many', $sales->count(), ['count' => $sales->count()]),
                $here ? Translate::text('sales::sales.alerts.collect') : null,
                $here ? route('sales.show', $first->public_id) : null,
            );
        }

        return $alerts;
    }
}
