<?php

declare(strict_types=1);

namespace App\Support\Offers;

use App\Support\Money\Money;

/**
 * Un renouvellement en ligne vu par le client : payé ou non, et quand commence ce qu'il a payé.
 */
final readonly class RenewalState
{
    public function __construct(
        public bool $paid,
        /** « Mensuel musculation · 3 mois ». */
        public string $offerName,
        public Money $amount,
        /** Premier jour du nouvel abonnement (AAAA-MM-JJ) ; null tant qu'il n'est pas ouvert. */
        public ?string $startsOn = null,
        /** Page de paiement à reprendre, tant que ce n'est pas payé. */
        public ?string $payUrl = null,
        /** Adresse où le reçu est parti ; vide sans e-mail. */
        public string $email = '',
    ) {}
}
