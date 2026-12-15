<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * Ce qu'on saisit pour enregistrer une vente au comptoir.
 */
final readonly class NewSale
{
    /**
     * @param  list<SaleLineInput>  $lines
     * @param  list<PaymentInput>  $payments
     */
    public function __construct(
        public int $personId,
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
    ) {}
}
