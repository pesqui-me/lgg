<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Les groupes de taxation de l'e-MECeF proposés à une salle de sport : E pour une entreprise au
 * régime de la TPS (le cas courant), B pour une entreprise assujettie à la TVA (18 %), A exonéré.
 */
enum EmecefTaxGroup: string
{
    case E = 'E';
    case B = 'B';
    case A = 'A';
}
