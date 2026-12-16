<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Exceptions\EmecefFailed;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\EmecefAccount;
use App\Modules\Sales\Queries\Emecef;
use App\Modules\Sales\Support\EmecefClient;
use Carbon\CarbonImmutable;

/**
 * Allumer ou couper l'e-MECeF d'une salle. Allumer vérifie d'abord le compte auprès de la DGI
 * (jeton valable, même IFU) et note le NIM de la machine ; sinon, la raison est dite.
 */
final readonly class SwitchEmecef
{
    public function __construct(
        private Emecef $emecef,
        private EmecefClient $client,
    ) {}

    /**
     * @throws SaleRefused
     */
    public function handle(int $branchId, bool $on, ?int $by = null): EmecefAccount
    {
        $account = $this->emecef->account($branchId);
        if ($account === null) {
            throw SaleRefused::because('emecef_token');
        }
        if ($on) {
            $this->check($account);
        }
        $account->fill(['enabled' => $on, 'updated_by' => $by])->save();

        return $account;
    }

    /**
     * Le compte répond-il ? Note le NIM et l'heure de la vérification.
     *
     * @throws SaleRefused
     */
    public function check(EmecefAccount $account): EmecefAccount
    {
        try {
            $status = $this->client->status($account);
        } catch (EmecefFailed $e) {
            throw SaleRefused::because('emecef_check', ['reason' => $e->getMessage()]);
        }
        $ifu = is_scalar($status['ifu'] ?? null) ? (string) $status['ifu'] : '';
        if ($ifu !== '' && $ifu !== $account->ifu) {
            throw SaleRefused::because('emecef_other_ifu', ['ifu' => $ifu]);
        }
        $account->fill([
            'nim' => is_scalar($status['nim'] ?? null) ? mb_substr((string) $status['nim'], 0, 20) : null,
            'checked_at' => CarbonImmutable::now(),
        ])->save();

        return $account;
    }
}
