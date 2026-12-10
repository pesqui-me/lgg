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
    case Refunded = 'refunded';

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Partial => 'warning',
            self::Unpaid => 'danger',
            self::Refunded => 'neutral',
        };
    }

    public function label(): string
    {
        return __('sales::sales.status.'.$this->value);
    }
}
