<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\CashOutCategory;
use App\Support\I18n\TranslatableText;

/**
 * Une catégorie proposée pour une sortie de caisse : une des catégories de NOGYM (transport,
 * entretien…) ou une catégorie ajoutée par la direction, avec son nom dans la langue où elle l'a tapé.
 */
final readonly class OutCategory
{
    private function __construct(
        public string $key,
        public ?CashOutCategory $builtIn,
        public ?TranslatableText $name,
    ) {}

    public static function builtIn(CashOutCategory $category): self
    {
        return new self($category->value, $category, null);
    }

    public static function custom(string $key, TranslatableText $name): self
    {
        return new self($key, null, $name);
    }

    public function isCustom(): bool
    {
        return $this->builtIn === null;
    }

    /** Ce qui est noté sur la sortie : une catégorie ajoutée passe sous « Autre », avec son nom. */
    public function category(): CashOutCategory
    {
        return $this->builtIn ?? CashOutCategory::Other;
    }

    public function label(?string $locale = null): string
    {
        return $this->builtIn?->label($locale) ?? $this->name?->in($locale) ?? '';
    }

    public function icon(): string
    {
        return $this->builtIn?->icon() ?? 'tag';
    }

    /**
     * @return array{key: string, name?: array<string, string>}
     */
    public function toArray(): array
    {
        return $this->name !== null ? ['key' => $this->key, 'name' => $this->name->values] : ['key' => $this->key];
    }
}
