<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\I18n\Translate;

/** Pourquoi un abonnement change de main ou de salle : la catégorie se compte, la précision reste à part. */
enum TransferReason: string
{
    case Moving = 'moving';
    case Gift = 'gift';
    case Health = 'health';
    case Other = 'other';

    public function label(): string
    {
        return Translate::text('entitlements::entitlements.transfer.reasons.'.$this->value);
    }
}
