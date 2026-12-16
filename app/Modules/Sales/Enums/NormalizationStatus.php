<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

enum NormalizationStatus: string
{
    /** Normalisée : code MECeF/DGI et QR code reçus. */
    case Confirmed = 'confirmed';
    /** Refusée par la DGI ou injoignable : on peut réessayer. */
    case Failed = 'failed';
    /** Rien à normaliser (ex. avoir d'une facture faite avant l'e-MECeF). */
    case Skipped = 'skipped';
}
