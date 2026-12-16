<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée ou modifie un compte de trésorerie (direction) : coffre, numéro Mobile Money, banque, service
 * en ligne ou autre, d'une salle ou commun. Un compte qui a déjà des opérations ne change plus de
 * salle : on l'archive et on en crée un autre, l'historique reste.
 */
final readonly class SaveAccount
{
    public const int MAX_NAME = 40;

    public const int MAX_DETAIL = 40;

    public function __construct(
        private Branches $branches,
        private Balances $balances,
        private Ledger $ledger,
        private SetOpeningBalance $opening,
    ) {}

    public function handle(AccountInput $input, ?string $publicId = null): Account
    {
        $account = null;
        if ($publicId !== null) {
            $account = Account::query()->where('public_id', $publicId)->first();
            if ($account === null || $account->isSystem()) {
                throw FinanceRefused::because('account_missing');
            }
        }
        $name = Str::squish($input->name);
        if (mb_strlen($name) > self::MAX_NAME) {
            throw FinanceRefused::because('name_long', 'name', ['max' => self::MAX_NAME]);
        }
        $detail = Str::squish($input->detail);
        if (mb_strlen($detail) > self::MAX_DETAIL) {
            throw FinanceRefused::because('detail_long', 'detail', ['max' => self::MAX_DETAIL]);
        }
        if ($input->provider !== null && $input->provider->kind() !== $input->kind) {
            throw FinanceRefused::because('provider', 'provider');
        }
        if ($input->branchId !== null && ! $this->branches->exists($input->branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        if ($account !== null && $account->branch_id !== $input->branchId && $this->balances->hasEntries($account->id)) {
            throw FinanceRefused::because('branch_locked', 'branch');
        }
        $this->ensureNotTwice($input, $name, $detail, $account);

        $locale = app()->getLocale();
        $names = $account?->name !== null ? $account->name->values : [];
        if ($name === '') {
            unset($names[$locale]);
        } else {
            $names = [$locale => $name] + $names;
        }

        return DB::transaction(function () use ($input, $account, $names, $detail): Account {
            $fields = [
                'branch_id' => $input->branchId,
                'kind' => $input->kind,
                'provider' => $input->provider,
                'name' => $names === [] ? null : $names,
                'detail' => $detail === '' ? null : $detail,
                'managers_see' => $input->branchId !== null || $input->managersSee,
            ];
            if ($account !== null) {
                $account->fill($fields)->save();

                return $account;
            }
            $account = Account::query()->create($fields + ['currency' => $this->ledger->currency(), 'created_by' => $input->by]);
            if (trim($input->opening) !== '') {
                $this->opening->handle($account->public_id, $input->opening, $input->by);
            }

            return $account;
        });
    }

    /** Deux comptes ouverts identiques (même salle, même type, même opérateur, même numéro) : refusé. */
    private function ensureNotTwice(AccountInput $input, string $name, string $detail, ?Account $account): void
    {
        $twin = Account::query()
            ->where('unsorted', false)->whereNull('archived_at')
            ->where('kind', $input->kind)
            ->when($input->branchId === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $input->branchId))
            ->when($account !== null, fn ($q) => $q->whereKeyNot($account?->id))
            ->get()
            ->first(fn (Account $a): bool => $a->provider === $input->provider
                && mb_strtolower((string) $a->detail) === mb_strtolower($detail)
                && mb_strtolower($a->name?->in() ?? '') === mb_strtolower($name));
        if ($twin !== null) {
            throw FinanceRefused::because('duplicate', 'name', ['name' => $twin->title()]);
        }
    }
}
