<?php

declare(strict_types=1);

namespace App\Modules\Sales\Journal;

use App\Modules\Sales\Models\Sale;
use App\Support\Clients\ErasureCheck;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Avant d'effacer un client : rien qui lui reste à payer (toutes succursales). Les ventes soldées,
 * elles, restent après l'effacement, pour la comptabilité.
 */
final readonly class SalesErasureCheck implements ErasureCheck
{
    public function blockers(int $personId): array
    {
        $open = Sale::query()->withoutGlobalScope('branch')->with(['payments' => fn ($q) => $q->withoutGlobalScope('branch'), 'refunds' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->where('person_id', $personId)
            ->whereNull('refunded_at')
            ->get()
            ->filter(fn (Sale $sale): bool => $sale->balance()->isPositive());

        $blockers = [];
        // Une ligne par devise : on n'additionne jamais deux monnaies.
        foreach ($open->groupBy('currency') as $sales) {
            /** @var Sale $first */
            $first = $sales->first();
            $due = $sales->reduce(fn (Money $sum, Sale $sale): Money => $sum->plus($sale->balance()), Money::zero($first->currency));
            $blockers[] = Translate::text('sales::sales.erase.due', ['amount' => $due->format(app()->getLocale())]);
        }

        return $blockers;
    }
}
