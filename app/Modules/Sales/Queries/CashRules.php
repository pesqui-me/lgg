<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Support\Money\Money;

/**
 * La journée de caisse (Réglages › Caisse, direction) : au-delà de quel montant une sortie de caisse
 * demande le code du gérant, l'écart toléré à la fermeture (au-delà : explication et gérant prévenu),
 * l'écart qui prévient aussi la direction, et l'heure du rappel d'une caisse encore ouverte.
 */
final readonly class CashRules
{
    /** Les montants, en unités mineures de la devise de l'organisation. */
    public const string OUT_CODE = 'sales.cash_out_code_minor';

    public const string GAP_TOLERANCE = 'sales.cash_gap_tolerance_minor';

    public const string GAP_DIRECTION = 'sales.cash_gap_direction_minor';

    /** L'heure locale du rappel (24 : minuit). */
    public const string REMIND_HOUR = 'sales.cash_remind_hour';

    public const int DEFAULT_OUT_CODE = 5_000;

    public const int DEFAULT_GAP_TOLERANCE = 500;

    public const int DEFAULT_GAP_DIRECTION = 5_000;

    public const int DEFAULT_REMIND_HOUR = 23;

    public function __construct(private Settings $settings) {}

    /** La devise de l'organisation (le tiroir ne compte qu'elle). */
    public function currency(): string
    {
        $currency = (string) $this->settings->get('organization.currency');

        return preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : 'XOF';
    }

    public function outCode(int $branchId, string $currency): Money
    {
        return $this->money(self::OUT_CODE, $branchId, $currency);
    }

    public function gapTolerance(int $branchId, string $currency): Money
    {
        return $this->money(self::GAP_TOLERANCE, $branchId, $currency);
    }

    public function gapDirection(int $branchId, string $currency): Money
    {
        return $this->money(self::GAP_DIRECTION, $branchId, $currency);
    }

    public function remindHour(int $branchId): int
    {
        return min(24, max(12, (int) $this->settings->get(self::REMIND_HOUR, $branchId)));
    }

    private function money(string $key, int $branchId, string $currency): Money
    {
        return Money::of(max(0, (int) $this->settings->get($key, $branchId)), $currency);
    }
}
