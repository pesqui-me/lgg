<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Events\SettingChanged;
use App\Modules\Organization\Models\Setting;
use App\Modules\Organization\SettingsRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Supprime la surcharge d'un niveau : la valeur redevient celle héritée.
 */
final readonly class ResetSetting
{
    public function __construct(private SettingsRegistry $registry) {}

    public function handle(string $key, SettingScope $scope, ?int $scopeId = null, ?int $changedBy = null): void
    {
        $this->registry->get($key);
        $id = $scope->requiresId() ? (int) $scopeId : 0;

        DB::transaction(function () use ($key, $scope, $id, $changedBy): void {
            $setting = Setting::query()
                ->where(['scope' => $scope->value, 'scope_id' => $id, 'key' => $key])
                ->lockForUpdate()
                ->first();

            if ($setting === null) {
                return;
            }

            $old = $setting->value;
            $setting->delete();

            SettingChanged::dispatch($key, $scope, $id, $old, null, $changedBy);
        });
    }
}
