<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Modules\Sales\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une ligne d'encaissement vient d'être ajoutée à une vente : paiement, règlement d'ardoise ou
 * remboursement (montant négatif). La trésorerie la range sur le bon compte.
 */
final readonly class SalePaymentTaken implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $paymentId,
        public int $saleId,
        public int $branchId,
        public PaymentMethod $method,
        /** Signé : négatif pour un remboursement. */
        public int $amountMinor,
        public string $currency,
        /** La référence de la vente, ex. CAL-000418. */
        public string $saleReference,
        public bool $refund,
        public bool $tab,
        public CarbonImmutable $at,
        public ?int $by,
    ) {}
}
