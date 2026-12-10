<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http;

use App\Modules\Payments\Actions\ConfirmPayment;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\ProviderDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Le client revient de chez le fournisseur : on vérifie chez le fournisseur, puis on affiche
 * le résultat sur la page de paiement.
 */
final class ReturnController
{
    public function __invoke(Payment $payment, Request $request, ProviderDirectory $providers, ConfirmPayment $confirm): RedirectResponse
    {
        $provider = $payment->provider;
        if ($provider !== null && $payment->status === PaymentStatus::Pending) {
            $reference = $providers->gateway($provider)->returnReference($request) ?? $payment->provider_reference;
            if ($reference !== null) {
                try {
                    $confirm->handle($payment, $provider, $reference, 'return');
                } catch (GatewayError $e) {
                    report($e);
                }
            }
        }

        return redirect()->route('payments.checkout', ['payment' => $payment, 'retour' => 1]);
    }
}
