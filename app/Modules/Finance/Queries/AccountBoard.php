<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Models\Account;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Money\Money;

/**
 * Les comptes visibles depuis une salle (ou tous, salle null), rangés par salle puis « Commun »,
 * avec leur solde. Le compte « À ranger » d'une salle n'apparaît que s'il garde quelque chose.
 */
final readonly class AccountBoard
{
    public function __construct(private Branches $branches, private Balances $balances) {}

    /**
     * @return list<array{key: string, title: string, accounts: list<array{account: Account, balance: Money}>, total: Money|null}>
     */
    public function groups(?int $branchId, bool $direction, bool $archived = false): array
    {
        $accounts = Account::query()->visibleIn($branchId, $direction)
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('unsorted')->orderByRaw("kind = 'hand'")->orderBy('id')->get();
        $balances = $this->balances->many($accounts->map(fn (Account $a): int => $a->id)->values()->all());
        $names = $this->branches->names();

        $groups = [];
        foreach ($accounts as $account) {
            $balance = Money::of($balances[$account->id] ?? 0, $account->currency);
            if ($account->isSystem() && $balance->isZero() && ! $archived) {
                continue;
            }
            if ($account->branch_id !== null && ! isset($names[$account->branch_id])) {
                continue;
            }
            $key = $account->branch_id === null ? 'common' : 'b'.$account->branch_id;
            $groups[$key] ??= [
                'key' => $key,
                'title' => $account->branch_id === null ? __('finance::finance.common') : $names[$account->branch_id],
                'accounts' => [],
                'total' => null,
            ];
            $groups[$key]['accounts'][] = ['account' => $account, 'balance' => $balance];
            $groups[$key]['total'] = $groups[$key]['total']?->plus($balance) ?? $balance;
        }
        // Les salles dans l'ordre de l'annuaire, le commun à la fin.
        $order = array_flip(array_map(fn (int $id): string => 'b'.$id, array_keys($names)));
        uksort($groups, fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return array_values($groups);
    }

    public function visible(string $publicId, ?int $branchId, bool $direction): ?Account
    {
        return Account::query()->visibleIn($branchId, $direction)->where('public_id', $publicId)->first();
    }
}
