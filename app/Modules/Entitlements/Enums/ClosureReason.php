<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\I18n\Translate;

/**
 * Pourquoi la salle ferme exceptionnellement : le motif se lit dans l'historique de chaque client.
 */
enum ClosureReason: string
{
    case Holiday = 'holiday';
    case Works = 'works';
    case Breakdown = 'breakdown';
    case Other = 'other';

    public function label(): string
    {
        return Translate::text('entitlements::entitlements.closures.reasons.'.$this->value);
    }
}
