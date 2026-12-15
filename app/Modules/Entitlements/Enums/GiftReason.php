<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\I18n\Translate;

/** Pourquoi des jours sont offerts : la catégorie se compte, la précision libre reste à part. */
enum GiftReason: string
{
    case Breakdown = 'breakdown';
    case Goodwill = 'goodwill';
    case StaffError = 'staff_error';
    case Other = 'other';

    public function label(): string
    {
        return Translate::text('entitlements::entitlements.gift.reasons.'.$this->value);
    }
}
