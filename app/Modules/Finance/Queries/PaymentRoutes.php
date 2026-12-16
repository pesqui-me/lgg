<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\PaymentRoute;
use Illuminate\Database\Eloquent\Collection;

/**
 * Où arrive un paiement de la caisse. Dans l'ordre : le compte choisi pour la salle, puis celui choisi
 * pour toutes les salles, puis, sans réglage, le seul compte du bon type (de la salle d'abord, commun
 * ensuite ; pour un paiement en ligne, celui du service utilisé). Sinon : rien, et la ligne va dans
 * « À ranger ».
 */
final readonly class PaymentRoutes
{
    public function find(int $branchId, RoutedMethod $method, ?AccountProvider $provider = null): ?Account
    {
        foreach ([$branchId, null] as $scope) {
            $route = $this->route($scope, $method);
            if ($route !== null && $this->usable($route->account, $branchId)) {
                return $route->account;
            }
        }

        return $this->automatic($branchId, $method, $provider);
    }

    /** Le réglage posé à ce niveau (null : toutes les salles), s'il y en a un. */
    public function route(?int $branchId, RoutedMethod $method): ?PaymentRoute
    {
        return PaymentRoute::query()->with('account')
            ->where('method', $method)
            ->when($branchId === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $branchId))
            ->first();
    }

    /** Sans réglage, le compte que NOGYM choisirait tout seul, s'il n'y a pas d'ambiguïté. */
    public function automatic(int $branchId, RoutedMethod $method, ?AccountProvider $provider = null): ?Account
    {
        $candidates = $this->candidates($branchId, $method);
        if ($provider !== null) {
            $same = $candidates->filter(fn (Account $a): bool => $a->provider === $provider);
            if ($same->count() === 1) {
                return $same->first();
            }
        }
        $own = $candidates->filter(fn (Account $a): bool => $a->branch_id === $branchId);
        if ($own->count() === 1) {
            return $own->first();
        }
        $common = $candidates->filter(fn (Account $a): bool => $a->branch_id === null);

        return $own->isEmpty() && $common->count() === 1 ? $common->first() : null;
    }

    /**
     * Les comptes ouverts du bon type, de la salle ou communs.
     *
     * @return Collection<int, Account>
     */
    public function candidates(int $branchId, RoutedMethod $method): Collection
    {
        return Account::query()
            ->where('kind', $method->accountKind())
            ->where('unsorted', false)->whereNull('archived_at')
            ->where(fn ($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'))
            ->orderBy('id')->get();
    }

    /** Un compte peut recevoir les paiements d'une salle : ouvert, et à elle ou commun. */
    public function usable(?Account $account, ?int $branchId): bool
    {
        return $account !== null && ! $account->isSystem() && ! $account->isArchived()
            && ($account->branch_id === null || $account->branch_id === $branchId);
    }
}
