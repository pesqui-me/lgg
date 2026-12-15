<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Data;

use App\Support\Money\Money;

/**
 * Les frais d'inscription d'une vente à un nouveau client : le montant de la succursale, sur une
 * ligne à part du reçu. Une promotion retenue sur la vente peut les offrir.
 */
final readonly class RegistrationFee
{
    /**
     * @param  Money  $amount  montant demandé par la succursale
     * @param  string  $label  « Frais d'inscription », gardé sur la ligne de la vente
     * @param  string|null  $promotion  identifiant public de la promotion qui les offre
     * @param  string  $offeredLabel  « Offerts · Promo de Noël » ; vide s'ils sont dus
     * @param  string  $offeredBy  nom de la promotion qui les offre (« Promo de Noël »)
     */
    public function __construct(
        public Money $amount,
        public string $label,
        public ?string $promotion = null,
        public string $offeredLabel = '',
        public string $offeredBy = '',
    ) {}

    public function isOffered(): bool
    {
        return $this->promotion !== null;
    }

    /** Ce que le client paie : le montant, ou rien s'ils sont offerts. */
    public function due(): Money
    {
        return $this->isOffered() ? Money::zero($this->amount->currency) : $this->amount;
    }
}
