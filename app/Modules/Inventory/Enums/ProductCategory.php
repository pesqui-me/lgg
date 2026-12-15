<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

use App\Support\I18n\Translate;

/** La famille d'un produit : elle range la caisse et les filtres du stock. */
enum ProductCategory: string
{
    case Drink = 'drink';
    case Supplement = 'supplement';
    case Accessory = 'accessory';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return Translate::text('inventory::inventory.categories.'.$this->value, locale: $locale);
    }

    /** Icône montrée quand le produit n'a pas encore de photo. */
    public function icon(): string
    {
        return match ($this) {
            self::Drink => 'cup-soda',
            self::Supplement => 'pill',
            self::Accessory, self::Other => 'package',
        };
    }
}
