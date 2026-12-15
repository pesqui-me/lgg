<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\I18n\Translate;

/** Le motif d'une pause, en catégorie : le détail libre reste dans le motif écrit. */
enum PauseReason: string
{
    case Travel = 'travel';
    case Health = 'health';
    case Work = 'work';
    case Other = 'other';

    public function label(): string
    {
        return Translate::text('entitlements::entitlements.pause.reasons.'.$this->value);
    }
}
