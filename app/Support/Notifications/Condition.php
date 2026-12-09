<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Seuil sans code : « amount_minor > 50000 ». Un champ absent de l'événement ne passe jamais.
 */
final readonly class Condition
{
    public const array OPERATORS = ['>', '>=', '<', '<=', '='];

    public function __construct(
        public string $field,
        public string $operator,
        public int $value,
    ) {}

    /**
     * @param  array<string, string|int>  $data
     */
    public function passes(array $data): bool
    {
        $actual = $data[$this->field] ?? null;
        if (! is_int($actual)) {
            return false;
        }

        return match ($this->operator) {
            '>' => $actual > $this->value,
            '>=' => $actual >= $this->value,
            '<' => $actual < $this->value,
            '<=' => $actual <= $this->value,
            '=' => $actual === $this->value,
            default => false,
        };
    }

    /**
     * @return array{field: string, operator: string, value: int}
     */
    public function toArray(): array
    {
        return ['field' => $this->field, 'operator' => $this->operator, 'value' => $this->value];
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $field = $data['field'] ?? null;
        $operator = $data['operator'] ?? null;
        $value = $data['value'] ?? null;

        return is_string($field) && is_string($operator) && in_array($operator, self::OPERATORS, true) && is_int($value)
            ? new self($field, $operator, $value)
            : null;
    }
}
