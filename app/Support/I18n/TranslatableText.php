<?php

declare(strict_types=1);

namespace App\Support\I18n;

use JsonSerializable;

/**
 * Texte saisi par le client dans plusieurs langues (colonne JSON {"fr": "...", "en": "..."}).
 * Affiché dans la langue demandée, sinon la langue principale de l'installation, sinon la langue de repli, sinon la première renseignée.
 */
final readonly class TranslatableText implements JsonSerializable
{
    /**
     * @param  array<string, string>  $values
     */
    private function __construct(public array $values) {}

    /**
     * @param  array<mixed>  $values
     */
    public static function of(array $values): self
    {
        $clean = [];
        foreach ($values as $locale => $text) {
            if (is_string($locale) && is_string($text) && trim($text) !== '') {
                $clean[$locale] = trim($text);
            }
        }

        return new self($clean);
    }

    public function in(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $main = (string) config('app.locale', 'fr');
        $fallback = (string) config('app.fallback_locale', 'en');

        return $this->values[$locale] ?? $this->values[$main] ?? $this->values[$fallback] ?? (array_values($this->values)[0] ?? '');
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return $this->values;
    }
}
