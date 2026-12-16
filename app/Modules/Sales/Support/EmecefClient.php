<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Exceptions\EmecefFailed;
use App\Modules\Sales\Models\EmecefAccount;
use App\Support\I18n\Translate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * L'API e-MCF de la DGI (factures normalisées) : l'état du compte, une facture en attente,
 * puis sa confirmation (code MECeF/DGI, QR code) ou son annulation. Jeton porteur de la salle.
 */
final readonly class EmecefClient
{
    /**
     * L'état du compte : IFU, NIM, validité du jeton.
     *
     * @return array<string, mixed>
     *
     * @throws EmecefFailed
     */
    public function status(EmecefAccount $account): array
    {
        return $this->read($account, fn (PendingRequest $http): Response => $http->get('invoice'));
    }

    /**
     * Une facture en attente : la DGI rend son uid et les totaux qu'elle a calculés.
     *
     * @param  array<string, mixed>  $invoice
     * @return array<string, mixed>
     *
     * @throws EmecefFailed
     */
    public function submit(EmecefAccount $account, array $invoice): array
    {
        return $this->read($account, fn (PendingRequest $http): Response => $http->post('invoice', $invoice));
    }

    /**
     * Confirmer (code MECeF/DGI, QR code, compteurs) ou annuler une facture en attente.
     *
     * @param  'confirm'|'cancel'  $action
     * @return array<string, mixed>
     *
     * @throws EmecefFailed
     */
    public function finalize(EmecefAccount $account, string $uid, string $action): array
    {
        return $this->read($account, fn (PendingRequest $http): Response => $http->put('invoice/'.rawurlencode($uid).'/'.$action));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     *
     * @throws EmecefFailed
     */
    private function read(EmecefAccount $account, callable $call): array
    {
        try {
            $response = $call(Http::baseUrl($account->mode->url())
                ->withToken($account->token)
                ->acceptJson()
                ->timeout((int) config('services.emecef.timeout', 30)));
        } catch (ConnectionException) {
            throw new EmecefFailed('network', Translate::text('sales::sales.emecef.errors.network'));
        }
        $data = $response->json();
        $data = is_array($data) ? $data : [];
        $code = $data['errorCode'] ?? null;
        if ($response->status() === 401 || $response->status() === 403) {
            throw new EmecefFailed('token', Translate::text('sales::sales.emecef.errors.token'));
        }
        if (! $response->successful() || ($code !== null && $code !== '' && $code !== '0')) {
            $desc = is_string($data['errorDesc'] ?? null) && $data['errorDesc'] !== '' ? $data['errorDesc'] : Translate::text('sales::sales.emecef.errors.refused');
            throw new EmecefFailed(is_scalar($code) ? (string) $code : 'http_'.$response->status(), mb_substr($desc, 0, 280));
        }

        return $data;
    }
}
