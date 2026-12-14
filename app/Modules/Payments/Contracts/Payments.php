<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Data\StartedPayment;
use App\Modules\Payments\Exceptions\PaymentRefused;

/**
 * Paiement en ligne pour les autres modules : demander un paiement et y envoyer le client.
 * L'encaissement est annoncé par l'événement PaymentSucceeded (avec purpose et sa référence).
 */
interface Payments
{
    /** Au moins un fournisseur est actif pour cette devise. */
    public function isAvailable(string $currency): bool;

    /**
     * Ouvre la demande ; le client est ensuite envoyé sur sa page de paiement.
     *
     * @throws PaymentRefused
     */
    public function start(NewPayment $request): StartedPayment;

    /** Adresse de la page de paiement d'une demande. */
    public function checkoutUrl(string $publicId): string;

    /** Efface les coordonnées du client d'une demande (effacement de ses données). */
    public function forgetCustomer(string $publicId): void;
}
