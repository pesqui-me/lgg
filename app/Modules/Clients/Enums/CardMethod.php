<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/** Comment une carte de membre a été remise : imprimée (carte PVC ou planche A4) ou envoyée. */
enum CardMethod: string
{
    case Card = 'card';
    case Sheet = 'sheet';
    case WhatsApp = 'whatsapp';

    /** Les deux formats d'impression, dans l'ordre de la page des cartes. */
    public function isPrint(): bool
    {
        return $this !== self::WhatsApp;
    }

    public function icon(): string
    {
        return match ($this) {
            self::Card => 'id-card',
            self::Sheet => 'printer',
            self::WhatsApp => 'message-circle',
        };
    }
}
