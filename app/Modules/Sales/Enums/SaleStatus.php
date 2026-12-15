<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Statut calculé d'une vente, jamais stocké.
 */
enum SaleStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';
    case PartlyRefunded = 'partly_refunded';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Partial, self::PartlyRefunded => 'warning',
            self::Unpaid => 'danger',
            self::Refunded, self::Cancelled => 'neutral',
        };
    }

    public function label(): string
    {
        return __('sales::sales.status.'.$this->value);
    }
}
