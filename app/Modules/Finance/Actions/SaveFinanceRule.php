<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Réglages › Trésorerie › Règles (direction) : où vont les espèces remises à la fermeture (« en main »
 * ou directement au coffre) et après combien de jours l'argent gardé prévient la direction, pour
 * toutes les salles ou pour une salle. Null : reprendre la valeur du dessus.
 */
final readonly class SaveFinanceRule
{
    public function __construct(private UpdateSetting $update, private ResetSetting $reset) {}

    /**
     * @param  'to_safe'|'held'|'receipt'|'bill'|'budget'  $field
     */
    public function handle(?int $branchId, string $field, bool|int|null $value, ?int $by = null): void
    {
        $key = FinanceRules::FIELDS[$field];
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        if ($value === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        if ($field === 'held' && (! is_int($value) || ! in_array($value, FinanceRules::HELD_CHOICES, true))) {
            throw FinanceRefused::because('rule_invalid');
        }
        if ($field === 'receipt' && (! is_int($value) || ! in_array($value, FinanceRules::RECEIPT_CHOICES, true))) {
            throw FinanceRefused::because('rule_invalid');
        }
        if ($field === 'bill' && (! is_int($value) || ! in_array($value, FinanceRules::BILL_CHOICES, true))) {
            throw FinanceRefused::because('rule_invalid');
        }
        if ($field === 'budget' && (! is_int($value) || ! in_array($value, FinanceRules::BUDGET_CHOICES, true))) {
            throw FinanceRefused::because('rule_invalid');
        }
        if ($field === 'to_safe' && ! is_bool($value)) {
            throw FinanceRefused::because('rule_invalid');
        }
        $this->update->handle($key, $value, $scope, $branchId, $by);
    }
}
