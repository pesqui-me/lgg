<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Data\Checkout;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Queries\ProviderDirectory;

/**
 * Le client a choisi son fournisseur : on prépare le paiement chez lui.
 * Il peut changer d'avis tant que rien n'est encaissé.
 */
final readonly class ChooseProvider
{
    public function __construct(private ProviderDirectory $providers) {}

    /**
     * @throws PaymentRefused
     * @throws GatewayError
     */
    public function handle(Payment $payment, Provider $provider): Checkout
    {
        if (! $payment->isOpen()) {
            throw PaymentRefused::because('closed');
        }
        if (! in_array($provider, $this->providers->usable($payment->currency), true)) {
            throw PaymentRefused::because('provider_unavailable', ['provider' => $provider->label()]);
        }

        $payment->provider = $provider;
        $payment->provider_reference = null;
        $checkout = $this->providers->gateway($provider)->start($payment, route('payments.return', $payment));
        $payment->save();

        PaymentEvent::query()->create([
            'payment_id' => $payment->id,
            'provider' => $provider,
            'source' => 'start',
            'payload' => ['reference' => $payment->provider_reference, 'redirect' => $checkout->isRedirect()],
        ]);

        return $checkout;
    }
}
