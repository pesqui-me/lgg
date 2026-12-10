<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\Exceptions\InvalidSetting;
use DateTimeZone;

/**
 * Déclaration d'un réglage par son module : clé, type, valeur par défaut et niveau le plus
 * précis où il peut être changé. L'écran Réglages se construit à partir de ces déclarations.
 */
final readonly class SettingDefinition
{
    public function __construct(
        public string $key,
        public SettingType $type,
        public string|int|bool $default,
        public SettingScope $lowestScope = SettingScope::Organization,
        public ?int $min = null,
        public ?int $max = null,
    ) {}

    /**
     * Vérifie et normalise une valeur saisie.
     *
     * @throws InvalidSetting
     */
    public function normalize(mixed $value): string|int|bool
    {
        return match ($this->type) {
            SettingType::String => is_string($value) && trim($value) !== ''
                ? trim($value)
                : throw InvalidSetting::value($this->key),
            SettingType::Integer => $this->integer($value),
            SettingType::Boolean => is_bool($value) ? $value : throw InvalidSetting::value($this->key),
            SettingType::Time => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1
                ? $value
                : throw InvalidSetting::value($this->key),
            SettingType::Timezone => is_string($value) && in_array($value, DateTimeZone::listIdentifiers(), true)
                ? $value
                : throw InvalidSetting::value($this->key),
            SettingType::Currency => is_string($value) && preg_match('/^[A-Z]{3}$/', $value) === 1
                ? $value
                : throw InvalidSetting::value($this->key),
            SettingType::Color => is_string($value) && preg_match('/^#[0-9a-f]{6}$/', mb_strtolower($value)) === 1
                ? mb_strtolower($value)
                : throw InvalidSetting::value($this->key),
            SettingType::Email => is_string($value) && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false
                ? mb_strtolower(trim($value))
                : throw InvalidSetting::value($this->key),
            SettingType::Locale => is_string($value) && in_array($value, $this->supportedLocales(), true)
                ? $value
                : throw InvalidSetting::value($this->key),
        };
    }

    private function integer(mixed $value): int
    {
        if (! is_int($value)
            || ($this->min !== null && $value < $this->min)
            || ($this->max !== null && $value > $this->max)) {
            throw InvalidSetting::value($this->key);
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function supportedLocales(): array
    {
        $locales = config('app.supported_locales');

        return is_array($locales) ? array_values(array_filter($locales, 'is_string')) : [];
    }
}
