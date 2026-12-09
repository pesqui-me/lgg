<?php

declare(strict_types=1);

namespace App\Support\Notifications;

final readonly class Recipient
{
    public function __construct(
        public RecipientType $type,
        public string $value = '',
    ) {}

    public static function role(string $role): self
    {
        return new self(RecipientType::Role, $role);
    }

    public static function staff(int $staffId): self
    {
        return new self(RecipientType::Staff, (string) $staffId);
    }

    public static function subject(): self
    {
        return new self(RecipientType::Subject);
    }

    /**
     * @return array{type: string, value: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'value' => $this->value];
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $type = is_string($data['type'] ?? null) ? RecipientType::tryFrom($data['type']) : null;
        $value = $data['value'] ?? '';

        return $type === null || ! is_string($value) ? null : new self($type, $value);
    }
}
