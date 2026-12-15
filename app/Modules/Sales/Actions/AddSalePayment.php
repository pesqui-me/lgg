<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\SalePaymentRecorded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\CashDrawers;
use Illuminate\Support\Facades\DB;

/**
 * Encaisse tout ou partie du reste à payer d'une vente à crédit.
 */
final readonly class AddSalePayment
{
    public function __construct(
        private CashDrawers $drawers,
        private AcceptedMethods $methods,
    ) {}

    public function handle(Sale $sale, PaymentInput $payment, ?int $by = null): SalePayment
    {
        if ($sale->refunded_at !== null) {
            throw SaleRefused::because('already_refunded');
        }
        // Une vente mise sur l'ardoise se règle par l'ardoise (relevé et e-mail au client à jour).
        if ($sale->tab_id !== null) {
            throw SaleRefused::because('tab_pay_on_tab');
        }
        if ($payment->amountMinor <= 0 || $payment->method === PaymentMethod::Online) {
            throw SaleRefused::because('payment_invalid');
        }
        if (! $this->methods->accepts($sale->branch_id, $payment->method)) {
            throw SaleRefused::because('method_not_accepted', ['method' => $payment->method->label()]);
        }
        $sale->load('payments');
        if ($payment->amountMinor > $sale->balance()->amountMinor) {
            throw SaleRefused::because('overpaid');
        }

        return DB::transaction(function () use ($sale, $payment, $by): SalePayment {
            $row = SalePayment::query()->create([
                'sale_id' => $sale->id,
                'branch_id' => $sale->branch_id,
                'method' => $payment->method,
                'amount_minor' => $payment->amountMinor,
                'currency' => $sale->currency,
                'reference' => $payment->reference !== null && trim($payment->reference) !== '' ? trim($payment->reference) : null,
                'cash_session_id' => $this->drawers->idFor($sale->branch_id, $by),
                'created_by' => $by,
            ]);
            SalePaymentRecorded::dispatch($sale->id, $sale->branch_id);
            $sale->unsetRelation('payments');

            return $row;
        });
    }
}
