<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Modules\Identity\Data\StaffContact;
use App\Modules\Notifications\Data\RenderedMessage;
use App\Support\Notifications\Channel;

/**
 * Un canal d'envoi. WhatsApp et SMS auront leurs adaptateurs quand un fournisseur sera choisi.
 */
interface ChannelDriver
{
    public function channel(): Channel;

    /** Canal configuré et utilisable pour ce destinataire. */
    public function canReach(StaffContact $recipient): bool;

    public function send(StaffContact $recipient, RenderedMessage $message, ?string $locale): void;
}
