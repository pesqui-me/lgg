<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;

/** Remet en service un compte archivé (direction). Les paiements n'y reviennent que si on le choisit. */
final readonly class RestoreAccount
{
    public function handle(string $accountPublicId): Account
    {
        $account = Account::query()->where('public_id', $accountPublicId)->first();
        if ($account === null || $account->isSystem()) {
            throw FinanceRefused::because('account_missing');
        }
        $account->forceFill(['archived_at' => null])->save();

        return $account;
    }
}
