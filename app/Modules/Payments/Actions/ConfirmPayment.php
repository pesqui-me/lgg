<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Data\GatewayStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Queries\ProviderDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Confronte un paiement à ce que dit le fournisseur et l'encaisse si tout concorde :
 * transaction payée, même montant, même devise, et bien destinée à ce paiement.
 * Sans effet si le paiement est déjà encaissé (retour et notification peuvent se croiser).
 */
final readonly class ConfirmPayment
{
    public function __construct(private ProviderDirectory $providers) {}

    /**
     * @throws GatewayError
     */
    public function handle(Payment $payment, Provider $provider, string $reference, string $source, ?GatewayStatus $known = null): PaymentStatus
    {
        $status = $known ?? $this->providers->gateway($provider)->fetch($reference);

        return DB::transaction(function () use ($payment, $provider, $reference, $source, $status): PaymentStatus {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'provider' => $provider,
                'source' => $source,
                'provider_status' => $status->providerStatus,
                'payload' => $status->payload,
            ]);

            if ($locked->status === PaymentStatus::Succeeded || ! $status->paid || ! $this->matches($locked, $reference, $status)) {
                return $locked->status;
            }

            // Une transaction ne paie qu'un seul paiement.
            $usedElsewhere = Payment::query()
                ->where('provider', $provider->value)
                ->where('provider_reference', $reference)
                ->whereKeyNot($locked->id)
                ->exists();
            if ($usedElsewhere) {
                return $locked->status;
            }

            $locked->fill([
                'provider' => $provider,
                'provider_reference' => $reference,
                'status' => PaymentStatus::Succeeded,
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            PaymentSucceeded::dispatch(
                $locked->id,
                $locked->public_id,
                $locked->branch_id,
                $locked->purpose,
                $locked->purpose_reference,
                $locked->amount_minor,
                $locked->currency,
                $provider->label(),
                $locked->description,
                (string) ($locked->customer['name'] ?? ''),
            );

            $payment->setRawAttributes($locked->getAttributes(), true);

            return PaymentStatus::Succeeded;
        });
    }

    private function matches(Payment $payment, string $reference, GatewayStatus $status): bool
    {
        $ours = $status->ourReference === null
            ? $payment->provider_reference === null || $payment->provider_reference === $reference
            : $status->ourReference === $payment->public_id;

        return $ours
            && $status->amountMinor === $payment->amount_minor
            && ($status->currency === null || $status->currency === $payment->currency);
    }
}
