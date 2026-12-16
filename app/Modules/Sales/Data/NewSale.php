<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * Ce qu'on saisit pour enregistrer une vente au comptoir : des offres (pour un client) et des
 * produits. Sans client (personId null), c'est un client de passage : des produits seulement.
 */
final readonly class NewSale
{
    /**
     * @param  list<SaleLineInput>  $lines
     * @param  list<PaymentInput>  $payments
     * @param  list<SaleProductInput>  $products
     */
    public function __construct(
        public ?int $personId,
        public int $branchId,
        public array $lines,
        public array $payments,
        public int $discountMinor = 0,
        public ?string $discountReason = null,
        public ?string $note = null,
        /** Code promo donné par le client (« NOEL26 »). */
        public ?string $promoCode = null,
        /** L'accueil ne compte pas les frais d'inscription : le client était déjà inscrit (ancien système). */
        public bool $skipFee = false,
        /**
         * Offert en entier (direction) : 100 % de remise sur les offres, sans frais d'inscription
         * ni paiement ; le motif est obligatoire. La vente à 0 F reste dans les ventes.
         */
        public bool $gift = false,
        /**
         * Changement de formule fait à l'accueil : le gérant (ou la direction) qui l'a confirmé avec
         * son code de poste. Sans lui, seul un vendeur qui en a le droit peut changer de formule.
         */
        public ?int $approvedBy = null,
        /** Les produits du panier, vendus au prix du jour et sortis du stock de la salle. */
        public array $products = [],
        /**
         * Remise au-delà de ce que l'accueil accorde sans code (10 % par défaut) : le gérant (ou la
         * direction) qui l'a accordée avec son code de poste.
         */
        public ?int $discountApprovedBy = null,
        /** « Amené par » : le coach de la salle qui a fait venir le client. */
        public ?int $broughtBy = null,
        /**
         * Produits mis sur l'ardoise du client (PutOnTab) : rien n'est encaissé maintenant, le
         * client paiera plus tard, en une ou plusieurs fois.
         */
        public ?int $tabId = null,
        /** La vente est tirée de ce pro-forma (« Transformer en vente ») : une seule vente par pro-forma. */
        public ?int $quoteId = null,
    ) {}
}
