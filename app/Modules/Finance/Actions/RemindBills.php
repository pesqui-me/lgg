<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\Bill;
use App\Modules\Finance\Events\BillDue;
use App\Modules\Finance\Models\Recurring;
use App\Modules\Finance\Queries\Bills;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Prévient des échéances qui approchent (dans le délai de rappel de la salle, 3 jours par défaut) ou
 * qui sont passées sans être payées ni sautées : une fois par échéance. Rien ne se paie tout seul.
 */
final readonly class RemindBills
{
    public function __construct(private Bills $bills) {}

    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $recurrings = Recurring::query()->withoutGlobalScope('branch')->with('category')->whereNull('archived_at')->get();
        $sent = 0;
        // Ce mois-ci, le mois dernier (une échéance du 30 oubliée) et le mois prochain (le 1er approche).
        foreach ([$now->subMonth(), $now, $now->addMonth()] as $at) {
            $month = $at->startOfMonth();
            $due = $recurrings->filter(fn (Recurring $r): bool => $r->dueIn($month))->values();
            foreach ($this->bills->bills($due, $month, $now) as $bill) {
                if (! in_array($bill->state, [Bill::SOON, Bill::LATE], true)) {
                    continue;
                }
                $claimed = DB::table('finance_recurring_reminders')->insertOrIgnore([
                    'recurring_id' => $bill->recurring->id,
                    'month' => $month->toDateString(),
                    'created_at' => $now,
                ]);
                if ($claimed !== 1) {
                    continue;
                }
                $r = $bill->recurring;
                $locale = (string) config('app.locale');
                BillDue::dispatch(
                    $bill->key(),
                    $r->branch_id,
                    $r->payee !== null ? $r->label.' · '.$r->payee : $r->label,
                    ($r->variable ? '≈ ' : '').$r->amount()->format($locale),
                    $r->amount_minor,
                    $bill->due->settings(['locale' => $locale])->isoFormat('dddd D MMMM'),
                    route('finance.bills', [], false),
                );
                $sent++;
            }
        }

        return $sent;
    }
}
