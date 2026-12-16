<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\PaymentRoute;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Facades\DB;

/**
 * Choisit le compte où arrive un moyen de paiement de la caisse (direction), pour une salle ou pour
 * toutes. Aucun compte (null) : la salle reprend le choix de toutes les salles, ou le choix
 * automatique. N'importe quel type de compte est permis : l'usage réel prime sur l'usage prévu.
 * Seuls les paiements à venir changent de compte.
 */
final readonly class SetPaymentRoute
{
    public function __construct(private Branches $branches) {}

    public function handle(?int $branchId, RoutedMethod $method, ?string $accountPublicId, ?int $by = null): ?PaymentRoute
    {
        if ($branchId !== null && ! $this->branches->exists($branchId)) {
            throw FinanceRefused::because('branch', 'branch');
        }
        $account = null;
        if ($accountPublicId !== null) {
            $account = Account::query()->where('public_id', $accountPublicId)->first();
            if ($account === null || $account->isSystem() || $account->isArchived()) {
                throw FinanceRefused::because('account_missing');
            }
            // Pour toutes les salles : un compte commun ; pour une salle : le sien ou un commun.
            if ($account->branch_id !== null && $account->branch_id !== $branchId) {
                throw FinanceRefused::because('route_other_branch', 'route', ['account' => $account->title()]);
            }
        }

        return DB::transaction(function () use ($branchId, $method, $account, $by): ?PaymentRoute {
            $existing = PaymentRoute::query()->where('method', $method)
                ->when($branchId === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $branchId))
                ->lockForUpdate()->get();
            if ($account === null) {
                $existing->each(fn (PaymentRoute $r) => $r->delete());

                return null;
            }
            $route = $existing->first() ?? new PaymentRoute(['branch_id' => $branchId, 'method' => $method]);
            $existing->skip(1)->each(fn (PaymentRoute $r) => $r->delete());
            $route->fill(['account_id' => $account->id, 'updated_by' => $by])->save();

            return $route;
        });
    }
}
