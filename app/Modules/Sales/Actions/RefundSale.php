<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\SaleReturns;

/**
 * Rembourse une vente en entier, avec un motif écrit : tout ce qui reste est rendu (voir
 * RefundSaleLines). Un changement de formule remboursé rend à l'ancien abonnement ses jours ; un
 * abonnement qui a servi d'avoir à un changement se rembourse seulement après celui-ci ; un
 * abonnement transféré par la direction ne se rembourse plus. Les produits reviennent en stock.
 */
final readonly class RefundSale
{
    public function __construct(
        private SaleReturns $returns,
        private RefundSaleLines $refund,
    ) {}

    public function handle(Sale $sale, PaymentMethod $method, string $reason, ?int $by = null): Sale
    {
        if ($sale->refunded_at !== null) {
            throw SaleRefused::because('already_refunded');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw SaleRefused::because('reason_required');
        }
        if ($method === PaymentMethod::Online) {
            throw SaleRefused::because('payment_invalid');
        }
        $all = [];
        foreach ($this->returns->lines($sale) as $id => $line) {
            if (! $line->isDone()) {
                $all[$id] = $line->left();
            }
        }
        $this->refund->handle($sale, new RefundRequest($all, RefundReason::Other, $reason, $method), $by);

        return $sale->load(['payments', 'lines', 'planChange', 'refunds.lines']);
    }
}
