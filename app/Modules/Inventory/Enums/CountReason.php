<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

use App\Support\I18n\Translate;

/** Pourquoi le compté diffère de ce que NOGYM attendait. */
enum CountReason: string
{
    case Breakage = 'breakage';
    case Expired = 'expired';
    case Theft = 'theft';
    case Error = 'error';

    public function label(): string
    {
        return Translate::text('inventory::inventory.reasons.'.$this->value);
    }
}
