<?php

declare(strict_types=1);

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Data\Checkout;
use App\Modules\Payments\Data\GatewayStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * KkiaPay : le client paie dans le module KkiaPay ouvert sur notre page ; on vérifie ensuite
 * la transaction auprès de KkiaPay avec les clés privées.
 * Doc : https://docs.kkiapay.me (SDK PHP : POST /api/v1/transactions/status)
 */
final readonly class KkiaPayGateway implements Gateway
{
    public function provider(): Provider
    {
        return Provider::KkiaPay;
    }

    public function isConfigured(): bool
    {
        return $this->key('public_key') !== '' && $this->key('private_key') !== '' && $this->key('secret') !== '';
    }

    public function isSandbox(): bool
    {
        return (bool) config('payments.kkiapay.sandbox', true);
    }

    public function currencies(): array
    {
        return ['XOF'];
    }

    public function start(Payment $payment, string $returnUrl): Checkout
    {
        return Checkout::widget(array_filter([
            'amount' => $payment->amount_minor,
            'key' => $this->key('public_key'),
            'sandbox' => $this->isSandbox(),
            'callback' => $returnUrl,
            'partnerId' => $payment->public_id,
            'data' => $payment->public_id,
            'name' => $payment->customer['name'] ?? null,
            'email' => $payment->customer['email'] ?? null,
            'phone' => $payment->customer['phone'] ?? null,
            'position' => 'center',
        ], fn (mixed $v): bool => $v !== null && $v !== ''));
    }

    public function fetch(string $reference): GatewayStatus
    {
        $base = $this->isSandbox() ? 'https://api-sandbox.kkiapay.me' : 'https://api.kkiapay.me';

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $this->key('public_key'),
                'X-PRIVATE-KEY' => $this->key('private_key'),
                'X-SECRET-KEY' => $this->key('secret'),
            ])->acceptJson()->timeout(15)->post($base.'/api/v1/transactions/status', ['transactionId' => $reference]);
        } catch (ConnectionException $e) {
            throw GatewayError::from(Provider::KkiaPay, 'fetch', $e);
        }

        if (! $response->successful()) {
            throw GatewayError::from(Provider::KkiaPay, 'fetch', null, $response->status());
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];
        $status = is_string($data['status'] ?? null) ? strtoupper($data['status']) : 'UNKNOWN';
        $partner = $data['partnerId'] ?? $data['state'] ?? null;

        return new GatewayStatus(
            $reference,
            $status === 'SUCCESS',
            in_array($status, ['FAILED', 'INSUFFICIENT_FUND', 'REVERTED'], true),
            $status,
            is_numeric($data['amount'] ?? null) ? (int) $data['amount'] : null,
            'XOF',
            is_string($partner) ? $partner : null,
            $data,
        );
    }

    /**
     * En-tête x-kkiapay-secret = secret choisi dans le tableau de bord KkiaPay.
     */
    public function webhookReference(Request $request): ?string
    {
        $secret = (string) config('payments.kkiapay.webhook_secret', '');
        $header = (string) $request->header('x-kkiapay-secret', '');
        if ($secret === '' || ! hash_equals($secret, $header)) {
            return null;
        }

        $id = $request->json('transactionId');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function returnReference(Request $request): ?string
    {
        $id = $request->query('transaction_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function key(string $name): string
    {
        return (string) config('payments.kkiapay.'.$name, '');
    }
}
