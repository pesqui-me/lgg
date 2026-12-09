<?php

declare(strict_types=1);

namespace App\Modules\Organization;

use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Exceptions\InvalidSetting;

/**
 * Catalogue des réglages déclarés par les modules (dans leur ServiceProvider).
 */
final class SettingsRegistry
{
    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    public function declare(SettingDefinition ...$definitions): void
    {
        foreach ($definitions as $definition) {
            if (isset($this->definitions[$definition->key])) {
                throw InvalidSetting::alreadyDeclared($definition->key);
            }
            $this->definitions[$definition->key] = $definition;
        }
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    public function get(string $key): SettingDefinition
    {
        return $this->definitions[$key] ?? throw InvalidSetting::unknown($key);
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function all(): array
    {
        ksort($this->definitions);

        return $this->definitions;
    }
}
