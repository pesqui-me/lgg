<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\SalePaymentRecorded;
use App\Modules\Sales\Events\TabPaid;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Models\SaleTabPayment;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\Tabs;
use Illuminate\Support\Facades\DB;

/**
 * Règle tout ou partie de l'ardoise, par un moyen : le montant se répartit sur les ventes de
 * l'ardoise, les plus anciennes d'abord (un encaissement par vente, en ajout seul). Le client
 * paie en plusieurs fois et par plusieurs moyens, un règlement après l'autre. Le reçu part par
 * e-mail (TabPaid).
 */
final readonly class PayTab
{
    public function __construct(
        private CashDrawers $drawers,
        private AcceptedMethods $methods,
    ) {}

    public function handle(SaleTab $tab, PaymentInput $payment, ?int $by = null): SaleTabPayment
    {
        if ($payment->amountMinor <= 0 || $payment->method === PaymentMethod::Online) {
            throw SaleRefused::because('payment_invalid');
        }
        if (! $this->methods->accepts($tab->branch_id, $payment->method)) {
            throw SaleRefused::because('method_not_accepted', ['method' => $payment->method->label()]);
        }

        $row = DB::transaction(function () use ($tab, $payment, $by): SaleTabPayment {
            // Deux règlements en même temps ne paient pas deux fois la même vente.
            $locked = SaleTab::query()->withoutGlobalScope('branch')->whereKey($tab->id)->lockForUpdate()->firstOrFail();
            $locked->load(Tabs::WITH);
            $due = $locked->due();
            if (! $due->isPositive()) {
                throw SaleRefused::because('tab_settled');
            }
            if ($payment->amountMinor > $due->amountMinor) {
                throw SaleRefused::because('tab_overpaid', ['due' => $due->format(app()->getLocale())]);
            }
            $reference = $payment->reference !== null && trim($payment->reference) !== '' && $payment->method !== PaymentMethod::Cash
                ? mb_substr(trim($payment->reference), 0, 100) : null;

            $row = SaleTabPayment::query()->create([
                'tab_id' => $locked->id,
                'branch_id' => $locked->branch_id,
                'method' => $payment->method,
                'amount_minor' => $payment->amountMinor,
                'currency' => $locked->currency,
                'reference' => $reference,
                'created_by' => $by,
            ]);
            $left = $payment->amountMinor;
            $drawer = $this->drawers->idFor($locked->branch_id, $by);
            foreach ($locked->sales as $sale) {
                /** @var Sale $sale */
                $part = min($left, $sale->balance()->amountMinor);
                if ($part <= 0) {
                    continue;
                }
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'branch_id' => $sale->branch_id,
                    'method' => $payment->method,
                    'amount_minor' => $part,
                    'currency' => $sale->currency,
                    'reference' => $reference,
                    'tab_payment_id' => $row->id,
                    'cash_session_id' => $drawer,
                    'created_by' => $by,
                ]);
                SalePaymentRecorded::dispatch($sale->id, $sale->branch_id);
                $left -= $part;
                if ($left === 0) {
                    break;
                }
            }
            TabPaid::dispatch($locked->id, $row->id, $locked->branch_id);

            return $row;
        });
        $tab->unsetRelation('sales');

        return $row->load('parts');
    }
}
