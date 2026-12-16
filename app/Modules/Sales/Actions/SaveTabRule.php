<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\TabRules;

/**
 * Réglages › Caisse › Ardoise (direction) : permise ou non, le plafond par client et le délai du
 * rappel, pour toutes les salles ou pour une salle. Null : la salle reprend la valeur de toutes
 * les salles (toutes les salles : celle de NOGYM). Couper l'ardoise n'efface rien : les ardoises
 * ouvertes restent à régler.
 */
final readonly class SaveTabRule
{
    /** Le plus long délai avant un rappel, en jours. */
    public const int REMIND_MAX = 60;

    public function __construct(
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    /**
     * @param  'enabled'|'limit'|'remind'  $field
     */
    public function handle(?int $branchId, string $field, bool|int|null $value, ?int $by = null): void
    {
        $key = match ($field) {
            'enabled' => TabRules::ENABLED,
            'limit' => TabRules::LIMIT,
            'remind' => TabRules::REMIND,
        };
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        if ($value === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        if ($field === 'enabled' ? ! is_bool($value) : ! is_int($value)) {
            throw SaleRefused::because('tab_rule_invalid');
        }
        if (($field === 'limit' && $value <= 0) || ($field === 'remind' && ($value < 1 || $value > self::REMIND_MAX))) {
            throw SaleRefused::because('tab_rule_invalid');
        }
        $this->update->handle($key, $value, $scope, $branchId, $by);
    }

    /** La salle reprend les réglages d'ardoise de toutes les salles. */
    public function forget(int $branchId, ?int $by = null): void
    {
        foreach ([TabRules::ENABLED, TabRules::LIMIT, TabRules::REMIND] as $key) {
            $this->reset->handle($key, SettingScope::Branch, $branchId, $by);
        }
    }
}
