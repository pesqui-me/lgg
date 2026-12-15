<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Une facture tirée d'une vente, l'avoir qui l'annule, ou un pro-forma fait à la caisse (le papier
 * est le même ; le pro-forma a sa propre table, sale_quotes).
 */
enum InvoiceKind: string
{
    case Invoice = 'invoice';
    case Credit = 'credit';
    case Quote = 'quote';

    /** La lettre du numéro : CAL-F-2026-0007 (facture), CAL-A-2026-0001 (avoir), CAL-P-2026-0012 (pro-forma). */
    public function letter(): string
    {
        return match ($this) {
            self::Invoice => 'F',
            self::Credit => 'A',
            self::Quote => 'P',
        };
    }

    public function label(?string $locale = null): string
    {
        return __('sales::sales.invoice.kind.'.$this->value, [], $locale);
    }
}
