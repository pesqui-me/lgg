<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleRefund;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\SaleReturns;
use App\Modules\Sales\Queries\Tabs;
use Illuminate\Support\Facades\DB;

/**
 * Le gérant annule toute une ardoise : ce qui reste dû n'est plus dû. Erreur ou produits rendus :
 * les produits reviennent en stock (seulement si rien n'est encore réglé). « Le client ne paiera
 * pas » : ce qui reste est abandonné, les produits ne reviennent pas ; un passage déjà réglé en
 * partie garde ce qui a été payé. L'ardoise reste dans l'historique.
 */
final readonly class CancelTab
{
    public function __construct(
        private RefundSaleLines $refund,
        private SaleReturns $returns,
        private StaffApprovals $approvals,
    ) {}

    /** Nombre de passages touchés. */
    public function handle(SaleTab $tab, RefundReason $reason, ?int $by = null): int
    {
        if (! in_array($reason, RefundReason::forTabCancel(), true)) {
            throw SaleRefused::because('refund_why_required');
        }
        if ($by !== null && ! $this->approvals->allows($by, $tab->branch_id, 'sales.refund')) {
            throw SaleRefused::because('tab_cancel_manager');
        }
        $tab->load(Tabs::WITH);
        $open = $tab->sales->filter(fn (Sale $sale): bool => $sale->balance()->isPositive())->values();
        if ($open->isEmpty()) {
            throw SaleRefused::because('tab_settled');
        }
        if ($reason->restocks() && $open->contains(fn (Sale $sale): bool => $sale->paid()->isPositive())) {
            throw SaleRefused::because('tab_cancel_paid');
        }

        DB::transaction(function () use ($open, $reason, $by): void {
            foreach ($open as $sale) {
                if (! $sale->paid()->isPositive()) {
                    $lines = $this->returns->lines($sale);
                    $all = [];
                    foreach ($lines as $id => $line) {
                        if ($line->left() > 0) {
                            $all[$id] = $line->left();
                        }
                    }
                    if ($all !== []) {
                        $this->refund->handle($sale, new RefundRequest(
                            $all,
                            $reason,
                            damaged: $reason->restocks() ? [] : array_keys($all),
                        ), $by, SaleRefund::TAB);

                        continue;
                    }
                }
                // Réglé en partie : ce qui reste est abandonné, sans toucher aux lignes ni au stock.
                SaleRefund::query()->create([
                    'sale_id' => $sale->id,
                    'branch_id' => $sale->branch_id,
                    'kind' => SaleRefund::TAB,
                    'value_minor' => $sale->balance()->amountMinor,
                    'amount_minor' => 0,
                    'currency' => $sale->currency,
                    'reason_key' => $reason,
                    'created_by' => $by,
                ]);
            }
        });
        $tab->unsetRelation('sales');

        return $open->count();
    }
}
