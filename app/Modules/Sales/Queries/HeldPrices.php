<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Sales\Models\SaleQuote;
use App\Support\Money\Money;

/**
 * Les prix garantis d'un pro-forma : tant qu'il n'est pas expiré, ses formules, ses produits et ses
 * frais d'inscription se vendent au prix du jour où il a été fait. Expiré, sans garantie, ou fait
 * avant la garantie : rien n'est garanti, la vente se fait au prix du jour.
 */
final readonly class HeldPrices
{
    /**
     * @param  array<string, array{price_minor: int, rule: string, label: string}>  $offers
     * @param  array<string, int>  $products
     */
    private function __construct(
        public array $offers,
        public array $products,
        public ?int $feeMinor,
        public string $until,
    ) {}

    public static function of(?SaleQuote $quote, string $today): ?self
    {
        if ($quote === null || ! $quote->prices_held || $quote->expiredOn($today)) {
            return null;
        }
        $held = $quote->cart['held'] ?? null;
        if ($held === null) {
            return null;
        }

        return new self($held['offers'], $held['products'], $held['fee_minor'], $quote->valid_until->toDateString());
    }

    /** Le prix de la formule tel qu'au pro-forma, s'il y figurait. */
    public function offer(PriceQuote $today): PriceQuote
    {
        $held = $this->offers[$today->offer->publicId] ?? null;
        if ($held === null || $held['price_minor'] === $today->price->amountMinor) {
            return $today;
        }

        return new PriceQuote($today->offer, Money::of($held['price_minor'], $today->price->currency->code), $held['rule'], $held['label']);
    }

    /** Le prix d'un produit tel qu'au pro-forma, s'il y figurait. */
    public function product(string $publicId, Money $today): Money
    {
        return isset($this->products[$publicId]) ? Money::of($this->products[$publicId], $today->currency->code) : $today;
    }

    /** Les frais d'inscription du pro-forma, s'ils sont encore dus aujourd'hui. */
    public function fee(int $todayMinor): int
    {
        return $todayMinor > 0 && $this->feeMinor !== null ? $this->feeMinor : $todayMinor;
    }
}
