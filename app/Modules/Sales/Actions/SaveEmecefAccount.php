<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Enums\EmecefMode;
use App\Modules\Sales\Enums\EmecefTaxGroup;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\EmecefAccount;
use App\Modules\Sales\Queries\Emecef;

/**
 * Réglages › Caisse › Factures normalisées (direction) : l'IFU, le jeton de la DGI, le serveur et
 * le groupe de taxe d'une salle. Enregistrer ne l'allume pas ; un jeton laissé vide garde l'ancien.
 * Changer d'IFU, de jeton ou de serveur coupe l'e-MECeF jusqu'à une nouvelle vérification.
 */
final readonly class SaveEmecefAccount
{
    public const int TOKEN_MIN = 20;

    public const int TOKEN_MAX = 4000;

    public function __construct(private Emecef $emecef) {}

    /**
     * @throws SaleRefused
     */
    public function handle(int $branchId, string $ifu, ?string $token, EmecefMode $mode, EmecefTaxGroup $taxGroup, ?int $by = null): EmecefAccount
    {
        $ifu = preg_replace('/\s+/', '', $ifu) ?? '';
        if (preg_match('/^\d{13}$/', $ifu) !== 1) {
            throw SaleRefused::because('emecef_ifu');
        }
        $token = $token !== null ? trim($token) : '';
        $account = $this->emecef->account($branchId);
        if ($token === '' && $account === null) {
            throw SaleRefused::because('emecef_token');
        }
        if ($token !== '' && (mb_strlen($token) < self::TOKEN_MIN || mb_strlen($token) > self::TOKEN_MAX || preg_match('/\s/', $token) === 1)) {
            throw SaleRefused::because('emecef_token');
        }
        $account ??= new EmecefAccount(['branch_id' => $branchId, 'enabled' => false]);
        $changed = $account->exists && ($account->ifu !== $ifu || $account->mode !== $mode || ($token !== '' && $token !== $account->token));
        $account->fill([
            'ifu' => $ifu,
            'mode' => $mode,
            'tax_group' => $taxGroup,
            'updated_by' => $by,
            ...($token !== '' ? ['token' => $token] : []),
            ...($changed ? ['enabled' => false, 'nim' => null, 'checked_at' => null] : []),
        ]);
        $account->save();

        return $account;
    }
}
