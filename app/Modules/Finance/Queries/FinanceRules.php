<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Les règles de la trésorerie réglables par salle (Réglages › Trésorerie › Règles), chacune avec sa
 * valeur pour toutes les salles et, au besoin, celle d'une salle.
 */
final readonly class FinanceRules
{
    /** L'argent remis à la fermeture va directement au coffre de la salle, plutôt qu'« en main ». */
    public const string CASH_TO_SAFE = 'finance.cash_to_safe';

    /** Après combien de jours l'argent gardé en main prévient la direction (0 : jamais). */
    public const string HELD_DAYS = 'finance.held_alert_days';

    public const int DEFAULT_HELD_DAYS = 2;

    /** Les choix proposés pour le rappel, en jours. */
    public const array HELD_CHOICES = [0, 1, 2, 3, 7];

    /** Les règles réglables à l'écran, par nom court. */
    public const array FIELDS = ['to_safe' => self::CASH_TO_SAFE, 'held' => self::HELD_DAYS];

    public function __construct(private Settings $settings) {}

    /**
     * La valeur posée à cet endroit (toutes les salles : null ; une salle : son id), ou null si
     * elle reprend celle du dessus.
     *
     * @return array{to_safe: bool|null, held: int|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $safe = $this->settings->resolve(self::CASH_TO_SAFE, $branchId);
        $held = $this->settings->resolve(self::HELD_DAYS, $branchId);

        return [
            'to_safe' => $safe->source === $at ? (bool) $safe->value : null,
            'held' => $held->source === $at ? (int) $held->value : null,
        ];
    }

    /**
     * Ce qui s'applique à cet endroit.
     *
     * @return array{to_safe: bool, held: int}
     */
    public function effective(?int $branchId): array
    {
        return [
            'to_safe' => (bool) $this->settings->get(self::CASH_TO_SAFE, $branchId),
            'held' => (int) $this->settings->get(self::HELD_DAYS, $branchId),
        ];
    }

    public function cashToSafe(int $branchId): bool
    {
        return (bool) $this->settings->get(self::CASH_TO_SAFE, $branchId);
    }

    public function heldDays(int $branchId): int
    {
        return (int) $this->settings->get(self::HELD_DAYS, $branchId);
    }
}
