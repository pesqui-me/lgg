<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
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

    /** Montants proposés dans Réglages, en unités de la devise (franc CFA) ; divisés par 100 pour une devise à centimes. */
    public const array OUT_CODE_CHOICES = [2_000, 5_000, 10_000];

    public const array GAP_TOLERANCE_CHOICES = [0, 500, 1_000, 2_000];

    public const array GAP_DIRECTION_CHOICES = [2_000, 5_000, 10_000];

    /** Heures proposées pour le rappel (24 : minuit). */
    public const array REMIND_CHOICES = [22, 23, 24];

    /** Le réglage de chaque champ de l'écran. */
    public const array FIELDS = ['out' => self::OUT_CODE, 'gap' => self::GAP_TOLERANCE, 'direction' => self::GAP_DIRECTION, 'hour' => self::REMIND_HOUR];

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

    /**
     * Les montants proposés dans Réglages, en unités mineures de la devise.
     *
     * @param  list<int>  $majors
     * @return list<int>
     */
    public static function amountChoices(array $majors, string $currency): array
    {
        $digits = Money::of(0, $currency)->currency->minorDigits;

        return array_map(fn (int $major): int => $digits === 0 ? $major : intdiv($major, 100) * 10 ** $digits, $majors);
    }

    /**
     * Ce qui est réglé à ce niveau (toutes les salles : null), sans ce qui vient d'au-dessus.
     *
     * @return array{out: int|null, gap: int|null, direction: int|null, hour: int|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $mine = function (string $key) use ($branchId, $at): ?int {
            $resolved = $this->settings->resolve($key, $branchId);

            return $resolved->source === $at ? (int) $resolved->value : null;
        };

        return ['out' => $mine(self::OUT_CODE), 'gap' => $mine(self::GAP_TOLERANCE), 'direction' => $mine(self::GAP_DIRECTION), 'hour' => $mine(self::REMIND_HOUR)];
    }

    /**
     * Ce qu'on reprend si on ne change rien : pour une salle, les valeurs de toutes les salles ;
     * pour toutes les salles, celles de NOGYM.
     *
     * @return array{out: int, gap: int, direction: int, hour: int}
     */
    public function inherited(?int $branchId): array
    {
        if ($branchId === null) {
            return ['out' => self::DEFAULT_OUT_CODE, 'gap' => self::DEFAULT_GAP_TOLERANCE, 'direction' => self::DEFAULT_GAP_DIRECTION, 'hour' => self::DEFAULT_REMIND_HOUR];
        }

        return [
            'out' => (int) $this->settings->get(self::OUT_CODE),
            'gap' => (int) $this->settings->get(self::GAP_TOLERANCE),
            'direction' => (int) $this->settings->get(self::GAP_DIRECTION),
            'hour' => (int) $this->settings->get(self::REMIND_HOUR),
        ];
    }

    /**
     * @return array{out: int, gap: int, direction: int, hour: int}
     */
    public function effective(?int $branchId): array
    {
        $own = $this->own($branchId);
        $inherited = $this->inherited($branchId);

        return [
            'out' => $own['out'] ?? $inherited['out'],
            'gap' => $own['gap'] ?? $inherited['gap'],
            'direction' => $own['direction'] ?? $inherited['direction'],
            'hour' => $own['hour'] ?? $inherited['hour'],
        ];
    }

    private function money(string $key, int $branchId, string $currency): Money
    {
        return Money::of(max(0, (int) $this->settings->get($key, $branchId)), $currency);
    }
}
