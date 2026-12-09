<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Events\SettingChanged;
use App\Modules\Organization\Exceptions\InvalidSetting;
use App\Modules\Organization\Models\Setting;
use App\Modules\Organization\SettingsRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Surcharge un réglage à un niveau (organisation, succursale ou personne).
 */
final readonly class UpdateSetting
{
    public function __construct(private SettingsRegistry $registry) {}

    public function handle(
        string $key,
        mixed $value,
        SettingScope $scope,
        ?int $scopeId = null,
        ?int $changedBy = null,
    ): Setting {
        $definition = $this->registry->get($key);

        if (! $scope->canOverride($definition->lowestScope)) {
            throw InvalidSetting::scope($key, $scope);
        }
        if ($scope->requiresId() && $scopeId === null) {
            throw InvalidSetting::missingScopeId($scope);
        }

        $normalized = $definition->normalize($value);
        $id = $scope->requiresId() ? (int) $scopeId : 0;

        return DB::transaction(function () use ($key, $scope, $id, $normalized, $changedBy): Setting {
            $setting = Setting::query()
                ->where(['scope' => $scope->value, 'scope_id' => $id, 'key' => $key])
                ->lockForUpdate()
                ->first();

            $old = $setting?->value;

            if ($setting === null) {
                $setting = new Setting(['scope' => $scope, 'scope_id' => $id, 'key' => $key]);
            }
            $setting->value = $normalized;
            $setting->updated_by = $changedBy;
            $setting->save();

            if ($old !== $normalized) {
                SettingChanged::dispatch($key, $scope, $id, $old, $normalized, $changedBy);
            }

            return $setting;
        });
    }
}
