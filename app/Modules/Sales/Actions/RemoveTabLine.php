<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleRefund;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\SaleReturns;

/**
 * Retire une ligne de l'ardoise, avec un motif (erreur de saisie, produit rendu, pas pris
 * finalement) : le produit revient en stock, le client ne le doit plus. Seul ce qui n'est pas
 * encore réglé se retire ; ce qui l'est se rembourse depuis la vente (code du gérant).
 */
final readonly class RemoveTabLine
{
    public function __construct(
        private RefundSaleLines $refund,
        private SaleReturns $returns,
    ) {}

    public function handle(SaleTab $tab, int $saleLineId, RefundReason $reason, ?int $by = null): SaleRefund
    {
        if (! in_array($reason, RefundReason::forTab(), true)) {
            throw SaleRefused::because('refund_why_required');
        }
        $sale = Sale::query()->withoutGlobalScope('branch')
            ->where('tab_id', $tab->id)
            ->whereHas('lines', fn ($q) => $q->whereKey($saleLineId))
            ->first();
        if ($sale === null) {
            throw SaleRefused::because('refund_quantity_invalid');
        }
        $line = $this->returns->lines($sale)[$saleLineId] ?? null;
        if ($line === null || $line->left() === 0) {
            throw SaleRefused::because('refund_quantity_invalid');
        }

        return $this->refund->handle($sale, new RefundRequest([$saleLineId => $line->left()], $reason, ''), $by, SaleRefund::TAB);
    }
}
