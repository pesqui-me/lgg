<?php

declare(strict_types=1);

namespace App\Modules\Payments\Data;

/**
 * Demande de paiement ouverte : son identifiant public et la page où envoyer le client.
 */
final readonly class StartedPayment
{
    public function __construct(
        public string $publicId,
        public string $checkoutUrl,
    ) {}
}
