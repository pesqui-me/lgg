<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Règle un palier d'accord pour toutes les salles (branchId null) ou pour une salle ; null pour
 * revenir à la valeur du dessus.
 */
final readonly class SaveApprovalRule
{
    public function __construct(private UpdateSetting $update, private ResetSetting $reset) {}

    public function handle(?int $branchId, string $field, bool|int|null $value, ?int $by = null): void
    {
        $key = ApprovalRules::FIELDS[$field] ?? null;
        if ($key === null) {
            throw FinanceRefused::because('rule_invalid');
        }
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        if ($value === null) {
            $this->reset->handle($key, $scope, $branchId, $by);

            return;
        }
        $valid = match ($field) {
            'free' => is_int($value) && in_array($value, ApprovalRules::FREE_CHOICES, true),
            'manager' => is_int($value) && in_array($value, ApprovalRules::MANAGER_CHOICES, true),
            default => is_bool($value),
        };
        if (! $valid) {
            throw FinanceRefused::because('rule_invalid');
        }
        $this->update->handle($key, $value, $scope, $branchId, $by);
    }
}
