<?php

declare(strict_types=1);

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Data\Checkout;
use App\Modules\Payments\Data\GatewayStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * FedaPay : on crée la transaction, on obtient le lien de paiement et on y envoie le client.
 * Doc : https://docs.fedapay.com/api-reference
 */
final readonly class FedaPayGateway implements Gateway
{
    private const int WEBHOOK_TOLERANCE_SECONDS = 300;

    public function provider(): Provider
    {
        return Provider::FedaPay;
    }

    public function isConfigured(): bool
    {
        return $this->secretKey() !== '';
    }

    public function isSandbox(): bool
    {
        return (bool) config('payments.fedapay.sandbox', true);
    }

    public function currencies(): array
    {
        return ['XOF', 'GNF'];
    }

    public function start(Payment $payment, string $returnUrl): Checkout
    {
        $names = explode(' ', trim($payment->customer['name'] ?? ''), 2);
        $customer = array_filter([
            'firstname' => $names[0],
            'lastname' => $names[1] ?? '',
            'email' => $payment->customer['email'] ?? '',
        ], fn (string $v): bool => $v !== '');

        $created = $this->body($this->send('create', fn (PendingRequest $http): Response => $http->post('transactions', array_filter([
            'description' => $payment->description,
            'amount' => $payment->amount_minor,
            'currency' => ['iso' => $payment->currency],
            'callback_url' => $returnUrl,
            'custom_metadata' => ['payment' => $payment->public_id],
            'customer' => $customer === [] ? null : $customer,
        ]))), 'v1/transaction');

        $id = $created['id'] ?? null;
        if (! is_int($id) && ! is_string($id)) {
            throw GatewayError::from(Provider::FedaPay, 'create');
        }
        $payment->provider_reference = (string) $id;

        $token = $this->body($this->send('token', fn (PendingRequest $http): Response => $http->post("transactions/{$id}/token")), 'v1/token');
        $url = $token['url'] ?? null;
        if (! is_string($url) || $url === '') {
            throw GatewayError::from(Provider::FedaPay, 'token');
        }

        return Checkout::redirect($url);
    }

    public function fetch(string $reference): GatewayStatus
    {
        $data = $this->body($this->send('fetch', fn (PendingRequest $http): Response => $http->get('transactions/'.rawurlencode($reference))), 'v1/transaction');
        $status = is_string($data['status'] ?? null) ? $data['status'] : 'unknown';
        $metadata = is_array($data['custom_metadata'] ?? null) ? $data['custom_metadata'] : [];
        $currency = is_array($data['currency'] ?? null) && is_string($data['currency']['iso'] ?? null) ? $data['currency']['iso'] : null;

        return new GatewayStatus(
            $reference,
            in_array($status, ['approved', 'transferred'], true),
            in_array($status, ['declined', 'canceled', 'refunded'], true),
            $status,
            is_int($data['amount'] ?? null) ? $data['amount'] : null,
            $currency,
            is_string($metadata['payment'] ?? null) ? $metadata['payment'] : null,
            $data,
        );
    }

    /**
     * En-tête X-FEDAPAY-SIGNATURE « t=<horodatage>,s=<hmac> », HMAC-SHA256 de « <t>.<corps> ».
     */
    public function webhookReference(Request $request): ?string
    {
        $secret = (string) config('payments.fedapay.webhook_secret', '');
        $header = (string) $request->header('X-FEDAPAY-SIGNATURE', '');
        if ($secret === '' || $header === '') {
            return null;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 's') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || abs(time() - $timestamp) > self::WEBHOOK_TOLERANCE_SECONDS) {
            return null;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        $valid = array_filter($signatures, fn (string $s): bool => hash_equals($expected, $s));
        if ($valid === []) {
            return null;
        }

        $entity = $request->json('entity');
        $id = is_array($entity) ? ($entity['id'] ?? null) : null;

        return is_int($id) || is_string($id) ? (string) $id : null;
    }

    public function returnReference(Request $request): ?string
    {
        $id = $request->query('id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function secretKey(): string
    {
        return (string) config('payments.fedapay.secret_key', '');
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(string $step, callable $call): Response
    {
        $http = Http::baseUrl($this->isSandbox() ? 'https://sandbox-api.fedapay.com/v1/' : 'https://api.fedapay.com/v1/')
            ->withToken($this->secretKey())
            ->acceptJson()
            ->timeout(15);

        try {
            $response = $call($http);
        } catch (ConnectionException $e) {
            throw GatewayError::from(Provider::FedaPay, $step, $e);
        }

        if (! $response->successful()) {
            throw GatewayError::from(Provider::FedaPay, $step, null, $response->status());
        }

        return $response;
    }

    /**
     * Les réponses de FedaPay sont parfois enveloppées (« v1/transaction »).
     *
     * @return array<string, mixed>
     */
    private function body(Response $response, string $envelope): array
    {
        $json = $response->json();
        if (! is_array($json)) {
            return [];
        }
        $inner = $json[$envelope] ?? $json;

        return is_array($inner) ? $inner : [];
    }
}
