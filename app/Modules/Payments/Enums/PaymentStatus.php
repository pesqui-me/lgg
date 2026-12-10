<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * Un paiement attend jusqu'à ce que le fournisseur confirme l'encaissement. Un essai refusé
 * laisse le client réessayer ; « expiré » se déduit de expires_at (jamais stocké).
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
}
