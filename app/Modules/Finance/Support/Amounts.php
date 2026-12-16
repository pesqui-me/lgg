<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Support\Money\Money;
use Throwable;

/** Lit un montant tapé (« 126 500 », « -15 000 ») ; refuse ce qui ne se lit pas. */
final class Amounts
{
    public const int MAX = 100_000_000_000;

    public static function parse(string $typed, string $currency, string $field, bool $negative = false, bool $emptyIsZero = true): Money
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($typed));
        $value = str_replace("\u{2212}", '-', $value);
        if ($value === '') {
            if (! $emptyIsZero) {
                throw FinanceRefused::because('amount', $field);
            }
            $value = '0';
        }
        try {
            $money = Money::fromDecimal($value, $currency);
        } catch (Throwable) {
            throw FinanceRefused::because('amount', $field);
        }
        if (abs($money->amountMinor) > self::MAX || (! $negative && $money->isNegative())) {
            throw FinanceRefused::because('amount', $field);
        }

        return $money;
    }
}
