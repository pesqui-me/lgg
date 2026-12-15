<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Une facture tirée d'une vente, ou l'avoir qui l'annule.
 */
enum InvoiceKind: string
{
    case Invoice = 'invoice';
    case Credit = 'credit';

    /** La lettre du numéro : CAL-F-2026-0007 (facture), CAL-A-2026-0001 (avoir). */
    public function letter(): string
    {
        return match ($this) {
            self::Invoice => 'F',
            self::Credit => 'A',
        };
    }

    public function label(?string $locale = null): string
    {
        return __('sales::sales.invoice.kind.'.$this->value, [], $locale);
    }
}
