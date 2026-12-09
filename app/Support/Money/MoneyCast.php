<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Lit et écrit un Money sur deux colonnes : `<prefix>_minor` et `currency`.
 *
 * Usage : 'price' => MoneyCast::class.':price_minor,currency'
 *
 * @implements CastsAttributes<Money, Money>
 */
final readonly class MoneyCast implements CastsAttributes
{
    public function __construct(
        private string $amountColumn = 'amount_minor',
        private string $currencyColumn = 'currency',
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        $amount = $attributes[$this->amountColumn] ?? null;
        $currency = $attributes[$this->currencyColumn] ?? null;

        if ($amount === null || ! is_string($currency)) {
            return null;
        }

        return Money::of((int) $amount, $currency);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, int|string|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$this->amountColumn => null];
        }

        if (! $value instanceof Money) {
            throw new InvalidArgumentException("L'attribut {$key} attend un objet Money.");
        }

        return [
            $this->amountColumn => $value->amountMinor,
            $this->currencyColumn => $value->currency->code,
        ];
    }
}
