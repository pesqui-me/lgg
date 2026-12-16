<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleRefund;
use App\Modules\Sales\Queries\SaleReturns;
use Carbon\CarbonImmutable;

/**
 * Le vendeur annule la vente qu'il vient d'encaisser, dans les 15 minutes, sans code : tout est
 * rendu par où l'argent est entré, les produits reviennent en stock, les formules sont retirées.
 * La vente reste dans l'historique, « Annulée ». Après 15 minutes, on rembourse (RefundSaleLines).
 */
final readonly class CancelSale
{
    public function __construct(
        private SaleReturns $returns,
        private RefundSaleLines $refund,
    ) {}

    public function handle(Sale $sale, RefundReason $reason, string $text, ?int $by, ?CarbonImmutable $now = null): SaleRefund
    {
        $refusal = $this->returns->cancelRefusal($sale, $by, $now);
        if ($refusal !== null) {
            throw SaleRefused::because($refusal, ['minutes' => SaleReturns::CANCEL_MINUTES]);
        }
        $all = [];
        foreach ($this->returns->lines($sale) as $id => $line) {
            $all[$id] = $line->left();
        }

        return $this->refund->handle($sale, new RefundRequest($all, $reason, $text), $by, SaleRefund::CANCEL);
    }
}
