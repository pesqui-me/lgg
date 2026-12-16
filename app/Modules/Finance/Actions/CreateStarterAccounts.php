<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Illuminate\Support\Facades\DB;

/**
 * « Créer les comptes de départ » (direction, une fois, quand il n'y a encore aucun compte) : un
 * coffre et un numéro MTN MoMo par salle, une banque et les deux services en ligne en commun, et les
 * paiements de la caisse dirigés dessus. Tout se renomme, s'archive ou se complète ensuite.
 */
final readonly class CreateStarterAccounts
{
    public function __construct(
        private Branches $branches,
        private SaveAccount $save,
        private SetPaymentRoute $route,
    ) {}

    /**
     * @return list<Account>
     */
    public function handle(?int $by = null): array
    {
        if (Account::query()->where('unsorted', false)->exists()) {
            throw FinanceRefused::because('starter_done');
        }

        return DB::transaction(function () use ($by): array {
            $made = [];
            foreach ($this->branches->activeIds() as $branchId) {
                $made[] = $this->save->handle(new AccountInput(AccountKind::Safe, Translate::text('finance::finance.starter.safe'), $branchId, by: $by));
                $momo = $this->save->handle(new AccountInput(AccountKind::MobileMoney, '', $branchId, AccountProvider::Mtn, by: $by));
                $made[] = $momo;
                $this->route->handle($branchId, RoutedMethod::MobileMoney, $momo->public_id, $by);
            }
            $bank = $this->save->handle(new AccountInput(AccountKind::Bank, Translate::text('finance::finance.starter.bank'), null, managersSee: true, by: $by));
            $made[] = $bank;
            $this->route->handle(null, RoutedMethod::Card, $bank->public_id, $by);
            $this->route->handle(null, RoutedMethod::Transfer, $bank->public_id, $by);
            foreach ([AccountProvider::KkiaPay, AccountProvider::FedaPay] as $provider) {
                $made[] = $this->save->handle(new AccountInput(AccountKind::Online, '', null, $provider, managersSee: false, by: $by));
            }

            return $made;
        });
    }
}
