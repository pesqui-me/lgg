<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Events\CashHeldLong;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Queries\HeldCash;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * L'argent gardé « en main » depuis le délai de la salle (2 jours du calendrier par défaut ; 0 :
 * jamais) prévient la direction et la personne qui le garde, une fois par jour local. Rien n'est
 * déplacé tout seul.
 */
final readonly class RemindHeldCash
{
    public function __construct(
        private Branches $branches,
        private FinanceRules $rules,
        private HeldCash $held,
        private Balances $balances,
    ) {}

    /** Nombre de rappels envoyés, toutes salles. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;
        $hands = Account::query()->where('kind', AccountKind::Hand)->whereNull('archived_at')->whereNotNull('branch_id')->get();
        foreach ($hands as $account) {
            $sent += $this->account($account, $now) ? 1 : 0;
        }

        return $sent;
    }

    private function account(Account $account, CarbonImmutable $now): bool
    {
        $branchId = (int) $account->branch_id;
        $days = $this->rules->heldDays($branchId);
        if ($days <= 0 || $account->holder_id === null) {
            return false;
        }
        $balance = $this->balances->of($account->id);
        if ($balance <= 0) {
            return false;
        }
        $tz = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $age = $this->held->days($account, $tz, $now);
        if ($age === null || $age < $days) {
            return false;
        }
        $claimed = DB::table('finance_alerts')->insertOrIgnore([
            'account_id' => $account->id,
            'kind' => 'held',
            'day' => $now->setTimezone($tz)->toDateString(),
            'created_at' => $now,
        ]);
        if ($claimed !== 1) {
            return false;
        }
        CashHeldLong::dispatch(
            $branchId,
            $account->holder_id,
            $account->title(),
            Money::of($balance, $account->currency)->format((string) config('app.locale')),
            $balance,
            $age,
            route('finance.index', ['compte' => $account->public_id], false),
        );

        return true;
    }
}
