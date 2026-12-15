<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\DiscountLimits;

/**
 * Réglages › Caisse › Remises (direction) : ce que l'accueil accorde sans code et le plafond
 * avec le code du gérant, pour toutes les salles ou pour une salle. Null : la salle reprend la
 * valeur de toutes les salles (toutes les salles : celle de NOGYM). L'accueil n'accorde jamais
 * plus que le plafond.
 */
final readonly class SaveDiscountLimit
{
    public function __construct(
        private DiscountLimits $limits,
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    /**
     * @param  'free'|'max'  $field
     */
    public function handle(?int $branchId, string $field, ?int $percent, ?int $by = null): void
    {
        $key = match ($field) {
            'free' => DiscountLimits::FREE,
            'max' => DiscountLimits::MAX,
        };
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        if ($percent !== null && ($percent < 0 || $percent > 100 || ($field === 'max' && $percent === 0))) {
            throw SaleRefused::because('discount_limit_invalid');
        }

        $after = $this->limits->effective($branchId);
        $inherited = $this->limits->inherited($branchId);
        $after[$field] = $percent ?? $inherited[$field];
        if ($after['free'] > $after['max']) {
            throw $field === 'free'
                ? SaleRefused::because('discount_free_above_max', ['max' => $after['max']])
                : SaleRefused::because('discount_max_below_free', ['free' => $after['free']]);
        }

        if ($percent === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        $this->update->handle($key, $percent, $scope, $branchId, $by);
    }

    /** La salle reprend les deux valeurs de toutes les salles (cohérentes entre elles). */
    public function forget(int $branchId, ?int $by = null): void
    {
        foreach ([DiscountLimits::FREE, DiscountLimits::MAX] as $key) {
            $this->reset->handle($key, SettingScope::Branch, $branchId, $by);
        }
    }
}
