<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/**
 * Ce qu'une carte lue au scan montre : un code fixe (carte plastique, code tapé), le QR vivant de
 * la carte sur téléphone (il change toutes les 30 secondes), ou un QR de téléphone périmé ou
 * retouché (capture d'écran envoyée à un ami).
 */
enum CardPass: string
{
    case Fixed = 'fixed';
    case Live = 'live';
    case Expired = 'expired';
}
