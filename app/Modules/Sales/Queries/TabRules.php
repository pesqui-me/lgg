<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Money\Money;

/**
 * L'ardoise (Réglages › Caisse, direction) : permise ou non dans la salle, le plafond par client
 * (au-delà, l'accueil ne peut plus rien y ajouter) et le délai avant le rappel par e-mail.
 */
final readonly class TabRules
{
    public const string ENABLED = 'sales.tab_enabled';

    /** Le plafond, en unités mineures de la devise de l'organisation. */
    public const string LIMIT = 'sales.tab_limit_minor';

    public const string REMIND = 'sales.tab_remind_days';

    public const bool DEFAULT_ENABLED = true;

    public const int DEFAULT_LIMIT = 10_000;

    public const int DEFAULT_REMIND = 7;

    /** Plafonds proposés, en unités de la devise (franc CFA) ; divisés par 100 pour une devise à centimes. */
    public const array LIMIT_CHOICES = [5_000, 10_000, 20_000];

    public const array REMIND_CHOICES = [3, 7, 14];

    public function __construct(private Settings $settings) {}

    public function enabled(int $branchId): bool
    {
        return (bool) $this->settings->get(self::ENABLED, $branchId);
    }

    public function limit(int $branchId, string $currency): Money
    {
        return Money::of(max(0, (int) $this->settings->get(self::LIMIT, $branchId)), $currency);
    }

    /** Jours après l'ouverture de l'ardoise avant le premier rappel (puis un tous les autant de jours). */
    public function remindDays(int $branchId): int
    {
        return max(1, (int) $this->settings->get(self::REMIND, $branchId));
    }

    /**
     * Les plafonds proposés dans Réglages, en unités mineures de la devise.
     *
     * @return list<int>
     */
    public static function limitChoices(string $currency): array
    {
        $digits = Money::of(0, $currency)->currency->minorDigits;

        return array_map(fn (int $major): int => $digits === 0 ? $major : intdiv($major, 100) * 10 ** $digits, self::LIMIT_CHOICES);
    }

    /**
     * Ce qui est réglé à ce niveau (toutes les salles : null), sans ce qui vient d'au-dessus.
     *
     * @return array{enabled: bool|null, limit: int|null, remind: int|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $mine = function (string $key) use ($branchId, $at): mixed {
            $resolved = $this->settings->resolve($key, $branchId);

            return $resolved->source === $at ? $resolved->value : null;
        };
        $enabled = $mine(self::ENABLED);
        $limit = $mine(self::LIMIT);
        $remind = $mine(self::REMIND);

        return [
            'enabled' => $enabled === null ? null : (bool) $enabled,
            'limit' => $limit === null ? null : (int) $limit,
            'remind' => $remind === null ? null : (int) $remind,
        ];
    }

    /**
     * Ce qu'on reprend si on ne change rien : pour une salle, les valeurs de toutes les salles ;
     * pour toutes les salles, celles de NOGYM.
     *
     * @return array{enabled: bool, limit: int, remind: int}
     */
    public function inherited(?int $branchId): array
    {
        if ($branchId === null) {
            return ['enabled' => self::DEFAULT_ENABLED, 'limit' => self::DEFAULT_LIMIT, 'remind' => self::DEFAULT_REMIND];
        }

        return [
            'enabled' => (bool) $this->settings->get(self::ENABLED),
            'limit' => (int) $this->settings->get(self::LIMIT),
            'remind' => (int) $this->settings->get(self::REMIND),
        ];
    }

    /**
     * @return array{enabled: bool, limit: int, remind: int}
     */
    public function effective(?int $branchId): array
    {
        $own = $this->own($branchId);
        $inherited = $this->inherited($branchId);

        return [
            'enabled' => $own['enabled'] ?? $inherited['enabled'],
            'limit' => $own['limit'] ?? $inherited['limit'],
            'remind' => $own['remind'] ?? $inherited['remind'],
        ];
    }
}
