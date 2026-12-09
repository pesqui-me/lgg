<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use JsonSerializable;
use NumberFormatter;

/**
 * Montant en unités mineures (entier) dans une devise. Immuable.
 *
 * Règle 4 du dépôt : jamais de float pour l'argent. Les seules conversions
 * depuis du texte passent par fromDecimal(), qui refuse toute précision perdue.
 */
final readonly class Money implements JsonSerializable
{
    private function __construct(
        public int $amountMinor,
        public Currency $currency,
    ) {}

    public static function of(int $amountMinor, Currency|string $currency): self
    {
        return new self($amountMinor, $currency instanceof Currency ? $currency : Currency::of($currency));
    }

    public static function zero(Currency|string $currency): self
    {
        return self::of(0, $currency);
    }

    /**
     * « 12500 » ou « 12.50 » saisi par une personne → unités mineures, sans float.
     */
    public static function fromDecimal(string $amount, Currency|string $currency): self
    {
        $currency = $currency instanceof Currency ? $currency : Currency::of($currency);
        $amount = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($amount));
        $amount = str_replace(',', '.', $amount);

        if (preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $amount, $m) !== 1) {
            throw new InvalidArgumentException("Montant illisible : « {$amount} ».");
        }

        $fraction = $m[3] ?? '';

        if (strlen(rtrim($fraction, '0')) > $currency->minorDigits) {
            throw new InvalidArgumentException(
                "{$currency->code} n'accepte que {$currency->minorDigits} décimale(s) : « {$amount} »."
            );
        }

        $fraction = str_pad(substr($fraction, 0, $currency->minorDigits), $currency->minorDigits, '0');
        $minor = (int) ($m[2].$fraction);

        return new self($m[1] === '-' ? -$minor : $minor, $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor + $other->amountMinor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor - $other->amountMinor, $this->currency);
    }

    public function times(int $quantity): self
    {
        return new self($this->amountMinor * $quantity, $this->currency);
    }

    /**
     * Pourcentage exprimé en points de base (1 % = 100) pour rester entier.
     * Arrondi au plus proche, moitié vers l'extérieur de zéro.
     */
    public function percentage(int $basisPoints): self
    {
        $raw = $this->amountMinor * $basisPoints;
        $rounded = intdiv($raw + ($raw >= 0 ? 5000 : -5000), 10000);

        return new self($rounded, $this->currency);
    }

    /**
     * Répartit le montant selon des poids entiers sans perdre une unité.
     * Le reste va aux premières parts.
     *
     * @param  list<int>  $weights
     * @return list<self>
     */
    public function allocate(array $weights): array
    {
        $total = array_sum($weights);

        if ($weights === [] || $total <= 0 || min($weights) < 0) {
            throw new InvalidArgumentException('Les poids doivent être positifs et non tous nuls.');
        }

        $parts = [];
        $allocated = 0;

        foreach ($weights as $weight) {
            $share = intdiv($this->amountMinor * $weight, $total);
            $parts[] = $share;
            $allocated += $share;
        }

        $remainder = $this->amountMinor - $allocated;
        $step = $remainder >= 0 ? 1 : -1;

        for ($i = 0; $remainder !== 0; $i++) {
            $parts[$i % count($parts)] += $step;
            $remainder -= $step;
        }

        return array_values(array_map(fn (int $minor): self => new self($minor, $this->currency), $parts));
    }

    public function negate(): self
    {
        return new self(-$this->amountMinor, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amountMinor === 0;
    }

    public function isPositive(): bool
    {
        return $this->amountMinor > 0;
    }

    public function isNegative(): bool
    {
        return $this->amountMinor < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amountMinor === $other->amountMinor;
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amountMinor <=> $other->amountMinor;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    /**
     * Valeur décimale en texte, pour un champ de formulaire (« 12.50 », « 12500 »).
     */
    public function toDecimalString(): string
    {
        $digits = $this->currency->minorDigits;
        $abs = (string) abs($this->amountMinor);

        if ($digits === 0) {
            return ($this->amountMinor < 0 ? '-' : '').$abs;
        }

        $abs = str_pad($abs, $digits + 1, '0', STR_PAD_LEFT);

        return ($this->amountMinor < 0 ? '-' : '').substr($abs, 0, -$digits).'.'.substr($abs, -$digits);
    }

    /**
     * Affichage selon la langue : « 12 500 F CFA », « €12.50 », « 12,50 € ».
     */
    public function format(string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $this->currency->minorDigits);
        $divisor = 10 ** $this->currency->minorDigits;

        // Seul endroit où un float apparaît : l'affichage, jamais un calcul.
        $formatted = $formatter->formatCurrency($this->amountMinor / $divisor, $this->currency->code);

        return $formatted === false ? $this->toDecimalString().' '.$this->currency->code : $formatted;
    }

    /**
     * @return array{amount_minor: int, currency: string}
     */
    public function jsonSerialize(): array
    {
        return ['amount_minor' => $this->amountMinor, 'currency' => $this->currency->code];
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
