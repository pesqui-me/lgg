<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleTab;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Les ardoises : celle encore ouverte d'un client dans une salle, celles d'une salle. Une ardoise
 * est ouverte tant qu'une de ses ventes n'est pas soldée (calculé, jamais stocké).
 */
final readonly class Tabs
{
    /** Ce qu'il faut charger pour lire une ardoise (reste dû, lignes, retraits, règlements). */
    public const array WITH = ['sales.lines', 'sales.payments', 'sales.refunds.lines', 'sales.planChange'];

    /** L'ardoise ouverte du client dans cette salle (la plus ancienne s'il y en a deux), chargée. */
    public function open(int $personId, int $branchId): ?SaleTab
    {
        return SaleTab::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('person_id', $personId)
            ->whereIn('id', $this->openIds($branchId))
            ->with(self::WITH)
            ->oldest('created_at')->oldest('id')
            ->first();
    }

    /**
     * Les ardoises ouvertes de la salle, les plus anciennes d'abord, chargées.
     *
     * @return Collection<int, SaleTab>
     */
    public function board(int $branchId): Collection
    {
        return SaleTab::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereIn('id', $this->openIds($branchId))
            ->with(self::WITH)
            ->oldest('created_at')->oldest('id')
            ->get();
    }

    /**
     * Les ardoises ouvertes de ces clients, toutes salles.
     *
     * @param  list<int>  $personIds
     * @return Collection<int, SaleTab>
     */
    public function forPeople(array $personIds): Collection
    {
        if ($personIds === []) {
            return new Collection;
        }

        return SaleTab::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $personIds)
            ->whereIn('id', $this->openIds(null))
            ->with(self::WITH)
            ->oldest('created_at')->oldest('id')
            ->get();
    }

    /** Une ardoise par son identifiant public, dans la salle regardée, chargée. */
    public function find(string $publicId, ?int $branchId): ?SaleTab
    {
        return SaleTab::query()->withoutGlobalScope('branch')
            ->where('public_id', $publicId)
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->with([...self::WITH, 'payments.parts'])
            ->first();
    }

    /** Ardoises ouvertes de la salle depuis au moins ce nombre de jours (pastille du menu). */
    public function lateCount(int $branchId, int $days): int
    {
        return SaleTab::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereIn('id', $this->openIds($branchId))
            ->where('created_at', '<=', CarbonImmutable::now()->subDays($days))
            ->count();
    }

    /** L'ardoise est-elle encore ouverte (une vente au moins à régler) ? */
    public function isOpen(SaleTab $tab): bool
    {
        return $tab->due()->isPositive();
    }

    /**
     * Les ardoises qui ont une vente pas encore soldée (dans une salle, ou partout).
     *
     * @return Builder<Sale>
     */
    private function openIds(?int $branchId): Builder
    {
        return self::unpaid(Sale::query()->withoutGlobalScope('branch'))
            ->when($branchId !== null, fn (Builder $q) => $q->where('sales.branch_id', $branchId))
            ->select('sales.tab_id');
    }

    /**
     * Les ventes d'ardoise qui ne sont pas soldées : le total dépasse ce qui est payé (net des
     * remboursements) plus ce qui a été retiré.
     *
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    public static function unpaid(Builder $query): Builder
    {
        return $query->whereNotNull('sales.tab_id')
            ->whereRaw('sales.total_minor > COALESCE((SELECT SUM(p.amount_minor) FROM sale_payments p WHERE p.sale_id = sales.id), 0) + COALESCE((SELECT SUM(r.value_minor) FROM sale_refunds r WHERE r.sale_id = sales.id), 0)');
    }
}
