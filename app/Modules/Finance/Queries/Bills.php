<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Data\Bill;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Models\RecurringSkip;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Les échéances des dépenses qui reviennent : payées (une dépense non annulée), demandées (une demande
 * en attente ou accordée), sautées, en retard, bientôt (dans le délai du rappel) ou plus tard.
 */
final readonly class Bills
{
    public function __construct(private FinanceRules $rules, private Branches $branches) {}

    /**
     * Les échéances de ce mois pour les dépenses qui reviennent visibles (scope de salle appliqué).
     *
     * @return Collection<int, Bill>
     */
    public function month(CarbonImmutable $month, ?CarbonImmutable $now = null): Collection
    {
        $month = $month->startOfMonth();
        $recurrings = Recurring::query()->with(['account', 'category.parent'])
            ->where(fn ($q) => $q->whereNull('archived_at')->orWhere('archived_at', '>=', $month))
            ->orderBy('day')->orderBy('id')->get()
            ->filter(fn (Recurring $r): bool => $r->dueIn($month))->values();

        // Une dépense arrêtée ne laisse que ce qui a déjà été fait ce mois-là (payée, demandée, sautée).
        return $this->bills($recurrings, $month, $now)
            ->reject(fn (Bill $b): bool => $b->recurring->isArchived() && $b->open())->values();
    }

    /**
     * @param  Collection<int, Recurring>  $recurrings
     * @return Collection<int, Bill>
     */
    public function bills(Collection $recurrings, CarbonImmutable $month, ?CarbonImmutable $now = null): Collection
    {
        $ids = $recurrings->map(fn (Recurring $r): int => $r->id)->all();
        $day = $month->toDateString();
        $expenses = Expense::query()->withoutGlobalScope('branch')->with('cancellation')->whereIn('recurring_id', $ids)->whereDate('recurring_month', $day)
            ->get()->reject(fn (Expense $e): bool => $e->isCancelled())->keyBy('recurring_id');
        $requests = ExpenseRequest::query()->withoutGlobalScope('branch')->with(['approval', 'expense'])->whereIn('recurring_id', $ids)->whereDate('recurring_month', $day)
            ->get()->filter(fn (ExpenseRequest $r): bool => in_array($r->state(), ['pending', 'granted'], true))->keyBy('recurring_id');
        $skips = RecurringSkip::query()->whereIn('recurring_id', $ids)->whereDate('month', $day)->get()->keyBy('recurring_id');

        return $recurrings->map(function (Recurring $r) use ($month, $expenses, $requests, $skips, $now): Bill {
            $due = $r->dueDate($month);
            $expense = $expenses->get($r->id);
            $request = $requests->get($r->id);
            $skip = $skips->get($r->id);
            $state = match (true) {
                $expense !== null => Bill::PAID,
                $request !== null => Bill::ASKED,
                $skip !== null => Bill::SKIPPED,
                default => $this->timing($r, $due, $now),
            };

            return new Bill($r, $month, $due, $state, $expense, $request, $skip);
        })->values();
    }

    /** Payée, demandée ou sautée (une demande donnée peut payer sa propre échéance). */
    public function settled(Recurring $recurring, CarbonImmutable $month, ?string $requestId = null): bool
    {
        $bill = $this->bills(collect([$recurring]), $month)->first();
        if ($bill === null) {
            return false;
        }

        return match ($bill->state) {
            Bill::PAID, Bill::SKIPPED => true,
            Bill::ASKED => $bill->request?->public_id !== $requestId,
            default => false,
        };
    }

    private function timing(Recurring $r, CarbonImmutable $due, ?CarbonImmutable $now): string
    {
        $tz = $this->branches->timezone($r->branch_id) ?? (string) config('app.timezone');
        $today = ($now ?? CarbonImmutable::now())->setTimezone($tz)->startOfDay();
        $dueDay = CarbonImmutable::parse($due->toDateString(), $tz);
        if ($dueDay->lessThan($today)) {
            return Bill::LATE;
        }
        $days = $this->rules->billDays($r->branch_id);

        return $today->diffInDays($dueDay) <= max($days, 0) ? Bill::SOON : Bill::LATER;
    }
}
