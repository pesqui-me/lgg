<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * Comment une promotion baisse le prix.
 */
enum PromotionDiscount: string
{
    /** Un pourcentage du prix public (1 à 99 %). */
    case Percent = 'percent';

    /** Un montant retiré du prix public. */
    case Amount = 'amount';
}
