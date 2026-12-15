<?php

declare(strict_types=1);

namespace App\Modules\Sales\Journal;

use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AlertSource;
use App\Support\Clients\ClientAlert;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * En tête de fiche : son ardoise ouverte (ce qu'il doit, depuis quand, rappel envoyé ou non), puis
 * ce que le client doit encore sur ses autres ventes (toutes succursales), et « Encaisser » sur la
 * plus ancienne quand elle est de la succursale regardée.
 */
final readonly class SalesAlerts implements AlertSource
{
    public function __construct(
        private BranchCodes $codes,
        private BranchContext $context,
        private Tabs $tabs,
        private TabRules $rules,
        private TabStatement $statement,
        private BranchClock $clock,
    ) {}

    public function alerts(int $personId): array
    {
        $locale = app()->getLocale();
        $alerts = $this->tabs($personId, $locale);
        // Les ventes sur l'ardoise sont dans le bandeau de l'ardoise, pas ici.
        $open = Sale::query()->withoutGlobalScope('branch')->with(['payments' => fn ($q) => $q->withoutGlobalScope('branch'), 'refunds' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->where('person_id', $personId)
            ->whereNull('refunded_at')
            ->whereNull('tab_id')
            ->oldest('created_at')->oldest('id')
            ->get()
            ->filter(fn (Sale $sale): bool => $sale->balance()->isPositive())
            ->values();
        if ($open->isEmpty()) {
            return $alerts;
        }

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

    /**
     * « Ardoise : 5 800 F à régler », ouverte depuis quand, et si le client a eu son rappel par
     * e-mail. Plus orange une fois le délai de rappel passé.
     *
     * @return list<ClientAlert>
     */
    private function tabs(int $personId, string $locale): array
    {
        $alerts = [];
        $current = $this->context->id();
        foreach ($this->tabs->forPeople([$personId]) as $tab) {
            $due = $tab->due();
            if (! $due->isPositive()) {
                continue;
            }
            $age = $this->statement->age($tab);
            $late = $age >= $this->rules->remindDays($tab->branch_id);
            $here = $current === null || $current === $tab->branch_id;
            $detail = [trans_choice('sales::sales.alerts.tab_since', $age, ['count' => $age, 'date' => $this->statement->opened($tab, $locale)])];
            if ($tab->reminded_at !== null) {
                $detail[] = __('sales::sales.alerts.tab_reminded', ['date' => $tab->reminded_at->setTimezone($this->clock->timezone($tab->branch_id))->settings(['locale' => $locale])->isoFormat('D MMM')]);
            } elseif ($late) {
                $detail[] = __('sales::sales.alerts.tab_no_email');
            }
            $alerts[] = new ClientAlert(
                $late ? 'warning' : 'info',
                'notebook-pen',
                Translate::text('sales::sales.alerts.tab_due', ['amount' => $due->format($locale)]),
                implode(' · ', $detail),
                $here ? Translate::text('sales::sales.alerts.tab_open') : null,
                $here ? route('tabs.index', ['ardoise' => $tab->public_id]) : null,
            );
        }

        return $alerts;
    }
}
