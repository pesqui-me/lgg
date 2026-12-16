<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\QuoteRules;

/**
 * Réglages › Caisse › Pro-forma (direction) : la durée de validité et la garantie des prix, pour
 * toutes les salles ou pour une salle. Null : la salle reprend la valeur de toutes les salles.
 * Un pro-forma déjà fait garde ce qui était réglé le jour où il a été fait.
 */
final readonly class SaveQuoteRule
{
    public function __construct(
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    /**
     * @param  'days'|'hold'  $field
     *
     * @throws SaleRefused
     */
    public function handle(?int $branchId, string $field, bool|int|null $value, ?int $by = null): void
    {
        $key = $field === 'days' ? QuoteRules::DAYS : QuoteRules::HOLD;
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        if ($value === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        if ($field === 'hold' ? ! is_bool($value) : (! is_int($value) || $value < QuoteRules::DAYS_MIN || $value > QuoteRules::DAYS_MAX)) {
            throw SaleRefused::because('quote_rule_invalid');
        }
        $this->update->handle($key, $value, $scope, $branchId, $by);
    }

    /** La salle reprend les réglages de pro-forma de toutes les salles. */
    public function forget(int $branchId, ?int $by = null): void
    {
        foreach ([QuoteRules::DAYS, QuoteRules::HOLD] as $key) {
            $this->reset->handle($key, SettingScope::Branch, $branchId, $by);
        }
    }
}
