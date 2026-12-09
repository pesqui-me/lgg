<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Notifications\Data\RenderedMessage;
use App\Modules\Notifications\Models\StaffNotification;
use App\Support\I18n\Translate;
use App\Support\Notifications\NotificationCatalog;

/**
 * Rend le titre et le texte d'une notification dans la langue du destinataire.
 */
final readonly class MessageRenderer
{
    public function __construct(private NotificationCatalog $catalog) {}

    public function render(StaffNotification $notification, ?string $locale, string $recipientName): RenderedMessage
    {
        $definition = $this->catalog->event($notification->event_key);
        $data = ['name' => $recipientName, ...$notification->data];

        if ($definition === null) {
            return new RenderedMessage($notification->event_key, '');
        }

        return new RenderedMessage(
            Translate::text($definition->titleKey(), $data, $locale),
            Translate::text($definition->bodyKey(), $data, $locale),
        );
    }
}
