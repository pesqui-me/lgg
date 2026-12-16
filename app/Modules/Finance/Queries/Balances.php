<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Models\LedgerEntry;

/** Les soldes : toujours la somme des lignes du registre, jamais un chiffre stocké. */
final readonly class Balances
{
    public function of(int $accountId): int
    {
        return (int) LedgerEntry::query()->where('account_id', $accountId)->sum('amount_minor');
    }

    /**
     * @param  array<int, int>  $accountIds
     * @return array<int, int> compte => solde
     */
    public function many(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        /** @var array<int, int|string> $sums */
        $sums = LedgerEntry::query()->whereIn('account_id', $accountIds)
            ->groupBy('account_id')->selectRaw('account_id, SUM(amount_minor) AS total')
            ->pluck('total', 'account_id')->all();

        $out = [];
        foreach ($accountIds as $id) {
            $out[$id] = (int) ($sums[$id] ?? 0);
        }

        return $out;
    }

    /** Ce qui a été posé comme solde de départ (corrections comprises). */
    public function opening(int $accountId): int
    {
        return (int) LedgerEntry::query()->where('account_id', $accountId)->where('kind', EntryKind::Opening)->sum('amount_minor');
    }

    public function hasEntries(int $accountId): bool
    {
        return LedgerEntry::query()->where('account_id', $accountId)->exists();
    }
}
