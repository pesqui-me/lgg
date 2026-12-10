<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Queries\ProviderDirectory;
use Illuminate\Http\Request;

/**
 * Notification d'un fournisseur. Refusée si elle n'est pas signée ; sinon l'état est relu chez
 * le fournisseur avant toute décision.
 */
final readonly class HandleWebhook
{
    public function __construct(
        private ProviderDirectory $providers,
        private ConfirmPayment $confirm,
    ) {}

    /**
     * @return bool faux si la notification n'est pas authentique
     *
     * @throws GatewayError
     */
    public function handle(Provider $provider, Request $request): bool
    {
        $gateway = $this->providers->gateway($provider);
        $reference = $gateway->webhookReference($request);
        if ($reference === null) {
            return false;
        }

        $payment = Payment::query()->where('provider', $provider->value)->where('provider_reference', $reference)->first();
        $status = $gateway->fetch($reference);
        if ($payment === null && $status->ourReference !== null) {
            $payment = Payment::query()->where('public_id', $status->ourReference)->first();
        }

        if ($payment === null) {
            $body = $request->json()->all();
            PaymentEvent::query()->create([
                'provider' => $provider,
                'source' => 'webhook',
                'provider_status' => $status->providerStatus,
                'payload' => ['reference' => $reference, 'body' => $body],
            ]);

            return true;
        }

        $this->confirm->handle($payment, $provider, $reference, 'webhook', $status);

        return true;
    }
}
