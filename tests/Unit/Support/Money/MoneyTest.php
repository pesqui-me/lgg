<?php

declare(strict_types=1);

use App\Support\Money\Currency;
use App\Support\Money\CurrencyMismatch;
use App\Support\Money\Money;

it('lit les décimales de la devise depuis ICU', function (): void {
    expect(Currency::of('XOF')->minorDigits)->toBe(0)
        ->and(Currency::of('eur')->minorDigits)->toBe(2)
        ->and(Currency::of('EUR')->code)->toBe('EUR');
});

it('refuse un code devise invalide', function (): void {
    Currency::of('EURO');
})->throws(InvalidArgumentException::class);

it('additionne et soustrait dans la même devise', function (): void {
    $a = Money::of(17_500, 'XOF');
    $b = Money::of(2_500, 'XOF');

    expect($a->plus($b)->amountMinor)->toBe(20_000)
        ->and($a->minus($b)->amountMinor)->toBe(15_000)
        ->and($b->times(5)->amountMinor)->toBe(12_500);
});

it('refuse de mélanger deux devises', function (): void {
    Money::of(100, 'XOF')->plus(Money::of(100, 'EUR'));
})->throws(CurrencyMismatch::class);

it('convertit une saisie décimale sans float', function (string $input, string $currency, int $expected): void {
    expect(Money::fromDecimal($input, $currency)->amountMinor)->toBe($expected);
})->with([
    ['12500', 'XOF', 12_500],
    ['12 500', 'XOF', 12_500],
    ['12.50', 'EUR', 1_250],
    ['12,5', 'EUR', 1_250],
    ['-3.07', 'EUR', -307],
    ['0.10', 'EUR', 10],
]);

it('refuse une précision que la devise ne permet pas', function (): void {
    Money::fromDecimal('12.5', 'XOF');
})->throws(InvalidArgumentException::class);

it('calcule un pourcentage en points de base avec arrondi au plus proche', function (): void {
    expect(Money::of(17_500, 'XOF')->percentage(1_000)->amountMinor)->toBe(1_750)
        ->and(Money::of(999, 'EUR')->percentage(5_000)->amountMinor)->toBe(500)
        ->and(Money::of(-999, 'EUR')->percentage(5_000)->amountMinor)->toBe(-500);
});

it('répartit sans perdre une unité', function (): void {
    $parts = Money::of(10_000, 'XOF')->allocate([1, 1, 1]);

    expect(array_map(fn (Money $m): int => $m->amountMinor, $parts))->toBe([3_334, 3_333, 3_333]);
});

it('compare deux montants', function (): void {
    $a = Money::of(100, 'EUR');

    expect($a->greaterThan(Money::of(99, 'EUR')))->toBeTrue()
        ->and($a->lessThan(Money::of(101, 'EUR')))->toBeTrue()
        ->and($a->equals(Money::of(100, 'EUR')))->toBeTrue()
        ->and($a->equals(Money::of(100, 'USD')))->toBeFalse()
        ->and(Money::zero('EUR')->isZero())->toBeTrue();
});

it('donne une valeur décimale pour les formulaires', function (): void {
    expect(Money::of(1_250, 'EUR')->toDecimalString())->toBe('12.50')
        ->and(Money::of(-5, 'EUR')->toDecimalString())->toBe('-0.05')
        ->and(Money::of(12_500, 'XOF')->toDecimalString())->toBe('12500');
});

it('formate selon la langue', function (): void {
    // ICU sépare les milliers et le symbole par des espaces insécables, qui varient selon sa version.
    $xof = str_replace(["\u{00A0}", "\u{202F}"], ' ', Money::of(12_500, 'XOF')->format('fr_BJ'));

    expect($xof)->toBe('12 500 F CFA')
        ->and(Money::of(1_250, 'EUR')->format('en'))->toBe('€12.50');
});
