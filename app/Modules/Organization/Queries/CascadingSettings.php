<?php

declare(strict_types=1);

namespace App\Modules\Organization\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\ResolvedSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Models\Setting;
use App\Modules\Organization\SettingsRegistry;

/**
 * Lit la valeur la plus proche. Une surcharge stockée à un niveau qui n'est plus permis
 * (déclaration resserrée depuis) est ignorée.
 */
final readonly class CascadingSettings implements Settings
{
    public function __construct(private SettingsRegistry $registry) {}

    public function get(string $key, ?int $branchId = null, ?int $personId = null): string|int|bool
    {
        return $this->resolve($key, $branchId, $personId)->value;
    }

    public function resolve(string $key, ?int $branchId = null, ?int $personId = null): ResolvedSetting
    {
        $definition = $this->registry->get($key);

        $candidates = [[SettingScope::Organization, 0]];
        if ($branchId !== null) {
            $candidates[] = [SettingScope::Branch, $branchId];
        }
        if ($personId !== null) {
            $candidates[] = [SettingScope::Person, $personId];
        }

        $candidates = array_filter(
            $candidates,
            fn (array $c): bool => $c[0]->canOverride($definition->lowestScope),
        );

        $rows = Setting::query()
            ->where('key', $key)
            ->where(function ($query) use ($candidates): void {
                foreach ($candidates as [$scope, $id]) {
                    $query->orWhere(fn ($q) => $q->where('scope', $scope->value)->where('scope_id', $id));
                }
            })
            ->get();

        $best = $rows->sortByDesc(fn (Setting $s): int => $s->scope->rank())->first();

        return $best instanceof Setting
            ? new ResolvedSetting($key, $best->value, $best->scope)
            : new ResolvedSetting($key, $definition->default, null);
    }
}
