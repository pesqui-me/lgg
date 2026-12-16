<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\PaymentRoutes;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\SalePaymentTaken;
use App\Support\I18n\Translate;
use Illuminate\Support\Facades\DB;

/**
 * Range un encaissement de la caisse sur son compte : Mobile Money sur le numéro de la salle, carte et
 * virement à la banque, selon Réglages › Trésorerie. Un remboursement sort du même compte. Sans compte
 * choisi, la ligne attend dans « À ranger ». Les espèces restent dans le tiroir jusqu'à la fermeture
 * de la caisse ; les paiements en ligne arrivent par leur propre chemin (PostOnlinePayment).
 */
final readonly class PostSalePayment
{
    public const string SOURCE = 'sale_payment';

    public function __construct(private PaymentRoutes $routes, private Ledger $ledger) {}

    public function handle(SalePaymentTaken $payment): ?LedgerEntry
    {
        if ($payment->amountMinor === 0 || in_array($payment->method, [PaymentMethod::Cash, PaymentMethod::Online], true)) {
            return null;
        }
        $method = RoutedMethod::from($payment->method->value);

        return DB::transaction(function () use ($payment, $method): ?LedgerEntry {
            if ($this->ledger->alreadyPosted(self::SOURCE, $payment->paymentId)) {
                return null;
            }
            $account = $this->routes->find($payment->branchId, $method) ?? $this->ledger->unsorted($payment->branchId);
            $note = match (true) {
                $payment->refund => Translate::text('finance::finance.entries.refund_note', ['method' => $method->label()]),
                $payment->tab => Translate::text('finance::finance.entries.tab_note', ['method' => $method->label()]),
                default => $method->label(),
            };

            return $this->ledger->post($account, $payment->refund ? EntryKind::Refund : EntryKind::Sale, $payment->amountMinor, $payment->currency, $payment->at, $payment->branchId, [
                'source_type' => self::SOURCE,
                'source_id' => $payment->paymentId,
                'label' => $payment->saleReference,
                'note' => $note,
                'by' => $payment->by,
            ]);
        });
    }
}
