<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Le pro-forma (Réglages › Caisse, direction) : combien de jours il reste valable, et si ses prix
 * sont garantis pendant ce temps (sinon, la vente se fait toujours au prix du jour).
 */
final readonly class QuoteRules
{
    public const string DAYS = 'sales.quote_days';

    public const string HOLD = 'sales.quote_holds_prices';

    public const int DEFAULT_DAYS = 30;

    public const bool DEFAULT_HOLD = true;

    public const array DAYS_CHOICES = [15, 30, 60, 90];

    public const int DAYS_MIN = 1;

    public const int DAYS_MAX = 180;

    public function __construct(private Settings $settings) {}

    public function days(int $branchId): int
    {
        return max(self::DAYS_MIN, min(self::DAYS_MAX, (int) $this->settings->get(self::DAYS, $branchId)));
    }

    public function holdsPrices(int $branchId): bool
    {
        return (bool) $this->settings->get(self::HOLD, $branchId);
    }

    /**
     * Ce qui est réglé à ce niveau (toutes les salles : null), sans ce qui vient d'au-dessus.
     *
     * @return array{days: int|null, hold: bool|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $mine = function (string $key) use ($branchId, $at): mixed {
            $resolved = $this->settings->resolve($key, $branchId);

            return $resolved->source === $at ? $resolved->value : null;
        };
        $days = $mine(self::DAYS);
        $hold = $mine(self::HOLD);

        return ['days' => $days === null ? null : (int) $days, 'hold' => $hold === null ? null : (bool) $hold];
    }

    /**
     * @return array{days: int, hold: bool}
     */
    public function effective(?int $branchId): array
    {
        $own = $this->own($branchId);
        $inherited = $branchId === null
            ? ['days' => self::DEFAULT_DAYS, 'hold' => self::DEFAULT_HOLD]
            : ['days' => (int) $this->settings->get(self::DAYS), 'hold' => (bool) $this->settings->get(self::HOLD)];

        return ['days' => $own['days'] ?? $inherited['days'], 'hold' => $own['hold'] ?? $inherited['hold']];
    }
}
