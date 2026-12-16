<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\PaymentRoute;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Archive un compte qui ne sert plus (direction) : il sort des listes et ne reçoit plus de paiements,
 * son historique reste. Un solde restant n'empêche rien : l'écran le signale avant.
 */
final readonly class ArchiveAccount
{
    public function handle(string $accountPublicId): Account
    {
        $account = Account::query()->where('public_id', $accountPublicId)->first();
        if ($account === null || $account->isSystem()) {
            throw FinanceRefused::because('account_missing');
        }
        if ($account->isArchived()) {
            return $account;
        }

        return DB::transaction(function () use ($account): Account {
            // Les paiements qui y arrivaient retrouvent le choix automatique (ou « À ranger »).
            PaymentRoute::query()->where('account_id', $account->id)->delete();
            $account->forceFill(['archived_at' => CarbonImmutable::now()])->save();

            return $account;
        });
    }
}
