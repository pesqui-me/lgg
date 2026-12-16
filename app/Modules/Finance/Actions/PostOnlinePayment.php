<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Queries\PaymentRoutes;
use App\Modules\Finance\Support\Ledger;
use App\Modules\Payments\Events\PaymentSucceeded;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Range un paiement en ligne encaissé (site, renouvellement depuis le téléphone) sur le compte du
 * service qui l'a reçu (KkiaPay, FedaPay), selon Réglages › Trésorerie ; sans compte, dans « À ranger ».
 */
final readonly class PostOnlinePayment
{
    public const string SOURCE = 'online_payment';

    public function __construct(private PaymentRoutes $routes, private Ledger $ledger) {}

    public function handle(PaymentSucceeded $payment): ?LedgerEntry
    {
        if ($payment->amountMinor <= 0) {
            return null;
        }

        return DB::transaction(function () use ($payment): ?LedgerEntry {
            if ($this->ledger->alreadyPosted(self::SOURCE, $payment->paymentId)) {
                return null;
            }
            $provider = AccountProvider::tryFrom($payment->provider);
            $account = $this->routes->find($payment->branchId, RoutedMethod::Online, $provider) ?? $this->ledger->unsorted($payment->branchId);
            $label = trim($payment->description.($payment->customerName !== '' ? ' · '.$payment->customerName : ''));

            return $this->ledger->post($account, EntryKind::Online, $payment->amountMinor, $payment->currency, CarbonImmutable::now(), $payment->branchId, [
                'source_type' => self::SOURCE,
                'source_id' => $payment->paymentId,
                'label' => $label === '' ? $payment->publicId : $label,
                'note' => $provider?->label() ?? $payment->provider,
            ]);
        });
    }
}
