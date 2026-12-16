<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Les remises à la caisse : ce que l'accueil accorde sans code, et le plafond qu'un gérant
 * (ou la direction) accorde avec son code de poste. Au-delà du plafond, pas de remise : on fait
 * une offre ou une promotion dans Offres.
 */
final readonly class DiscountLimits
{
    public const string FREE = 'sales.reception_discount_percent';

    public const string MAX = 'sales.max_discount_percent';

    public const int DEFAULT_FREE = 10;

    public const int DEFAULT_MAX = 20;

    /** Proposés dans Réglages › Caisse. */
    public const array FREE_CHOICES = [0, 5, 10, 15, 20];

    public const array MAX_CHOICES = [10, 15, 20, 30, 50];

    public function __construct(private Settings $settings) {}

    /** Le plafond de la salle, en %. */
    public function max(int $branchId): int
    {
        return max(0, min(100, (int) $this->settings->get(self::MAX, $branchId)));
    }

    /** Ce que l'accueil accorde sans code, jamais plus que le plafond. */
    public function free(int $branchId): int
    {
        return max(0, min((int) $this->settings->get(self::FREE, $branchId), $this->max($branchId)));
    }

    /**
     * Les pourcentages proposés à la caisse : de 5 en 5 jusqu'au plafond, le plafond compris.
     *
     * @return list<int>
     */
    public function steps(int $branchId): array
    {
        $max = $this->max($branchId);
        $steps = $max >= 5 ? range(5, $max - ($max % 5), 5) : [];
        if ($max > 0 && ! in_array($max, $steps, true)) {
            $steps[] = $max;
        }

        return $steps;
    }

    /**
     * Ce qui est réglé à ce niveau (toutes les salles : null), sans ce qui vient d'au-dessus.
     *
     * @return array{free: int|null, max: int|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $mine = function (string $key) use ($branchId, $at): ?int {
            $resolved = $this->settings->resolve($key, $branchId);

            return $resolved->source === $at ? (int) $resolved->value : null;
        };

        return ['free' => $mine(self::FREE), 'max' => $mine(self::MAX)];
    }

    /**
     * Ce qu'on reprend si on ne change rien : pour une salle, les valeurs de toutes les salles ;
     * pour toutes les salles, celles de NOGYM.
     *
     * @return array{free: int, max: int}
     */
    public function inherited(?int $branchId): array
    {
        if ($branchId === null) {
            return ['free' => self::DEFAULT_FREE, 'max' => self::DEFAULT_MAX];
        }

        return ['free' => (int) $this->settings->get(self::FREE), 'max' => (int) $this->settings->get(self::MAX)];
    }

    /**
     * Les valeurs en vigueur à ce niveau.
     *
     * @return array{free: int, max: int}
     */
    public function effective(?int $branchId): array
    {
        $own = $this->own($branchId);
        $inherited = $this->inherited($branchId);

        return ['free' => $own['free'] ?? $inherited['free'], 'max' => $own['max'] ?? $inherited['max']];
    }
}
