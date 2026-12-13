<?php

declare(strict_types=1);

namespace App\Support\Home;

/**
 * Un chiffre d'une succursale sur une période (encaissé, ventes, nouveaux clients…).
 *
 * Un montant porte sa devise et vaut des unités mineures ; sans devise, c'est un nombre.
 * Un chiffre « comparable » est un flux (il se compare à un jour habituel) ; sinon c'est un
 * état à la fin de la période (ex. abonnés).
 */
final readonly class Figure
{
    public function __construct(
        public string $key,
        public string $label,
        public int $value,
        public ?string $currency = null,
        public int $order = 100,
        public bool $comparable = true,
    ) {}

    public function isMoney(): bool
    {
        return $this->currency !== null;
    }

    public function withValue(int $value): self
    {
        return new self($this->key, $this->label, $value, $this->currency, $this->order, $this->comparable);
    }
}
