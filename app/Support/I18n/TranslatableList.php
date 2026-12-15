<?php

declare(strict_types=1);

namespace App\Support\I18n;

use JsonSerializable;

/**
 * Une liste courte saisie dans plusieurs langues (colonne JSON {"fr": ["…", "…"], "en": ["…"]}),
 * dans l'ordre choisi. Lue dans la langue demandée, sinon la langue principale, sinon la langue de
 * repli, sinon la première renseignée : une langue n'est jamais complétée ligne à ligne par une autre.
 */
final readonly class TranslatableList implements JsonSerializable
{
    /**
     * @param  array<string, non-empty-list<string>>  $values
     */
    private function __construct(public array $values) {}

    /**
     * @param  array<mixed>  $values  langue => lignes ; les lignes vides sont retirées
     */
    public static function of(array $values): self
    {
        $clean = [];
        foreach ($values as $locale => $lines) {
            if (! is_string($locale) || ! is_array($lines)) {
                continue;
            }
            $kept = [];
            foreach ($lines as $line) {
                if (is_string($line) && trim($line) !== '') {
                    $kept[] = trim($line);
                }
            }
            if ($kept !== []) {
                $clean[$locale] = $kept;
            }
        }

        return new self($clean);
    }

    /**
     * @return list<string>
     */
    public function in(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $main = (string) config('app.locale', 'fr');
        $fallback = (string) config('app.fallback_locale', 'en');

        return $this->values[$locale] ?? $this->values[$main] ?? $this->values[$fallback] ?? (array_values($this->values)[0] ?? []);
    }

    /** Les lignes saisies dans cette langue précise, sans repli. */
    public function has(string $locale): bool
    {
        return isset($this->values[$locale]);
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    /**
     * @return array<string, non-empty-list<string>>
     */
    public function jsonSerialize(): array
    {
        return $this->values;
    }
}
