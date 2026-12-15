<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * Ce qu'un pro-forma recopie du ticket, aux prix du jour et dans la langue de la salle : lignes,
 * total, montant en lettres, en-tête de la salle, et le panier à remettre à la caisse.
 */
final readonly class QuoteContent
{
    /**
     * @param  list<array{label: string, detail: list<string>, amount_minor: int}>  $lines
     * @param  array{name: string, place: string, phone: string, tax_id: string, footer: string}  $issuer
     * @param  array{lines: list<array{offer: string, follow: bool, starts_on: string}>, products: array<string, int>, discount_percent: int, discount_reason: string|null, discount_approved_by: int|null, promo_code: string|null, skip_fee: bool, brought_by: int|null, note: string|null}  $cart
     */
    public function __construct(
        public array $lines,
        public int $totalMinor,
        public string $currency,
        public ?string $words,
        public array $issuer,
        public ?string $beneficiary,
        public string $locale,
        public array $cart,
    ) {}
}
