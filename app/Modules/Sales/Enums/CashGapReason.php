<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Ce que la personne pense de l'écart à la fermeture, demandé au-delà de l'écart toléré.
 */
enum CashGapReason: string
{
    case Change = 'change';
    case UnrecordedSale = 'unrecorded_sale';
    case ForgottenOut = 'forgotten_out';
    case Unknown = 'unknown';

    public function label(?string $locale = null): string
    {
        return __('sales::sales.drawer.gap_reasons.'.$this->value, [], $locale);
    }
}
