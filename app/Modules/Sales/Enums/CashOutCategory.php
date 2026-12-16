<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Pour quoi l'argent sort du tiroir. « Autre » s'explique dans le motif, comme toutes les sorties.
 */
enum CashOutCategory: string
{
    case Transport = 'transport';
    case Upkeep = 'upkeep';
    case Supplies = 'supplies';
    case SmallPurchase = 'small_purchase';
    case StaffAdvance = 'staff_advance';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return __('sales::sales.drawer.out_categories.'.$this->value, [], $locale);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Transport => 'bike',
            self::Upkeep => 'spray-can',
            self::Supplies => 'package',
            self::SmallPurchase => 'shopping-basket',
            self::StaffAdvance => 'hand-coins',
            self::Other => 'circle-ellipsis',
        };
    }
}
