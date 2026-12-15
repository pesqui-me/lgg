<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Support\Money\Money;

/**
 * Le prix qu'un client paie pour une durée, et pourquoi : le plus bas des prix auxquels il a droit
 * (prix public ou tarif réservé). Rien ne se cumule ; à égalité, le prix public reste.
 */
final readonly class PriceQuote
{
    public const string PUBLIC = 'public';

    /**
     * @param  string  $rule  « public » ou « rate:<identifiant public du tarif> », gardé sur la vente
     * @param  string  $label  « Tarif réservé · Ministère de la Justice » ; vide au prix public
     * @param  list<string>  $declined  tarifs auxquels il a droit, pas plus avantageux, prêts à lire
     * @param  list<string>  $blocked  tarifs plus bas refusés faute de pièce à jour, avec la raison
     */
    public function __construct(
        public OfferSummary $offer,
        public Money $price,
        public string $rule = self::PUBLIC,
        public string $label = '',
        public array $declined = [],
        public array $blocked = [],
    ) {}

    public static function public(OfferSummary $offer): self
    {
        return new self($offer, $offer->price);
    }

    public function isReduced(): bool
    {
        return $this->rule !== self::PUBLIC;
    }

    /** Ce que le tarif fait gagner par rapport au prix public. */
    public function saving(): Money
    {
        return $this->offer->price->minus($this->price);
    }
}
