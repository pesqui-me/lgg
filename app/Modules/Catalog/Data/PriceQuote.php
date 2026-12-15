<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Support\Money\Money;

/**
 * Le prix qu'un client paie pour une durée, et pourquoi : le plus bas des prix auxquels il a droit
 * (prix public, promotion ou tarif réservé). Rien ne se cumule ; à égalité, le prix public reste.
 */
final readonly class PriceQuote
{
    public const string PUBLIC = 'public';

    /**
     * @param  string  $rule  « public », « rate:<id> » ou « promo:<id> » (identifiants publics), gardé sur la vente
     * @param  string  $label  « Tarif réservé · Ministère de la Justice », « Promo de Noël −20 % » ; vide au prix public
     * @param  list<string>  $declined  prix auxquels il a droit, pas plus avantageux, ou promotion plus basse qui ne
     *                                  s'applique pas à lui (nouveaux clients, places prises), prêts à lire
     * @param  list<string>  $blocked  tarifs plus bas refusés faute de pièce à jour, avec la raison
     * @param  string|null  $promotion  identifiant public de la promotion appliquée
     * @param  string|null  $until  dernier jour de la promotion appliquée (AAAA-MM-JJ)
     * @param  bool  $newClientsOnly  la promotion appliquée est réservée aux nouveaux clients : sur le site,
     *                                sans fiche, elle se vérifie à la commande puis à l'accueil
     */
    public function __construct(
        public OfferSummary $offer,
        public Money $price,
        public string $rule = self::PUBLIC,
        public string $label = '',
        public array $declined = [],
        public array $blocked = [],
        public ?string $promotion = null,
        public ?string $until = null,
        public bool $newClientsOnly = false,
    ) {}

    public static function public(OfferSummary $offer): self
    {
        return new self($offer, $offer->price);
    }

    public function isReduced(): bool
    {
        return $this->rule !== self::PUBLIC;
    }

    public function isPromotion(): bool
    {
        return $this->promotion !== null;
    }

    /** Ce que le tarif fait gagner par rapport au prix public. */
    public function saving(): Money
    {
        return $this->offer->price->minus($this->price);
    }
}
