<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use App\Modules\Organization\Enums\SettingScope;

/**
 * Valeur lue en cascade, avec sa provenance (null = défaut du module).
 */
final readonly class ResolvedSetting
{
    public function __construct(
        public string $key,
        public string|int|bool $value,
        public ?SettingScope $source,
    ) {}

    public function isInherited(SettingScope $at): bool
    {
        return $this->source !== $at;
    }
}
