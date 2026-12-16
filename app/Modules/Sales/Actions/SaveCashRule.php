<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\CashRules;

/**
 * Réglages › Caisse › Journée de caisse (direction) : le montant au-delà duquel une sortie demande le
 * code du gérant (out), l'écart toléré à la fermeture (gap), l'écart qui prévient aussi la direction
 * (direction) et l'heure du rappel d'une caisse encore ouverte (hour), pour toutes les salles ou pour
 * une salle. Null : la salle reprend la valeur de toutes les salles (toutes les salles : celle de NOGYM).
 * La direction n'est jamais prévenue pour un écart que la salle tolère.
 */
final readonly class SaveCashRule
{
    /** Le plus gros montant accepté, en unités mineures. */
    public const int AMOUNT_MAX = 100_000_000;

    public function __construct(
        private CashRules $rules,
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    /**
     * @param  'out'|'gap'|'direction'|'hour'  $field
     */
    public function handle(?int $branchId, string $field, ?int $value, ?int $by = null): void
    {
        $key = CashRules::FIELDS[$field];
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        if ($value !== null && ($field === 'hour' ? $value < 12 || $value > 24 : $value < 0 || $value > self::AMOUNT_MAX)) {
            throw SaleRefused::because('cash_rule_invalid');
        }

        $after = $this->rules->effective($branchId);
        $after[$field] = $value ?? $this->rules->inherited($branchId)[$field];
        if (in_array($field, ['gap', 'direction'], true) && $after['direction'] < $after['gap']) {
            throw $field === 'gap'
                ? SaleRefused::because('cash_gap_above_direction')
                : SaleRefused::because('cash_direction_below_gap');
        }

        if ($value === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        $this->update->handle($key, $value, $scope, $branchId, $by);
    }

    /** La salle reprend les réglages de la journée de caisse de toutes les salles. */
    public function forget(int $branchId, ?int $by = null): void
    {
        foreach (CashRules::FIELDS as $key) {
            $this->reset->handle($key, SettingScope::Branch, $branchId, $by);
        }
    }
}
