<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use NumberFormatter;

/**
 * Devise ISO 4217. Le nombre de décimales vient d'ICU (XOF = 0, EUR = 2).
 */
final readonly class Currency
{
    private function __construct(
        public string $code,
        public int $minorDigits,
    ) {}

    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw new InvalidArgumentException("Code devise ISO 4217 invalide : « {$code} ».");
        }

        $formatter = new NumberFormatter('en@currency='.$code, NumberFormatter::CURRENCY);
        $digits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return new self($code, is_int($digits) ? $digits : 2);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
