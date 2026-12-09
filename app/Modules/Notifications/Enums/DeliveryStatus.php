<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Enums;

enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Canal non configuré (ex. WhatsApp sans fournisseur) ou destinataire sans adresse. */
    case Skipped = 'skipped';
    /** Regroupé avec un message envoyé peu avant pour la même règle. */
    case Grouped = 'grouped';
    /** Attend le résumé du soir. */
    case Digest = 'digest';
}
